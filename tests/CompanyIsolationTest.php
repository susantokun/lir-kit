<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Lir\Kit\LirKit;
use Lir\Kit\Models\MenuSetting;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\TenantInvitation;
use Lir\Kit\Notifications\TenantInvitationNotification;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Services\MailSettings;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\Tenancy;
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

function account(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
}

function firm(string $name, array $members = []): Tenant
{
    $company = Tenant::query()->create(['name' => $name]);

    foreach ($members as [$user, $level]) {
        app(Tenancy::class)->add($company, $user->id, $level);
    }

    return $company;
}

/** Masuk dan bekerja di perusahaan yang diberikan. */
function inside(TestCase $test, TestUser $user, Tenant $company): TestCase
{
    return $test->actingAs($user)->withSession([Tenancy::SESSION => $company->id]);
}

/** Peran milik satu perusahaan, dicari tanpa masuk ke perusahaan itu. */
function roleOf(Tenant $company, string $key): Role
{
    return Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $company->id)->where('key', $key)->sole();
}

/** Admin perusahaan default: status saja tidak memberi hak, jadi diberi peran pengelola di sana. */
function mainAdmin(TestUser $user): void
{
    $main = app(Tenancy::class)->main();
    app(Tenancy::class)->add($main, $user->id, 'admin');

    app(Tenancy::class)->actingAs($main->id, function () use ($user) {
        $role = Role::query()->create(['key' => 'pengelola', 'name' => 'Pengelola']);
        app(Access::class)->syncPermissions($role, ['lir-kit.manage', 'lir-kit.users', 'lir-kit.menu', 'lir-kit.audit', 'lir-kit.mail', 'lir-kit.design']);
        app(Access::class)->syncRoles($user->id, [$role->id]);
    });
}

beforeEach(function () {
    $this->root = account('Root');
    app(Access::class)->syncRoles($this->root->id, [app(Access::class)->superadminRole()->id]);

    $this->boss = account('Boss');
    $this->staff = account('Staff');
    $this->rival = account('Rival');
    $this->both = account('Both');

    $this->main = app(Tenancy::class)->main();
    $this->alpha = firm('Alpha', [[$this->boss, 'admin'], [$this->staff, 'member'], [$this->both, 'member']]);
    $this->beta = firm('Beta', [[$this->rival, 'admin'], [$this->both, 'member']]);
});

it('shows a company only its own members', function () {
    $response = inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/users')->assertOk();

    expect($response->json('data.*.name'))->toBe(['Boss', 'Both', 'Staff'])
        ->and($response->json('stats.total'))->toBe(3)
        ->and($response->json('company'))->toBe('Alpha');
});

it('answers "not found" for someone of another company, whatever is asked of them', function (string $method, string $path) {
    inside($this, $this->boss, $this->alpha)
        ->json($method, str_replace('{id}', (string) $this->rival->id, $path), ['name' => 'X', 'email' => 'x@contoh.co.id', 'password' => 'rahasia-sekali-123'])
        ->assertNotFound();
})->with([
    ['PUT', '/lir-kit/users/{id}'],
    ['DELETE', '/lir-kit/users/{id}'],
    ['POST', '/lir-kit/users/{id}/invite'],
    ['POST', '/lir-kit/users/{id}/reset-password'],
    ['GET', '/lir-kit/users/{id}/login-history'],
]);

it('lets the owners and admins of a company run it, and gives members nothing', function () {
    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/users')->assertOk();
    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/roles')->assertOk();
    inside($this, $this->staff, $this->alpha)->getJson('/lir-kit/users')->assertForbidden();
});

it('does not carry what someone may do from one company into another', function () {
    app(Tenancy::class)->setLevel($this->alpha, $this->both->id, 'admin');

    inside($this, $this->both, $this->alpha)->getJson('/lir-kit/users')->assertOk();
    inside($this, $this->both, $this->beta)->getJson('/lir-kit/users')->assertForbidden();
});

it('keeps what every company shares for the superadmin', function (string $method, string $path) {
    inside($this, $this->boss, $this->alpha)->json($method, $path)->assertForbidden();
})->with([
    ['GET', '/lir-kit/login-method'],
    ['PUT', '/lir-kit/login-method'],
    ['GET', '/lir-kit/login-code-email'],
    ['PUT', '/lir-kit/sso'],
    ['PUT', '/lir-kit/auth-page'],
    ['GET', '/lir-kit/license'],
    ['POST', '/lir-kit/license/activate'],
    ['PUT', '/lir-kit/session-policy'],
    ['GET', '/lir-kit/health'],
    ['GET', '/lir-kit/monitor'],
    ['DELETE', '/lir-kit/monitor/failed'],
    ['POST', '/lir-kit/audit-log/verify'],
]);

