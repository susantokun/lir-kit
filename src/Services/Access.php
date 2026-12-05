<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\RolePermission;
use Lir\Kit\Models\Tenant;

/**
 * Roles and permissions. A permission is a string that is also a Gate ability (e.g. "lir-kit.users"); the application
 * lists its own in config 'lir-kit.permissions'. The "superadmin" role holds all of them.
 */
class Access
{
    /** @var array<string, list<string>> */
    private array $memo = [];

    /**
     * Permissions grouped for the role editor.
     *
     * @return list<array{label: string, permissions: list<array{key: string, label: string}>}>
     */
    public function groups(): array
    {
        $kit = [];

        foreach ([
            [config('lir-kit.ability'), __('Kelola pengaturan')],
            [self::usersAbility(), __('Kelola pengguna')],
            [self::rolesAbility(), __('Kelola peran')],
            [config('lir-kit.menu_ability'), __('Kelola menu')],
            [config('lir-kit.audit_ability'), __('Melihat log audit')],
            [config('lir-kit.mail_ability'), __('Mengatur email')],
            [config('lir-kit.design_ability'), __('Mengatur desain')],
            [config('lir-kit.health_ability'), __('Melihat kesiapan sistem')],
            [self::integrationAbility(), __('Mengelola API & webhook')],
        ] as [$key, $label]) {
            if (is_string($key) && $key !== '') {
                $kit[$key] ??= $label;
            }
        }

        $groups = [[
            'label' => __('Kit'),
            'permissions' => collect($kit)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
        ]];

        foreach ((array) config('lir-kit.permissions', []) as $label => $permissions) {
            $groups[] = [
                'label' => (string) $label,
                'permissions' => collect((array) $permissions)->map(fn ($text, $key) => ['key' => (string) $key, 'label' => (string) $text])->values()->all(),
            ];
        }

        return $groups;
    }

    /**
     * The groups the role editor offers: groups() without the checkboxes that would change nothing. With separate
     * companies the readiness checks are for the superadmin alone, and once menu, audit log, sender email and design
     * each have an ability of their own, so is everything still under the general one, except in the default company,
     * where it opens sign-in, SSO, session rules and site. keys() keeps them all, so the superadmin goes on passing them.
     *
     * @return list<array{label: string, permissions: list<array{key: string, label: string}>}>
     */
    public function assignableGroups(): array
    {
        $groups = $this->groups();

        if (! Tenancy::isolates()) {
            return $groups;
        }

        $idle = [config('lir-kit.health_ability')];

        $needed = [config('lir-kit.menu_ability'), config('lir-kit.audit_ability'), config('lir-kit.mail_ability'), config('lir-kit.design_ability')];

        // The API & Webhook page falls back to the manage ability too, once it is switched on.
        if (ApiTokens::enabled() || Webhooks::enabled()) {
            $needed[] = config('lir-kit.api_ability');
        }

        $inMain = auth()->check() && app(Tenancy::class)->current()?->isMain() === true;

        if (! $inMain && ! in_array(null, $needed, true)) {
            $idle[] = config('lir-kit.ability');
        }

        $groups[0]['permissions'] = array_values(array_filter($groups[0]['permissions'], fn (array $permission) => ! in_array($permission['key'], $idle, true)));

        return $groups;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return collect($this->groups())->flatMap(fn (array $g) => array_column($g['permissions'], 'key'))->unique()->values()->all();
    }

    public function knows(string $ability): bool
    {
        return in_array($ability, $this->keys(), true);
    }

    public static function usersAbility(): string
    {
        return config('lir-kit.users_ability') ?? config('lir-kit.ability');
    }

    public static function rolesAbility(): string
    {
        return config('lir-kit.roles_ability') ?? config('lir-kit.ability');
    }

    public static function designAbility(): string
    {
        return config('lir-kit.design_ability') ?? config('lir-kit.ability');
    }

    public static function healthAbility(): string
    {
        return config('lir-kit.health_ability') ?? config('lir-kit.ability');
    }

    public static function mailAbility(): string
    {
        return config('lir-kit.mail_ability') ?? config('lir-kit.ability');
    }

    public static function apiAbility(): string
    {
        return config('lir-kit.api_ability') ?? config('lir-kit.ability');
    }

    /**
     * The ability of the API & Webhook page while one of the two is switched on, otherwise null.
     */
    private static function integrationAbility(): ?string
    {
        return ApiTokens::enabled() || Webhooks::enabled() ? config('lir-kit.api_ability') : null;
    }

    public static function auditAbility(): string
    {
        return config('lir-kit.audit_ability') ?? config('lir-kit.ability');
    }

