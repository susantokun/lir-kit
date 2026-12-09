<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Lir\Kit\Concerns\BelongsToTenant;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\TenantInvitation;
use Lir\Kit\Notifications\TenantInvitationNotification;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\TenantInvitations;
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
    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->id]);

    expect($this->actingAs($this->member)->getJson('/lir-kit/tenants')->assertOk()->json('data.*.name'))->toBe(['Alpha'])
        ->and($this->actingAs($this->platform)->getJson('/lir-kit/tenants')->json('data.*.name'))->toContain('Alpha', 'Beta');
});

it('does not reveal a company you are not part of', function () {
    $this->actingAs($this->owner)->getJson("/lir-kit/tenants/{$this->beta->ulid}/members")->assertNotFound();
    $this->actingAs($this->owner)->postJson('/lir-kit/tenants/switch', ['tenant' => $this->beta->ulid])->assertNotFound();
    $this->actingAs($this->owner)->deleteJson("/lir-kit/tenants/{$this->beta->ulid}")->assertNotFound();
});

it('lets only owners and admins manage members', function () {
    $this->actingAs($this->member)->getJson("/lir-kit/tenants/{$this->alpha->ulid}/members")->assertForbidden();
    $this->actingAs($this->member)->postJson("/lir-kit/tenants/{$this->alpha->ulid}/invitations", ['email' => 'x@contoh.co.id', 'level' => 'member'])->assertForbidden();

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

it('makes nobody a member before they accept, and answers alike for known and unknown addresses', function () {
    Notification::fake();
    $url = "/lir-kit/tenants/{$this->alpha->ulid}/invitations";

    $known = $this->actingAs($this->admin)->postJson($url, ['email' => 'Stranger@contoh.co.id', 'level' => 'member'])->assertCreated();
    $unknown = $this->actingAs($this->admin)->postJson($url, ['email' => 'baru@contoh.co.id', 'level' => 'member'])->assertCreated();

    expect($known->json('members'))->toHaveCount(2)
        ->and($unknown->json('invitations.*.email'))->toBe(['baru@contoh.co.id', 'stranger@contoh.co.id'])
        ->and(json_encode($unknown->json()))->not->toContain('Stranger')
        ->and(TestUser::query()->where('email', 'baru@contoh.co.id')->exists())->toBeFalse();

    Notification::assertSentOnDemandTimes(TenantInvitationNotification::class, 2);
});

function invite(Tenant $company, string $email, string $level = 'member'): string
{
    Notification::fake();
    app(TenantInvitations::class)->send($company, $email, $level);
    $token = '';
    Notification::assertSentOnDemand(TenantInvitationNotification::class, function (TenantInvitationNotification $mail) use (&$token) {
        $token = basename($mail->url);

        return true;
    });

    return $token;
}

it('lets the invited person join with their own account only', function () {
    $token = invite($this->alpha, 'stranger@contoh.co.id');

    $this->get("/invitations/{$token}")->assertOk()->assertSee(__('Masuk'));
    $this->post("/invitations/{$token}")->assertForbidden();
    $this->actingAs($this->member)->post("/invitations/{$token}")->assertForbidden();

    $this->actingAs($this->stranger)->post("/invitations/{$token}")->assertRedirect();

    expect(app(Tenancy::class)->levelOf($this->stranger->id, $this->alpha))->toBe('member')
        ->and(TenantInvitation::query()->count())->toBe(0);
});

it('shows the favicon of the company on its invitation, or the application\'s when it has none', function () {
    Storage::fake('local');
    config(['lir-kit.disk' => 'local']);
    $site = app(SiteSettings::class);
    $site->save([], ['favicon' => UploadedFile::fake()->image('app.png')]);
    $site->save([], ['favicon' => UploadedFile::fake()->image('alpha.png')], [], $this->alpha);

    $this->get('/invitations/'.invite($this->alpha, 'baru@contoh.co.id'))->assertOk()
        ->assertViewHas('favicon', $site->pictureUrl('favicon', $this->alpha));
    $this->get('/invitations/'.invite($this->beta, 'lain@contoh.co.id'))->assertOk()
        ->assertViewHas('favicon', $site->pictureUrl('favicon'));
});

it('shows the invitation with the name and color of the company', function () {
    config(['lir-kit.design.color' => 'green', 'app.name' => 'Aplikasi']);
    $token = invite($this->alpha, 'baru@contoh.co.id');

    $this->get("/invitations/{$token}")->assertOk()
        ->assertSee('Aplikasi')
        ->assertSee($this->alpha->name)
        ->assertSee('--accent: #15803d', false)
        ->assertSee('class="split dots"', false)
        ->assertSee(__('Anggota'))
        ->assertSee('name="password_confirmation"', false);
});

it('loads the invitation as a full page when signing in lands on it', function () {
    $token = invite($this->alpha, 'stranger@contoh.co.id');

    $this->actingAs($this->stranger)->get("/invitations/{$token}", ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url("/invitations/{$token}"));
});

it('makes the account of a new person when they accept', function () {
    $token = invite($this->alpha, 'baru@contoh.co.id', 'admin');

    $this->post("/invitations/{$token}", ['name' => 'Baru', 'password' => 'rahasia-sekali-9', 'password_confirmation' => 'rahasia-sekali-9'])->assertRedirect();

    $user = TestUser::query()->where('email', 'baru@contoh.co.id')->firstOrFail();

    expect(app(Tenancy::class)->levelOf($user->id, $this->alpha))->toBe('admin')
        ->and($user->email_verified_at)->not->toBeNull();

    $this->post("/invitations/{$token}", ['name' => 'Lagi'])->assertRedirect();
    expect(TestUser::query()->where('email', 'baru@contoh.co.id')->count())->toBe(1);
});

it('asks a new person for no password while SSO is the one way in', function () {
    config(['lir-kit.sso' => ['enabled' => true, 'label' => 'Contoh', 'issuer' => 'https://sso.contoh.test', 'client_id' => 'aplikasi', 'client_secret' => 'rahasia', 'only' => true]]);
    $token = invite($this->alpha, 'baru@contoh.co.id');

    $this->get("/invitations/{$token}")->assertOk()
        ->assertDontSee('name="password"', false)
        ->assertSee(__('Tidak perlu kata sandi: setelah akun dibuat, masuk lewat tombol ":name".', ['name' => 'Contoh']));

    $this->post("/invitations/{$token}", ['name' => 'Baru'])
        ->assertRedirect()
        ->assertSessionHas('status', __('Akun dibuat. Silakan masuk lewat :name.', ['name' => 'Contoh']));

    $user = TestUser::query()->where('email', 'baru@contoh.co.id')->firstOrFail();

    expect(app(Tenancy::class)->levelOf($user->id, $this->alpha))->toBe('member');
});

it('refuses an invitation that has expired', function () {
    $token = invite($this->alpha, 'stranger@contoh.co.id');
    $this->travel(8)->days();

    $this->actingAs($this->stranger)->get("/invitations/{$token}")->assertOk()->assertSee(__('Undangan tidak berlaku'));
    $this->actingAs($this->stranger)->post("/invitations/{$token}")->assertRedirect();

    expect(app(Tenancy::class)->levelOf($this->stranger->id, $this->alpha))->toBeNull();
});

it('puts an account without a company in the main one', function () {
    $this->actingAs($this->member)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}/members/{$this->member->id}")->assertOk();

    $companies = app(Tenancy::class)->of($this->member);

    expect($companies->pluck('slug')->all())->toBe(['main'])
        ->and($companies->first()->level)->toBe('member');

    $main = $companies->first();
    $this->actingAs($this->member)->deleteJson("/lir-kit/tenants/{$main->ulid}/members/{$this->member->id}")->assertUnprocessable();
});

it('opens a company at the address the superadmin chose, and refuses one that cannot be used', function () {
    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->getKey()]);
    $this->actingAs($this->platform);

    $this->postJson('/lir-kit/tenants', ['name' => 'Difo Lestari', 'slug' => ' DIFO '])->assertCreated();
    $this->postJson('/lir-kit/tenants', ['name' => 'Tanpa Pilihan', 'slug' => ''])->assertCreated();

    expect(Tenant::query()->where('name', 'Difo Lestari')->value('slug'))->toBe('difo')
        ->and(Tenant::query()->where('name', 'Tanpa Pilihan')->value('slug'))->toBe('tanpa-pilihan');

    foreach (['difo', 'main', 'settings', 'dua kata', '-awal', 'a/b'] as $slug) {
        $this->postJson('/lir-kit/tenants', ['name' => 'Lain', 'slug' => $slug])->assertJsonValidationErrors('slug');
    }

    expect(Tenant::query()->where('name', 'Lain')->exists())->toBeFalse();
});