it('keeps the identity of the application on the pages, and a colour of its own for each company', function () {
    Storage::fake('local');
    config(['lir-kit.disk' => 'local']);

    inside($this, $this->root, $this->main)->post('/lir-kit/site', ['name' => 'Aplikasiku', 'logo' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertOk();
    inside($this, $this->root, $this->main)->post('/lir-kit/site', ['name' => 'Aplikasiku', 'favicon' => UploadedFile::fake()->image('f.png')], ['Accept' => 'application/json'])->assertOk();
    inside($this, $this->root, $this->main)->putJson('/lir-kit/design', ['color' => '#111111', 'auth_layout' => 'centered'])->assertOk();

    // Sampai menyimpan sesuatu: tanpa gambar, dan memakai warna aplikasi.
    $identity = "/lir-kit/tenants/{$this->alpha->ulid}";
    inside($this, $this->boss, $this->alpha)->getJson($identity)->assertOk()
        ->assertJsonPath('identity.logo', null)->assertJsonPath('identity.favicon', null);
    // Halaman perusahaan menampilkan nama dan gambar aplikasi.
    $shared = fn () => app(Tenancy::class)->actingAs($this->alpha->id, fn () => LirKit::site());
    expect($shared()['name'])->toBe('Aplikasiku')->and($shared()['favicon'])->toStartWith('/lir-kit/site/favicon')->not->toContain('company=');
    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/design')->assertOk()->assertJsonPath('design.color', '#111111');

    $logo = inside($this, $this->boss, $this->alpha)->post("{$identity}/identity", ['tagline' => 'Cabang pertama', 'logo' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('identity.tagline', 'Cabang pertama')->json('identity.logo');
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/design', ['color' => '#222222', 'auth_layout' => 'split'])->assertOk()
        ->assertJsonPath('design.color', '#222222')->assertJsonPath('design.auth_layout', 'centered');

    // Disimpan sebagai data perusahaan, tanpa mengganti yang ditampilkan halaman.
    expect($logo)->toContain('company='.$this->alpha->ulid)
        ->and($shared()['logo'])->not->toBe($logo)->not->toContain('company=')
        ->and($shared()['tagline'])->toBeNull()
        ->and(app(SiteSettings::class)->presentFor($this->alpha))->toMatchArray(['name' => 'Alpha', 'tagline' => 'Cabang pertama', 'logo' => $logo]);
    $this->get($logo)->assertOk();

    inside($this, $this->rival, $this->beta)->getJson("/lir-kit/tenants/{$this->beta->ulid}")->assertJsonPath('identity.logo', null);
    inside($this, $this->rival, $this->beta)->post("{$identity}/identity", ['tagline' => 'Bukan punyaku'], ['Accept' => 'application/json'])->assertNotFound();
    inside($this, $this->rival, $this->beta)->getJson('/lir-kit/design')->assertJsonPath('design.color', '#111111');
    inside($this, $this->root, $this->main)->getJson('/lir-kit/site')->assertJsonPath('name', 'Aplikasiku');
    inside($this, $this->root, $this->main)->getJson("/lir-kit/tenants/{$this->main->ulid}")
        ->assertJsonPath('identity', null)->assertJsonPath('identity_from_site', true);
    inside($this, $this->root, $this->main)->postJson("/lir-kit/tenants/{$this->main->ulid}/identity", ['tagline' => 'X'])->assertNotFound();

    auth()->logout();
    app(Tenancy::class)->forgetScope();

    expect(LirKit::site()['name'])->toBe('Aplikasiku')
        ->and(app(DesignSettings::class)->mailAccent($this->alpha))->toBe('#222222')
        ->and(app(DesignSettings::class)->mailAccent())->toBe('#111111');
});

it('shows the favicon of the company in use, or the application\'s when it has none', function () {
    Storage::fake('local');
    config(['lir-kit.disk' => 'local']);

    inside($this, $this->root, $this->main)->post('/lir-kit/site', ['favicon' => UploadedFile::fake()->image('f.png')], ['Accept' => 'application/json'])->assertOk();
    inside($this, $this->boss, $this->alpha)->post("/lir-kit/tenants/{$this->alpha->ulid}/identity", ['favicon' => UploadedFile::fake()->image('g.png')], ['Accept' => 'application/json'])->assertOk();

    $favicon = fn (Tenant $company) => app(Tenancy::class)->actingAs($company->id, fn () => LirKit::site()['favicon']);
    $application = app(SiteSettings::class)->pictureUrl('favicon');

    expect($favicon($this->alpha))->toBe(app(SiteSettings::class)->pictureUrl('favicon', $this->alpha))->toContain('company=')
        ->and($favicon($this->beta))->toBe($application)
        ->and($favicon($this->main))->toBe($application);
});

it('lets an owner move a company to another address, but not the main one', function () {
    $url = "/lir-kit/tenants/{$this->alpha->ulid}";
    app(Tenancy::class)->setLevel($this->alpha, $this->boss->id, 'admin');
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Alpha', 'slug' => 'alpha-baru'])->assertForbidden();
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Alpha', 'slug' => $this->alpha->slug])->assertOk();

    app(Tenancy::class)->setLevel($this->alpha, $this->boss->id, 'owner');
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Alpha', 'slug' => $this->beta->slug])->assertJsonValidationErrors('slug');
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Alpha', 'slug' => ' Alpha-Baru '])->assertOk()
        ->assertJsonPath('company.slug', 'alpha-baru');

    inside($this, $this->root, $this->main)->putJson("/lir-kit/tenants/{$this->main->ulid}", ['name' => 'MAIN', 'slug' => 'utama'])
        ->assertJsonValidationErrors('slug');
});

it('lets an admin of the default company run the application\'s sign-in, identity and license', function (string $method, string $path) {
    mainAdmin($this->boss);

    inside($this, $this->boss, $this->main)->json($method, $path)->assertSuccessful();
})->with([
    ['GET', '/lir-kit/site'],
    ['GET', '/lir-kit/login-method'],
    ['GET', '/lir-kit/login-code-email'],
    ['GET', '/lir-kit/sso'],
    ['GET', '/lir-kit/auth-page'],
    ['GET', '/lir-kit/session-policy'],
    ['GET', '/lir-kit/license'],
]);

it('keeps the readiness checks and the audit log check for the superadmin, also in the default company', function (string $method, string $path) {
    mainAdmin($this->boss);

    inside($this, $this->boss, $this->main)->json($method, $path)->assertForbidden();
})->with([
    ['GET', '/lir-kit/health'],
    ['GET', '/lir-kit/monitor'],
    ['DELETE', '/lir-kit/monitor/failed'],
    ['POST', '/lir-kit/audit-log/verify'],
]);

it('tells an admin of the default company why the readiness checks are refused', function () {
    app()->setLocale('id');
    mainAdmin($this->boss);

    inside($this, $this->boss, $this->main)->getJson('/lir-kit/health')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Anda tidak punya akses untuk ini.']);
});

it('keeps the default company\'s change of the site in its own audit log', function () {
    mainAdmin($this->boss);

    inside($this, $this->boss, $this->main)->postJson('/lir-kit/site', ['name' => 'PT Pelanggan'])->assertOk();

    inside($this, $this->root, $this->main)->getJson('/lir-kit/site')->assertJsonPath('name', 'PT Pelanggan');
    expect(inside($this, $this->boss, $this->main)->getJson('/lir-kit/audit-log')->json('meta.total'))->toBeGreaterThan(0);
});

it('lets an admin of the default company change the look of the application', function () {
    mainAdmin($this->boss);

    inside($this, $this->boss, $this->main)->putJson('/lir-kit/design', ['color' => '#111111'])->assertOk()->assertJsonPath('company', null);

    // Perusahaan tanpa tampilan sendiri mengikutinya, dan perubahannya tercatat di log perusahaan default.
    inside($this, $this->rival, $this->beta)->getJson('/lir-kit/design')->assertJsonPath('design.color', '#111111');
    expect(json_encode(inside($this, $this->boss, $this->main)->getJson('/lir-kit/audit-log')->assertOk()->json('data')))->toContain('ubah_desain');
});

it('leaves the identity of a company to its owners and admins', function () {
    inside($this, $this->staff, $this->alpha)->postJson("/lir-kit/tenants/{$this->alpha->ulid}/identity", ['tagline' => 'X'])->assertForbidden();
    inside($this, $this->staff, $this->alpha)->putJson('/lir-kit/design', ['color' => '#333333'])->assertForbidden();
});

it('opens the company worked in last at the next sign-in', function () {
    inside($this, $this->both, $this->alpha)->postJson('/lir-kit/tenants/switch', ['tenant' => $this->beta->ulid])->assertOk();

    session()->flush();
    app(Tenancy::class)->forgetScope();

    expect(app(Tenancy::class)->current($this->both)?->id)->toBe($this->beta->id);
});

it('gives a new company its roles as soon as it is made', function () {
    inside($this, $this->root, $this->main)->postJson('/lir-kit/tenants', ['name' => 'Gamma'])->assertCreated();

    $company = Tenant::query()->where('name', 'Gamma')->sole();

    expect(Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $company->id)->orderBy('key')->pluck('key')->all())->toBe(['admin', 'anggota']);
});

it('does not start a company off with the sender of the application', function () {
    config(['mail.from.address' => 'sistem@aplikasi.test', 'mail.from.name' => 'Aplikasi']);

    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/mail-settings')->assertOk()
        ->assertJsonPath('from_address', '')->assertJsonPath('from_name', 'Alpha')->assertJsonPath('company', 'Alpha');
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', ['enabled' => false, 'port' => 587, 'encryption' => 'tls', 'from_address' => '', 'from_name' => 'Alpha'])->assertOk();
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', ['enabled' => true, 'host' => '203.0.114.10', 'port' => 587, 'encryption' => 'tls', 'from_address' => '', 'from_name' => 'Alpha'])
        ->assertJsonValidationErrors('from_address');
});

it('opens the shared screens to the superadmin', function () {
    inside($this, $this->root, $this->main)->getJson('/lir-kit/login-method')->assertOk();
    inside($this, $this->root, $this->alpha)->getJson('/lir-kit/session-policy')->assertOk();
});

it('never lets a company hand out the superadmin role, even to itself', function () {
    $superadmin = app(Access::class)->superadminRole();

    $roles = inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/users')->json('roles.*.key');
    expect($roles)->not->toContain('superadmin');

    inside($this, $this->boss, $this->alpha)
        ->putJson("/lir-kit/users/{$this->boss->id}", ['name' => 'Boss', 'email' => 'boss@contoh.co.id', 'roles' => [$superadmin->id]])
        ->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->putJson("/lir-kit/roles/{$superadmin->id}", ['name' => 'X'])->assertNotFound();

    expect(DB::table('lir_role_user')->where('user_id', (string) $this->boss->id)->where('role_id', $superadmin->id)->exists())->toBeFalse();
});

it('gives each company roles of its own', function () {
    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/roles', ['name' => 'Kasir', 'permissions' => []])->assertCreated();
    $kasir = roleOf($this->alpha, 'kasir');

    expect(inside($this, $this->rival, $this->beta)->getJson('/lir-kit/roles')->json('roles.*.key'))->toBe(['admin', 'anggota']);

    inside($this, $this->rival, $this->beta)->putJson("/lir-kit/roles/{$kasir->id}", ['name' => 'Dibajak'])->assertNotFound();
    inside($this, $this->rival, $this->beta)->deleteJson("/lir-kit/roles/{$kasir->id}")->assertNotFound();
    inside($this, $this->rival, $this->beta)
        ->putJson("/lir-kit/users/{$this->rival->id}", ['name' => 'Rival', 'email' => 'rival@contoh.co.id', 'roles' => [$kasir->id]])
        ->assertUnprocessable();
});

it('applies a role only in the company it belongs to', function () {
    config(['lir-kit.users_ability' => 'lir-kit.users']);
    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/roles');
    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/roles', ['name' => 'Pengelola', 'permissions' => ['lir-kit.users']])->assertCreated();
    DB::table('lir_role_user')->insert(['role_id' => roleOf($this->alpha, 'pengelola')->id, 'user_id' => (string) $this->both->id]);

    inside($this, $this->both, $this->alpha)->getJson('/lir-kit/users')->assertOk();
    inside($this, $this->both, $this->beta)->getJson('/lir-kit/users')->assertForbidden();
});

it('takes a member\'s roles away with the membership', function () {
    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/roles');
    $role = roleOf($this->alpha, 'admin');
    DB::table('lir_role_user')->insert(['role_id' => $role->id, 'user_id' => (string) $this->staff->id]);

    inside($this, $this->boss, $this->alpha)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}/members/{$this->staff->id}")->assertOk();

    expect(DB::table('lir_role_user')->where('user_id', (string) $this->staff->id)->where('role_id', $role->id)->exists())->toBeFalse();
});

it('invites an address that already has an account instead of adding it', function () {
    Notification::fake();

    inside($this, $this->boss, $this->alpha)
        ->postJson('/lir-kit/users', ['name' => 'Siapa Saja', 'email' => 'Rival@contoh.co.id'])
        ->assertStatus(202)->assertJson(['invited' => true]);

    expect(app(Tenancy::class)->levelOf($this->rival->id, $this->alpha))->toBeNull()
        ->and($this->rival->fresh()->name)->toBe('Rival')
        ->and(TenantInvitation::query()->where('tenant_id', $this->alpha->id)->value('email'))->toBe('rival@contoh.co.id');
    Notification::assertSentOnDemand(TenantInvitationNotification::class);
});

it('puts a new account straight into the company in use', function () {
    Notification::fake();

    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/users', ['name' => 'Baru', 'email' => 'baru@contoh.co.id'])->assertCreated();
    $user = TestUser::query()->where('email', 'baru@contoh.co.id')->sole();

    expect(app(Tenancy::class)->levelOf($user->id, $this->alpha))->toBe('member')
        ->and(app(Tenancy::class)->countOf($user->id))->toBe(1);
});

it('leaves the account of someone who also works elsewhere alone', function () {
    $url = "/lir-kit/users/{$this->both->id}";

    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Diganti', 'email' => 'both@contoh.co.id', 'roles' => []])->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Both', 'email' => 'curi@contoh.co.id', 'roles' => []])->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Both', 'email' => 'both@contoh.co.id', 'status' => 'inactive'])->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->postJson("{$url}/reset-password", ['password' => 'rahasia-sekali-123'])->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->postJson("{$url}/invite")->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->getJson("{$url}/login-history")->assertForbidden();

    expect($this->both->fresh()->only(['name', 'email', 'status', 'password']))
        ->toBe(['name' => 'Both', 'email' => 'both@contoh.co.id', 'status' => 'active', 'password' => null]);
});

