<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu pemberitahuan untuk satu orang. Judul dan pesan disimpan sebagai teks sumber beserta parameternya, agar tiap
 * pembaca melihatnya dalam bahasanya sendiri.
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
        return ['user_id' => 'string', 'params' => 'array', 'read_at' => 'datetime'];
    }
}
