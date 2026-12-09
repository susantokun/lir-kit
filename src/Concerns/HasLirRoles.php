<?php

namespace Lir\Kit\Concerns;

use Illuminate\Support\Collection;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;

/**
 * Opsional, untuk model User aplikasi: menanyakan peran kit alih-alih menyimpan kode peran sendiri.
 */
trait HasLirRoles
{
    /**
     * @return Collection<int, Role>
     */
    public function lirRoles(): Collection
    {
        return app(Access::class)->rolesOf($this);
    }

    public function hasLirPermission(string $permission): bool
    {
        return app(Access::class)->allows($this, $permission);
    }

    public function isLirSuperadmin(): bool
    {
        return $this->lirRoles()->contains(fn (Role $role) => $role->key === Role::SUPERADMIN);
    }
}
