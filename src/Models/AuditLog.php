<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Satu baris log audit. Hanya ditambah: entri tidak pernah diubah atau dihapus, dan tiap entri membawa hash entri
 * sebelumnya, sehingga perubahan ketahuan saat rantai diperiksa.
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException(__('Log audit bersifat tambah-saja.')));
        static::deleting(fn () => throw new LogicException(__('Log audit bersifat tambah-saja.')));
    }

    public function getTable(): string
    {
        return config('lir-kit.tables.audit_logs', 'lir_audit_logs');
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'string', 'actor_id' => 'string'];
    }
}
