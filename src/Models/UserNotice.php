<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One notice for one person. The title and message are kept as source texts with their parameters, so each reader
 * sees them in their own language.
 *
 * @property string $ulid
 * @property string $user_id
 * @property string $type
 * @property string $title
 * @property string|null $message
 * @property array<string, string|int>|null $params
 * @property string|null $url
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
class UserNotice extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.notifications', 'lir_notifications');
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
        return ['params' => 'array', 'read_at' => 'datetime'];
    }
}