it('still sets the roles of someone who also works elsewhere', function () {
    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/roles');
    $role = roleOf($this->alpha, 'anggota');

    inside($this, $this->boss, $this->alpha)
        ->putJson("/lir-kit/users/{$this->both->id}", ['name' => 'Both', 'email' => 'both@contoh.co.id', 'roles' => [$role->id]])
        ->assertOk()->assertJsonPath('data.managed', false)->assertJsonPath('data.roles.0.key', 'anggota');
});

it('only takes a shared account out of the company, and deletes one that is its alone', function () {
    inside($this, $this->boss, $this->alpha)->deleteJson("/lir-kit/users/{$this->both->id}")->assertOk()->assertJson(['detached' => true]);
    inside($this, $this->boss, $this->alpha)->deleteJson("/lir-kit/users/{$this->staff->id}")->assertOk()->assertJsonMissing(['detached' => true]);

    expect(TestUser::query()->find($this->both->id))->not->toBeNull()
        ->and(app(Tenancy::class)->levelOf($this->both->id, $this->beta))->toBe('member')
        ->and(app(Tenancy::class)->levelOf($this->both->id, $this->alpha))->toBeNull()
        ->and(TestUser::query()->find($this->staff->id))->toBeNull();
});

it('keeps an admin from touching the owner', function () {
    $owner = account('Owner');
    app(Tenancy::class)->add($this->alpha, $owner->id, 'owner');
    $url = "/lir-kit/users/{$owner->id}";

    inside($this, $this->boss, $this->alpha)->deleteJson($url)->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->postJson("{$url}/reset-password", ['password' => 'rahasia-sekali-123'])->assertUnprocessable();
    inside($this, $this->boss, $this->alpha)->putJson($url, ['name' => 'Owner', 'email' => 'lain@contoh.co.id'])->assertUnprocessable();

    expect($owner->fresh()->email)->toBe('owner@contoh.co.id');
});

