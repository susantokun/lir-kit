<?php

use Lir\Kit\LirKit;
use Lir\Kit\Models\UserPreference;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    $this->person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
});

it('keeps the theme and sidebar a person chose', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['appearance' => 'dark'])->assertNoContent();
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['sidebar_open' => false])->assertNoContent();

    expect(LirKit::site()['preferences'])->toBe(['appearance' => 'dark', 'sidebar_open' => false]);
});

it('refuses a theme it does not know', function () {
    $this->actingAs($this->person)->putJson('/lir-kit/preferences', ['appearance' => 'ungu'])->assertJsonValidationErrors('appearance');
});

it('keeps nothing for a guest', function () {
    $this->putJson('/lir-kit/preferences', ['appearance' => 'dark'])->assertUnauthorized();

    expect(LirKit::site())->not->toHaveKey('preferences')
        ->and(UserPreference::query()->count())->toBe(0);
});
