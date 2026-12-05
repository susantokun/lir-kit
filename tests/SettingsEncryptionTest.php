<?php

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Lir\Kit\Models\Setting;

/** A row the way it was written before settings were encrypted. */
function plainRow(string $key, array $value): void
{
    DB::table('lir_settings')->insert(['key' => $key, 'value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
}

function storedRow(string $key): string
{
    return (string) DB::table('lir_settings')->where('key', $key)->value('value');
}

it('keeps nothing of a setting readable in the table or the cache', function () {
    Setting::query()->create(['key' => 'mail', 'value' => ['host' => 'smtp.rahasia.test', 'username' => 'pengirim@rahasia.test']]);

    $read = Setting::read('mail');

    expect($read)->toBe(['host' => 'smtp.rahasia.test', 'username' => 'pengirim@rahasia.test'])
        ->and(storedRow('mail'))->not->toContain('rahasia')
        ->and(json_encode(Cache::get('lir-kit:setting:mail')))->not->toContain('rahasia');
});

it('still reads a row written before encryption', function () {
    plainRow('site', ['name' => 'Aplikasi Lama']);

    expect(Setting::read('site'))->toBe(['name' => 'Aplikasi Lama'])
        ->and(Setting::find('site')->value)->toBe(['name' => 'Aplikasi Lama']);
});

it('encrypts the rows already there when migrating, and can put them back', function () {
    plainRow('site', ['name' => 'Aplikasi Lama']);
    Cache::forever('lir-kit:setting:site', ['name' => 'Aplikasi Lama']);
    $migration = require __DIR__.'/../database/migrations/2026_12_05_000020_encrypt_lir_kit_settings.php';

    $migration->up();

    expect(storedRow('site'))->not->toContain('Aplikasi Lama')
        ->and(Cache::has('lir-kit:setting:site'))->toBeFalse()
        ->and(Setting::read('site'))->toBe(['name' => 'Aplikasi Lama']);

    $migration->down();

    expect(json_decode(storedRow('site'), true))->toBe(['name' => 'Aplikasi Lama']);
});

it('falls back to the defaults when the key that encrypted a row is gone', function () {
    $other = new Encrypter(str_repeat('x', 32), 'AES-256-CBC');
    DB::table('lir_settings')->insert(['key' => 'site', 'value' => json_encode($other->encryptString('{"name":"Hilang"}')), 'created_at' => now(), 'updated_at' => now()]);

    expect(Setting::read('site'))->toBe([]);
});
