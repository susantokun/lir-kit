<?php

namespace Lir\Kit\Services;

use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Lir\Kit\Models\JobRun;
use Throwable;

/**
 * Mencatat tiap job antrean dan tugas terjadwal ke `lir_job_runs` untuk halaman Antrean & Jadwal. Pencatatan tidak
 * pernah boleh menggagalkan job: galat (mis. tabel belum dimigrasi) ditelan dan pencatatan berhenti sebentar.
 */
class JobRecorder
{
    /** Waktu mulai (microtime) per run yang sedang berjalan di proses ini. */
    private array $started = [];

    /** Setelah galat, pencatatan berhenti sampai waktu ini (detik unix). */
    private int $pausedUntil = 0;

    public static function listen(): void
    {
        Event::listen(JobProcessing::class, fn (JobProcessing $e) => app(self::class)->jobStarted($e->connectionName, $e->job));
        Event::listen(JobProcessed::class, fn (JobProcessed $e) => app(self::class)->jobEnded($e->job, JobRun::DONE));
        Event::listen(JobFailed::class, fn (JobFailed $e) => app(self::class)->jobEnded($e->job, JobRun::FAILED, $e->exception));
        Event::listen(JobReleasedAfterException::class, fn (JobReleasedAfterException $e) => app(self::class)->jobEnded($e->job, JobRun::RELEASED));

        Event::listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $e) => app(self::class)->taskStarted($e->task));
        Event::listen(ScheduledTaskFinished::class, function (ScheduledTaskFinished $e): void {
            // Tugas latar belakang baru selesai saat ScheduledBackgroundTaskFinished.
            if (! $e->task->runInBackground) {
                app(self::class)->taskEnded($e->task, $e->task->exitCode ? JobRun::FAILED : JobRun::DONE);
            }
        });
        Event::listen(ScheduledBackgroundTaskFinished::class, fn (ScheduledBackgroundTaskFinished $e) => app(self::class)->taskEnded($e->task, $e->task->exitCode ? JobRun::FAILED : JobRun::DONE));
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $e) => app(self::class)->taskEnded($e->task, JobRun::FAILED, $e->exception));
        Event::listen(ScheduledTaskSkipped::class, fn (ScheduledTaskSkipped $e) => app(self::class)->taskSkipped($e->task));
    }

    /**
     * Nama tugas seperti `schedule:list`: deskripsinya, atau perintahnya tanpa path PHP dan artisan.
     */
    public static function taskName(ScheduledEvent $task): string
    {
        if (is_string($task->description) && $task->description !== '') {
            return $task->description;
        }

        if ($task instanceof CallbackEvent || ! is_string($task->command)) {
            return 'Closure';
        }

        $command = str_replace([Artisan::phpBinary(), Artisan::artisanBinary()], ['php', 'artisan'], $task->command);

        return trim((string) preg_replace(['#[\'"]#', '#^php artisan #'], ['', ''], $command));
    }

    /**
     * Sidik tugas yang sama di daftar jadwal dan di riwayatnya.
     */
    public static function taskKey(ScheduledEvent $task): string
    {
        return substr(sha1($task->getExpression().'|'.self::taskName($task)), 0, 40);
    }

    public function jobStarted(string $connection, Job $job): void
    {
        $this->safely(function () use ($connection, $job): void {
            $key = $this->jobKey($job);
            $this->started['job:'.$key] = microtime(true);

            JobRun::query()->create([
                'kind' => 'job',
                'key' => $key,
                'name' => Str::limit($job->resolveName(), 250, ''),
                'connection' => Str::limit($connection, 64, ''),
                'queue' => Str::limit((string) $job->getQueue(), 128, ''),
                'status' => JobRun::RUNNING,
                'attempt' => max(1, $job->attempts()),
                'started_at' => now(),
            ]);
        });
    }

    public function jobEnded(Job $job, string $status, ?Throwable $exception = null): void
    {
        $this->safely(fn () => $this->finish('job', $this->jobKey($job), $status, $exception));
    }

    public function taskStarted(ScheduledEvent $task): void
    {
        $this->safely(function () use ($task): void {
            $key = self::taskKey($task);
            $this->started['task:'.$key] = microtime(true);

            JobRun::query()->create([
                'kind' => 'task',
                'key' => $key,
                'name' => Str::limit(self::taskName($task), 250, ''),
                'status' => JobRun::RUNNING,
                'started_at' => now(),
            ]);
        });
    }

    public function taskEnded(ScheduledEvent $task, string $status, ?Throwable $exception = null): void
    {
        $this->safely(fn () => $this->finish('task', self::taskKey($task), $status, $exception));
    }

    public function taskSkipped(ScheduledEvent $task): void
    {
        // Tugas yang dinonaktifkan tidak memenuhi riwayat tiap kali gilirannya tiba.
        if (app(TaskControl::class)->isPaused($task)) {
            return;
        }

        $this->safely(fn () => JobRun::query()->create([
            'kind' => 'task',
            'key' => self::taskKey($task),
            'name' => Str::limit(self::taskName($task), 250, ''),
            'status' => JobRun::SKIPPED,
            'started_at' => now(),
            'finished_at' => now(),
            'duration_ms' => 0,
        ]));
    }

    private function finish(string $kind, string $key, string $status, ?Throwable $exception): void
    {
        $run = JobRun::query()
            ->where('kind', $kind)
            ->where('key', $key)
            ->where('status', JobRun::RUNNING)
            ->latest('started_at')
            ->first();

        if ($run === null) {
            return;
        }

        $began = $this->started[$kind.':'.$key] ?? null;
        unset($this->started[$kind.':'.$key]);

        $run->forceFill([
            'status' => $status,
            'finished_at' => now(),
            'duration_ms' => $began !== null
                ? (int) round((microtime(true) - $began) * 1000)
                : (int) max(0, $run->started_at->diffInMilliseconds(now())),
            'exception' => $exception === null ? null : Str::limit($exception::class.': '.$exception->getMessage(), 2000),
        ])->save();
    }

    private function jobKey(Job $job): string
    {
        return Str::limit((string) ($job->uuid() ?? $job->getJobId()), 64, '');
    }

    private function safely(callable $record): void
    {
        if (time() < $this->pausedUntil) {
            return;
        }

        try {
            $record();
        } catch (Throwable) {
            $this->pausedUntil = time() + 60;
        }
    }
}
