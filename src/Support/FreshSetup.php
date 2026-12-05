<?php

namespace Lir\Kit\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Turns a plain, new Laravel application (created without a starter kit) into an Inertia + React + shadcn (Base UI)
 * application with Fortify, ready for the kit. Used by `lir-kit:install --fresh`. Everything here only reads or
 * rewrites files and text; the command runs Composer, npm and artisan.
 */
final class FreshSetup
{
    /**
     * Packages the frontend needs. They replace whatever version the plain application listed.
     *
     * @var array<string, string>
     */
    public const PACKAGES = [
        '@base-ui/react' => '^1.9.0',
        '@fontsource-variable/geist' => '^5.3.0',
        '@inertiajs/react' => '^3.0.0',
        '@tailwindcss/vite' => '^4.1.11',
        '@types/node' => '^22.13.5',
        '@types/react' => '^19.2.0',
        '@types/react-dom' => '^19.2.0',
        '@vitejs/plugin-react' => '^6.1.1',
        'class-variance-authority' => '^0.7.1',
        'clsx' => '^2.1.1',
        'laravel-vite-plugin' => '^3.1',
        'lucide-react' => '^1.72.0',
        'react' => '^19.2.0',
        'react-day-picker' => '^10.0.2',
        'react-dom' => '^19.2.0',
        'shadcn' => '^4.23.0',
        'tailwind-merge' => '^3.0.1',
        'tailwindcss' => '^4.1.11',
        'tw-animate-css' => '^1.4.0',
        'typescript' => '^5.7.2',
        'vite' => '^8.0.0',
    ];

    /**
     * Files of the plain application that the new setup replaces.
     *
     * @var list<string>
     */
    private const LEFTOVERS = [
        'vite.config.js',
        'resources/js/app.js',
        'resources/js/bootstrap.js',
        'resources/views/welcome.blade.php',
    ];

    /**
     * The kit's table names with and without their prefix, for tables a migration made before the config was written.
     *
     * @return array<string, string> prefixed name => plain name
     */
    public static function tableRenames(): array
    {
        $names = (require dirname(__DIR__, 2).'/config/lir-kit.php')['tables'];

        return collect($names)->mapWithKeys(fn (string $name) => [$name => Str::after($name, 'lir_')])->all();
    }

    /**
     * Why this application cannot be set up; empty when it looks untouched.
     *
     * @return list<string>
     */
    public static function problems(string $basePath, string $laravelVersion): array
    {
        $problems = [];

        if (version_compare($laravelVersion, '12.0.0', '<')) {
            $problems[] = "Butuh Laravel 12 atau lebih baru (terpasang {$laravelVersion}).";
        }

        if (! is_file("{$basePath}/package.json")) {
            $problems[] = 'package.json tidak ada.';
        }

        if (is_file("{$basePath}/resources/js/app.tsx")) {
            $problems[] = 'resources/js/app.tsx sudah ada: aplikasi ini sudah punya frontend React.';
        }

        if (is_file("{$basePath}/app/Providers/FortifyServiceProvider.php")) {
            $problems[] = 'Fortify sudah dipasang di aplikasi ini.';
        }

        $routes = is_file("{$basePath}/routes/web.php") ? (string) file_get_contents("{$basePath}/routes/web.php") : '';

        if (substr_count($routes, 'Route::') !== 1 || ! str_contains($routes, "view('welcome')")) {
            $problems[] = 'routes/web.php sudah diubah dari bawaan Laravel.';
        }

        return $problems;
    }

