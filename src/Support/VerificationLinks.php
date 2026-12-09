<?php

namespace Lir\Kit\Support;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Route;

/**
 * Tautan verifikasi email yang kedaluwarsa atau rusak tidak berakhir di halaman "403 Invalid signature.": akun yang
 * belum terverifikasi kembali ke halaman verifikasi dengan pesan, akun yang sudah terverifikasi diantar ke aplikasi.
 */
class VerificationLinks
{
    /** Status sesi yang dibaca halaman verifikasi starter. */
    public const INVALID = 'verification-link-invalid';

    public static function render(InvalidSignatureException $e, Request $request): ?RedirectResponse
    {
        $user = $request->user();

        if ($request->expectsJson() || ! $request->routeIs('verification.verify') || $user === null) {
            return null;
        }

        if (! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail()) {
            return redirect()->to((string) config('lir-kit.redirect_after_login', '/'));
        }

        if (! Route::has('verification.notice')) {
            return null;
        }

        return redirect()->route('verification.notice')->with('status', self::INVALID);
    }
}
