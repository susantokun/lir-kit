<?php

namespace Lir\Kit\Services;

use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Server SMTP dan alamat pengirim untuk semua email instalasi (kode masuk, reset kata sandi, notifikasi). Diatur
 * Superadmin di aplikasi; bila mati, nilai .env (MAIL_*) yang berlaku. Kata sandi disimpan terenkripsi dan tidak
 * pernah dikirim balik ke browser.
 *
 * Dengan perusahaan terpisah, tiap perusahaan bisa punya server sendiri, dipakai di halamannya ("/{company}/...").
 * Pengaturan perusahaan default adalah milik aplikasi: dipakai untuk semua lainnya, termasuk kode masuk, reset kata
 * sandi, dan undangan, yang tidak boleh lewat server yang dikendalikan satu perusahaan.
 */
class MailSettings
{
    private const KEY = 'mail';

    public const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    /**
     * Tempat layar membaca dan menulis: pengaturan aplikasi, atau milik perusahaan.
     */
    private function ownKey(): string
    {
        if (! Tenancy::isolates() || ! Auth::check()) {
            return self::KEY;
        }

        $company = app(Tenancy::class)->current(Auth::user());

        return $company === null || $company->isMain() ? self::KEY : self::KEY.':'.$company->getKey();
    }

    public function isCompanyOwn(): bool
    {
        return $this->ownKey() !== self::KEY;
    }

    /**
     * Perusahaan yang server miliknya dibaca dan ditulis layar; null untuk milik aplikasi.
     */
    public function company(): ?Tenant
    {
        return $this->isCompanyOwn() ? app(Tenancy::class)->current(Auth::user()) : null;
    }

    /**
     * Memakai server milik perusahaan menggantikan milik aplikasi untuk sisa permintaan ini, bila ada yang menyala.
     */
    public function applyFor(Tenant $company): void
    {
        if (! Tenancy::isolates() || $company->isMain()) {
            return;
        }

        $this->apply(self::KEY.':'.$company->getKey());
    }

    /**
     * @return array{enabled: bool, host: string, port: int, encryption: string, username: string, from_address: string, from_name: string, cc: string, has_password: bool}
     */
    public function all(): array
    {
        $stored = $this->stored($this->ownKey());
        $company = $this->company();

        // Perusahaan tidak pernah memulai dari pengirim milik aplikasi: namanya sendiri, dan alamat yang harus diisi.
        return [
            'enabled' => (bool) ($stored['enabled'] ?? false),
            'host' => (string) ($stored['host'] ?? ''),
            'port' => (int) ($stored['port'] ?? 587),
            'encryption' => (string) ($stored['encryption'] ?? 'tls'),
            'username' => (string) ($stored['username'] ?? ''),
            'from_address' => (string) ($stored['from_address'] ?? ($company === null ? config('mail.from.address') : '')),
            'from_name' => (string) ($stored['from_name'] ?? $company?->name ?? config('mail.from.name')),
            'cc' => (string) ($stored['cc'] ?? ''),
            'has_password' => filled($stored['password'] ?? null),
        ];
    }

    /**
     * Kata sandi kosong mempertahankan yang tersimpan.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        $key = $this->ownKey();
        $stored = $this->stored($key);
        $password = filled($values['password'] ?? null) ? Crypt::encryptString($values['password']) : ($stored['password'] ?? null);

        Setting::query()->updateOrCreate(['key' => $key], ['value' => [
            'enabled' => (bool) $values['enabled'],
            'host' => $values['host'],
            'port' => (int) $values['port'],
            'encryption' => $values['encryption'],
            'username' => $values['username'] ?? '',
            'password' => $password,
            'from_address' => (string) ($values['from_address'] ?? ''),
            'from_name' => $values['from_name'],
            // Layar dari sebelum ada CC tidak mengirimnya, dan tidak boleh menghapusnya.
            'cc' => array_key_exists('cc', $values) ? implode(', ', self::addresses((string) $values['cc'])) : ($stored['cc'] ?? ''),
        ]]);
        Cache::forget('lir-kit:setting:'.$key);
        $this->apply($key);
    }

    /**
     * Alamat dalam teks yang diketik: dipisah koma, titik koma, atau spasi, masing-masing sekali.
     *
     * @return list<string>
     */
    public static function addresses(string $typed): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', $typed, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /**
     * Penerima salinan email keluar: hanya selama pengaturan yang tersimpan di sini dipakai.
     *
     * @return list<string>
     */
    public function ccAddresses(): array
    {
        $stored = $this->stored((string) config('lir-kit.applied_mail', self::KEY));

        return ($stored['enabled'] ?? false) ? self::addresses((string) ($stored['cc'] ?? '')) : [];
    }

    /**
     * True bila aplikasi mengirim lewat server yang tersimpan di sini, atau .env sudah menunjuk server mail sungguhan.
     */
    public function canDeliver(): bool
    {
        $stored = $this->stored();

        return (($stored['enabled'] ?? false) && filled($stored['host'] ?? null))
            || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /**
     * Memakai pengaturan tersimpan menggantikan .env untuk permintaan ini (dan queue worker, yang ikut mem-boot aplikasi).
     */
    public function apply(string $key = self::KEY): void
    {
        try {
            $stored = $this->stored($key);
        } catch (Throwable) {
            // Tabel belum ada (instalasi baru, migrasi sedang berjalan).
            return;
        }

        if (! ($stored['enabled'] ?? false) || blank($stored['host'] ?? null)) {
            return;
        }

        config([
            'lir-kit.applied_mail' => $key,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $stored['host'],
            'mail.mailers.smtp.port' => (int) $stored['port'],
            'mail.mailers.smtp.scheme' => ($stored['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => filled($stored['username'] ?? null) ? $stored['username'] : null,
            'mail.mailers.smtp.password' => filled($stored['password'] ?? null) ? Crypt::decryptString($stored['password']) : null,
            'mail.mailers.smtp.auto_tls' => ($stored['encryption'] ?? 'tls') !== 'none',
            'mail.from.address' => $stored['from_address'],
            'mail.from.name' => $stored['from_name'],
        ]);
        Mail::purge('smtp');
    }

    /**
     * Mengirim contoh email kode masuk lewat pengaturan saat ini: membuktikan server dan pengirim berfungsi, dan
     * menampilkan template seperti yang dilihat orang.
     *
     * @return array{ok: bool, pesan: string}
     */
    public function sendTest(string $to): array
    {
        return app(LoginCodeEmail::class)->sendSample($to);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(string $key = self::KEY): array
    {
        return Setting::read($key);
    }
}
