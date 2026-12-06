<?php

use Illuminate\Support\Facades\Gate;
use Lir\Kit\LirKit;
use Lir\Kit\Models\AuditLog;
use Lir\Kit\Tests\TestUser;

function authPageAdmin(bool $allowed = true): TestUser
{
    config(['lir-kit.register_gate' => false]);
    $user = TestUser::query()->create(['name' => 'Pengelola', 'email' => 'pengelola@contoh.co.id']);

    if ($allowed) {
        Gate::define('lir-kit.manage', fn ($u) => $u->is($user));
    }

    return $user;
}

it('keeps the sign-in page text closed without the design ability', function () {
    $user = authPageAdmin(false);

    $this->actingAs($user)->getJson('/lir-kit/auth-page')->assertForbidden();
    $this->actingAs($user)->putJson('/lir-kit/auth-page', ['headline' => 'Halo'])->assertForbidden();
    auth()->logout();
    $this->putJson('/lir-kit/auth-page', ['headline' => 'Halo'])->assertUnauthorized();
});

it('saves the words of the sign-in panel and shares them with every page, the sign-in ones too', function () {
    $this->actingAs(authPageAdmin())->putJson('/lir-kit/auth-page', [
        'headline' => '  Satu aplikasi untuk semua cabang ',
        'tagline' => 'Masuk sekali, kerja di mana saja.',
        'points' => [['icon' => 'Truck', 'text' => 'Pengiriman terpantau'], ['icon' => null, 'text' => 'Laporan harian']],
        'footer' => '',
    ])->assertOk()->assertJsonPath('headline', 'Satu aplikasi untuk semua cabang')->assertJsonPath('footer', null);

    auth()->logout();

    expect(LirKit::site()['auth'])->toBe([
        'headline' => 'Satu aplikasi untuk semua cabang',
        'tagline' => 'Masuk sekali, kerja di mana saja.',
        'points' => [['icon' => 'Truck', 'text' => 'Pengiriman terpantau'], ['icon' => null, 'text' => 'Laporan harian']],
        'footer' => null,
    ])->and(AuditLog::query()->where('action', 'ubah_halaman_masuk')->count())->toBe(1);
});

it('refuses text that would not fit the panel', function (array $values, string $field) {
    $this->actingAs(authPageAdmin())->putJson('/lir-kit/auth-page', $values)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(LirKit::site()['auth']['headline'])->toBeNull();
})->with([
    'a long headline' => [['headline' => str_repeat('a', 121)], 'headline'],
    'an icon the kit does not have' => [['points' => [['icon' => 'Bom', 'text' => 'Isi']]], 'points.0.icon'],
    'a point without words' => [['points' => [['icon' => 'Truck', 'text' => '']]], 'points.0.text'],
    'too many points' => [['points' => array_fill(0, 6, ['icon' => null, 'text' => 'Isi'])], 'points'],
]);
