<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $tenant_id
 * @property string $user_id
 * @property string $name
 * @property string $token
 * @property string $prefix
 * @property list<string> $abilities
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_used_at
 */
class ApiToken extends Model
{
    use HasUlids;

    protected $fillable = ['tenant_id', 'user_id', 'name', 'token_hash', 'token', 'prefix', 'abilities', 'expires_at'];

    protected $hidden = ['token_hash', 'token'];

    public function getTable(): string
    {
        return config('lir-kit.tables.api_tokens', 'lir_api_tokens');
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
        return ['tenant_id' => 'string', 'user_id' => 'string', 'token' => 'encrypted', 'abilities' => 'array', 'expires_at' => 'datetime', 'last_used_at' => 'datetime'];
    }
}
