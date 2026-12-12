<?php

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Lir\Kit\Events\NoticeSent;
use Lir\Kit\Services\Notifier;
use Lir\Kit\Services\Realtime;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

function realtimeUser(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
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
    config(['lir-kit.notifications.realtime' => true, 'broadcasting.default' => 'reverb']);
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
    config(['lir-kit.notifications.realtime' => true, 'broadcasting.default' => 'reverb']);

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
    config(['lir-kit.notifications.realtime' => true, 'broadcasting.default' => 'reverb']);
    Event::fake([NoticeSent::class]);
    $notifier = app(Notifier::class);

    $notifier->send($this->owner->id, 'Langganan segera habis', dedupe: 'langganan:1');
    $notifier->send($this->owner->id, 'Langganan segera habis', dedupe: 'langganan:1');

    // Pengingat harian yang diulang tidak menggetarkan lonceng untuk pemberitahuan yang sama.
    Event::assertDispatchedTimes(NoticeSent::class, 1);
});
