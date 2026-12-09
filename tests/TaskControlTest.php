<?php

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Models\JobRun;
use Lir\Kit\Services\JobRecorder;
use Lir\Kit\Services\QueueMonitor;
use Lir\Kit\Services\TaskControl;
use Lir\Kit\Tests\TestUser;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

beforeEach(function () {
    app()->setLocale('id');
    Cache::forget(QueueMonitor::TASKS_CACHE);
    $this->ran = 0;
    $this->task = app(Schedule::class)->call(function () {
        $this->ran++;
    })->name('uji-tugas')->everyMinute();
    $this->key = JobRecorder::taskKey($this->task);
});

function kitTask(string $name): ScheduledEvent
{
    return collect(app(Schedule::class)->events())->first(fn (ScheduledEvent $event) => JobRecorder::taskName($event) === $name);
}

function listedTask(string $name): array
{
    return collect(test()->getJson('/lir-kit/monitor/tasks')->assertOk()->json('data'))->firstWhere('name', $name);
}

/** Yang terjadi tiap menit di server: schedule:run mulai, lalu menjalankan yang sudah waktunya. */
function runScheduler(): void
{
    event(new CommandStarting('schedule:run', new ArrayInput([]), new NullOutput));
    test()->artisan('schedule:run');
}

it('keeps the task actions for those who may watch the queue', function (string $method, string $action) {
    Process::fake();
    $url = "/lir-kit/monitor/tasks/{$this->key}/{$action}";

    $this->json($method, $url)->assertUnauthorized();
    $this->actingAs(TestUser::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.test']))->json($method, $url)->assertForbidden();

    Process::assertNothingRan();
    expect(app(TaskControl::class)->paused())->toBe([]);
})->with([['POST', 'run'], ['POST', 'pause'], ['DELETE', 'pause']]);

it('explains its own tasks, artisan commands and the ones the application describes', function () {
    config(['lir-kit.monitor.tasks' => ['uji-tugas' => ['summary' => 'Menghitung stok.', 'detail' => 'Dari semua gudang.']]]);
    app(Schedule::class)->command('cache:clear')->daily();
    app(Schedule::class)->call(fn () => null)->name('tanpa-keterangan')->daily();
    $this->actingAs($this->manager());

    expect(listedTask(TaskControl::HEARTBEAT)['summary'])->toBe('Menandai bahwa penjadwal masih hidup.')
        ->and(listedTask('uji-tugas'))->toMatchArray(['summary' => 'Menghitung stok.', 'detail' => 'Dari semua gudang.'])
        ->and(listedTask('cache:clear')['summary'])->not->toBeEmpty()
        ->and(listedTask('tanpa-keterangan')['summary'])->toBeNull();
});

it('stops a disabled task until it is enabled again, without filling the history', function () {
    $this->travelTo(now()->setTime(10, 1));
    $this->actingAs($this->manager())->postJson("/lir-kit/monitor/tasks/{$this->key}/pause")->assertOk();

    expect(listedTask('uji-tugas'))->toMatchArray(['next_run_at' => null])
        ->and(listedTask('uji-tugas')['paused']['by'])->toBe(auth()->user()->name);

    runScheduler();
    expect($this->ran)->toBe(0)
        ->and(JobRun::query()->where('key', $this->key)->count())->toBe(0);

    $this->deleteJson("/lir-kit/monitor/tasks/{$this->key}/pause")->assertOk();
    runScheduler();

    expect($this->ran)->toBe(1)
        ->and(listedTask('uji-tugas')['paused'])->toBeNull()
        ->and(AuditLog::query()->whereIn('action', ['nonaktifkan_jadwal', 'aktifkan_jadwal'])->orderBy('id')->pluck('action')->all())->toBe(['nonaktifkan_jadwal', 'aktifkan_jadwal']);
});

it('keeps the schedule running when the settings cannot be read', function () {
    $this->travelTo(now()->setTime(10, 1));
    Cache::forget('lir-kit:setting:'.TaskControl::SETTING);
    Schema::drop(config('lir-kit.tables.settings'));

    runScheduler();

    expect($this->ran)->toBe(1);
});

it('never disables the heartbeat or the license check', function (string $name) {
    $key = JobRecorder::taskKey(kitTask($name));

    $this->actingAs($this->manager())->postJson("/lir-kit/monitor/tasks/{$key}/pause")->assertUnprocessable();

    expect(app(TaskControl::class)->paused())->toBe([])
        ->and(listedTask($name)['can_pause'])->toBeFalse();
})->with([TaskControl::HEARTBEAT, TaskControl::LICENSE_CHECK]);

it('does not run the heartbeat by hand, which would make a dead scheduler look alive', function () {
    Process::fake();
    $key = JobRecorder::taskKey(kitTask(TaskControl::HEARTBEAT));

    $this->actingAs($this->manager())->postJson("/lir-kit/monitor/tasks/{$key}/run")->assertUnprocessable();

    Process::assertNothingRan();
});

it('runs a task in its own console process and answers with the outcome', function (int $exit, int $status, string $outcome) {
    Process::fake(['*' => Process::result(exitCode: $exit)]);

    $this->actingAs($this->manager())->postJson("/lir-kit/monitor/tasks/{$this->key}/run")
        ->assertStatus($status)
        ->assertJsonPath('status', $outcome);

    Process::assertRan(fn ($process) => str_ends_with($process->command, 'lir-kit:schedule-run '.$this->key));
    expect(AuditLog::query()->where('action', 'jalankan_jadwal')->value('entity_id'))->toBe($this->key);
})->with([
    'done' => [0, 200, 'done'],
    'failed' => [TaskControl::EXIT_FAILED, 422, 'failed'],
    'already running' => [TaskControl::EXIT_OVERLAPPING, 409, 'overlapping'],
    'no php' => [127, 500, 'error'],
]);

it('runs nothing for a key that is not on the schedule or that several tasks share', function () {
    Process::fake();
    $twin = app(Schedule::class)->call(fn () => null)->daily();
    app(Schedule::class)->call(fn () => null)->daily();

    $this->actingAs($this->manager())->postJson('/lir-kit/monitor/tasks/migrate:fresh/run')->assertNotFound();
    $this->postJson('/lir-kit/monitor/tasks/'.JobRecorder::taskKey($twin).'/run')->assertNotFound();

    Process::assertNothingRan();
    expect(listedTask('Closure'))->toMatchArray(['can_run' => false, 'can_pause' => false]);
});

it('records a manual run like a scheduled one', function () {
    $this->artisan('lir-kit:schedule-run', ['key' => $this->key])->assertExitCode(0);

    expect($this->ran)->toBe(1)
        ->and(JobRun::query()->where('key', $this->key)->sole()->status)->toBe(JobRun::DONE);
});

it('records the error of a manual run that fails', function () {
    $task = app(Schedule::class)->call(fn () => throw new RuntimeException('Gudang tidak menjawab'))->name('uji-gagal')->daily();

    $this->artisan('lir-kit:schedule-run', ['key' => JobRecorder::taskKey($task)])->assertExitCode(TaskControl::EXIT_FAILED);

    expect(JobRun::query()->where('name', 'uji-gagal')->sole())
        ->status->toBe(JobRun::FAILED)
        ->exception->toBe('RuntimeException: Gudang tidak menjawab');
});

it('does not start a task that may not overlap while it is running', function () {
    $this->task->withoutOverlapping();
    $this->task->mutex->create($this->task);

    $this->artisan('lir-kit:schedule-run', ['key' => $this->key])->assertExitCode(TaskControl::EXIT_OVERLAPPING);

    expect($this->ran)->toBe(0);
});

it('does not run a task outside the environments it is limited to', function () {
    $this->task->environments(['production']);

    $this->artisan('lir-kit:schedule-run', ['key' => $this->key])->assertExitCode(TaskControl::EXIT_MISSING);

    expect($this->ran)->toBe(0);
});

it('leaves the buttons usable while the page keeps refreshing itself', function () {
    Process::fake();
    $this->actingAs($this->manager());

    foreach (range(1, 15) as $ignored) {
        $this->getJson('/lir-kit/monitor')->assertOk();
    }

    $this->postJson("/lir-kit/monitor/tasks/{$this->key}/run")->assertOk();
    $this->deleteJson('/lir-kit/monitor/failed')->assertOk();
});
