<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Lir\Kit\Support\StarterSetup;

function frontendApp(array $package, bool $utils = true): string
{
    $path = sys_get_temp_dir().'/lir-kit-setup-'.bin2hex(random_bytes(6));
    (new Filesystem)->ensureDirectoryExists("{$path}/resources/js/lib");
    file_put_contents("{$path}/package.json", json_encode(['dependencies' => $package]));

    if ($utils) {
        file_put_contents("{$path}/resources/js/lib/utils.ts", '');
    }

    return $path;
}

it('finds nothing to report when the application has what the kit needs', function () {
    $path = frontendApp(array_fill_keys(StarterSetup::PACKAGES, '*'));

    expect(StarterSetup::frontendProblems($path))->toBe([]);

    (new Filesystem)->deleteDirectory($path);
});

it('names the packages and the cn helper that are missing', function () {
    $path = frontendApp(array_fill_keys(array_diff(StarterSetup::PACKAGES, ['@base-ui/react', 'react-day-picker']), '*'), utils: false);

    expect(StarterSetup::frontendProblems($path))->toBe([
        'Paket yang dipakai komponen kit belum ada: npm install @base-ui/react react-day-picker',
        'resources/js/lib/utils.ts (fungsi cn) belum ada: jalankan npx shadcn@latest init dengan Base UI.',
    ]);

    (new Filesystem)->deleteDirectory($path);
});

it('says nothing about an application without a front end', function () {
    expect(StarterSetup::frontendProblems(sys_get_temp_dir().'/tidak-ada'))->toBe([]);
});

it('builds the kit and the starter on the kit\'s own components only', function () {
    $files = [...(new Filesystem)->allFiles(__DIR__.'/../resources/js'), ...(new Filesystem)->allFiles(__DIR__.'/../stubs/starter/js'), ...(new Filesystem)->allFiles(__DIR__.'/../stubs/fresh/resources/js')];
    $packages = [];

    foreach ($files as $file) {
        expect($file->getContents())->not->toContain('@/components/ui/', '@/hooks/', '@/components/help-tip');

        preg_match_all("#from ['\"](@[a-z-]+/[a-z-]+|[a-z][a-z-]*)[/'\"]#", $file->getContents(), $matches);
        $packages = [...$packages, ...$matches[1]];
    }

    // Selain yang dimiliki semua aplikasi React dan Inertia, hanya yang diperiksa installer.
    expect(array_values(array_diff(array_unique($packages), ['react', 'react-dom', '@inertiajs/react', ...StarterSetup::PACKAGES])))->toBe([]);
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

it('prints the text of a field description outside a labelled field', function () {
    $source = (string) file_get_contents(dirname(__DIR__).'/resources/js/ui/field.tsx');
    $component = Str::between($source, 'function FieldDescription(', 'function FieldSeparator(');

    expect($component)->toContain('data-slot="field-description"')
        ->and(Str::after($component, 'data-slot="field-description"'))->toContain('{children}');
});