it('does not let a role with user access take over an admin', function () {
    config(['lir-kit.users_ability' => 'lir-kit.users']);
    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/roles', ['name' => 'Pengelola', 'permissions' => ['lir-kit.users']]);
    DB::table('lir_role_user')->insert(['role_id' => roleOf($this->alpha, 'pengelola')->id, 'user_id' => (string) $this->staff->id]);

    inside($this, $this->staff, $this->alpha)->postJson("/lir-kit/users/{$this->boss->id}/reset-password", ['password' => 'rahasia-sekali-123'])->assertUnprocessable();
    inside($this, $this->staff, $this->alpha)->deleteJson("/lir-kit/users/{$this->boss->id}")->assertUnprocessable();
});

it('arranges the menu for one company only', function () {
    inside($this, $this->boss, $this->alpha)
        ->putJson('/lir-kit/menu', ['items' => [['key' => '/dashboard', 'title' => 'Beranda Alpha', 'is_visible' => true]]])->assertOk();

    expect(inside($this, $this->rival, $this->beta)->getJson('/lir-kit/menu')->json('items'))->toBe([])
        ->and(MenuSetting::withoutGlobalScopes()->pluck('tenant_id')->all())->toBe([(string) $this->alpha->id]);
});

it('lets a company read only its own audit log', function () {
    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/roles', ['name' => 'Rahasia Alpha'])->assertCreated();
    inside($this, $this->rival, $this->beta)->postJson('/lir-kit/roles', ['name' => 'Rahasia Beta'])->assertCreated();

    $seen = inside($this, $this->rival, $this->beta)->getJson('/lir-kit/audit-log')->assertOk();

    expect($seen->json('data'))->toHaveCount(1)
        ->and(json_encode($seen->json()))->not->toContain('Rahasia Alpha')->not->toContain('boss@contoh.co.id')
        ->and($seen->json('can_verify'))->toBeFalse()
        ->and(inside($this, $this->root, $this->main)->getJson('/lir-kit/audit-log')->json('meta.total'))->toBe(2)
        ->and(inside($this, $this->root, $this->main)->postJson('/lir-kit/audit-log/verify')->json('valid'))->toBeTrue();
});

