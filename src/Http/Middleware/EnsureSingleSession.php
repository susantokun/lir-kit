<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\UsernameLogin;

/**
 * For the password sign-in (alias `lir.single-session`, or in Fortify's login pipeline before signing in): when the
 * credentials are right but the account is signed in elsewhere, stop and tell the login page where. Sending the form
 * again with "takeover" goes on, and signing in then ends the other session.
 *
 * Nothing is said unless the password is right, so it reveals nothing about which accounts exist or are in use.
 */
class EnsureSingleSession
{
    public function __construct(private LoginHooks $hooks, private UsernameLogin $logins) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if (! $request->boolean('takeover')) {
            $user = $this->logins->attempt((string) $request->input('email', $request->input($this->logins->column())), (string) $request->input('password'));

            if ($user !== null && ($conflict = $this->hooks->sessionConflict($user)) !== null) {
                throw ValidationException::withMessages(['session_conflict' => json_encode($conflict)]);
            }
        }

        return $next($request);
    }
}
