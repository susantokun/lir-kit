<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Undangan ke perusahaan yang belum dijawab. Hanya hash token-nya yang disimpan.
 *
 * @property string $ulid
 * @property int $tenant_id
 * @property string $email
 * @property string $level
 * @property string $token_hash
 * @property string|null $invited_by
 * @property Carbon $expires_at
 * @property-read Tenant $tenant
 */
class TenantInvitation extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.tenant_invitations', 'lir_tenant_invitations');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public static function findByToken(string $token): ?self
    {
        return static::query()->where('token_hash', hash('sha256', $token))->first();
    }

    protected function casts(): array
    {
        return ['invited_by' => 'string', 'expires_at' => 'datetime'];
    }
}
