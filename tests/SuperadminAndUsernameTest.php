<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\LirKit;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\AuditTrail;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    $access = app(Access::class);
    // Roles decide, the way register_gate does it in an application.
    Gate::define('lir-kit.manage', fn ($user) => app(Access::class)->allows($user, 'lir-kit.manage'));

    $this->developer = TestUser::query()->create(['name' => 'Developer', 'email' => 'dev@rahasia.id']);
    $access->syncRoles($this->developer->id, [$access->superadminRole()->id]);

    $adminRole = Role::query()->create(['key' => 'admin', 'name' => 'Admin']);
    $access->syncPermissions($adminRole, ['lir-kit.manage']);
    $this->admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $access->syncRoles($this->admin->id, [$adminRole->id]);
    $this->adminRole = $adminRole;
    $this->superRole = $access->superadminRole();
});

it('shows superadmins to everyone while the setting is off', function () {
    $this->actingAs($this->admin)->getJson('/lir-kit/users')->assertOk()->assertSee('dev@rahasia.id');
});

it('hides superadmins and their role from people who are not one', function () {
    config(['lir-kit.hide_superadmin' => true]);

    $response = $this->actingAs($this->admin)->getJson('/lir-kit/users')->assertOk()
        ->assertJsonPath('meta.total', 1)->assertJsonPath('stats.total', 1);

    expect($response->getContent())->not->toContain('dev@rahasia.id', 'superadmin')
        ->and($this->actingAs($this->admin)->getJson('/lir-kit/users?q=Developer')->json('data'))->toBe([])
        ->and($this->actingAs($this->admin)->getJson('/lir-kit/users?role='.$this->superRole->id)->json('data'))->toBe([])
        ->and($this->actingAs($this->admin)->getJson('/lir-kit/roles')->assertOk()->getContent())->not->toContain('superadmin');
});

it('answers "not found" for anything aimed at a hidden superadmin', function () {
    config(['lir-kit.hide_superadmin' => true]);
    $id = $this->developer->id;
    $this->actingAs($this->admin);

    $this->putJson("/lir-kit/users/{$id}", ['name' => 'Diubah', 'email' => 'dev@rahasia.id'])->assertNotFound();
    $this->deleteJson("/lir-kit/users/{$id}")->assertNotFound();
    $this->postJson("/lir-kit/users/{$id}/invite")->assertNotFound();
    $this->getJson("/lir-kit/users/{$id}/login-history")->assertNotFound();
    $this->putJson("/lir-kit/roles/{$this->superRole->id}", ['name' => 'X'])->assertNotFound();
    $this->deleteJson("/lir-kit/roles/{$this->superRole->id}")->assertNotFound();

    expect($this->developer->refresh()->name)->toBe('Developer');
});

