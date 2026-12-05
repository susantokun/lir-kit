<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Lir\Kit\LirKit;
use Lir\Kit\Models\ApiToken;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(function () {
    TestCase::$tenants = true;
    TestCase::$gate = true;
    TestCase::$api = true;
});
afterAll(function () {
    TestCase::$tenants = false;
    TestCase::$gate = false;
    TestCase::$api = false;
});

function apiPerson(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
}

/** A token made on the screen by someone working in Alpha. */
function issueToken(TestCase $test, TestUser $user, array $abilities, array $extra = []): string
{
    $test->actingAs($user)->withSession([Tenancy::SESSION => $test->alpha->id]);
    app(Tenancy::class)->forgetScope();
    $plain = $test->postJson('/lir-kit/api-tokens', ['name' => 'Integrasi', 'abilities' => $abilities] + $extra)
        ->assertCreated()
        ->json('token');
    app('auth')->forgetGuards();
    app(Tenancy::class)->forgetScope();
    app(Access::class)->forget();

    return $plain;
}

function callApi(TestCase $test, ?string $token, string $url = '/lir-api/v1/me')
{
    app('auth')->forgetGuards();

    return $test->getJson($url, $token === null ? [] : ['Authorization' => "Bearer {$token}"]);
}

beforeEach(function () {
    Gate::define('lir-kit.manage', fn () => false);
    config([
        'lir-kit.api_ability' => 'lir-kit.api',
        'lir-kit.users_ability' => 'lir-kit.users',
        'lir-kit.permissions' => ['Penjualan' => ['sales.view' => 'Lihat penjualan']],
    ]);
    $this->owner = apiPerson('Owner');
    $this->member = apiPerson('Member');
    $this->outsider = apiPerson('Outsider');
    $this->alpha = Tenant::query()->create(['name' => 'Alpha']);
    $this->beta = Tenant::query()->create(['name' => 'Beta']);
    app(Tenancy::class)->add($this->alpha, $this->owner->id, 'owner');
    app(Tenancy::class)->add($this->alpha, $this->member->id, 'member');
    app(Tenancy::class)->add($this->beta, $this->outsider->id, 'owner');
});

it('never keeps the token readable in the database or puts it in the list', function () {
    $plain = issueToken($this, $this->owner, []);
    $stored = ApiToken::query()->sole()->getAttributes();

    expect($plain)->toStartWith('lir_')
        ->and($stored['token_hash'])->toBe(hash('sha256', $plain))
        ->and($stored['token'])->not->toContain($plain);

    $list = $this->actingAs($this->owner)->withSession([Tenancy::SESSION => $this->alpha->id])
        ->getJson('/lir-kit/api-tokens')
        ->assertOk();

    expect($list->getContent())->not->toContain($plain);
});

it('refuses a call without a token that is good', function (?string $token) {
    issueToken($this, $this->owner, []);

    callApi($this, $token)->assertUnauthorized();
})->with(['none' => null, 'made up' => 'lir_'.str_repeat('a', 48), 'not a kit token' => 'abc']);

it('answers a good token with its company', function () {
    $token = issueToken($this, $this->owner, []);

    callApi($this, $token)->assertOk()->assertJsonPath('company.slug', 'alpha');

    expect(ApiToken::query()->sole()->last_used_at)->not->toBeNull();
});

it('stops working once it no longer should', function (string $what) {
    $token = issueToken($this, $this->owner, [], ['expires_in_days' => 1]);

    match ($what) {
        'expired' => $this->travel(2)->days(),
        'revoked' => ApiToken::query()->delete(),
        'maker inactive' => $this->owner->update(['status' => 'inactive']),
        'maker removed' => app(Tenancy::class)->remove($this->alpha, $this->owner->id),
        'company off' => $this->alpha->update(['is_active' => false]),
    };

    callApi($this, $token)->assertUnauthorized();
})->with(['expired', 'revoked', 'maker inactive', 'maker removed', 'company off']);

it('lists only the people of the company of the token', function () {
    $token = issueToken($this, $this->owner, ['lir-kit.users']);

    $response = callApi($this, $token, '/lir-api/v1/users')->assertOk();

    expect($response->json('data.*.name'))->toBe(['Owner', 'Member']);
});

it('keeps a token to the abilities chosen for it', function () {
    $token = issueToken($this, $this->owner, []);

    callApi($this, $token, '/lir-api/v1/users')->assertForbidden();
});

it('never lets a token do more than its maker still may', function () {
    $token = issueToken($this, $this->owner, ['lir-kit.users']);
    app(Tenancy::class)->add($this->alpha, $this->owner->id, 'member');

    callApi($this, $token, '/lir-api/v1/users')->assertForbidden();
});

it('guards the routes an application adds, inside the company of the token', function () {
    Route::middleware('lir.api:sales.view')->get('api/penjualan', fn () => ['company' => LirKit::tenantId()]);
    app(Tenancy::class)->actingAs($this->alpha->id, function () {
        $role = Role::query()->create(['key' => 'sales', 'name' => 'Sales']);
        app(Access::class)->syncPermissions($role, ['sales.view']);
        app(Access::class)->syncRoles($this->owner->id, [$role->id]);
    });
    app(Access::class)->forget();
    $token = issueToken($this, $this->owner, ['sales.view']);

    callApi($this, $token, '/api/penjualan')->assertOk()->assertJsonPath('company', $this->alpha->id);
});

