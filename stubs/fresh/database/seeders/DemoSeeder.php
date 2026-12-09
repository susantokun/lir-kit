<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;

/**
 * Peran awal, dan di mesin lokal satu Superadmin untuk mencoba aplikasi: superadmin@example.com / password. Kata
 * sandinya publik, jadi akun ini hanya dibuat di lokal. Hapus sebelum dipakai sungguhan.
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'superadmin@example.com';

    public function run(Access $access): void
    {
        // Peran awal tidak membawa kata sandi, jadi semua instalasi mendapatkannya, termasuk server milik pelanggan.
        if (config('lir-kit.features.access', true)) {
            $this->roles($access);
        }

        if (! app()->isLocal()) {
            $this->command?->warn('Akun demo hanya dibuat saat APP_ENV=local.');

            return;
        }

        $demo = User::query()->firstOrNew(['email' => self::EMAIL]);
        $demo->forceFill(['name' => 'Super Admin', 'username' => 'superadmin', 'password' => 'password', 'email_verified_at' => now()])->save();

        if (config('lir-kit.features.access', true)) {
            $access->syncRoles($demo->getKey(), [$access->superadminRole()->getKey()]);
            $this->people($access);
        }

        $this->company();
    }

    /**
     * Perusahaan default (MAIN) berisi akun demo, bila perusahaan menyala.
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
     * Satu contoh orang untuk tiap kasus lain, dengan kata sandi publik yang sama dengan akun demo. Yang sudah ada (lewat
     * email atau username) dibiarkan.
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
     * Peran awal di samping Superadmin: Admin mulai dengan hak mengelola pengaturan, pengguna, menu, log audit, email, dan
     * desain. Peran & Hak Akses, Antrean & Jadwal, Dokumentasi, Integrasi, serta API & Webhook tidak diberikan; tambahkan di
     * layar Peran bila perlu. Yang sudah ada dibiarkan.
     */
    private function roles(Access $access): void
    {
        foreach ([
            'admin' => ['Admin', 'Mengelola pengguna dan pengaturan.', array_values(array_unique(array_filter([
                config('lir-kit.ability'),
                Access::usersAbility(),
                config('lir-kit.menu_ability'),
                Access::auditAbility(),
                Access::mailAbility(),
                Access::designAbility(),
                // Ditambah hak yang didaftarkan aplikasi di config/permissions.php.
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
