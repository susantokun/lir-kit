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
 * How long a company may use the application, and what it gets. A company without an end date is not limited. After
 * the end date there are a few days of grace, then the company is read-only; other companies are not affected.
 * This is separate from the license of the whole installation (LicenseState).
 *
 * With subscriptions off (config 'lir-kit.tenants.subscription') companies work without end dates, user limits or
 * packages: whatever is still stored about them holds nothing back, and only the license limits the installation.
 */
class Subscription
{
    public const VALID = 'valid';

    public const GRACE = 'grace';

    public const EXPIRED = 'expired';

    /** Quick choices on the Langganan page, in months. */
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
     * Whole days until the end date (negative once past); null without one.
     */
    public function daysLeft(Tenant $company): ?int
    {
        return ! self::enabled() || $company->subscription_expires_at === null
            ? null
            : (int) now()->startOfDay()->diffInDays($company->subscription_expires_at->copy()->startOfDay(), false);
    }

    /**
     * The packages of config 'lir-kit.tenants.packages'.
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
     * Whether a company may use a feature such as "SALES.invoice": its package (when it has one that lists modules)
     * and the installation's license must both allow it.
     */
    public function allows(?Tenant $company, string $feature): bool
    {
        if (! $this->license->allows($feature)) {
            return false;
        }

        if (! self::enabled() || $company?->package === null) {
            return true;
        }

        // A package that is no longer in the config unlocks nothing.
        $package = $this->packages()[$company->package] ?? null;

        if ($package === null) {
            return false;
        }

        return $package['modules'] === null || in_array(explode('.', $feature)[0], $package['modules'], true);
    }

    /**
     * Refuses one more member or invitation once the company's user limit is used up.
     */
    public function guardUserLimit(Tenant $company, int $alreadyCounted): void
    {
        if (self::enabled() && $company->max_users !== null && $alreadyCounted >= $company->max_users) {
            throw ValidationException::withMessages(['email' => __('Batas :count user perusahaan ini sudah tercapai.', ['count' => $company->max_users])]);
        }
    }

    /** Where proofs of payment are kept: a private disk, read only through the kit's own route. */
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
            // Locked, so two quick clicks cannot make two requests.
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
     * The latest requests of one company, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(Tenant $company, int $limit = 10): array
    {
        return SubscriptionRenewal::query()->where('tenant_id', $company->getKey())->latest('id')->limit($limit)->get()
            ->map(fn (SubscriptionRenewal $renewal) => $this->present($renewal))->all();
    }

    /**
     * The history page by page, for the table with its search (the notes) and status filter.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, last_page: int}}
     */
    public function historyPage(Tenant $company, ?string $search, ?string $status, int $perPage = 10): array
    {
        // "!" escapes the wildcards: named in the query, so every database reads it the same way.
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
     * Where the end date would move to when that many months are added: counted from whichever is later, today or the
     * current end date.
     */
    public function extendedUntil(Tenant $company, int $months): CarbonImmutable
    {
        $current = $company->subscription_expires_at;
        $base = CarbonImmutable::instance($current !== null && $current->isFuture() ? $current : now());

        return $base->addMonthsNoOverflow($months)->endOfDay();
    }

    /**
     * An approval adds the months to whichever is later, today or the current end date, so no paid day is lost.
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
     * What every page needs about the current company's subscription; null with subscriptions off.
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
            // The last day on which the data may still be changed.
            'grace_ends_at' => $company->subscription_expires_at?->copy()->addDays($this->graceDays())->toDateString(),
        ];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['subscription' => $message]);
    }
}
