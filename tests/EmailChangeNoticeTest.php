<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Lir\Kit\Notifications\EmailChangedNotification;
use Lir\Kit\Services\EmailChanges;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    Notification::fake();
    Gate::define('lir-kit.manage', fn () => true);

    $this->admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $this->person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

function noticeTo(string $address): ?EmailChangedNotification
{
    $found = null;

    Notification::assertSentOnDemand(EmailChangedNotification::class, function (EmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($address, &$found) {
        $found = $notifiable->routes['mail'] === $address ? $notification : $found;

        return $notifiable->routes['mail'] === $address;
    });

    return $found;
}

function noticeBody(EmailChangedNotification $notification): string
{
    return $notification->toMail(new AnonymousNotifiable)->viewData['body'];
}

it('tells the old address when an admin changes the email, naming the admin', function () {
    $this->actingAs($this->admin)
        ->putJson("/lir-kit/users/{$this->person->id}", ['name' => 'Budi', 'email' => 'budi.baru@contoh.co.id'])
        ->assertOk();

    expect(noticeBody(noticeTo('budi@contoh.co.id')))
        ->toContain('Admin')
        ->toContain('b***@contoh.co.id')
        ->not->toContain('budi.baru@contoh.co.id');
});

it('tells the old address when people change their own email without the confirmation', function () {
    config(['lir-kit.email_change_confirmation' => false]);
    $this->actingAs($this->person);
    $this->person->update(['email' => 'budi.baru@contoh.co.id']);

    expect(noticeBody(noticeTo('budi@contoh.co.id')))->toContain('Budi,', 'b***@contoh.co.id')->not->toContain('Admin');
});

it('leaves the notice of a confirmed change to the confirmation, which adds the undo link', function () {
    app(EmailChanges::class)->allowing(fn () => $this->person->update(['email' => 'budi.baru@contoh.co.id']));

    Notification::assertNothingSent();
});

it('stays quiet when the email keeps its address', function (array $change) {
    $this->person->update($change);

    Notification::assertNothingSent();
})->with([
    'another field' => [['name' => 'Budi Santoso']],
    'only the letter case' => [['email' => 'Budi@Contoh.co.id']],
]);

it('stays quiet when the notice is switched off', function () {
    config(['lir-kit.email_change_notice' => false]);

    $this->person->update(['email' => 'budi.baru@contoh.co.id']);

    Notification::assertNothingSent();
});

it('keeps the new email when the notice cannot be sent', function () {
    Exceptions::fake();
    Notification::swap(new class
    {
        public function send(): never
        {
            throw new RuntimeException('Server email mati');
        }
    });

    $this->person->update(['email' => 'budi.baru@contoh.co.id']);

    expect($this->person->refresh()->email)->toBe('budi.baru@contoh.co.id');
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Server email mati');
});
