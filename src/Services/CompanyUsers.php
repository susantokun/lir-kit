<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Models\Tenant;

/**
 * Aturan layar Pengguna saat perusahaan dipisah: menampilkan anggota perusahaan aktif, dan bagian akun (nama, email,
 * kata sandi, foto, status) hanya bisa diubah selama akun itu hanya milik perusahaan tersebut. Semua di sini
 * meloloskan apa pun selama perusahaan tidak dipisah.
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
     * Mempersempit query pengguna ke anggota perusahaan aktif.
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
     * Apakah penampil boleh mengubah akun itu sendiri. Akun yang juga dipakai perusahaan lain, superadmin, atau orang
     * dengan tingkat di atas penampil di perusahaan ini tidak boleh diubahnya.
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
     * Pemilik hanya diubah oleh pemilik, admin oleh pemilik dan admin.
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
