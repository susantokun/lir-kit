<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\UsernameLogin;

/**
 * Untuk masuk dengan kata sandi (alias `lir.single-session`, atau di pipeline login Fortify sebelum masuk): bila
 * kredensial benar tapi akun sedang masuk di tempat lain, berhenti dan beri tahu halaman login di mana. Mengirim form
 * lagi dengan "takeover" melanjutkan, dan masuk lalu mengakhiri sesi lain itu.
 *
 * Tidak ada yang disampaikan kecuali kata sandinya benar, jadi tidak membocorkan akun mana yang ada atau dipakai.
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
