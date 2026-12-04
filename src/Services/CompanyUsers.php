<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Models\Tenant;

/**
 * The rules of the Pengguna screen once companies are separate: it shows the members of the company in use, and what
 * is part of the account itself (name, email, password, photo, status) is only open to change while the account
 * belongs to that company alone. Everything here lets all through while companies are not separate.
 */
class CompanyUsers
{
    public function __construct(private Tenancy $tenancy, private SuperadminVisibility $visibility) {}

    public function company(): ?Tenant
    {
        if (! Tenancy::isolates()) {
            return null;
        }

        return $this->tenancy->current(request()->user()) ?? abort(403, __('Anda belum menjadi anggota perusahaan mana pun.'));
    }

    /**
     * Narrows a query of users to the members of the company in use.
     */
    public function restrict(Builder $query): Builder
    {
        $company = $this->company();

        return $company === null ? $query : $query->whereIn(
            $query->getModel()->getQualifiedKeyName(),
            $this->tenancy->members()->where('tenant_id', $company->getKey())->pluck('user_id')->all(),
        );
    }

    public function belongs(int|string $userId): bool
    {
        $company = $this->company();

        return $company === null || $this->tenancy->levelOf($userId, $company) !== null;
    }

    /**
     * Whether the viewer may change the account itself. An account used by another company too, a superadmin, or
     * someone ranked above the viewer in this company is not theirs to change.
     */
    public function manageable(?Authenticatable $viewer, int|string $userId): bool
    {
        $company = $this->company();

        if ($company === null || (string) $viewer?->getAuthIdentifier() === (string) $userId || $this->tenancy->isSuperadmin($viewer)) {
            return true;
        }

        return ! $this->visibility->holdsSuperadmin($userId)
            && $this->tenancy->countOf($userId) <= 1
            && $this->mayActOn($viewer, $userId);
    }

    /**
     * Owners are only touched by owners, admins by owners and admins.
     */
    public function mayActOn(?Authenticatable $viewer, int|string $userId): bool
    {
        $company = $this->company();

        if ($company === null || $this->tenancy->isSuperadmin($viewer)) {
            return true;
        }

        $own = $viewer === null ? null : $this->tenancy->levelOf($viewer->getAuthIdentifier(), $company);

        return match ($this->tenancy->levelOf($userId, $company)) {
            Tenant::OWNER => $own === Tenant::OWNER,
            Tenant::ADMIN => in_array($own, [Tenant::OWNER, Tenant::ADMIN], true),
            default => true,
        };
    }

    public function guardManageable(?Authenticatable $viewer, int|string $userId): void
    {
        if (! $this->manageable($viewer, $userId)) {
            throw ValidationException::withMessages(['user' => $this->refusal()]);
        }
    }

    public function refusal(): string
    {
        return __('Akun ini juga dipakai di luar perusahaan ini atau tingkatnya di atas Anda, jadi data akunnya tidak bisa Anda ubah.');
    }
}
