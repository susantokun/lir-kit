<?php

use Database\Seeders\DemoSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Models\Role;
use Lir\Kit\Services\Access;
use Lir\Kit\Support\FreshSetup;
use Lir\Kit\Tests\TestUser;

function plainApp(array $files = []): string
{
    $path = sys_get_temp_dir().'/lir-kit-fresh-'.bin2hex(random_bytes(6));
    $defaults = [
        'routes/web.php' => "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', function () {\n    return view('welcome');\n});\n",
        'package.json' => json_encode(['private' => true, 'devDependencies' => ['vite' => '^7.0.0', 'axios' => '^1.0.0', 'concurrently' => '^9.0.0']]),
        'app/Models/User.php' => '<?php',
        'resources/js/app.js' => '',
        'resources/js/bootstrap.js' => '',
        'resources/views/welcome.blade.php' => '',
        'vite.config.js' => '',
        'tests/Feature/ExampleTest.php' => '<?php',
        'database/migrations/2026_01_01_000000_create_passkeys_table.php' => '<?php',
    ];

    foreach (array_merge($defaults, $files) as $name => $contents) {
        if ($contents === null) {
            continue;
        }

        (new Filesystem)->ensureDirectoryExists(dirname("{$path}/{$name}"));
        file_put_contents("{$path}/{$name}", $contents);
    }

    return $path;
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/lir-kit-fresh-*') as $path) {
        (new Filesystem)->deleteDirectory($path);
    }
});

it('accepts a plain new Laravel application', function () {
    expect(FreshSetup::problems(plainApp(), '13.0.0'))->toBe([]);
});

it('refuses an application that already has its own work', function (array $files, string $version) {
    expect(FreshSetup::problems(plainApp($files), $version))->not->toBe([]);
})->with([
    'old Laravel' => [[], '11.9.0'],
    'a React frontend' => [['resources/js/app.tsx' => ''], '13.0.0'],
    'Fortify already set up' => [['app/Providers/FortifyServiceProvider.php' => '<?php'], '13.0.0'],
    'its own routes' => [['routes/web.php' => "<?php\nRoute::get('/', fn () => view('welcome'));\nRoute::get('/laporan', fn () => 1);\n"], '13.0.0'],
    'no welcome route' => [['routes/web.php' => "<?php\nRoute::get('/', fn () => 'home');\n"], '13.0.0'],
    'no package.json' => [['package.json' => null], '13.0.0'],
]);

it('writes the stubs and removes what the plain application no longer needs', function () {
    $path = plainApp();

    $written = FreshSetup::copyStubs(new Filesystem, $path);
    FreshSetup::removeLeftovers(new Filesystem, $path);

    expect($written)->toContain('vite.config.ts', 'resources/js/app.tsx', 'routes/web.php', 'app/Models/User.php')
        ->and(file_get_contents("{$path}/routes/web.php"))->toContain('lir-kit-pages.php')
        ->and(file_exists("{$path}/vite.config.js"))->toBeFalse()
        ->and(file_exists("{$path}/resources/js/app.js"))->toBeFalse()
        ->and(file_exists("{$path}/resources/js/bootstrap.js"))->toBeFalse()
        ->and(file_exists("{$path}/resources/views/welcome.blade.php"))->toBeFalse()
        // Diganti, bukan dihapus: init Pest akan menambahkan miliknya sendiri, yang mengharapkan "/" menjawab 200.
        ->and(file_get_contents("{$path}/tests/Feature/ExampleTest.php"))->toContain("assertRedirect('/dashboard')")
        ->and(glob("{$path}/database/migrations/*passkeys*"))->toBe([]);
});

it('sets the frontend packages without Radix and keeps the rest of package.json', function () {
    $json = FreshSetup::packageJson(json_encode(['private' => true, 'devDependencies' => ['vite' => '^7.0.0', 'axios' => '^1.0.0', 'concurrently' => '^9.0.0']]));
    $package = json_decode($json, true);
    $all = $package['dependencies'] + $package['devDependencies'];

    expect($all)->toHaveKeys(['react', '@inertiajs/react', '@base-ui/react', 'tailwindcss', 'typescript'])
        ->and($all['vite'])->toBe('^8.0.0')
        ->and($package['devDependencies'])->toBe(['concurrently' => '^9.0.0'])
        ->and($package['scripts']['types:check'])->toBe('tsc --noEmit')
        ->and($json)->not->toContain('radix');
});

