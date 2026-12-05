<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Lir\Kit\Models\UserPreference;
use Throwable;

/**
 * What a person chose for themselves besides the language (see Locales): theme, whether the sidebar is open, and the
 * company worked in last. A table that does not have these columns yet just remembers nothing.
 */
class UserPreferences
{
    public const APPEARANCES = ['light', 'dark', 'system'];

    /**
     * @return array{appearance: ?string, sidebar_open: ?bool, tenant_id: ?int}
     */
    public function of(Authenticatable $user): array
    {
        try {
            $row = UserPreference::query()->where('user_id', (string) $user->getAuthIdentifier())->first()?->getAttributes() ?? [];
        } catch (Throwable) {
            // Updated but not migrated yet: every page must keep working.
            $row = [];
        }

        return [
            'appearance' => in_array($row['appearance'] ?? null, self::APPEARANCES, true) ? $row['appearance'] : null,
            'sidebar_open' => isset($row['sidebar_open']) ? (bool) $row['sidebar_open'] : null,
            'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
        ];
    }

    /**
     * Saves the choices given and leaves the others alone.
     *
     * @param  array{appearance?: string, sidebar_open?: bool, tenant_id?: int}  $choices
     */
    public function save(Authenticatable $user, array $choices): void
    {
        if ($choices === []) {
            return;
        }

        try {
            UserPreference::query()->updateOrCreate(['user_id' => (string) $user->getAuthIdentifier()], $choices);
        } catch (Throwable $e) {
            // A preference that cannot be kept must not break what the person is doing.
            report($e);
        }
    }
}
