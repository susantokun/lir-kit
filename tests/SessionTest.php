<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Lir\Kit\Notifications\LoginCodeNotification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Http\Middleware\EnsureSingleSession;
use Lir\Kit\Models\LoginHistory;
use Lir\Kit\Models\UserSession;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\SessionPolicy;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Support\ClientInfo;
use Lir\Kit\Tests\TestUser;

const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36';

beforeEach(function () {
    app()->setLocale('id');
    $this->user = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id', 'password' => Hash::make('sandi-benar')]);

    Route::middleware(['web', EnsureSingleSession::class])->post('/uji-masuk', function () {
        if (! Auth::attempt(request()->only('email', 'password'))) {
            return response()->json(['ok' => false], 422);
        }

        request()->session()->regenerate();

        return response()->json(['ok' => true]);
    });
    Route::middleware(['web', 'auth'])->get('/rahasia', fn () => 'isi');
});

/** Browser lain milik orang yang sama yang sedang masuk. */
function otherSession(TestUser $user, array $override = []): UserSession
{
    return UserSession::query()->create($override + [
        'user_id' => (string) $user->id, 'token_hash' => hash('sha256', 'lain-'.$user->id.uniqid()), 'ip' => '10.0.0.9',
        'device' => 'Firefox 126 · Linux · Komputer', 'location' => 'Jaringan lokal', 'last_activity_at' => now(),
    ]);
}

it('records a successful sign-in, a wrong password, an unknown account and a sign-out', function () {
    $this->withHeader('User-Agent', CHROME)->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'salah']);
    $this->post('/uji-masuk', ['email' => 'tidak-ada@contoh.co.id', 'password' => 'salah']);
    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
    Auth::logout();

    expect(LoginHistory::query()->orderBy('id')->pluck('event')->all())->toBe(['gagal', 'gagal', 'berhasil', 'keluar'])
        ->and(LoginHistory::query()->first()->device)->toBe('Chrome 158 · Windows 10/11 · Komputer')
        ->and(LoginHistory::query()->where('identifier', 'tidak-ada@contoh.co.id')->value('user_id'))->toBeNull()
        ->and(LoginHistory::query()->get()->toJson())->not->toContain('sandi-benar');
});

it('stores only a hash of the session token', function () {
    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
    $token = session(SessionTracker::TOKEN);

    expect($token)->toBeString()->and(UserSession::query()->value('token_hash'))->toBe(hash('sha256', $token));
});

it('allows several sessions unless the one-session rule is on', function () {
    $other = otherSession($this->user);

    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();

    expect($other->refresh()->ended_at)->toBeNull()->and(app(SessionTracker::class)->active($this->user))->toHaveCount(2);
});

it('asks before taking over, and ends the old session only after the person agrees', function () {
    config(['lir-kit.sessions.single' => true]);
    $other = otherSession($this->user);
    $form = ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'];

    $response = $this->post('/uji-masuk', $form)->assertSessionHasErrors('session_conflict');
    $conflict = json_decode(session('errors')->first('session_conflict'), true);
    expect($conflict)->toMatchArray(['ip' => '10.0.0.9', 'device' => 'Firefox 126 · Linux · Komputer', 'location' => 'Jaringan lokal'])
        ->and($conflict['last_activity'])->not->toBeNull()
        ->and($other->refresh()->ended_at)->toBeNull();
    $this->assertGuest();

    $this->post('/uji-masuk', $form + ['takeover' => true])->assertOk();

    expect($other->refresh()->ended_reason)->toBe('replaced')
        ->and(app(SessionTracker::class)->active($this->user))->toHaveCount(1)
        ->and(LoginHistory::query()->where('event', 'diakhiri')->value('device'))->toBe('Firefox 126 · Linux · Komputer');
});

it('says nothing about other sessions to someone with a wrong password', function () {
    config(['lir-kit.sessions.single' => true]);
    otherSession($this->user);

    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'salah'])->assertSessionDoesntHaveErrors('session_conflict')->assertStatus(422);
});

it('ignores sessions that have expired', function () {
    config(['lir-kit.sessions.single' => true, 'session.lifetime' => 30]);
    otherSession($this->user, ['last_activity_at' => now()->subMinutes(31)]);

    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
});

it('signs out a browser whose session was taken over, with a notice', function () {
    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
    $this->get('/rahasia')->assertOk();
    UserSession::query()->update(['ended_at' => now(), 'ended_reason' => 'replaced']);

    $this->get('/rahasia')->assertRedirect('/login')->assertSessionHas('notice', 'replaced');

    $this->assertGuest();
    expect(LoginHistory::query()->where('event', 'keluar')->count())->toBe(0);
});

it('answers 401 to a data request from a replaced session', function () {
    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
    UserSession::query()->update(['ended_at' => now(), 'ended_reason' => 'replaced']);

    $this->getJson('/lir-kit/login-history')->assertUnauthorized();
});

it('starts tracking someone who was already signed in before the update', function () {
    $this->actingAs($this->user)->get('/rahasia')->assertOk();

    expect(UserSession::query()->where('user_id', (string) $this->user->id)->count())->toBe(1);
});

it('keeps sign-in working when the package was updated but not migrated yet', function () {
    Schema::drop('lir_user_sessions');
    Schema::drop('lir_login_history');
    config(['lir-kit.sessions.single' => true]);

    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
    $this->get('/rahasia')->assertOk();
});

