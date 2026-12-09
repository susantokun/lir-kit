<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Events\VendorTagPublished;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Lir\Kit\LirKitServiceProvider;
use Lir\Kit\Support\KitComponents;
use Lir\Kit\Support\McpServers;

afterEach(function () {
    (new Filesystem)->deleteDirectory(sys_get_temp_dir().'/lir-kit-update');
});

/**
 * Folder kit dan folder aplikasi kosong untuk tes ini, di-bind sebagai berkas React kit.
 *
 * @return array{0: string, 1: string} folder kit, resources/js/lir-kit milik aplikasi
 */
function componentFolders(): array
{
    $base = sys_get_temp_dir().'/lir-kit-update/'.uniqid();
    (new Filesystem)->ensureDirectoryExists("{$base}/kit");
    app()->instance(KitComponents::class, new KitComponents(new Filesystem, "{$base}/kit", "{$base}/app"));

    return ["{$base}/kit", "{$base}/app"];
}

/**
 * Membuat folder berisi tepat berkas-berkas ini.
 *
 * @param  array<string, string>  $contents  path => teks
 */
function holdFiles(string $folder, array $contents, bool $replace = true): void
{
    $files = new Filesystem;

    if ($replace) {
        $files->deleteDirectory($folder);
    }

    foreach ($contents as $path => $text) {
        $files->ensureDirectoryExists(dirname("{$folder}/{$path}"));
        $files->put("{$folder}/{$path}", $text);
    }
}

it('copies new and changed components and keeps the adapters.ts the application changed', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'card.tsx' => 'card 2', 'ui/button.tsx' => 'button']);
    holdFiles($app, ['adapters.ts' => 'mine', 'card.tsx' => 'card 1']);

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('dipertahankan (sudah diubah proyek)')
        ->assertSuccessful();

    expect(file_get_contents("{$app}/card.tsx"))->toBe('card 2');
    expect(file_get_contents("{$app}/ui/button.tsx"))->toBe('button');
    expect(file_get_contents("{$app}/adapters.ts"))->toBe('mine');
});

it('updates an adapters.ts the application never changed', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit 1']);
    app(KitComponents::class)->update('0.33.0');
    holdFiles($kit, ['adapters.ts' => 'kit 2']);

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    expect(file_get_contents("{$app}/adapters.ts"))->toBe('kit 2');
});

it('warns when the kit changed the adapters.ts that the application keeps', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit 1']);
    app(KitComponents::class)->update('0.33.0');
    holdFiles($app, ['adapters.ts' => 'mine'], replace: false);
    holdFiles($kit, ['adapters.ts' => 'kit 2']);

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('adapters.ts milik kit berubah')
        ->assertSuccessful();

    expect(file_get_contents("{$app}/adapters.ts"))->toBe('mine');
});

it('treats a file checked out with CRLF line endings as unchanged', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => "kit\nline\n", 'card.tsx' => "card\n"]);
    app(KitComponents::class)->update('0.33.0');
    holdFiles($app, ['adapters.ts' => "kit\r\nline\r\n"], replace: false);
    holdFiles($kit, ['adapters.ts' => "kit 2\n"]);

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    expect(file_get_contents("{$app}/adapters.ts"))->toBe("kit 2\n");
});

it('removes the files the kit dropped, but not those the application changed or added', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'old-card.tsx' => 'old', 'gone/panel.tsx' => 'panel', 'edited.tsx' => 'edited']);
    app(KitComponents::class)->update('0.33.0');
    holdFiles($app, ['edited.tsx' => 'edited here', 'own.tsx' => 'own'], replace: false);
    holdFiles($kit, ['adapters.ts' => 'kit']);

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('edited.tsx')
        ->doesntExpectOutputToContain('own.tsx')
        ->assertSuccessful();

    expect(file_exists("{$app}/old-card.tsx"))->toBeFalse();
    expect(is_dir("{$app}/gone"))->toBeFalse();
    expect(file_get_contents("{$app}/edited.tsx"))->toBe('edited here');
    expect(file_get_contents("{$app}/own.tsx"))->toBe('own');
});

