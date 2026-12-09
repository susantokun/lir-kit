<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu kali jalan sebuah job antrean (`kind` job) atau tugas terjadwal (`kind` task).
 */
class JobRun extends Model
{
    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const RELEASED = 'released';

    public const SKIPPED = 'skipped';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function getTable(): string
    {
        return config('lir-kit.tables.job_runs', 'lir_job_runs');
    }
}
