<?php

use Illuminate\Container\Container;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Notifications\EmailChangedNotification;
use Lir\Kit\Notifications\EmailChangeLinkNotification;
use Lir\Kit\Services\EmailChanges;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    // Halaman tautan dibaca sebagai respons Inertia (JSON), tanpa root view aplikasi.
    $this->app->register(InertiaServiceProvider::class);
    $this->withHeaders(['X-Inertia' => 'true']);
    Notification::fake();
    Gate::define('lir-kit.manage', fn () => true);

    $this->admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $this->person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id', 'email_verified_at' => now()->subYear()]);
});

/**
 * Jalur tautan terakhir dari jenis email itu yang dikirim ke alamat itu.
 *
 * @param  class-string  $kind
 */
function linkIn(string $kind, string $address): string
{
    $url = null;

    Notification::assertSentOnDemand($kind, function ($notification, array $channels, AnonymousNotifiable $notifiable) use ($address, &$url) {
        if ($notifiable->routes['mail'] !== $address) {
            return false;
        }

        $url = $notification->toMail($notifiable)->viewData['action']['url'] ?? null;

        return true;
    });

    return (string) parse_url((string) $url, PHP_URL_PATH);
}

function askForNewEmail(string $email = 'budi.baru@contoh.co.id')
{
    return test()->actingAs(test()->person)->postJson('/lir-kit/email-change', ['email' => $email]);
}

function confirmNewEmail(): void
{
    test()->post(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'))->assertOk();
}

it('keeps the old email until the new one is confirmed, then tells the old one', function () {
    askForNewEmail()->assertCreated()->assertJsonPath('pending.email', 'budi.baru@contoh.co.id');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id');
    Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 0);

    $this->post(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'))->assertJsonPath('props.state', 'changed');

    $this->person->refresh();
    expect($this->person->email)->toBe('budi.baru@contoh.co.id')
        ->and(now()->diffInMinutes($this->person->email_verified_at))->toBeLessThan(1.0)
        ->and(linkIn(EmailChangedNotification::class, 'budi@contoh.co.id'))->toStartWith('/email-change/');
    Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 1);
});

it('lets the old email undo the change and signs everyone out', function () {
    askForNewEmail();
    confirmNewEmail();
    $revert = linkIn(EmailChangedNotification::class, 'budi@contoh.co.id');

    $this->get($revert)->assertOk()
        ->assertJsonPath('component', 'auth/email-change')
        ->assertJsonPath('props.state', 'revert')
        ->assertJsonPath('props.oldEmail', 'budi@contoh.co.id');
    expect($this->person->refresh()->email)->toBe('budi.baru@contoh.co.id');

    $this->post($revert)->assertOk()->assertJsonPath('props.state', 'reverted');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id')
        ->and(EmailChange::query()->count())->toBe(0);
    // Semua sesi sudah diakhiri; buka lagi sebagai tamu.
    $this->app['auth']->forgetGuards();
    $this->post($revert)->assertJsonPath('props.state', 'invalid');
});

it('keeps the undo link alive when another change is asked for', function () {
    askForNewEmail();
    confirmNewEmail();
    $revert = linkIn(EmailChangedNotification::class, 'budi@contoh.co.id');

    askForNewEmail('budi.lain@contoh.co.id')->assertCreated();
    $this->post($revert)->assertJsonPath('props.state', 'reverted');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id');
    $this->app['auth']->forgetGuards();
    $this->post(linkIn(EmailChangeLinkNotification::class, 'budi.lain@contoh.co.id'))->assertJsonPath('props.state', 'invalid');
});

it('refuses the undo link after its time', function () {
    askForNewEmail();
    confirmNewEmail();
    EmailChange::query()->update(['revert_until' => now()->subMinute()]);

    $this->post(linkIn(EmailChangedNotification::class, 'budi@contoh.co.id'))->assertJsonPath('props.state', 'invalid');

    expect($this->person->refresh()->email)->toBe('budi.baru@contoh.co.id');
});

it('changes nothing when a link is only opened, as mail scanners do', function () {
    askForNewEmail();

    $this->get(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'))->assertOk()->assertJsonPath('props.state', 'verify');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id');
});

