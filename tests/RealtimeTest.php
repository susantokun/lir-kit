<?php

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Lir\Kit\Events\NoticeSent;
use Lir\Kit\Services\Notifier;
use Lir\Kit\Services\Realtime;
use Lir\Kit\Services\SystemHealth;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

function realtimeUser(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
}

/**
 * Koneksi Reverb yang lengkap, seperti hasil `php artisan install:broadcasting --reverb` di .env.
 *
 * @return array<string, mixed>
 */
function reverbConnection(): array
{
    return ['driver' => 'reverb', 'key' => 'kunci-aplikasi', 'secret' => 'rahasia-aplikasi', 'app_id' => '100001'];
}

beforeEach(function () {
    $this->owner = realtimeUser('Pemilik');
    $this->other = realtimeUser('Orang');
});

it('stays silent while the project leaves realtime off', function () {
    config(['lir-kit.notifications.realtime' => false, 'broadcasting.default' => 'reverb']);
    Event::fake([NoticeSent::class]);

    app(Notifier::class)->send($this->owner->id, 'Halo', dedupe: 'satu');

    Event::assertNotDispatched(NoticeSent::class);
    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertOk()
        ->assertJsonPath('unread', 1)->assertJsonPath('channel', null);
});

it('announces a new notice on the private channel of its owner', function () {
    config([
        'lir-kit.notifications.realtime' => true,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => reverbConnection(),
    ]);
    Event::fake([NoticeSent::class]);

    app(Notifier::class)->send($this->owner->id, 'Halo');

    Event::assertDispatchedTimes(NoticeSent::class, 1);
    Event::assertDispatched(NoticeSent::class, function (NoticeSent $event) {
        return $event->channel === 'lir-kit.user.'.$this->owner->id
            && (string) $event->broadcastOn()[0] === 'private-lir-kit.user.'.$this->owner->id
            && $event->broadcastOn()[0] instanceof PrivateChannel
            && $event->broadcastAs() === 'notice.sent';
    });
});

it('keeps polling when the broadcast driver goes nowhere', function () {
    config(['lir-kit.notifications.realtime' => true, 'broadcasting.default' => 'log']);
    Event::fake([NoticeSent::class]);

    app(Notifier::class)->send($this->owner->id, 'Halo');

    Event::assertNotDispatched(NoticeSent::class);
    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertJsonPath('channel', null);
});

it('tells the bell which channel to listen on, and nobody else', function () {
    config([
        'lir-kit.notifications.realtime' => true,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => reverbConnection(),
    ]);

    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertOk()
        ->assertJsonPath('channel', 'lir-kit.user.'.$this->owner->id);

    $this->actingAs($this->other)->getJson('/lir-kit/notifications')->assertOk()
        ->assertJsonPath('channel', 'lir-kit.user.'.$this->other->id);

    $realtime = app(Realtime::class);
    expect($realtime->authorizes($this->owner, $this->owner->id))->toBeTrue()
        ->and($realtime->authorizes($this->owner, $this->other->id))->toBeFalse()
        ->and($realtime->authorizes(null, $this->owner->id))->toBeFalse();
});

it('does not announce a notice the person already had', function () {
    config([
        'lir-kit.notifications.realtime' => true,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => reverbConnection(),
    ]);
    Event::fake([NoticeSent::class]);
    $notifier = app(Notifier::class);

    $notifier->send($this->owner->id, 'Langganan segera habis', dedupe: 'langganan:1');
    $notifier->send($this->owner->id, 'Langganan segera habis', dedupe: 'langganan:1');

    // Pengingat harian yang diulang tidak menggetarkan lonceng untuk pemberitahuan yang sama.
    Event::assertDispatchedTimes(NoticeSent::class, 1);
});

it('keeps the app alive while the broadcaster keys are still empty', function () {
    config([
        'lir-kit.notifications.realtime' => true,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => ['driver' => 'reverb', 'key' => null, 'secret' => null, 'app_id' => null],
    ]);
    Event::fake([NoticeSent::class]);

    $realtime = app(Realtime::class);

    // Driver Pusher tidak boleh dibuat: kunci kosong menggagalkan boot, bukan sekadar mematikan realtime.
    $realtime->register();

    expect($realtime->configured())->toBeFalse()
        ->and($realtime->active())->toBeFalse()
        ->and($realtime->missingVariables())->toBe('REVERB_APP_ID, REVERB_APP_KEY, REVERB_APP_SECRET');

    app(Notifier::class)->send($this->owner->id, 'Halo');

    Event::assertNotDispatched(NoticeSent::class);
    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertJsonPath('channel', null);
});

it('warns about broadcaster keys that have not been read yet', function () {
    config([
        'lir-kit.notifications.realtime' => true,
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => ['driver' => 'reverb', 'key' => '', 'secret' => '', 'app_id' => ''],
    ]);

    $check = collect(app(SystemHealth::class)->checks())->firstWhere('key', 'realtime');

    expect($check['status'])->toBe('warn')
        ->and($check['detail'])->toContain('REVERB_APP_KEY')
        ->and($check['detail'])->toContain('config:clear');
});
