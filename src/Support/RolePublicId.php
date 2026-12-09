<?php

namespace Lir\Kit\Support;

use Lir\Kit\Models\Role;

/**
 * Id peran seperti dikenal browser: ulid-nya selama pengguna dikenal lewat ulid (lihat UserPublicId), selain itu angka.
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
     * Primary key di balik id yang dikirim browser; null bila tidak ada peran tenant ini yang memilikinya.
     */
    public function keyFor(string $id): ?int
    {
        if (! $this->enabled()) {
            return ctype_digit($id) ? (int) $id : null;
        }

        return Role::query()->where('ulid', $id)->value('id');
    }
}
