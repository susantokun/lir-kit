<?php

namespace Lir\Kit\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Features;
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

    /** The company named in the address of this request. */
    private ?Tenant $routed = null;

    public static function enabled(): bool
    {
        return filter_var(config('lir-kit.tenants.enabled', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Whoever holds the settings ability manages every company.
     */
    public function managesAll(?Authenticatable $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(config('lir-kit.ability'));
    }

    /**
     * Only a superadmin opens and removes companies. Without the kit's roles, whoever manages all stands in.
     */
    public function isSuperadmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        return Features::enabled(Features::ACCESS)
            ? app(SuperadminVisibility::class)->isSuperadmin($user)
            : $this->managesAll($user);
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

        if ($this->routed !== null && ($user === null || $user->getAuthIdentifier() === Auth::id())) {
            return $this->routed;
        }

        $tenants = $this->of($user ?? Auth::user());
        $chosen = request()->hasSession() ? request()->session()->get(self::SESSION) : null;

        return $tenants->firstWhere('id', $chosen) ?? $tenants->firstWhere('slug', Tenant::MAIN) ?? $tenants->first();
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
        $this->routed = $tenant;

        if (request()->hasSession()) {
            $this->switchTo($tenant);
        }
    }

    public function switchTo(Tenant $tenant): void
    {
        request()->session()->put(self::SESSION, $tenant->getKey());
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
    }

    public function setLevel(Tenant $tenant, int|string $userId, string $level): void
    {
        $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->update(['level' => $level, 'updated_at' => now()]);
    }

    public function remove(Tenant $tenant, int|string $userId): void
    {
        $this->members()->where('tenant_id', $tenant->getKey())->where('user_id', (string) $userId)->delete();
    }

    public function forgetUser(int|string $userId): void
    {
        $this->members()->where('user_id', (string) $userId)->delete();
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
