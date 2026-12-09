<?php

use Illuminate\Support\Facades\Gate;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(fn () => TestCase::$gate = true);
afterAll(fn () => TestCase::$gate = false);

function commandsAdmin(): TestUser
{
    config(['lir-kit.users_ability' => 'lir-kit.users', 'lir-kit.roles_ability' => 'lir-kit.roles']);
    $access = app(Access::class);
    $role = Role::query()->create(['key' => 'admin', 'name' => 'Admin']);
    $access->syncPermissions($role, ['lir-kit.manage', 'lir-kit.roles', 'lir-kit.users']);
    $user = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $access->syncRoles($user->id, [$role->id]);

    return $user;
}

function commandsSuperadmin(): TestUser
{
    $access = app(Access::class);
    $user = TestUser::query()->create(['name' => 'Super', 'email' => 'super@contoh.co.id']);
    $access->syncRoles($user->id, [$access->superadminRole()->id]);

    return $user;
}

it('lists the commands for a superadmin, with options read from the real commands', function () {
    $response = $this->actingAs(commandsSuperadmin())->getJson('/lir-kit/commands')->assertOk();

    $commands = collect($response->json('groups'))->flatMap(fn ($group) => $group['commands'])->keyBy('name');

    expect($commands)->toHaveKeys(['lir-kit:install', 'lir-kit:update', 'lir-kit:grant', 'lir-kit:doctor', 'queue:work'])
        ->and(collect($commands['lir-kit:update']['options'])->pluck('name'))->toContain('--dry-run')
        ->and($commands['lir-kit:grant']['arguments'][0])->toMatchArray(['name' => 'email', 'required' => true])
        ->and($commands['lir-kit:sso-only']['level'])->toBe('darurat')
        ->and($commands['lir-kit:update']['when'])->not->toBeEmpty();
});

it('is closed to an admin who was not given the permission', function () {
    $this->actingAs(commandsAdmin())->getJson('/lir-kit/commands')->assertForbidden();
});

it('opens for a role that a superadmin gave the permission', function () {
    $admin = commandsAdmin();
    $role = Role::query()->where('key', 'admin')->firstOrFail();
    app(Access::class)->syncPermissions($role, ['lir-kit.manage', 'lir-kit.roles', 'lir-kit.commands']);

    $this->actingAs($admin)->getJson('/lir-kit/commands')->assertOk();
    expect(LirKit::permissions($admin))->toContain('lir-kit.commands');
});

it('hides the superadmin-only permission from admins in the role editor', function () {
    $keys = fn (array $groups) => collect($groups)->flatMap(fn ($group) => array_column($group['permissions'], 'key'));

    $this->actingAs(commandsAdmin())->getJson('/lir-kit/roles')->assertOk();
    expect($keys($this->getJson('/lir-kit/roles')->json('groups')))->not->toContain('lir-kit.commands');

    $this->actingAs(commandsSuperadmin());
    expect($keys($this->getJson('/lir-kit/roles')->json('groups')))->toContain('lir-kit.commands');
});

it('does not let an admin grant or take away the permission', function () {
    $role = Role::query()->create(['key' => 'staf', 'name' => 'Staf']);
    app(Access::class)->syncPermissions($role, ['lir-kit.commands']);
    $admin = commandsAdmin();

    // Mencoba memberikan ke peran baru: diabaikan.
    $this->actingAs($admin)->postJson('/lir-kit/roles', ['name' => 'Baru', 'permissions' => ['lir-kit.manage', 'lir-kit.commands']])->assertCreated();
    expect(Role::query()->where('key', 'baru')->firstOrFail()->permissions->pluck('permission')->all())->toBe(['lir-kit.manage']);

    // Mencoba mencabut dari peran yang sudah memilikinya: dipertahankan, dan tidak terlihat oleh admin.
    $this->putJson('/lir-kit/roles/'.$role->id, ['name' => 'Staf', 'permissions' => []])->assertOk();
    expect($role->refresh()->permissions->pluck('permission')->all())->toBe(['lir-kit.commands']);

    // Superadmin bebas mengubahnya.
    $this->actingAs(commandsSuperadmin())->putJson('/lir-kit/roles/'.$role->id, ['name' => 'Staf', 'permissions' => []])->assertOk();
    expect($role->refresh()->permissions)->toHaveCount(0);
});
