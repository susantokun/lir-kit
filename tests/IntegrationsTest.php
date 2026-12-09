<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Lir\Kit\Events\PaymentNotificationReceived;
use Lir\Kit\LirKit;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Services\Integrations\IntegrationSettings;
use Lir\Kit\Services\Integrations\Whatsapp;
use Lir\Kit\Tests\TestUser;

/** Pengelola tes memegang tiga hak integrasi; hak integrasi tidak pernah ikut hak umum. */
beforeEach(function () {
    foreach (['lir-kit.whatsapp', 'lir-kit.telegram', 'lir-kit.payment'] as $ability) {
        Gate::define($ability, fn ($user) => $user->email === 'admin@contoh.co.id');
    }
});

const TELEGRAM_TOKEN = '123456789:AAAbbbCCCdddEEEfffGGGhhhIIIjjj_kk';

function savePayment(array $values = []): void
{
    app(IntegrationSettings::class)->save('payment', $values + ['enabled' => true, 'provider' => 'midtrans', 'sandbox' => true, 'server_key' => 'SB-Mid-server-rahasia', 'callback_token' => 'token-xendit']);
}

it('is closed to guests and to people without the ability', function () {
    $this->getJson('/lir-kit/integrations')->assertUnauthorized();
    $this->actingAs(TestUser::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.test']))->getJson('/lir-kit/integrations')->assertForbidden();
});

it('stores credentials sealed and never sends them back', function () {
    $this->actingAs($this->manager())
        ->putJson('/lir-kit/integrations/telegram', ['enabled' => true, 'bot_token' => TELEGRAM_TOKEN, 'chat_id' => '-1001234567890'])
        ->assertOk()
        ->assertJsonPath('telegram.enabled', true)
        ->assertJsonPath('telegram.has_bot_token', true)
        ->assertJsonMissingPath('telegram.bot_token');

    expect(app(IntegrationSettings::class)->section('telegram')['bot_token'])->toBe(TELEGRAM_TOKEN)
        ->and((string) DB::table('lir_settings')->where('key', 'integrations')->value('value'))->not->toContain(TELEGRAM_TOKEN);

    // Kosong saat menyimpan mempertahankan token yang tersimpan.
    $this->putJson('/lir-kit/integrations/telegram', ['enabled' => true, 'chat_id' => '-1001234567890'])->assertOk();
    expect(app(IntegrationSettings::class)->section('telegram')['bot_token'])->toBe(TELEGRAM_TOKEN);
});

it('refuses to enable an incomplete integration', function () {
    $this->actingAs($this->manager());

    $this->putJson('/lir-kit/integrations/whatsapp', ['enabled' => true, 'provider' => 'fonnte'])->assertJsonValidationErrors(['token']);
    $this->putJson('/lir-kit/integrations/whatsapp', ['enabled' => true, 'provider' => 'meta', 'token' => 'abc'])->assertJsonValidationErrors(['phone_id']);
    $this->putJson('/lir-kit/integrations/payment', ['enabled' => true, 'provider' => 'xendit', 'sandbox' => true, 'server_key' => 'xnd_x'])->assertJsonValidationErrors(['callback_token']);
    $this->putJson('/lir-kit/integrations/telegram', ['enabled' => true, 'bot_token' => 'bukan-token'])->assertJsonValidationErrors(['bot_token']);
    $this->putJson('/lir-kit/integrations/unknown', ['enabled' => false])->assertNotFound();
});

it('only calls a custom gateway on a public https address', function () {
    $this->actingAs($this->manager());

    foreach (['http://gateway.contoh.test/kirim', 'https://127.0.0.1/kirim', 'https://169.254.169.254/latest'] as $url) {
        $this->putJson('/lir-kit/integrations/whatsapp', ['enabled' => true, 'provider' => 'custom', 'token' => 'abc', 'url' => $url])
            ->assertJsonValidationErrors(['url']);
    }
});

it('keeps secrets out of the audit log', function () {
    $this->actingAs($this->manager())
        ->putJson('/lir-kit/integrations/payment', ['enabled' => true, 'provider' => 'midtrans', 'sandbox' => true, 'server_key' => 'SB-Mid-server-rahasia'])->assertOk();

    $entry = AuditLog::query()->where('action', 'ubah_integrasi')->firstOrFail();

    expect($entry->entity)->toBe('integrasi')
        ->and(json_encode($entry->getAttributes()))->not->toContain('SB-Mid-server-rahasia');
});

it('sends WhatsApp through Fonnte with normalised numbers', function () {
    Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    app(IntegrationSettings::class)->save('whatsapp', ['enabled' => true, 'provider' => 'fonnte', 'token' => 'fonnte-token']);

    expect(LirKit::sendWhatsApp('0812-3456-7890', 'Halo')['ok'])->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.fonnte.com/send'
        && $request->hasHeader('Authorization', 'fonnte-token')
        && $request['target'] === '6281234567890');
});

