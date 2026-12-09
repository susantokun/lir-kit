<?php

namespace Lir\Kit\Actions;

use Lir\Kit\Support\AccountStatus;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\SsoHooks;
use Lir\Kit\Exceptions\SsoFailed;
use Lir\Kit\Models\SsoIdentity;
use Lir\Kit\Services\SsoSettings;

/**
 * Pengguna yang diwakili jawaban penyedia. Orang yang pernah masuk dicari lewat id dari penyedia ("sub"), tidak lagi
 * lewat email. Pertama kali, dicocokkan lewat email yang sudah diverifikasi penyedia; akun yang sudah tertaut ke id
 * lain di penyedia yang sama ditolak, agar email yang dipakai ulang tidak bisa mengambil alih.
 */
class ResolveSsoUser
{
    public function __construct(private SsoSettings $settings, private LoginHooks $hooks) {}

    /**
     * @param  array<string, mixed>  $claims  klaim yang sudah diperiksa, berisi "iss" dan "sub"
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
                return $this->verified($this->eligible($user, $email), $claims, $email);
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
            // Tanpa daftar domain, siapa pun yang punya akun di penyedia (semua pengguna Google) bisa masuk.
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
            // Dimuat ulang agar nilai default database (mis. status akun) tersedia untuk pemeriksaan di bawah.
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

        return $this->verified($user, $claims, $email);
    }

    /**
     * Penyedia menjamin email ini milik orangnya: tandai terverifikasi, seperti masuk dengan kode email. Hanya bila
     * penyedia mengirim email_verified dan alamatnya sama dengan email akun.
     *
     * @param  array<string, mixed>  $claims
     */
    private function verified(Authenticatable $user, array $claims, string $email): Authenticatable
    {
        $attributes = method_exists($user, 'getAttributes') ? $user->getAttributes() : [];

        if (array_key_exists('email_verified_at', $attributes) && $attributes['email_verified_at'] === null
            && filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOL)
            && $email !== '' && strcasecmp($email, trim((string) ($attributes['email'] ?? ''))) === 0) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    private function eligible(Authenticatable $user, string $email): Authenticatable
    {
        $allowed = $this->hooks instanceof SsoHooks
            ? $this->hooks->canSignInWithSso($user)
            : AccountStatus::allows($user);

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
