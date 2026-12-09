<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu kejadian masuk: "berhasil", "gagal", "keluar", atau "diakhiri" (akun masuk di tempat lain).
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
        return ['user_id' => 'string', 'created_at' => 'datetime'];
    }
}
