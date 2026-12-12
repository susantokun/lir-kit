<?php

namespace Lir\Kit\Services;

use Illuminate\Queue\Failed\CountableFailedJobProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Lir\Kit\Features;
use Lir\Kit\Support\KitComponents;
use Lir\Kit\Support\KitVersion;
use Throwable;

/**
 * Pemeriksaan kesiapan production, dipakai `php artisan lir-kit:doctor` dan halaman Integrasi: server, dan cara kit
 * terpasang di aplikasi (ability pengaturan, superadmin pertama, akun demo, komponen React).
 */
class SystemHealth
{
    public const HEARTBEAT_KEY = 'lir-kit:scheduler:heartbeat';

    /** Mailer yang tidak mengirim apa pun: boleh untuk mencoba aplikasi, tidak untuk aplikasi yang dipakai orang. */
    public const SILENT_MAILERS = ['log', 'array'];

    /**
     * Domain akun demo yang dibuat `--fresh` dengan kata sandi publik "password". Domain ini dicadangkan (RFC 2606),
     * jadi tidak ada orang sungguhan dengan alamat di sana.
     */
    public const DEMO_DOMAIN = '@example.com';

    public function __construct(
        private QueueWorkerMonitor $worker,
        private AuditTrail $audit,
        private Access $access,
        private KitComponents $components,
    ) {}

    /**
     * Mencatat bahwa scheduler berjalan; kit menjadwalkannya tiap menit.
     */
    public static function heartbeat(): void
    {
        Cache::put(self::HEARTBEAT_KEY, now()->timestamp, now()->addDay());
    }

    /**
     * @return list<array{key: string, label: string, status: 'ok'|'warn'|'fail', detail: string}>
     */
    public function checks(): array
    {
        $production = app()->isProduction();

        $checks = [
            $this->run('env', __('Lingkungan'), fn () => $this->environment($production)),
            $this->run('debug', __('Mode debug'), fn () => $this->debug($production)),
            $this->run('https', 'HTTPS', fn () => $this->https($production)),
            $this->run('cookie', __('Cookie sesi aman'), fn () => $this->cookie($production)),
            $this->run('database', __('Database'), fn () => $this->database($production)),
            $this->run('storage', __('Penyimpanan berkas'), fn () => $this->storage()),
            $this->run('queue', __('Antrean pemrosesan'), fn () => $this->queue($production)),
        ];

        if (config('queue.default') !== 'sync') {
            $checks[] = $this->run('queue_worker', __('Worker antrean'), function () use ($production) {
                ['status' => $status, 'detail' => $detail] = $this->worker->check($production);

                return [$status, $detail];
            });
        }

        $checks[] = $this->run('scheduler', __('Penjadwal (cron)'), fn () => $this->scheduler($production));
        $checks[] = $this->run('mailer', __('Pengiriman email'), fn () => $this->mailer($production));

        if (Features::enabled(Features::NOTIFICATIONS)) {
            $checks[] = $this->run('realtime', __('Notifikasi seketika'), fn () => $this->realtime());
        }

        if (Features::enabled(Features::AUDIT)) {
            $checks[] = $this->run('audit', __('Integritas log audit'), fn () => $this->auditChain());
        }

        $checks[] = $this->run('gate', __('Izin pengaturan'), fn () => $this->settingsAbility());

        // Peran kit hanya menentukan siapa lolos ability bila register_gate menyala; selain itu Gate milik aplikasi.
        if (Features::enabled(Features::ACCESS) && config('lir-kit.register_gate')) {
            $checks[] = $this->run('superadmin', __('Superadmin'), fn () => $this->superadmin());
        }

        $checks[] = $this->run('demo', __('Akun demo'), fn () => $this->demoAccounts($production));

        // Aplikasi boleh hanya memakai backend, tanpa berkas React kit.
        if ($this->components->installed()) {
            $checks[] = $this->run('components', __('Komponen React kit'), fn () => $this->componentVersion());
        }

        return $checks;
    }

    /**
     * Satu pemeriksaan yang rusak dilaporkan gagal dan yang lain tetap berjalan.
     *
     * @param  callable(): array{0: 'ok'|'warn'|'fail', 1: string}  $check
     * @return array{key: string, label: string, status: 'ok'|'warn'|'fail', detail: string}
     */
    private function run(string $key, string $label, callable $check): array
    {
        try {
            [$status, $detail] = $check();
        } catch (Throwable $e) {
            report($e);
            [$status, $detail] = ['fail', __('Tidak dapat diperiksa: :error', ['error' => mb_substr($e->getMessage(), 0, 120)])];
        }

        return compact('key', 'label', 'status', 'detail');
    }

