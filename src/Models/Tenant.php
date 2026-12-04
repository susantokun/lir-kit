<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A company (tenant). Its members are in the tenant_user table with their level.
 */
class Tenant extends Model
{
    use HasUlids;

    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    public const MEMBER = 'member';

    public const LEVELS = [self::OWNER, self::ADMIN, self::MEMBER];

    protected $fillable = ['name', 'is_active'];

    protected $attributes = ['is_active' => true];

    public function getTable(): string
    {
        return config('lir-kit.tables.tenants', 'lir_tenants');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