    /**
     * Every permission this person holds (all of them for a superadmin).
     *
     * @return list<string>
     */
    public function permissionsOf(?Authenticatable $user): array
    {
        if ($user === null) {
            return [];
        }

        $id = (string) $user->getAuthIdentifier();
        $scope = Tenancy::isolates() ? app(Tenancy::class)->scopeId() : '';

        return $this->memo[$scope.':'.$id] ??= $this->load($id, $scope);
    }

    public function allows(?Authenticatable $user, string $permission): bool
    {
        return in_array($permission, $this->permissionsOf($user), true);
    }

    /**
     * @return Collection<int, Role>
     */
    public function rolesOf(Authenticatable|string|int $user): Collection
    {
        $id = $user instanceof Authenticatable ? (string) $user->getAuthIdentifier() : (string) $user;

        return Role::query()->whereIn('id', $this->pivot()->where('user_id', $id)->pluck('role_id'))->orderBy('name')->get();
    }

    /**
     * Replaces the roles of a user.
     *
     * @param  list<int|string>  $roleIds
     */
    public function syncRoles(int|string $userId, array $roleIds): void
    {
        $userId = (string) $userId;
        $valid = Role::query()->whereIn('id', $roleIds)->pluck('id')->all();

        DB::transaction(function () use ($userId, $valid) {
            // Only this tenant's roles are replaced; roles of the same user in another tenant stay as they are.
            $this->pivot()->where('user_id', $userId)->whereIn('role_id', Role::query()->pluck('id'))->delete();

            foreach ($valid as $roleId) {
                $this->pivot()->insert(['role_id' => $roleId, 'user_id' => $userId]);
            }
        });

        $this->forget();
    }

    /**
     * The built-in role that holds everything; created the first time it is needed.
     */
    public function superadminRole(): Role
    {
        // With separate companies there is still only one, and it belongs to the application.
        $query = Tenancy::isolates() ? Role::withoutGlobalScope('tenant') : Role::query();

        return $query->firstOrCreate(
            ['key' => Role::SUPERADMIN] + (Tenancy::isolates() ? ['tenant_id' => '0'] : []),
            ['name' => __('Superadmin'), 'description' => __('Memegang semua hak akses.'), 'is_system' => true],
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    public function syncPermissions(Role $role, array $permissions): void
    {
        $permissions = array_values(array_intersect(array_unique($permissions), $this->keys()));

        DB::transaction(function () use ($role, $permissions) {
            RolePermission::query()->where('role_id', $role->getKey())->delete();

            foreach ($permissions as $permission) {
                RolePermission::query()->create(['role_id' => $role->getKey(), 'permission' => $permission]);
            }
        });

        $this->forget();
    }

    /**
     * A key for a new role that no role of this tenant uses yet.
     */
    public function uniqueKey(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'peran';
        $key = $base;
        $n = 2;

        while (Role::query()->where('key', $key)->exists()) {
            $key = $base.'_'.$n++;
        }

        return $key;
    }

    /**
     * How many users hold the superadmin role.
     */
    public function superadminCount(): int
    {
        return $this->pivot()->where('role_id', $this->superadminRole()->getKey())->count();
    }

    /**
     * How many users hold each role, keyed by role id.
     *
     * @return array<int|string, int>
     */
    public function userCounts(): array
    {
        return $this->pivot()->selectRaw('role_id, count(*) as total')->groupBy('role_id')->pluck('total', 'role_id')->map(fn ($n) => (int) $n)->all();
    }

    public function forget(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<string>
     */
    private function load(string $id, string $scope = ''): array
    {
        $roles = Role::query()->whereIn('id', $this->pivot()->where('user_id', $id)->pluck('role_id'))->with('permissions')->get();

        if ($roles->contains(fn (Role $role) => $role->key === Role::SUPERADMIN)) {
            return $this->keys();
        }

        $permissions = $roles->flatMap(fn (Role $role) => $role->permissions->pluck('permission'));

        return $permissions->merge($this->grantedByLevel($id, $scope))->unique()->values()->all();
    }

    /**
     * The owners and admins of a company run it: its users, roles, menu, sender email and audit log.
     *
     * @return list<string>
     */
    private function grantedByLevel(string $id, string $scope): array
    {
        if (! ctype_digit($scope) || $scope === '0') {
            return [];
        }

        $level = app(Tenancy::class)->members()->where('tenant_id', (int) $scope)->where('user_id', $id)->value('level');

        return in_array($level, [Tenant::OWNER, Tenant::ADMIN], true)
            ? array_values(array_filter([config('lir-kit.ability'), self::usersAbility(), self::rolesAbility(), config('lir-kit.menu_ability'), self::auditAbility(), self::mailAbility(), self::designAbility(), self::integrationAbility()]))
            : [];
    }

    private function pivot(): Builder
    {
        return DB::table(config('lir-kit.tables.role_user', 'lir_role_user'));
    }
}
