<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\Webhook;
use Lir\Kit\Models\WebhookDelivery;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\Webhooks;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(function () {
    TestCase::$tenants = true;
    TestCase::$gate = true;
});
afterAll(function () {
    TestCase::$tenants = false;
    TestCase::$gate = false;
});
/** Peran di perusahaan itu yang memegang hak ini: hak integrasi hanya datang lewat peran, juga bagi pemilik perusahaan. */
function webhookRole(Tenant $company, TestUser $user, array $permissions): void
{
    app(Tenancy::class)->actingAs($company->id, function () use ($user, $permissions) {
        $access = app(Access::class);
        $role = Role::query()->create(['key' => 'integrasi-'.$user->id, 'name' => 'Integrasi '.$user->id]);
        $access->syncPermissions($role, $permissions);
        // Ditambahkan ke peran yang sudah ada (mis. Admin yang didapat pemilik perusahaan).
        $access->syncRoles($user->id, [...$access->rolesOf($user->id)->pluck('id')->all(), $role->id]);
    });
    app(Tenancy::class)->forgetScope();
    app(Access::class)->forget();
}


/** Alamat publik ditulis sebagai angka, jadi tidak ada yang dicari; Http::fake yang menjawabnya. */
const HOOK = 'https://93.184.215.14/hook';

function hookPerson(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
}

/** Layar milik orang ini, bekerja di perusahaan ini. */
function worksIn(TestCase $test, TestUser $user, Tenant $company): TestCase
{
    app('auth')->forgetGuards();
    app(Tenancy::class)->forgetScope();
    app(Access::class)->forget();

    return $test->actingAs($user)->withSession([Tenancy::SESSION => $company->id]);
}

/** @return array{0: string, 1: string} id dan secret webhook */
function hook(TestCase $test, array $events = ['invoice.paid']): array
{
    $response = worksIn($test, $test->owner, $test->alpha)
        ->postJson('/lir-kit/webhooks', ['url' => HOOK, 'events' => $events])
        ->assertCreated();

    return [$response->json('data.id'), $response->json('secret')];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Gate::define('lir-kit.manage', fn () => false);
    config([
        'lir-kit.api_ability' => 'lir-kit.api',
        'lir-kit.users_ability' => 'lir-kit.users',
        'lir-kit.webhooks.events' => ['invoice.paid' => 'Tagihan lunas'],
        'queue.default' => 'sync',
    ]);
    $this->owner = hookPerson('Owner');
    $this->outsider = hookPerson('Outsider');
    $this->alpha = Tenant::query()->create(['name' => 'Alpha']);
    $this->beta = Tenant::query()->create(['name' => 'Beta']);
    app(Tenancy::class)->add($this->alpha, $this->owner->id, 'owner');
    app(Tenancy::class)->add($this->beta, $this->outsider->id, 'owner');
    webhookRole($this->alpha, $this->owner, ['lir-kit.webhooks']);
    webhookRole($this->beta, $this->outsider, ['lir-kit.webhooks']);
});

it('refuses an address that is not public https', function (string $url) {
    worksIn($this, $this->owner, $this->alpha)
        ->postJson('/lir-kit/webhooks', ['url' => $url, 'events' => ['invoice.paid']])
        ->assertJsonValidationErrors('url');

    expect(Webhook::query()->count())->toBe(0);
})->with([
    'plain http' => 'http://93.184.215.14/hook',
    'this machine' => 'https://127.0.0.1/hook',
    'private network' => 'https://10.0.0.5/hook',
    'cloud metadata' => 'https://169.254.169.254/latest',
    'shared range' => 'https://100.64.0.1/hook',
    'name of this machine' => 'https://localhost/hook',
    'password in it' => 'https://a:b@93.184.215.14/hook',
    'not a web address' => 'javascript:alert(1)',
]);

it('keeps the secret encrypted, out of the list, and readable on request', function () {
    [$id, $secret] = hook($this);

    expect($secret)->toStartWith('whsec_')
        ->and(Webhook::query()->sole()->getRawOriginal('secret'))->not->toContain($secret)
        ->and($this->getJson('/lir-kit/webhooks')->assertOk()->getContent())->not->toContain($secret);

    $this->getJson("/lir-kit/webhooks/{$id}")->assertOk()->assertJsonPath('secret', $secret);
});

