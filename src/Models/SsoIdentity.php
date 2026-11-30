<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The link between a user and their account at the identity provider (the provider's own "sub", which does not change
 * when an email address is renamed or handed to someone else).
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
}