it('applies the rule to the emailed code too', function () {
    config(['lir-kit.sessions.single' => true]);
    app(LoginMethod::class)->save(['mode' => 'otp'] + app(LoginMethod::class)->all());
    otherSession($this->user);
    Notification::fake();

    $this->post('/login/otp/send', ['email' => $this->user->email]);
    $code = (fn () => $this->code)->call(Notification::sent($this->user, LoginCodeNotification::class)->first());

    $this->post('/login/otp/verify', ['code' => $code])->assertSessionHasErrors('session_conflict');
    $this->assertGuest();
    // Kode yang sama tetap berlaku setelah orangnya setuju mengambil alih.
    $this->post('/login/otp/verify', ['code' => $code, 'takeover' => true])->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

it('holds a person in several tenants to the strictest rule', function () {
    $tenant = '1';
    config(['lir-kit.tenant_resolver' => function () use (&$tenant) {
        return $tenant;
    }]);
    $access = app(Access::class);
    $first = $access->superadminRole();
    app(SessionPolicy::class)->save(false);
    $tenant = '2';
    $second = $access->superadminRole();
    app(SessionPolicy::class)->save(true);
    $tenant = '1';

    $access->syncRoles($this->user->id, [$first->id]);
    expect(app(SessionPolicy::class)->enforcedFor($this->user))->toBeFalse();

    $tenant = '2';
    $access->syncRoles($this->user->id, [$second->id]);
    $tenant = '1';

    expect(app(SessionPolicy::class)->enforcedFor($this->user))->toBeTrue()
        ->and(app(SessionPolicy::class)->enabled())->toBeFalse();
});

it('lets the application say which tenants a person belongs to', function () {
    config(['lir-kit.sessions.single' => false, 'lir-kit.user_tenants_resolver' => fn () => ['7', '8']]);
    config(['lir-kit.tenant_resolver' => fn () => '8']);
    app(SessionPolicy::class)->save(true);
    config(['lir-kit.tenant_resolver' => fn () => '7']);

    expect(app(SessionPolicy::class)->enforcedFor($this->user))->toBeTrue();
});

it('shows people their own history and sessions, and nobody else\'s', function () {
    $other = TestUser::query()->create(['name' => 'Sari', 'email' => 'sari@contoh.co.id']);
    app(SessionTracker::class)->record('berhasil', $other);
    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();

    $this->getJson('/lir-kit/login-history')->assertOk()
        ->assertJsonCount(1, 'sessions')->assertJsonPath('sessions.0.current', true)
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.identifier', 'budi@contoh.co.id')
        ->assertJsonMissingPath('sessions.0.token_hash');
    $this->getJson("/lir-kit/users/{$other->id}/login-history")->assertForbidden();
});

it('keeps the one-session rule closed without the ability, and records the change', function () {
    config(['lir-kit.register_gate' => false]);
    $this->actingAs($this->user)->getJson('/lir-kit/session-policy')->assertForbidden();
    $this->actingAs($this->user)->putJson('/lir-kit/session-policy', ['single_session' => true])->assertForbidden();

    Gate::define('lir-kit.manage', fn () => true);
    $this->actingAs($this->user)->putJson('/lir-kit/session-policy', ['single_session' => true])->assertOk()->assertJsonPath('single_session', true);

    expect(app(SessionPolicy::class)->enforcedFor($this->user))->toBeTrue();
});

it('reads a device from a user agent', function (string $agent, string $device) {
    app()->setLocale('id');

    expect(ClientInfo::device($agent))->toBe($device);
})->with([
    'desktop' => [CHROME, 'Chrome 158 · Windows 10/11 · Komputer'],
    'iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 Version/17.4 Mobile/15E148 Safari/604.1', 'Safari 17 · iOS 17.4 · iPhone (Ponsel)'],
    'nothing' => ['', 'Tidak diketahui'],
]);

it('does not send visitor addresses anywhere unless a location service is set', function () {
    Illuminate\Support\Facades\Http::fake();

    expect(ClientInfo::location('127.0.0.1'))->not->toBeNull()
        ->and(ClientInfo::location('8.8.8.8'))->toBeNull();
    Illuminate\Support\Facades\Http::assertNothingSent();
});

it('tells the login page why the session ended, and says nothing otherwise', function () {
    $request = Illuminate\Http\Request::create('/login');
    $request->setLaravelSession(app('session')->driver());

    expect(Lir\Kit\LirKit::loginProps($request))->not->toHaveKey('notice');

    $request->session()->flash('notice', 'replaced');

    expect(Lir\Kit\LirKit::loginProps($request)['notice'])->toBe('replaced');
});


it('still tells the login page when background requests noticed the takeover first', function () {
    Route::middleware('web')->get('/login', fn () => response()->json(Lir\Kit\LirKit::loginProps(request())))->name('login');
    $this->post('/uji-masuk', ['email' => 'budi@contoh.co.id', 'password' => 'sandi-benar'])->assertOk();
    UserSession::query()->update(['ended_at' => now(), 'ended_reason' => 'replaced']);

    $first = $this->getJson('/lir-kit/login-history')->assertUnauthorized();
    $cookies = collect($first->headers->getCookies())->mapWithKeys(fn ($cookie) => [$cookie->getName() => $cookie->getValue()])->all();
    $this->withCredentials()->withUnencryptedCookies($cookies);
    // Permintaan latar berikutnya sudah sebagai tamu dan menghabiskan flash.
    $this->getJson('/lir-kit/login-history')->assertUnauthorized();
    $this->getJson('/lir-kit/login-history')->assertUnauthorized();

    $this->get('/login')->assertOk()
        ->assertJsonPath('notice', 'replaced')
        ->assertCookieExpired('lir_session_notice');
});