it('turns passkeys off and email verification on in the Fortify config', function () {
    $config = <<<'PHP'
    <?php
    return [
        'home' => '/home',
        'limiters' => [
            'login' => 'login',
            'passkeys' => 'passkeys',
        ],
        'passkeys' => [
            'timeout' => 60000,
        ],
        'features' => [
            Features::registration(),
            // Features::emailVerification(),
            Features::passkeys([
                'confirmPassword' => true,
            ]),
        ],
    ];
    PHP;

    expect(FreshSetup::fortifyConfig($config))
        ->not->toContain('Features::passkeys')
        ->not->toContain("'passkeys' => 'passkeys'")
        ->toContain("'home' => '/dashboard'")
        ->toContain("\n        Features::emailVerification(),")
        ->toContain('// Features::registration(),')
        ->not->toContain('// Features::emailVerification');
});

it('adds the Inertia middleware to the web group once', function () {
    $app = "<?php\n    ->withMiddleware(function (Middleware \$middleware): void {\n        //\n    })\n";
    $patched = FreshSetup::bootstrapApp($app);

    expect($patched)->toContain('HandleInertiaRequests::class')
        ->and(FreshSetup::bootstrapApp($patched))->toBe($patched)
        ->and(FreshSetup::bootstrapApp('<?php return null;'))->toBeNull();
});

it('keeps .env apart between simultaneous requests on threaded Apache, before the application is made', function () {
    $app = <<<'PHP'
        <?php

        return Application::configure(basePath: dirname(__DIR__))
            ->withMiddleware(function (Middleware $middleware): void {
                //
            })->create();
        PHP;

    $patched = (string) FreshSetup::bootstrapApp($app);
    [$before, $after] = explode('return Application::configure(', $patched);

    expect($before)->toContain("if (PHP_ZTS && PHP_SAPI === 'apache2handler') {", '\Illuminate\Support\Env::disablePutenv();')
        ->and($after)->toContain('HandleInertiaRequests::class')->not->toContain('disablePutenv');
});

it('points the kit at the dashboard and lets kit roles open the Gates', function () {
    $config = "<?php\nreturn [\n    'register_gate' => env('LIR_REGISTER_GATE', false),\n    'redirect_after_login' => '/',\n];\n";

    expect(FreshSetup::kitConfig($config))->toContain("'register_gate' => env('LIR_REGISTER_GATE', true),")
        ->toContain("'redirect_after_login' => '/dashboard',");
});

it('names the abilities the starter menu asks for, so the Users and Roles pages show', function () {
    $config = FreshSetup::kitConfig(file_get_contents(dirname(__DIR__).'/config/lir-kit.php'));
    $nav = file_get_contents(dirname(__DIR__).'/stubs/starter/js/config/nav.ts');

    expect($config)->toContain("'users_ability' => 'lir-kit.users',", "'roles_ability' => 'lir-kit.roles',")
        ->and($nav)->toContain("'/access/users': 'lir-kit.users',", "'/access/roles': 'lir-kit.roles',");
});

it('keeps the design to superadmins only when kit roles are in use', function () {
    $config = file_get_contents(dirname(__DIR__).'/config/lir-kit.php');

    expect(FreshSetup::kitConfig($config))->toContain("'design_ability' => 'lir-kit.design',", "'menu_ability' => 'lir-kit.menu',", "'audit_ability' => 'lir-kit.audit',", "'mail_ability' => 'lir-kit.mail',", "'queue_ability' => 'lir-kit.queue',", "'docs_ability' => 'lir-kit.docs',", "require __DIR__.'/permissions.php'")
        ->and(FreshSetup::kitConfig($config, false))->toContain("'design_ability' => null,");
});

it('signs in by password and turns usernames and phone numbers on without needing .env', function () {
    $config = FreshSetup::kitConfig(file_get_contents(dirname(__DIR__).'/config/lir-kit.php'));

    expect($config)->toContain("env('LIR_LOGIN_MODE', 'password')", "env('LIR_LOGIN_USERNAME', true)", "env('LIR_USER_PHONE', true)", "env('LIR_USER_ULID', true)");
});

it('licenses a new application from the start, with companies on and no subscriptions', function () {
    $config = FreshSetup::kitConfig(file_get_contents(dirname(__DIR__).'/config/lir-kit.php'));

    expect($config)->toContain("env('LIR_TENANTS', true)", "env('LIR_SUBSCRIPTION', false)", "env('LIR_LICENSE_SERVER_URL', 'https://license.susantokun.com')", "env('LIR_LICENSE_PUBLIC_KEY', '".FreshSetup::LICENSE_PUBLIC_KEY."')", "env('LIR_LICENSE_ENFORCE', true)");
});

