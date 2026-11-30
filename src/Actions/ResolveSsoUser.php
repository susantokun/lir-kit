<?php

namespace Lir\Kit\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\SsoHooks;
use Lir\Kit\Exceptions\SsoFailed;
use Lir\Kit\Models\SsoIdentity;
use Lir\Kit\Services\SsoSettings;

/**
 * Which user a provider's answer stands for. A person seen before is found by the provider's own id ("sub"), never
 * again by email. The first time, they are matched by an email the provider has verified; an account already linked to
 * another id at the same provider is refused, so a reused email address cannot take it over.
 */
class ResolveSsoUser
{
    public function __construct(private SsoSettings $settings, private LoginHooks $hooks) {}

    /**
     * @param  array<string, mixed>  $claims  checked claims, with "iss" and "sub"
     *
     * @throws SsoFailed
     */
    public function handle(array $claims): Authenticatable
    {
        $settings = $this->settings->all();
        $issuer = (string) $claims['iss'];
        $subject = (string) $claims['sub'];
        $email = Str::lower(trim((string) ($claims['email'] ?? '')));
        $model = config('lir-kit.user_model');

        if ($settings['allowed_domains'] !== [] && ! in_array(Str::after($email, '@'), $settings['allowed_domains'], true)) {
            throw $this->refused($email, 'domain');
        }

        $identity = SsoIdentity::query()->where('identity_hash', SsoIdentity::hashFor($issuer, $subject))->first();

        if ($identity !== null) {
            $user = $model::query()->whereKey($identity->user_id)->first();

            if ($user !== null) {
                return $this->eligible($user, $email);
            }

            $identity->delete();
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw $this->refused($email, 'email missing');
        }

        if ($settings['require_verified_email'] && ! filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw $this->refused($email, 'email not verified');
        }

        $user = $model::query()->where('email', $email)->first();

        if ($user === null) {
            // Without a domain list, anyone with an account at the provider (any Google user) would get in.
            if (! $settings['auto_create'] || $settings['allowed_domains'] === []) {
                throw $this->refused($email, 'no account');
            }

            $user = new $model;
            $user->forceFill([
                'name' => trim((string) ($claims['name'] ?? $claims['preferred_username'] ?? '')) ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Hash::make(Str::random(64)),
                'email_verified_at' => now(),
            ])->save();
            // Reloaded so database defaults (such as an account status) are there for the checks below.
            $user->refresh();
            $this->hooks->audit('tambah_pengguna', $user, null, $email);
        } elseif (SsoIdentity::query()->where('user_id', (string) $user->getAuthIdentifier())->where('issuer', $issuer)->exists()) {
            throw $this->refused($email, 'account linked to another id');
        }

        $this->eligible($user, $email);

        SsoIdentity::query()->create([
            'user_id' => (string) $user->getAuthIdentifier(),
            'issuer' => $issuer,
            'subject' => $subject,
            'identity_hash' => SsoIdentity::hashFor($issuer, $subject),
        ]);

        return $user;
    }

    private function eligible(Authenticatable $user, string $email): Authenticatable
    {
        $allowed = $this->hooks instanceof SsoHooks
            ? $this->hooks->canSignInWithSso($user)
            : (! method_exists($user, 'isActive') || (bool) $user->isActive());

        if (! $allowed) {
            throw $this->refused($email, 'account not allowed');
        }

        return $user;
    }

    private function refused(string $email, string $reason): SsoFailed
    {
        $this->hooks->recordLogin('gagal', null, $email, 'SSO: '.$reason);

        return new SsoFailed(__('Akun ini tidak bisa masuk dengan SSO. Hubungi administrator Anda.'), $reason);
    }
}
