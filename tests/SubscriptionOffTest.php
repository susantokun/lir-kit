<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\UserNotice;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

// Companies without subscriptions: an installation on the customer's own server, limited by its license alone.
beforeAll(function () {
    TestCase::$tenants = true;
    TestCase::$subscription = false;
});
afterAll(function () {
    TestCase::$tenants = false;
    TestCase::$subscription = true;
});

beforeEach(function () {
    Gate::define('lir-kit.manage', fn ($user) => false);
    $this->super = TestUser::query()->create(['name' => 'Super', 'email' => 'super@contoh.co.id']);
    $this->owner = TestUser::query()->create(['name' => 'Owner', 'email' => 'owner@contoh.co.id']);
    app(Access::class)->syncRoles($this->super->id, [app(Access::class)->superadminRole()->getKey()]);
    // Left over from a time when subscriptions were on: ended long ago, full, and on a narrow package.
    $this->alpha = Tenant::query()->create(['name' => 'Alpha', 'subscription_expires_at' => now()->subYear(), 'max_users' => 1, 'package' => 'basic']);
    app(Tenancy::class)->add($this->alpha, $this->owner->id, 'owner');
});

it('has no subscription addresses', function () {
    $this->actingAs($this->owner)->getJson('/lir-kit/subscription')->assertNotFound();
    $this->actingAs($this->owner)->postJson('/lir-kit/subscription', ['months' => 1])->assertNotFound();
    $this->actingAs($this->super)->getJson('/lir-kit/subscription-renewals')->assertNotFound();
    $this->actingAs($this->super)->putJson("/lir-kit/tenants/{$this->alpha->ulid}/subscription", ['max_users' => 5])->assertNotFound();
});

it('lets an old end date, user limit or package hold nothing back', function () {
    Notification::fake();
    config(['lir-kit.tenants.packages' => ['basic' => ['name' => 'Basic', 'modules' => ['SALES']]]]);
    Route::middleware(['web', 'auth', 'lir.tenant'])->prefix('{company}')->group(function () {
        Route::post('catatan', fn () => 'ok');
    });

    $this->actingAs($this->owner)->postJson('/alpha/catatan')->assertOk();
    $this->actingAs($this->owner)->postJson("/lir-kit/tenants/{$this->alpha->ulid}/invitations", ['email' => 'baru@contoh.co.id', 'level' => 'member'])->assertSuccessful();

    app()->forgetScopedInstances();

    expect(LirKit::companyAllows('HR.payroll'))->toBeTrue();
});

it('leaves subscriptions out of what the screens are given', function () {
    $this->actingAs($this->super);

    expect(LirKit::subscription())->toBeNull()
        ->and(LirKit::features())->toMatchArray(['tenants' => true, 'subscription' => false])
        ->and($this->getJson('/lir-kit/tenants')->assertOk()->json('data.0'))->not->toHaveKey('subscription');

    $this->getJson("/lir-kit/tenants/{$this->alpha->ulid}")->assertOk()->assertJsonPath('can_subscribe', false);
});

it('sends no reminder about an end date', function () {
    $this->artisan('lir-kit:notify')->assertSuccessful();

    expect(UserNotice::query()->count())->toBe(0);
});