it('gives a new application tables without a prefix, and renames the ones already made', function () {
    $config = FreshSetup::kitConfig(file_get_contents(dirname(__DIR__).'/config/lir-kit.php'));

    expect($config)->toContain("'roles' => 'roles'", "'tenants' => 'tenants'", "'role_user' => 'role_user'")
        ->not->toContain("=> 'lir_")
        ->and(FreshSetup::tableRenames())->toHaveKey('lir_settings', 'settings')->toHaveKey('lir_tenant_user', 'tenant_user');
});

it('makes the whole users table in its first migration', function () {
    $path = plainApp([
        'database/migrations/0001_01_01_000000_create_users_table.php' => '<?php',
        'database/migrations/2026_02_02_000000_add_two_factor_columns_to_users_table.php' => '<?php',
    ]);

    FreshSetup::copyStubs(new Filesystem, $path);
    FreshSetup::removeLeftovers(new Filesystem, $path);

    $migrations = glob("{$path}/database/migrations/*_users_table.php");

    expect(array_map('basename', $migrations))->toBe(['0001_01_01_000000_create_users_table.php']);

    foreach (['sessions', 'password_reset_tokens', 'users'] as $table) {
        Schema::dropIfExists($table);
    }

    $migration = require $migrations[0];
    $migration->up();

    expect(Schema::getColumnListing('users'))->toBe(['id', 'ulid', 'username', 'name', 'email', 'phone', 'email_verified_at', 'password', 'status', 'suspended_until', 'status_reason', 'avatar', 'birthday', 'gender', 'biodata', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'remember_token', 'created_at', 'updated_at']);

    $migration->down();

    expect(Schema::hasTable('users'))->toBeFalse();
});

it('creates the demo superadmin, roles and sample people of the playground, once', function () {
    if (! class_exists('App\Models\User')) {
        class_alias(TestUser::class, 'App\Models\User');
    }

    require_once __DIR__.'/../stubs/fresh/database/seeders/DemoSeeder.php';

    Schema::table('users', function ($table) {
        $table->string('username')->nullable();
        $table->string('phone')->nullable();
    });
    app()->detectEnvironment(fn () => 'local');
    config(['lir-kit.users_ability' => 'lir-kit.users']);

    $seeder = new DemoSeeder;
    $seeder->run(app(Access::class));

    $admin = Role::query()->where('key', 'admin')->sole();
    $admin->update(['name' => 'Pengelola']);
    $seeder->run(app(Access::class));

    expect(Role::query()->pluck('key')->sort()->values()->all())->toBe(['admin', 'anggota', 'superadmin'])
        ->and($admin->permissions()->pluck('permission')->sort()->values()->all())->toBe(['lir-kit.manage', 'lir-kit.users'])
        ->and($admin->refresh()->name)->toBe('Pengelola')
        ->and(TestUser::query()->pluck('username')->sort()->values()->all())->toBe(['admin', 'member', 'nonaktif', 'superadmin'])
        ->and(app(Access::class)->rolesOf(TestUser::query()->where('username', 'admin')->sole())->pluck('key')->all())->toBe(['admin']);
});

it('takes the demo report page out of the starter menu', function () {
    $nav = FreshSetup::navigation(file_get_contents(dirname(__DIR__).'/stubs/starter/js/config/nav.ts'));

    expect($nav)->not->toContain('/reports')->not->toContain('FileTextIcon')->toContain("href: '/dashboard'");
});

it('sets up a new application like the playground, once', function () {
    $env = FreshSetup::env("APP_NAME=A\nAPP_LOCALE=en\n");

    expect($env)->toContain("APP_LOCALE=id\n", "LIR_LICENSE_SERVER_URL=\nLIR_LICENSE_PUBLIC_KEY=\nLIR_LICENSE_ENFORCE=false\nLIR_SUBSCRIPTION=false\n")
        // Integrasi diatur lewat hak per perusahaan, bukan saklar .env; masuk dengan kata sandi dan perusahaan sudah bawaan config.
        ->not->toContain('LIR_LOGIN_MODE', 'LIR_TENANTS', 'LIR_LOGIN_USERNAME', 'LIR_USER_PHONE', 'LIR_USER_ULID', 'LIR_API', 'LIR_WEBHOOKS', 'LIR_WHATSAPP', 'LIR_TELEGRAM', 'LIR_PAYMENT')
        ->and(FreshSetup::env($env))->toBe($env);
});

