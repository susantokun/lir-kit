<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Titik acuan log audit: "pada saat ini entri terakhir adalah #N dengan hash ini". Pemeriksaan berikutnya
 * membandingkan entri saat ini dengannya, sehingga rantai yang diam-diam dihitung ulang ketahuan.
 */
class AuditCheckpoint extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.audit_checkpoints', 'lir_audit_checkpoints');
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