it('offers only the permissions some API address asks for', function () {
    asInAlpha($this, $this->owner)->getJson('/lir-kit/api-tokens')->assertOk()->assertJsonPath('abilities.*.key', ['lir-kit.users']);
    $this->postJson('/lir-kit/api-tokens', ['name' => 'X', 'abilities' => ['lir-kit.menu']])->assertJsonValidationErrors('abilities.0');
});

it('also offers what a route of the application asks for, or what config names', function (string $how) {
    config(['lir-kit.menu_ability' => 'lir-kit.menu']);

    match ($how) {
        'route' => Route::middleware('lir.api:lir-kit.menu')->get('api/menu', fn () => []),
        'config' => config(['lir-kit.api.abilities' => ['lir-kit.menu']]),
    };

    $keys = asInAlpha($this, $this->owner)->getJson('/lir-kit/api-tokens')->assertOk()->json('abilities.*.key');

    expect($keys)->toContain('lir-kit.users', 'lir-kit.menu')->toHaveCount(2);
})->with(['route', 'config']);

it('does not let anyone put on a token what they do not hold', function () {
    $this->actingAs($this->owner)->withSession([Tenancy::SESSION => $this->alpha->id])
        ->postJson('/lir-kit/api-tokens', ['name' => 'X', 'abilities' => ['sales.view']])
        ->assertJsonValidationErrors('abilities.0');

    expect(ApiToken::query()->count())->toBe(0);
});

it('keeps the token screen from members without the permission', function () {
    $this->actingAs($this->member)->withSession([Tenancy::SESSION => $this->alpha->id])
        ->getJson('/lir-kit/api-tokens')
        ->assertForbidden();
});

it('hides the tokens of one company from another', function () {
    issueToken($this, $this->owner, []);
    $id = ApiToken::query()->sole()->ulid;

    $this->actingAs($this->outsider)->withSession([Tenancy::SESSION => $this->beta->id]);
    app(Tenancy::class)->forgetScope();

    $this->getJson('/lir-kit/api-tokens')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/lir-kit/api-tokens/{$id}")->assertNotFound();
    $this->deleteJson("/lir-kit/api-tokens/{$id}")->assertNotFound();

    expect(ApiToken::query()->count())->toBe(1);
});

/** The screen of this person, working in Alpha. */
function asInAlpha(TestCase $test, TestUser $user): TestCase
{
    app('auth')->forgetGuards();
    app(Tenancy::class)->forgetScope();
    app(Access::class)->forget();

    return $test->actingAs($user)->withSession([Tenancy::SESSION => $test->alpha->id]);
}

it('lets the maker read the token again', function () {
    $plain = issueToken($this, $this->owner, []);
    $id = ApiToken::query()->sole()->ulid;

    asInAlpha($this, $this->owner)->getJson("/lir-kit/api-tokens/{$id}")->assertOk()->assertJsonPath('token', $plain);
});

it('keeps another admin from reading or changing a token, though they may revoke it', function () {
    issueToken($this, $this->owner, []);
    $id = ApiToken::query()->sole()->ulid;
    app(Tenancy::class)->add($this->alpha, $this->member->id, 'admin');

    asInAlpha($this, $this->member)->getJson("/lir-kit/api-tokens/{$id}")->assertForbidden();
    $this->putJson("/lir-kit/api-tokens/{$id}", ['name' => 'X', 'abilities' => []])->assertForbidden();
    $this->postJson("/lir-kit/api-tokens/{$id}/regenerate")->assertForbidden();
    $this->deleteJson("/lir-kit/api-tokens/{$id}")->assertOk();
});

it('changes what an existing token may do and keeps its value', function () {
    $plain = issueToken($this, $this->owner, [], ['expires_in_days' => 30]);
    $token = ApiToken::query()->sole();

    asInAlpha($this, $this->owner)
        ->putJson("/lir-kit/api-tokens/{$token->ulid}", ['name' => 'Gudang', 'abilities' => ['lir-kit.users']])
        ->assertOk()
        ->assertJsonPath('data.name', 'Gudang');

    expect($token->fresh()->expires_at?->toDateString())->toBe($token->expires_at?->toDateString());
    callApi($this, $plain, '/lir-api/v1/users')->assertOk();
});

it('stops the old value once a token is made again', function () {
    $old = issueToken($this, $this->owner, []);
    $id = ApiToken::query()->sole()->ulid;

    $new = asInAlpha($this, $this->owner)->postJson("/lir-kit/api-tokens/{$id}/regenerate")->assertOk()->json('token');

    callApi($this, $old)->assertUnauthorized();
    callApi($this, $new)->assertOk();
});

it('slows a token down after too many calls', function () {
    config(['lir-kit.api.rate_limit' => 2]);
    $token = issueToken($this, $this->owner, []);

    callApi($this, $token)->assertOk();
    callApi($this, $token)->assertOk();

    callApi($this, $token)->assertTooManyRequests()->assertHeader('Retry-After');
});