it('still removes a dropped file after a publish recorded a newer version', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'old-card.tsx' => 'old']);
    app(KitComponents::class)->update('0.32.0');
    holdFiles($kit, ['adapters.ts' => 'kit']);
    app(KitComponents::class)->recordIfCurrent('0.33.0');

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    expect(file_exists("{$app}/old-card.tsx"))->toBeFalse();
});

it('lists the files the kit does not ship without removing them when nothing was recorded', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit']);
    holdFiles($app, ['adapters.ts' => 'mine', 'auth-page-card.tsx' => 'left over']);

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('auth-page-card.tsx')
        ->assertSuccessful();

    expect(file_get_contents("{$app}/auth-page-card.tsx"))->toBe('left over');
});

it('overwrites a kit file the application changed and says so', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'card.tsx' => 'card 1']);
    app(KitComponents::class)->update('0.33.0');
    holdFiles($app, ['card.tsx' => 'changed here'], replace: false);
    holdFiles($kit, ['adapters.ts' => 'kit', 'card.tsx' => 'card 2']);

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('sudah ditimpa')
        ->assertSuccessful();

    expect(file_get_contents("{$app}/card.tsx"))->toBe('card 2');
});

it('changes nothing on a dry run', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'card.tsx' => 'card 2', 'new.tsx' => 'new']);
    holdFiles($app, ['card.tsx' => 'card 1']);

    $this->artisan('lir-kit:update --dry-run')
        ->expectsOutputToContain('akan disalin dari kit')
        ->assertSuccessful();

    expect(file_get_contents("{$app}/card.tsx"))->toBe('card 1');
    expect(file_exists("{$app}/new.tsx"))->toBeFalse();
    expect(file_exists("{$app}/adapters.ts"))->toBeFalse();
    expect(app(KitComponents::class)->manifest())->toBeNull();
});

it('prints the upgrade steps of the releases after the recorded version', function () {
    [$kit] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit']);
    app(KitComponents::class)->update('0.9.0');

    $this->artisan('lir-kit:update --dry-run')
        ->expectsOutputToContain('lir-kit-monitor-prune')
        ->assertSuccessful();
});

it('takes the earlier version from --from over the recorded one', function () {
    [$kit] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit']);
    app(KitComponents::class)->update('0.34.5');

    $this->artisan('lir-kit:update --dry-run --from=1.0.0')
        ->doesntExpectOutputToContain('pages/settings/queue-monitor.tsx')
        ->assertSuccessful();
});

it('asks for --from when the earlier version is not known', function () {
    [$kit] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit']);

    $this->artisan('lir-kit:update --dry-run')
        ->expectsOutputToContain('--from=VERSI-LAMA')
        ->assertSuccessful();
});

it('rejects a --from that is not a version number', function () {
    componentFolders();

    $this->artisan('lir-kit:update --dry-run --from=terbaru')
        ->expectsOutputToContain('--from=1.0.0')
        ->assertFailed();
});

it('copies the files the kit ships into the folder vendor:publish fills', function () {
    $target = sys_get_temp_dir().'/lir-kit-update/'.uniqid().'/app';
    $publish = ServiceProvider::pathsToPublish(LirKitServiceProvider::class, 'lir-kit-js');

    expect(array_values($publish))->toBe([app(KitComponents::class)->target()]);
    expect(array_map('realpath', array_keys($publish)))->toBe([realpath(KitComponents::packageSource())]);

    app()->instance(KitComponents::class, new KitComponents(new Filesystem, KitComponents::packageSource(), $target));

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    expect(file_exists("{$target}/adapters.ts"))->toBeTrue();
    expect(file_exists("{$target}/layouts/app-shell.tsx"))->toBeTrue();
    expect(file_exists("{$target}/ui/button.tsx"))->toBeTrue();
});

it('records the version when publishing copied every component', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'card.tsx' => 'card']);
    holdFiles($app, ['adapters.ts' => 'kit', 'card.tsx' => 'card']);

    event(new VendorTagPublished('lir-kit-js', []));

    expect(app(KitComponents::class)->manifest())->not->toBeNull();
});

it('does not record a publish that skipped outdated components', function () {
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit', 'card.tsx' => 'card 2']);
    holdFiles($app, ['adapters.ts' => 'kit', 'card.tsx' => 'card 1']);

    event(new VendorTagPublished('lir-kit-js', []));

    expect(app(KitComponents::class)->manifest())->toBeNull();
});

