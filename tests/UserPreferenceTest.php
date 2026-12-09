<?php

use Lir\Kit\LirKit;
use Lir\Kit\Models\UserPreference;
use Lir\Kit\Services\UserPreferences;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    $this->person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

it('keeps the theme and sidebar a person chose', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['appearance' => 'dark'])->assertNoContent();
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['sidebar_open' => false])->assertNoContent();

    expect(LirKit::site()['preferences'])->toBe(['appearance' => 'dark', 'sidebar_open' => false, 'reduce_motion' => null, 'layouts' => []]);
});

it('keeps the choice to reduce animation and lets it go again', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['reduce_motion' => true])->assertNoContent();

    expect(LirKit::site()['preferences']['reduce_motion'])->toBeTrue();

    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['reduce_motion' => false])->assertNoContent();

    expect(LirKit::site()['preferences']['reduce_motion'])->toBeFalse();
});

it('refuses a reduce animation choice that is not a yes or no', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['reduce_motion' => 'kadang'])->assertJsonValidationErrors('reduce_motion');
});

it('refuses a theme it does not know', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['appearance' => 'ungu'])->assertJsonValidationErrors('appearance');
});

it('keeps the card layout of each page and shares it after sign in', function () {
    $dashboard = [['id' => 'trend', 'size' => 'full'], ['id' => 'target', 'hidden' => true], ['id' => 'orders']];

    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => ['key' => 'dashboard', 'items' => $dashboard]])->assertNoContent();
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => ['key' => 'reports', 'items' => [['id' => 'sales', 'size' => 'md']]]])->assertNoContent();

    expect(LirKit::site()['preferences']['layouts'])->toBe([
        'dashboard' => $dashboard,
        'reports' => [['id' => 'sales', 'size' => 'md']],
    ]);
});

it('goes back to the default layout of one page and keeps the others', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => ['key' => 'dashboard', 'items' => [['id' => 'trend']]]]);
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => ['key' => 'reports', 'items' => [['id' => 'sales']]]]);

    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => ['key' => 'dashboard', 'items' => null]])->assertNoContent();

    expect(LirKit::site()['preferences']['layouts'])->toBe(['reports' => [['id' => 'sales']]]);
});

it('forgets the oldest layout once a person has too many', function () {
    foreach (range(1, UserPreferences::MAX_LAYOUTS + 1) as $page) {
        $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => ['key' => "halaman-{$page}", 'items' => [['id' => 'kartu']]]])->assertNoContent();
    }

    expect(LirKit::site()['preferences']['layouts'])->toHaveCount(UserPreferences::MAX_LAYOUTS)
        ->not->toHaveKey('halaman-1')
        ->toHaveKey('halaman-'.(UserPreferences::MAX_LAYOUTS + 1));
});

it('refuses a layout it cannot keep safely', function (array $layout, string $field) {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['layout' => $layout])->assertJsonValidationErrors($field);

    expect(UserPreference::query()->count())->toBe(0);
})->with([
    'unknown size' => [['key' => 'dashboard', 'items' => [['id' => 'trend', 'size' => 'raksasa']]], 'layout.items.0.size'],
    'page name with markup' => [['key' => '<script>', 'items' => [['id' => 'trend']]], 'layout.key'],
    'card name with spaces' => [['key' => 'dashboard', 'items' => [['id' => 'kartu satu']]], 'layout.items.0.id'],
    'same card twice' => [['key' => 'dashboard', 'items' => [['id' => 'trend'], ['id' => 'trend']]], 'layout.items.1.id'],
    'extra field' => [['key' => 'dashboard', 'items' => [['id' => 'trend', 'html' => '<b>']]], 'layout.items.0'],
]);

it('keeps nothing for a guest', function () {
    $this->putJson('/lir-kit/preferences', ['appearance' => 'dark'])->assertUnauthorized();

    expect(LirKit::site())->not->toHaveKey('preferences')
        ->and(UserPreference::query()->count())->toBe(0);
});
