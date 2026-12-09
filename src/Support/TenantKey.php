<?php

namespace Lir\Kit\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;

/**
 * Tipe kolom tenant_id di tabel kit (menu, peran, log audit, token API, webhook): bigint setipe lir_tenants.id dengan
 * 0 untuk "milik aplikasi", atau string bila config 'lir-kit.tenant_key' = 'string' (tenant_resolver memberi id bukan
 * angka, mis. UUID).
 */
final class TenantKey
{
    public const INT = 'int';

    public const STRING = 'string';

    public static function type(): string
    {
        return config('lir-kit.tenant_key', self::INT) === self::STRING ? self::STRING : self::INT;
    }

    /**
     * Kolom tenant_id. Tanpa $nullable, bawaannya 0 (milik aplikasi).
     */
    public static function column(Blueprint $table, bool $nullable = false): ColumnDefinition
    {
        $column = self::type() === self::INT ? $table->unsignedBigInteger('tenant_id') : $table->string('tenant_id', 40);

        return $nullable ? $column->nullable() : $column->default(self::type() === self::INT ? 0 : '0');
    }
}