    private function environment(bool $production): array
    {
        return [$production ? 'ok' : 'warn', 'APP_ENV='.config('app.env').($production ? '' : ' '.__('(bukan production)'))];
    }

    private function debug(bool $production): array
    {
        return config('app.debug')
            ? [$production ? 'fail' : 'warn', __('APP_DEBUG menyala. Matikan di production agar detail galat tidak bocor.')]
            : ['ok', __('Mati')];
    }

    private function https(bool $production): array
    {
        $secure = str_starts_with((string) config('app.url'), 'https://');

        return [$secure || ! $production ? 'ok' : 'warn', 'APP_URL='.config('app.url')];
    }

    private function cookie(bool $production): array
    {
        if (config('session.secure')) {
            return ['ok', __('SESSION_SECURE_COOKIE aktif')];
        }

        return $production
            ? ['warn', __('Setel SESSION_SECURE_COOKIE=true di production.')]
            : ['ok', __('Tidak wajib di lingkungan lokal.')];
    }

    private function database(bool $production): array
    {
        DB::select('select 1');

        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            return ['fail', __('Terhubung, tetapi migrasi belum dijalankan (php artisan migrate).')];
        }

        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
        $pending = count(array_diff(array_keys($files), $migrator->getRepository()->getRan()));

        return $pending === 0
            ? ['ok', __('Terhubung dan migrasi terbaru terpasang.')]
            : [$production ? 'fail' : 'warn', __('Terhubung, :count migrasi belum dijalankan (php artisan migrate).', ['count' => $pending])];
    }

    private function storage(): array
    {
        $name = (string) config('filesystems.default');
        $disk = Storage::disk($name);
        $writable = $disk->put('.lir-health', 'ok') !== false;

        if ($writable) {
            $disk->delete('.lir-health');
        }

        return $writable
            ? ['ok', __('Disk ":disk" dapat ditulis.', ['disk' => $name])]
            : ['fail', __('Disk ":disk" tidak dapat ditulis. Periksa izin folder storage.', ['disk' => $name])];
    }

    private function queue(bool $production): array
    {
        $name = (string) config('queue.default');

        if ($name === 'sync') {
            return [$production ? 'fail' : 'warn', __('QUEUE_CONNECTION=sync: pekerjaan berjalan di dalam permintaan web. Gunakan database atau redis.')];
        }

        $failer = app('queue.failer');
        $failed = $failer instanceof CountableFailedJobProvider ? $failer->count() : count($failer->all());
        $pending = Queue::connection($name)->size();
        $stale = false;

        // Hanya driver database yang bisa menyebut berapa lama job tertua menunggu.
        if (config("queue.connections.{$name}.driver") === 'database') {
            $stale = DB::connection(config("queue.connections.{$name}.connection"))
                ->table(config("queue.connections.{$name}.table", 'jobs'))
                ->whereNull('reserved_at')
                ->where('available_at', '<', now()->subMinutes(10)->timestamp)
                ->exists();
        }

        $detail = __('Driver :driver; :pending menunggu, :failed gagal.', ['driver' => $name, 'pending' => $pending, 'failed' => $failed]);

        return [
            $stale || $failed > 0 ? 'warn' : 'ok',
            $stale ? $detail.' '.__('Ada pekerjaan tertahan lebih dari 10 menit: pastikan worker berjalan.') : $detail,
        ];
    }

    private function scheduler(bool $production): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);

        if ($beat === null) {
            return [$production ? 'fail' : 'warn', __('Belum terdeteksi. Jalankan "php artisan schedule:work" atau cron schedule:run tiap menit.')];
        }

        return [
            now()->timestamp - (int) $beat < 300 ? 'ok' : ($production ? 'fail' : 'warn'),
            __('Detak terakhir :time.', ['time' => now()->setTimestamp((int) $beat)->diffForHumans()]),
        ];
    }

    /**
     * Notifikasi lonceng seketika (config 'lir-kit.notifications.realtime'). Yang menyala tetapi tidak sampai ke browser
     * lebih membingungkan daripada yang mati, karena loncengnya tampak rusak.
     *
     * @return array{0: 'ok'|'warn'|'fail', 1: string}
     */
    private function realtime(): array
    {
        $realtime = app(Realtime::class);

        if (! $realtime->enabled()) {
            return ['ok', __('Mati: lonceng bertanya sendiri tiap 60 detik.')];
        }

        if ($realtime->silent()) {
            return ['warn', __('Menyala, tetapi BROADCAST_CONNECTION=:driver tidak mengirim apa pun. Isi BROADCAST_CONNECTION=reverb.', ['driver' => $realtime->driver()])];
        }

        // Kunci broadcaster yang belum terbaca menggagalkan pembuatan driver (Pusher menolak kunci null), dan biasanya
        // berarti .env belum diisi atau config masih ter-cache dari sebelum `install:broadcasting`.
        if (! $realtime->configured()) {
            return ['warn', __('Kunci broadcaster :driver belum terbaca (:variables kosong). Isi di .env lalu jalankan php artisan config:clear.', [
                'driver' => $realtime->driver(),
                'variables' => $realtime->missingVariables(),
            ])];
        }

        if (! $realtime->hasAuthRoute()) {
            return ['warn', __('Rute /broadcasting/auth belum ada: jalankan php artisan install:broadcasting --reverb.')];
        }

        return ['ok', __('Menyala lewat :driver; pastikan php artisan reverb:start berjalan.', ['driver' => $realtime->driver()])];
    }

    private function auditChain(): array
    {
        return $this->audit->firstBrokenEntry() === null
            ? ['ok', __('Rantai hash utuh.')]
            : ['fail', __('Rantai hash rusak: ada catatan yang diubah atau dihapus.')];
    }

    /**
     * Mailer yang dipakai, setelah email pengirim yang tersimpan di aplikasi diterapkan.
     */
    private function mailer(bool $production): array
    {
        $mailer = (string) config('mail.default');

        if (! in_array($mailer, self::SILENT_MAILERS, true)) {
            return ['ok', __('Mailer :mailer.', ['mailer' => $mailer])];
        }

        return [
            $production ? 'warn' : 'ok',
            __('Mailer :mailer tidak benar-benar mengirim email (kode masuk, undangan, atur ulang kata sandi). Atur di Pengaturan > Email atau MAIL_MAILER.', ['mailer' => $mailer]),
        ];
    }

    private function settingsAbility(): array
    {
        $ability = (string) config('lir-kit.ability');

        if (Gate::has($ability)) {
            return ['ok', __('Ability :ability terdefinisi.', ['ability' => $ability])];
        }

        if (config('lir-kit.register_gate') && Features::enabled(Features::ACCESS) && $this->access->knows($ability)) {
            return ['ok', __('Ability :ability diberikan lewat peran kit.', ['ability' => $ability])];
        }

        return ['warn', __('Ability :ability belum didefinisikan, jadi semua layar pengaturan tertutup (403). Definisikan Gate di AppServiceProvider.', ['ability' => $ability])];
    }

    private function superadmin(): array
    {
        $count = $this->access->superadminCount();

        return $count > 0
            ? ['ok', __(':count orang memegang peran Superadmin.', ['count' => $count])]
            : ['warn', __('Belum ada Superadmin. Jalankan: php artisan lir-kit:grant email-anda')];
    }

    /**
     * Wajar di mesin lokal, tempat untuk mencoba; di tempat lain menjadi pintu masuk bagi siapa pun.
     */
    private function demoAccounts(bool $production): array
    {
        $count = config('lir-kit.user_model')::query()->where('email', 'like', '%'.self::DEMO_DOMAIN)->count();

        if ($count === 0) {
            return ['ok', __('Tidak ada akun :domain.', ['domain' => self::DEMO_DOMAIN])];
        }

        if (app()->isLocal()) {
            return ['ok', __(':count akun :domain untuk mencoba aplikasi. Hapus sebelum aplikasi dipakai sungguhan.', ['count' => $count, 'domain' => self::DEMO_DOMAIN])];
        }

        return [
            $production ? 'fail' : 'warn',
            __(':count akun :domain masih ada. Akun demo memakai kata sandi yang diketahui umum: hapus sekarang.', ['count' => $count, 'domain' => self::DEMO_DOMAIN]),
        ];
    }

    /**
     * Apakah resources/js/lir-kit terakhir diperbarui oleh versi yang dipasang Composer.
     */
    private function componentVersion(): array
    {
        $recorded = $this->components->manifest()['version'] ?? null;
        $installed = KitVersion::current();

        if ($recorded === null) {
            return ['warn', __('Versi komponen di resources/js/lir-kit belum tercatat. Jalankan: php artisan lir-kit:update')];
        }

        return $recorded === $installed
            ? ['ok', __('Sesuai paket :version.', ['version' => $installed])]
            : ['warn', __('Komponen dari versi :recorded, paket versi :installed. Jalankan: php artisan lir-kit:update', ['recorded' => $recorded, 'installed' => $installed])];
    }
}
