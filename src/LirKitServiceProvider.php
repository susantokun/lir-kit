<?php

namespace Lir\Kit;

use Lir\Kit\Console\NotifyCommand;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Lir\Kit\Http\Middleware\EnsureSingleSession;
use Lir\Kit\Http\Middleware\TrackSession;
use Lir\Kit\Listeners\TrackAuthentication;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPhone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Mail\Events\MessageSending;
use Lir\Kit\Console\DoctorCommand;
use Lir\Kit\Console\FillUsernamesCommand;
use Lir\Kit\Services\QueueWorkerMonitor;
use Lir\Kit\Services\SystemHealth;
use Lir\Kit\Listeners\AddMailCc;
use Lir\Kit\Console\GrantRoleCommand;
use Lir\Kit\Console\InstallCommand;
use Lir\Kit\Console\LicenseCheckCommand;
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
use Lir\Kit\Support\EloquentUserDirectory;
use Lir\Kit\Http\Middleware\EnsurePasswordLoginAllowed;
use Lir\Kit\Services\MailSettings;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Http\Middleware\AuthenticateApiToken;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Http\Middleware\EnsureTenant;
use Lir\Kit\Http\Middleware\EnsurePlatform;
use Lir\Kit\Http\Middleware\EnsureCompanyWritable;
use Lir\Kit\Support\DefaultLoginHooks;

class LirKitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lir-kit.php', 'lir-kit');

        // The application replaces this with its own binding to adapt the kit to its rules.
        $this->app->bindIf(LoginHooks::class, DefaultLoginHooks::class);
        $this->app->bindIf(UserDirectory::class, EloquentUserDirectory::class);
        $this->app->singleton(Access::class);
        $this->app->singleton(LicenseState::class);
        $this->app->scoped(UsernameLogin::class);
        $this->app->scoped(UserPhone::class);
        $this->app->scoped(UserProfile::class);
        $this->app->scoped(Tenancy::class);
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

        $this->app['router']->aliasMiddleware('lir.password-allowed', EnsurePasswordLoginAllowed::class);
        $this->app['router']->aliasMiddleware('lir.license-writable', EnsureLicenseWritable::class);
        $this->app['router']->aliasMiddleware('lir.locale', ApplyLocale::class);
        $this->app['router']->aliasMiddleware('lir.single-session', EnsureSingleSession::class);
        $this->app['router']->aliasMiddleware('lir.tenant', EnsureTenant::class);
        $this->app['router']->aliasMiddleware('lir.company-manager', EnsureCompanyManager::class);
        $this->app['router']->aliasMiddleware('lir.platform', EnsurePlatform::class);
        $this->app['router']->aliasMiddleware('lir.company-writable', EnsureCompanyWritable::class);
        $this->app['router']->aliasMiddleware('lir.api', AuthenticateApiToken::class);

        // For the application's own pages: the person's level in the company in use.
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

        // Harmless until someone chooses a language: without a choice the application's locale is left alone.
        if (Features::enabled(Features::LOCALE) && config('lir-kit.locale_middleware', true)) {
            $this->appendToWebGroup(ApplyLocale::class);

        }

        // The sender email saved in the app takes over from the .env one (also for queue workers, which boot the app too).
        // Left alone when the mail part is off, so .env keeps deciding.
        if (Features::enabled(Features::MAIL)) {
            $this->app->booted(fn () => $this->app->make(MailSettings::class)->apply());
            Event::listen(MessageSending::class, [AddMailCc::class, 'handle']);
        }

        if (Features::enabled(Features::NOTIFICATIONS)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('lir-kit:notify')->dailyAt('07:00');
            });
        }

        // Brings renewals and revocations from the portal in. Skipped until a portal and a public key are set.
        if (Features::enabled(Features::LICENSE)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('lir-kit:license-check --jitter=300')
                    ->daily()
                    ->description('lir-kit-license-check')
                    // The random wait must not hold up whatever else is due at the same minute.
                    ->runInBackground()
                    ->when(fn () => LicenseConfig::autoCheck() && LicenseConfig::configured() && LicenseConfig::serverUrl() !== '');
            });
        }

        // Signs of life read by the readiness checks: the scheduler (every minute) and the queue worker (its own loop).
        if (Features::enabled(Features::HEALTH)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->call(fn () => SystemHealth::heartbeat())->name('lir-kit-heartbeat')->everyMinute();
            });

            Event::listen(Looping::class, function (): void {
                $this->app->make(QueueWorkerMonitor::class)->beat();
            });

            // A job run with the sync driver happens inside a web request, which is not a worker.
            Event::listen(JobProcessing::class, function (JobProcessing $event): void {
                if ($event->connectionName !== 'sync') {
                    $this->app->make(QueueWorkerMonitor::class)->beat();
                }
            });
        }

        // Roles of the kit become Gate abilities: whoever holds a permission (or is superadmin) passes that ability.
        if (config('lir-kit.register_gate') && Features::enabled(Features::ACCESS)) {
            Gate::before(function (?Authenticatable $user, string $ability) {
                $access = $this->app->make(Access::class);

                return $user !== null && $access->knows($ability) && $access->allows($user, $ability) ? true : null;
            });
        }

        if ($this->app->runningInConsole()) {
            $this->commands(array_values(array_filter([
                InstallCommand::class,
                FillUsernamesCommand::class,
                Features::enabled(Features::HEALTH) ? DoctorCommand::class : null,
                Features::enabled(Features::ACCESS) ? GrantRoleCommand::class : null,
                Features::enabled(Features::AUDIT) ? VerifyAuditCommand::class : null,
                Features::enabled(Features::LICENSE) ? LicenseCheckCommand::class : null,
                Features::enabled(Features::NOTIFICATIONS) ? NotifyCommand::class : null,
                Features::enabled(Features::SSO) ? SsoOnlyCommand::class : null,
            ])));

            $this->publishes([__DIR__.'/../config/lir-kit.php' => config_path('lir-kit.php')], 'lir-kit-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/lir-kit')], 'lir-kit-views');
            $this->publishes([__DIR__.'/../resources/js' => resource_path('js/lir-kit')], 'lir-kit-js');
            foreach (['username' => '2026_06_01_000002_add_username_to_users_table.php', 'phone' => '2026_06_01_000003_add_phone_to_users_table.php'] as $column => $migration) {
                $this->publishes([__DIR__.'/../stubs/migrations/'.$migration => database_path('migrations/'.$migration)], 'lir-kit-'.$column);
            }

            $this->publishes([
                __DIR__.'/../stubs/migrations/2026_12_05_000001_add_choices_to_lir_kit_user_preferences_table.php' => database_path('migrations/2026_12_05_000001_add_choices_to_lir_kit_user_preferences_table.php'),
            ], 'lir-kit-preferences');

            $this->publishes([
                __DIR__.'/../stubs/migrations/2026_07_02_000000_add_ulid_to_users_table.php' => database_path('migrations/2026_07_02_000000_add_ulid_to_users_table.php'),
            ], 'lir-kit-ulid');

            $this->publishes([
                __DIR__.'/../stubs/migrations/2026_07_04_000000_add_profile_to_users_table.php' => database_path('migrations/2026_07_04_000000_add_profile_to_users_table.php'),
            ], 'lir-kit-profile');

            // Indonesian for the messages of Laravel and Fortify: the files become the application's own.
            $this->publishes([__DIR__.'/../stubs/fresh/lang' => $this->app->langPath()], 'lir-kit-lang');

            // The starter: pages and layout that become the project's own (never overwritten without --force).
            $this->publishes([
                __DIR__.'/../stubs/starter/js' => resource_path('js'),
                __DIR__.'/../stubs/starter/css/lir-kit-starter.css' => resource_path('css/lir-kit-starter.css'),
                __DIR__.'/../stubs/starter/routes/lir-kit-pages.php' => base_path('routes/lir-kit-pages.php'),
            ], 'lir-kit-starter');
        }
    }

    /**
     * Through the HTTP kernel: groups pushed on the router alone are overwritten when the kernel is built.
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
