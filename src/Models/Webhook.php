<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $tenant_id
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property bool $is_active
 */
class Webhook extends Model
{
    use HasUlids;

    protected $fillable = ['tenant_id', 'url', 'secret', 'events', 'is_active', 'created_by'];

    protected $hidden = ['secret'];

    public function getTable(): string
    {
        return config('lir-kit.tables.webhooks', 'lir_webhooks');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'webhook_id');
    }

    protected function casts(): array
    {
        return ['tenant_id' => 'string', 'created_by' => 'string', 'secret' => 'encrypted', 'events' => 'array', 'is_active' => 'boolean'];
    }
}