it('keeps a company\'s mail server to itself and off private networks', function () {
    $form = ['enabled' => true, 'host' => '203.0.114.10', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'halo@alpha.test', 'from_name' => 'Alpha'];

    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', ['host' => '127.0.0.1'] + $form)->assertJsonValidationErrors('host');
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', ['host' => '10.0.0.5'] + $form)->assertJsonValidationErrors('host');
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', ['port' => 3306] + $form)->assertJsonValidationErrors('port');
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', $form)->assertOk();

    expect(inside($this, $this->rival, $this->beta)->getJson('/lir-kit/mail-settings')->json('host'))->toBe('')
        ->and(inside($this, $this->root, $this->main)->getJson('/lir-kit/mail-settings')->json('host'))->toBe('')
        ->and(DB::table('lir_settings')->where('key', 'mail')->exists())->toBeFalse();
});

it('uses a company\'s mail server on its own pages only', function () {
    Route::middleware(['web', 'auth', 'lir.tenant'])->get('{company}/halaman', fn () => config('mail.from.address'));
    Route::middleware(['web', 'auth'])->get('di-luar', fn () => config('mail.from.address'));
    inside($this, $this->boss, $this->alpha)->putJson('/lir-kit/mail-settings', ['enabled' => true, 'host' => '203.0.114.10', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'halo@alpha.test', 'from_name' => 'Alpha'])->assertOk();
    config(['mail.from.address' => 'aplikasi@contoh.co.id', 'lir-kit.applied_mail' => null]);

    expect(inside($this, $this->boss, $this->alpha)->get('di-luar')->getContent())->toBe('aplikasi@contoh.co.id')
        ->and(inside($this, $this->boss, $this->alpha)->get('alpha/halaman')->getContent())->toBe('halo@alpha.test');
});

