<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lir\Kit\Services\Tenancy;

/**
 * Satu perubahan pada entri sidebar (judul, ikon, urutan, tampil atau tersembunyi), atau milik sendiri (bagian,
 * tautan, atau folder). Hanya selisih dari menu bawaan yang disimpan. Dibatasi ke tenant dari `lir-kit.tenant_resolver`, bila ada.
 */
class MenuSetting extends Model
{
    public const CUSTOM_PREFIX = 'custom.';

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.menu');
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            $query->where('tenant_id', self::tenantId());
        });

        static::creating(function (self $model): void {
            $model->tenant_id ??= self::tenantId();
        });
    }

    /**
     * 0 berarti "seluruh aplikasi" agar indeks unik tetap berlaku walau tanpa tenant.
     */
    public static function tenantId(): string
    {
        $resolver = config('lir-kit.tenant_resolver');

        if ($resolver !== null) {
            return (string) (call_user_func($resolver) ?? 0);
        }

        return Tenancy::isolates() ? app(Tenancy::class)->scopeId() : '0';
    }

    /**
     * Tujuan tautan yang diizinkan: alamat http(s) luar, atau path absolut di situs ini. Tidak pernah //host atau /\host
     * (browser membaca keduanya sebagai situs lain), javascript:, atau lainnya.
     */
    public static function safeUrl(mixed $url): bool
    {
        if (! is_string($url) || $url === '' || preg_match('/\s/', $url) === 1) {
            return false;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false;
        }

        return preg_match('#\A/(?![/\\\\])[^\\\\]*\z#', $url) === 1;
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'string', 'is_visible' => 'boolean', 'new_tab' => 'boolean', 'order_column' => 'integer'];
    }
}
