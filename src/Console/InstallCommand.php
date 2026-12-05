<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Features;
use Lir\Kit\Support\FreshSetup;
use Lir\Kit\Support\StarterSetup;
use Lir\Kit\Support\ThemeColor;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Chooses which parts of the kit this application uses, then sets it up: writes `features` into config/lir-kit.php,
 * runs the migrations, copies the React components, and (when asked) the starter pages of the chosen parts.
 * Safe to run again: a file that exists is never overwritten without --force, and the choice can be changed later.
 */
class InstallCommand extends Command
{
    protected $signature = 'lir-kit:install
        {--only= : Bagian yang dipasang, dipisah koma (otp,mail,menu,access,audit,site,license,locale,design,sso,sessions,health)}
        {--all : Pasang semua bagian}
        {--color= : Warna utama (blue,green,teal,violet,rose,red,orange, "#rrggbb", atau default)}
        {--username : Terbitkan migrasi kolom username untuk masuk dengan username}
        {--phone : Terbitkan migrasi kolom nomor telepon}
        {--starter : Terbitkan halaman starter untuk bagian yang dipilih}
        {--no-migrate : Jangan jalankan migrasi}
        {--no-js : Jangan salin komponen React}
        {--force : Timpa berkas yang sudah ada (komponen dan halaman starter)}
        {--fresh : Siapkan aplikasi Laravel baru tanpa starter kit: Inertia, React, shadcn Base UI, Fortify, dan kit}
        {--no-steps : Jangan tampilkan daftar langkah manual}
        {--no-demo : Bersama --fresh: jangan buat akun demo}';

    protected $description = 'Pilih bagian lir-kit yang dipakai, lalu pasang (config, migrasi, komponen, starter).';

    /**
     * The starter pages (relative to stubs/starter/js) every application gets, and the ones that belong to one part.
     *
     * @var array<string, list<string>>
     */
    public const STARTER = [
        '*' => [
            'pages/auth/login.tsx', 'pages/auth/forgot-password.tsx', 'pages/auth/reset-password.tsx',
            'pages/auth/two-factor-challenge.tsx', 'pages/auth/verify-email.tsx', 'pages/auth/confirm-password.tsx',
            'pages/settings/companies.tsx', 'pages/settings/company.tsx', 'pages/settings/subscription.tsx', 'pages/settings/integrations/api.tsx', 'pages/settings/profile.tsx', 'pages/settings/security.tsx', 'pages/settings/appearance.tsx',
            'layouts/app-layout.tsx', 'layouts/settings-page.tsx', 'config/brand.ts', 'config/nav.ts', 'config/account.ts',
        ],
        Features::OTP => ['pages/settings/login-method.tsx'],
        Features::MAIL => ['pages/settings/mail.tsx'],
        Features::MENU => ['pages/settings/menu.tsx'],
        Features::ACCESS => ['pages/access/users.tsx', 'pages/access/roles.tsx'],
        Features::AUDIT => ['pages/access/audit.tsx'],
        Features::SITE => ['pages/settings/site.tsx'],
        Features::LICENSE => ['pages/settings/license.tsx'],
        Features::DESIGN => ['pages/settings/design.tsx'],
        Features::HEALTH => ['pages/settings/system-health.tsx'],
    ];

    public function handle(Filesystem $files): int
    {
        if ($this->option('color') !== null && ThemeColor::normalize($this->option('color')) === null) {
            $this->components->error('Warna tidak dikenal. Pilihan: '.implode(', ', array_keys(ThemeColor::PRESETS)).', default, atau kode seperti "#1d4ed8".');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            return $this->fresh($files);
        }

        $chosen = $this->chosen();

        if ($chosen === null) {
            return self::FAILURE;
        }

        ['features' => $features, 'added' => $added] = Features::resolve($chosen);

        foreach ($added as $name) {
            $this->components->warn("Bagian \"{$name}\" ikut dipasang karena dibutuhkan bagian lain.");
        }

        if (! $this->writeConfig($files, $features)) {
            return self::FAILURE;
        }

        if (($color = $this->chosenColor()) !== null) {
            $this->writeColor($files, $color);
        }

        // The rest of this run sees the choice too.
        config(['lir-kit.features' => $features]);

        $this->table(['Bagian', 'Status'], collect(Features::ALL)->map(
            fn (string $label, string $name) => [$label, $features[$name] ? 'dipasang' : 'dimatikan'],
        )->values()->all());

        foreach (['username', 'phone'] as $column) {
            if ($this->option($column)) {
                $this->call('vendor:publish', ['--tag' => 'lir-kit-'.$column]);
            }
        }

        if (! $this->option('no-migrate')) {
            $this->call('migrate');
        }

        if (! $this->option('no-js')) {
            $this->call('vendor:publish', array_filter(['--tag' => 'lir-kit-js', '--force' => $this->option('force')]));
        }

        if ($this->wantsStarter()) {
            $this->publishStarter($files, $features);
        }

        if (! $this->option('no-steps')) {
            $this->nextSteps($features);
            $this->reportFrontendProblems();
        }

        return self::SUCCESS;
    }

