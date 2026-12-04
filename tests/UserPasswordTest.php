<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\UserSession;
use Lir\Kit\Services\Access;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    config(['lir-kit.hide_superadmin' => false]);
    $access = app(Access::class);
    Gate::define('lir-kit.manage', fn ($user) => app(Access::class)->allows($user, 'lir-kit.manage'));

    $role = Role::query()->create(['key' => 'admin', 'name' => 'Admin']);
    $access->syncPermissions($role, ['lir-kit.manage']);
    $this->admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $access->syncRoles($this->admin->id, [$role->id]);
    $this->person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

it('sets a new password, ends the sessions, and records it without the password', function () {
    UserSession::query()->create(['user_id' => (string) $this->person->id, 'token_hash' => 'a', 'device' => 'X', 'last_activity_at' => now()]);

    $this->actingAs($this->admin)->postJson("/lir-kit/users/{$this->person->id}/reset-password", ['password' => 'rahasia-baru-123'])->assertOk();

    expect(Hash::check('rahasia-baru-123', $this->person->refresh()->password))->toBeTrue()
        ->and(UserSession::query()->where('token_hash', 'a')->value('ended_reason'))->toBe('password')
        ->and(AuditLog::query()->where('action', 'reset_kata_sandi_pengguna')->value('after'))->toContain('budi@contoh.co.id')->not->toContain('rahasia-baru');
});

it('refuses a password that is too short', function () {
    $this->actingAs($this->admin)->postJson("/lir-kit/users/{$this->person->id}/reset-password", ['password' => 'abc'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('refuses your own password and, unless you are one, that of a superadmin', function () {
    $access = app(Access::class);
    $access->syncRoles($this->person->id, [$access->superadminRole()->id]);

    $this->actingAs($this->admin)->postJson("/lir-kit/users/{$this->admin->id}/reset-password", ['password' => 'rahasia-baru-123'])->assertUnprocessable();
    $this->actingAs($this->admin)->postJson("/lir-kit/users/{$this->person->id}/reset-password", ['password' => 'rahasia-baru-123'])->assertUnprocessable();

    expect($this->person->refresh()->password)->toBeNull();
});

it('keeps the reset closed without the ability', function () {
    $this->actingAs($this->person)->postJson("/lir-kit/users/{$this->admin->id}/reset-password", ['password' => 'rahasia-baru-123'])->assertForbidden();
});

it('marks a new person as verified only when asked', function (?bool $asked, bool $verified) {
    $body = ['name' => 'Baru', 'email' => 'baru@contoh.co.id', 'send_invitation' => false] + ($asked === null ? [] : ['email_verified' => $asked]);

    $this->actingAs($this->admin)->postJson('/lir-kit/users', $body)->assertCreated();

    expect(TestUser::query()->where('email', 'baru@contoh.co.id')->value('email_verified_at') !== null)->toBe($verified);
})->with([
    'asked for' => [true, true],
    'declined' => [false, false],
    'an older screen that does not send it' => [null, false],
]);
