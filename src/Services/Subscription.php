<?php

namespace Lir\Kit\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Models\SubscriptionRenewal;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Support\Licensing\LicenseState;

/**
 * Berapa lama perusahaan boleh memakai aplikasi, dan apa yang didapatnya. Perusahaan tanpa tanggal berakhir tidak
 * dibatasi. Setelah tanggal berakhir ada beberapa hari tenggang, lalu perusahaan hanya-baca; perusahaan lain tidak
 * terpengaruh. Terpisah dari lisensi seluruh instalasi (LicenseState).
 *
 * Dengan langganan mati (config 'lir-kit.tenants.subscription') perusahaan berjalan tanpa tanggal berakhir, batas
 * pengguna, atau paket: data lama tentang itu tidak menahan apa pun, dan hanya lisensi yang membatasi instalasi.
 */
class Subscription
{
    public const VALID = 'valid';

    public const GRACE = 'grace';

    public const EXPIRED = 'expired';

    /** Pilihan cepat di halaman Langganan, dalam bulan. */
    public const TERMS = [1, 3, 6, 12, 24, 36, 48];

    public const MAX_MONTHS = 120;

    public function __construct(private Tenancy $tenancy, private LicenseState $license) {}

    public static function enabled(): bool
    {
        return Tenancy::enabled() && filter_var(config('lir-kit.tenants.subscription', true), FILTER_VALIDATE_BOOL);
    }

    public function graceDays(): int
    {
        return max(0, (int) config('lir-kit.tenants.grace_days', 7));
    }

    public function status(?Tenant $company): string
    {
        $expires = $company?->subscription_expires_at;

        if (! self::enabled() || $expires === null || $expires->isFuture()) {
            return self::VALID;
        }

        return CarbonImmutable::instance($expires)->addDays($this->graceDays())->isFuture() ? self::GRACE : self::EXPIRED;
    }

    public function isWritable(?Tenant $company): bool
    {
        return $this->status($company) !== self::EXPIRED;
    }

    /**
     * Jumlah hari penuh sampai tanggal berakhir (negatif bila lewat); null bila tidak ada.
     */
    public function daysLeft(Tenant $company): ?int
    {
        return ! self::enabled() || $company->subscription_expires_at === null
            ? null
            : (int) now()->startOfDay()->diffInDays($company->subscription_expires_at->copy()->startOfDay(), false);
    }

    /**
     * Paket dari config 'lir-kit.tenants.packages'.
     *
     * @return array<string, array{name: string, modules: list<string>|null}>
     */
    public function packages(): array
    {
        $packages = [];

        foreach ((array) config('lir-kit.tenants.packages', []) as $code => $package) {
            $packages[(string) $code] = [
                'name' => (string) ($package['name'] ?? $code),
                'modules' => isset($package['modules']) ? array_values((array) $package['modules']) : null,
            ];
        }

        return $packages;
    }

    /**
     * Apakah perusahaan boleh memakai fitur seperti "SALES.invoice": paketnya (bila punya paket yang mendaftar modul)
     * dan lisensi instalasi harus sama-sama mengizinkan.
     */
    public function allows(?Tenant $company, string $feature): bool
    {
        if (! $this->license->allows($feature)) {
            return false;
        }

        if (! self::enabled() || $company?->package === null) {
            return true;
        }

        // Paket yang sudah tidak ada di config tidak membuka apa pun.
        $package = $this->packages()[$company->package] ?? null;

        if ($package === null) {
            return false;
        }

        return $package['modules'] === null || in_array(explode('.', $feature)[0], $package['modules'], true);
    }

    /**
     * Menolak anggota atau undangan baru begitu batas pengguna perusahaan habis.
     */
    public function guardUserLimit(Tenant $company, int $alreadyCounted): void
    {
        if (self::enabled() && $company->max_users !== null && $alreadyCounted >= $company->max_users) {
            throw ValidationException::withMessages(['email' => __('Batas :count user perusahaan ini sudah tercapai.', ['count' => $company->max_users])]);
        }
    }

    /** Tempat bukti pembayaran disimpan: disk privat, hanya dibaca lewat rute kit. */
    public function proofDisk(): Filesystem
    {
        return Storage::disk($this->proofDiskName());
    }

    private function proofDiskName(): string
    {
        return (string) config('lir-kit.tenants.proof_disk', 'local');
    }

    public function forgetProofs(Tenant $company): void
    {
        $this->proofDisk()->deleteDirectory('renewal-proofs/'.$company->getKey());
    }