it('lets an admin of the default company set up the application\'s sender email', function () {
    mainAdmin($this->boss);

    inside($this, $this->boss, $this->main)
        ->putJson('/lir-kit/mail-settings', ['enabled' => true, 'host' => 'smtp.contoh.co.id', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'aplikasi@contoh.co.id', 'from_name' => 'Aplikasi'])
        ->assertOk()->assertJsonPath('company', null);

    expect(inside($this, $this->root, $this->main)->getJson('/lir-kit/mail-settings')->json('host'))->toBe('smtp.contoh.co.id');
});

it('never copies an invitation link to the CC addresses', function () {
    app(MailSettings::class)->save(['enabled' => true, 'host' => '203.0.114.10', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'a@contoh.co.id', 'from_name' => 'A', 'cc' => 'arsip@contoh.co.id']);
    config(['mail.default' => 'array']);

    inside($this, $this->boss, $this->alpha)->postJson("/lir-kit/tenants/{$this->alpha->ulid}/invitations", ['email' => 'tamu@contoh.co.id', 'level' => 'member'])->assertCreated();

    expect(app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getCc())->toBe([]);
});

it('hands what existed before to the default company, and nothing to the others', function () {
    config(['lir-kit.users_ability' => 'lir-kit.users']);
    $legacy = Role::query()->create(['key' => 'keuangan', 'name' => 'Keuangan']);
    app(Access::class)->syncPermissions($legacy, ['lir-kit.users']);
    $old = account('Lama');
    DB::table('lir_role_user')->insert(['role_id' => $legacy->id, 'user_id' => (string) $old->id]);
    MenuSetting::query()->create(['key' => '/dashboard', 'title' => 'Lama', 'is_visible' => true]);
    DB::table('lir_roles')->where('tenant_id', (string) $this->main->id)->delete();
    app()->forgetScopedInstances();

    app(Tenancy::class)->add($this->main, $old->id, 'member');
    $fresh = firm('Gamma');
    app(Tenancy::class)->provision($fresh);

    expect(DB::table('lir_role_user')->where('user_id', (string) $old->id)->pluck('role_id')->all())->toBe([roleOf($this->main, 'keuangan')->id])
        ->and(roleOf($this->main, 'keuangan')->permissions->pluck('permission')->all())->toBe(['lir-kit.users'])
        ->and(roleOf($fresh, 'keuangan')->permissions->pluck('permission')->all())->toBe(['lir-kit.users'])
        ->and(MenuSetting::withoutGlobalScopes()->value('tenant_id'))->toBe((string) $this->main->id);
});

