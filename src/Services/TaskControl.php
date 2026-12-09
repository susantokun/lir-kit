<?php

namespace Lir\Kit\Services;

use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Lir\Kit\Models\Setting;
use Throwable;

/**
 * Keterangan, jalan manual, dan penonaktifan tugas terjadwal di halaman Antrean & Jadwal. Hanya tugas yang sudah
 * terdaftar di jadwal aplikasi yang bisa disebut (lewat sidiknya); tidak ada perintah bebas dari web.
 */
class TaskControl
{
    public const SETTING = 'schedule';

    public const HEARTBEAT = 'lir-kit-heartbeat';

    public const LICENSE_CHECK = 'lir-kit-license-check';

    /** Kode keluar lir-kit:schedule-run; selain ini berarti prosesnya sendiri yang bermasalah. */
    public const EXIT_FAILED = 20;

    public const EXIT_OVERLAPPING = 21;

    public const EXIT_MISSING = 22;

    /** Lama permintaan web menunggu hasil; tugas yang lebih lama diteruskan di latar belakang. */
    private const WAIT_SECONDS = 20;

    /**
     * @var array<string, array{summary: string, detail: string}>
     */
    private const NOTES = [
        self::HEARTBEAT => [
            'summary' => 'Menandai bahwa penjadwal masih hidup.',
            'detail' => 'Tiap menit menyimpan waktu terakhir penjadwal berjalan. Kesiapan Sistem dan halaman ini membacanya untuk tahu apakah cron masih jalan. Sangat ringan, dan tidak bisa dijalankan manual atau dinonaktifkan karena status penjadwal akan jadi keliru.',
        ],
        'lir-kit-monitor-prune' => [
            'summary' => 'Menghapus riwayat job dan jadwal yang sudah lama.',
            'detail' => 'Menjaga tabel riwayat halaman ini tetap kecil. Lama riwayat disimpan diatur di config lir-kit.monitor.keep_days. Bila dinonaktifkan, riwayat terus menumpuk.',
        ],
        self::LICENSE_CHECK => [
            'summary' => 'Memeriksa license ke server license.',
            'detail' => 'Mengambil perpanjangan atau pencabutan license. Jalankan manual bila license baru diperpanjang dan ingin segera berlaku. Dilewati otomatis bila license belum dipakai, dan tidak bisa dinonaktifkan dari sini.',
        ],
        'lir-kit:notify' => [
            'summary' => 'Mengirim pengingat langganan dan license.',
            'detail' => 'Membuat notifikasi untuk langganan dan license yang hampir habis, lalu membersihkan notifikasi lama. Bila dinonaktifkan, pengingat tidak terkirim.',
        ],
        'lir-kit:audit-verify' => [
            'summary' => 'Memeriksa keutuhan log audit.',
            'detail' => 'Memastikan tidak ada baris log audit yang diubah atau dihapus diam-diam. Tugas ini gagal bila rantainya rusak.',
        ],
    ];

    /**
     * Semua tugas terjadwal. Jadwal aplikasi (routes/console.php, withSchedule) baru terdaftar saat konsol dimuat.
     *
     * @return Collection<int, ScheduledEvent>
     */
    public function events(): Collection
    {
        // Jadwal yang sudah terdaftar tetap dipakai walau ada perintah yang gagal dimuat.
        rescue(fn () => app(ConsoleKernel::class)->all(), null, false);

        return collect(app(Schedule::class)->events());
    }