it('sends an event of the application, signed with the secret', function () {
    Http::fake([HOOK => Http::response('', 200)]);
    [, $secret] = hook($this);

    LirKit::webhook('invoice.paid', ['number' => 'INV-1'], $this->alpha->id);
    $this->app->terminate();

    Http::assertSent(function (Request $request) use ($secret) {
        preg_match('/t=(\d+),v1=(\w+)/', $request->header('X-Lir-Signature')[0], $signature);

        return $request->url() === HOOK
            && $request['event'] === 'invoice.paid'
            && $request['data'] === ['number' => 'INV-1']
            && hash_equals(hash_hmac('sha256', "{$signature[1]}.{$request->body()}", $secret), $signature[2]);
    });
    expect(WebhookDelivery::query()->sole()->status)->toBe(WebhookDelivery::DELIVERED);
});

/** Name server yang mula-mula menjawab alamat publik lalu mesin ini, seperti DNS rebinding. */
function rebindingNameServer(): void
{
    app()->instance(Webhooks::class, new class extends Webhooks
    {
        private int $answers = 0;

        protected function lookup(string $host): array
        {
            return ++$this->answers === 1 ? ['93.184.215.14'] : ['127.0.0.1'];
        }
    });
}

it('calls the address it checked, also when the name answers differently a moment later', function () {
    rebindingNameServer();
    $pinned = null;
    Http::fake(function (Request $request, array $options) use (&$pinned) {
        $pinned = $options['curl'][CURLOPT_RESOLVE] ?? null;

        return Http::response('', 200);
    });
    Webhook::query()->create(['tenant_id' => $this->alpha->id, 'url' => 'https://hook.contoh.test/masuk', 'secret' => Webhooks::secret(), 'events' => ['invoice.paid'], 'is_active' => true]);

    LirKit::webhook('invoice.paid', ['number' => 'INV-1'], $this->alpha->id);
    $this->app->terminate();

    expect($pinned)->toBe(['hook.contoh.test:443:93.184.215.14'])
        ->and(WebhookDelivery::query()->sole()->status)->toBe(WebhookDelivery::DELIVERED);
});

it('tells only the webhooks of that company that listen to the event', function (string $event, string $company) {
    Http::fake([HOOK => Http::response('', 200)]);
    hook($this);

    LirKit::webhook($event, [], $this->{$company}->id);
    $this->app->terminate();

    Http::assertNothingSent();
})->with([
    'another company' => ['invoice.paid', 'beta'],
    'another event' => ['user.created', 'alpha'],
]);

it('says when a person is added on the Pengguna screen', function () {
    Http::fake([HOOK => Http::response('', 200)]);
    hook($this, ['user.created']);

    worksIn($this, $this->owner, $this->alpha)
        ->postJson('/lir-kit/users', ['name' => 'Baru', 'email' => 'baru@contoh.co.id', 'send_invitation' => false])
        ->assertCreated();

    Http::assertSent(fn (Request $request) => $request['event'] === 'user.created' && $request['data']['email'] === 'baru@contoh.co.id');
});

it('records a call that was refused without keeping the answer', function () {
    Http::fake([HOOK => Http::response('rahasia di jawaban', 500)]);
    [$id] = hook($this);

    $this->postJson("/lir-kit/webhooks/{$id}/test")->assertOk()->assertJsonPath('ok', false);

    $response = $this->getJson("/lir-kit/webhooks/{$id}/deliveries")->assertOk();
    $response->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.response_code', 500);
    expect($response->getContent())->not->toContain('rahasia di jawaban');
});

it('stays quiet while a webhook is switched off', function () {
    Http::fake([HOOK => Http::response('', 200)]);
    [$id] = hook($this);
    $this->putJson("/lir-kit/webhooks/{$id}", ['url' => HOOK, 'events' => ['invoice.paid'], 'is_active' => false])->assertOk();

    LirKit::webhook('invoice.paid', [], $this->alpha->id);
    $this->app->terminate();

    Http::assertNothingSent();
});

it('signs with a new secret after it is made again', function () {
    [$id, $old] = hook($this);

    $new = $this->postJson("/lir-kit/webhooks/{$id}/secret")->assertOk()->json('secret');

    expect($new)->not->toBe($old)->and(Webhook::query()->sole()->secret)->toBe($new);
});

it('hides the webhooks of one company from another', function () {
    [$id] = hook($this);

    worksIn($this, $this->outsider, $this->beta);

    $this->getJson('/lir-kit/webhooks')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/lir-kit/webhooks/{$id}")->assertNotFound();
    $this->postJson("/lir-kit/webhooks/{$id}/test")->assertNotFound();
    $this->deleteJson("/lir-kit/webhooks/{$id}")->assertNotFound();
    expect(Webhook::query()->count())->toBe(1);
});
