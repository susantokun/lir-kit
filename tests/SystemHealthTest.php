<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Lir\Kit\LirKit;
use Lir\Kit\Services\QueueWorkerMonitor;
use Lir\Kit\Services\SystemHealth;
use Lir\Kit\Support\FreshSetup;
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
