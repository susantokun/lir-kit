<?php

use Illuminate\Support\ServiceProvider;
use Lir\Kit\LirKitServiceProvider;

it('offers the starter pages and layout as their own publish tag', function () {
    $paths = ServiceProvider::pathsToPublish(LirKitServiceProvider::class, 'lir-kit-starter');

    expect($paths)->not->toBeEmpty();

    foreach (array_keys($paths) as $source) {
        expect(file_exists($source))->toBeTrue("Sumber publish tidak ada: {$source}");
    }

    expect(array_values($paths))->toContain(resource_path('js'), resource_path('css/lir-kit-starter.css'), base_path('routes/lir-kit-pages.php'));
});

it('keeps the starter apart from the components the kit republishes', function () {
    $components = ServiceProvider::pathsToPublish(LirKitServiceProvider::class, 'lir-kit-js');

    expect(array_values($components))->toBe([resource_path('js/lir-kit')])
        ->and(is_file(__DIR__.'/../stubs/starter/js/pages/auth/login.tsx'))->toBeTrue()
        ->and(is_file(__DIR__.'/../resources/js/layouts/app-shell.tsx'))->toBeTrue();
});

it('ships every starter page the installer lists, the password confirmation one included', function () {
    $pages = Lir\Kit\Console\InstallCommand::STARTER;

    expect($pages['*'])->toContain('pages/auth/confirm-password.tsx');

    foreach (array_merge(...array_values($pages)) as $page) {
        expect(is_file(__DIR__.'/../stubs/starter/js/'.$page))->toBeTrue("Berkas starter tidak ada: {$page}");
    }
});