it('lets only a superadmin open and remove companies, and keeps the main one', function () {
    $this->actingAs($this->owner)->postJson('/lir-kit/tenants', ['name' => 'Gamma'])->assertForbidden();
    $this->actingAs($this->platform)->postJson('/lir-kit/tenants', ['name' => 'Gamma'])->assertForbidden();
    $this->actingAs($this->owner)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}")->assertForbidden();

    app(Access::class)->superadminRole();
    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->getKey()]);

    $this->actingAs($this->platform)->postJson('/lir-kit/tenants', ['name' => 'Gamma Jaya'])->assertCreated();
    expect(Tenant::query()->where('name', 'Gamma Jaya')->value('slug'))->toBe('gamma-jaya');

    $main = app(Tenancy::class)->main();
    $this->actingAs($this->platform)->deleteJson("/lir-kit/tenants/{$main->ulid}")->assertUnprocessable();
    $this->actingAs($this->platform)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}")->assertOk();
});

it('lets only an owner switch a company off', function () {
    $url = "/lir-kit/tenants/{$this->alpha->ulid}";

    $this->actingAs($this->admin)->putJson($url, ['name' => 'Alpha', 'is_active' => false])->assertForbidden();
    $this->actingAs($this->owner)->putJson($url, ['name' => 'Alpha', 'is_active' => false])->assertOk();

    expect(app(Tenancy::class)->of($this->member)->pluck('slug')->all())->not->toContain('alpha');
    $this->actingAs($this->admin)->getJson("{$url}/members")->assertForbidden();
});