    /**
     * Copies stubs/fresh over the application.
     *
     * @param  list<string>  $except  files to leave for later, relative to the application
     * @return list<string> the files written, relative to the application
     */
    public static function copyStubs(Filesystem $files, string $basePath, array $except = []): array
    {
        $source = dirname(__DIR__, 2).'/stubs/fresh';
        $written = [];

        foreach ($files->allFiles($source, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $target = "{$basePath}/{$relative}";

            if (in_array($relative, $except, true)) {
                continue;
            }

            $files->ensureDirectoryExists(dirname($target));
            $files->copy($file->getPathname(), $target);
            $written[] = $relative;
        }

        return $written;
    }

    public static function removeLeftovers(Filesystem $files, string $basePath): void
    {
        foreach (self::LEFTOVERS as $file) {
            $files->delete("{$basePath}/{$file}");
        }

        // Passkeys are not part of the kit's pages.
        $files->delete($files->glob("{$basePath}/database/migrations/*_create_passkeys_table.php"));
        // Fortify's two-factor columns are part of the one migration the stubs add for the users table.
        $files->delete($files->glob("{$basePath}/database/migrations/*_add_two_factor_columns_to_users_table.php"));
    }

    public static function packageJson(string $contents): string
    {
        $package = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        foreach (['dependencies', 'devDependencies'] as $group) {
            $package[$group] = array_diff_key($package[$group] ?? [], self::PACKAGES, ['axios' => true]);
        }

        $package['dependencies'] = array_merge($package['dependencies'], self::PACKAGES);
        ksort($package['dependencies']);
        $package['scripts'] = array_merge($package['scripts'] ?? [], ['types:check' => 'tsc --noEmit']);

        return json_encode($package, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }

    /**
     * Passkeys off, no open registration (people are invited from the Pengguna screen), email verification on,
     * and home on the dashboard.
     */
    public static function fortifyConfig(string $contents): string
    {
        $contents = (string) preg_replace('/\R[ \t]*Features::passkeys\(\[.*?\]\),/s', '', $contents);
        $contents = (string) preg_replace("/\R[ \t]*'passkeys' => 'passkeys',/", '', $contents);
        $contents = str_replace('// Features::emailVerification(),', 'Features::emailVerification(),', $contents);
        $contents = (string) preg_replace('/^([ \t]*)Features::registration\(\),/m', '$1// Features::registration(),', $contents);

        return (string) preg_replace("/'home' => '[^']*',/", "'home' => '/dashboard',", $contents);
    }

    /**
     * bootstrap/app.php with the Inertia middleware in the web group; null when its shape is not recognised.
     */
    public static function bootstrapApp(string $contents): ?string
    {
        if (str_contains($contents, 'HandleInertiaRequests')) {
            return $contents;
        }

        $patched = (string) preg_replace(
            '/(->withMiddleware\(function \(Middleware \$middleware\)(?:: void)? \{\R)[ \t]*\/\/\R/',
            "$1        \$middleware->web(append: [\\App\\Http\\Middleware\\HandleInertiaRequests::class]);\n",
            $contents,
            1,
            $count,
        );

        return $count === 1 ? $patched : null;
    }

    /** The publisher's license portal and the public key of this product: a new application is licensed from the start. */
    public const LICENSE_SERVER_URL = 'https://license.susantokun.com';

    public const LICENSE_PUBLIC_KEY = '8aLgM+jzw2KMZIRtm9+jSKzHaSG+9EGS6ruVN0j7t1s=';

    /**
     * What to do about a MySQL database. `laravel new --database=mysql` switches .env over only after this installer
     * has finished, then migrates at once, so the database has to exist by then. It names it after the folder.
     */
    public static function databaseHint(string $base): string
    {
        $database = str_replace('-', '_', strtolower(basename($base)));

        return "Memakai MySQL? Buat dulu database `{$database}`, jangan menunggu pemasangan selesai (CREATE DATABASE {$database}). Setelah selesai isi datanya: php artisan db:seed";
    }

    /**
     * Kit config: land on the dashboard, let the permissions of kit roles open the Gates (Superadmin: all), and give
     * the Pengguna and Peran screens their own abilities, which is what the starter menu asks for. With kit roles, the
     * design and integrations pages get their own too, so only a Superadmin holds it until someone grants it.
     */
    public static function kitConfig(string $contents, bool $access = true): string
    {
        if ($access) {
            $contents = str_replace(
                ["'menu_ability' => null,", "'audit_ability' => null,", "'mail_ability' => null,", "'design_ability' => null,", "'health_ability' => null,", "'api_ability' => null,"],
                ["'menu_ability' => 'lir-kit.menu',", "'audit_ability' => 'lir-kit.audit',", "'mail_ability' => 'lir-kit.mail',", "'design_ability' => 'lir-kit.design',", "'health_ability' => 'lir-kit.health',", "'api_ability' => 'lir-kit.api',"],
                $contents,
            );
        }

        // The application's own permissions get a file of their own, which keeps this one readable.
        $contents = str_replace("'permissions' => [],", "'permissions' => is_file(__DIR__.'/permissions.php') ? require __DIR__.'/permissions.php' : [],", $contents);

        // A new application has nothing to collide with, so its tables carry no prefix.
        $contents = (string) preg_replace_callback(
            "/'tables' => \[.*?\]/s",
            fn (array $block) => str_replace("=> 'lir_", "=> '", $block[0]),
            $contents,
            1,
        );

        // The same defaults as env() writes to .env, so a server whose .env lacks them behaves the same.
        return str_replace(
            ["env('LIR_REGISTER_GATE', false)", "'redirect_after_login' => '/',", "'users_ability' => null,", "'roles_ability' => null,", "env('LIR_TENANTS', false)", "env('LIR_SUBSCRIPTION', true)", "env('LIR_LICENSE_SERVER_URL')", "env('LIR_LICENSE_PUBLIC_KEY')", "env('LIR_LICENSE_ENFORCE', false)"],
            ["env('LIR_REGISTER_GATE', true)", "'redirect_after_login' => '/dashboard',", "'users_ability' => 'lir-kit.users',", "'roles_ability' => 'lir-kit.roles',", "env('LIR_TENANTS', true)", "env('LIR_SUBSCRIPTION', false)", "env('LIR_LICENSE_SERVER_URL', '".self::LICENSE_SERVER_URL."')", "env('LIR_LICENSE_PUBLIC_KEY', '".self::LICENSE_PUBLIC_KEY."')", "env('LIR_LICENSE_ENFORCE', true)"],
            $contents,
        );
    }

    /**
     * The starter menu without its example report page, which a new application does not have.
     */
    public static function navigation(string $contents): string
    {
        return (string) preg_replace(
            ["/\R[^\r\n]*href: '\/reports'[^\r\n]*/", "/\R[ \t]*'\/reports': '[^']*',/", "/\R[ \t]*FileTextIcon,/"],
            '',
            $contents,
        );
    }

    /**
     * The kit's name and Jakarta time where config/app.php still carries Laravel's own defaults.
     */
    public static function appConfig(string $contents): string
    {
        return str_replace(
            ["env('APP_NAME', 'Laravel')", "'timezone' => 'UTC',"],
            ["env('APP_NAME', 'LIR-KIT')", "'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),"],
            $contents,
        );
    }

    /**
     * The kit's name, Jakarta time, Indonesian, sign-in by password, companies on without subscriptions, the API and
     * webhooks written out as off, and the license lines written out empty and not enforced. What somebody already chose
     * stays. The time zone joins the other `APP_` lines; the kit's own lines are added as one block after a blank line.
     */
    public static function env(string $contents): string
    {
        $contents = (string) preg_replace('/^APP_LOCALE=.*?(\r?)$/m', 'APP_LOCALE=id$1', $contents);
        $contents = (string) preg_replace('/^APP_NAME="?Laravel"?(\r?)$/m', 'APP_NAME=LIR-KIT$1', $contents);

        if (preg_match('/^APP_TIMEZONE=/m', $contents) !== 1) {
            $contents = (string) preg_replace('/^(APP_[A-Z_]*=.*?)(\r?)$(?![\s\S]*^APP_)/m', "\$1\$2\nAPP_TIMEZONE=Asia/Jakarta\$2", $contents, 1, $count);

            if ($count === 0) {
                $contents = rtrim($contents)."\nAPP_TIMEZONE=Asia/Jakarta\n";
            }
        }

        $defaults = [
            'LIR_LOGIN_MODE' => 'password',
            'LIR_TENANTS' => 'true',
            'LIR_SUBSCRIPTION' => 'false',
            'LIR_API' => 'false',
            'LIR_WEBHOOKS' => 'false',
            'LIR_LICENSE_SERVER_URL' => '',
            'LIR_LICENSE_PUBLIC_KEY' => '',
            'LIR_LICENSE_ENFORCE' => 'false',
        ];

        $missing = [];

        foreach ($defaults as $key => $value) {
            if (preg_match("/^{$key}=/m", $contents) !== 1) {
                $missing[] = "{$key}={$value}";
            }
        }

        if ($missing === []) {
            return $contents;
        }

        $separator = preg_match('/^LIR_[A-Z_]*=.*\s*\z/m', $contents) === 1 ? "\n" : "\n\n";

        return rtrim($contents).$separator.implode("\n", $missing)."\n";
    }
}
