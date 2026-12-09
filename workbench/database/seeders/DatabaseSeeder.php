<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Workbench\App\Console\PlaygroundActivity;
use Workbench\App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $access = app(Access::class);

        $admin = Role::query()->firstOrCreate(['key' => 'admin'], ['name' => 'Admin', 'description' => 'Mengelola pengguna dan pengaturan.']);
        $access->syncPermissions($admin, ['lir-kit.manage', 'lir-kit.users', 'lir-kit.menu', 'lir-kit.audit', 'lir-kit.mail', 'lir-kit.design', 'laporan.lihat', 'laporan.ekspor']);
        $member = Role::query()->firstOrCreate(['key' => 'anggota'], ['name' => 'Anggota', 'description' => 'Hanya melihat laporan.']);
        $access->syncPermissions($member, ['laporan.lihat']);

        // Akun yang sama dengan aplikasi baru. Masuk dengan kode email (tampil di halaman selama APP_ENV=local) atau dengan
        // kata sandi "password".
        foreach ([
            ['Super Admin', 'superadmin', $access->superadminRole(), 'active'],
            ['Administrator', 'admin', $admin, 'active'],
            ['Member', 'member', $member, 'active'],
            ['Nonaktif', 'nonaktif', null, 'inactive'],
        ] as [$name, $username, $role, $status]) {
            $user = User::query()->updateOrCreate(['email' => $username.'@example.com'], [
                'name' => $name, 'username' => $username, 'status' => $status, 'password' => 'password', 'email_verified_at' => now(),
            ]);

            if ($role !== null) {
                $access->syncRoles($user->id, [$role->id]);
            }
        }

        $tenancy = app(Tenancy::class);

        // Perusahaan default (MAIN) dan satu lagi, agar pemilih perusahaan punya pilihan.
        foreach (['MAIN' => ['superadmin' => Tenant::OWNER, 'admin' => Tenant::ADMIN, 'member' => Tenant::MEMBER], 'Cabang Contoh' => ['superadmin' => Tenant::OWNER]] as $name => $members) {
            $company = $name === 'MAIN' ? $tenancy->main() : Tenant::query()->firstOrCreate(['name' => $name]);

            foreach ($members as $username => $level) {
                $tenancy->add($company, User::query()->where('username', $username)->value('id'), $level);
            }
        }

        // Antrean dan jadwal sungguhan: job diproses worker, bukan baris karangan.
        PlaygroundActivity::runOnce();
    }
}
