<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Lir\Kit\Models\Role;

/**
 * Dengan config 'lir-kit.hide_superadmin' menyala, superadmin (dan perannya) hanya ada bagi superadmin lain: tidak
 * tampil di layar pengguna dan peran, log audit, dan riwayat masuk.
 */
class SuperadminVisibility
{
    public function __construct(private Access $access) {}

    /**
     * Apakah superadmin harus disembunyikan dari penampil ini. Yang tidak masuk dianggap bukan superadmin.
     */
    public function hiddenFrom(?Authenticatable $viewer): bool
    {
        return filter_var(config('lir-kit.hide_superadmin', false), FILTER_VALIDATE_BOOL) && ! $this->isSuperadmin($viewer);
    }

    /**
     * Apakah peran superadmin harus disembunyikan dari penampil ini: bila superadmin disembunyikan, dan selalu di dalam
     * perusahaan terpisah, tempat hanya superadmin yang boleh memberikannya.
     */
    public function hidesRole(?Authenticatable $viewer): bool
    {
        return $this->hiddenFrom($viewer) || (Tenancy::isolates() && ! $this->isSuperadmin($viewer));
    }

    public function isSuperadmin(?Authenticatable $user): bool
    {
        return $user !== null && $this->access->rolesOf($user)->contains(fn (Role $role) => $role->key === Role::SUPERADMIN);
    }

    /**
     * Apakah akun ini superadmin di tenant mana pun (kata sandi dipakai bersama semua tenant).
     */
    public function holdsSuperadmin(int|string $userId): bool
    {
        $roles = config('lir-kit.tables.roles', 'lir_roles');
        $pivot = config('lir-kit.tables.role_user', 'lir_role_user');

        return DB::table($pivot)->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
            ->where("{$roles}.key", Role::SUPERADMIN)->where("{$pivot}.user_id", (string) $userId)->exists();
    }

    /**
     * Pengguna yang tidak boleh diketahui penampil ini: siapa pun yang superadmin di tenant mana pun, kecuali penampilnya.
     *
     * @return list<string>
     */
    public function hiddenUserIds(?Authenticatable $viewer): array
    {
        if (! $this->hiddenFrom($viewer)) {
            return [];
        }

        $roles = config('lir-kit.tables.roles', 'lir_roles');
        $pivot = config('lir-kit.tables.role_user', 'lir_role_user');

        return DB::table($pivot)->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
            ->where("{$roles}.key", Role::SUPERADMIN)
            ->when($viewer !== null, fn ($query) => $query->where("{$pivot}.user_id", '!=', (string) $viewer?->getAuthIdentifier()))
            ->distinct()->pluck("{$pivot}.user_id")->map(fn ($id) => (string) $id)->all();
    }

    public function hidesUser(?Authenticatable $viewer, int|string $userId): bool
    {
        return in_array((string) $userId, $this->hiddenUserIds($viewer), true);
    }
}
