<?php

namespace Lir\Kit\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\LirKit;
use Lir\Kit\LirKitServiceProvider;
use Lir\Kit\Support\McpServers;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    use RefreshDatabase;

    /**
     * Bagian kit yang dipakai satu berkas tes (config 'lir-kit.features'); null = default config (semua menyala).
     * Rute didaftarkan saat aplikasi boot, jadi berkas mengaturnya di beforeAll() dan membersihkannya di afterAll().
     *
     * @var array<string, bool>|null
     */
    public static ?array $features = null;

    /** Perusahaan menyala untuk satu berkas tes; rute didaftarkan saat boot, jadi atur di beforeAll() seperti $features. */
    public static bool $tenants = false;

    /** Langganan perusahaan (hanya berarti bila perusahaan menyala); rute juga didaftarkan saat boot. */
    public static bool $subscription = true;

    /** Peran kit sebagai ability Gate (config 'lir-kit.register_gate'), didaftarkan saat boot seperti rute. */
    public static bool $gate = false;

    protected function getPackageProviders($app): array
    {
        return [LirKitServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        // Playground memakai skeleton aplikasi yang sama: berkas yang ditulis atau dihapus tes tidak boleh milik playground.
        $app['config']->set('filesystems.disks.local.root', sys_get_temp_dir().'/lir-kit-testing');
        // .mcp.json yang ditulis lir-kit:install dan lir-kit:update juga bukan milik playground; satu berkas per proses tes paralel.
        $mcp = sys_get_temp_dir().'/lir-kit-testing/mcp-'.getmypid().'.json';
        $files = new Filesystem;
        $files->ensureDirectoryExists(dirname($mcp));
        $files->delete($mcp);
        $app->instance(McpServers::class, new McpServers($files, $mcp));
        // Folder public juga: aset build playground di sana mengubah versi Inertia, sehingga permintaan Inertia dijawab 409.
        $public = sys_get_temp_dir().'/lir-kit-testing/public-'.getmypid();
        $files->deleteDirectory($public);
        $files->ensureDirectoryExists($public);
        $app->usePublicPath($public);
        $app['config']->set('mail.default', 'array');
        // Log yang sengaja dipicu tes (kunci enkripsi salah, layanan luar mati) tidak masuk ke laravel.log playground.
        $app['config']->set('logging.default', 'null');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        // .env skeleton memilih queue database tanpa tabelnya; tes yang membutuhkannya menyiapkan sendiri.
        $app['config']->set('queue.default', 'sync');
        // Lonceng seketika hanya menyala di tes yang memintanya; testbench.yaml milik playground boleh menyalakannya.
        $app['config']->set('broadcasting.default', 'null');
        $app['config']->set('lir-kit.notifications.realtime', false);
        $app['config']->set('lir-kit.user_model', TestUser::class);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('app.name', 'Contoh App');

        $app['config']->set('lir-kit.tenants.enabled', static::$tenants);
        $app['config']->set('lir-kit.tenants.subscription', static::$subscription);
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
