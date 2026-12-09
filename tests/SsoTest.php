<?php

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\SsoHooks;
use Lir\Kit\LirKit;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Models\LoginCode;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\SsoIdentity;
use Lir\Kit\Notifications\UserInvitationNotification;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\SsoSettings;
use Lir\Kit\Services\UserInvitation;
use Lir\Kit\Support\DefaultLoginHooks;
use Lir\Kit\Tests\TestUser;

const ISSUER = 'https://sso.contoh.co.id';

beforeEach(function () {
    config(['lir-kit.sso' => ['enabled' => true, 'label' => 'Contoh', 'issuer' => ISSUER, 'client_id' => 'aplikasi', 'client_secret' => 'rahasia', 'require_verified_email' => true]]);
    $this->user = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

/**
 * Memulai masuk dan mengembalikan yang dikirim aplikasi ke penyedia.
 *
 * @return array<string, string>
 */
function startSso($test): array
{
    fakeProvider();
    $location = $test->get('/login/sso/redirect')->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return $query + ['_url' => $location];
}

/**
 * Penyedia: discovery, token, dan userinfo. `$answer` diisi sebelum callback berjalan.
 */
function fakeProvider(array $claims = [], array $info = [], array $discovery = []): void
{
    $answer = app()->bound('sso.answer') ? app('sso.answer') : new ArrayObject;
    app()->instance('sso.answer', $answer);
    $answer['claims'] = $claims;
    $answer['info'] = $info;
    $answer['discovery'] = $discovery;

    if ($answer->offsetExists('faked')) {
        return;
    }

    $answer['faked'] = true;

    Http::fake(function (ClientRequest $request) use ($answer) {
        $claims = $answer['claims'] + ['iss' => ISSUER, 'sub' => 'abc-1', 'aud' => 'aplikasi', 'exp' => time() + 300, 'email' => 'budi@contoh.co.id', 'email_verified' => true, 'name' => 'Budi'];
        $encode = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return match (true) {
            str_ends_with($request->url(), '/.well-known/openid-configuration') => Http::response($answer['discovery'] + [
                'issuer' => ISSUER, 'authorization_endpoint' => ISSUER.'/authorize', 'token_endpoint' => ISSUER.'/token', 'userinfo_endpoint' => ISSUER.'/userinfo',
            ]),
            $request->url() === ISSUER.'/token' => Http::response(['access_token' => 'akses', 'id_token' => $encode(['alg' => 'RS256']).'.'.$encode($claims).'.tanda']),
            $request->url() === ISSUER.'/userinfo' => Http::response($answer['info'] + ['sub' => $claims['sub']]),
            default => Http::response([], 404),
        };
    });
}

/** Kembali dari penyedia dengan jawaban yang cocok dengan yang dikirim, kecuali diganti. */
function returnFromSso($test, array $sent, array $claims = [], array $info = [])
{
    fakeProvider($claims + ['nonce' => $sent['nonce']], $info);

    return $test->get('/login/sso/callback?code=kode-sekali&state='.$sent['state']);
}

it('shows the button only once SSO is on and complete', function (array $missing) {
    $this->get('/login')->assertJsonPath('ssoLogin', ['label' => 'Contoh', 'url' => '/login/sso/redirect', 'only' => false]);

    config(['lir-kit.sso' => $missing + config('lir-kit.sso')]);

    $this->get('/login')->assertJsonPath('ssoLogin', null);
    $this->get('/login/sso/redirect')->assertSessionHasErrors('email');
})->with([
    'switched off' => [['enabled' => false]],
    'no issuer' => [['issuer' => '']],
    'no client id' => [['client_id' => '']],
    'no secret' => [['client_secret' => '']],
]);

it('sends the person to the provider with a state, a nonce and a PKCE challenge, then signs them in', function () {
    $sent = startSso($this);

    expect($sent['_url'])->toStartWith(ISSUER.'/authorize?')
        ->and($sent['response_type'])->toBe('code')
        ->and($sent['redirect_uri'])->toEndWith('/login/sso/callback')
        ->and($sent['code_challenge_method'])->toBe('S256');

    returnFromSso($this, $sent)->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
    Http::assertSent(fn (ClientRequest $request) => $request->url() === ISSUER.'/token'
        && $request['code'] === 'kode-sekali'
        && $sent['code_challenge'] === rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '='));
    expect(SsoIdentity::query()->where('user_id', (string) $this->user->id)->value('subject'))->toBe('abc-1')
        ->and(AuditLog::query()->where('action', 'masuk_sso')->count())->toBe(1);
});

it('refuses an answer with the wrong state, and one used a second time', function () {
    $sent = startSso($this);

    $this->get('/login/sso/callback?code=x&state=bukan-ini')->assertSessionHasErrors('email');
    $this->assertGuest();
    // Percobaan salah menghabiskan permintaan, jadi state yang benar pun sudah terlambat.
    returnFromSso($this, $sent)->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('refuses a callback nobody asked for, or one the person cancelled', function () {
    $this->get('/login/sso/callback?code=x&state=y')->assertSessionHasErrors('email');

    $sent = startSso($this);
    $this->get('/login/sso/callback?error=access_denied&state='.$sent['state'])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('refuses a token that was not made for this sign-in', function (array $claims) {
    $sent = startSso($this);

    returnFromSso($this, $sent, $claims)->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(SsoIdentity::count())->toBe(0);
})->with([
    'another nonce' => [['nonce' => 'lain']],
    'another application' => [['aud' => 'aplikasi-lain']],
    'several audiences without azp' => [['aud' => ['aplikasi', 'lain']]],
    'another issuer' => [['iss' => 'https://jahat.contoh.co.id']],
    'expired' => [['exp' => 1]],
    'no subject' => [['sub' => '']],
]);

it('refuses account data that belongs to someone else', function () {
    $sent = startSso($this);

    returnFromSso($this, $sent, [], ['sub' => 'orang-lain'])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('refuses a provider whose discovery document speaks for another address', function () {
    fakeProvider(discovery: ['issuer' => 'https://jahat.contoh.co.id']);

    $this->get('/login/sso/redirect')->assertRedirect('/login')->assertSessionHasErrors('email');
});

it('does not match an account by an email the provider has not verified', function (mixed $verified) {
    $sent = startSso($this);

    returnFromSso($this, $sent, ['email_verified' => $verified])->assertSessionHasErrors('email');

    $this->assertGuest();
})->with(['false' => [false], 'missing' => [null], 'text false' => ['false']]);

it('accepts an unverified email only when the administrator said so', function () {
    config(['lir-kit.sso.require_verified_email' => false]);
    $sent = startSso($this);

    returnFromSso($this, $sent, ['email_verified' => null])->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
    expect($this->user->refresh()->email_verified_at)->toBeNull();
});

it('marks the email verified once the provider vouches for it', function () {
    returnFromSso($this, startSso($this))->assertRedirect('/');

    expect($this->user->refresh()->email_verified_at)->not->toBeNull();
});

it('finds a linked person by the provider id, even after their email changed there', function () {
    returnFromSso($this, startSso($this))->assertRedirect('/');
    auth()->logout();

    returnFromSso($this, startSso($this), ['email' => 'nama-baru@contoh.co.id'])->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
});

it('does not hand an account to a new provider id that carries its old email', function () {
    returnFromSso($this, startSso($this))->assertRedirect('/');
    auth()->logout();

    returnFromSso($this, startSso($this), ['sub' => 'abc-2'])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('keeps out email domains that are not allowed', function () {
    config(['lir-kit.sso.allowed_domains' => 'lain.co.id']);

    returnFromSso($this, startSso($this))->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('creates no account for a stranger unless asked to, and then only for an allowed domain', function () {
    $stranger = ['sub' => 'baru-1', 'email' => 'Sari@Contoh.co.id', 'name' => 'Sari'];

    returnFromSso($this, startSso($this), $stranger)->assertSessionHasErrors('email');
    config(['lir-kit.sso.auto_create' => true]);
    returnFromSso($this, startSso($this), $stranger)->assertSessionHasErrors('email');
    expect(TestUser::count())->toBe(1);

    config(['lir-kit.sso.allowed_domains' => '@contoh.co.id']);
    returnFromSso($this, startSso($this), $stranger)->assertRedirect('/');

    $created = TestUser::query()->where('email', 'sari@contoh.co.id')->first();
    expect($created?->name)->toBe('Sari')->and($created->password)->not->toBeEmpty();
    $this->assertAuthenticatedAs($created);
});

it('keeps an inactive account out', function () {
    $this->user->forceFill(['status' => 'inactive'])->save();

    returnFromSso($this, startSso($this))->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('lets the application decide who may use SSO, apart from who may receive a code', function () {
    app()->instance(LoginHooks::class, new class extends DefaultLoginHooks implements SsoHooks
    {
        public function canReceiveCode(Authenticatable $user): bool
        {
            return false;
        }

        public function canSignInWithSso(Authenticatable $user): bool
        {
            return $user->name === 'Budi';
        }
    });

    returnFromSso($this, startSso($this))->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
});

it('still asks for the second factor', function () {
    app()->instance(LoginHooks::class, new class extends DefaultLoginHooks
    {
        public function requiresSecondFactor(Authenticatable $user): bool
        {
            return true;
        }
    });

    returnFromSso($this, startSso($this))->assertRedirect('/two-factor')->assertSessionHas('login.id', $this->user->id);

    $this->assertGuest();
});

it('asks before ending another session, and signs in only after that', function () {
    app()->instance(LoginHooks::class, new class extends DefaultLoginHooks
    {
        public function sessionConflict(Authenticatable $user): ?array
        {
            return ['ip' => '10.0.0.1', 'device' => 'Laptop', 'location' => null, 'last_activity' => null];
        }
    });

    returnFromSso($this, startSso($this))->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login')->assertJsonPath('ssoConflict.device', 'Laptop');

    $this->post('/login/sso/continue')->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

it('cannot be taken over without having come back from the provider first', function () {
    $this->post('/login/sso/continue')->assertSessionHasErrors('email');

    $this->assertGuest();
});

function ssoAdmin(bool $allowed = true): TestUser
{
    config(['lir-kit.register_gate' => false, 'lir-kit.sso' => []]);
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'sso-admin@contoh.co.id']);

    if ($allowed) {
        Gate::define('lir-kit.manage', fn ($user) => $user->is($admin));
    }

    return $admin;
}

function ssoForm(array $override = []): array
{
    return $override + [
        'enabled' => true, 'label' => 'Contoh', 'issuer' => ISSUER.'/', 'client_id' => 'aplikasi', 'client_secret' => 'sangat-rahasia',
        'scopes' => 'openid email profile', 'allowed_domains' => 'Contoh.co.id, @lain.id', 'auto_create' => false, 'require_verified_email' => true,
    ];
}

it('keeps the SSO settings closed without the ability', function () {
    $user = ssoAdmin(false);

    $this->actingAs($user)->getJson('/lir-kit/sso')->assertForbidden();
    $this->actingAs($user)->putJson('/lir-kit/sso', ssoForm())->assertForbidden();
    $this->actingAs($user)->postJson('/lir-kit/sso/test', ['issuer' => ISSUER])->assertForbidden();
});

it('stores the client secret encrypted, never sends it back, and keeps it when left empty', function () {
    $admin = ssoAdmin();

    $response = $this->actingAs($admin)->putJson('/lir-kit/sso', ssoForm())->assertOk()
        ->assertJsonPath('has_secret', true)->assertJsonPath('issuer', ISSUER)->assertJsonPath('allowed_domains', ['contoh.co.id', 'lain.id']);
    $this->actingAs($admin)->putJson('/lir-kit/sso', ssoForm(['client_secret' => '', 'label' => 'Baru']))->assertOk();

    $stored = Setting::query()->whereKey('sso')->value('value');
    expect($response->getContent())->not->toContain('sangat-rahasia')
        ->and(json_encode($stored))->not->toContain('sangat-rahasia')
        ->and(app(SsoSettings::class)->secret())->toBe('sangat-rahasia')
        ->and(json_encode(AuditLog::query()->where('action', 'ubah_sso')->get()))->not->toContain('sangat-rahasia');
});

it('refuses settings that would not work or would not be safe', function (array $override, string $field) {
    $this->actingAs(ssoAdmin())->putJson('/lir-kit/sso', ssoForm($override))->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(Setting::query()->whereKey('sso')->exists())->toBeFalse();
})->with([
    'plain http' => [['issuer' => 'http://sso.contoh.co.id'], 'issuer'],
    'another scheme' => [['issuer' => 'file:///etc/passwd'], 'issuer'],
    'no issuer' => [['issuer' => ''], 'issuer'],
    'no client id' => [['client_id' => ''], 'client_id'],
    'no secret' => [['client_secret' => ''], 'client_secret'],
    'scope without openid' => [['scopes' => 'email'], 'scopes'],
    'open sign-up for everyone' => [['auto_create' => true, 'allowed_domains' => ''], 'allowed_domains'],
]);

it('reads the settings from .env until they are saved on the screen', function () {
    $admin = ssoAdmin();
    config(['lir-kit.sso' => ['enabled' => 'true', 'issuer' => ISSUER, 'client_id' => 'dari-env', 'client_secret' => 'env-rahasia']]);

    $this->actingAs($admin)->getJson('/lir-kit/sso')->assertOk()->assertJsonPath('client_id', 'dari-env')->assertJsonPath('saved', false)->assertJsonPath('require_verified_email', true);
    $this->actingAs($admin)->putJson('/lir-kit/sso', ssoForm(['client_secret' => '', 'client_id' => 'dari-layar']))->assertOk()->assertJsonPath('saved', true);

    expect(app(SsoSettings::class)->all()['client_id'])->toBe('dari-layar')->and(app(SsoSettings::class)->secret())->toBe('env-rahasia');
});

it('tests the connection to the provider', function () {
    fakeProvider();

    $this->actingAs(ssoAdmin())->postJson('/lir-kit/sso/test', ['issuer' => ISSUER])->assertOk()->assertJsonPath('ok', true);
});

/** SSO sebagai satu-satunya jalan masuk, dengan kata sandi dan kode email sebenarnya sama-sama terbuka. */
function ssoOnly(bool $ready = true): void
{
    config([
        'lir-kit.login.mode' => 'both',
        'lir-kit.sso' => ['only' => true] + ($ready ? [] : ['client_secret' => '']) + config('lir-kit.sso'),
    ]);
}

it('closes the password and the emailed code for everyone while SSO is the one way in', function () {
    $this->user->forceFill(['password' => Hash::make('sandi-benar')])->save();
    ssoOnly();

    // Form kata sandi aplikasi, di balik penjaga kit sesuai README.
    Route::post('/login', fn () => LirKit::attemptLogin((string) request('email'), (string) request('password')) ? 'masuk' : 'ditolak')
        ->middleware(['web', 'lir.password-allowed']);

    $this->get('/login')->assertJsonPath('ssoLogin.only', true);
    $this->post('/login', ['email' => $this->user->email, 'password' => 'sandi-benar'])
        ->assertSessionHasErrors(['email' => __('Masuk hanya bisa lewat :name.', ['name' => 'Contoh'])]);
    $this->post('/login/otp/send', ['email' => $this->user->email])
        ->assertSessionHasErrors(['email' => __('Masuk hanya bisa lewat :name.', ['name' => 'Contoh'])]);
    $this->assertGuest();

    expect(LirKit::attemptLogin($this->user->email, 'sandi-benar'))->toBeNull()
        ->and(LoginCode::query()->count())->toBe(0);

    returnFromSso($this, startSso($this))->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

it('keeps the other ways in open while SSO is not ready, so nobody is locked out', function () {
    $this->user->forceFill(['password' => Hash::make('sandi-benar')])->save();
    ssoOnly(ready: false);

    expect(app(LoginMethod::class)->ssoOnly())->toBeFalse()
        ->and(LirKit::attemptLogin($this->user->email, 'sandi-benar')?->is($this->user))->toBeTrue();
    $this->get('/login')->assertJsonPath('ssoLogin', null);
});

it('lets only someone who already signs in through SSO make it the one way in', function () {
    $admin = ssoAdmin();

    $this->actingAs($admin)->putJson('/lir-kit/sso', ssoForm(['only' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors('only');
    SsoIdentity::query()->create(['user_id' => (string) $admin->id, 'issuer' => ISSUER, 'subject' => 'admin-1', 'identity_hash' => SsoIdentity::hashFor(ISSUER, 'admin-1')]);
    $this->putJson('/lir-kit/sso', ssoForm(['enabled' => false, 'only' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors('only');

    expect(Setting::query()->whereKey('sso')->exists())->toBeFalse();

    $this->putJson('/lir-kit/sso', ssoForm(['only' => true]))->assertOk()->assertJsonPath('only', true);
    // Layar yang belum mengenal tombol ini membiarkannya.
    $this->putJson('/lir-kit/sso', ssoForm(['client_secret' => '']))->assertOk()->assertJsonPath('only', true);
    $this->getJson('/lir-kit/login-method')->assertOk()->assertJsonPath('sso_only', true);
});

it('opens the other ways in again from the terminal when the provider fails', function () {
    ssoOnly();

    $this->artisan('lir-kit:sso-only', ['state' => 'off'])->assertSuccessful();

    expect(app(SsoSettings::class)->all())->toMatchArray(['only' => false, 'client_id' => 'aplikasi'])
        ->and(app(SsoSettings::class)->secret())->toBe('rahasia')
        ->and(app(LoginMethod::class)->passwordAllowed())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'ubah_sso')->count())->toBe(1);

    $this->artisan('lir-kit:sso-only', ['state' => 'on'])->assertSuccessful();
    expect(app(LoginMethod::class)->ssoOnly())->toBeTrue();
});

it('refuses to make SSO the one way in from the terminal before it is ready', function () {
    ssoOnly(ready: false);
    app(SsoSettings::class)->setOnly(false);

    $this->artisan('lir-kit:sso-only', ['state' => 'on'])->assertFailed();
    $this->artisan('lir-kit:sso-only', ['state' => 'nanti'])->assertFailed();

    expect(app(SsoSettings::class)->all()['only'])->toBeFalse();
});

it('invites people to sign in through SSO, without a link to set a password', function () {
    Notification::fake();
    ssoOnly();

    app(UserInvitation::class)->send($this->user);

    Notification::assertSentTo($this->user, UserInvitationNotification::class, function (UserInvitationNotification $notification) {
        $body = $notification->toMail($this->user)->viewData['body'];

        return str_contains($body, __('Buka :url lalu pilih "Masuk dengan :name". Tidak perlu kata sandi.', ['url' => route('login'), 'name' => 'Contoh']));
    });
});
