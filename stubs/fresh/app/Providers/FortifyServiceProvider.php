<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Lir\Kit\Http\Middleware\EnsurePasswordLoginAllowed;
use Lir\Kit\Http\Middleware\EnsureSingleSession;
use Lir\Kit\LirKit;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureLoginPipeline();
        $this->configureRateLimiting();
    }

    private function configureActions(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        // The first field takes an email or a username, and a switched-off account is refused.
        Fortify::authenticateUsing(fn (Request $request) => LirKit::attemptLogin(
            (string) $request->input('email'),
            (string) $request->input('password'),
        ));
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canRegister' => Features::enabled(Features::registration()),
            'demo' => $this->demoAccounts(),
        ] + LirKit::loginProps($request)));
        Fortify::registerView(fn () => Inertia::render('auth/register'));
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('auth/forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]));
        Fortify::verifyEmailView(fn () => Inertia::render('auth/verify-email'));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * The demo accounts shown on the sign-in page: only on a local machine, and only those that exist. The superadmin
     * is left out, unless it is the only demo account there is.
     *
     * @return list<array{email: string, password: string, label: string}>
     */
    private function demoAccounts(): array
    {
        if (! app()->isLocal()) {
            return [];
        }

        $shown = ['admin@example.com' => 'Admin', 'member@example.com' => 'Member'];
        $found = User::query()->whereIn('email', array_keys($shown))->pluck('email')->all();

        if ($found === []) {
            $shown = [DemoSeeder::EMAIL => 'Superadmin'];
            $found = User::query()->where('email', DemoSeeder::EMAIL)->pluck('email')->all();
        }

        return collect($shown)->only($found)
            ->map(fn (string $label, string $email) => ['email' => $email, 'password' => 'password', 'label' => $label])
            ->values()->all();
    }

    /**
     * Fortify's own login steps plus the kit's two guards: password sign-in is closed in "email code only" mode,
     * and a second sign-in asks first when one session per account is on.
     */
    private function configureLoginPipeline(): void
    {
        Fortify::authenticateThrough(fn () => array_filter([
            EnsurePasswordLoginAllowed::class,
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            EnsureSingleSession::class,
            Features::enabled(Features::twoFactorAuthentication()) ? RedirectIfTwoFactorAuthenticatable::class : null,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));
    }
}
