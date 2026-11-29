<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\LirKit;
use Lir\Kit\Models\UserPreference;
use Lir\Kit\Notifications\LoginCodeNotification;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\UserInvitation;
use Lir\Kit\Notifications\UserInvitationNotification;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    config(['app.locale' => 'id']);
    app()->setLocale('id');
    Route::middleware('web')->get('/bahasa', fn () => app()->getLocale());
    $this->user = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

it('leaves the locale of the application alone until someone chooses', function () {
    app()->setLocale('fr');

    $this->actingAs($this->user)->get('/bahasa')->assertContent('fr');
});

it('saves the choice of a signed-in person and applies it to later requests', function () {
    $this->actingAs($this->user)->putJson('/lir-kit/locale', ['locale' => 'en'])
        ->assertOk()->assertExactJson(['locale' => 'en'])->assertCookie('lir_locale', 'en');

    expect(UserPreference::query()->where('user_id', (string) $this->user->id)->value('locale'))->toBe('en');

    app()->setLocale('id');
    $this->actingAs($this->user)->get('/bahasa')->assertContent('en');
});

it('keeps one choice per person', function () {
    $other = TestUser::query()->create(['name' => 'Sari', 'email' => 'sari@contoh.co.id']);

    $this->actingAs($this->user)->putJson('/lir-kit/locale', ['locale' => 'en'])->assertOk();
    $this->actingAs($this->user)->putJson('/lir-kit/locale', ['locale' => 'id'])->assertOk();
    $this->actingAs($other)->putJson('/lir-kit/locale', ['locale' => 'en'])->assertOk();

    expect(UserPreference::query()->orderBy('user_id')->pluck('locale')->all())->toBe(['id', 'en']);
});

it('prefers the saved choice over the one remembered in the browser', function () {
    UserPreference::query()->create(['user_id' => (string) $this->user->id, 'locale' => 'id']);

    $this->actingAs($this->user)->withCookie('lir_locale', 'en')->get('/bahasa')->assertContent('id');
});

it('gives a guest only the cookie, which the sign-in pages then follow', function () {
    $this->putJson('/lir-kit/locale', ['locale' => 'en'])->assertOk()->assertCookie('lir_locale', 'en');

    expect(UserPreference::count())->toBe(0);
    $this->withCookie('lir_locale', 'en')->get('/bahasa')->assertContent('en');
});

it('refuses a language that is not on offer', function (mixed $locale) {
    $this->actingAs($this->user)->putJson('/lir-kit/locale', ['locale' => $locale])->assertUnprocessable();

    expect(UserPreference::count())->toBe(0);
})->with(['unknown' => 'fr', 'path' => '../en', 'empty' => '', 'not text' => [['en']]]);

it('ignores a cookie or saved choice that is no longer on offer', function () {
    UserPreference::query()->create(['user_id' => (string) $this->user->id, 'locale' => 'fr']);

    $this->actingAs($this->user)->withCookie('lir_locale', '../x')->get('/bahasa')->assertContent('id');
});

it('keeps pages working when the package was updated but not migrated yet', function () {
    Schema::drop('lir_user_preferences');

    $this->actingAs($this->user)->get('/bahasa')->assertOk()->assertContent('id');
});

it('shares the current language and the ones on offer', function () {
    expect(LirKit::locale())->toBe([
        'current' => 'id',
        'available' => [['code' => 'id', 'label' => 'Bahasa Indonesia'], ['code' => 'en', 'label' => 'English']],
    ]);
});

it('sends emails in the language the recipient chose', function () {
    Notification::fake();
    app(LoginMethod::class)->save(['mode' => 'otp'] + app(LoginMethod::class)->all());
    UserPreference::query()->create(['user_id' => (string) $this->user->id, 'locale' => 'en']);

    $this->post('/login/otp/send', ['email' => $this->user->email])->assertSessionHasNoErrors();
    app(UserInvitation::class)->send($this->user);

    Notification::assertSentTo($this->user, LoginCodeNotification::class, fn ($notification) => $notification->locale === 'en');
    Notification::assertSentTo($this->user, UserInvitationNotification::class, fn ($notification) => $notification->locale === 'en');
});
