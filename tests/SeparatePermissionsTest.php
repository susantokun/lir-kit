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

/** Anggota biasa sebuah perusahaan dengan satu peran berisi hak yang diberikan, masuk dan bekerja di sana. */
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

    // Urut per menu: Akses, Pengaturan, lalu Integrasi (milik tiap perusahaan, jadi ditawarkan di perusahaan mana pun).
    expect($keys())->toBe(['lir-kit.users', 'lir-kit.roles', 'lir-kit.audit', 'lir-kit.menu', 'lir-kit.mail', 'lir-kit.design', 'lir-kit.api', 'lir-kit.webhooks', 'lir-kit.whatsapp', 'lir-kit.telegram', 'lir-kit.payment'])
        // Tetap dikenal, agar superadmin tetap lolos.
        ->and(app(Access::class)->keys())->toContain('lir-kit.manage', 'lir-kit.health');
});

it('offers the general permission in the default company, where it opens sign-in and site', function () {
    separate();
    $main = app(Tenancy::class)->main();
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    app(Tenancy::class)->add($main, $admin->id, 'admin');
    // Di perusahaan utama, Peran & Hak Akses hanya dari peran.
    app(Tenancy::class)->actingAs($main->id, function () use ($admin) {
        $access = app(Access::class);
        $role = Role::query()->create(['key' => 'pengatur-peran', 'name' => 'Pengatur peran']);
        $access->syncPermissions($role, ['lir-kit.roles']);
        $access->syncRoles($admin->id, [$role->id]);
    });
    app(Tenancy::class)->forgetScope();

    $offered = $this->actingAs($admin)->withSession([Tenancy::SESSION => $main->id])->getJson('/lir-kit/roles')->assertOk()->json('groups');
    $offered = collect($offered)->flatMap(fn (array $group) => $group['permissions'])->all();

    expect(array_column($offered, 'key'))->toContain('lir-kit.manage')->not->toContain('lir-kit.health');
});

it('keeps the general permission while some page still follows it', function () {
    separate();
    config(['lir-kit.mail_ability' => null]);

    expect(collect(app(Access::class)->assignableGroups())->flatMap(fn (array $group) => array_column($group['permissions'], 'key'))->all())->toContain('lir-kit.manage');
});

it('gives the starter menu the page permissions an older config does not name', function () {
    $user = holder($this, ['lir-kit.manage']);

    expect(LirKit::permissions($user))->toContain('lir-kit.menu', 'lir-kit.audit', 'lir-kit.mail', 'lir-kit.design', 'lir-kit.health');
});

it('keeps the queue monitor on the readiness permission until it gets its own', function () {
    separate();
    $user = holder($this, ['lir-kit.health']);

    expect(Access::queueAbility())->toBe('lir-kit.health')
        ->and(LirKit::permissions($user))->toContain('lir-kit.health', 'lir-kit.queue');
});

it('lets the queue monitor be granted without the readiness page', function () {
    separate();
    config(['lir-kit.queue_ability' => 'lir-kit.queue']);
    $user = holder($this, ['lir-kit.queue']);

    expect(Access::queueAbility())->toBe('lir-kit.queue')
        ->and(LirKit::permissions($user))->toContain('lir-kit.queue')->not->toContain('lir-kit.health');
});

it('offers the queue permission as its own checkbox only once it is separated', function () {
    $keys = fn () => collect(app(Access::class)->groups())->flatMap(fn ($group) => array_column($group['permissions'], 'key'));

    separate();
    expect($keys())->not->toContain('lir-kit.queue');

    config(['lir-kit.queue_ability' => 'lir-kit.queue']);
    expect($keys())->toContain('lir-kit.queue', 'lir-kit.health');
});

it('lets a role in the default company see the queue monitor only once it has its own permission', function () {
    separate();
    config(['lir-kit.queue_ability' => 'lir-kit.queue']);
    $keys = fn () => collect(app(Access::class)->assignableGroups())->flatMap(fn ($group) => array_column($group['permissions'], 'key'));

    $user = holder($this, ['lir-kit.queue']);
    $main = app(Tenancy::class)->main();
    app(Tenancy::class)->add($main, $user->id, 'member');
    app(Tenancy::class)->actingAs($main->id, function () use ($user) {
        $role = Role::query()->create(['key' => 'pemantau', 'name' => 'Pemantau']);
        app(Access::class)->syncPermissions($role, ['lir-kit.queue']);
        app(Access::class)->syncRoles($user->id, [$role->id]);
    });
    app(Tenancy::class)->forgetScope();

    // Di perusahaan lain hak itu tidak berarti; di perusahaan default berlaku dan ditawarkan di editor peran.
    $this->withSession([Tenancy::SESSION => Tenant::query()->where('name', 'Alpha')->value('id')])->getJson('/lir-kit/monitor/runs')->assertForbidden();

    $this->withSession([Tenancy::SESSION => $main->id]);
    app(Tenancy::class)->forgetScope();
    $this->getJson('/lir-kit/monitor/runs')->assertOk();
    expect($keys())->toContain('lir-kit.queue');
});

