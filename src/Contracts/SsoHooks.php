<?php

namespace Lir\Kit\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Optional. A LoginHooks class that also implements this decides who may sign in through single sign-on. Without it,
 * every active account may (an account with an isActive() method that answers false may not).
 *
 * It is separate from LoginHooks::canReceiveCode() on purpose: an account that must use SSO is exactly one that may
 * not receive an emailed code.
 */
interface SsoHooks
{
    public function canSignInWithSso(Authenticatable $user): bool;
}
