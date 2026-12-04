<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;

/**
 * Gives a role to a user from the terminal: the way to make the first superadmin, before anyone can open the Pengguna screen.
 */
class GrantRoleCommand extends Command
{
    protected $signature = 'lir-kit:grant {email : Email pengguna} {role=superadmin : Kunci peran} {--company= : Slug perusahaan, untuk peran milik perusahaan itu}';

    protected $description = 'Beri peran kepada pengguna (bawaan: superadmin).';

    public function handle(UserDirectory $users, Access $access, Tenancy $tenancy): int
    {
        $slug = (string) $this->option('company');

        // Only the superadmin role is the application's; any other one belongs to a company, the default one unless named.
        if (! Tenancy::isolates() || ($slug === '' && $this->argument('role') === Role::SUPERADMIN)) {
            return $this->grant($users, $access);
        }

        if ($slug === '') {
            $slug = $tenancy->main()->slug;
        }

        $company = Tenant::query()->where('slug', $slug)->first();

        if ($company === null) {
            $this->error('Perusahaan tidak ditemukan.');

            return self::FAILURE;
        }

        $tenancy->provision($company);

        return $tenancy->actingAs($company->getKey(), fn () => $this->grant($users, $access));
    }

    private function grant(UserDirectory $users, Access $access): int
    {
        $user = $users->query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        $key = (string) $this->argument('role');
        $role = $key === Role::SUPERADMIN ? $access->superadminRole() : Role::query()->where('key', $key)->first();

        if ($role === null) {
            $this->error("Peran \"{$key}\" tidak ada.");

            return self::FAILURE;
        }

        $current = $access->rolesOf($user->getKey())->pluck('id')->all();
        $access->syncRoles($user->getKey(), array_values(array_unique([...$current, $role->getKey()])));
        $this->info("{$user->getAttribute('email')} kini memegang peran {$role->name}.");

        return self::SUCCESS;
    }
}
