<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

function placeholders(string $message): array
{
    preg_match_all('/:[a-z]+/i', $message, $found);
    $names = array_values(array_unique(array_map('strtolower', $found[0])));
    sort($names);

    return $names;
}

it('translates every message of the framework, with the same placeholders', function (string $file) {
    $english = Arr::dot(Arr::except(require dirname(__DIR__)."/vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php", ['custom', 'attributes']));
    $indonesian = Arr::dot(require dirname(__DIR__)."/stubs/fresh/lang/id/{$file}.php");

    foreach ($english as $key => $message) {
        expect($indonesian)->toHaveKey($key)
            ->and(placeholders($indonesian[$key]))->toBe(placeholders($message), "{$file}.{$key}");
    }
})->with(['validation', 'auth', 'passwords', 'pagination']);

it('names the field in Indonesian', function () {
    app('translation.loader')->addPath(dirname(__DIR__).'/stubs/fresh/lang');
    app()->setLocale('id');

    expect(Validator::make(['from_address' => 'mail.contoh.co.id'], ['from_address' => 'email'])->errors()->first())
        ->toBe('Alamat pengirim harus berupa alamat email yang valid.');
});
