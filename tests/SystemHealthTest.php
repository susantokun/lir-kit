<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lir\Kit\LirKit;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\QueueWorkerMonitor;
use Lir\Kit\Services\SystemHealth;
use Lir\Kit\Support\FreshSetup;
use Lir\Kit\Support\KitComponents;
use Lir\Kit\Tests\TestUser;

beforeEach(function () {
    Storage::fake(config('filesystems.default'));
});

/**
 * @return array<string, string>
 */
function healthStatuses(): array
{
    return collect(app(SystemHealth::class)->checks())->pluck('status', 'key')->all();
}

it('reports every check to someone who may manage', function () {
    $response = $this->actingAs($this->manager())->getJson('/lir-kit/health')->assertOk();

    expect(array_column($response->json('data'), 'key'))
        ->toContain('env', 'debug', 'https', 'cookie', 'database', 'storage', 'queue', 'scheduler', 'audit');
});

it('is closed to guests and to people without the ability', function () {
    $this->getJson('/lir-kit/health')->assertUnauthorized();

    $this->actingAs(TestUser::query()->create(['name' => 'Lain', 'email' => 'lain@contoh.test']))->getJson('/lir-kit/health')->assertForbidden();
});

it('can be given its own ability', function () {
    config(['lir-kit.health_ability' => 'lir-kit.health']);

    $this->actingAs($user = $this->manager())->getJson('/lir-kit/health')->assertForbidden();
    expect(LirKit::permissions($user))->not->toContain('lir-kit.health');
});

it('keeps the readiness page to superadmins in a fresh application', function () {
    $config = file_get_contents(__DIR__.'/../config/lir-kit.php');

    expect(FreshSetup::kitConfig($config))->toContain("'health_ability' => 'lir-kit.health',")
        ->and(FreshSetup::kitConfig($config, false))->toContain("'health_ability' => null,");
});

it('flags settings that are unsafe in production', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true, 'app.url' => 'http://contoh.test', 'session.secure' => false, 'queue.default' => 'sync']);

    expect(healthStatuses())
        ->toMatchArray(['env' => 'ok', 'debug' => 'fail', 'https' => 'warn', 'cookie' => 'warn', 'queue' => 'fail', 'scheduler' => 'fail'])
        ->not->toHaveKey('queue_worker');
});

it('sees the scheduler once it has run', function () {
    $event = collect(app(Schedule::class)->events())->firstWhere('description', 'lir-kit-heartbeat');

    expect($event)->not->toBeNull()
        ->and(healthStatuses()['scheduler'])->toBe('warn');

    $event->run(app());

    expect(healthStatuses()['scheduler'])->toBe('ok');
});

it('asks for a worker when a queue has none', function () {
    Cache::forget(QueueWorkerMonitor::KEY);

    expect(app(QueueWorkerMonitor::class)->check(false)['status'])->toBe('warn')
        ->and(app(QueueWorkerMonitor::class)->check(true)['status'])->toBe('fail');
});

/**
 * Queue aplikasi memakai database, dengan tabel yang dibuat migrasi queue Laravel.
 */
function databaseQueue(): void
{
    config([
        'queue.default' => 'database',
        'queue.connections.database.connection' => null,
        'queue.failed' => ['driver' => 'database-uuids', 'database' => 'testing', 'table' => 'failed_jobs'],
    ]);

    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    Schema::create('failed_jobs', function (Blueprint $table) {
        $table->id();
        $table->string('uuid')->unique();
        $table->text('connection');
        $table->text('queue');
        $table->longText('payload');
        $table->longText('exception');
        $table->timestamp('failed_at')->useCurrent();
    });
}

/**
 * @return array{key: string, label: string, status: string, detail: string}
 */
function healthCheck(string $key): array
{
    return collect(app(SystemHealth::class)->checks())->firstWhere('key', $key);
}

it('passes a database queue whose jobs are waiting their turn', function () {
    app()->setLocale('id');
    databaseQueue();
    Queue::connection('database')->pushRaw('{}');

    expect(healthCheck('queue'))->toMatchArray(['status' => 'ok', 'detail' => 'Driver database; 1 menunggu, 0 gagal.']);
});

it('warns about a database queue job that has waited more than ten minutes', function () {
    app()->setLocale('id');
    databaseQueue();
    Queue::connection('database')->pushRaw('{}');
    $this->travel(11)->minutes();

    expect(healthCheck('queue'))->toMatchArray([
        'status' => 'warn',
        'detail' => 'Driver database; 1 menunggu, 0 gagal. Ada pekerjaan tertahan lebih dari 10 menit: pastikan worker berjalan.',
    ]);
});

it('warns about failed jobs of a database queue', function () {
    app()->setLocale('id');
    databaseQueue();
    app('queue.failer')->log('database', 'default', json_encode(['uuid' => (string) Str::uuid()]), new RuntimeException('Gagal'));

    expect(healthCheck('queue'))->toMatchArray(['status' => 'warn', 'detail' => 'Driver database; 0 menunggu, 1 gagal.']);
});

it('reports a check that cannot run as failed and still runs the others', function () {
    config(['filesystems.default' => 'tidak-ada']);

    expect(healthStatuses())->toMatchArray(['storage' => 'fail', 'audit' => 'ok']);
});

