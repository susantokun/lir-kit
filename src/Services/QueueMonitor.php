<?php

namespace Lir\Kit\Services;

use Cron\CronExpression;
use DateTimeZone;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\Failed\CountableFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Lir\Kit\Models\JobRun;
use Throwable;

/**
 * Data halaman Antrean & Jadwal: status worker dan penjadwal, isi tiap antrean, statistik dan riwayat job (dari
 * JobRecorder), job gagal (failed_jobs milik Laravel), dan daftar tugas terjadwal.
 */
class QueueMonitor
{
    public const TASKS_CACHE = 'lir-kit:monitor:tasks:2';

    /** Penjadwal yang tidak berdetak selama ini dianggap berhenti (detaknya tiap menit). */
    private const SCHEDULER_SILENT_AFTER = 150;

    public function __construct(private QueueWorkerMonitor $worker, private TaskControl $control) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $connection = (string) config('queue.default');
        $since = now()->subDay();

        return [
            'connection' => $connection,
            'driver' => (string) config("queue.connections.{$connection}.driver", $connection),
            'recording' => (bool) config('lir-kit.monitor.record'),
            'keep_days' => (int) config('lir-kit.monitor.keep_days', 7),
            'worker' => $this->workerStatus($connection),
            'scheduler' => $this->schedulerStatus(),
            'queues' => $this->queues($connection),
            'totals' => $this->totals($since),
            'chart' => $this->chart(),
            'top' => $this->top($since),
            'failed' => $this->failedCount(),
            'now' => now()->toIso8601String(),
        ];
    }

    /**
     * Riwayat terbaru, bisa disaring; `before` (id) untuk halaman berikutnya.
     *
     * @param  array{kind?: ?string, status?: ?string, search?: ?string, before?: ?int}  $filters
     * @return list<array<string, mixed>>
     */
    public function runs(array $filters, int $limit = 40): array
    {
        return JobRun::query()
            ->when($filters['kind'] ?? null, fn ($q, string $kind) => $q->where('kind', $kind))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn ($q, string $search) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when($filters['before'] ?? null, fn ($q, int $before) => $q->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (JobRun $run) => [
                'id' => $run->id,
                'kind' => $run->kind,
                'name' => $run->name,
                'connection' => $run->connection,
                'queue' => $run->queue,
                'status' => $run->status,
                'attempt' => $run->attempt,
                'exception' => $run->exception,
                'started_at' => $run->started_at?->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
                'duration_ms' => $run->duration_ms,
            ])
            ->all();
    }

    /**
     * Job gagal terbaru dari failed_jobs Laravel, dengan pesan galat dan potongan jejaknya.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function failed(int $limit = 50): array
    {
        $table = $this->failedTable();
        $rows = $table !== null
            ? $table->orderByDesc('failed_at')->limit($limit)->get()->all()
            : array_slice($this->failer()->all(), 0, $limit);

        return [
            'total' => $this->failedCount(),
            'items' => array_map(function (object $row): array {
                $payload = json_decode((string) ($row->payload ?? ''), true);
                $exception = (string) ($row->exception ?? '');

                return [
                    'id' => (string) ($row->uuid ?? $row->id),
                    'name' => is_array($payload) ? (string) ($payload['displayName'] ?? $payload['job'] ?? '?') : '?',
                    'connection' => $row->connection ?? null,
                    'queue' => $row->queue ?? null,
                    'attempts' => is_array($payload) ? (int) ($payload['attempts'] ?? 0) : null,
                    'message' => Str::limit(strtok($exception, "\n") ?: '', 300),
                    'trace' => Str::limit($exception, 4000),
                    'failed_at' => $row->failed_at ? Carbon::parse($row->failed_at)->toIso8601String() : null,
                ];
            }, array_values($rows)),
        ];
    }

    public function failedExists(string $id): bool
    {
        return $this->failer()->find($id) !== null;
    }

    /**
     * Memasukkan lagi job gagal ke antrean ('all' untuk semuanya), lewat `queue:retry` milik Laravel.
     */
    public function retry(string $id): void
    {
        Artisan::call('queue:retry', ['id' => [$id]]);
    }

    public function forget(string $id): bool
    {
        return $this->failer()->forget($id);
    }

    public function flush(): void
    {
        $this->failer()->flush();
    }

    /**
     * Tugas terjadwal aplikasi dengan jalan berikutnya dan hasil terakhirnya.
     *
     * @return list<array<string, mixed>>
     */
    public function tasks(): array
    {
        $tasks = Cache::remember(self::TASKS_CACHE, 60, fn (): array => $this->loadTasks());
        $since = now()->subDay();
        $paused = $this->control->paused();

        return array_map(function (array $task) use ($since, $paused): array {
            $stop = $task['can_pause'] ? ($paused[$task['key']] ?? null) : null;
            $last = JobRun::query()->where('kind', 'task')->where('key', $task['key'])->latest('started_at')->first();
            $counts = JobRun::query()
                ->where('kind', 'task')
                ->where('key', $task['key'])
                ->where('started_at', '>=', $since)
                ->selectRaw('count(*) as total, sum(case when status = ? then 1 else 0 end) as failed', [JobRun::FAILED])
                ->first();

            return $task + $this->control->describe($task['name']) + [
                'paused' => $stop === null ? null : ['by' => $stop['by'] ?? null, 'at' => $stop['at'] ?? null],
                'next_run_at' => $stop === null ? $this->nextRun($task['expression'], $task['timezone']) : null,
                'runs_24h' => (int) ($counts->total ?? 0),
                'failed_24h' => (int) ($counts->failed ?? 0),
                'last' => $last === null ? null : [
                    'status' => $last->status,
                    'started_at' => $last->started_at?->toIso8601String(),
                    'duration_ms' => $last->duration_ms,
                    'exception' => $last->exception,
                ],
            ];
        }, $tasks);
    }

    /**
     * Menghapus riwayat yang lebih tua dari config 'lir-kit.monitor.keep_days'.
     */
    public function prune(): int
    {
        return JobRun::query()->where('started_at', '<', now()->subDays(max(1, (int) config('lir-kit.monitor.keep_days', 7))))->delete();
    }

    /**
     * @return array{status: string, detail: string, last_beat: ?string, pid: ?int}
     */
    private function workerStatus(string $connection): array
    {
        if (config("queue.connections.{$connection}.driver") === 'sync') {
            return ['status' => 'sync', 'detail' => __('Driver sync: job berjalan langsung di dalam permintaan, tanpa worker.'), 'last_beat' => null, 'pid' => null];
        }

        $beat = Cache::get(QueueWorkerMonitor::KEY);
        ['status' => $status, 'detail' => $detail] = $this->worker->check(app()->isProduction());

        return [
            'status' => $status,
            'detail' => $detail,
            'last_beat' => is_array($beat) ? Carbon::createFromTimestamp((int) $beat['at'])->toIso8601String() : null,
            'pid' => is_array($beat) ? (int) $beat['pid'] : null,
        ];
    }

    /**
     * @return array{alive: bool, last_beat: ?string}
     */
    private function schedulerStatus(): array
    {
        $beat = Cache::get(SystemHealth::HEARTBEAT_KEY);

        return [
            'alive' => is_numeric($beat) && time() - (int) $beat <= self::SCHEDULER_SILENT_AFTER,
            'last_beat' => is_numeric($beat) ? Carbon::createFromTimestamp((int) $beat)->toIso8601String() : null,
        ];
    }

    /**
     * Isi tiap antrean: bawaan koneksi, yang disebut di config, dan yang terlihat di riwayat sehari terakhir.
     *
     * @return list<array<string, mixed>>
     */
    private function queues(string $connection): array
    {
        $names = collect([(string) config("queue.connections.{$connection}.queue", 'default')])
            ->merge((array) config('lir-kit.monitor.queues', []))
            ->merge(JobRun::query()->where('kind', 'job')->where('connection', $connection)->where('started_at', '>=', now()->subDay())->distinct()->limit(20)->pluck('queue'))
            ->filter(fn ($name) => is_string($name) && $name !== '')
            ->unique()
            ->values();

        return $names->map(function (string $name) use ($connection): array {
            try {
                $queue = Queue::connection($connection);
                $oldest = $queue->creationTimeOfOldestPendingJob($name);

                return [
                    'name' => $name,
                    'pending' => (int) $queue->pendingSize($name),
                    'delayed' => (int) $queue->delayedSize($name),
                    'reserved' => (int) $queue->reservedSize($name),
                    'oldest_wait' => $oldest === null ? null : max(0, time() - (int) $oldest),
                    'error' => null,
                ];
            } catch (Throwable $e) {
                return ['name' => $name, 'pending' => null, 'delayed' => null, 'reserved' => null, 'oldest_wait' => null, 'error' => Str::limit($e->getMessage(), 160)];
            }
        })->all();
    }

    /**
     * @return array<string, int|float|null>
     */
    private function totals(Carbon $since): array
    {
        $jobs = JobRun::query()->where('kind', 'job')->where('started_at', '>=', $since);
        $counts = (clone $jobs)
            ->selectRaw('status, count(*) as total, avg(duration_ms) as average')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $done = (int) ($counts[JobRun::DONE]->total ?? 0);
        $p95 = $done === 0 ? null : (clone $jobs)->where('status', JobRun::DONE)->orderBy('duration_ms')->offset((int) floor($done * 0.95))->value('duration_ms');
        $tasks = JobRun::query()->where('kind', 'task')->where('started_at', '>=', $since)
            ->selectRaw('count(*) as total, sum(case when status = ? then 1 else 0 end) as failed', [JobRun::FAILED])
            ->first();

        return [
            'processed' => $done,
            'failed' => (int) ($counts[JobRun::FAILED]->total ?? 0),
            'released' => (int) ($counts[JobRun::RELEASED]->total ?? 0),
            'running' => (int) ($counts[JobRun::RUNNING]->total ?? 0),
            'avg_ms' => $done === 0 ? null : (int) round((float) $counts[JobRun::DONE]->average),
            'p95_ms' => $p95 === null ? null : (int) $p95,
            'per_minute' => round(JobRun::query()->where('kind', 'job')->where('status', JobRun::DONE)->where('started_at', '>=', now()->subHour())->count() / 60, 2),
            'tasks' => (int) ($tasks->total ?? 0),
            'tasks_failed' => (int) ($tasks->failed ?? 0),
        ];
    }

    /**
     * 24 jam terakhir per jam: job selesai dan gagal.
     *
     * @return list<array{hour: string, done: int, failed: int}>
     */
    private function chart(): array
    {
        $start = now()->startOfHour()->subHours(23);
        $bucket = $this->hourBucket('started_at');

        $rows = JobRun::query()
            ->where('kind', 'job')
            ->where('started_at', '>=', $start)
            ->whereIn('status', [JobRun::DONE, JobRun::FAILED])
            ->selectRaw("{$bucket} as bucket, status, count(*) as total")
            ->groupBy('bucket', 'status')
            ->get();

        $hours = [];
        for ($i = 0; $i < 24; $i++) {
            $hour = $start->copy()->addHours($i);
            $hours[$hour->format('Y-m-d H:00:00')] = ['hour' => $hour->toIso8601String(), 'done' => 0, 'failed' => 0];
        }

        foreach ($rows as $row) {
            $key = Carbon::parse((string) $row->bucket)->format('Y-m-d H:00:00');

            if (isset($hours[$key])) {
                $hours[$key][$row->status === JobRun::FAILED ? 'failed' : 'done'] += (int) $row->total;
            }
        }

        return array_values($hours);
    }

    /**
     * Job paling sering sehari terakhir, dengan rata-rata dan durasi terlama.
     *
     * @return list<array{name: string, total: int, failed: int, avg_ms: ?int, max_ms: ?int}>
     */
    private function top(Carbon $since): array
    {
        return JobRun::query()
            ->where('kind', 'job')
            ->where('started_at', '>=', $since)
            ->selectRaw('name, count(*) as total, sum(case when status = ? then 1 else 0 end) as failed, avg(duration_ms) as average, max(duration_ms) as longest', [JobRun::FAILED])
            ->groupBy('name')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($row) => [
                'name' => (string) $row->name,
                'total' => (int) $row->total,
                'failed' => (int) $row->failed,
                'avg_ms' => $row->average === null ? null : (int) round((float) $row->average),
                'max_ms' => $row->longest === null ? null : (int) $row->longest,
            ])
            ->all();
    }

    private function failedCount(): int
    {
        try {
            $failer = $this->failer();

            return $failer instanceof CountableFailedJobProvider ? $failer->count() : count($failer->all());
        } catch (Throwable) {
            return 0;
        }
    }

    private function failer(): FailedJobProviderInterface
    {
        return app('queue.failer');
    }

    /**
     * Tabel failed_jobs bila disimpan di database, agar daftar tidak memuat semua payload.
     */
    private function failedTable(): ?Builder
    {
        if (! in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            return null;
        }

        return DB::connection(config('queue.failed.database'))->table((string) config('queue.failed.table', 'failed_jobs'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadTasks(): array
    {
        $events = $this->control->events();
        $shared = $events->countBy(fn (ScheduledEvent $event) => JobRecorder::taskKey($event));

        return $events
            ->map(fn (ScheduledEvent $event) => [
                'key' => $key = JobRecorder::taskKey($event),
                'name' => JobRecorder::taskName($event),
                'expression' => $event->getExpression(),
                'timezone' => $event->timezone instanceof DateTimeZone ? $event->timezone->getName() : (string) ($event->timezone ?: config('app.timezone')),
                'background' => (bool) $event->runInBackground,
                'without_overlapping' => (bool) $event->withoutOverlapping,
                'one_server' => (bool) $event->onOneServer,
                'can_run' => $shared[$key] === 1 && $this->control->canRun($event),
                'can_pause' => $shared[$key] === 1 && $this->control->canPause($event),
            ])
            ->unique('key')
            ->values()
            ->all();
    }

    private function nextRun(string $expression, string $timezone): ?string
    {
        try {
            return Carbon::instance((new CronExpression($expression))->getNextRunDate('now', 0, false, $timezone))->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Ekspresi SQL yang memotong waktu ke awal jamnya, sesuai database.
     */
    private function hourBucket(string $column): string
    {
        return match (JobRun::query()->getConnection()->getDriverName()) {
            'mysql', 'mariadb' => "date_format({$column}, '%Y-%m-%d %H:00:00')",
            'pgsql' => "to_char({$column}, 'YYYY-MM-DD HH24:00:00')",
            'sqlsrv' => "format({$column}, 'yyyy-MM-dd HH:00:00')",
            default => "strftime('%Y-%m-%d %H:00:00', {$column})",
        };
    }
}
