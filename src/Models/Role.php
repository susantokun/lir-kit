<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\Services\Tenancy;

/**
 * A named set of permissions that can be given to users. Scoped to the tenant given by `lir-kit.tenant_resolver`, if any.
 * The role with key "superadmin" (is_system) always holds every permission.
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

            // A company sees its own roles, and the superadmin role that belongs to the whole application.
            $query->where(fn (Builder $either) => $either->where($table.'.tenant_id', $tenant)
                ->orWhere(fn (Builder $shared) => $shared->where($table.'.tenant_id', '0')->where($table.'.key', self::SUPERADMIN)));
        });

        static::creating(function (self $model): void {
            $model->tenant_id ??= MenuSetting::tenantId();

            // The column comes with a later migration than the table.
            if ($model->getAttribute('ulid') === null && Schema::hasColumn($model->getTable(), 'ulid')) {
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
        return ['is_system' => 'boolean'];
    }
}
