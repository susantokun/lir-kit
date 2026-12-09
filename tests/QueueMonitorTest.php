<?php

use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Models\JobRun;
use Lir\Kit\Services\QueueMonitor;
use Lir\Kit\Tests\TestUser;

class MonitoredJob implements ShouldQueue
{
    use Dispatchable;

    public function __construct(public bool $fail = false) {}

    public function handle(): void
    {
        if ($this->fail) {
            throw new RuntimeException('Gudang tidak menjawab');
        }
    }
}

/**
 * Antrean database dengan tabel jobs dan failed_jobs, seperti aplikasi sungguhan.
 */
function monitoredQueue(): void
{
    config([
        'queue.default' => 'database',
        'queue.connections.database.connection' => null,
        'queue.failed' => ['driver' => 'database-uuids', 'database' => 'testing', 'table' => 'failed_jobs'],
    ]);

    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    Schema::create('failed_jobs', function (Blueprint $table) {
        $table->id();
        $table->string('uuid')->unique();
        $table->text('connection');
        $table->text('queue');
        $table->longText('payload');
        $table->longText('exception');
        $table->timestamp('failed_at')->useCurrent();
    });
}

function failedJob(string $name = 'App\\Jobs\\KirimFaktur'): string
{
    $uuid = (string) Str::uuid();

    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => $name, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'attempts' => 3, 'data' => []]),
        'exception' => "RuntimeException: Gudang tidak menjawab\n#0 /app/Jobs/KirimFaktur.php(20)",
        'failed_at' => now(),
    ]);

    return $uuid;
}

it('keeps the monitor for those who may see the readiness checks', function () {
    $this->getJson('/lir-kit/monitor')->assertUnauthorized();

    $this->actingAs(TestUser::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.test']))
        ->getJson('/lir-kit/monitor')
        ->assertForbidden();

    $this->actingAs($this->manager())->getJson('/lir-kit/monitor')->assertOk()->assertJsonPath('connection', 'sync');
});

it('records each job with its duration and counts it in the last day', function () {
    MonitoredJob::dispatch();

    $run = JobRun::query()->sole();
    expect($run->kind)->toBe('job')
        ->and($run->name)->toBe(MonitoredJob::class)
        ->and($run->status)->toBe(JobRun::DONE)
        ->and($run->duration_ms)->toBeInt();

    $this->actingAs($this->manager())->getJson('/lir-kit/monitor')
        ->assertOk()
        ->assertJsonPath('totals.processed', 1)
        ->assertJsonPath('totals.failed', 0)
        ->assertJsonPath('top.0.name', MonitoredJob::class)
        ->assertJsonPath('chart.23.done', 1);
});

it('records a failing job with its error', function () {
    expect(fn () => MonitoredJob::dispatch(true))->toThrow(RuntimeException::class);

    $run = JobRun::query()->sole();
    expect($run->status)->toBe(JobRun::FAILED)
        ->and($run->exception)->toBe('RuntimeException: Gudang tidak menjawab');

    $this->actingAs($this->manager())->getJson('/lir-kit/monitor/runs?status=failed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.exception', 'RuntimeException: Gudang tidak menjawab');
});

it('never lets the recording stop a job, even without its table', function () {
    Schema::drop(config('lir-kit.tables.job_runs'));

    MonitoredJob::dispatch();
})->throwsNoExceptions();

it('shows what waits in the queue and the jobs that failed', function () {
    monitoredQueue();
    MonitoredJob::dispatch();
    failedJob();

    $this->actingAs($this->manager())->getJson('/lir-kit/monitor')
        ->assertOk()
        ->assertJsonPath('queues.0.name', 'default')
        ->assertJsonPath('queues.0.pending', 1)
        ->assertJsonPath('failed', 1);

    $this->getJson('/lir-kit/monitor/failed')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('items.0.name', 'App\\Jobs\\KirimFaktur')
        ->assertJsonPath('items.0.message', 'RuntimeException: Gudang tidak menjawab')
        ->assertJsonPath('items.0.attempts', 3);
});

it('puts a failed job back on its queue, and keeps that in the audit log', function () {
    monitoredQueue();
    $uuid = failedJob();

    $this->actingAs($this->manager())->postJson("/lir-kit/monitor/failed/{$uuid}/retry")->assertOk();

    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'ulang_job_gagal')->value('entity_id'))->toBe($uuid);
});

it('deletes one failed job or all of them', function () {
    monitoredQueue();
    $first = failedJob();
    failedJob('App\\Jobs\\Lain');

    $this->actingAs($this->manager())->deleteJson("/lir-kit/monitor/failed/{$first}")->assertOk();
    expect(DB::table('failed_jobs')->count())->toBe(1);

    $this->deleteJson('/lir-kit/monitor/failed')->assertOk();
    expect(DB::table('failed_jobs')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'hapus_job_gagal')->count())->toBe(2);
});

it('answers not found for a failed job that is gone', function () {
    monitoredQueue();

    $this->actingAs($this->manager())->postJson('/lir-kit/monitor/failed/tidak-ada/retry')->assertNotFound();
    $this->deleteJson('/lir-kit/monitor/failed/tidak-ada')->assertNotFound();
});

it('lists the scheduled tasks with their next and last run', function () {
    Cache::forget(QueueMonitor::TASKS_CACHE);
    $task = app(Schedule::class)->command('inspire')->hourlyAt(15);

    event(new ScheduledTaskStarting($task));
    event(new ScheduledTaskFinished($task, 0.2));

    $listed = collect($this->actingAs($this->manager())->getJson('/lir-kit/monitor/tasks')->assertOk()->json('data'))
        ->firstWhere('name', 'inspire');

    expect($listed['expression'])->toBe('15 * * * *')
        ->and($listed['next_run_at'])->not->toBeNull()
        ->and($listed['runs_24h'])->toBe(1)
        ->and($listed['last']['status'])->toBe(JobRun::DONE);
});

it('refuses a filter it does not know', function () {
    $this->actingAs($this->manager())->getJson('/lir-kit/monitor/runs?status=hilang')->assertUnprocessable();
});

it('forgets runs older than the days it keeps', function () {
    config(['lir-kit.monitor.keep_days' => 7]);
    JobRun::query()->create(['kind' => 'job', 'key' => 'lama', 'name' => 'Lama', 'status' => JobRun::DONE, 'started_at' => now()->subDays(8)]);
    JobRun::query()->create(['kind' => 'job', 'key' => 'baru', 'name' => 'Baru', 'status' => JobRun::DONE, 'started_at' => now()->subDays(6)]);

    expect(app(QueueMonitor::class)->prune())->toBe(1)
        ->and(JobRun::query()->pluck('key')->all())->toBe(['baru']);
});