/**
 * Komponen yang sudah dimiliki aplikasi sama persis dengan kiriman kit, jadi update tinggal menjalankan migrasi.
 */
function upToDateComponents(): void
{
    [$kit, $app] = componentFolders();
    holdFiles($kit, ['adapters.ts' => 'kit']);
    holdFiles($app, ['adapters.ts' => 'kit']);
}

/**
 * Migrasi yang belum dijalankan update, di folder milik tes ini.
 */
function pendingMigration(): void
{
    $folder = sys_get_temp_dir().'/lir-kit-update/'.uniqid().'/migrations';
    (new Filesystem)->ensureDirectoryExists($folder);
    file_put_contents("{$folder}/2099_01_01_000000_create_uji_update_table.php", <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('uji_update', fn (Blueprint $table) => $table->id());
            }
        };
        PHP);
    app('migrator')->path($folder);
}

it('runs the migrations', function () {
    upToDateComponents();
    pendingMigration();

    $this->artisan('lir-kit:update')->assertSuccessful();

    expect(Schema::hasTable('uji_update'))->toBeTrue();
});

it('fails when production asks before migrating and the answer is no', function () {
    upToDateComponents();
    pendingMigration();
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('lir-kit:update')
        ->expectsConfirmation('Are you sure you want to run this command?', 'no')
        ->expectsOutputToContain('Migrasi tidak dijalankan')
        ->assertFailed();

    expect(Schema::hasTable('uji_update'))->toBeFalse();
});

it('runs the migrations in production without asking with --force', function () {
    upToDateComponents();
    pendingMigration();
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('lir-kit:update --force')->assertSuccessful();

    expect(Schema::hasTable('uji_update'))->toBeTrue();
});

/**
 * Isi .mcp.json milik proses tes ini (lihat TestCase), lalu path-nya.
 */
function mcpFile(?string $contents = null): string
{
    $path = app(McpServers::class)->path();

    if ($contents !== null) {
        file_put_contents($path, $contents);
    }

    return $path;
}

it('creates .mcp.json with the shadcn server when the project has none', function () {
    upToDateComponents();
    $path = mcpFile();

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('ditambahkan: shadcn')
        ->assertSuccessful();

    expect(json_decode((string) file_get_contents($path), true))
        ->toBe(['mcpServers' => ['shadcn' => ['command' => 'npx', 'args' => ['shadcn@latest', 'mcp']]]]);
});

it('adds the shadcn server next to the servers the project already has', function () {
    upToDateComponents();
    $path = mcpFile('{"mcpServers":{"laravel-boost":{"command":"php","args":["artisan","boost:mcp"],"env":{}}}}');

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    $config = json_decode((string) file_get_contents($path));
    expect(array_keys((array) $config->mcpServers))->toBe(['laravel-boost', 'shadcn'])
        ->and($config->mcpServers->{'laravel-boost'}->env)->toEqual(new stdClass);
});

it('keeps a shadcn server the project configured itself', function () {
    upToDateComponents();
    $own = '{"mcpServers":{"shadcn":{"command":"pnpm","args":["dlx","shadcn@latest","mcp"]}}}';
    $path = mcpFile($own);

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('lengkap')
        ->assertSuccessful();

    expect(file_get_contents($path))->toBe($own);
});

it('warns and leaves .mcp.json alone when it is not valid JSON', function () {
    upToDateComponents();
    $path = mcpFile('{"mcpServers": ');

    $this->artisan('lir-kit:update --no-migrate')
        ->expectsOutputToContain('.mcp.json bukan JSON yang valid')
        ->assertSuccessful();

    expect(file_get_contents($path))->toBe('{"mcpServers": ');
});

it('only reports the missing MCP server on a dry run', function () {
    upToDateComponents();
    $path = mcpFile();

    $this->artisan('lir-kit:update --dry-run')
        ->expectsOutputToContain('akan ditambahkan: shadcn')
        ->assertSuccessful();

    expect($path)->not->toBeFile();
});

it('does not write .mcp.json in production', function () {
    upToDateComponents();
    $path = mcpFile();
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    expect($path)->not->toBeFile();
});
