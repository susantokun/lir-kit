<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu browser yang sedang masuk. Sesinya menyimpan token rahasia; hanya hash-nya yang disimpan di sini.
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
        return ['user_id' => 'string', 'last_activity_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
