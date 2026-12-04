<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;

/**
 * A Superadmin to try the application with: demo@lir-kit.test / password. The password is public, so this only
 * ever runs on a local machine. Delete the account before the application is used for real.
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@lir-kit.test';

    public function run(Access $access): void
    {
        if (! app()->isLocal()) {
            $this->command?->warn('Akun demo hanya dibuat saat APP_ENV=local.');

            return;
        }

        $demo = User::query()->firstOrNew(['email' => self::EMAIL]);
        $demo->forceFill(['name' => 'Demo', 'username' => 'demo', 'password' => 'password', 'email_verified_at' => now()])->save();

        if (config('lir-kit.features.access', true)) {
            $access->syncRoles($demo->getKey(), [$access->superadminRole()->getKey()]);
            $this->roles($access);
            $this->people($access);
        }
    }

    /**
     * The sample people of the playground, with the same public password as the demo account. One that already exists
     * (by email or username) is left as it is.
     */
    private function people(Access $access): void
    {
        foreach ([
            ['Ani Admin', 'ani', '0812 1000 0002', 'admin', 'active'],
            ['Budi Santoso', 'budi', '0812 1000 0003', 'anggota', 'active'],
            ['Citra Dewi', 'citra', '0812 1000 0004', 'anggota', 'active'],
            ['Nonaktif', 'nonaktif', null, null, 'inactive'],
        ] as [$name, $username, $phone, $role, $status]) {
            $email = $username.'@lir-kit.test';

            if (User::query()->where('email', $email)->orWhere('username', $username)->exists()) {
                continue;
            }

            $user = new User;
            $user->forceFill([
                'name' => $name, 'username' => $username, 'email' => $email, 'phone' => $phone,
                'status' => $status, 'password' => 'password', 'email_verified_at' => now(),
            ])->save();

            if ($role !== null) {
                $access->syncRoles($user->getKey(), [Role::query()->where('key', $role)->sole()->getKey()]);
            }
        }
    }

    /**
     * The starting roles of the playground, next to Superadmin. One that already exists is left as it is.
     */
    private function roles(Access $access): void
    {
        foreach ([
            'admin' => ['Admin', 'Mengelola pengguna dan pengaturan.', ['lir-kit.manage', 'lir-kit.users']],
            'anggota' => ['Anggota', 'Tanpa akses pengaturan.', []],
        ] as $key => [$name, $description, $permissions]) {
            $role = Role::query()->firstOrCreate(['key' => $key], ['name' => $name, 'description' => $description]);

            if ($role->wasRecentlyCreated) {
                $access->syncPermissions($role, $permissions);
            }
        }
    }
}