it('refuses an expired confirmation link', function () {
    askForNewEmail();
    EmailChange::query()->update(['expires_at' => now()->subMinute()]);

    $this->post(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'))->assertJsonPath('props.state', 'invalid');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id');
});

it('refuses the same email or one that another account uses', function (string $email) {
    askForNewEmail($email)->assertJsonValidationErrors('email');

    Notification::assertNothingSent();
})->with([
    'the current one' => ['Budi@Contoh.co.id'],
    'taken' => ['admin@contoh.co.id'],
    'not an email' => ['budi'],
]);

it('gives up when the new email is taken before it is confirmed', function () {
    askForNewEmail();
    TestUser::query()->create(['name' => 'Lain', 'email' => 'budi.baru@contoh.co.id']);

    $this->post(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'))->assertJsonPath('props.state', 'taken');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id')
        ->and(EmailChange::query()->count())->toBe(0);
});

it('sends a fresh link on request and retires the old one', function () {
    askForNewEmail();
    $first = linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id');

    $this->actingAs($this->person)->postJson('/lir-kit/email-change/resend')->assertOk();
    Notification::assertSentOnDemandTimes(EmailChangeLinkNotification::class, 2);

    $this->post($first)->assertJsonPath('props.state', 'invalid');
});

it('lets people cancel a change before it is confirmed', function () {
    askForNewEmail();

    $this->actingAs($this->person)->deleteJson('/lir-kit/email-change')->assertOk()->assertJsonPath('pending', null);

    $this->post(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'))->assertJsonPath('props.state', 'invalid');
});

it('stops people from changing their own email directly', function () {
    $this->actingAs($this->person);

    expect(fn () => $this->person->update(['email' => 'budi.baru@contoh.co.id']))->toThrow(ValidationException::class);

    $this->actingAs($this->person)
        ->putJson("/lir-kit/users/{$this->person->id}", ['name' => 'Budi', 'email' => 'budi.baru@contoh.co.id'])
        ->assertJsonValidationErrors('email');

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id');
});

/**
 * Seperti Laravel Octane: permintaan memakai salinan aplikasi dengan layanannya sendiri, sedangkan pendengar event tetap
 * dibuat dari aplikasi induk.
 */
function inOctaneRequest(Closure $request): void
{
    $worker = app();
    $sandbox = clone $worker;
    $sandbox->forgetInstance(EmailChanges::class);
    $worker->forgetInstance(EmailChanges::class);
    Container::setInstance($sandbox);

    try {
        $request($sandbox);
    } finally {
        Container::setInstance($worker);
    }
}

it('confirms a new email of someone who is logged in on an octane worker that has just started', function () {
    askForNewEmail();
    $token = basename(linkIn(EmailChangeLinkNotification::class, 'budi.baru@contoh.co.id'));

    inOctaneRequest(function (Container $app) use ($token) {
        $changes = $app->make(EmailChanges::class);
        [$change, , $user] = $changes->open($token);
        $changes->confirm($change, $user);
    });

    expect($this->person->refresh()->email)->toBe('budi.baru@contoh.co.id');
    Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 1);
});

it('still stops people from changing their own email directly on an octane worker', function () {
    $this->actingAs($this->person);

    inOctaneRequest(function () {
        expect(fn () => $this->person->update(['email' => 'budi.baru@contoh.co.id']))->toThrow(ValidationException::class);
    });

    expect($this->person->refresh()->email)->toBe('budi@contoh.co.id');
});

it('lets an admin change the email of someone else directly', function () {
    $this->actingAs($this->admin)
        ->putJson("/lir-kit/users/{$this->person->id}", ['name' => 'Budi', 'email' => 'budi.baru@contoh.co.id', 'email_verified' => true])
        ->assertOk();

    expect($this->person->refresh()->email)->toBe('budi.baru@contoh.co.id');
    Notification::assertSentOnDemandTimes(EmailChangeLinkNotification::class, 0);
});

it('falls back to a direct change when the confirmation is switched off', function () {
    config(['lir-kit.email_change_confirmation' => false]);

    askForNewEmail()->assertNotFound();
    $this->actingAs($this->person)->getJson('/lir-kit/email-change')->assertJsonPath('enabled', false);

    $this->person->update(['email' => 'budi.baru@contoh.co.id']);

    expect($this->person->refresh()->email)->toBe('budi.baru@contoh.co.id');
});