    /**
     * Sets up a plain, new application from nothing. Refuses anything that already has work of its own, because it
     * rewrites core files (routes, User model, package.json, Vite config).
     */
    private function fresh(Filesystem $files): int
    {
        // `laravel new --using` runs the project scripts twice: do nothing now, the installer calls this again later.
        if (filter_var(getenv('LARAVEL_INSTALLER_DEFER_HOOKS'), FILTER_VALIDATE_BOOL)) {
            return self::SUCCESS;
        }

        $base = base_path();
        $problems = FreshSetup::problems($base, $this->laravel->version());

        if ($this->hasAccounts()) {
            $problems[] = 'Tabel users sudah berisi akun.';
        }

        if ($problems !== []) {
            $this->components->error('--fresh hanya untuk aplikasi Laravel baru tanpa starter kit:');
            $this->components->bulletList($problems);
            $this->line('  Untuk proyek yang sudah berjalan, jalankan tanpa --fresh (docs/PENERAPAN.md bagian B).');

            return self::FAILURE;
        }

        $this->components->warn('Berkas inti aplikasi akan ditulis ulang. Commit dulu supaya perubahannya bisa ditinjau.');
        // Said at the start, while there is still time: the install takes minutes.
        $this->components->warn(FreshSetup::databaseHint($base));

        if ($this->input->isInteractive() && ! confirm('Lanjutkan?', default: true)) {
            return self::FAILURE;
        }

        $only = (string) ($this->option('only') ?? implode(',', array_keys(Features::ALL)));

        $php = '"'.PHP_BINARY.'"';

        if (! class_exists(\Laravel\Fortify\Fortify::class) && ! $this->shell('composer require laravel/fortify --no-interaction')) {
            return self::FAILURE;
        }

        if (! $this->shell("{$php} artisan fortify:install --no-interaction")) {
            return self::FAILURE;
        }

        if (! $this->writeFreshFiles($files, $base)) {
            return self::FAILURE;
        }

        // A plain application has usually migrated already. Its users table is empty, so the migrations are taken
        // back and run again with the columns the kit's one carries.
        if ($this->hasPlainUsersTable() && ! $this->shell("{$php} artisan migrate:reset --force --no-interaction")) {
            return self::FAILURE;
        }

        $color = ThemeColor::normalize($this->option('color'));
        $install = "{$php} artisan lir-kit:install --only={$only} --starter --no-steps --no-interaction".($color === null ? '' : " --color=\"{$color}\"");

        foreach ([
            'npm install',
            'npx --yes shadcn@latest add '.implode(' ', StarterSetup::COMPONENTS).' --yes --overwrite',
            $install,
        ] as $command) {
            if (! $this->shell($command)) {
                return self::FAILURE;
            }
        }

        $files->put(config_path('lir-kit.php'), FreshSetup::kitConfig($files->get(config_path('lir-kit.php')), str_contains(",{$only},", ',access,')));
        $this->renameKitTables();
        $nav = resource_path('js/config/nav.ts');
        $files->put($nav, FreshSetup::navigation($files->get($nav)));
        // Last, because it loads routes/lir-kit-pages.php that the step above publishes.
        $files->copy(dirname(__DIR__, 2).'/stubs/fresh/routes/web.php', base_path('routes/web.php'));

        $accountConfig = resource_path('js/config/account.ts');
        $files->put($accountConfig, str_replace('avatar: null,', "avatar: '/profile/avatar',", $files->get($accountConfig)));

        $demo = $this->laravel->isLocal() && ! $this->option('no-demo');

        if ($demo && ! $this->shell("{$php} artisan db:seed --class=DemoSeeder --no-interaction")) {
            return self::FAILURE;
        }

        if (! $this->shell('npm run build')) {
            return self::FAILURE;
        }

        $this->components->info('Aplikasi siap. Langkah berikutnya:');
        $this->components->bulletList(array_filter([
            FreshSetup::databaseHint($base),
            'composer run dev, lalu buka /login.',
            $demo ? 'Akun demo (hanya lokal): superadmin@example.com / password. Hapus semua akun @example.com sebelum aplikasi dipakai sungguhan.' : 'Buat akun pertama, lalu: php artisan lir-kit:grant email-anda',
            'Pendaftaran umum tertutup; buka dengan Features::registration() di config/fortify.php.',
            str_contains(",{$only},", ',access,') ? null : "Definisikan Gate::define('lir-kit.manage', ...) di AppServiceProvider (tanpa ini pengaturan tertutup).",
        ]));

        return self::SUCCESS;
    }

