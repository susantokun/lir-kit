<?php

namespace Lir\Kit\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\LirKit;
use Lir\Kit\LirKitServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    use RefreshDatabase;

    /**
     * Which kit parts a test file runs with (config 'lir-kit.features'); null = the config's defaults (everything on).
     * Routes are registered when the app boots, so a file sets this in beforeAll() and clears it in afterAll().
     *
     * @var array<string, bool>|null
     */
    public static ?array $features = null;

    /** Companies on for a test file; routes are registered at boot, so set it in beforeAll() like $features. */
    public static bool $tenants = false;

    /** Company subscriptions (only matter with companies on); routes are registered at boot too. */
    public static bool $subscription = true;

    /** API tokens and webhooks (off by default); their routes are registered at boot too. */
    public static bool $api = false;

    public static bool $webhooks = false;

    /** Kit roles as Gate abilities (config 'lir-kit.register_gate'), registered at boot like the routes. */
    public static bool $gate = false;

    protected function getPackageProviders($app): array
    {
        return [LirKitServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        // The playground uses the same application skeleton: files written or removed by tests must not be its files.
        $app['config']->set('filesystems.disks.local.root', sys_get_temp_dir().'/lir-kit-testing');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('lir-kit.user_model', TestUser::class);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('app.name', 'Contoh App');

        $app['config']->set('lir-kit.tenants.enabled', static::$tenants);
        $app['config']->set('lir-kit.tenants.subscription', static::$subscription);
        $app['config']->set('lir-kit.api.enabled', static::$api);
        $app['config']->set('lir-kit.webhooks.enabled', static::$webhooks);
        $app['config']->set('lir-kit.register_gate', static::$gate);

        if (static::$features !== null) {
            $app['config']->set('lir-kit.features', static::$features);
        }
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->default('active');
            $table->rememberToken();
            $table->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function defineRoutes($router): void
    {
        Route::get('/login', fn () => response()->json(LirKit::loginProps(request())))->middleware('web')->name('login');
        Route::get('/', fn () => 'home')->middleware('web')->name('home');
        Route::get('/two-factor', fn () => '2fa')->middleware('web')->name('two-factor.login');
    }

    protected function manager(): TestUser
    {
        Gate::define('lir-kit.manage', fn (Authenticatable $user) => $user->email === 'admin@contoh.co.id');

        return TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    }
}

class TestUser extends BaseUser
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