    public function request(Tenant $company, int|string $userId, int $months, ?string $note, ?UploadedFile $proof = null): SubscriptionRenewal
    {
        return DB::transaction(function () use ($company, $userId, $months, $note, $proof) {
            // Dikunci, agar dua klik cepat tidak membuat dua permintaan.
            $company = Tenant::query()->lockForUpdate()->findOrFail($company->getKey());

            if ($company->subscription_expires_at === null) {
                $this->fail(__('Langganan tanpa batas waktu, tidak perlu diperpanjang.'));
            }

            if (SubscriptionRenewal::query()->where('tenant_id', $company->getKey())->where('status', SubscriptionRenewal::PENDING)->exists()) {
                $this->fail(__('Masih ada pengajuan yang menunggu keputusan.'));
            }

            $path = $proof?->store('renewal-proofs/'.$company->getKey(), ['disk' => $this->proofDiskName()]);

            if ($path === false) {
                $this->fail(__('Bukti bayar gagal disimpan. Coba lagi.'));
            }

            return SubscriptionRenewal::query()->create([
                'proof_path' => $path,
                'proof_name' => $proof === null ? null : mb_substr($proof->getClientOriginalName(), 0, 255),
                'tenant_id' => $company->getKey(),
                'months' => $months,
                'package' => $company->package,
                'max_users' => $company->max_users,
                'note' => $note,
                'requested_by' => (string) $userId,
            ]);
        });
    }

    /**
     * Permintaan terbaru satu perusahaan, terbaru dulu.
     *
     * @return list<array<string, mixed>>
     */
    public function history(Tenant $company, int $limit = 10): array
    {
        return SubscriptionRenewal::query()->where('tenant_id', $company->getKey())->latest('id')->limit($limit)->get()
            ->map(fn (SubscriptionRenewal $renewal) => $this->present($renewal))->all();
    }

    /**
     * Riwayat per halaman, untuk tabel dengan pencarian (catatan) dan saringan status.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, last_page: int}}
     */
    public function historyPage(Tenant $company, ?string $search, ?string $status, int $perPage = 10): array
    {
        // "!" meng-escape wildcard: disebut di query, agar semua database membacanya sama.
        $like = $search === null ? null : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

        $page = SubscriptionRenewal::query()->where('tenant_id', $company->getKey())
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($like !== null, fn ($query) => $query->where(fn ($words) => $words
                ->whereRaw("lower(note) like ? escape '!'", [$like])->orWhereRaw("lower(decision_note) like ? escape '!'", [$like])))
            ->latest('id')->paginate($perPage);

        return [
            'data' => array_map(fn (SubscriptionRenewal $renewal) => $this->present($renewal), $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(SubscriptionRenewal $renewal): array
    {
        return [
            'id' => $renewal->ulid,
            'months' => $renewal->months,
            'status' => $renewal->status,
            'note' => $renewal->note,
            'decision_note' => $renewal->decision_note,
            'proof' => $renewal->proof_path === null ? null : [
                'url' => route('lir-kit.subscription.proof', $renewal->ulid, false),
                'is_image' => ! str_ends_with($renewal->proof_path, '.pdf'),
            ],
            'requested_at' => $renewal->created_at->toDateString(),
            'decided_at' => $renewal->decided_at?->toDateString(),
        ];
    }

    /**
     * Posisi tanggal berakhir bila ditambah sekian bulan: dihitung dari yang lebih akhir, hari ini atau tanggal berakhir saat ini.
     */
    public function extendedUntil(Tenant $company, int $months): CarbonImmutable
    {
        $current = $company->subscription_expires_at;
        $base = CarbonImmutable::instance($current !== null && $current->isFuture() ? $current : now());

        return $base->addMonthsNoOverflow($months)->endOfDay();
    }

    /**
     * Persetujuan menambah bulan ke yang lebih akhir, hari ini atau tanggal berakhir saat ini, agar tidak ada hari terbayar yang hilang.
     */
    public function decide(SubscriptionRenewal $renewal, int|string $userId, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($renewal, $userId, $approve, $note) {
            $renewal = SubscriptionRenewal::query()->lockForUpdate()->findOrFail($renewal->getKey());

            if ($renewal->status !== SubscriptionRenewal::PENDING) {
                $this->fail(__('Pengajuan ini sudah diputuskan.'));
            }

            if ($approve) {
                $company = Tenant::query()->lockForUpdate()->findOrFail($renewal->tenant_id);
                $company->update(['subscription_expires_at' => $this->extendedUntil($company, $renewal->months)]);
            }

            $renewal->update([
                'status' => $approve ? SubscriptionRenewal::APPROVED : SubscriptionRenewal::REJECTED,
                'decision_note' => $note,
                'decided_by' => (string) $userId,
                'decided_at' => now(),
            ]);
        });
    }

    /**
     * Yang dibutuhkan setiap halaman tentang langganan perusahaan aktif; null bila langganan mati.
     *
     * @return array{status: string, read_only: bool, expires_at: string|null, days_left: int|null}|null
     */
    public function shared(): ?array
    {
        $company = self::enabled() ? $this->tenancy->current() : null;

        return $company === null ? null : [
            'status' => $this->status($company),
            'read_only' => ! $this->isWritable($company),
            'expires_at' => $company->subscription_expires_at?->toDateString(),
            'days_left' => $this->daysLeft($company),
            // Hari terakhir data masih boleh diubah.
            'grace_ends_at' => $company->subscription_expires_at?->copy()->addDays($this->graceDays())->toDateString(),
        ];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['subscription' => $message]);
    }
}
