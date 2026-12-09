<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Lir\Kit\Services\JobRecorder;
use Lir\Kit\Services\TaskControl;
use Throwable;

/**
 * Menjalankan satu tugas terjadwal sekarang juga; dipanggil tombol Jalankan di Antrean & Jadwal. Hasilnya tercatat di
 * riwayat seperti jalan biasa.
 */
class ScheduleRunTaskCommand extends Command
{
    protected $signature = 'lir-kit:schedule-run {key : Sidik tugas}';

    protected $description = 'Jalankan satu tugas terjadwal sekarang (dipakai halaman Antrean & Jadwal).';

    protected $hidden = true;

    public function handle(TaskControl $control): int
    {
        $registered = $control->find((string) $this->argument('key'));

        if ($registered === null || ! $control->canRun($registered)) {
            return TaskControl::EXIT_MISSING;
        }

        if ($registered->withoutOverlapping && $registered->mutex->exists($registered)) {
            return TaskControl::EXIT_OVERLAPPING;
        }

        $task = clone $registered;
        // Ditunggu sampai selesai agar hasilnya diketahui.
        $task->runInBackground = false;

        // Jeda acak hanya berguna saat semua instalasi berjalan di menit yang sama.
        if (JobRecorder::taskName($task) === TaskControl::LICENSE_CHECK) {
            $task->createMutexNameUsing($registered->mutexName());
            $task->command = (string) preg_replace('/ --jitter=\d+/', '', (string) $task->command);
        }

        event(new ScheduledTaskStarting($task));
        $began = microtime(true);

        try {
            $task->run($this->laravel);
        } catch (Throwable $e) {
            event(new ScheduledTaskFailed($task, $e));
            report($e);

            return TaskControl::EXIT_FAILED;
        }

        event(new ScheduledTaskFinished($task, round(microtime(true) - $began, 2)));

        return $task->exitCode ? TaskControl::EXIT_FAILED : self::SUCCESS;
    }
}