it('opens the pages of a company by its address, only to its members', function () {
    Route::middleware(['web', 'auth', 'lir.tenant'])->prefix('{company}')->group(function () {
        Route::get('laporan', fn () => ['tenant' => LirKit::tenantId(), 'url' => URL::route('laporan', [], false)])->name('laporan');
        Route::post('laporan/{id}', fn (string $id) => ['id' => $id]);
    });

    $this->actingAs($this->member)->getJson('/alpha/laporan')->assertOk()->assertExactJson(['tenant' => $this->alpha->id, 'url' => '/alpha/laporan']);
    $this->actingAs($this->member)->getJson('/beta/laporan')->assertForbidden();
    $this->actingAs($this->member)->postJson('/alpha/laporan/7')->assertOk()->assertExactJson(['id' => '7']);
});

it('makes a company read-only once its subscription has ended, after the grace days', function () {
    Route::middleware(['web', 'auth', 'lir.tenant'])->prefix('{company}')->group(function () {
        Route::get('catatan', fn () => 'ok');
        Route::post('catatan', fn () => 'ok');
    });

    $this->alpha->update(['subscription_expires_at' => now()->subDays(2)]);
    $this->actingAs($this->member)->postJson('/alpha/catatan')->assertOk();

    $this->alpha->update(['subscription_expires_at' => now()->subDays(30)]);
    $this->actingAs($this->member)->postJson('/alpha/catatan')->assertForbidden();
    $this->actingAs($this->member)->getJson('/alpha/catatan')->assertOk();
});