    private function hasAccounts(): bool
    {
        try {
            return Schema::hasTable('users') && DB::table('users')->exists();
        } catch (Throwable) {
            // No database to look at yet.
            return false;
        }
    }

    private function hasPlainUsersTable(): bool
    {
        try {
            return Schema::hasTable('users') && ! Schema::hasColumn('users', 'ulid') && ! DB::table('users')->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A new application usually migrated once before the config said "no prefix": give those tables their plain names.
     */
    private function renameKitTables(): void
    {
        try {
            foreach (FreshSetup::tableRenames() as $old => $new) {
                if (Schema::hasTable($old) && ! Schema::hasTable($new)) {
                    Schema::rename($old, $new);
                }
            }
        } catch (Throwable $e) {
            $this->components->warn("Nama tabel kit belum diganti ({$e->getMessage()}). Jalankan: php artisan migrate:fresh");
        }
    }

    private function writeFreshFiles(Filesystem $files, string $base): bool
    {
        $bootstrap = FreshSetup::bootstrapApp($files->get("{$base}/bootstrap/app.php"));

        if ($bootstrap === null) {
            $this->components->error('bootstrap/app.php tidak dikenali; tidak ada berkas yang ditulis ulang.');

            return false;
        }

        FreshSetup::copyStubs($files, $base, except: ['routes/web.php']);
        FreshSetup::removeLeftovers($files, $base);
        $files->put("{$base}/bootstrap/app.php", $bootstrap);
        $files->put("{$base}/package.json", FreshSetup::packageJson($files->get("{$base}/package.json")));
        $files->put(config_path('fortify.php'), FreshSetup::fortifyConfig($files->get(config_path('fortify.php'))));

        if ($files->exists(config_path('app.php'))) {
            $files->put(config_path('app.php'), FreshSetup::appConfig($files->get(config_path('app.php'))));
        }

        foreach (["{$base}/.env", "{$base}/.env.example"] as $env) {
            if ($files->exists($env)) {
                $files->put($env, FreshSetup::env($files->get($env)));
            }
        }

        return true;
    }

    private function shell(string $command): bool
    {
        $this->components->info($command);
        // This process still carries the .env it started with, which --fresh rewrites; the next steps must read the file.
        $result = Process::path(base_path())->env(['APP_LOCALE' => false, 'APP_NAME' => false, 'APP_TIMEZONE' => false])->forever()->run($command, fn (string $type, string $output) => $this->output->write($output));

        if ($result->successful()) {
            return true;
        }

        $this->components->error("Perintah gagal: {$command}");
        $this->line('  Perbaiki penyebabnya, kembalikan proyek ke commit awal, lalu ulangi --fresh.');

        return false;
    }

    /**
     * The names chosen with --only/--all, or in the question; null when the input is not valid.
     *
     * @return list<string>|null
     */
    private function chosen(): ?array
    {
        if ($this->option('all')) {
            return array_keys(Features::ALL);
        }

        if (($only = $this->option('only')) !== null) {
            $names = array_values(array_filter(array_map('trim', explode(',', (string) $only))));
            $unknown = array_diff($names, array_keys(Features::ALL));

            if ($unknown !== []) {
                $this->components->error('Bagian tidak dikenal: '.implode(', ', $unknown).'. Pilihan: '.implode(', ', array_keys(Features::ALL)).'.');

                return null;
            }

            return $names;
        }

        if (! $this->input->isInteractive()) {
            return array_keys(Features::ALL);
        }

        $current = Features::all();

        return array_values(multiselect(
            label: 'Bagian lir-kit mana yang ingin dipakai?',
            options: Features::ALL,
            default: array_keys(array_filter($current)),
            hint: 'Spasi untuk memilih, Enter untuk lanjut. Bisa diubah lagi dengan menjalankan perintah ini.',
        ));
    }

    /**
     * The color from --color, or from the question; null leaves the setting as it is (also without anyone to ask).
     */
    private function chosenColor(): ?string
    {
        if ($this->option('color') !== null) {
            return ThemeColor::normalize($this->option('color'));
        }

        if (! $this->input->isInteractive() || $this->option('all') || $this->option('only') !== null) {
            return null;
        }

        $current = ThemeColor::configured() ?? ThemeColor::DEFAULT;
        $options = [ThemeColor::DEFAULT => 'Bawaan (warna dari CSS aplikasi)'];

        foreach (ThemeColor::PRESETS as $name => $hex) {
            $options[$name] = ucfirst($name).' ('.$hex.')';
        }

        $options['custom'] = 'Kode warna sendiri';

        $choice = (string) select(
            label: 'Warna utama aplikasi?',
            options: $options,
            default: isset($options[$current]) ? $current : 'custom',
            scroll: count($options),
            hint: 'Admin masih bisa menggantinya di Pengaturan > Desain.',
        );

        if ($choice === 'custom') {
            $choice = text(
                label: 'Kode warna',
                placeholder: '#1d4ed8',
                default: str_starts_with($current, '#') ? $current : '',
                validate: fn (string $value) => str_starts_with($value, '#') && ThemeColor::normalize($value) !== null ? null : 'Tulis seperti #1d4ed8.',
            );
        }

        return ThemeColor::normalize($choice);
    }

    private function writeColor(Filesystem $files, string $color): void
    {
        $path = config_path('lir-kit.php');
        $updated = self::applyColorToConfig($files->get($path), $color);

        if ($updated === null) {
            $this->components->warn("Warna belum disimpan. Tambahkan ke .env: LIR_THEME_COLOR=\"{$color}\"");

            return;
        }

        $files->put($path, $updated);
        config(['lir-kit.design.color' => $color]);
        $this->components->info("config/lir-kit.php: warna utama \"{$color}\" disimpan (LIR_THEME_COLOR di .env tetap didahulukan).");
    }

    /**
     * The config file's text with the design color set (the line, or the whole `design` group, is added when a config
     * published earlier has none); null when the text is not a config array it can go into. LIR_THEME_COLOR keeps winning.
     */
    public static function applyColorToConfig(string $contents, string $color): ?string
    {
        $color = ThemeColor::normalize($color);

        if ($color === null) {
            return null;
        }

        $line = "'color' => env('LIR_THEME_COLOR', '{$color}'),";
        $existing = "/'color'\s*=>\s*env\('LIR_THEME_COLOR'[^\r\n]*,/";

        if (preg_match($existing, $contents) === 1) {
            return preg_replace_callback($existing, fn () => $line, $contents, 1);
        }

        if (preg_match("/'design'\s*=>\s*\[\R/", $contents) === 1) {
            return preg_replace_callback("/'design'\s*=>\s*\[\R/", fn (array $m) => $m[0].'        '.$line."\n", $contents, 1);
        }

        if (preg_match('/return \[\R/', $contents) === 1) {
            return preg_replace_callback('/return \[\R/', fn (array $m) => $m[0]."    'design' => [\n        {$line}\n    ],\n\n", $contents, 1);
        }

        return null;
    }

    private function wantsStarter(): bool
    {
        if ($this->option('starter')) {
            return true;
        }

        return $this->input->isInteractive() && confirm('Terbitkan halaman starter (login, pengaturan, layout) untuk bagian yang dipilih?', default: true);
    }

    /**
     * @param  array<string, bool>  $features
     */
    private function writeConfig(Filesystem $files, array $features): bool
    {
        $path = config_path('lir-kit.php');

        if (! $files->exists($path)) {
            $this->callSilent('vendor:publish', ['--tag' => 'lir-kit-config']);
        }

        if (! $files->exists($path)) {
            $this->components->error('config/lir-kit.php tidak bisa dibuat. Jalankan: php artisan vendor:publish --tag=lir-kit-config');

            return false;
        }

        $updated = self::applyToConfig($files->get($path), $features);

        if ($updated === null) {
            $this->components->error('config/lir-kit.php tidak dikenali. Tambahkan sendiri: '.self::renderBlock($features, false));

            return false;
        }

        $files->put($path, $updated);
        $this->components->info('config/lir-kit.php: bagian yang dipakai disimpan.');

        return true;
    }

    /**
     * The config file's text with the `features` block set to these values (added when the file has none yet); null when
     * the text is not a config array the block can go into.
     *
     * @param  array<string, bool>  $features
     */
    public static function applyToConfig(string $contents, array $features): ?string
    {
        if (preg_match("/'features'\s*=>\s*\[[^\]]*\],/s", $contents) === 1) {
            return preg_replace_callback("/'features'\s*=>\s*\[[^\]]*\],/s", fn () => self::renderBlock($features, false), $contents, 1);
        }

        if (preg_match('/return \[\R/', $contents) === 1) {
            return preg_replace_callback('/return \[\R/', fn (array $m) => $m[0].self::renderBlock($features, true)."\n\n", $contents, 1);
        }

        return null;
    }

    /**
     * @param  array<string, bool>  $features
     */
    public static function renderBlock(array $features, bool $indentFirst): string
    {
        $lines = ["'features' => ["];
        foreach ($features as $name => $on) {
            $lines[] = "        '{$name}' => ".($on ? 'true' : 'false').',';
        }
        $lines[] = '    ],';

        return ($indentFirst ? '    ' : '').implode("\n", $lines);
    }

    /**
     * Copies the starter pages that belong to the chosen parts (the files every application gets, plus one set per part).
     *
     * @param  array<string, bool>  $features
     */
    private function publishStarter(Filesystem $files, array $features): void
    {
        $source = dirname(__DIR__, 2).'/stubs/starter';
        $copied = 0;
        $skipped = 0;

        $list = self::STARTER['*'];
        foreach (self::STARTER as $name => $pages) {
            if ($name !== '*' && ($features[$name] ?? false)) {
                $list = [...$list, ...$pages];
            }
        }

        $copy = function (string $from, string $to) use ($files, &$copied, &$skipped): bool {
            if ($files->exists($to) && ! $this->option('force')) {
                $skipped++;

                return false;
            }

            $files->ensureDirectoryExists(dirname($to));
            $files->copy($from, $to);
            $copied++;

            return true;
        };

        foreach ($list as $page) {
            if ($copy("{$source}/js/{$page}", resource_path("js/{$page}")) && $page === 'config/account.ts') {
                $this->adaptAccountEndpoints($files, resource_path("js/{$page}"));
            }
        }

        $copy("{$source}/css/lir-kit-starter.css", resource_path('css/lir-kit-starter.css'));
        $copy("{$source}/routes/lir-kit-pages.php", base_path('routes/lir-kit-pages.php'));

        $this->components->info("Starter: {$copied} berkas disalin, {$skipped} dilewati karena sudah ada (pakai --force untuk menimpa).");

        if ($skipped > 0) {
            $this->components->warn('Halaman yang dilewati masih versi lama. Bila belum pernah Anda ubah (proyek baru), commit dulu lalu ulangi dengan --starter --force.');
        }
    }

    /**
     * Points the account pages at the routes this application has.
     */
    private function adaptAccountEndpoints(Filesystem $files, string $path): void
    {
        $routes = [];

        foreach ($this->laravel->make(Router::class)->getRoutes()->getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $routes[] = $method.' '.$route->uri();
            }
        }

        $endpoints = StarterSetup::accountEndpoints($routes);
        $updated = StarterSetup::applyToAccountConfig($files->get($path), $endpoints);

        if ($updated !== null) {
            $files->put($path, $updated);
            $this->components->info("config/account.ts: profil ke {$endpoints['profile'][1]}, kata sandi ke {$endpoints['password'][1]}"
                .($endpoints['avatar'] === null ? '; foto profil disembunyikan karena belum ada rute POST profile/avatar.' : '.'));
        }
    }

    private function reportFrontendProblems(): void
    {
        $problems = StarterSetup::frontendProblems(base_path());

        if ($problems === []) {
            return;
        }

        $this->newLine();
        $this->components->warn('Selesaikan ini sebelum build, atau tampilan kit tidak berjalan (docs/PENERAPAN.md, langkah A0):');

        foreach ($problems as $problem) {
            $this->line('  - '.$problem);
        }
    }

    /**
     * What is left to do by hand, for the parts that were chosen.
     *
     * @param  array<string, bool>  $features
     */
    private function nextSteps(array $features): void
    {
        $steps = [
            "Gate::define('lir-kit.manage', ...) di AppServiceProvider::boot() (tanpa ini pengaturan tertutup, 403).",
            "Bagikan ke halaman (middleware Inertia): 'features' => fn () => \\Lir\\Kit\\LirKit::features(), dan 'permissions' => fn () => \\Lir\\Kit\\LirKit::permissions(\$request->user()).",
        ];

        if ($features[Features::OTP]) {
            $steps[] = 'Login OTP: gabungkan \\Lir\\Kit\\LirKit::loginProps($request) ke halaman login dan pasang EnsurePasswordLoginAllowed (README bagian 4).';
        }

        if ($features[Features::MENU]) {
            $steps[] = "Editor menu: bagikan 'menuOverrides' => fn () => \\Lir\\Kit\\LirKit::menuOverrides() (README bagian 6).";
        }

        if ($features[Features::ACCESS]) {
            $steps[] = 'Pengguna dan peran: pakai trait \\Lir\\Kit\\Concerns\\HasLirRoles di model User, lalu php artisan lir-kit:grant email@anda.co.id.';
        }

        if ($features[Features::AUDIT]) {
            $steps[] = "Log audit: jadwalkan Schedule::command('lir-kit:audit-verify')->dailyAt('03:00').";
        }

        if ($features[Features::SITE]) {
            $steps[] = "Situs: bagikan 'site' => fn () => \\Lir\\Kit\\LirKit::site().";
        }

        if ($features[Features::LICENSE]) {
            $steps[] = 'License: isi LIR_LICENSE_SERVER_URL dan LIR_LICENSE_PUBLIC_KEY di .env bila dipakai (README bagian 6d).';
        }

        if ($features[Features::SESSIONS]) {
            $steps[] = 'Sesi: bila ingin satu akun satu perangkat, pasang \\Lir\\Kit\\Http\\Middleware\\EnsureSingleSession di pipeline login Fortify (README bagian 4b).';
        }

        if ($this->option('username')) {
            $steps[] = 'Username: pakai Fortify::authenticateUsing() dengan LirKit::attemptLogin() (README bagian 4c).';
            $steps[] = 'Akun yang sudah ada: php artisan lir-kit:usernames (memberi username bawaan dari email).';
        }

        if ($this->option('phone')) {
            $steps[] = 'Nomor telepon: jalankan migrate; isiannya langsung muncul di layar Pengguna (README bagian 4c).';
        }

        if ($features[Features::SSO]) {
            $steps[] = 'SSO (bila dipakai): atur di Pengaturan > Metode Masuk atau LIR_SSO_* di .env, lalu tampilkan tombolnya di halaman masuk (README bagian 4a).';
        }

        if ($features[Features::LOCALE]) {
            $steps[] = "Bahasa: bagikan 'lirLocale' => fn () => \\Lir\\Kit\\LirKit::locale() (README bagian 6e).";
        }

        if (is_file(base_path('routes/lir-kit-pages.php'))) {
            $steps[] = "Rute halaman starter: tambahkan require __DIR__.'/lir-kit-pages.php'; di routes/web.php.";
        }

        $steps[] = 'Bila config di-cache: php artisan config:clear. Lalu build frontend (pnpm run build).';

        $this->newLine();
        $this->components->info('Langkah yang masih perlu Anda kerjakan:');
        foreach ($steps as $i => $step) {
            $this->line('  '.($i + 1).'. '.$step);
        }
    }
}
