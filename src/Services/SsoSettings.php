<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Throwable;

/**
 * Single sign-on lewat penyedia OpenID Connect. Diatur saat instalasi (config 'lir-kit.sso', dari LIR_SSO_* di .env)
 * atau di Pengaturan > Metode Masuk; setelah disimpan di sana, simpanan yang menang. Client secret disimpan terenkripsi
 * dan tidak pernah dikirim balik ke browser.
 *
 * Dengan "only" menyala, SSO satu-satunya jalan masuk: kata sandi dan kode email ditutup untuk semua orang selama SSO
 * siap (lihat only()). `php artisan lir-kit:sso-only off` membukanya lagi bila penyedia gagal.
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

        // Secret tersimpan menang; sampai ada yang disimpan, yang di .env dipakai.
        if (filled($stored['client_secret'] ?? null)) {
            try {
                return Crypt::decryptString($stored['client_secret']);
            } catch (Throwable) {
                // Application key berubah: secret harus dimasukkan lagi.
                return '';
            }
        }

        return (string) config('lir-kit.sso.client_secret', '');
    }

    /**
     * Apakah tombol masuk bisa bekerja.
     */
    public function ready(): bool
    {
        $settings = $this->all();

        return $settings['enabled'] && $settings['issuer'] !== '' && $settings['client_id'] !== '' && $settings['has_secret'];
    }

    /**
     * Apakah SSO satu-satunya jalan masuk. Hanya selama tombolnya bisa bekerja, agar pengaturan setengah jadi tidak mengunci semua orang.
     */
    public function only(): bool
    {
        return $this->ready() && $this->all()['only'];
    }

    /**
     * Menyalakan atau mematikan "only" dan membiarkan sisanya (termasuk yang masih dari .env).
     */
    public function setOnly(bool $only): void
    {
        $this->save(['only' => $only] + $this->all());
    }

    /**
     * Secret kosong mempertahankan yang tersimpan; "only" yang tidak dikirim mempertahankan yang dipakai.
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
     * "a.co.id, @B.co.id" atau daftar menjadi ['a.co.id', 'b.co.id'].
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
            // Tabel pengaturan belum ada (instalasi baru).
            return [];
        }
    }
}
