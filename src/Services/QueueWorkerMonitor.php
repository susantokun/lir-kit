<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Tells whether a queue worker is running and whether it is running the current code. A worker loads the code once
 * when it starts, so after a change (or a new .env) it keeps running the old version until it is restarted.
 */
class QueueWorkerMonitor
{
    public const KEY = 'lir-kit:queue:worker';

    /** A worker that has not been heard from for this long is taken to be stopped. */
    public const SILENT_AFTER_SECONDS = 120;

    /** Beats are written at most this often per worker, so the cache is not hit on every poll. */
    private const BEAT_EVERY_SECONDS = 10;

    private static int $lastBeat = 0;

    /**
     * Called from the worker's own loop; the process start time is what the code version is compared against.
     */
    public function beat(): void
    {
        if (time() - self::$lastBeat < self::BEAT_EVERY_SECONDS) {
            return;
        }

        self::$lastBeat = time();

        // A cache that is down must not stop the worker.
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
     * When the code a worker would load last changed: the newest PHP file of the application, its configuration and routes, or .env.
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
                    // bootstrap/cache is rewritten by Laravel itself, which is not a code change.
                    if ($file->getExtension() === 'php' && ! str_starts_with($file->getRelativePathname(), 'cache')) {
                        $newest = max($newest, $file->getMTime());
                    }
                }
            }

            return $newest;
        });
    }
}
