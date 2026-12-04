<?php

namespace Lir\Kit\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lir\Kit\Services\Tenancy;
use LogicException;

/**
 * For the application's own models that belong to a company (column `tenant_id`): queries see only the current
 * company's rows, and new rows are put in it. Without a current company nothing is returned and nothing can be
 * created. Does nothing while config 'lir-kit.tenants.enabled' is off.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('lir-tenant', function (Builder $query) {
            if (! Tenancy::enabled()) {
                return;
            }

            $id = app(Tenancy::class)->currentId();

            $id === null
                ? $query->whereRaw('1 = 0')
                : $query->where($query->getModel()->qualifyColumn('tenant_id'), $id);
        });

        static::creating(function (Model $model) {
            if (! Tenancy::enabled() || $model->getAttribute('tenant_id') !== null) {
                return;
            }

            $id = app(Tenancy::class)->currentId() ?? throw new LogicException('Tidak ada perusahaan aktif untuk '.$model::class.'.');
            $model->setAttribute('tenant_id', $id);
        });
    }
}