it('groups the kit permissions by the menu they open', function () {
    separate();
    config(['lir-kit.queue_ability' => 'lir-kit.queue', 'lir-kit.docs_ability' => 'lir-kit.docs', 'lir-kit.changelog_ability' => 'lir-kit.changelog', 'lir-kit.api_ability' => 'lir-kit.api']);
    $groups = collect(app(Access::class)->groups())->mapWithKeys(fn (array $group) => [$group['label'] => array_column($group['permissions'], 'key')]);

    expect($groups->keys()->all())->toBe([__('Akses'), __('Pengaturan'), __('Integrasi'), __('Sistem')])
        ->and($groups[__('Akses')])->toBe(['lir-kit.users', 'lir-kit.roles', 'lir-kit.audit'])
        ->and($groups[__('Integrasi')])->toBe(['lir-kit.api', 'lir-kit.webhooks', 'lir-kit.whatsapp', 'lir-kit.telegram', 'lir-kit.payment'])
        ->and($groups[__('Sistem')])->toContain('lir-kit.health', 'lir-kit.queue', 'lir-kit.docs', 'lir-kit.changelog', 'lir-kit.commands', 'lir-kit.docs.usage', 'lir-kit.docs.setup', 'lir-kit.docs.env');
});

it('gives nothing for being owner or admin of a company: every permission comes from a role', function () {
    separate();
    $main = app(Tenancy::class)->main();
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    app(Tenancy::class)->add($main, $admin->id, 'admin');

    expect(app(Tenancy::class)->actingAs($main->id, fn () => app(Access::class)->permissionsOf($admin)))->toBe([]);
});

it('gives a new owner or admin of a customer company its visible Admin role, without roles and integrations', function () {
    separate();
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $member = TestUser::query()->create(['name' => 'Anggota', 'email' => 'anggota@contoh.co.id']);
    $customer = Tenant::query()->create(['name' => 'Pelanggan']);
    app(Tenancy::class)->add($customer, $admin->id, 'owner');
    app(Tenancy::class)->add($customer, $member->id, 'member');
    $inside = fn (Closure $callback) => app(Tenancy::class)->actingAs($customer->id, $callback);

    expect($inside(fn () => app(Access::class)->rolesOf($admin->id)->pluck('key')->all()))->toBe(['admin'])
        ->and($inside(fn () => app(Access::class)->permissionsOf($admin)))
        ->toContain('lir-kit.manage', 'lir-kit.users', 'lir-kit.menu', 'lir-kit.audit', 'lir-kit.mail', 'lir-kit.design')
        ->not->toContain('lir-kit.roles', 'lir-kit.api', 'lir-kit.webhooks', 'lir-kit.whatsapp', 'lir-kit.telegram', 'lir-kit.payment')
        ->and($inside(fn () => app(Access::class)->permissionsOf($member)))->toBe([]);

    // Dinaikkan jadi admin: ikut mendapat peran Admin.
    app(Tenancy::class)->setLevel($customer, $member->id, 'admin');

    expect($inside(fn () => app(Access::class)->rolesOf($member->id)->pluck('key')->all()))->toBe(['admin']);
});

/** Perusahaan pelanggan dengan pemilik yang peran Admin-nya sudah diberi hak Peran & Hak Akses (oleh superadmin). */
function customerWithRoleManager(): array
{
    $owner = TestUser::query()->create(['name' => 'Pemilik', 'email' => 'pemilik@contoh.co.id']);
    $customer = Tenant::query()->create(['name' => 'Pelanggan']);
    app(Tenancy::class)->add($customer, $owner->id, 'owner');
    $role = Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $customer->id)->where('key', 'admin')->sole();
    app(Tenancy::class)->actingAs($customer->id, fn () => app(Access::class)->syncPermissions($role, [...Access::companyAdminAbilities(), 'lir-kit.roles']));

    return [$customer, $owner, $role];
}

