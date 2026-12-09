<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\LirKit;
use Lir\Kit\Services\AuditTrail;
use Lir\Kit\Support\RolePublicId;
use Lir\Kit\Support\UserPublicId;
use Lir\Kit\Tests\TestUser;

function addUlidColumn(): void
{
    (require __DIR__.'/../stubs/migrations/2026_07_02_000000_add_ulid_to_users_table.php')->up();
}

beforeEach(function () {
    Gate::define('lir-kit.manage', fn () => true);
    $this->admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $this->other = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

function withUlids(): void
{
    addUlidColumn();
    config(['lir-kit.ulid.enabled' => true]);
    test()->admin->refresh();
    test()->other->refresh();
}

it('is on as soon as the users table has the column, and keeps numbers without it', function () {
    expect(app(UserPublicId::class)->enabled())->toBeFalse()
        ->and(app(RolePublicId::class)->enabled())->toBeFalse();

    addUlidColumn();
    app()->forgetInstance(UserPublicId::class);

    expect(app(UserPublicId::class)->enabled())->toBeTrue()
        ->and(app(RolePublicId::class)->enabled())->toBeTrue();
});

it('gives accounts that are already there their own ulid', function () {
    withUlids();

    expect(Str::isUlid($this->admin->ulid))->toBeTrue()
        ->and($this->other->ulid)->not->toBe($this->admin->ulid);
});

it('shows the ulid instead of the numeric id on the users screen', function () {
    withUlids();

    $ids = $this->actingAs($this->admin)->getJson('/lir-kit/users')->assertOk()->json('data.*.id');

    expect($ids)->toBe([$this->admin->ulid, $this->other->ulid])
        ->and(LirKit::userId($this->admin))->toBe($this->admin->ulid);
});

it('changes a user addressed by ulid', function () {
    withUlids();

    $this->actingAs($this->admin)
        ->putJson("/lir-kit/users/{$this->other->ulid}", ['name' => 'Budi Baru', 'email' => 'budi@contoh.co.id'])
        ->assertOk()->assertJsonPath('data.id', $this->other->ulid);

    expect($this->other->refresh()->name)->toBe('Budi Baru');
});

it('does not accept the numeric id of an account that has a ulid', function () {
    withUlids();

    $this->actingAs($this->admin)->deleteJson("/lir-kit/users/{$this->other->id}")->assertNotFound();
    $this->actingAs($this->admin)->getJson("/lir-kit/users/{$this->other->id}/login-history")->assertNotFound();

    expect($this->other->fresh())->not->toBeNull();
});

it('gives a user added on the screen a ulid', function () {
    withUlids();

    $id = $this->actingAs($this->admin)
        ->postJson('/lir-kit/users', ['name' => 'Citra', 'email' => 'citra@contoh.co.id', 'send_invitation' => false])
        ->assertCreated()->json('data.id');

    expect(Str::isUlid($id))->toBeTrue()
        ->and(TestUser::query()->where('email', 'citra@contoh.co.id')->value('ulid'))->toBe($id);
});

it('names people by ulid in the audit log and filters on it', function () {
    withUlids();
    app(AuditTrail::class)->log('ubah_pengguna', $this->admin, null, null, 'user', $this->other->id);

    $this->actingAs($this->admin)->getJson('/lir-kit/audit-log?aktor='.$this->admin->ulid.'&entitas=user')
        ->assertOk()
        ->assertJsonPath('data.0.aktor.id', $this->admin->ulid)
        ->assertJsonPath('data.0.entitas_id', $this->other->ulid);
});

it('keeps the numeric id while the setting is off', function () {
    config(['lir-kit.ulid.enabled' => false]);
    Schema::table('users', fn (Blueprint $table) => $table->ulid('ulid')->nullable());

    $ids = $this->actingAs($this->admin)->getJson('/lir-kit/users')->assertOk()->json('data.*.id');

    expect($ids)->toBe([(string) $this->admin->id, (string) $this->other->id])
        ->and(LirKit::userId($this->admin))->toBe($this->admin->id);
});
