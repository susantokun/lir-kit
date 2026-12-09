<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.verified` untuk API kit: akun yang emailnya belum diverifikasi ditolak (403) dengan pesan dalam
 * bahasa aplikasi. Pengguna yang modelnya tidak memakai `MustVerifyEmail` dibiarkan lewat.
 */
class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail(), 403, __('Email Anda belum diverifikasi.'));

        return $next($request);
    }
}
