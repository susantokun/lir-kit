<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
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
        }
    }
}
