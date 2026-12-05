<?php

namespace Lir\Kit\Support;

use Lir\Kit\Models\Role;

/**
 * The id of a role as the browser knows it: its ulid while users are known by theirs (see UserPublicId), otherwise the number.
 */
class RolePublicId
{
    public function enabled(): bool
    {
        return app(UserPublicId::class)->enabled();
    }

    public function of(Role $role): int|string
    {
        return $this->enabled() ? (string) $role->getAttribute('ulid') : $role->getKey();
    }

    /**
     * The primary key behind an id the browser sent; null when no role of this tenant has it.
     */
    public function keyFor(string $id): ?int
    {
        if (! $this->enabled()) {
            return ctype_digit($id) ? (int) $id : null;
        }

        return Role::query()->where('ulid', $id)->value('id');
    }
}
