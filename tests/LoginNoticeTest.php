<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Models\LoginHistory;
use Lir\Kit\Notifications\LoginNoticeNotification;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Support\ClientInfo;
use Lir\Kit\Tests\TestUser;

const NOTICE_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36';
const NOTICE_DEVICE = 'Chrome 158 · Windows 10/11 · Komputer';
const NOTICE_FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:126.0) Gecko/20100101 Firefox/126.0';

beforeEach(function () {
    app()->setLocale('id');
    Notification::fake();
    $this->user = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id', 'password' => Hash::make('sandi-benar')]);

    Route::middleware('web')->post('/uji-masuk', function () {
        Auth::attempt(request()->only('email', 'password'));

        return response()->json(['ok' => Auth::check()]);
    });
});

/** Masuk yang berhasil di masa lalu, dari peramban itu. */
function signedInBefore(TestUser $user, int $daysAgo, string $agent = NOTICE_CHROME): void
{
    LoginHistory::query()->create([
        'user_id' => (string) $user->id, 'event' => 'berhasil', 'ip' => '10.0.0.9', 'user_agent' => $agent,
        'device' => ClientInfo::device($agent), 'created_at' => now()->subDays($daysAgo),
    ]);
}

function signIn(): void
{
    test()->withHeader('User-Agent', NOTICE_CHROME)->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertJsonPath('ok', true);
}

function sentNotice(): ?string
{
    $body = null;

    Notification::assertSentOnDemand(LoginNoticeNotification::class, function (LoginNoticeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$body) {
        $body = $notification->toMail($notifiable)->viewData['body'];

        return $notifiable->routes['mail'] === 'budi@contoh.co.id';
    });

    return $body;
}

it('emails the owner when the account signs in after a long quiet spell', function () {
    signedInBefore($this->user, 45);

    signIn();

    expect(sentNotice())->toContain('Budi,', '45 hari', NOTICE_DEVICE)->not->toContain('belum pernah dipakai');
    Notification::assertSentOnDemandTimes(LoginNoticeNotification::class, 1);
});

it('emails the owner about a new device, once even when the account was also quiet', function () {
    signedInBefore($this->user, 60, NOTICE_FIREFOX);

    signIn();

    expect(sentNotice())->toContain('60 hari', 'belum pernah dipakai');
    Notification::assertSentOnDemandTimes(LoginNoticeNotification::class, 1);
});

it('stays quiet for a recent sign-in from a known device, and for the very first sign-in', function (?int $daysAgo) {
    if ($daysAgo !== null) {
        signedInBefore($this->user, $daysAgo);
    }

    signIn();

    Notification::assertNothingSent();
})->with([
    'used last week' => [7],
    'first sign-in' => [null],
]);

it('treats a browser that updated itself as the same device', function () {
    signedInBefore($this->user, 3, str_replace('Chrome/158', 'Chrome/150', NOTICE_CHROME));

    signIn();

    Notification::assertNothingSent();
});

it('asks to contact the admin instead of resetting a password nobody uses', function () {
    app(LoginMethod::class)->save(['mode' => LoginMethod::OTP]);
    signedInBefore($this->user, 45);

    signIn();

    Notification::assertSentOnDemand(LoginNoticeNotification::class, function (LoginNoticeNotification $notification, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $notification->toMail($notifiable);

        return $mail->viewData['action'] === null && str_contains($mail->viewData['body'], 'hubungi admin');
    });
});

it('uses the number of days the admin chose', function () {
    signedInBefore($this->user, 10);
    Gate::define('lir-kit.manage', fn () => true);
    $this->actingAs($this->user)->putJson('/lir-kit/login-notice', ['enabled' => true, 'days' => 7, 'new_device' => true])->assertOk()->assertJsonPath('days', 7);
    Auth::logout();

    signIn();

    expect(sentNotice())->toContain('10 hari');
});

it('sends nothing once switched off on the screen', function () {
    signedInBefore($this->user, 90, NOTICE_FIREFOX);
    Gate::define('lir-kit.manage', fn () => true);
    $this->actingAs($this->user)->putJson('/lir-kit/login-notice', ['enabled' => false, 'days' => 30, 'new_device' => true])
        ->assertOk()->assertJsonPath('enabled', false);
    Auth::logout();

    signIn();

    Notification::assertNothingSent();
});

it('leaves out the new-device email when only that part is switched off', function () {
    signedInBefore($this->user, 2, NOTICE_FIREFOX);
    config(['lir-kit.sessions.login_notice_new_device' => false]);

    signIn();

    Notification::assertNothingSent();
});

it('starts from the config when nothing was saved', function () {
    config(['lir-kit.sessions.login_notice' => false]);
    Gate::define('lir-kit.manage', fn () => true);

    $this->actingAs($this->user)->getJson('/lir-kit/login-notice')->assertExactJson(['enabled' => false, 'days' => 30, 'new_device' => true]);
});

it('keeps the setting closed without the ability, and refuses odd day counts', function () {
    config(['lir-kit.register_gate' => false]);
    $this->actingAs($this->user)->getJson('/lir-kit/login-notice')->assertForbidden();
    $this->actingAs($this->user)->putJson('/lir-kit/login-notice', ['enabled' => true, 'days' => 30, 'new_device' => true])->assertForbidden();

    Gate::define('lir-kit.manage', fn () => true);
    $this->actingAs($this->user)->putJson('/lir-kit/login-notice', ['enabled' => true, 'days' => 0, 'new_device' => true])->assertJsonValidationErrors('days');
});

it('still signs in when the email cannot be sent', function () {
    signedInBefore($this->user, 45);
    Exceptions::fake();
    Notification::swap(new class
    {
        public function send(): never
        {
            throw new RuntimeException('Server email mati');
        }
    });

    signIn();

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Server email mati');
});

it('tells a passwordless account to contact the admin in the new-device bell notice too', function (string $mode, string $advice) {
    app(LoginMethod::class)->save(['mode' => $mode]);
    signedInBefore($this->user, 2, NOTICE_FIREFOX);

    signIn();

    expect(Lir\Kit\Models\UserNotice::query()->where('user_id', (string) $this->user->id)->where('title', 'Masuk dari perangkat baru')->value('message'))
        ->toContain($advice);
})->with([
    'password allowed' => [LoginMethod::PASSWORD, 'ganti kata sandi'],
    'email code only' => [LoginMethod::OTP, 'hubungi admin'],
]);
