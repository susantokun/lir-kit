<?php

namespace Lir\Kit\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Features;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;

/**
 * Companies (tenants) and who belongs to them. The company a person works in is kept in the session and checked
 * against their memberships on every request, so a removed member loses it at once.
 */
class Tenancy
{
    public const SESSION = 'lir_tenant';

    /** @var list<int> */
    private array $acting = [];

    /** True while the company in use is being worked out, so the queries it needs are not scoped by it. */
    private bool $resolving = false;

    /** @var array<int, bool> */
    private array $provisioned = [];

    public static function enabled(): bool
    {
        return filter_var(config('lir-kit.tenants.enabled', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Whether users, roles, menu, sender email and audit log belong to each company (config
     * 'lir-kit.tenants.isolate', on by default). An application with its own 'tenant_resolver' keeps deciding itself.
     */
    public static function isolates(): bool
    {
        return self::enabled()
            && filter_var(config('lir-kit.tenants.isolate', true), FILTER_VALIDATE_BOOL)
            && config('lir-kit.tenant_resolver') === null;
    }

    /**
     * Who manages every company: the superadmin. Without isolation, whoever holds the settings ability.
     */
    public function managesAll(?Authenticatable $user): bool
    {
        return self::isolates() ? $this->isSuperadmin($user) : $this->holdsSettings($user);
    }

    /**
     * The company that keeps a name and look of its own for this request; null where the application's apply: companies
     * are not separate, nobody is signed in, or the default company is in use (its settings are the application's).
     */
    public function identityCompany(): ?Tenant
    {
        if (! self::isolates() || ($this->acting === [] && ! Auth::check())) {
            return null;
        }

        $company = $this->current(Auth::user());

        return $company === null || $company->isMain() ? null : $company;
    }

    /**
     * Whether this person may change what is shared by every company (sign-in, SSO, site, design, license).
     */
    public function runsPlatform(?Authenticatable $user): bool
    {
        return ! self::isolates() || $this->isSuperadmin($user);
    }

    /**
     * Whether this person may change the application's sign-in, SSO, session rules, site and license: the superadmin, and
     * whoever works in the default company, which stands for the application (each screen still asks its ability).
     */
    public function runsApplication(?Authenticatable $user): bool
    {
        if ($this->runsPlatform($user)) {
            return true;
        }

        return $user !== null && $this->current($user)?->isMain() === true;
    }

    /**
     * Only a superadmin opens and removes companies. Without the kit's roles, whoever manages all stands in.
     */
    public function isSuperadmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (! Features::enabled(Features::ACCESS)) {
            return $this->holdsSettings($user);
        }

        $visibility = app(SuperadminVisibility::class);

        // Asked while the company in use is still being worked out, so it must not depend on it.
        return self::isolates() ? $visibility->holdsSuperadmin($user->getAuthIdentifier()) : $visibility->isSuperadmin($user);
    }

    private function holdsSettings(?Authenticatable $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(config('lir-kit.ability'));
    }

    /**
     * The tenant id that roles, menu and the like are filtered by: the company in use, '0' for the application itself
     * (nobody signed in, console, seeders), 'none' for an account that belongs to no company.
     */
    public function scopeId(): string
    {
        if ($this->acting !== []) {
            return (string) end($this->acting);
        }

        if ($this->resolving || ! Auth::check()) {
            return '0';
        }

        $memo = 'lir_scope.'.Auth::id();

        if (! request()->attributes->has($memo)) {
            $this->resolving = true;

            try {
                $company = $this->current(Auth::user());
            } finally {
                $this->resolving = false;
            }

            request()->attributes->set($memo, $company === null ? 'none' : (string) $company->getKey());
        }

        return (string) request()->attributes->get($memo);
    }

    /**
     * Drops what was remembered for this request after memberships or the chosen company change.
     */
    public function forgetScope(): void
    {
        foreach (request()->attributes->keys() as $key) {
            if (str_starts_with((string) $key, 'lir_scope.')) {
                request()->attributes->remove($key);
            }
        }

        app(Access::class)->forget();
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return $user !== null && ($this->isSuperadmin($user) || filter_var(config('lir-kit.tenants.allow_create', false), FILTER_VALIDATE_BOOL));
    }

    /**
     * The default company, made the first time it is needed.
     */
    public function main(): Tenant
    {
        return Tenant::query()->firstOrCreate(['slug' => Tenant::MAIN], ['name' => 'MAIN']);
    }

    /**
     * An account that belongs to no company at all is put in the default one (config 'tenants.join_main').
     */
    public function joinMain(Authenticatable $user): void
    {
        $key = (string) $user->getAuthIdentifier();

        if (! filter_var(config('lir-kit.tenants.join_main', true), FILTER_VALIDATE_BOOL) || $this->members()->where('user_id', $key)->exists()) {
            return;
        }

        $this->add($this->main(), $key, $this->isSuperadmin($user) ? Tenant::OWNER : Tenant::MEMBER);
    }

    /**
     * The active companies this person may open (every one of them for a superadmin), each with a `level` attribute.
     *
     * @return Collection<int, Tenant>
     */
    public function of(?Authenticatable $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        $this->joinMain($user);
        $levels = $this->members()->where('user_id', (string) $user->getAuthIdentifier())->pluck('level', 'tenant_id');
        $all = $this->isSuperadmin($user);

        return Tenant::query()->when(! $all, fn ($query) => $query->whereIn('id', $levels->keys()))->where('is_active', true)->orderBy('name')->get()
            ->each(fn (Tenant $tenant) => $tenant->setAttribute('level', $all ? Tenant::OWNER : $levels[$tenant->id]));
    }

    /**
     * The company in use: the one in the address, else the one chosen in this session when still a member, else the
     * default one, else the first one.
     */
    public function current(?Authenticatable $user = null): ?Tenant
    {
        if ($this->acting !== []) {
            return Tenant::query()->find(end($this->acting));
        }

        $routed = request()->attributes->get('lir_company');

        if ($routed instanceof Tenant && ($user === null || $user->getAuthIdentifier() === Auth::id())) {
            return $routed;
        }

        $person = $user ?? Auth::user();
        $tenants = $this->of($person);
        $chosen = request()->hasSession() ? request()->session()->get(self::SESSION) : null;

        // A new sign-in goes back to the company worked in last, as long as the person still belongs to it.
        if ($chosen === null && $person !== null) {
            $chosen = app(UserPreferences::class)->of($person)['tenant_id'];
        }

        $company = $tenants->firstWhere('id', $chosen) ?? $tenants->firstWhere('slug', Tenant::MAIN) ?? $tenants->first();

        if ($company !== null) {
            $this->provision($company);
        }

        return $company;
    }

    public function currentId(?Authenticatable $user = null): ?int
    {
        if ($this->acting !== []) {
            return end($this->acting);
        }

        return $this->current($user)?->getKey();
    }

    /**
     * Opens the company named in the address for this request.
     */
    public function open(Tenant $tenant): void
    {
        $this->provision($tenant);
        request()->attributes->set('lir_company', $tenant);
        $this->forgetScope();

        if (request()->hasSession()) {
            $this->switchTo($tenant);
        }
    }

    public function switchTo(Tenant $tenant): void
    {
        if (request()->session()->get(self::SESSION) !== $tenant->getKey() && Auth::check()) {
            app(UserPreferences::class)->save(Auth::user(), ['tenant_id' => $tenant->getKey()]);
        }

        request()->session()->put(self::SESSION, $tenant->getKey());
        $this->forgetScope();
    }

    /**
     * Runs the callback inside a company, for queued jobs and commands where nobody is signed in.
     */
    public function actingAs(int $tenantId, Closure $callback): mixed
    {
        $this->acting[] = $tenantId;

        try {
            return $callback();
        } finally {
            array_pop($this->acting);
        }
    }

    public function levelOf(int|string $userId, Tenant $tenant): ?string
    {
        return $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->value('level');
    }

    public function add(Tenant $tenant, int|string $userId, string $level): void
    {
        if ($this->levelOf($userId, $tenant) !== null) {
            $this->setLevel($tenant, $userId, $level);

            return;
        }

        $this->members()->insert(['tenant_id' => $tenant->getKey(), 'user_id' => (string) $userId, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]);
        $this->forgetScope();
        $this->provision($tenant);

        if (self::isolates() && $tenant->isMain()) {
            $this->moveAssignments($tenant, [(string) $userId]);
        }
    }

    public function setLevel(Tenant $tenant, int|string $userId, string $level): void
    {
        $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->update(['level' => $level, 'updated_at' => now()]);
        $this->forgetScope();
    }

    /**
     * Takes a person out of a company, together with the roles they held there.
     */
    public function remove(Tenant $tenant, int|string $userId): void
    {
        $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->delete();

        if (self::isolates() && Features::enabled(Features::ACCESS)) {
            $this->assignments()->where('user_id', (string) $userId)->whereIn('role_id', $this->roleIds($tenant))->delete();
        }

        $this->forgetScope();
    }

    public function forgetUser(int|string $userId): void
    {
        $this->members()->where('user_id', (string) $userId)->delete();

        if (self::isolates() && Features::enabled(Features::ACCESS)) {
            $this->assignments()->where('user_id', (string) $userId)->delete();
        }

        $this->forgetScope();
    }

    /**
     * How many companies a person belongs to. An account in more than one is not any single company's to change.
     */
    public function countOf(int|string $userId): int
    {
        return $this->members()->where('user_id', (string) $userId)->count();
    }

    /**
     * Gives a company its own roles the first time it is used: copies of the application's roles (the ones made
     * outside any company), or "Admin" and "Anggota" when there are none. The default company also takes over what
     * existed before companies were separated: role assignments and the menu arrangement.
     */
    public function provision(Tenant $company): void
    {
        $id = (int) $company->getKey();

        if (! self::isolates() || ! Features::enabled(Features::ACCESS) || isset($this->provisioned[$id])) {
            return;
        }

        $this->provisioned[$id] = true;

        if (Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $id)->exists()) {
            return;
        }

        DB::transaction(function () use ($company, $id) {
            $templates = Role::withoutGlobalScope('tenant')->where('tenant_id', '0')->where('key', '!=', Role::SUPERADMIN)->with('permissions')->get()
                ->map(fn (Role $role) => [$role->key, $role->name, $role->getAttribute('description'), $role->permissions->pluck('permission')->all()])->all();

            if ($templates === []) {
                $templates = [
                    ['admin', 'Admin', __('Mengelola pengguna dan pengaturan perusahaan.'), []],
                    ['anggota', 'Anggota', __('Tanpa akses pengaturan.'), []],
                ];
            }

            foreach ($templates as [$key, $name, $description, $permissions]) {
                $role = Role::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => (string) $id, 'key' => $key], ['name' => $name, 'description' => $description]);

                if ($role->wasRecentlyCreated) {
                    app(Access::class)->syncPermissions($role, $permissions);
                }
            }

            if ($company->isMain()) {
                $this->adoptUsers($company);
                $this->moveAssignments($company, $this->members()->where('tenant_id', $id)->pluck('user_id')->map(fn ($user) => (string) $user)->all());
                $this->moveApplicationData($company);
            }
        });
    }

    /**
     * Accounts that belong to no company yet (made before companies existed, never signed in since) join the default
     * one, so its Pengguna screen does not lose them. Off with config 'tenants.join_main'.
     */
    private function adoptUsers(Tenant $company): void
    {
        if (! filter_var(config('lir-kit.tenants.join_main', true), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $taken = $this->members()->distinct()->pluck('user_id')->flip();
        $query = app(UserDirectory::class)->query();
        $visibility = app(SuperadminVisibility::class);
        $now = now();

        $query->select($query->getModel()->getQualifiedKeyName())->lazyById(500)
            ->map(fn ($user) => (string) $user->getKey())
            ->reject(fn (string $id) => $taken->has($id))
            ->chunk(500)
            ->each(fn ($ids) => $this->members()->insert($ids->map(fn (string $id) => [
                'tenant_id' => $company->getKey(),
                'user_id' => $id,
                'level' => $visibility->holdsSuperadmin($id) ? Tenant::OWNER : Tenant::MEMBER,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all()));
    }

    /**
     * Removes what belongs to a company alone, once the company itself is deleted.
     */
    public function purge(Tenant $company): void
    {
        $this->members()->where('tenant_id', $company->getKey())->delete();

        if (! self::isolates()) {
            return;
        }

        $id = (string) $company->getKey();

        if (Features::enabled(Features::ACCESS)) {
            $roles = $this->roleIds($company);
            $this->assignments()->whereIn('role_id', $roles)->delete();
            DB::table(config('lir-kit.tables.role_permissions', 'lir_role_permissions'))->whereIn('role_id', $roles)->delete();
            Role::withoutGlobalScope('tenant')->where('tenant_id', $id)->delete();
        }

        DB::table(config('lir-kit.tables.menu', 'lir_menu_settings'))->where('tenant_id', $id)->delete();
        app(SiteSettings::class)->forgetPictures($company);

        foreach (['mail', 'site', 'design'] as $key) {
            Setting::query()->whereKey($key.':'.$id)->delete();
            cache()->forget('lir-kit:setting:'.$key.':'.$id);
        }

        unset($this->provisioned[(int) $id]);
        $this->forgetScope();
    }

    /**
     * Moves the application-wide roles these people hold to the same roles of the company.
     *
     * @param  list<string>  $userIds
     */
    private function moveAssignments(Tenant $company, array $userIds): void
    {
        if ($userIds === [] || ! Features::enabled(Features::ACCESS)) {
            return;
        }

        $own = Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $company->getKey())->pluck('id', 'key');
        $application = Role::withoutGlobalScope('tenant')->where('tenant_id', '0')->where('key', '!=', Role::SUPERADMIN)->pluck('key', 'id');

        foreach ($this->assignments()->whereIn('user_id', $userIds)->whereIn('role_id', $application->keys())->get() as $row) {
            $target = $own[$application[$row->role_id]] ?? null;

            if ($target === null) {
                continue;
            }

            $this->assignments()->insertOrIgnore(['role_id' => $target, 'user_id' => (string) $row->user_id]);
            $this->assignments()->where('role_id', $row->role_id)->where('user_id', (string) $row->user_id)->delete();
        }

        app(Access::class)->forget();
    }

    private function moveApplicationData(Tenant $company): void
    {
        $id = (string) $company->getKey();
        $menu = config('lir-kit.tables.menu', 'lir_menu_settings');

        if (! DB::table($menu)->where('tenant_id', $id)->exists()) {
            DB::table($menu)->where('tenant_id', '0')->update(['tenant_id' => $id]);
        }
    }

    /**
     * @return list<int>
     */
    private function roleIds(Tenant $company): array
    {
        return Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $company->getKey())->pluck('id')->all();
    }

    private function assignments(): Builder
    {
        return DB::table(config('lir-kit.tables.role_user', 'lir_role_user'));
    }

    public function owners(Tenant $tenant): int
    {
        return $this->members()->where('tenant_id', $tenant->getKey())->where('level', Tenant::OWNER)->count();
    }

    public function members(): Builder
    {
        return DB::table(config('lir-kit.tables.tenant_user', 'lir_tenant_user'));
    }
}