it('normalises phone numbers and rejects junk', function () {
    expect(Whatsapp::normalize('+62 812-3456-7890'))->toBe('6281234567890')
        ->and(Whatsapp::normalize('081234567890'))->toBe('6281234567890')
        ->and(Whatsapp::normalize('abc'))->toBeNull()
        ->and(LirKit::sendWhatsApp('abc', 'Halo')['ok'])->toBeFalse();
});

it('does not send while the integration is off', function () {
    Http::fake();

    expect(LirKit::sendWhatsApp('081234567890', 'Halo')['ok'])->toBeFalse()
        ->and(LirKit::sendTelegram('Halo')['ok'])->toBeFalse();

    Http::assertNothingSent();
});

it('sends Telegram messages and hides the token from failures', function () {
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)
        ->push(['ok' => true, 'result' => []])]);
    app(IntegrationSettings::class)->save('telegram', ['enabled' => true, 'bot_token' => TELEGRAM_TOKEN, 'chat_id' => '-100123456']);

    $result = LirKit::sendTelegram('Halo');

    expect($result)->toBe(['ok' => false, 'message' => 'Bad Request: chat not found']);

    expect(LirKit::sendTelegram('Halo')['ok'])->toBeTrue();
});

it('creates a Midtrans payment link', function () {
    Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-token', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token'], 201)]);
    savePayment();

    $result = LirKit::createPayment('INV-001', 150000, ['customer' => ['name' => 'Budi', 'email' => 'budi@contoh.co.id'], 'description' => 'Langganan']);

    expect($result)->toMatchArray(['ok' => true, 'provider' => 'midtrans', 'url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token']);

    Http::assertSent(fn ($request) => $request['transaction_details']['gross_amount'] === 150000
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-rahasia:')));
});

it('creates a Xendit invoice', function () {
    Http::fake(['api.xendit.co/*' => Http::response(['id' => 'inv-1', 'invoice_url' => 'https://checkout.xendit.co/web/inv-1'], 200)]);
    savePayment(['provider' => 'xendit']);

    expect(LirKit::createPayment('INV-002', 50000))->toMatchArray(['ok' => true, 'provider' => 'xendit', 'url' => 'https://checkout.xendit.co/web/inv-1']);
});

it('refuses invalid orders before calling the gateway', function () {
    Http::fake();
    savePayment();

    expect(LirKit::createPayment('INV 1;DROP', 1000)['ok'])->toBeFalse()
        ->and(LirKit::createPayment('INV-1', 0)['ok'])->toBeFalse();

    Http::assertNothingSent();
});

it('tests keys without creating a transaction', function () {
    savePayment();
    Http::fake(['api.sandbox.midtrans.com/*' => Http::sequence()->push(['status_code' => '404'], 404)->push(['status_code' => '401'], 401)]);
    $this->actingAs($this->manager());

    $this->postJson('/lir-kit/integrations/payment/test')->assertOk()->assertJsonPath('ok', true);

    $this->postJson('/lir-kit/integrations/payment/test')->assertOk()->assertJsonPath('ok', false);
});