it('prints the checks and fails the command when one fails', function () {
    config(['queue.default' => 'sync']);

    $this->artisan('lir-kit:doctor')->assertSuccessful();

    config(['filesystems.default' => 'tidak-ada']);

    $this->artisan('lir-kit:doctor')->assertFailed();
});

/**
 * Berkas React kit di folder milik tes ini; $version null membiarkannya tanpa catatan.
 */
function healthComponents(?string $version): void
{
    $base = sys_get_temp_dir().'/lir-kit-health/'.uniqid();
    $files = new Filesystem;
    $files->ensureDirectoryExists("{$base}/kit");
    $files->ensureDirectoryExists("{$base}/app");
    $files->put("{$base}/kit/adapters.ts", 'kit');
    $files->put("{$base}/app/adapters.ts", 'kit');
    app()->instance(KitComponents::class, $components = new KitComponents($files, "{$base}/kit", "{$base}/app"));

    if ($version !== null) {
        $components->record($version);
    }
}

afterEach(function () {
    (new Filesystem)->deleteDirectory(sys_get_temp_dir().'/lir-kit-health');
});

it('judges the demo accounts by where the application runs', function (string $environment, string $status) {
    TestUser::query()->create(['name' => 'Demo', 'email' => 'superadmin@example.com']);
    app()->detectEnvironment(fn () => $environment);

    expect(healthStatuses()['demo'])->toBe($status);
})->with([
    'production' => ['production', 'fail'],
    'staging' => ['staging', 'warn'],
    'local' => ['local', 'ok'],
]);

it('fails lir-kit:doctor in production while a demo account remains', function () {
    TestUser::query()->create(['name' => 'Demo', 'email' => 'member@example.com']);
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('lir-kit:doctor')
        ->expectsOutputToContain('@example.com')
        ->assertFailed();
});

it('passes the demo check in production without example.com accounts', function () {
    TestUser::query()->create(['name' => 'Asli', 'email' => 'asli@contoh.co.id']);
    app()->detectEnvironment(fn () => 'production');

    expect(healthStatuses()['demo'])->toBe('ok');
});

it('warns in production about a mailer that sends nothing', function (string $mailer, string $environment, string $status) {
    config(['mail.default' => $mailer]);
    app()->detectEnvironment(fn () => $environment);

    expect(healthStatuses()['mailer'])->toBe($status);
})->with([
    'log in production' => ['log', 'production', 'warn'],
    'array in production' => ['array', 'production', 'warn'],
    'smtp in production' => ['smtp', 'production', 'ok'],
    'log on a local machine' => ['log', 'local', 'ok'],
]);

it('warns when nothing defines the settings ability', function () {
    expect(healthStatuses()['gate'])->toBe('warn');
});

it('accepts a settings ability the application defines', function () {
    Gate::define('lir-kit.manage', fn () => false);

    expect(healthStatuses()['gate'])->toBe('ok');
});

it('accepts a settings ability granted through kit roles', function () {
    config(['lir-kit.register_gate' => true]);

    expect(healthStatuses()['gate'])->toBe('ok');
});

it('warns while no one holds the superadmin role', function () {
    config(['lir-kit.register_gate' => true]);

    expect(healthStatuses()['superadmin'])->toBe('warn');
});

it('passes the superadmin check once someone holds the role', function () {
    config(['lir-kit.register_gate' => true]);
    $user = TestUser::query()->create(['name' => 'Pemilik', 'email' => 'pemilik@contoh.co.id']);
    $access = app(Access::class);
    $access->syncRoles($user->getKey(), [$access->superadminRole()->getKey()]);

    expect(healthStatuses()['superadmin'])->toBe('ok');
});

it('shows the superadmin check only to superadmins', function () {
    config(['lir-kit.register_gate' => true]);
    $access = app(Access::class);
    $manager = $this->manager();

    $keys = fn () => array_column($this->getJson('/lir-kit/health')->assertOk()->json('data'), 'key');

    $this->actingAs($manager);
    expect($keys())->not->toContain('superadmin');

    $access->syncRoles($manager->getKey(), [$access->superadminRole()->getKey()]);
    $access->forget();
    expect($keys())->toContain('superadmin');
});

it('leaves the superadmin check out when the application decides abilities itself', function () {
    config(['lir-kit.register_gate' => false]);

    expect(healthStatuses())->not->toHaveKey('superadmin');
});

it('leaves the components check out when the application has no kit components', function () {
    app()->instance(KitComponents::class, new KitComponents(new Filesystem, KitComponents::packageSource(), sys_get_temp_dir().'/lir-kit-health/tidak-ada'));

    expect(healthStatuses())->not->toHaveKey('components');
});

it('warns when the version of the components was never recorded', function () {
    healthComponents(null);

    expect(healthStatuses()['components'])->toBe('warn');
});

it('warns when the components come from another version of the kit', function () {
    healthComponents('0.1.0');

    expect(healthStatuses()['components'])->toBe('warn');
});

it('passes the components check after lir-kit:update', function () {
    healthComponents(null);

    $this->artisan('lir-kit:update --no-migrate')->assertSuccessful();

    expect(healthStatuses()['components'])->toBe('ok');
});
