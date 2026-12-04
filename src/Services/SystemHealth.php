<?php

namespace Lir\Kit\Services;

use Illuminate\Queue\Failed\CountableFailedJobProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Lir\Kit\Features;
use Throwable;

/**
 * Production readiness checks, shared by `php artisan lir-kit:doctor` and the Integrations page.
 */
class SystemHealth
{
    public const HEARTBEAT_KEY = 'lir-kit:scheduler:heartbeat';

    public function __construct(private QueueWorkerMonitor $worker, private AuditTrail $audit) {}

    /**
     * Records that the scheduler ran; the kit schedules this every minute.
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

        if (Features::enabled(Features::AUDIT)) {
            $checks[] = $this->run('audit', __('Integritas log audit'), fn () => $this->auditChain());
        }

        return $checks;
    }

    /**
     * One broken check is reported as failed and the others still run.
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

        // Only the database driver can say how long the oldest job has been waiting.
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

    private function auditChain(): array
    {
        return $this->audit->firstBrokenEntry() === null
            ? ['ok', __('Rantai hash utuh.')]
            : ['fail', __('Rantai hash rusak: ada catatan yang diubah atau dihapus.')];
    }
}
