<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kode masuk sekali pakai yang dikirim ke alamat email. Hanya hash-nya yang disimpan; gugur saat dipakai, kedaluwarsa,
 * atau terlalu sering salah tebak.
 */
class LoginCode extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.codes');
    }

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];
    }
}
