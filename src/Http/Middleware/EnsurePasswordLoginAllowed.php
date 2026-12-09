<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Services\LoginMethod;

/**
 * Dipasang di depan rute login kata sandi (alias `lir.password-allowed`): bila admin mengatur masuk hanya dengan kode
 * email, atau SSO satu-satunya jalan masuk, form kata sandi ditutup untuk semua orang. Modenya publik (ditampilkan
 * halaman login), jadi menolak sebelum melihat kredensial tidak membocorkan apa pun.
 */
class EnsurePasswordLoginAllowed
{
    public function __construct(private LoginMethod $method) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->method->ssoOnly()) {
            throw ValidationException::withMessages(['email' => $this->method->ssoOnlyMessage()]);
        }

        if (! $this->method->passwordAllowed()) {
            throw ValidationException::withMessages(['email' => __('Masuk dengan kata sandi dinonaktifkan. Masuk dengan kode yang dikirim ke email Anda.')]);
        }

        return $next($request);
    }
}
