<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tautan antara pengguna dan akunnya di penyedia identitas ("sub" dari penyedia, yang tidak berubah saat alamat email
 * diganti atau diberikan ke orang lain).
 */
class SsoIdentity extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.sso_identities', 'lir_sso_identities');
    }

    public static function hashFor(string $issuer, string $subject): string
    {
        return hash('sha256', $issuer."\n".$subject);
    }

    protected function casts(): array
    {
        return ['user_id' => 'string'];
    }
}