it('extends a subscription when the superadmin approves the request', function () {
    $this->alpha->update(['subscription_expires_at' => now()->addDays(10)->endOfDay()]);

    $this->actingAs($this->member)->postJson('/lir-kit/subscription', ['months' => 12])->assertForbidden();
    $id = $this->actingAs($this->owner)->postJson('/lir-kit/subscription', ['months' => 12, 'note' => 'Sudah transfer'])->assertCreated()->json('renewals.0.id');
    $this->actingAs($this->owner)->postJson('/lir-kit/subscription', ['months' => 1])->assertUnprocessable();
    $this->actingAs($this->owner)->postJson("/lir-kit/subscription-renewals/{$id}", ['approve' => true])->assertForbidden();

    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->getKey()]);
    $this->actingAs($this->platform)->postJson("/lir-kit/subscription-renewals/{$id}", ['approve' => true])->assertOk();

    expect($this->alpha->refresh()->subscription_expires_at->toDateString())->toBe(now()->addDays(10)->addMonthsNoOverflow(12)->toDateString());
    $this->actingAs($this->platform)->postJson("/lir-kit/subscription-renewals/{$id}", ['approve' => true])->assertUnprocessable();
});

it('keeps a company within its user limit', function () {
    Notification::fake();
    $this->alpha->update(['max_users' => 3]);

    $this->actingAs($this->admin)->postJson("/lir-kit/tenants/{$this->alpha->ulid}/invitations", ['email' => 'baru@contoh.co.id', 'level' => 'member'])
        ->assertJsonValidationErrors('email');
});

it('unlocks only what the package of the company lists', function () {
    config(['lir-kit.tenants.packages' => ['basic' => ['name' => 'Basic', 'modules' => ['SALES']]]]);
    $this->actingAs($this->member);

    expect(LirKit::companyAllows('HR.payroll'))->toBeTrue();

    $this->alpha->update(['package' => 'basic']);
    app()->forgetScopedInstances();

    expect(LirKit::companyAllows('SALES.invoice'))->toBeTrue()
        ->and(LirKit::companyAllows('HR.payroll'))->toBeFalse();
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

    // Tidak ada yang masuk: tidak ada yang terlihat dan tidak ada yang bisa ditulis.
    auth()->logout();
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

it('starts in the main company until another one is chosen', function () {
    $main = app(Tenancy::class)->main();
    app(Tenancy::class)->add($this->alpha, $this->stranger->id, 'member');
    app(Tenancy::class)->add($main, $this->stranger->id, 'member');

    expect(app(Tenancy::class)->current($this->stranger)->slug)->toBe(Tenant::MAIN);
});

it('shows only the owners and admins on the page of a company, and finds the rest by name or email', function () {
    $url = "/lir-kit/tenants/{$this->alpha->ulid}";
    $detail = $this->actingAs($this->owner)->getJson($url)->assertOk();

    expect(array_column($detail->json('members'), 'level'))->each->toBeIn(['owner', 'admin'])
        ->and($detail->json('company.members_count'))->toBe(3);

    $found = $this->actingAs($this->owner)->getJson("{$url}/members?search=memb")->assertOk()->json('data');

    expect(array_column($found, 'email'))->toBe([$this->member->email]);

    // Pemilik dan admin sudah ada di halaman, dan wildcard hanya sebuah karakter.
    $this->actingAs($this->owner)->getJson("{$url}/members?search=admin")->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->owner)->getJson("{$url}/members?search=%25%25")->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->owner)->getJson("{$url}/members?search=a")->assertUnprocessable();
});

it('leaves a way back to a company that was switched off', function () {
    Illuminate\Support\Facades\Route::middleware(['web', 'auth', 'lir.tenant'])->get('{company}/halaman/{slug}', fn () => 'ok');
    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->id]);
    $this->alpha->update(['is_active' => false]);

    // Superadmin diarahkan ke halaman yang sama dari perusahaan lain, tempat perusahaan itu bisa dinyalakan lagi.
    $to = $this->actingAs($this->platform)->get('alpha/halaman/alpha?tab=1')->assertRedirect()->headers->get('Location');
    expect($to)->toEndWith('/halaman/alpha?tab=1')->not->toContain('/alpha/halaman');

    $this->actingAs($this->member)->get('alpha/halaman/alpha')->assertForbidden()->assertSee(__('Perusahaan ini sedang dinonaktifkan.'));
    $this->actingAs($this->stranger)->get('alpha/halaman/alpha')->assertForbidden()->assertDontSee(__('Perusahaan ini sedang dinonaktifkan.'));
});

