<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\Services\Tenancy;

/**
 * Kumpulan hak bernama yang bisa diberikan ke pengguna. Dibatasi ke tenant dari `lir-kit.tenant_resolver`, bila ada.
 * Peran dengan key "superadmin" (is_system) selalu memegang semua hak.
 */
class Role extends Model
{
    public const SUPERADMIN = 'superadmin';

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.roles', 'lir_roles');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            $table = $query->getModel()->getTable();
            $tenant = MenuSetting::tenantId();

            if (! Tenancy::isolates() || $tenant === '0') {
                $query->where($table.'.tenant_id', $tenant);

                return;
            }

            // Perusahaan melihat perannya sendiri, dan peran superadmin milik seluruh aplikasi.
            $query->where(fn (Builder $either) => $either->where($table.'.tenant_id', $tenant)
                ->orWhere(fn (Builder $shared) => $shared->where($table.'.tenant_id', '0')->where($table.'.key', self::SUPERADMIN)));
        });

        static::creating(function (self $model): void {
            $model->tenant_id ??= MenuSetting::tenantId();

            if ($model->getAttribute('ulid') === null) {
                $model->setAttribute('ulid', strtolower((string) Str::ulid()));
            }
        });
    }

    /**
     * @return HasMany<RolePermission, $this>
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'role_id');
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'string', 'is_system' => 'boolean'];
    }
}
