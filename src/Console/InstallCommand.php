<?php

namespace Lir\Kit\Console;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Console\View\TaskResult;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Features;
use Lir\Kit\Support\FreshSetup;
use Lir\Kit\Support\McpServers;
use Lir\Kit\Support\MissingDatabase;
use Lir\Kit\Support\PwaIcons;
use Lir\Kit\Support\StarterSetup;
use Lir\Kit\Support\ThemeColor;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Memilih bagian kit yang dipakai aplikasi ini, lalu memasangnya: menulis `features` ke config/lir-kit.php, menjalankan
 * migrasi, menyalin komponen React, dan (bila diminta) halaman starter untuk bagian yang dipilih.
 * Aman dijalankan ulang: berkas yang sudah ada tidak pernah ditimpa tanpa --force, dan pilihan bisa diubah nanti.
 */
class InstallCommand extends Command
{
    protected $signature = 'lir-kit:install
        {--only= : Bagian yang dipasang, dipisah koma (otp,mail,menu,access,audit,site,pwa,license,locale,design,sso,sessions,health,notifications,integrations,commands,docs)}
        {--all : Pasang semua bagian}
        {--color= : Warna utama (blue,green,teal,violet,rose,red,orange, "#rrggbb", atau default)}
        {--username : Terbitkan migrasi kolom username untuk masuk dengan username}
        {--phone : Terbitkan migrasi kolom nomor telepon}
        {--starter : Terbitkan halaman starter untuk bagian yang dipilih}
        {--realtime : Lonceng notifikasi menyala seketika lewat Laravel Reverb (butuh install:broadcasting --reverb)}
        {--no-migrate : Jangan jalankan migrasi}
        {--no-js : Jangan salin komponen React}
        {--force : Timpa berkas yang sudah ada (komponen dan halaman starter)}
        {--fresh : Siapkan aplikasi Laravel baru tanpa starter kit: Inertia, React, shadcn Base UI, Fortify, dan kit}
        {--no-steps : Jangan tampilkan daftar langkah manual}
        {--no-demo : Bersama --fresh: jangan buat akun demo}
        {--create-database : Buat database koneksi bawaan tanpa bertanya bila belum ada}';

    protected $description = 'Pilih bagian lir-kit yang dipakai, lalu pasang (config, migrasi, komponen, starter).';

