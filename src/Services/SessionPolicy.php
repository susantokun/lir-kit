<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lir\Kit\Features;
use Lir\Kit\Models\MenuSetting;
use Lir\Kit\Models\Setting;
use Throwable;

/**
 * Whether an account may be signed in at only one place. Chosen per tenant (one choice when there are no tenants),
 * starting from config 'lir-kit.sessions.single'. A person who belongs to several tenants is held to the strictest.
 */
class SessionPolicy
{
    private const KEY = 'single_session';

    /**
     * The setting of the current tenant, as the settings screen shows it.
     */
    public function enabled(): bool
    {
        return $this->forTenant($this->currentTenant());
    }

    public function save(bool $single): void
    {
        $choices = $this->choices();
        $choices[$this->currentTenant()] = $single;

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $choices]);
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    /**
     * Whether this person is held to one session: true when any of their tenants asks for it.
     */
    public function enforcedFor(Authenticatable $user): bool
    {
        if (! Features::enabled(Features::SESSIONS)) {
            return false;
        }

        foreach ($this->tenantsOf($user) as $tenant) {
            if ($this->forTenant($tenant)) {
                return true;
            }
        }

        return false;
    }

    private function currentTenant(): string
    {
        return Tenancy::isolates() ? '0' : MenuSetting::tenantId();
    }

    private function forTenant(string $tenant): bool
    {
        return (bool) ($this->choices()[$tenant] ?? filter_var(config('lir-kit.sessions.single', false), FILTER_VALIDATE_BOOL));
    }

    /**
     * From config 'lir-kit.user_tenants_resolver' when the application knows its memberships; otherwise the tenants
     * of the person's kit roles. Someone in none follows the current tenant.
     *
     * @return list<string>
     */
    private function tenantsOf(Authenticatable $user): array
    {
        $resolver = config('lir-kit.user_tenants_resolver');

        // The one-session rule is about signing in, which happens before any company is chosen.
        if (Tenancy::isolates()) {
            return ['0'];
        }

        if ($resolver !== null) {
            $tenants = (array) call_user_func($resolver, $user);
        } else {
            try {
                $roles = config('lir-kit.tables.roles', 'lir_roles');
                $pivot = config('lir-kit.tables.role_user', 'lir_role_user');
                $tenants = DB::table($pivot)->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
                    ->where("{$pivot}.user_id", (string) $user->getAuthIdentifier())->distinct()->pluck("{$roles}.tenant_id")->all();
            } catch (Throwable) {
                $tenants = [];
            }
        }

        return $tenants === [] ? [$this->currentTenant()] : array_values(array_map('strval', $tenants));
    }

    /**
     * @return array<string, bool>
     */
    private function choices(): array
    {
        try {
            return (array) Cache::rememberForever('lir-kit:setting:'.self::KEY, fn () => Setting::query()->whereKey(self::KEY)->value('value') ?? []);
        } catch (Throwable) {
            return [];
        }
    }
}
