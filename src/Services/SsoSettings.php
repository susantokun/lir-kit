<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Throwable;

/**
 * Single sign-on through an OpenID Connect provider. Set at installation (config 'lir-kit.sso', fed by LIR_SSO_* in
 * .env) or in Pengaturan > Metode Masuk; once saved there, the saved settings win. The client secret is kept
 * encrypted and never sent back to the browser.
 *
 * With "only" on, SSO is the one way in: the password and the emailed code are closed for everyone while SSO is ready
 * (see only()). `php artisan lir-kit:sso-only off` opens them again when the provider fails.
 */
class SsoSettings
{
    private const KEY = 'sso';

    /**
     * @return array{enabled: bool, label: string, issuer: string, client_id: string, scopes: string, allowed_domains: list<string>, auto_create: bool, require_verified_email: bool, only: bool, has_secret: bool, saved: bool}
     */
    public function all(): array
    {
        $stored = $this->stored();
        $source = $stored === [] ? (array) config('lir-kit.sso', []) : $stored;

        return [
            'enabled' => Features::enabled(Features::SSO) && filter_var($source['enabled'] ?? false, FILTER_VALIDATE_BOOL),
            'label' => trim((string) ($source['label'] ?? '')) ?: 'SSO',
            'issuer' => rtrim(trim((string) ($source['issuer'] ?? '')), '/'),
            'client_id' => trim((string) ($source['client_id'] ?? '')),
            'scopes' => trim((string) ($source['scopes'] ?? '')) ?: 'openid email profile',
            'allowed_domains' => self::domains($source['allowed_domains'] ?? []),
            'auto_create' => filter_var($source['auto_create'] ?? false, FILTER_VALIDATE_BOOL),
            'require_verified_email' => filter_var($source['require_verified_email'] ?? true, FILTER_VALIDATE_BOOL),
            'only' => filter_var($source['only'] ?? false, FILTER_VALIDATE_BOOL),
            'has_secret' => $this->secret() !== '',
            'saved' => $stored !== [],
        ];
    }

    public function secret(): string
    {
        $stored = $this->stored();

        // A saved secret wins; until one is saved, the one in .env is used.
        if (filled($stored['client_secret'] ?? null)) {
            try {
                return Crypt::decryptString($stored['client_secret']);
            } catch (Throwable) {
                // The application key changed: the secret has to be entered again.
                return '';
            }
        }

        return (string) config('lir-kit.sso.client_secret', '');
    }

    /**
     * Whether the sign-in button can work.
     */
    public function ready(): bool
    {
        $settings = $this->all();

        return $settings['enabled'] && $settings['issuer'] !== '' && $settings['client_id'] !== '' && $settings['has_secret'];
    }

    /**
     * Whether SSO is the one way in. Only while the button can work, so a half-done setup never locks everyone out.
     */
    public function only(): bool
    {
        return $this->ready() && $this->all()['only'];
    }

    /**
     * Turns "only" on or off and keeps the rest as it is (also what still comes from .env).
     */
    public function setOnly(bool $only): void
    {
        $this->save(['only' => $only] + $this->all());
    }

    /**
     * An empty secret keeps the saved one; a missing "only" keeps what is in use.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        $stored = $this->stored();
        $only = $values['only'] ?? $this->all()['only'];
        $secret = filled($values['client_secret'] ?? null) ? Crypt::encryptString($values['client_secret']) : ($stored['client_secret'] ?? null);

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'enabled' => (bool) $values['enabled'],
            'label' => (string) ($values['label'] ?? ''),
            'issuer' => rtrim(trim((string) ($values['issuer'] ?? '')), '/'),
            'client_id' => trim((string) ($values['client_id'] ?? '')),
            'client_secret' => $secret,
            'scopes' => (string) ($values['scopes'] ?? ''),
            'allowed_domains' => self::domains($values['allowed_domains'] ?? []),
            'auto_create' => (bool) ($values['auto_create'] ?? false),
            'require_verified_email' => (bool) ($values['require_verified_email'] ?? true),
            'only' => (bool) $only,
        ]]);
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    /**
     * "a.co.id, @B.co.id" or a list becomes ['a.co.id', 'b.co.id'].
     *
     * @return list<string>
     */
    public static function domains(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[\s,;]+/', (string) $value);

        return array_values(array_unique(array_filter(array_map(
            fn (mixed $domain) => ltrim(strtolower(trim((string) $domain)), '@'),
            $items ?: [],
        ))));
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        try {
            return Setting::read(self::KEY);
        } catch (Throwable) {
            // The settings table does not exist yet (fresh install).
            return [];
        }
    }
}