it('keeps the company pages from ordinary members, also when the address is typed', function () {
    Illuminate\Support\Facades\Route::middleware(['web', 'auth', 'lir.company-manager'])->group(function () {
        Illuminate\Support\Facades\Route::get('daftar', fn () => 'ok');
        Illuminate\Support\Facades\Route::get('daftar/{slug}', fn () => 'ok');
    });

    $this->actingAs($this->member)->get('daftar')->assertForbidden();
    $this->actingAs($this->member)->get('daftar/alpha')->assertForbidden();
    $this->actingAs($this->admin)->get('daftar')->assertOk();
    $this->actingAs($this->admin)->get('daftar/alpha')->assertOk();
    $this->actingAs($this->admin)->get('daftar/beta')->assertForbidden();

    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->id]);
    $this->actingAs($this->platform)->get('daftar/beta')->assertOk();
});

it('lists the owners and the rest of the row only to whoever runs the company', function () {
    $row = fn ($who) => collect($this->actingAs($who)->getJson('/lir-kit/tenants')->assertOk()->json('data'))->firstWhere('slug', 'alpha');

    expect($row($this->admin))->toHaveKeys(['owners', 'contact_email', 'logo', 'created_at', 'subscription'])
        ->and($row($this->admin)['owners'])->toBe([$this->owner->name])
        ->and($row($this->member))->not->toHaveKeys(['owners', 'contact_email', 'subscription']);
});

it('says until which day the data of a company may still be changed', function () {
    config(['lir-kit.tenants.grace_days' => 7]);
    $this->alpha->update(['subscription_expires_at' => '2030-03-04 23:59:59']);
    $shared = fn () => app(Tenancy::class)->actingAs($this->alpha->id, fn () => Lir\Kit\LirKit::subscription());

    expect($shared()['grace_ends_at'])->toBe('2030-03-11');

    $this->alpha->update(['subscription_expires_at' => null]);
    expect($shared()['grace_ends_at'])->toBeNull();
});

it('keeps a proof of payment private to the superadmin and whoever runs the company', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $this->alpha->update(['subscription_expires_at' => now()->addDay()]);
    app(Access::class)->syncRoles($this->platform->id, [app(Access::class)->superadminRole()->getKey()]);
    $send = fn (string $name) => $this->actingAs($this->owner)->post('/lir-kit/subscription', [
        'months' => 12,
        'proof' => Illuminate\Http\UploadedFile::fake()->create($name, 20),
    ], ['Accept' => 'application/json']);

    $send('bukti.svg')->assertJsonValidationErrors('proof');
    $url = $send('bukti.pdf')->assertCreated()->json('renewals.0.proof.url');

    $page = "/lir-kit/tenants/{$this->alpha->ulid}";
    $this->actingAs($this->owner)->getJson("{$page}/renewals")->assertForbidden();
    $this->actingAs($this->platform)->getJson("{$page}/renewals")->assertJsonPath('data.0.proof.url', $url);
    $this->actingAs($this->member)->get($url)->assertNotFound();
    $this->actingAs($this->stranger)->get($url)->assertNotFound();
    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->actingAs($this->platform)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('searches, filters and pages through the requests of a company', function () {
    foreach (range(1, 12) as $i) {
        Lir\Kit\Models\SubscriptionRenewal::query()->create([
            'tenant_id' => $this->alpha->id,
            'months' => 1,
            'status' => $i > 9 ? 'rejected' : 'approved',
            'note' => $i === 3 ? 'Transfer BCA 100%' : 'Transfer',
        ]);
    }

    $history = fn (string $query) => $this->actingAs($this->owner)->getJson("/lir-kit/subscription/history{$query}")->assertOk();

    $history('')->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 12)->assertJsonPath('meta.last_page', 2);
    $history('?page=2')->assertJsonCount(2, 'data');
    $history('?status=rejected')->assertJsonPath('meta.total', 3);
    $history('?search=bca')->assertJsonPath('meta.total', 1);
    $history('?search=%25')->assertJsonPath('meta.total', 1);
    $this->actingAs($this->member)->getJson('/lir-kit/subscription/history')->assertForbidden();
});
