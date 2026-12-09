<?php

namespace Lir\Kit\Support\Licensing;

use Lir\Kit\Services\UserProfile;

use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\UserDirectory;

/**
 * Satu-satunya sumber kebenaran soal lisensi: memuat berkas, memverifikasinya setiap dibaca (sekali per permintaan),
 * menentukan status, dan menjawab apa yang boleh dilakukan aplikasi. Tidak ada yang memanggil portal di sini.
 *
 * Tidak ada yang dibatasi sampai config 'lir-kit.license.enforce' menyala: sebelum itu status hanya ditampilkan.
 */
class LicenseState
{
    /** @var array{license: License|null, status: LicenseStatus}|null */
    private ?array $resolved = null;

    public function __construct(private LicenseStore $store, private UserDirectory $users) {}

    /**
     * Membuang yang sudah dimuat, agar pertanyaan berikutnya membaca berkas lagi.
     */
    public function forget(): void
    {
        $this->resolved = null;
    }

    public function status(): LicenseStatus
    {
        return $this->resolve()['status'];
    }

    /**
     * Lisensi yang sudah diverifikasi, atau null bila tidak ada, tidak valid, atau bukan untuk domain ini.
     */
    public function license(): ?License
    {
        return $this->resolve()['license'];
    }

    /**
     * Apakah lisensi membatasi sesuatu: hanya bila penegakan menyala dan ada kunci untuk verifikasi.
     */
    public function isEnforced(): bool
    {
        return LicenseConfig::enforced() && LicenseConfig::configured();
    }

    public function isReadOnly(): bool
    {
        return $this->isEnforced() && ! $this->status()->isFullAccess();
    }

    /**
     * Alasan aplikasi hanya-baca (atau akan), dalam bahasa pengguna; null bila tidak ada yang perlu disampaikan.
     */
    public function message(): ?string
    {
        $license = $this->license();

        $message = match ($this->status()) {
            LicenseStatus::Unconfigured => null,
            LicenseStatus::Missing => __('Aplikasi belum diaktifkan. Hubungi administrator untuk memasukkan license key.'),
            LicenseStatus::Invalid => __('File license tidak sah untuk instalasi ini.'),
            LicenseStatus::Revoked => __('License ini telah dicabut oleh penerbit.'),
            LicenseStatus::Rejected => $this->store->state()['rejected_message'],
            LicenseStatus::Expired => __('License sudah habis. Aplikasi dalam mode baca saja.'),
            LicenseStatus::Grace => __('License habis pada :date. Aplikasi akan menjadi read-only pada :until.', [
                'date' => $license?->expiresAt->translatedFormat('j F Y'),
                'until' => $license?->expiresAt->addDays($license->graceDays)->translatedFormat('j F Y'),
            ]),
            LicenseStatus::Active => $this->daysLeft() !== null && $this->daysLeft() <= 30
                ? __('License akan habis pada :date.', ['date' => $license?->expiresAt->translatedFormat('j F Y')])
                : null,
        };

        return is_string($message) ? $message : null;
    }

    public function daysLeft(): ?int
    {
        $license = $this->license();

        return $license === null ? null : (int) now()->startOfDay()->diffInDays($license->expiresAt->startOfDay(), false);
    }

    /**
     * Apakah fitur seperti "SALES.invoice" terbuka. Lisensi tanpa daftar modul membuka semuanya.
     */
    public function allows(string $feature): bool
    {
        if (! $this->isEnforced()) {
            return true;
        }

        return $this->status()->isFullAccess() && ($this->license()?->allowsFeature($feature) ?? false);
    }

    public function maxUsers(): ?int
    {
        return $this->isEnforced() ? $this->license()?->maxUsers : null;
    }

    public function maxCompanies(): ?int
    {
        return $this->isEnforced() ? $this->license()?->maxCompanies : null;
    }

    /**
     * Menolak pengguna baru atau yang diaktifkan lagi begitu kuota pengguna aktif lisensi habis.
     *
     * @throws ValidationException
     */
    public function guardUserQuota(): void
    {
        $max = $this->maxUsers();

        if ($max !== null && $this->activeUsers() >= $max) {
            throw ValidationException::withMessages(['quota' => __('Batas :count user dari license sudah tercapai. Hubungi penerbit untuk menambah kuota.', ['count' => $max])]);
        }
    }