    /**
     * Halaman starter (relatif ke stubs/starter/js) yang didapat semua aplikasi, dan yang milik satu bagian.
     *
     * @var array<string, list<string>>
     */
    public const STARTER = [
        '*' => [
            'pages/auth/login.tsx', 'pages/auth/forgot-password.tsx', 'pages/auth/reset-password.tsx',
            'pages/auth/two-factor-challenge.tsx', 'pages/auth/verify-email.tsx', 'pages/auth/confirm-password.tsx', 'pages/auth/email-change.tsx', 'pages/errors/error.tsx',
            'pages/settings/companies.tsx', 'pages/settings/company.tsx', 'pages/settings/subscription.tsx', 'pages/settings/profile.tsx', 'pages/settings/security.tsx', 'pages/settings/appearance.tsx',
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
        Features::HEALTH => ['pages/settings/system-health.tsx', 'pages/settings/queue-monitor.tsx'],
        Features::INTEGRATIONS => ['pages/settings/integrations/api.tsx', 'pages/settings/integrations/notifications.tsx', 'pages/settings/integrations/payment.tsx'],
        Features::COMMANDS => ['pages/settings/commands.tsx'],
        Features::DOCS => ['pages/settings/docs.tsx'],
    ];

    /** Nomor langkah yang sedang berjalan dan jumlahnya, untuk "2/6 Memasang paket npm". */
    private int $step = 0;

    private int $steps = 0;

    /** Keluaran perintah langkah yang sedang berjalan, ditampilkan bila langkahnya gagal. */
    private string $stepOutput = '';

    /**
     * Catatan dari langkah yang sudah berjalan, ditampilkan sesudah semua langkah agar baris langkah tetap rapi.
     *
     * @var list<array{0: 'info'|'warn', 1: string}>
     */
    private array $notes = [];

    public function handle(Filesystem $files): int
    {
        if ($this->option('color') !== null && ThemeColor::normalize($this->option('color')) === null) {
            $this->components->error('Warna tidak dikenal. Pilihan: '.implode(', ', array_keys(ThemeColor::PRESETS)).', default, atau kode seperti "#1d4ed8".');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            return $this->fresh($files);
        }

        $this->newLine();
        $this->line('  <options=bold>lir-kit</> · memasang ke proyek ini');

        if (! $this->option('no-migrate') && ! $this->ensureDatabase()) {
            return self::FAILURE;
        }

        $chosen = $this->chosen();

        if ($chosen === null) {
            return self::FAILURE;
        }

        ['features' => $features, 'added' => $added] = Features::resolve($chosen);

        foreach ($added as $name) {
            $this->components->warn("Bagian \"{$name}\" ikut dipasang karena dibutuhkan bagian lain.");
        }

        $color = $this->chosenColor();
        $realtime = $this->chosenRealtime($features);
        $starter = $this->wantsStarter();
        $pwa = $features[Features::PWA] ?? false;
        // Di production migrate meminta konfirmasi, jadi tidak bisa berjalan di dalam baris langkah.
        $migrateInStep = ! $this->option('no-migrate') && ! $this->laravel->isProduction();
        $this->steps = 2 + (int) $migrateInStep + (int) ! $this->option('no-js') + (int) $starter + (int) $pwa;
        $this->newLine();

        $done = $this->step('Menyimpan pilihan di config/lir-kit.php', function () use ($files, $features, $color, $realtime): bool {
            if (! $this->writeConfig($files, $features)) {
                return false;
            }

            if ($color !== null) {
                $this->writeColor($files, $color);
            }

            if ($realtime !== null) {
                $this->writeRealtime($files, $realtime);
            }

            foreach (['username', 'phone'] as $column) {
                if ($this->option($column)) {
                    $this->captured('vendor:publish', ['--tag' => 'lir-kit-'.$column]);
                }
            }

            return true;
        });

        // Sisa proses ini juga melihat pilihannya.
        config(['lir-kit.features' => $features]);

        $done = $done && (! $migrateInStep || $this->step('Migrasi database', fn (): bool => $this->captured('migrate')));

        if ($done && ! $this->option('no-migrate') && ! $migrateInStep) {
            $done = $this->call('migrate') === self::SUCCESS;
        }

        $done = $done
            && ($this->option('no-js') || $this->step('Menyalin komponen React ke resources/js/lir-kit', fn (): bool => $this->captured(
                'vendor:publish',
                array_filter(['--tag' => 'lir-kit-js', '--force' => $this->option('force')]),
            )))
            && (! $starter || $this->step('Menyalin halaman starter', function () use ($files, $features): bool {
                $this->publishStarter($files, $features);

                return true;
            }))
            && (! $pwa || $this->step('Menyiapkan ikon install (PWA)', fn (): bool => $this->publishPwaIcons($files)))
            && $this->step('Menyiapkan asisten AI (.mcp.json)', function (): bool {
                $this->installMcpServers();

                return true;
            });

        if (! $done) {
            return self::FAILURE;
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=green>Dipasang</>', implode(', ', array_keys(array_filter($features))));
        $off = array_keys(array_filter($features, fn (bool $on): bool => ! $on));

        if ($off !== []) {
            $this->components->twoColumnDetail('<fg=gray>Dimatikan</>', implode(', ', $off));
        }

        foreach ($this->notes as [$type, $note]) {
            $this->components->{$type}($note);
        }

        if (! $this->option('no-steps')) {
            $this->nextSteps($features);
            $this->reportFrontendProblems();
        }

        return self::SUCCESS;
    }

    /**
     * Menjalankan perintah artisan dengan keluarannya ditampung untuk langkah yang sedang berjalan.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function captured(string $command, array $arguments = []): bool
    {
        $buffer = new BufferedOutput;
        $code = $this->runCommand($command, $arguments, $buffer);
        $this->stepOutput .= $buffer->fetch();

        return $code === self::SUCCESS;
    }

    /**
     * Memastikan database koneksi bawaan sudah ada sebelum pemasangan mengubah apa pun. Bila belum, menawarkan untuk membuatnya
     * (`--create-database` membuatnya tanpa bertanya); tanpa interaksi berhenti dengan petunjuk, alih-alih gagal di tengah migrasi.
     */
    private function ensureDatabase(): bool
    {
        $database = app(MissingDatabase::class);
        $connection = (string) config('database.default');

        try {
            $missing = $database->name();
        } catch (Throwable $e) {
            $this->components->error("Tidak bisa terhubung ke database (koneksi {$connection}): {$e->getMessage()}");
            $this->line('  Periksa DB_HOST, DB_PORT, DB_USERNAME, dan DB_PASSWORD di .env, pastikan server database berjalan, lalu ulangi.');

            return false;
        }

        if ($missing === null) {
            return true;
        }

        $this->components->warn("Database `{$missing}` belum ada di koneksi {$connection}.");

        if (! $this->option('create-database') && ! $this->input->isInteractive()) {
            $this->components->error('Pemasangan dihentikan sebelum mengubah apa pun. Buat databasenya dulu (atau tambahkan --create-database), lalu ulangi perintah ini.');

            return false;
        }

        if (! $this->option('create-database') && ! confirm('Buat database itu sekarang?', default: true)) {
            $this->components->info('Pemasangan dibatalkan. Tidak ada yang diubah.');

            return false;
        }

        try {
            $database->create();
        } catch (Throwable $e) {
            $this->components->error("Database `{$missing}` gagal dibuat: {$e->getMessage()}");

            return false;
        }

        $this->components->info("Database `{$missing}` dibuat.");

        return true;
    }

    /**
     * Menambahkan server MCP kit ke `.mcp.json` proyek untuk asisten AI. Dilewati di production: berkasnya milik repo proyek.
     */
    private function installMcpServers(): void
    {
        if ($this->laravel->isProduction()) {
            return;
        }

        $added = app(McpServers::class)->ensure();

        if ($added === null) {
            $this->notes[] = ['warn', '.mcp.json bukan JSON yang valid, jadi server MCP kit (shadcn) tidak ditambahkan. Perbaiki berkasnya, lalu jalankan php artisan lir-kit:update.'];
        }
    }

    /**
     * Memasang aplikasi baru yang masih polos. Menolak proyek yang sudah ada isinya, karena berkas inti ditulis ulang
     * (routes, model User, package.json, config Vite).
     */
    private function fresh(Filesystem $files): int
    {
        // `laravel new --using` menjalankan skrip proyek dua kali: lewati sekarang, installer memanggil ini lagi nanti.
        if (filter_var(getenv('LARAVEL_INSTALLER_DEFER_HOOKS'), FILTER_VALIDATE_BOOL)) {
            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('  <options=bold>lir-kit</> · memasang aplikasi baru');

        if (! $this->ensureDatabase()) {
            return self::FAILURE;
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

        if ($this->input->isInteractive() && ! confirm('Lanjutkan?', default: true)) {
            return self::FAILURE;
        }

        $only = (string) ($this->option('only') ?? implode(',', array_keys(Features::ALL)));
        $access = str_contains(",{$only},", ',access,');
        $demo = $this->laravel->isLocal() && ! $this->option('no-demo');
        $php = '"'.PHP_BINARY.'"';
        $color = ThemeColor::normalize($this->option('color'));
        $install = "{$php} artisan lir-kit:install --only={$only} --starter --no-steps --no-interaction".($color === null ? '' : " --color=\"{$color}\"");

        $this->steps = $demo ? 6 : 5;
        $this->newLine();
        $this->line('  <fg=gray>Butuh beberapa menit karena composer dan npm mengunduh paket. Tambahkan -v untuk melihat keluaran tiap perintah.</>');
        $this->newLine();

        $done = $this->step('Memasang Fortify', fn (): bool => ($this->requiresFortify() || $this->shell('composer require laravel/fortify --no-interaction'))
                && $this->shell("{$php} artisan fortify:install --no-interaction"))
            // Aplikasi polos biasanya sudah migrasi. Tabel users-nya masih kosong, jadi migrasi dibatalkan lalu dijalankan
            // ulang dengan kolom dari tabel users kit.
            && $this->step('Menyiapkan berkas aplikasi', fn (): bool => $this->writeFreshFiles($files, $base)
                && (! $this->hasPlainUsersTable() || $this->shell("{$php} artisan migrate:reset --force --no-interaction")))
            // Kit membawa komponennya sendiri (resources/js/lir-kit/ui), jadi tidak ada yang diambil dari registry shadcn.
            && $this->step('Memasang paket npm', fn (): bool => $this->shell('npm install'))
            && $this->step('Memasang lir-kit dan migrasi database', function () use ($files, $install, $access): bool {
                if (! $this->shell($install)) {
                    return false;
                }

                $files->put(config_path('lir-kit.php'), FreshSetup::kitConfig($files->get(config_path('lir-kit.php')), $access));
                $this->renameKitTables();
                $nav = resource_path('js/config/nav.ts');
                $files->put($nav, FreshSetup::navigation($files->get($nav)));
                // Terakhir, karena memuat routes/lir-kit-pages.php yang diterbitkan langkah di atas.
                $files->copy(dirname(__DIR__, 2).'/stubs/fresh/routes/web.php', base_path('routes/web.php'));
                $account = resource_path('js/config/account.ts');
                $files->put($account, str_replace('avatar: null,', "avatar: '/profile/avatar',", $files->get($account)));

                return true;
            })
            && (! $demo || $this->step('Membuat akun demo', fn (): bool => $this->shell("{$php} artisan db:seed --class=DemoSeeder --no-interaction")))
            && $this->step('Build frontend', fn (): bool => $this->shell('npm run build'));

        if (! $done) {
            $this->line('  Perbaiki penyebabnya, kembalikan proyek ke commit awal, lalu ulangi: php artisan lir-kit:install --fresh');

            return self::FAILURE;
        }

        $this->newLine();
        $this->components->info('Aplikasi siap.');
        $this->components->twoColumnDetail('Jalankan', 'composer run dev');
        $this->components->twoColumnDetail('Buka', rtrim((string) config('app.url'), '/').'/login');

        if ($demo) {
            $this->components->twoColumnDetail('Akun demo', 'superadmin@example.com / password');
        }

        foreach ($this->notes as [$type, $note]) {
            $this->components->{$type}($note);
        }

        $this->newLine();
        $this->line('  <options=bold>Langkah berikutnya</>');

        foreach (FreshSetup::nextSteps($base, $demo, $access, sqlite: DB::connection()->getDriverName() === 'sqlite') as $i => $next) {
            $this->line('  '.($i + 1).'. '.$next);
        }

        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * Satu langkah bernomor ("2/6 Memasang paket npm ..... DONE"). Keluaran perintahnya hanya tampil bila langkah gagal,
     * atau langsung dengan -v.
     *
     * @param  Closure(): bool  $work
     */
    private function step(string $title, Closure $work): bool
    {
        $this->step++;
        $this->stepOutput = '';
        $passed = false;

        // Laravel 13 menandai gagal hanya lewat TaskResult::Failure; Laravel 12 lewat false.
        $this->components->task("{$this->step}/{$this->steps} {$title}", function () use ($work, &$passed): int|bool {
            $passed = $work();

            if (enum_exists(TaskResult::class)) {
                return $passed ? TaskResult::Success->value : TaskResult::Failure->value;
            }

            return $passed;
        });

        if (! $passed && trim($this->stepOutput) !== '') {
            $lines = array_slice(preg_split('/\R/', rtrim($this->stepOutput)) ?: [], -30);
            $this->newLine();
            $this->line('  <fg=red>Rincian:</>');

            foreach ($lines as $line) {
                $this->line('  │ '.$line);
            }

            $this->newLine();
        }

        return $passed;
    }

    /**
     * Fortify tercatat di composer.json aplikasi. Kelasnya saja tidak cukup: vendor/ bisa berisi paket yang belum dicatat.
     */
    private function requiresFortify(): bool
    {
        $path = base_path('composer.json');
        $composer = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($composer) && isset($composer['require']['laravel/fortify']);
    }

    private function hasAccounts(): bool
    {
        try {
            return Schema::hasTable('users') && DB::table('users')->exists();
        } catch (Throwable) {
            // Belum ada database yang bisa dilihat.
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
     * Aplikasi baru biasanya sudah migrasi sebelum config berisi "tanpa prefix": beri tabel itu nama polosnya.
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
            $this->notes[] = ['warn', "Nama tabel kit belum diganti ({$e->getMessage()}). Jalankan: php artisan migrate:fresh"];
        }
    }

    private function writeFreshFiles(Filesystem $files, string $base): bool
    {
        $bootstrap = FreshSetup::bootstrapApp($files->get("{$base}/bootstrap/app.php"));

        if ($bootstrap === null) {
            $this->stepOutput .= "bootstrap/app.php tidak dikenali; tidak ada berkas yang ditulis ulang.\n";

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

    /**
     * Menjalankan perintah di folder proyek. Keluarannya disimpan untuk ditampilkan bila langkahnya gagal; dengan -v
     * keluarannya langsung tampil.
     */
    private function shell(string $command): bool
    {
        $this->stepOutput .= "$ {$command}\n";
        // Proses ini masih membawa .env awal, yang ditulis ulang --fresh; langkah berikutnya harus membaca berkasnya.
        $result = Process::path(base_path())->env(['APP_LOCALE' => false, 'APP_NAME' => false, 'APP_TIMEZONE' => false])->forever()->run(
            $command,
            function (string $type, string $output): void {
                if ($this->output->isVerbose()) {
                    $this->output->write($output);
                }
            },
        );

        $this->stepOutput .= $result->output().$result->errorOutput();

        return $result->successful();
    }

    /**
     * Nama yang dipilih lewat --only/--all, atau dari pertanyaan; null bila input tidak valid.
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
     * Warna dari --color, atau dari pertanyaan; null membiarkan pengaturan apa adanya (juga bila tidak ada yang ditanya).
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
            $options[$name] = (ThemeColor::LABELS[$name] ?? ucfirst($name))." ({$name}, {$hex})";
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
            $this->notes[] = ['warn', "Warna belum disimpan. Tambahkan ke .env: LIR_THEME_COLOR=\"{$color}\""];

            return;
        }

        $files->put($path, $updated);
        config(['lir-kit.design.color' => $color]);
        $this->notes[] = ['info', "Warna utama \"{$color}\" disimpan di config/lir-kit.php (LIR_THEME_COLOR di .env tetap didahulukan)."];
    }

    /**
     * Teks berkas config dengan warna desain terpasang (barisnya, atau seluruh grup `design`, ditambahkan bila config lama
     * belum punya); null bila teksnya bukan array config yang bisa diisi. LIR_THEME_COLOR tetap menang.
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

    /**
     * Realtime dari --realtime, atau dari pertanyaan (hanya bila bagian notifikasi dipilih dan tidak ada --only/--all);
     * null membiarkan pengaturan apa adanya.
     */
    private function chosenRealtime(array $features): ?bool
    {
        if ($this->option('realtime')) {
            return true;
        }

        if (! $features[Features::NOTIFICATIONS] || ! $this->input->isInteractive() || $this->option('all') || $this->option('only') !== null) {
            return null;
        }

        return (bool) confirm(
            'Lonceng notifikasi menyala seketika lewat Laravel Reverb?',
            default: (bool) config('lir-kit.notifications.realtime', false),
            hint: 'Butuh php artisan install:broadcasting --reverb, proses reverb:start, dan window.Echo.',
        );
    }

    private function writeRealtime(Filesystem $files, bool $on): void
    {
        $path = config_path('lir-kit.php');
        $updated = self::applyRealtimeToConfig($files->get($path), $on);

        if ($updated === null) {
            $this->notes[] = ['warn', 'Notifikasi seketika belum disimpan. Tambahkan ke .env: LIR_NOTIFY_REALTIME='.($on ? 'true' : 'false')];

            return;
        }

        $files->put($path, $updated);
        config(['lir-kit.notifications.realtime' => $on]);
        $this->notes[] = ['info', 'Notifikasi seketika '.($on ? 'menyala' : 'mati').' di config/lir-kit.php (LIR_NOTIFY_REALTIME di .env tetap didahulukan).'];
    }

    /**
     * Teks berkas config dengan saklar realtime terpasang (barisnya, atau seluruh grup `notifications` bila config lama
     * belum punya); null bila teksnya bukan array config yang bisa diisi. LIR_NOTIFY_REALTIME tetap menang.
     */
    public static function applyRealtimeToConfig(string $contents, bool $on): ?string
    {
        $line = "'realtime' => env('LIR_NOTIFY_REALTIME', ".($on ? 'true' : 'false').'),';
        $existing = "/^[ \\t]*'realtime'\\s*=>.*$/m";

        if (preg_match($existing, $contents) === 1) {
            return preg_replace_callback($existing, fn () => '        '.$line, $contents, 1);
        }

        if (preg_match("/'notifications'\\s*=>\\s*\\[\\R/", $contents) === 1) {
            return preg_replace_callback("/'notifications'\\s*=>\\s*\\[\\R/", fn (array $m) => $m[0].'        '.$line."\n", $contents, 1);
        }

        if (preg_match('/return \\[\\R/', $contents) === 1) {
            return preg_replace_callback('/return \\[\\R/', fn (array $m) => $m[0]."    'notifications' => [\n        {$line}\n    ],\n\n", $contents, 1);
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
            $this->stepOutput .= "config/lir-kit.php tidak bisa dibuat. Jalankan: php artisan vendor:publish --tag=lir-kit-config\n";

            return false;
        }

        $updated = self::applyToConfig($files->get($path), $features);

        if ($updated === null) {
            $this->stepOutput .= 'config/lir-kit.php tidak dikenali. Tambahkan sendiri: '.self::renderBlock($features, false)."\n";

            return false;
        }

        $files->put($path, $updated);

        return true;
    }

    /**
     * Teks berkas config dengan blok `features` berisi nilai ini (ditambahkan bila belum ada); null bila teksnya bukan
     * array config yang bisa diisi blok itu.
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
     * Menyalin halaman starter milik bagian yang dipilih (berkas untuk semua aplikasi, ditambah satu set per bagian).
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

        if ($skipped > 0) {
            $this->notes[] = ['warn', "Starter: {$copied} berkas disalin, {$skipped} dilewati karena sudah ada. Bila belum pernah Anda ubah (proyek baru), commit dulu lalu ulangi dengan --starter --force."];
        }
    }

    /**
     * Menyalin ikon install bawaan kit ke public/pwa. Berkas yang sudah ada tidak ditimpa tanpa --force, karena
     * sesudah disalin ikonnya milik proyek (biasanya sudah diganti dengan logo aplikasi).
     */
    private function publishPwaIcons(Filesystem $files): bool
    {
        $result = PwaIcons::publish($files, public_path(), force: (bool) $this->option('force'));

        if ($result['skipped'] !== []) {
            $this->notes[] = ['info', 'Ikon install: '.count($result['copied']).' berkas disalin, '.count($result['skipped'])
                .' dilewati karena sudah ada di public/pwa (pakai --force untuk kembali ke ikon bawaan kit).'];
        }

        return true;
    }

    /**
     * Sudahkah app.blade.php memasang tag manifest? Proyek yang belum memasangnya diberi satu langkah manual, karena
     * berkas itu milik aplikasi dan tidak ditulis ulang oleh installer.
     */
    private function pwaHeadInstalled(): bool
    {
        $path = resource_path('views/app.blade.php');

        return is_file($path) && str_contains((string) file_get_contents($path), 'lir-kit::pwa');
    }

    /**
     * Mengarahkan halaman akun ke rute yang dimiliki aplikasi ini.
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
            $this->notes[] = ['info', "config/account.ts: profil ke {$endpoints['profile'][1]}, kata sandi ke {$endpoints['password'][1]}"
                .($endpoints['avatar'] === null ? '; foto profil disembunyikan karena belum ada rute POST profile/avatar.' : '.')];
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
     * Langkah manual yang tersisa, untuk bagian yang dipilih.
     *
     * @param  array<string, bool>  $features
     */
    private function nextSteps(array $features): void
    {
        $steps = [];

        // Dengan peran kit sebagai Gate (bawaan), hak datang dari peran yang diberikan lewat lir-kit:grant di bawah.
        if (! ($features[Features::ACCESS] && config('lir-kit.register_gate'))) {
            $steps[] = "Gate::define('lir-kit.manage', ...) di AppServiceProvider::boot() (tanpa ini pengaturan tertutup, 403).";
        }

        $steps = [
            ...$steps,
            "Bagikan ke halaman (middleware Inertia): 'features' => fn () => \\Lir\\Kit\\LirKit::features(), dan 'permissions' => fn () => \\Lir\\Kit\\LirKit::permissions(\$request->user()).",
        ];

        if ($features[Features::OTP]) {
            $steps[] = 'Login OTP: gabungkan \\Lir\\Kit\\LirKit::loginProps($request) ke halaman login dan pasang EnsurePasswordLoginAllowed (docs/REFERENSI.md bagian 4).';
        }

        if ($features[Features::MENU]) {
            $steps[] = "Editor menu: bagikan 'menuOverrides' => fn () => \\Lir\\Kit\\LirKit::menuOverrides() (docs/REFERENSI.md bagian 6).";
        }

        if ($features[Features::ACCESS]) {
            $steps[] = 'Pengguna dan peran: pakai trait \\Lir\\Kit\\Concerns\\HasLirRoles di model User, lalu php artisan lir-kit:grant email@anda.co.id (akunnya dibuat bila belum ada).';
        }

        if ($features[Features::AUDIT]) {
            $steps[] = "Log audit: jadwalkan Schedule::command('lir-kit:audit-verify')->dailyAt('03:00').";
        }

        if ($features[Features::SITE]) {
            $steps[] = "Situs: bagikan 'site' => fn () => \\Lir\\Kit\\LirKit::site(), lalu pasang @include('lir-kit::seo') di <head> app.blade.php.";
        }

        if ($features[Features::PWA] && (! $this->pwaHeadInstalled() || ! PwaIcons::installed(public_path()))) {
            $steps[] = "Install aplikasi: pasang @include('lir-kit::pwa') di <head> app.blade.php, dan salin ikon bawaannya (php artisan vendor:publish --tag=lir-kit-pwa) lalu ganti public/pwa/icon-192.png dan icon-512.png dengan logo aplikasi (docs/REFERENSI.md bagian 6h).";
        }

        if ($features[Features::NOTIFICATIONS] && config('lir-kit.notifications.realtime', false)) {
            $steps[] = 'Notifikasi seketika: php artisan install:broadcasting --reverb, isi REVERB_* di .env, buat window.Echo di frontend, lalu jalankan php artisan reverb:start di server (docs/REFERENSI.md bagian 4i).';
        }

        if ($features[Features::LICENSE]) {
            $steps[] = 'License: isi LIR_LICENSE_SERVER_URL dan LIR_LICENSE_PUBLIC_KEY di .env bila dipakai (docs/REFERENSI.md bagian 6d).';
        }

        if ($features[Features::SESSIONS]) {
            $steps[] = 'Sesi: bila ingin satu akun satu perangkat, pasang \\Lir\\Kit\\Http\\Middleware\\EnsureSingleSession di pipeline login Fortify (docs/REFERENSI.md bagian 4b).';
        }

        if ($this->option('username')) {
            $steps[] = 'Username: pakai Fortify::authenticateUsing() dengan LirKit::attemptLogin() (docs/REFERENSI.md bagian 4c).';
            $steps[] = 'Akun yang sudah ada: php artisan lir-kit:usernames (memberi username bawaan dari email).';
        }

        if ($this->option('phone')) {
            $steps[] = 'Nomor telepon: jalankan migrate; isiannya langsung muncul di layar Pengguna (docs/REFERENSI.md bagian 4c).';
        }

        if ($features[Features::SSO]) {
            $steps[] = 'SSO (bila dipakai): atur di Pengaturan > Metode Masuk atau LIR_SSO_* di .env, lalu tampilkan tombolnya di halaman masuk (docs/REFERENSI.md bagian 4a).';
        }

        if ($features[Features::LOCALE]) {
            $steps[] = "Bahasa: bagikan 'lirLocale' => fn () => \\Lir\\Kit\\LirKit::locale() (docs/REFERENSI.md bagian 6e).";
        }

        if (is_file(base_path('routes/lir-kit-pages.php'))) {
            $steps[] = "Rute halaman starter: tambahkan require __DIR__.'/lir-kit-pages.php'; di routes/web.php.";
        }

        $steps[] = 'Bila config di-cache: php artisan config:clear. Lalu build frontend (npm run build).';

        $this->newLine();
        $this->line('  <options=bold>Langkah berikutnya</>');

        foreach ($steps as $i => $step) {
            $this->line('  '.($i + 1).'. '.$step);
        }

        $this->newLine();
    }
}
