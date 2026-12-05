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

it('encrypts a row written before encryption the next time it is saved', function () {
    plainRow('login_method', ['mode' => 'password']);

    Setting::query()->updateOrCreate(['key' => 'login_method'], ['value' => ['mode' => 'both']]);

    expect(storedRow('login_method'))->not->toContain('both')
        ->and(Setting::find('login_method')->value)->toBe(['mode' => 'both']);
});

it('falls back to the defaults when the key that encrypted a row is gone', function () {
    $other = new Encrypter(str_repeat('x', 32), 'AES-256-CBC');
    DB::table('lir_settings')->insert(['key' => 'site', 'value' => json_encode($other->encryptString('{"name":"Hilang"}')), 'created_at' => now(), 'updated_at' => now()]);

    expect(Setting::read('site'))->toBe([]);
});
