<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Menentukan apakah queue worker berjalan dan apakah menjalankan kode terbaru. Worker memuat kode sekali saat mulai,
 * jadi setelah ada perubahan (atau .env baru) tetap menjalankan versi lama sampai di-restart.
 */
class QueueWorkerMonitor
{
    public const KEY = 'lir-kit:queue:worker';

    /** Worker yang tidak terdengar selama ini dianggap berhenti. */
    public const SILENT_AFTER_SECONDS = 120;

    /** Detak ditulis paling sering sekali dalam rentang ini per worker, agar cache tidak dipanggil di setiap poll. */
    private const BEAT_EVERY_SECONDS = 10;

    private static int $lastBeat = 0;

    /**
     * Dipanggil dari loop worker; waktu mulai proses dibandingkan dengan versi kode.
     */
    public function beat(): void
    {
        if (time() - self::$lastBeat < self::BEAT_EVERY_SECONDS) {
            return;
        }

        self::$lastBeat = time();

        // Cache yang mati tidak boleh menghentikan worker.
        rescue(fn () => Cache::put(self::KEY, ['at' => time(), 'started' => (int) ($_SERVER['REQUEST_TIME'] ?? time()), 'pid' => getmypid()], now()->addHour()), null, false);
    }

    /**
     * @return array{status: 'ok'|'warn'|'fail', detail: string}
     */
    public function check(bool $production): array
    {
        $beat = Cache::get(self::KEY);

        if (! is_array($beat) || time() - (int) $beat['at'] > self::SILENT_AFTER_SECONDS) {
            return [
                'status' => $production ? 'fail' : 'warn',
                'detail' => __('Tidak ada worker antrean yang aktif. Jalankan "php artisan queue:work".'),
            ];
        }

        $changed = $this->codeChangedAt();

        if ($changed > (int) $beat['started']) {
            return [
                'status' => 'warn',
                'detail' => __('Worker (PID :pid) berjalan sejak :started, sebelum kode terakhir diubah (:changed). Jalankan "php artisan queue:restart".', [
                    'pid' => $beat['pid'],
                    'started' => now()->setTimestamp((int) $beat['started'])->diffForHumans(),
                    'changed' => now()->setTimestamp($changed)->diffForHumans(),
                ]),
            ];
        }

        return ['status' => 'ok', 'detail' => __('Worker (PID :pid) aktif, detak terakhir :time.', ['pid' => $beat['pid'], 'time' => now()->setTimestamp((int) $beat['at'])->diffForHumans()])];
    }

    /**
     * Waktu terakhir kode yang akan dimuat worker berubah: berkas PHP terbaru aplikasi, config dan rutenya, atau .env.
     */
    private function codeChangedAt(): int
    {
        return (int) Cache::remember('lir-kit:queue:code-changed-at', 60, function (): int {
            $newest = file_exists(base_path('.env')) ? (int) filemtime(base_path('.env')) : 0;

            foreach (['app', 'config', 'routes', 'bootstrap'] as $folder) {
                if (! is_dir(base_path($folder))) {
                    continue;
                }

                foreach (File::allFiles(base_path($folder)) as $file) {
                    // bootstrap/cache ditulis ulang oleh Laravel sendiri, itu bukan perubahan kode.
                    if ($file->getExtension() === 'php' && ! str_starts_with($file->getRelativePathname(), 'cache')) {
                        $newest = max($newest, $file->getMTime());
                    }
                }
            }

            return $newest;
        });
    }
}