it('keeps someone in a company able to manage its roles', function () {
    separate();
    [$customer, $owner, $role] = customerWithRoleManager();
    $request = fn () => $this->actingAs($owner)->withSession([Tenancy::SESSION => $customer->id]);

    $request()->putJson('/lir-kit/roles/'.$role->id, ['name' => 'Admin', 'permissions' => ['lir-kit.users']])
        ->assertJsonValidationErrors(['permissions' => __('Harus ada setidaknya satu orang yang memegang hak Peran & Hak Akses di perusahaan ini.')]);
    $request()->putJson('/lir-kit/users/'.$owner->id, ['name' => 'Pemilik', 'email' => 'pemilik@contoh.co.id', 'roles' => []])->assertJsonValidationErrors(['roles' => __('Harus ada setidaknya satu orang yang memegang hak Peran & Hak Akses di perusahaan ini.')]);

    expect(app(Tenancy::class)->actingAs($customer->id, fn () => app(Access::class)->permissionsOf($owner)))->toContain('lir-kit.roles');
});

it('lets a superadmin take the roles permission away, also from the last person holding it', function () {
    separate();
    $root = TestUser::query()->create(['name' => 'Root', 'email' => 'root@contoh.co.id']);
    app(Access::class)->syncRoles($root->id, [app(Access::class)->superadminRole()->id]);
    [$customer, $owner, $role] = customerWithRoleManager();

    $this->actingAs($root)->withSession([Tenancy::SESSION => $customer->id])
        ->putJson('/lir-kit/roles/'.$role->id, ['name' => 'Admin', 'permissions' => ['lir-kit.users']])->assertOk();

    expect(app(Tenancy::class)->actingAs($customer->id, fn () => app(Access::class)->permissionsOf($owner)))->not->toContain('lir-kit.roles');
});

it('counts a superadmin who is a member as someone able to manage roles', function () {
    separate();
    $root = TestUser::query()->create(['name' => 'Root', 'email' => 'root@contoh.co.id']);
    app(Access::class)->syncRoles($root->id, [app(Access::class)->superadminRole()->id]);
    [$customer, $owner, $role] = customerWithRoleManager();
    app(Tenancy::class)->add($customer, $root->id, 'member');

    $this->actingAs($owner)->withSession([Tenancy::SESSION => $customer->id])
        ->putJson('/lir-kit/roles/'.$role->id, ['name' => 'Admin', 'permissions' => ['lir-kit.users']])->assertOk();
});
it('keeps the role someone already holds when they become admin of the company', function () {
    separate();
    $customer = Tenant::query()->create(['name' => 'Pelanggan']);
    $staff = TestUser::query()->create(['name' => 'Staf', 'email' => 'staf@contoh.co.id']);
    app(Tenancy::class)->add($customer, $staff->id, 'member');
    $inside = fn (Closure $callback) => app(Tenancy::class)->actingAs($customer->id, $callback);
    $inside(fn () => app(Access::class)->syncRoles($staff->id, [Role::query()->where('key', 'anggota')->value('id')]));

    app(Tenancy::class)->setLevel($customer, $staff->id, 'admin');

    expect($inside(fn () => app(Access::class)->rolesOf($staff->id)->pluck('key')->all()))->toBe(['anggota']);
});

it('does not let the last person managing roles be taken out of the company', function () {
    separate();
    [$customer, $owner] = customerWithRoleManager();
    $deputy = TestUser::query()->create(['name' => 'Wakil', 'email' => 'wakil@contoh.co.id']);
    // Wakil pemilik dengan peran Anggota: tidak ikut mengelola peran.
    app(Tenancy::class)->add($customer, $deputy->id, 'member');
    app(Tenancy::class)->actingAs($customer->id, fn () => app(Access::class)->syncRoles($deputy->id, [Role::query()->where('key', 'anggota')->value('id')]));
    app(Tenancy::class)->setLevel($customer, $deputy->id, 'owner');

    $this->actingAs($deputy)->withSession([Tenancy::SESSION => $customer->id])
        ->deleteJson("/lir-kit/tenants/{$customer->ulid}/members/{$owner->id}")
        ->assertJsonValidationErrors(['user' => __('Harus ada setidaknya satu orang yang memegang hak Peran & Hak Akses di perusahaan ini.')]);

    expect(app(Tenancy::class)->levelOf($owner->id, $customer))->toBe('owner');
});

it('explains what every kit permission opens in the role editor', function () {
    separate();
    $permissions = collect(app(Access::class)->groups())->take(4)->flatMap(fn (array $group) => $group['permissions']);

    expect($permissions)->each(fn ($permission) => $permission->toHaveKey('description')->description->not->toBeEmpty());
});
