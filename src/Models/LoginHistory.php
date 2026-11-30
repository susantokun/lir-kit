<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One sign-in event of a person: "berhasil", "gagal", "keluar", or "diakhiri" (the account signed in elsewhere).
 */
class LoginHistory extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.login_history', 'lir_login_history');
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
