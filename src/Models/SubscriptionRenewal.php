<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Permintaan perpanjangan langganan perusahaan, menunggu keputusan superadmin.
 *
 * @property string $ulid
 * @property int $tenant_id
 * @property int $months
 * @property string $status
 * @property string|null $note
 * @property string|null $decision_note
 * @property string|null $proof_path
 * @property string|null $proof_name
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Tenant $tenant
 */
class SubscriptionRenewal extends Model
{
    use HasUlids;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = [];

    protected $attributes = ['status' => self::PENDING];

    public function getTable(): string
    {
        return config('lir-kit.tables.subscription_renewals', 'lir_subscription_renewals');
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

    protected function casts(): array
    {
        return ['requested_by' => 'string', 'decided_by' => 'string', 'months' => 'integer', 'max_users' => 'integer', 'decided_at' => 'datetime'];
    }
}
