<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Lir\Kit\Support\StarterSetup;

function frontendApp(array $components, array $package, ?string $style): string
{
    $path = sys_get_temp_dir().'/lir-kit-setup-'.bin2hex(random_bytes(6));
    (new Filesystem)->ensureDirectoryExists("{$path}/resources/js/components/ui");
    file_put_contents("{$path}/package.json", json_encode(['dependencies' => $package]));

    if ($style !== null) {
        file_put_contents("{$path}/components.json", json_encode(['style' => $style]));
    }

    foreach ($components as $name) {
        file_put_contents("{$path}/resources/js/components/ui/{$name}.tsx", '');
    }

    return $path;
}

it('finds nothing to report when the application has what the kit needs', function () {
    $path = frontendApp(StarterSetup::COMPONENTS, ['@base-ui/react' => '^1.0.0'], 'base-nova');

    expect(StarterSetup::frontendProblems($path))->toBe([]);

    (new Filesystem)->deleteDirectory($path);
});

it('warns about Radix components, and asks to reinstall all of them', function () {
    $path = frontendApp(StarterSetup::COMPONENTS, [], 'new-york');
    $report = implode("\n", StarterSetup::frontendProblems($path));

    expect($report)->toContain('Radix', 'new-york', '--overwrite', 'npm install @base-ui/react');

    (new Filesystem)->deleteDirectory($path);
});

it('names only the components that are missing on Base UI', function () {
    $path = frontendApp(array_values(array_diff(StarterSetup::COMPONENTS, ['field', 'table'])), ['@base-ui/react' => '^1.0.0'], 'base-nova');

    expect(StarterSetup::frontendProblems($path))->toBe(['Komponen shadcn belum ada: npx shadcn@latest add field table']);

    (new Filesystem)->deleteDirectory($path);
});

it('says nothing about an application without a front end', function () {
    expect(StarterSetup::frontendProblems(sys_get_temp_dir().'/tidak-ada'))->toBe([]);
});

it('lists every shadcn component the kit imports', function () {
    $used = [];

    foreach ((new Filesystem)->allFiles(__DIR__.'/../resources/js') as $file) {
        preg_match_all("#@/components/ui/([a-z-]+)'#", $file->getContents(), $matches);
        $used = [...$used, ...$matches[1]];
    }

    foreach ((new Filesystem)->allFiles(__DIR__.'/../stubs/starter/js') as $file) {
        preg_match_all("#@/components/ui/([a-z-]+)'#", $file->getContents(), $matches);
        $used = [...$used, ...$matches[1]];
    }

    expect(array_values(array_diff(array_unique($used), StarterSetup::COMPONENTS)))->toBe([]);
});

it('points the account pages at the routes the application has', function (array $routes, array $expected) {
    expect(StarterSetup::accountEndpoints($routes))->toBe($expected);
})->with([
    'the Laravel React starter kit' => [
        ['PATCH settings/profile', 'PUT settings/password'],
        ['profile' => ['patch', '/settings/profile'], 'password' => ['put', '/settings/password'], 'avatar' => null],
    ],
    'Fortify, even beside the starter kit routes' => [
        ['PUT user/profile-information', 'PUT user/password', 'PATCH settings/profile', 'PUT settings/password', 'POST profile/avatar'],
        ['profile' => ['put', '/user/profile-information'], 'password' => ['put', '/user/password'], 'avatar' => '/profile/avatar'],
    ],
    'neither yet' => [
        [],
        ['profile' => ['put', '/user/profile-information'], 'password' => ['put', '/user/password'], 'avatar' => null],
    ],
]);

it('rewrites the shipped account config, and leaves an unknown file alone', function () {
    $shipped = file_get_contents(__DIR__.'/../stubs/starter/js/config/account.ts');
    $updated = StarterSetup::applyToAccountConfig($shipped, StarterSetup::accountEndpoints(['PATCH settings/profile', 'PUT settings/password']));

    expect($updated)->toContain("profile: { method: 'patch', url: '/settings/profile' },", "password: { method: 'put', url: '/settings/password' },", '  avatar: null,')
        ->not->toContain('/user/profile-information\' },')
        ->and(StarterSetup::applyToAccountConfig('export const ACCOUNT = {};', StarterSetup::accountEndpoints([])))->toBeNull();
});

it('keeps every starter page from being wrapped in the application\'s default layout', function () {
    foreach (glob(__DIR__.'/../stubs/starter/js/pages/*/*.tsx') as $page) {
        expect(file_get_contents($page))->toContain('.layout = [] as never[];');
    }
});

it('registers the page routes of the parts that are on', function () {
    $this->app->register(InertiaServiceProvider::class);
    config(['lir-kit.features' => ['license' => false]]);
    require __DIR__.'/../stubs/starter/routes/lir-kit-pages.php';

    $uris = collect(Route::getRoutes()->getRoutes())->map->uri()->all();

    expect($uris)->toContain('access/users', 'access/roles', 'access/audit', 'settings/design', 'settings/site', 'settings/menu')
        ->not->toContain('settings/license');
});
