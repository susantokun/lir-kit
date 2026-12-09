<?php

namespace Lir\Kit\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Mengubah aplikasi Laravel baru yang polos (dibuat tanpa starter kit) menjadi aplikasi Inertia + React + shadcn
 * (Base UI) dengan Fortify, siap untuk kit. Dipakai `lir-kit:install --fresh`. Semua di sini hanya membaca atau
 * menulis ulang berkas dan teks; perintahnya yang menjalankan Composer, npm, dan artisan.
 */
final class FreshSetup
{
    /**
     * Paket yang dibutuhkan frontend. Menggantikan versi apa pun yang tercantum di aplikasi polos.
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
     * Berkas aplikasi polos yang digantikan pemasangan baru.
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
     * Nama tabel kit dengan dan tanpa prefix, untuk tabel yang dibuat migrasi sebelum config ditulis.
     *
     * @return array<string, string> nama berprefix => nama polos
     */
    public static function tableRenames(): array
    {
        $names = (require dirname(__DIR__, 2).'/config/lir-kit.php')['tables'];

        return collect($names)->mapWithKeys(fn (string $name) => [$name => Str::after($name, 'lir_')])->all();
    }

    /**
     * Alasan aplikasi ini tidak bisa dipasang; kosong bila tampak masih polos.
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
     * Menyalin stubs/fresh ke aplikasi.
     *
     * @param  list<string>  $except  berkas yang ditunda, relatif ke aplikasi
     * @return list<string> berkas yang ditulis, relatif ke aplikasi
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

        // Passkey bukan bagian halaman kit.
        $files->delete($files->glob("{$basePath}/database/migrations/*_create_passkeys_table.php"));
        // Kolom two-factor Fortify ada di satu migrasi yang ditambahkan stub untuk tabel users.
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
     * Passkey mati, tanpa pendaftaran terbuka (orang diundang dari layar Pengguna), verifikasi email menyala, dan beranda
     * di dashboard.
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
     * bootstrap/app.php dengan middleware Inertia di grup web dan .env yang aman dibaca bersamaan di Apache Windows; null
     * bila bentuknya tidak dikenali.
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

        return $count === 1 ? self::isolateEnv($patched) : null;
    }

    /**
     * Apache mod_php di Windows (Laragon, XAMPP) melayani semua permintaan dalam satu proses, sedangkan putenv() berlaku
     * untuk seluruh proses: permintaan yang bersamaan bisa membaca APP_KEY kosong. PHP lain tetap membaca env proses.
     */
    private static function isolateEnv(string $contents): string
    {
        $guard = <<<'PHP'
            // Apache mod_php di Windows melayani semua permintaan dalam satu proses: isi .env lewat putenv() saling menimpa,
            // dan APP_KEY sesaat terbaca kosong. Tanpa putenv, tiap permintaan memegang nilainya sendiri.
            if (PHP_ZTS && PHP_SAPI === 'apache2handler') {
                \Illuminate\Support\Env::disablePutenv();
            }


            PHP;

        return (string) preg_replace_callback('/^return Application::configure\(/m', fn (array $match) => $guard.$match[0], $contents, 1);
    }

    /** Portal lisensi penerbit dan public key produk ini: aplikasi baru berlisensi sejak awal. */
    public const LICENSE_SERVER_URL = 'https://license.susantokun.com';

    public const LICENSE_PUBLIC_KEY = '8aLgM+jzw2KMZIRtm9+jSKzHaSG+9EGS6ruVN0j7t1s=';

    /**
     * Langkah untuk MySQL. `laravel new --database=mysql` baru mengganti .env setelah pemasangan ini selesai, jadi data awal
     * masuk ke SQLite dan MySQL masih kosong sampai di-seed. Nama database mengikuti nama folder, seperti installer Laravel.
     */
    public static function databaseHint(string $base): string
    {
        $database = str_replace('-', '_', strtolower(basename($base)));

        return "Memakai MySQL (database `{$database}`)? Isi DB_* di .env bila belum, lalu php artisan migrate --seed (data awal di atas masuk ke SQLite).";
    }

