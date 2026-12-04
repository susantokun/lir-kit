<?php

namespace Lir\Kit\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

    public function canCreate(?Authenticatable $user): bool
    {
        return $user !== null && ($this->managesAll($user) || filter_var(config('lir-kit.tenants.allow_create', false), FILTER_VALIDATE_BOOL));
    }

    /**
     * The active companies this person belongs to, each with a `level` attribute.
     *
     * @return Collection<int, Tenant>
     */
    public function of(?Authenticatable $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        $levels = $this->members()->where('user_id', (string) $user->getAuthIdentifier())->pluck('level', 'tenant_id');

        return Tenant::query()->whereIn('id', $levels->keys())->where('is_active', true)->orderBy('name')->get()
            ->each(fn (Tenant $tenant) => $tenant->setAttribute('level', $levels[$tenant->id]));
    }

    /**
     * The company in use: the one chosen in this session when still a member, otherwise the first one.
     */
    public function current(?Authenticatable $user = null): ?Tenant
    {
        if ($this->acting !== []) {
            return Tenant::query()->find(end($this->acting));
        }

        $tenants = $this->of($user ?? Auth::user());
        $chosen = request()->hasSession() ? request()->session()->get(self::SESSION) : null;

        return $tenants->firstWhere('id', $chosen) ?? $tenants->first();
    }

    public function currentId(?Authenticatable $user = null): ?int
    {
        if ($this->acting !== []) {
            return end($this->acting);
        }

        return $this->current($user)?->getKey();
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
