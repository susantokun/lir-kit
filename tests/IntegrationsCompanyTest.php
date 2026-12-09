<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Lir\Kit\Events\PaymentNotificationReceived;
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

/** Orang dengan satu peran berisi hak ini di perusahaan itu, bekerja di sana. */
function integrator(TestCase $test, Tenant $company, array $permissions, string $email = 'staf@contoh.co.id'): TestUser
{
    $user = TestUser::query()->firstOrCreate(['email' => $email], ['name' => 'Staf']);
    $tenancy = app(Tenancy::class);
    $tenancy->add($company, $user->id, 'member');
    $tenancy->actingAs($company->id, function () use ($user, $permissions, $company) {
        $access = app(Access::class);
        $role = Role::query()->create(['key' => 'integrasi-'.$company->id, 'name' => 'Integrasi']);
        $access->syncPermissions($role, $permissions);
        $access->syncRoles($user->id, [$role->id]);
    });

    return integratorIn($test, $user, $company);
}

/** Layar orang ini di perusahaan itu. */
function integratorIn(TestCase $test, TestUser $user, Tenant $company): TestUser
{
    app('auth')->forgetGuards();
    app(Tenancy::class)->forgetScope();
    app(Access::class)->forget();
    $test->actingAs($user)->withSession([Tenancy::SESSION => $company->id]);

    return $user;
}

beforeEach(function () {
    Gate::define('lir-kit.manage', fn () => false);
    $this->alpha = Tenant::query()->create(['name' => 'Alpha']);
});

it('serves only the sections a role gives, one permission each', function () {
    integrator($this, $this->alpha, ['lir-kit.telegram']);

    $this->getJson('/lir-kit/integrations')->assertOk()
        ->assertJsonStructure(['telegram'])
        ->assertJsonMissingPath('whatsapp')
        ->assertJsonMissingPath('payment')
        ->assertJsonPath('callbacks', []);
    $this->putJson('/lir-kit/integrations/whatsapp', ['enabled' => false, 'provider' => 'fonnte'])->assertForbidden();
    $this->postJson('/lir-kit/integrations/payment/test')->assertForbidden();
});

it('never gives integrations through the owner or admin level of a company', function () {
    $owner = TestUser::query()->create(['name' => 'Pemilik', 'email' => 'pemilik@contoh.co.id']);
    app(Tenancy::class)->add($this->alpha, $owner->id, 'owner');
    integratorIn($this, $owner, $this->alpha);

    $this->getJson('/lir-kit/integrations')->assertForbidden();
    $this->getJson('/lir-kit/api-tokens')->assertForbidden();
    $this->getJson('/lir-kit/webhooks')->assertForbidden();
});

it('keeps the settings of each company apart, the default company included', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    $main = app(Tenancy::class)->main();
    $user = integrator($this, $this->alpha, ['lir-kit.telegram']);
    $this->putJson('/lir-kit/integrations/telegram', ['enabled' => true, 'bot_token' => '123456789:AAAbbbCCCdddEEEfffGGGhhhIIIjjj_kk', 'chat_id' => '-100111'])->assertOk();

    integrator($this, $main, ['lir-kit.telegram']);
    $this->getJson('/lir-kit/integrations')->assertOk()->assertJsonPath('telegram.chat_id', '')->assertJsonPath('telegram.enabled', false);

    integratorIn($this, $user, $this->alpha);
    $this->getJson('/lir-kit/integrations')->assertJsonPath('telegram.chat_id', '-100111')->assertJsonPath('app', 'Alpha');

    expect(LirKit::sendTelegram('Halo', null, $this->alpha)['ok'])->toBeTrue()
        ->and(LirKit::sendTelegram('Halo', null, $main)['ok'])->toBeFalse();
    Http::assertSent(fn ($request) => $request['chat_id'] === '-100111' && $request['text'] === "Alpha\nHalo");
});

it('gives each company its own payment address, checked with that company\'s key', function () {
    Event::fake([PaymentNotificationReceived::class]);
    integrator($this, $this->alpha, ['lir-kit.payment']);
    $this->putJson('/lir-kit/integrations/payment', ['enabled' => true, 'provider' => 'midtrans', 'sandbox' => true, 'server_key' => 'SB-alpha'])->assertOk();

    $address = (string) $this->getJson('/lir-kit/integrations')->json('callbacks.midtrans');
    expect($address)->toEndWith('/payments/notify/midtrans/'.$this->alpha->slug);

    $payload = ['order_id' => 'INV-9', 'status_code' => '200', 'gross_amount' => '1000.00', 'transaction_status' => 'settlement'];
    $path = (string) parse_url($address, PHP_URL_PATH);

    $this->postJson($path, $payload + ['signature_key' => hash('sha512', 'INV-9'.'200'.'1000.00'.'SB-lain')])->assertForbidden();
    $this->postJson('/lir-kit/payments/notify/midtrans', $payload + ['signature_key' => hash('sha512', 'INV-9'.'200'.'1000.00'.'SB-alpha')])->assertForbidden();
    $this->postJson($path, $payload + ['signature_key' => hash('sha512', 'INV-9'.'200'.'1000.00'.'SB-alpha')])->assertOk();

    Event::assertDispatched(PaymentNotificationReceived::class, fn (PaymentNotificationReceived $event) => $event->company === $this->alpha->slug && $event->orderId === 'INV-9');
    $this->postJson('/lir-kit/payments/notify/midtrans/tidak-ada', $payload)->assertNotFound();
});