it('accepts a Midtrans notification only with a valid signature', function () {
    Event::fake([PaymentNotificationReceived::class]);
    savePayment();
    $payload = ['order_id' => 'INV-001', 'status_code' => '200', 'gross_amount' => '150000.00', 'transaction_status' => 'settlement'];

    $this->postJson('/lir-kit/payments/notify/midtrans', $payload + ['signature_key' => 'palsu'])->assertForbidden();
    Event::assertNotDispatched(PaymentNotificationReceived::class);

    $signature = hash('sha512', 'INV-001'.'200'.'150000.00'.'SB-Mid-server-rahasia');
    $this->postJson('/lir-kit/payments/notify/midtrans', $payload + ['signature_key' => $signature])->assertOk();

    Event::assertDispatched(PaymentNotificationReceived::class, fn ($event) => $event->orderId === 'INV-001' && $event->status === 'paid' && $event->amount === 150000);
});

it('accepts a Xendit notification only with the callback token', function () {
    Event::fake([PaymentNotificationReceived::class]);
    savePayment(['provider' => 'xendit']);
    $payload = ['external_id' => 'INV-002', 'status' => 'PAID', 'amount' => 50000];

    $this->postJson('/lir-kit/payments/notify/xendit', $payload)->assertForbidden();
    $this->postJson('/lir-kit/payments/notify/xendit', $payload, ['x-callback-token' => 'salah'])->assertForbidden();
    Event::assertNotDispatched(PaymentNotificationReceived::class);

    $this->postJson('/lir-kit/payments/notify/xendit', $payload, ['x-callback-token' => 'token-xendit'])->assertOk();
    Event::assertDispatched(PaymentNotificationReceived::class, fn ($event) => $event->status === 'paid');
});

it('ignores notifications for a provider that is not the active one', function () {
    savePayment();

    $this->postJson('/lir-kit/payments/notify/xendit', ['external_id' => 'X', 'status' => 'PAID'], ['x-callback-token' => 'token-xendit'])->assertForbidden();
    $this->postJson('/lir-kit/payments/notify/lainnya', [])->assertNotFound();
});

it('wraps WhatsApp messages in the template and leaves the message text itself alone', function () {
    Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    app(IntegrationSettings::class)->save('whatsapp', ['enabled' => true, 'provider' => 'fonnte', 'token' => 'fonnte-token']);

    LirKit::sendWhatsApp('081234567890', 'Pesanan {app} dikirim');

    Http::assertSent(fn ($request) => $request['message'] === "*Contoh App*\nPesanan {app} dikirim");
});

it('sends Telegram messages through a custom template', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    app(IntegrationSettings::class)->save('telegram', ['enabled' => true, 'bot_token' => TELEGRAM_TOKEN, 'chat_id' => '-100123456', 'template' => "[{app}] {pesan}\n-- tim"]);

    LirKit::sendTelegram('Server penuh');

    Http::assertSent(fn ($request) => $request['text'] === "[Contoh App] Server penuh\n-- tim");
});

it('requires {pesan} in a template and falls back to the default when it is emptied', function () {
    $this->actingAs($this->manager());
    $body = ['enabled' => false, 'provider' => 'fonnte'];

    $this->putJson('/lir-kit/integrations/whatsapp', $body + ['template' => 'Halo dari {app}'])->assertJsonValidationErrors(['template']);

    $this->putJson('/lir-kit/integrations/whatsapp', $body + ['template' => "Halo\r\n{pesan}"])->assertOk()->assertJsonPath('whatsapp.template', "Halo\n{pesan}");
    $this->putJson('/lir-kit/integrations/whatsapp', $body + ['template' => '  '])->assertOk()
        ->assertJsonPath('whatsapp.template', IntegrationSettings::TEMPLATES['whatsapp'])
        ->assertJsonPath('app', 'Contoh App');
});
