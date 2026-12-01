<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;
use Workbench\App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Sign in with the emailed code (shown on the page while APP_ENV=local) or with the password "password".
        $demo = User::query()->updateOrCreate(['email' => 'demo@lir-kit.test'], [
            'name' => 'Demo', 'username' => 'demo', 'phone' => '0812 1000 0001', 'password' => 'password', 'email_verified_at' => now(),
        ]);
        User::query()->updateOrCreate(['email' => 'nonaktif@lir-kit.test'], [
            'name' => 'Nonaktif', 'username' => 'nonaktif', 'password' => 'password', 'status' => 'inactive',
        ]);

        $access = app(Access::class);

        // The demo user is the superadmin; the other roles show what a smaller set of permissions looks like.
        $access->syncRoles($demo->id, [$access->superadminRole()->id]);

        $admin = Role::query()->firstOrCreate(['key' => 'admin'], ['name' => 'Admin', 'description' => 'Mengelola pengguna dan pengaturan.']);
        $access->syncPermissions($admin, ['lir-kit.manage', 'lir-kit.users', 'laporan.lihat', 'laporan.ekspor']);
        $member = Role::query()->firstOrCreate(['key' => 'anggota'], ['name' => 'Anggota', 'description' => 'Hanya melihat laporan.']);
        $access->syncPermissions($member, ['laporan.lihat']);

        foreach ([['Ani Admin', 'ani', '0812 1000 0002', $admin], ['Budi Santoso', 'budi', '0812 1000 0003', $member], ['Citra Dewi', 'citra', '0812 1000 0004', $member]] as [$name, $username, $phone, $role]) {
            $user = User::query()->updateOrCreate(['email' => $username.'@lir-kit.test'], ['name' => $name, 'username' => $username, 'phone' => $phone, 'password' => 'password', 'email_verified_at' => now()]);
            $access->syncRoles($user->id, [$role->id]);
        }
    }
}