    /**
     * Tugas dengan sidik ini, atau null bila tidak ada. Beberapa closure tanpa nama bisa bersidik sama: tidak ada yang
     * dipilih, agar tidak salah menjalankan.
     */
    public function find(string $key): ?ScheduledEvent
    {
        $matches = $this->events()->filter(fn (ScheduledEvent $event) => JobRecorder::taskKey($event) === $key);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function canRun(ScheduledEvent $event): bool
    {
        return JobRecorder::taskName($event) !== self::HEARTBEAT && $event->runsInEnvironment(app()->environment());
    }

    public function canPause(ScheduledEvent $event): bool
    {
        return ! in_array(JobRecorder::taskName($event), [self::HEARTBEAT, self::LICENSE_CHECK], true);
    }

    /**
     * Keterangan satu tugas: config 'lir-kit.monitor.tasks', lalu bawaan kit, lalu deskripsi perintahnya.
     *
     * @return array{summary: ?string, detail: ?string}
     */
    public function describe(string $name): array
    {
        $command = explode(' ', $name)[0];
        $custom = (array) config('lir-kit.monitor.tasks', []);
        $note = $custom[$name] ?? $custom[$command] ?? self::NOTES[$name] ?? self::NOTES[$command] ?? null;

        if (is_string($note)) {
            $note = ['summary' => $note];
        }

        if (! is_array($note)) {
            $registered = rescue(fn () => app(ConsoleKernel::class)->all(), [], false);
            $note = ['summary' => isset($registered[$command]) ? $registered[$command]->getDescription() : null];
        }

        return [
            'summary' => filled($note['summary'] ?? null) ? __($note['summary']) : null,
            'detail' => filled($note['detail'] ?? null) ? __($note['detail']) : null,
        ];
    }

    /**
     * Tugas yang dinonaktifkan, per sidik.
     *
     * @return array<string, array{name: string, by: ?string, at: string}>
     */
    public function paused(): array
    {
        return (array) (Setting::read(self::SETTING)['paused'] ?? []);
    }

    /**
     * Galat pembacaan (mis. tabel belum dimigrasi) tidak boleh menghentikan jadwal.
     */
    public function isPaused(ScheduledEvent $event): bool
    {
        return (bool) rescue(fn () => $this->canPause($event) && isset($this->paused()[JobRecorder::taskKey($event)]), false, false);
    }

    public function pause(ScheduledEvent $event, ?string $by): void
    {
        $this->save([JobRecorder::taskKey($event) => [
            'name' => JobRecorder::taskName($event),
            'by' => $by,
            'at' => now()->toIso8601String(),
        ]] + $this->paused());
    }

    public function resume(string $key): void
    {
        $this->save(array_diff_key($this->paused(), [$key => true]));
    }

    /**
     * Dipasang saat schedule:run mulai: tugas yang dinonaktifkan dilewati.
     */
    public function guard(Schedule $schedule): void
    {
        foreach ($schedule->events() as $event) {
            $event->skip(fn (): bool => $this->isPaused($event));
        }
    }

    /**
     * Menjalankan tugas sekarang di proses konsol tersendiri, sama seperti penjadwal: tanpa pengguna, perusahaan, atau
     * batas waktu dari permintaan web.
     *
     * @return array{status: 'done'|'running'|'failed'|'overlapping'|'error', code: ?int}
     */
    public function run(string $key): array
    {
        ignore_user_abort(true);
        set_time_limit(0);

        $windows = PHP_OS_FAMILY === 'Windows';

        try {
            $process = Process::path(base_path())
                ->forever()
                ->quietly()
                ->env($windows ? $this->windowsEnvironment() : [])
                // Di Linux proses tetap hidup setelah permintaan selesai. Di Windows opsi ini membuka jendela baru, jadi ditunggu.
                ->options($windows ? [] : ['create_new_console' => true])
                ->start(Artisan::formatCommandString('lir-kit:schedule-run '.$key));

            $until = microtime(true) + self::WAIT_SECONDS;

            while ($process->running()) {
                if (! $windows && microtime(true) >= $until) {
                    return ['status' => 'running', 'code' => null];
                }

                usleep(100_000);
            }

            $code = $process->wait()->exitCode();
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'error', 'code' => null];
        }

        return ['status' => match ($code) {
            0 => 'done',
            self::EXIT_FAILED => 'failed',
            self::EXIT_OVERLAPPING => 'overlapping',
            default => 'error',
        }, 'code' => $code];
    }

    /**
     * Variabel sistem yang tidak diteruskan server web ke proses anak. Tanpa SystemRoot koneksi jaringan (MySQL) gagal,
     * dan tanpa TEMP berkas sementara ditulis ke folder Windows.
     *
     * @return array<string, string>
     */
    private function windowsEnvironment(): array
    {
        $root = getenv('SystemRoot') ?: 'C:\Windows';
        $temp = getenv('TEMP') ?: storage_path('framework/cache');

        return array_filter([
            'SystemRoot' => $root,
            'windir' => $root,
            'TEMP' => $temp,
            'TMP' => $temp,
            'PATH' => (string) getenv('PATH'),
            'COMSPEC' => (string) getenv('COMSPEC'),
            'USERPROFILE' => (string) getenv('USERPROFILE'),
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * @param  array<string, array{name: string, by: ?string, at: string}>  $paused
     */
    private function save(array $paused): void
    {
        Setting::query()->updateOrCreate(['key' => self::SETTING], ['value' => ['paused' => $paused]]);
        Cache::forget('lir-kit:setting:'.self::SETTING);
    }
}
