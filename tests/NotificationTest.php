<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Lir\Kit\LirKit;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\UserNotice;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\Notifier;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Tests\TestCase;
use Lir\Kit\Tests\TestUser;

beforeAll(fn () => TestCase::$tenants = true);
afterAll(fn () => TestCase::$tenants = false);

function noticeUser(string $name): TestUser
{
    return TestUser::query()->create(['name' => $name, 'email' => strtolower($name).'@contoh.co.id']);
}

function titlesOf(TestUser $user): array
{
    return UserNotice::query()->where('user_id', (string) $user->id)->orderBy('id')->pluck('title')->all();
}

beforeEach(function () {
    Gate::define('lir-kit.manage', fn ($user) => false);
    $this->super = noticeUser('Super');
    $this->owner = noticeUser('Owner');
    $this->member = noticeUser('Member');
    app(Access::class)->syncRoles($this->super->id, [app(Access::class)->superadminRole()->getKey()]);
    $this->alpha = Tenant::query()->create(['name' => 'Alpha']);
    app(Tenancy::class)->add($this->alpha, $this->owner->id, 'owner');
    app(Tenancy::class)->add($this->alpha, $this->member->id, 'member');
});

it('shows people their own notices only, in their language, and marks them read', function () {
    LirKit::notify($this->owner->id, 'Halo :name', 'Berlaku sampai :end_date.', '/tagihan', ['name' => 'Owner', 'end_date' => '2030-03-04']);
    app()->setLocale('en');

    $notice = $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertOk()
        ->assertJsonPath('unread', 1)->assertJsonPath('data.0.title', 'Halo Owner')->assertJsonPath('data.0.url', '/tagihan')->json('data.0');
    expect($notice['message'])->toBe('Berlaku sampai 4 March 2030.');

    $this->actingAs($this->member)->getJson('/lir-kit/notifications')->assertJsonPath('unread', 0);
    $this->actingAs($this->member)->postJson("/lir-kit/notifications/read/{$notice['id']}")->assertOk();
    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertJsonPath('unread', 1);

    $this->actingAs($this->owner)->postJson('/lir-kit/notifications/read')->assertOk();
    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertJsonPath('unread', 0)->assertJsonPath('data.0.read', true);
});

it('keeps only safe addresses', function (string $url, ?string $kept) {
    app(Notifier::class)->send($this->owner->id, 'Halo', url: $url);

    expect(UserNotice::query()->sole()->url)->toBe($kept);
})->with([
    ['/tagihan', '/tagihan'],
    ['https://contoh.co.id/a', 'https://contoh.co.id/a'],
    ['javascript:alert(1)', null],
    ['//jahat.example', null],
    ['/\\jahat.example', null],
]);

it('tells the superadmin about a request and the requester about the decision', function () {
    $this->alpha->update(['subscription_expires_at' => now()->addDay()]);
    $id = $this->actingAs($this->owner)->postJson('/lir-kit/subscription', ['months' => 12])->assertCreated()->json('renewals.0.id');

    expect(titlesOf($this->super))->toBe(['Pengajuan perpanjangan baru']);

    $this->actingAs($this->super)->postJson("/lir-kit/subscription-renewals/{$id}", ['approve' => false, 'note' => 'Bukti tidak terbaca'])->assertOk();

    expect(titlesOf($this->owner))->toBe(['Perpanjangan ditolak'])->and(titlesOf($this->member))->toBe([]);
    app()->setLocale('id');
    $this->actingAs($this->owner)->getJson('/lir-kit/notifications')->assertJsonPath('data.0.message', 'Pengajuan perpanjangan Alpha ditolak: Bukti tidak terbaca');
});

it('tells a member when their level changes or they are taken out', function () {
    Notification::fake();
    $id = (string) $this->member->id;

    $this->actingAs($this->owner)->putJson("/lir-kit/tenants/{$this->alpha->ulid}/members/{$id}", ['level' => 'admin'])->assertOk();
    $this->actingAs($this->owner)->deleteJson("/lir-kit/tenants/{$this->alpha->ulid}/members/{$id}")->assertOk();

    expect(titlesOf($this->member))->toBe(['Tingkat Anda diubah', 'Dikeluarkan dari perusahaan']);
});

it('reminds owners once for each step of a subscription running out', function () {
    $this->alpha->update(['subscription_expires_at' => now()->addDays(6)]);

    $this->artisan('lir-kit:notify')->assertSuccessful();
    $this->artisan('lir-kit:notify')->assertSuccessful();

    expect(titlesOf($this->owner))->toBe(['Langganan segera habis'])->and(titlesOf($this->member))->toBe([]);

    $this->travel(8)->days();
    $this->artisan('lir-kit:notify')->assertSuccessful();

    expect(titlesOf($this->owner))->toBe(['Langganan segera habis', 'Langganan dalam masa tenggang']);
});
