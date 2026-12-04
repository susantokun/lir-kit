<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Lir\Kit\Models\Role;

/**
 * With config 'lir-kit.hide_superadmin' on, superadmins (and their role) exist only for other superadmins: they are
 * left out of the user and role screens, the audit log, and anyone's view of sign-in history.
 */
class SuperadminVisibility
{
    public function __construct(private Access $access) {}

    /**
     * Whether superadmins must be kept from this viewer. Nobody signed in counts as not being one.
     */
    public function hiddenFrom(?Authenticatable $viewer): bool
    {
        return filter_var(config('lir-kit.hide_superadmin', false), FILTER_VALIDATE_BOOL) && ! $this->isSuperadmin($viewer);
    }

    /**
     * Whether the superadmin role must be kept from this viewer: when superadmins are hidden, and always inside a
     * separate company, where nobody but a superadmin may hand it out.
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
     * Whether this account is a superadmin in any tenant (a password is shared by all of them).
     */
    public function holdsSuperadmin(int|string $userId): bool
    {
        $roles = config('lir-kit.tables.roles', 'lir_roles');
        $pivot = config('lir-kit.tables.role_user', 'lir_role_user');

        return DB::table($pivot)->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
            ->where("{$roles}.key", Role::SUPERADMIN)->where("{$pivot}.user_id", (string) $userId)->exists();
    }

    /**
     * The users this viewer must not learn about: whoever is a superadmin in any tenant, except the viewer.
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
