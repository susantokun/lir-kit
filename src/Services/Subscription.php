<?php

namespace Lir\Kit\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Models\SubscriptionRenewal;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Support\Licensing\LicenseState;

/**
 * How long a company may use the application, and what it gets. A company without an end date is not limited. After
 * the end date there are a few days of grace, then the company is read-only; other companies are not affected.
 * This is separate from the license of the whole installation (LicenseState).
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

    public function graceDays(): int
    {
        return max(0, (int) config('lir-kit.tenants.grace_days', 7));
    }

    public function status(?Tenant $company): string
    {
        $expires = $company?->subscription_expires_at;

        if ($expires === null || $expires->isFuture()) {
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
        return $company->subscription_expires_at === null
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

        if ($company?->package === null) {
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
        if ($company->max_users !== null && $alreadyCounted >= $company->max_users) {
            throw ValidationException::withMessages(['email' => __('Batas :count user perusahaan ini sudah tercapai.', ['count' => $company->max_users])]);
        }
    }

    public function request(Tenant $company, int|string $userId, int $months, ?string $note): SubscriptionRenewal
    {
        return DB::transaction(function () use ($company, $userId, $months, $note) {
            // Locked, so two quick clicks cannot make two requests.
            $company = Tenant::query()->lockForUpdate()->findOrFail($company->getKey());

            if ($company->subscription_expires_at === null) {
                $this->fail(__('Langganan tanpa batas waktu, tidak perlu diperpanjang.'));
            }

            if (SubscriptionRenewal::query()->where('tenant_id', $company->getKey())->where('status', SubscriptionRenewal::PENDING)->exists()) {
                $this->fail(__('Masih ada pengajuan yang menunggu keputusan.'));
            }

            return SubscriptionRenewal::query()->create([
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
                $current = $company->subscription_expires_at;
                $base = CarbonImmutable::instance($current !== null && $current->isFuture() ? $current : now());
                $company->update(['subscription_expires_at' => $base->addMonthsNoOverflow($renewal->months)->endOfDay()]);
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
     * What every page needs about the current company's subscription.
     *
     * @return array{status: string, read_only: bool, expires_at: string|null, days_left: int|null}|null
     */
    public function shared(): ?array
    {
        $company = $this->tenancy->current();

        return $company === null ? null : [
            'status' => $this->status($company),
            'read_only' => ! $this->isWritable($company),
            'expires_at' => $company->subscription_expires_at?->toDateString(),
            'days_left' => $this->daysLeft($company),
        ];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['subscription' => $message]);
    }
}
