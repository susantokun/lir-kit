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
 * Apakah akun hanya boleh masuk di satu tempat. Dipilih per tenant (satu pilihan bila tanpa tenant), berawal dari
 * config 'lir-kit.sessions.single'. Orang yang anggota beberapa tenant mengikuti yang paling ketat.
 */
class SessionPolicy
{
    private const KEY = 'single_session';

    /**
     * Pengaturan tenant aktif, seperti yang ditampilkan layar pengaturan.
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
     * Apakah orang ini dibatasi satu sesi: true bila salah satu tenantnya memintanya.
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
     * Dari config 'lir-kit.user_tenants_resolver' bila aplikasi tahu keanggotaannya; selain itu tenant dari peran kit
     * orang itu. Yang tidak punya mengikuti tenant aktif.
     *
     * @return list<string>
     */
    private function tenantsOf(Authenticatable $user): array
    {
        $resolver = config('lir-kit.user_tenants_resolver');

        // Aturan satu sesi soal masuk, yang terjadi sebelum perusahaan dipilih.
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
            return Setting::read(self::KEY);
        } catch (Throwable) {
            return [];
        }
    }
}
