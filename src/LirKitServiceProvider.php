<?php

namespace Lir\Kit;

use Lir\Kit\Console\NotifyCommand;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Lir\Kit\Http\Middleware\EnsureSingleSession;
use Lir\Kit\Http\Middleware\TrackSession;
use Lir\Kit\Listeners\TrackAuthentication;
use Lir\Kit\Listeners\VerifyEmailOnPasswordReset;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPhone;
use Lir\Kit\Services\UserProfile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Mail\Events\MessageSending;
use Lir\Kit\Console\DoctorCommand;
use Lir\Kit\Console\FillUsernamesCommand;
use Lir\Kit\Services\QueueWorkerMonitor;
use Lir\Kit\Services\SystemHealth;
use Lir\Kit\Services\JobRecorder;
use Lir\Kit\Services\QueueMonitor;
use Lir\Kit\Listeners\AddMailCc;
use Lir\Kit\Support\AuthMails;
use Lir\Kit\Listeners\GuardEmailChange;
use Lir\Kit\Listeners\NotifyEmailChange;
use Lir\Kit\Console\GrantRoleCommand;
use Lir\Kit\Console\InstallCommand;
use Lir\Kit\Console\LicenseCheckCommand;
use Lir\Kit\Console\ScheduleRunTaskCommand;
use Lir\Kit\Console\SkipBoostUpdateCommand;
use Lir\Kit\Console\SsoOnlyCommand;
use Lir\Kit\Console\VerifyAuditCommand;
use Lir\Kit\Http\Middleware\ApplyLocale;
use Lir\Kit\Http\Middleware\EnsureCompanyManager;
use Lir\Kit\Http\Middleware\EnsureLicenseWritable;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\Licensing\LicenseConfig;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\EmailChanges;
use Lir\Kit\Support\EloquentUserDirectory;
use Lir\Kit\Http\Middleware\EnsurePasswordLoginAllowed;
use Lir\Kit\Services\MailSettings;
use Lir\Kit\Services\Realtime;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\TaskControl;
use Lir\Kit\Http\Middleware\AuthenticateApiToken;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Lir\Kit\Http\Middleware\EnsureTenant;
use Lir\Kit\Http\Middleware\EnsurePlatform;
use Lir\Kit\Http\Middleware\EnsureCompanyWritable;
use Lir\Kit\Http\Middleware\EnsureEmailIsVerified;
use Lir\Kit\Support\DefaultLoginHooks;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Events\VendorTagPublished;
use Lir\Kit\Console\UpdateCommand;
use Lir\Kit\Support\KitComponents;
use Lir\Kit\Support\KitVersion;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Lir\Kit\Support\ErrorMessages;
use Lir\Kit\Support\ErrorPages;
use Lir\Kit\Support\VerificationLinks;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LirKitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lir-kit.php', 'lir-kit');

        // Aplikasi menggantinya dengan binding sendiri untuk menyesuaikan kit dengan aturannya.
        $this->app->bindIf(LoginHooks::class, DefaultLoginHooks::class);
        $this->app->bindIf(UserDirectory::class, EloquentUserDirectory::class);
        $this->app->scoped(Access::class);
        $this->app->singleton(EmailChanges::class);
        $this->app->scoped(LicenseState::class);
        $this->app->singleton(JobRecorder::class);
        $this->app->scoped(UsernameLogin::class);
        $this->app->scoped(UserPhone::class);
        $this->app->scoped(UserProfile::class);
        $this->app->scoped(Tenancy::class);
        // Tempat `vendor:publish --tag=lir-kit-js` menaruh berkas React: perintah update dan pemeriksaan kesiapan melihat ke sana.
        $this->app->bind(KitComponents::class, fn ($app) => new KitComponents($app->make(Filesystem::class), KitComponents::packageSource(), resource_path('js/lir-kit')));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lir-kit');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');

        if (ApiTokens::enabled()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/public-api.php');
        }

        if (! $this->app->routesAreCached()) {
            ErrorPages::registerFallback();
        }

        $this->app['router']->aliasMiddleware('lir.password-allowed', EnsurePasswordLoginAllowed::class);
        $this->app['router']->aliasMiddleware('lir.license-writable', EnsureLicenseWritable::class);
        $this->app['router']->aliasMiddleware('lir.locale', ApplyLocale::class);
        $this->app['router']->aliasMiddleware('lir.single-session', EnsureSingleSession::class);
        $this->app['router']->aliasMiddleware('lir.tenant', EnsureTenant::class);
        $this->app['router']->aliasMiddleware('lir.company-manager', EnsureCompanyManager::class);
        $this->app['router']->aliasMiddleware('lir.platform', EnsurePlatform::class);
        $this->app['router']->aliasMiddleware('lir.company-writable', EnsureCompanyWritable::class);
        $this->app['router']->aliasMiddleware('lir.api', AuthenticateApiToken::class);
        $this->app['router']->aliasMiddleware('lir.verified', EnsureEmailIsVerified::class);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (InvalidSignatureException $e, Request $request) => VerificationLinks::render($e, $request));
                $handler->renderable(fn (HttpExceptionInterface $e, Request $request) => ErrorMessages::render($e, $request));
                $handler->renderable(fn (Throwable $e, Request $request) => ErrorPages::render($e, $request));
            }
        });

        // Untuk halaman aplikasi: tingkat orang ini di perusahaan aktif.
        if (Tenancy::enabled()) {
            foreach (['lir-kit.tenant.admin' => [Tenant::OWNER, Tenant::ADMIN], 'lir-kit.tenant.owner' => [Tenant::OWNER]] as $ability => $levels) {
                Gate::define($ability, fn (Authenticatable $user) => in_array($this->app->make(Tenancy::class)->current($user)?->getAttribute('level'), $levels, true));
            }
        }

        if (Features::enabled(Features::SESSIONS)) {
            Event::listen(Login::class, [TrackAuthentication::class, 'login']);
            Event::listen(Failed::class, [TrackAuthentication::class, 'failed']);
            Event::listen(Logout::class, [TrackAuthentication::class, 'logout']);
            $this->appendToWebGroup(TrackSession::class);
        }

        Event::listen(PasswordReset::class, [VerifyEmailOnPasswordReset::class, 'handle']);

        if (is_string($model = config('lir-kit.user_model')) && $model !== '') {
            Event::listen('eloquent.updating: '.ltrim($model, '\\'), [GuardEmailChange::class, 'handle']);
            Event::listen('eloquent.updated: '.ltrim($model, '\\'), [NotifyEmailChange::class, 'handle']);
            // Pengguna yang dihapus aplikasi sendiri juga tidak meninggalkan alamat di penggantian email.
            Event::listen('eloquent.deleted: '.ltrim($model, '\\'), fn (Model $user) => EmailChange::forgetUser($user->getKey()));
        }

        // Tidak berpengaruh sampai ada yang memilih bahasa: tanpa pilihan, locale aplikasi dibiarkan.
        if (Features::enabled(Features::LOCALE) && config('lir-kit.locale_middleware', true)) {
            $this->appendToWebGroup(ApplyLocale::class);

        }

        // Email verifikasi dan reset kata sandi memakai template kit; dipasang setelah boot agar pilihan aplikasi menang.
        if (config('lir-kit.auth_mails', true)) {
            $this->app->booted(fn () => AuthMails::register());
        }

        // Email pengirim yang disimpan di aplikasi menggantikan yang di .env (juga untuk queue worker, yang ikut mem-boot aplikasi).
        // Dibiarkan bila bagian mail mati, agar .env tetap yang menentukan.
        if (Features::enabled(Features::MAIL)) {
            $this->app->booted(fn () => $this->app->make(MailSettings::class)->apply());
            Event::listen(MessageSending::class, [AddMailCc::class, 'handle']);
        }

        if (Features::enabled(Features::NOTIFICATIONS)) {
            // Lonceng seketika (Laravel Reverb): izin kanal privat per orang. Tanpa izin ini klien tidak bisa berlangganan.
            $this->app->make(Realtime::class)->register();

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('lir-kit:notify')->dailyAt('07:00');
            });
        }

        // Mengambil perpanjangan dan pencabutan dari portal. Dilewati sampai portal dan public key diatur.
        if (Features::enabled(Features::LICENSE)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('lir-kit:license-check --jitter=300')
                    ->daily()
                    ->description('lir-kit-license-check')
                    // Jeda acak tidak boleh menahan jadwal lain di menit yang sama.
                    ->runInBackground()
                    ->when(fn () => LicenseConfig::autoCheck() && LicenseConfig::configured() && LicenseConfig::serverUrl() !== '');
            });
        }

        // Tanda hidup yang dibaca pemeriksaan kesiapan: scheduler (tiap menit) dan queue worker (loop-nya sendiri).
        if (Features::enabled(Features::HEALTH)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->call(fn () => SystemHealth::heartbeat())->name('lir-kit-heartbeat')->everyMinute();
                $schedule->call(fn () => app(QueueMonitor::class)->prune())->name('lir-kit-monitor-prune')->dailyAt('03:10');
            });

            // Tugas yang dinonaktifkan di Antrean & Jadwal. Semua jadwal aplikasi sudah terdaftar saat schedule:run mulai.
            Event::listen(CommandStarting::class, function (CommandStarting $event): void {
                if ($event->command === 'schedule:run') {
                    $this->app->make(TaskControl::class)->guard($this->app->make(Schedule::class));
                }
            });

            // Riwayat untuk halaman Antrean & Jadwal.
            if (config('lir-kit.monitor.record')) {
                JobRecorder::listen();
            }

            Event::listen(Looping::class, function (): void {
                $this->app->make(QueueWorkerMonitor::class)->beat();
            });

            // Job dengan driver sync berjalan di dalam permintaan web, yang bukan worker.
            Event::listen(JobProcessing::class, function (JobProcessing $event): void {
                if ($event->connectionName !== 'sync') {
                    $this->app->make(QueueWorkerMonitor::class)->beat();
                }
            });
        }

        // Peran kit menjadi ability Gate: pemegang hak (atau superadmin) lolos ability itu.
        if (config('lir-kit.register_gate') && Features::enabled(Features::ACCESS)) {
            Gate::before(function (?Authenticatable $user, string $ability) {
                $access = $this->app->make(Access::class);

                return $user !== null && $access->knows($ability) && $access->allows($user, $ability) ? true : null;
            });
        }

        if ($this->app->runningInConsole()) {
            $this->commands(self::consoleCommands());

            if (Features::enabled(Features::HEALTH)) {
                $this->commands([ScheduleRunTaskCommand::class]);
            }

            if (SkipBoostUpdateCommand::needed()) {
                $this->commands([SkipBoostUpdateCommand::class]);
            }

            $this->publishes([__DIR__.'/../config/lir-kit.php' => config_path('lir-kit.php')], 'lir-kit-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/lir-kit')], 'lir-kit-views');
            $this->publishes([__DIR__.'/../resources/js' => resource_path('js/lir-kit')], 'lir-kit-js');

            // Ikon install (PWA): dua PNG yang disalin ke public/pwa dan menjadi milik proyek, supaya browser mau
            // menawarkan Install. Ganti dengan logo aplikasi; berkasnya tidak ikut diperbarui oleh lir-kit:update.
            $this->publishes([__DIR__.'/../stubs/pwa' => public_path('pwa')], 'lir-kit-pwa');

            // Publish yang menyalin semua berkas (dari installer, atau dengan --force) mencatat versinya, agar lir-kit:update
            // dan pemeriksaan kesiapan tahu versinya dari mana pun berkas itu datang.
            Event::listen(VendorTagPublished::class, function (VendorTagPublished $event): void {
                if ($event->tag === 'lir-kit-js') {
                    $this->app->make(KitComponents::class)->recordIfCurrent(KitVersion::current());
                }
            });
            foreach (['username' => '2026_06_01_000002_add_username_to_users_table.php', 'phone' => '2026_06_01_000003_add_phone_to_users_table.php'] as $column => $migration) {
                $this->publishes([__DIR__.'/../stubs/migrations/'.$migration => database_path('migrations/'.$migration)], 'lir-kit-'.$column);
            }

            $this->publishes([
                __DIR__.'/../stubs/migrations/2026_07_02_000000_add_ulid_to_users_table.php' => database_path('migrations/2026_07_02_000000_add_ulid_to_users_table.php'),
            ], 'lir-kit-ulid');

            $this->publishes([
                __DIR__.'/../stubs/migrations/2026_07_04_000000_add_profile_to_users_table.php' => database_path('migrations/2026_07_04_000000_add_profile_to_users_table.php'),
            ], 'lir-kit-profile');

            // Bahasa Indonesia untuk pesan Laravel dan Fortify: berkasnya menjadi milik aplikasi.
            $this->publishes([__DIR__.'/../stubs/fresh/lang' => $this->app->langPath()], 'lir-kit-lang');

            // Starter: halaman dan layout yang menjadi milik proyek (tidak pernah ditimpa tanpa --force).
            $this->publishes([
                __DIR__.'/../stubs/starter/js' => resource_path('js'),
                __DIR__.'/../stubs/starter/css/lir-kit-starter.css' => resource_path('css/lir-kit-starter.css'),
                __DIR__.'/../stubs/starter/routes/lir-kit-pages.php' => base_path('routes/lir-kit-pages.php'),
            ], 'lir-kit-starter');
        }
    }

    /**
     * Perintah artisan kit yang aktif menurut bagian yang dinyalakan. Juga dibaca halaman Perintah Artisan, yang berjalan
     * di permintaan web (perintah baru terdaftar di konsol).
     *
     * @return list<class-string>
     */
    public static function consoleCommands(): array
    {
        return array_values(array_filter([
            InstallCommand::class,
            UpdateCommand::class,
            FillUsernamesCommand::class,
            Features::enabled(Features::HEALTH) ? DoctorCommand::class : null,
            Features::enabled(Features::ACCESS) ? GrantRoleCommand::class : null,
            Features::enabled(Features::AUDIT) ? VerifyAuditCommand::class : null,
            Features::enabled(Features::LICENSE) ? LicenseCheckCommand::class : null,
            Features::enabled(Features::NOTIFICATIONS) ? NotifyCommand::class : null,
            Features::enabled(Features::SSO) ? SsoOnlyCommand::class : null,
        ]));
    }

    /**
     * Lewat HTTP kernel: grup yang hanya didaftarkan di router tertimpa saat kernel dibangun.
     */
    private function appendToWebGroup(string $middleware): void
    {
        $this->app->booted(function () use ($middleware) {
            $kernel = $this->app->make(Kernel::class);

            if (method_exists($kernel, 'appendMiddlewareToGroup') && isset($kernel->getMiddlewareGroups()['web'])) {
                $kernel->appendMiddlewareToGroup('web', $middleware);
            }
        });
    }
}