    /**
     * Langkah yang tersisa setelah pemasangan. Cara menjalankan aplikasi dan akun demo sudah tampil di ringkasannya.
     * Petunjuk MySQL hanya bila pemasangan masuk ke SQLite (seperti pada `laravel new`).
     *
     * @return list<string>
     */
    public static function nextSteps(string $base, bool $demo, bool $access, bool $sqlite = true): array
    {
        return array_values(array_filter([
            $access ? 'Buat akun Anda sendiri: php artisan lir-kit:grant email-anda (akunnya dibuat bila belum ada).' : null,
            $access ? null : "Definisikan Gate::define('lir-kit.manage', ...) di AppServiceProvider (tanpa ini pengaturan tertutup).",
            $demo ? 'Hapus semua akun @example.com sebelum aplikasi dipakai sungguhan.' : null,
            'Pendaftaran umum tertutup; buka dengan Features::registration() di config/fortify.php.',
            $sqlite ? self::databaseHint($base) : null,
        ]));
    }

    /**
     * Config kit: mendarat di dashboard, hak peran kit membuka Gate (Superadmin: semua), dan layar Pengguna serta Peran
     * punya ability sendiri, sesuai permintaan menu starter. Dengan peran kit, halaman desain, antrean, integrasi, dan
     * dokumentasi juga punya ability sendiri, jadi hanya Superadmin yang memegangnya sampai ada yang memberikannya.
     */
    public static function kitConfig(string $contents, bool $access = true): string
    {
        if ($access) {
            $contents = str_replace(
                ["'menu_ability' => null,", "'audit_ability' => null,", "'mail_ability' => null,", "'design_ability' => null,", "'health_ability' => null,", "'queue_ability' => null,", "'docs_ability' => null,", "'changelog_ability' => null,"],
                ["'menu_ability' => 'lir-kit.menu',", "'audit_ability' => 'lir-kit.audit',", "'mail_ability' => 'lir-kit.mail',", "'design_ability' => 'lir-kit.design',", "'health_ability' => 'lir-kit.health',", "'queue_ability' => 'lir-kit.queue',", "'docs_ability' => 'lir-kit.docs',", "'changelog_ability' => 'lir-kit.changelog',"],
                $contents,
            );
        }

        // Hak milik aplikasi punya berkas sendiri, agar berkas ini tetap mudah dibaca.
        $contents = str_replace("'permissions' => [],", "'permissions' => is_file(__DIR__.'/permissions.php') ? require __DIR__.'/permissions.php' : [],", $contents);

        // Aplikasi baru tidak punya apa pun yang bisa bertabrakan, jadi tabelnya tanpa prefix.
        $contents = (string) preg_replace_callback(
            "/'tables' => \[.*?\]/s",
            fn (array $block) => str_replace("=> 'lir_", "=> '", $block[0]),
            $contents,
            1,
        );

        // Default yang sama dengan yang ditulis env() ke .env, agar server yang .env-nya tidak lengkap berperilaku sama.
        return str_replace(
            ["env('LIR_REGISTER_GATE', false)", "'redirect_after_login' => '/',", "'users_ability' => null,", "'roles_ability' => null,", "env('LIR_TENANTS', false)", "env('LIR_LICENSE_SERVER_URL')", "env('LIR_LICENSE_PUBLIC_KEY')", "env('LIR_LICENSE_ENFORCE', false)"],
            ["env('LIR_REGISTER_GATE', true)", "'redirect_after_login' => '/dashboard',", "'users_ability' => 'lir-kit.users',", "'roles_ability' => 'lir-kit.roles',", "env('LIR_TENANTS', true)", "env('LIR_LICENSE_SERVER_URL', '".self::LICENSE_SERVER_URL."')", "env('LIR_LICENSE_PUBLIC_KEY', '".self::LICENSE_PUBLIC_KEY."')", "env('LIR_LICENSE_ENFORCE', true)"],
            $contents,
        );
    }

    /**
     * Menu starter tanpa halaman contoh laporan, yang tidak dimiliki aplikasi baru.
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
     * Nama kit dan waktu Jakarta bila config/app.php masih berisi default Laravel.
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
     * Nama kit, waktu Jakarta, Bahasa Indonesia, baris lisensi kosong tanpa penegakan, dan langganan mati. Masuk dengan kata
     * sandi dan perusahaan sudah bawaan config, jadi tidak ditulis. Pilihan yang sudah ada tetap. Zona waktu
     * bergabung dengan baris `APP_` lain; baris kit ditambahkan sebagai satu blok setelah baris kosong.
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
            'LIR_LICENSE_SERVER_URL' => '',
            'LIR_LICENSE_PUBLIC_KEY' => '',
            'LIR_LICENSE_ENFORCE' => 'false',
            'LIR_SUBSCRIPTION' => 'false',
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
