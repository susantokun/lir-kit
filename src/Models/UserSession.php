<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One signed-in browser. The session itself holds a secret token; only its hash is stored here.
 */
class UserSession extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.user_sessions', 'lir_user_sessions');
    }

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
