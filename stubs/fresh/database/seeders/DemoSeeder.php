<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;

/**
 * The starting roles, and on a local machine a Superadmin to try the application with: superadmin@example.com /
 * password. The password is public, so the accounts are only ever made locally. Delete them before real use.
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'superadmin@example.com';

    public function run(Access $access): void
    {
        // The starting roles carry no password, so every installation gets them, also a customer's own server.
        if (config('lir-kit.features.access', true)) {
            $this->roles($access);
        }

        if (! app()->isLocal()) {
            $this->command?->warn('Akun demo hanya dibuat saat APP_ENV=local.');

            return;
        }

        $demo = User::query()->firstOrNew(['email' => self::EMAIL]);
        $demo->forceFill(['name' => 'SuperAdmin', 'username' => 'superadmin', 'password' => 'password', 'email_verified_at' => now()])->save();

        if (config('lir-kit.features.access', true)) {
            $access->syncRoles($demo->getKey(), [$access->superadminRole()->getKey()]);
            $this->people($access);
        }

        $this->company();
    }

    /**
     * The default company (MAIN) with the demo accounts in it, when companies are on.
     */
    private function company(): void
    {
        if (! Tenancy::enabled()) {
            return;
        }

        $tenancy = app(Tenancy::class);
        $company = $tenancy->main();

        foreach ([self::EMAIL => Tenant::OWNER, 'admin@example.com' => Tenant::ADMIN, 'member@example.com' => Tenant::MEMBER] as $email => $level) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null) {
                $tenancy->add($company, $user->getKey(), $level);
            }
        }
    }

    /**
     * One sample person for each of the other cases, with the same public password as the demo account. One that already exists
     * (by email or username) is left as it is.
     */
    private function people(Access $access): void
    {
        foreach ([
            ['Administrator', 'admin', 'admin', 'active'],
            ['Member', 'member', 'anggota', 'active'],
            ['Nonaktif', 'nonaktif', null, 'inactive'],
        ] as [$name, $username, $role, $status]) {
            $email = $username.'@example.com';

            if (User::query()->where('email', $email)->orWhere('username', $username)->exists()) {
                continue;
            }

            $user = new User;
            $user->forceFill([
                'name' => $name, 'username' => $username, 'email' => $email,
                'status' => $status, 'password' => 'password', 'email_verified_at' => now(),
            ])->save();

            if ($role !== null) {
                $access->syncRoles($user->getKey(), [Role::query()->where('key', $role)->sole()->getKey()]);
            }
        }
    }

    /**
     * The starting roles next to Superadmin: Admin begins with everything an admin can be given, to be unticked on
     * the Peran screen as needed. One that already exists is left as it is.
     */
    private function roles(Access $access): void
    {
        foreach ([
            'admin' => ['Admin', 'Mengelola pengguna dan pengaturan.', array_values(array_unique(array_filter([
                config('lir-kit.ability'),
                Access::usersAbility(),
                Access::rolesAbility(),
                config('lir-kit.menu_ability'),
                Access::auditAbility(),
                Access::mailAbility(),
                Access::designAbility(),
                config('lir-kit.api_ability'),
                // And whatever the application listed in config/permissions.php.
                ...collect(config('lir-kit.permissions', []))->flatMap(fn (array $group) => array_keys($group))->all(),
            ])))],
            'anggota' => ['Anggota', 'Tanpa akses pengaturan.', []],
        ] as $key => [$name, $description, $permissions]) {
            $role = Role::query()->firstOrCreate(['key' => $key], ['name' => $name, 'description' => $description]);

            if ($role->wasRecentlyCreated) {
                $access->syncPermissions($role, $permissions);
            }
        }
    }
}
