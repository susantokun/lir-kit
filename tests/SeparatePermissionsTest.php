<?php

use Illuminate\Support\Facades\Gate;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(function () {
    TestCase::$tenants = true;
    TestCase::$gate = true;
});
afterAll(function () {
    TestCase::$tenants = false;
    TestCase::$gate = false;
});

function separate(): void
{
    config([
        'lir-kit.menu_ability' => 'lir-kit.menu',
        'lir-kit.audit_ability' => 'lir-kit.audit',
        'lir-kit.mail_ability' => 'lir-kit.mail',
        'lir-kit.design_ability' => 'lir-kit.design',
        'lir-kit.health_ability' => 'lir-kit.health',
        'lir-kit.users_ability' => 'lir-kit.users',
        'lir-kit.roles_ability' => 'lir-kit.roles',
    ]);
}

/** A plain member of a company holding one role with the given permissions, signed in and working there. */
function holder(TestCase $test, array $permissions): TestUser
{
    $user = TestUser::query()->create(['name' => 'Staf', 'email' => 'staf@contoh.co.id']);
    $company = Tenant::query()->create(['name' => 'Alpha']);
    $tenancy = app(Tenancy::class);
    $tenancy->add($company, $user->id, 'member');
    $tenancy->actingAs($company->id, function () use ($user, $permissions) {
        $access = app(Access::class);
        $role = Role::query()->create(['key' => 'staf', 'name' => 'Staf']);
        $access->syncPermissions($role, $permissions);
        $access->syncRoles($user->id, [$role->id]);
    });
    $test->actingAs($user)->withSession([Tenancy::SESSION => $company->id]);
    $tenancy->forgetScope();

    return $user;
}

beforeEach(fn () => Gate::define('lir-kit.manage', fn () => false));

it('lets the sender email be given on its own', function () {
    separate();
    holder($this, ['lir-kit.mail']);

    $this->getJson('/lir-kit/mail-settings')->assertOk();
    $this->getJson('/lir-kit/menu')->assertForbidden();
    $this->getJson('/lir-kit/audit-log')->assertForbidden();
});

it('lets the menu be given without the sender email or the audit log', function () {
    separate();
    holder($this, ['lir-kit.menu']);

    $this->getJson('/lir-kit/menu')->assertOk();
    $this->getJson('/lir-kit/mail-settings')->assertForbidden();
    $this->getJson('/lir-kit/audit-log')->assertForbidden();
});

it('gives the owners and admins of a company the sender email as before', function () {
    separate();
    $owner = TestUser::query()->create(['name' => 'Owner', 'email' => 'owner@contoh.co.id']);
    $company = Tenant::query()->create(['name' => 'Beta']);
    app(Tenancy::class)->add($company, $owner->id, 'owner');
    $this->actingAs($owner)->withSession([Tenancy::SESSION => $company->id]);

    $this->getJson('/lir-kit/mail-settings')->assertOk();
});

it('leaves out of the role editor what a role could never open', function () {
    separate();
    $keys = fn () => collect(app(Access::class)->assignableGroups())->flatMap(fn (array $group) => array_column($group['permissions'], 'key'))->all();

    expect($keys())->toBe(['lir-kit.users', 'lir-kit.roles', 'lir-kit.menu', 'lir-kit.audit', 'lir-kit.mail', 'lir-kit.design'])
        // Still known, so the superadmin keeps passing them.
        ->and(app(Access::class)->keys())->toContain('lir-kit.manage', 'lir-kit.health');
});

it('offers the general permission in the default company, where it opens sign-in and site', function () {
    separate();
    $main = app(Tenancy::class)->main();
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    app(Tenancy::class)->add($main, $admin->id, 'admin');

    $offered = $this->actingAs($admin)->withSession([Tenancy::SESSION => $main->id])->getJson('/lir-kit/roles')->assertOk()->json('groups.0.permissions');

    expect(array_column($offered, 'key'))->toContain('lir-kit.manage')->not->toContain('lir-kit.health');
});

it('keeps the general permission while some page still follows it', function () {
    separate();
    config(['lir-kit.mail_ability' => null]);

    expect(array_column(app(Access::class)->assignableGroups()[0]['permissions'], 'key'))->toContain('lir-kit.manage');
});

it('gives the starter menu the page permissions an older config does not name', function () {
    $user = holder($this, ['lir-kit.manage']);

    expect(LirKit::permissions($user))->toContain('lir-kit.menu', 'lir-kit.audit', 'lir-kit.mail', 'lir-kit.design', 'lir-kit.health');
});