    public function activeUsers(): int
    {
        $query = $this->users->query();

        if (! $this->users->supportsStatus()) {
            return $query->count();
        }

        // Dengan profil menyala, penangguhan berakhir sendiri, jadi akun yang ditangguhkan tetap memegang kursinya.
        return app(UserProfile::class)->enabled()
            ? $query->whereNotIn('status', ['inactive', 'banned'])->count()
            : $query->where('status', 'active')->count();
    }

    /**
     * Yang dibutuhkan setiap halaman untuk banner.
     *
     * @return array{status: string, read_only: bool, message: string|null, expires_at: string|null, days_left: int|null}
     */
    public function shared(): array
    {
        return [
            'status' => $this->status()->value,
            'read_only' => $this->isReadOnly(),
            'message' => $this->isEnforced() ? $this->message() : null,
            'expires_at' => $this->license()?->expiresAt->toIso8601String(),
            'days_left' => $this->daysLeft(),
        ];
    }

    /**
     * Semua yang ditampilkan halaman Lisensi.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $license = $this->license();
        $state = $this->store->state();

        return [
            'status' => $this->status()->value,
            'read_only' => $this->isReadOnly(),
            'message' => $this->message(),
            'expires_at' => $license?->expiresAt->toIso8601String(),
            'days_left' => $this->daysLeft(),
            'configured' => LicenseConfig::configured(),
            'enforced' => LicenseConfig::enforced(),
            'licensee' => $license?->licensee,
            'key' => $license === null ? null : self::maskKey($license->key),
            'domain' => $license?->domain,
            'bound_domain' => $state['domain'],
            'issued_at' => $license?->issuedAt->toIso8601String(),
            'grace_days' => $license?->graceDays,
            'max_users' => $license?->maxUsers,
            'max_companies' => $license?->maxCompanies,
            'active_users' => $this->activeUsers(),
            'modules' => $license?->modules,
            'last_checked_at' => $state['last_checked_at'],
            'last_error' => $state['last_error'],
        ];
    }

    /**
     * Menyisakan empat karakter pertama dan terakhir, agar kunci lengkap tidak pernah sampai ke layar atau log.
     */
    public static function maskKey(string $key): string
    {
        return strlen($key) <= 8 ? str_repeat('•', strlen($key)) : substr($key, 0, 4).str_repeat('•', strlen($key) - 8).substr($key, -4);
    }

    /**
     * @return array{license: License|null, status: LicenseStatus}
     */
    private function resolve(): array
    {
        return $this->resolved ??= $this->compute();
    }

    /**
     * @return array{license: License|null, status: LicenseStatus}
     */
    private function compute(): array
    {
        if (! LicenseConfig::configured()) {
            return ['license' => null, 'status' => LicenseStatus::Unconfigured];
        }

        $raw = $this->store->read();

        if ($raw === null) {
            return ['license' => null, 'status' => LicenseStatus::Missing];
        }

        try {
            $license = LicenseCodec::verify($raw, LicenseConfig::publicKey());
        } catch (InvalidLicenseException) {
            return ['license' => null, 'status' => LicenseStatus::Invalid];
        }

        if (! $license->matchesDomain($this->host())) {
            return ['license' => null, 'status' => LicenseStatus::Invalid];
        }

        $state = $this->store->state();

        $status = match (true) {
            $state['revoked'] => LicenseStatus::Revoked,
            filled($state['rejected_message']) => LicenseStatus::Rejected,
            ! $license->isExpired() => LicenseStatus::Active,
            $license->isUsable() => LicenseStatus::Grace,
            default => LicenseStatus::Expired,
        };

        return ['license' => $license, 'status' => $status];
    }

    /**
     * Host permintaan saat ini; console tidak punya permintaan, jadi domain yang disimpan saat aktivasi yang dipakai.
     */
    private function host(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return (string) ($this->store->state()['domain'] ?? parse_url((string) config('app.url'), PHP_URL_HOST));
        }

        return request()->getHost();
    }
}
