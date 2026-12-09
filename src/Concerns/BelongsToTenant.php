<?php

namespace Lir\Kit\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lir\Kit\Services\Tenancy;
use LogicException;

/**
 * Untuk model aplikasi yang milik perusahaan (kolom `tenant_id`): query hanya melihat baris perusahaan aktif, dan baris
 * baru dimasukkan ke sana. Tanpa perusahaan aktif tidak ada yang dikembalikan dan tidak ada yang bisa dibuat. Tidak
 * berbuat apa pun selama config 'lir-kit.tenants.enabled' mati.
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