it('keeps the time zone with the app lines and the kit lines in a block of their own', function () {
    $env = FreshSetup::env("APP_NAME=A\nAPP_URL=http://a.test\n\nVITE_APP_NAME=\"\${APP_NAME}\"\n");

    expect($env)->toStartWith("APP_NAME=A\nAPP_URL=http://a.test\nAPP_TIMEZONE=Asia/Jakarta\n\n")
        ->toContain("VITE_APP_NAME=\"\${APP_NAME}\"\n\nLIR_LICENSE_SERVER_URL=\n")
        ->and(FreshSetup::env("APP_TIMEZONE=UTC\r\n\r\nLIR_TENANTS=false\r\n"))->toStartWith("APP_TIMEZONE=UTC\r\n\r\nLIR_TENANTS=false\nLIR_LICENSE_SERVER_URL=\n");
});

it('names the MySQL database the way the Laravel installer names it and tells to seed it', function () {
    expect(FreshSetup::databaseHint('/var/www/Lir-Test'))->toContain('`lir_test`', 'php artisan migrate --seed');
});

it('ends the next steps with seeding MySQL, and warns about demo accounts only when they were made', function () {
    $steps = FreshSetup::nextSteps('/var/www/Lir-Test', demo: true, access: true);

    expect(end($steps))->toContain('migrate --seed')
        ->and(implode(' ', $steps))->toContain('@example.com')
        ->and(implode(' ', FreshSetup::nextSteps('/var/www/Lir-Test', demo: false, access: true)))->not->toContain('@example.com');
});

it('points to the command that creates your own account only when kit roles are installed', function () {
    expect(implode("\n", FreshSetup::nextSteps('/var/www/app', demo: false, access: true)))->toContain('lir-kit:grant')->not->toContain('@example.com')
        ->and(implode("\n", FreshSetup::nextSteps('/var/www/app', demo: false, access: false)))->toContain('Gate::define')->not->toContain('lir-kit:grant');
});

it('stops before running anything on an application that is not plain', function () {
    Process::fake();

    $this->artisan('lir-kit:install', ['--fresh' => true, '--no-interaction' => true])->assertFailed();

    Process::assertNothingRan();
});

it('waits while the Laravel installer is still creating the project', function () {
    Process::fake();
    putenv('LARAVEL_INSTALLER_DEFER_HOOKS=1');

    try {
        $this->artisan('lir-kit:install', ['--fresh' => true, '--no-interaction' => true])->assertSuccessful();
    } finally {
        putenv('LARAVEL_INSTALLER_DEFER_HOOKS');
    }

    Process::assertNothingRan();
});

it('names a new application and puts it on Jakarta time, keeping what somebody chose', function () {
    expect(FreshSetup::env("APP_NAME=Laravel\nAPP_LOCALE=en\n"))->toContain("APP_NAME=LIR-KIT\n", 'APP_TIMEZONE=Asia/Jakarta')
        ->and(FreshSetup::env("APP_NAME=Toko\nAPP_TIMEZONE=UTC\n"))->toContain("APP_NAME=Toko\n", "APP_TIMEZONE=UTC\n")
        ->not->toContain('Asia/Jakarta')
        ->and(FreshSetup::appConfig("'name' => env('APP_NAME', 'Laravel'),\n'timezone' => 'UTC',\n"))
        ->toBe("'name' => env('APP_NAME', 'LIR-KIT'),\n'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),\n");
});

it('marks a failed step as failed, shows what went wrong, and stops there', function () {
    Process::fake(['*' => Process::result(output: 'npm ERR! 404 Not Found', exitCode: 1)]);
    $this->app->setBasePath(plainApp());

    $this->artisan('lir-kit:install', ['--fresh' => true, '--no-interaction' => true])
        ->expectsOutputToContain('FAIL')
        ->expectsOutputToContain('Rincian:')
        ->expectsOutputToContain('npm ERR! 404 Not Found')
        ->expectsOutputToContain('kembalikan proyek ke commit awal')
        ->doesntExpectOutputToContain('2/')
        ->assertFailed();

    Process::assertRanTimes(fn (): bool => true, 1);
});

it('leaves out the MySQL hint when the application was installed into MySQL already', function () {
    expect(implode(' ', FreshSetup::nextSteps('/var/www/app', demo: true, access: true, sqlite: false)))->not->toContain('migrate --seed')
        ->and(implode(' ', FreshSetup::nextSteps('/var/www/app', demo: true, access: true)))->toContain('migrate --seed');
});