it('removes what belongs to a deleted company, and nothing else', function () {
    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/roles', ['name' => 'Kasir'])->assertCreated();
    inside($this, $this->rival, $this->beta)->postJson('/lir-kit/roles', ['name' => 'Kurir'])->assertCreated();

    inside($this, $this->root, $this->main)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}")->assertOk();

    expect(Role::withoutGlobalScope('tenant')->where('tenant_id', (string) $this->alpha->id)->exists())->toBeFalse()
        ->and(roleOf($this->beta, 'kurir')->name)->toBe('Kurir')
        ->and(app(Access::class)->superadminRole()->exists)->toBeTrue()
        ->and(TestUser::query()->find($this->boss->id))->not->toBeNull();
});

it('records what the superadmin does elsewhere outside the company it is looking at', function () {
    inside($this, $this->root, $this->alpha)->postJson('/lir-kit/tenants', ['name' => 'Delta'])->assertCreated();
    inside($this, $this->root, $this->alpha)->deleteJson("/lir-kit/tenants/{$this->beta->ulid}")->assertOk();
    inside($this, $this->root, $this->alpha)->putJson('/lir-kit/session-policy', ['single_session' => true])->assertOk();

    expect(inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/audit-log')->json('data'))->toBe([])
        ->and(inside($this, $this->root, $this->main)->getJson('/lir-kit/audit-log')->json('meta.total'))->toBe(3);
});

it('lists accounts that existed before companies in the default one', function () {
    $old = account('Terdahulu');
    DB::table('lir_roles')->where('tenant_id', (string) $this->main->id)->delete();
    app()->forgetScopedInstances();

    expect(inside($this, $this->root, $this->main)->getJson('/lir-kit/users')->json('data.*.name'))->toContain('Terdahulu')
        ->and(app(Tenancy::class)->levelOf($old->id, $this->main))->toBe('member')
        ->and(app(Tenancy::class)->levelOf($this->rival->id, $this->main))->toBeNull();
});

it('lets nothing be written in a company whose subscription has ended', function (string $method, string $path) {
    $this->alpha->update(['subscription_expires_at' => now()->subMonth()]);

    inside($this, $this->boss, $this->alpha)->json($method, str_replace(['{id}', '{company}'], [(string) $this->staff->id, $this->alpha->ulid], $path))
        ->assertForbidden()->assertJsonPath('message', __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.'));
})->with([
    ['POST', '/lir-kit/users'],
    ['PUT', '/lir-kit/users/{id}'],
    ['POST', '/lir-kit/users/{id}/invite'],
    ['POST', '/lir-kit/users/{id}/reset-password'],
    ['POST', '/lir-kit/roles'],
    ['PUT', '/lir-kit/menu'],
    ['DELETE', '/lir-kit/menu'],
    ['PUT', '/lir-kit/mail-settings'],
    ['POST', '/lir-kit/tenants/{company}/identity'],
    ['PUT', '/lir-kit/design'],
    ['PUT', '/lir-kit/tenants/{company}'],
    ['POST', '/lir-kit/tenants/{company}/invitations'],
    ['PUT', '/lir-kit/tenants/{company}/members/{id}'],
]);

it('still reads, removes people and asks for a renewal once the subscription has ended', function () {
    $this->alpha->update(['subscription_expires_at' => now()->subMonth()]);

    inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/users')->assertOk();
    inside($this, $this->boss, $this->alpha)->postJson('/lir-kit/subscription', ['months' => 1])->assertCreated();
    inside($this, $this->boss, $this->alpha)->deleteJson("/lir-kit/users/{$this->staff->id}")->assertOk();
    inside($this, $this->boss, $this->alpha)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}/members/{$this->both->id}")->assertOk();
});

it('lets the superadmin write in an expired company', function () {
    $this->alpha->update(['subscription_expires_at' => now()->subMonth()]);

    inside($this, $this->root, $this->alpha)->postJson('/lir-kit/roles', ['name' => 'Penagih'])->assertCreated();
});

it('adds nobody through an invitation to an expired company', function () {
    $guest = account('Tamu');
    TenantInvitation::query()->create(['tenant_id' => $this->alpha->id, 'email' => $guest->email, 'level' => 'member', 'token_hash' => hash('sha256', 'rahasia'), 'expires_at' => now()->addDay()]);
    $this->alpha->update(['subscription_expires_at' => now()->subMonth()]);

    $this->actingAs($guest)->post(route('lir-kit.invitation.accept', 'rahasia'))->assertForbidden();

    expect(app(Tenancy::class)->levelOf($guest->id, $this->alpha))->toBeNull();
});

it('keeps one set of users and roles when isolation is switched off', function () {
    config(['lir-kit.tenants.isolate' => false]);
    app(Access::class)->syncRoles($this->boss->id, [app(Access::class)->superadminRole()->id]);

    expect(inside($this, $this->boss, $this->alpha)->getJson('/lir-kit/users')->json('meta.total'))->toBe(5)
        ->and(app(Tenancy::class)->scopeId())->toBeString()
        ->and(MenuSetting::tenantId())->toBe('0');
});

it('serves the starter pages under the company and sends the old addresses there', function () {
    $this->app->register(InertiaServiceProvider::class);
    $this->withoutVite();
    Route::middleware('web')->group(fn () => require __DIR__.'/../stubs/starter/routes/lir-kit-pages.php');
    config(['inertia.testing.ensure_pages_exist' => false, 'inertia.root_view' => 'lir-kit::invitation']);

    inside($this, $this->boss, $this->alpha)->get('access/users?page=2')->assertRedirect('/alpha/access/users?page=2');
    inside($this, $this->boss, $this->alpha)->get('settings/companies/alpha')->assertRedirect('/alpha/settings/companies/alpha');
    inside($this, $this->boss, $this->alpha)->get('beta/access/users')->assertForbidden();
});

it('gives a company role from the terminal in the default company unless another is named', function () {
    app(Tenancy::class)->provision($this->main);

    $this->artisan('lir-kit:grant', ['email' => 'boss@contoh.co.id', 'role' => 'admin'])->assertSuccessful();
    $this->artisan('lir-kit:grant', ['email' => 'staff@contoh.co.id', 'role' => 'anggota', '--company' => 'alpha'])->assertSuccessful();

    $held = fn (TestUser $user) => DB::table('lir_role_user')->where('user_id', (string) $user->id)->pluck('role_id')->all();

    // Peran Admin Alpha didapat Boss saat dijadikan admin Alpha; perintah itu menambah peran Admin perusahaan default.
    expect($held($this->boss))->toEqualCanonicalizing([roleOf($this->alpha, 'admin')->id, roleOf($this->main, 'admin')->id])
        ->and($held($this->staff))->toBe([roleOf($this->alpha, 'anggota')->id]);
});
