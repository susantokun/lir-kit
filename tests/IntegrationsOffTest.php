<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Lir\Kit\Features;
use Lir\Kit\LirKit;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Integrations\IntegrationSettings;
use Lir\Kit\Tests\TestCase;

beforeAll(fn () => TestCase::$features = [Features::INTEGRATIONS => false]);
afterAll(fn () => TestCase::$features = null);

it('has no integration routes, API, or webhooks while the integrations part is off', function () {
    Gate::define('lir-kit.whatsapp', fn () => true);
    $this->actingAs($this->manager());

    $this->getJson('/lir-kit/integrations')->assertNotFound();
    $this->getJson('/lir-kit/api-tokens')->assertNotFound();
    $this->getJson('/lir-kit/webhooks')->assertNotFound();
    $this->postJson('/lir-kit/payments/notify/midtrans', [])->assertNotFound();
    $this->getJson('/lir-api/v1/me')->assertNotFound();
    expect(LirKit::features())->not->toHaveKeys(['api', 'webhooks']);
});

it('leaves the integration permissions out of the role editor while the part is off', function () {
    $keys = collect(app(Access::class)->groups())->flatMap(fn (array $group) => array_column($group['permissions'], 'key'))->all();

    expect($keys)->not->toContain('lir-kit.api', 'lir-kit.webhooks', 'lir-kit.whatsapp', 'lir-kit.telegram', 'lir-kit.payment');
});

it('does not send anything for an integration that was saved as active', function () {
    Http::fake();
    app(IntegrationSettings::class)->save('telegram', ['enabled' => true, 'bot_token' => '123456789:AAAbbbCCCdddEEEfffGGGhhhIIIjjj_kk', 'chat_id' => '-1001234567890']);

    expect(LirKit::sendTelegram('Halo')['ok'])->toBeFalse();
    Http::assertNothingSent();
});
