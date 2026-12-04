<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Lir\Kit\Services\Tenancy;

/**
 * A job title (jabatan) a person can be given on their profile.
 *
 * @property string $ulid
 * @property string|null $code
 * @property string $name
 * @property string|null $description
 * @property int|null $level
 * @property bool $is_active
 */
class Position extends Model
{
    use HasUlids;

    protected $fillable = ['code', 'name', 'description', 'level', 'is_active'];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if (Tenancy::isolates()) {
                $query->where($query->getModel()->getTable().'.tenant_id', MenuSetting::tenantId());
            }
        });

        static::creating(function (self $model): void {
            if (Tenancy::isolates()) {
                $model->setAttribute('tenant_id', MenuSetting::tenantId());
            }
        });
    }

    public function getTable(): string
    {
        return config('lir-kit.tables.positions', 'lir_positions');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function newUniqueId(): string
    {
        return strtolower((string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['level' => 'integer', 'is_active' => 'boolean'];
    }
}
