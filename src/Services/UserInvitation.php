<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Notifications\UserInvitationNotification;

/**
 * Invites a person to the app: an email that points to the sign-in page. With sign-in by emailed code on, that is
 * all they need; otherwise the email carries a link to set a password (needs the app's "password.reset" route).
 * With SSO as the only way in, it tells them to use the SSO button.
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
