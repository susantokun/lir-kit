<?php

use Illuminate\Filesystem\Filesystem;
use Lir\Kit\Support\PwaIcons;
use Lir\Kit\Tests\TestCase;

it('serves a manifest the browser can install', function () {
    $response = $this->get('/site.webmanifest');

    $response->assertOk()->assertHeader('Content-Type', 'application/manifest+json');

    expect($response->json())->toMatchArray([
        'name' => 'Contoh App',
        'short_name' => 'Contoh App',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#ffffff',
        'theme_color' => '#171717',
    ])->and($response->json('icons'))->toHaveCount(3)
        ->and($response->json('icons.0'))->toBe(['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']);
});

it('takes the name, short name, addresses, and icons from the config', function () {
    config(['lir-kit.pwa' => [
        'name' => 'Aplikasi Contoh',
        'short_name' => 'Contoh',
        'start_url' => '/app',
        'scope' => '/app',
        'display' => 'minimal-ui',
        'theme_color' => '#4f46e5',
        'background_color' => '#171717',
        'icons' => [['src' => '/logo-192.png', 'sizes' => '192x192', 'type' => 'image/png']],
    ]]);

    $manifest = $this->get('/site.webmanifest')->json();

    expect($manifest['name'])->toBe('Aplikasi Contoh')
        ->and($manifest['short_name'])->toBe('Contoh')
        ->and($manifest['start_url'])->toBe('/app')
        ->and($manifest['scope'])->toBe('/app')
        ->and($manifest['display'])->toBe('minimal-ui')
        ->and($manifest['theme_color'])->toBe('#4f46e5')
        ->and($manifest['background_color'])->toBe('#171717')
        ->and($manifest['icons'])->toBe([['src' => '/logo-192.png', 'sizes' => '192x192', 'type' => 'image/png']]);
});

it('falls back to the design color, then to the kit color', function () {
    config(['lir-kit.design.color' => 'galaxy']);

    expect($this->get('/site.webmanifest')->json('theme_color'))->toBe('#4f46e5');
});

it('shortens the name for the home screen, and keeps the icons of an old config', function () {
    config(['lir-kit.pwa' => ['name' => 'Sistem Informasi Desa']]);

    $manifest = $this->get('/site.webmanifest')->json();

    expect($manifest['short_name'])->toBe('Sistem Infor')
        ->and($manifest['icons'])->toBe(PwaIcons::MANIFEST);
});

it('keeps the shipped config and the built-in icons the same', function () {
    expect(config('lir-kit.pwa.icons'))->toBe(PwaIcons::MANIFEST);
});

it('puts the manifest and the app color in the head', function () {
    config(['lir-kit.design.color' => 'blue']);

    $this->blade("@include('lir-kit::pwa')")
        ->assertSee('rel="manifest"', false)
        ->assertSee('/site.webmanifest', false)
        ->assertSee('<meta name="theme-color" content="#1d4ed8">', false)
        ->assertSee('apple-mobile-web-app-title', false);
});

it('leaves the theme color out when the app has none', function () {
    $this->blade("@include('lir-kit::pwa')")->assertDontSee('name="theme-color"', false);
});

it('ships the default icons at the sizes the manifest promises', function () {
    foreach (['icon-192.png' => 192, 'icon-512.png' => 512] as $icon => $size) {
        [$width, $height] = getimagesize(__DIR__.'/../stubs/pwa/'.$icon);

        expect($width)->toBe($size)->and($height)->toBe($size);
    }
});

it('copies the default icons once, and keeps the ones the app already replaced', function () {
    $files = new Filesystem;
    $public = sys_get_temp_dir().'/lir-kit-pwa-'.getmypid();
    $files->deleteDirectory($public);

    expect(PwaIcons::publish($files, $public)['copied'])->toBe(PwaIcons::FILES)
        ->and(PwaIcons::installed($public))->toBeTrue();

    $files->put("{$public}/pwa/icon-192.png", 'logo aplikasi');

    expect(PwaIcons::publish($files, $public)['skipped'])->toBe(PwaIcons::FILES)
        ->and($files->get("{$public}/pwa/icon-192.png"))->toBe('logo aplikasi');

    PwaIcons::publish($files, $public, force: true);

    expect($files->get("{$public}/pwa/icon-192.png"))->not->toBe('logo aplikasi');

    $files->deleteDirectory($public);
});

it('keeps the manifest public', function () {
    expect(Route::has('lir-kit.manifest'))->toBeTrue()
        ->and($this->get('/site.webmanifest')->assertOk()->headers->get('Content-Type'))->toBe('application/manifest+json');
});
