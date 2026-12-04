<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Concerns\BelongsToTenant;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(fn () => TestCase::$tenants = true);
afterAll(fn () => TestCase::$tenants = false);

class TenantInvoice extends Model
{
    use BelongsToTenant;

    protected $table = 'invoices';

    protected $guarded = [];

    public $timestamps = false;
}

function person(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
}

function company(string $name, array $members): Tenant
{
    $company = Tenant::query()->create(['name' => $name]);

    foreach ($members as [$user, $level]) {
        app(Tenancy::class)->add($company, $user->id, $level);
    }

    return $company;
}

beforeEach(function () {
    Gate::define('lir-kit.manage', fn ($user) => $user->email === 'platform@contoh.co.id');
    $this->platform = person('Platform');
    $this->owner = person('Owner');
    $this->admin = person('Admin');
    $this->member = person('Member');
    $this->stranger = person('Stranger');
    $this->alpha = company('Alpha', [[$this->owner, 'owner'], [$this->admin, 'admin'], [$this->member, 'member']]);
    $this->beta = company('Beta', [[$this->stranger, 'owner']]);
});

it('lists only your own companies, and all of them to whoever manages the application', function () {
    expect($this->actingAs($this->member)->getJson('/lir-kit/tenants')->assertOk()->json('data.*.name'))->toBe(['Alpha'])
        ->and($this->actingAs($this->platform)->getJson('/lir-kit/tenants')->json('data.*.name'))->toBe(['Alpha', 'Beta']);
});

it('does not reveal a company you are not part of', function () {
    $this->actingAs($this->owner)->getJson("/lir-kit/tenants/{$this->beta->ulid}/members")->assertNotFound();
    $this->actingAs($this->owner)->postJson('/lir-kit/tenants/switch', ['tenant' => $this->beta->ulid])->assertNotFound();
    $this->actingAs($this->owner)->deleteJson("/lir-kit/tenants/{$this->beta->ulid}")->assertNotFound();
});

it('lets only owners and admins manage members', function () {
    $this->actingAs($this->member)->getJson("/lir-kit/tenants/{$this->alpha->ulid}/members")->assertForbidden();
    $this->actingAs($this->member)->postJson("/lir-kit/tenants/{$this->alpha->ulid}/members", ['email' => 'x@contoh.co.id', 'level' => 'member'])->assertForbidden();

    expect($this->actingAs($this->admin)->getJson("/lir-kit/tenants/{$this->alpha->ulid}/members")->assertOk()->json('data'))->toHaveCount(3);
});

it('keeps ownership to owners', function () {
    $url = "/lir-kit/tenants/{$this->alpha->ulid}/members";

    $this->actingAs($this->admin)->putJson("{$url}/{$this->member->id}", ['level' => 'owner'])->assertForbidden();
    $this->actingAs($this->admin)->putJson("{$url}/{$this->owner->id}", ['level' => 'member'])->assertForbidden();
    $this->actingAs($this->admin)->deleteJson("{$url}/{$this->owner->id}")->assertForbidden();
});

it('never leaves a company without an owner', function () {
    $url = "/lir-kit/tenants/{$this->alpha->ulid}/members/{$this->owner->id}";

    $this->actingAs($this->owner)->putJson($url, ['level' => 'admin'])->assertUnprocessable();
    $this->actingAs($this->owner)->deleteJson($url)->assertUnprocessable();
});

it('adds an existing account without changing it, and invites a new one', function () {
    Notification::fake();
    $url = "/lir-kit/tenants/{$this->alpha->ulid}/members";

    $this->actingAs($this->admin)->postJson($url, ['email' => 'stranger@contoh.co.id', 'name' => 'Nama Lain', 'level' => 'member'])->assertCreated();
    $this->actingAs($this->admin)->postJson($url, ['email' => 'baru@contoh.co.id', 'name' => 'Baru', 'level' => 'member'])->assertCreated();

    expect($this->stranger->refresh()->name)->toBe('Stranger')
        ->and(TestUser::query()->where('email', 'baru@contoh.co.id')->exists())->toBeTrue()
        ->and(app(Tenancy::class)->members()->where('tenant_id', $this->alpha->id)->count())->toBe(5);
});

it('lets a person leave a company on their own', function () {
    $this->actingAs($this->member)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}/members/{$this->member->id}")->assertOk();

    expect(app(Tenancy::class)->of($this->member))->toBeEmpty();
});

it('lets ordinary users create a company only when allowed', function () {
    $this->actingAs($this->member)->postJson('/lir-kit/tenants', ['name' => 'Gamma'])->assertForbidden();

    config(['lir-kit.tenants.allow_create' => true]);
    $this->actingAs($this->member)->postJson('/lir-kit/tenants', ['name' => 'Gamma'])->assertCreated();

    expect(app(Tenancy::class)->of($this->member)->firstWhere('name', 'Gamma')->level)->toBe('owner');
});

it('lets only an owner switch a company off', function () {
    $url = "/lir-kit/tenants/{$this->alpha->ulid}";

    $this->actingAs($this->admin)->putJson($url, ['name' => 'Alpha', 'is_active' => false])->assertForbidden();
    $this->actingAs($this->owner)->putJson($url, ['name' => 'Alpha', 'is_active' => false])->assertOk();

    expect(app(Tenancy::class)->of($this->member))->toBeEmpty();
    $this->actingAs($this->admin)->getJson("{$url}/members")->assertForbidden();
});

it('keeps the application data of each company apart', function () {
    Schema::create('invoices', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('tenant_id');
        $table->string('number');
    });

    LirKit::actingAsTenant($this->alpha->id, fn () => TenantInvoice::query()->create(['number' => 'A-1']));
    LirKit::actingAsTenant($this->beta->id, fn () => TenantInvoice::query()->create(['number' => 'B-1']));

    $this->actingAs($this->member);
    expect(TenantInvoice::query()->pluck('number')->all())->toBe(['A-1']);

    $this->actingAs($this->stranger);
    expect(TenantInvoice::query()->pluck('number')->all())->toBe(['B-1']);

    $this->actingAs($this->platform);
    expect(TenantInvoice::query()->count())->toBe(0)
        ->and(fn () => TenantInvoice::query()->create(['number' => 'X']))->toThrow(LogicException::class);
});

it('follows the company chosen in the session and gives it its abilities', function () {
    app(Tenancy::class)->add($this->beta, $this->owner->id, 'member');
    $this->actingAs($this->owner);

    expect(LirKit::tenantId())->toBe($this->alpha->id)
        ->and(Gate::allows('lir-kit.tenant.owner'))->toBeTrue();

    $this->postJson('/lir-kit/tenants/switch', ['tenant' => $this->beta->ulid])->assertOk();
    request()->setLaravelSession(app('session.store'));

    expect(LirKit::tenancy($this->owner)['current'])->toBe($this->beta->ulid)
        ->and(Gate::allows('lir-kit.tenant.owner'))->toBeFalse()
        ->and(LirKit::features())->toHaveKey('tenants');
});
