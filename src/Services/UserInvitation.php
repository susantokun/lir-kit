<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Notifications\UserInvitationNotification;

/**
 * Mengundang orang ke aplikasi: email yang menunjuk ke halaman masuk. Bila masuk dengan kode email menyala, itu sudah
 * cukup; selain itu email membawa tautan untuk mengatur kata sandi (butuh rute "password.reset" aplikasi).
 * Bila SSO satu-satunya jalan masuk, email meminta memakai tombol SSO.
 */
class UserInvitation
{
    public function __construct(private LoginMethod $method, private Locales $locales) {}

    public function send(Model $user, ?Authenticatable $inviter = null): void
    {
        $loginUrl = Route::has(config('lir-kit.login_route')) ? route(config('lir-kit.login_route')) : url('/');
        $viaCode = $this->method->otpAllowed();
        $sso = $this->method->ssoOnly() ? app(SsoSettings::class)->all()['label'] : null;
        $passwordUrl = null;

        if (! $viaCode && $sso === null && Route::has('password.reset')) {
            $token = Password::broker()->createToken($user);
            $passwordUrl = route('password.reset', ['token' => $token, 'email' => $user->getAttribute('email')]);
        }

        $notification = new UserInvitationNotification(
            $loginUrl,
            $passwordUrl,
            $inviter?->name ?? null,
            $viaCode,
            $sso,
        );

        if (($locale = $this->locales->ofUser($user)) !== null) {
            $notification->locale($locale);
        }

        $user->notify($notification);
    }
}
