<?php

namespace Lir\Kit\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Opsional. Class LoginHooks yang juga mengimplementasikan ini menentukan siapa yang boleh masuk lewat single sign-on.
 * Tanpa itu, semua akun aktif boleh (akun dengan method isActive() yang menjawab false tidak boleh).
 *
 * Sengaja terpisah dari LoginHooks::canReceiveCode(): akun yang wajib SSO justru akun yang tidak boleh menerima kode email.
 */
interface SsoHooks
{
    public function canSignInWithSso(Authenticatable $user): bool;
}