it('cannot be used to hand out, or take away, the superadmin role', function () {
    config(['lir-kit.hide_superadmin' => true]);

    $this->actingAs($this->admin)->putJson("/lir-kit/users/{$this->admin->id}", ['name' => 'Admin', 'email' => 'admin@contoh.co.id', 'roles' => [$this->adminRole->id, $this->superRole->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('roles');

    expect(app(Access::class)->rolesOf($this->admin->id)->pluck('key')->all())->toBe(['admin']);
});

it('lets a superadmin see and manage everything as before', function () {
    config(['lir-kit.hide_superadmin' => true]);

    $this->actingAs($this->developer)->getJson('/lir-kit/users')->assertOk()->assertJsonPath('meta.total', 2)->assertSee('dev@rahasia.id');
    $this->actingAs($this->developer)->getJson('/lir-kit/roles')->assertSee('superadmin');
    $this->actingAs($this->developer)->getJson("/lir-kit/users/{$this->developer->id}/login-history")->assertOk();
    expect(LirKit::hiddenUserIds($this->developer))->toBe([])->and(LirKit::hiddenUserIds($this->admin))->toBe([(string) $this->developer->id]);
});

it('leaves what a hidden superadmin did, or what names them, out of the audit log', function () {
    config(['lir-kit.hide_superadmin' => true]);
    $trail = app(AuditTrail::class);
    $trail->log('ubah_situs', $this->developer, null, ['name' => 'Oleh developer']);
    $trail->log('ubah_pengguna', $this->admin, ['email' => 'dev@rahasia.id'], ['email' => 'dev@rahasia.id']);
    $trail->log('ubah_menu', $this->admin, null, ['menu' => 'Biasa']);

    $list = $this->actingAs($this->admin)->getJson('/lir-kit/audit-log')->assertOk()->assertJsonPath('meta.total', 1);
    $export = $this->actingAs($this->admin)->get('/lir-kit/audit-log/export')->streamedContent();

    expect($list->getContent())->not->toContain('dev@rahasia.id', 'Oleh developer', 'ubah_situs')
        ->and($export)->not->toContain('dev@rahasia.id', 'Oleh developer')->toContain('Biasa');
    $this->actingAs($this->developer)->getJson('/lir-kit/audit-log')->assertSee('Oleh developer');
    // The chain itself is untouched: hiding is only about what is shown.
    expect(AuditLog::query()->where('action', 'ubah_situs')->count())->toBe(1);
});

function usernames(): void
{
    Schema::table('users', fn ($table) => $table->string('username', 40)->nullable()->unique());
    config(['lir-kit.username.enabled' => true]);
}

it('keeps usernames off until the setting is on and the column exists', function () {
    expect(app(UsernameLogin::class)->enabled())->toBeFalse();
    config(['lir-kit.username.enabled' => true]);
    app()->forgetScopedInstances();

    expect(app(UsernameLogin::class)->enabled())->toBeFalse();
    $this->actingAs($this->admin)->getJson('/lir-kit/username')->assertOk()->assertJsonPath('enabled', false);
    $this->actingAs($this->admin)->putJson('/lir-kit/username', ['username' => 'admin'])->assertNotFound();
    $this->get('/login')->assertJsonPath('usernameLogin', false);
});

it('signs in with a username or an email, and not with a wrong or inactive one', function () {
    usernames();
    $user = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id', 'username' => 'budi.s', 'password' => Hash::make('sandi')]);

    expect(LirKit::attemptLogin('Budi.S', 'sandi')?->getAuthIdentifier())->toBe($user->id)
        ->and(LirKit::attemptLogin('BUDI@contoh.co.id', 'sandi')?->getAuthIdentifier())->toBe($user->id)
        ->and(LirKit::attemptLogin('budi.s', 'salah'))->toBeNull()
        ->and(LirKit::attemptLogin('tidak-ada', 'sandi'))->toBeNull()
        ->and(LirKit::attemptLogin('', ''))->toBeNull();

    $user->forceFill(['status' => 'inactive'])->save();
    expect(LirKit::attemptLogin('budi.s', 'sandi'))->toBeNull();
    $this->get('/login')->assertJsonPath('usernameLogin', true);
});

it('saves usernames from the users screen, lowercased and unique', function () {
    usernames();
    $this->actingAs($this->developer);
    $new = ['name' => 'Sari', 'email' => 'sari@contoh.co.id', 'send_invitation' => false];

    $this->postJson('/lir-kit/users', $new + ['username' => ' Sari.W '])->assertCreated()->assertJsonPath('data.username', 'sari.w');
    $this->postJson('/lir-kit/users', ['email' => 'lain@contoh.co.id', 'username' => 'SARI.W'] + $new)->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->getJson('/lir-kit/users?q=sari.w')->assertJsonPath('meta.total', 1)->assertJsonPath('supports_username', true);
});

it('refuses a username that could be mistaken for an email or is malformed', function (string $username) {
    usernames();

    $this->actingAs($this->admin)->putJson('/lir-kit/username', ['username' => $username])->assertUnprocessable()->assertJsonValidationErrors('username');
})->with(['email shaped' => 'orang@contoh.co.id', 'too short' => 'ab', 'spaces' => 'dua kata', 'script' => '<x>', 'too long' => str_repeat('a', 41)]);

it('lets people set their own username', function () {
    usernames();

    $this->actingAs($this->admin)->putJson('/lir-kit/username', ['username' => 'Admin_1'])->assertOk()->assertJsonPath('username', 'admin_1');

    expect($this->admin->refresh()->username)->toBe('admin_1');
});

it('ships a migration that adds the column only when it is missing', function () {
    $migration = require __DIR__.'/../stubs/migrations/2026_06_01_000002_add_username_to_users_table.php';

    $migration->up();
    $migration->up();

    expect(Schema::hasColumn('users', 'username'))->toBeTrue();
});
