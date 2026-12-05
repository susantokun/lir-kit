<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $webhook_id
 * @property string $event
 * @property string $payload
 * @property string $status
 * @property int $attempts
 * @property int|null $response_code
 * @property string|null $error
 * @property Carbon|null $delivered_at
 * @property Webhook $webhook
 */
class WebhookDelivery extends Model
{
    use HasUlids;

    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    protected $fillable = ['webhook_id', 'event', 'payload', 'status', 'attempts', 'response_code', 'error', 'delivered_at'];

    public function getTable(): string
    {
        return config('lir-kit.tables.webhook_deliveries', 'lir_webhook_deliveries');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return BelongsTo<Webhook, $this>
     */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class, 'webhook_id');
    }

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'response_code' => 'integer', 'delivered_at' => 'datetime'];
    }
}
