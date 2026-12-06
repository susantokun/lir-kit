<?php

namespace Lir\Kit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Lir\Kit\Http\Controllers\SsoLoginController;
use Lir\Kit\Models\MenuSetting;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\AuthPageSettings;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Services\Locales;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\SsoSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\Webhooks;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPreferences;
use Lir\Kit\Support\Licensing\LicenseConfig;
use Lir\Kit\Support\Licensing\LicenseState;

/**
 * What the application's own pages need from the kit.
 */
class LirKit
{
    /**
     * Props to merge into the login page, e.g.
     *   Inertia::render('auth/login', [...] + LirKit::loginProps($request))
     * The page then shows the password form, the emailed-code form, or a switch between them.
     *
     * @return array{loginMode: string, otpEmail: ?string, otpLength: int, resendIn: int, devCode: ?string, usernameLogin: bool, ssoLogin: ?array{label: string, url: string, only: bool}, ssoConflict: ?array<string, mixed>, notice?: string}
     */
    public static function loginProps(Request $request): array
    {
        $method = app(LoginMethod::class);
        $email = $method->otpAllowed() ? $request->session()->get('lir_otp_email') : null;
        $email = is_string($email) ? $email : null;

        return [
            'loginMode' => $method->mode(),
            'otpEmail' => $email,
            'otpLength' => $method->all()['length'],
            'resendIn' => $email === null ? 0 : RateLimiter::availableIn('lir-code:wait:'.$email),
            'devCode' => $email !== null && $method->showsCodeLocally() ? $request->session()->get('lir_otp_dev_code') : null,
            'usernameLogin' => app(UsernameLogin::class)->enabled(),
        ] + self::noticeProps($request) + self::ssoProps($request);
    }

    /**
     * Tells the login page that this browser's session was ended by a sign-in elsewhere. The key is left out
     * otherwise, so a `notice` the application shares itself is not blanked.
     *
     * @return array{notice?: string}
     */
    private static function noticeProps(Request $request): array
    {
        return $request->session()->get('notice') === 'replaced' ? ['notice' => 'replaced'] : [];
    }

    /**
     * The SSO button (null while SSO is off or not fully set up; `only` when it is the one way in), and the other
     * session a person coming back from the provider is asked to end.
     *
     * @return array{ssoLogin: ?array{label: string, url: string, only: bool}, ssoConflict: ?array<string, mixed>}
     */
    private static function ssoProps(Request $request): array
    {
        $settings = app(SsoSettings::class);

        if (! Features::enabled(Features::SSO) || ! $settings->ready()) {
            return ['ssoLogin' => null, 'ssoConflict' => null];
        }

        $pending = $request->session()->get(SsoLoginController::PENDING);

        return [
            'ssoLogin' => ['label' => $settings->all()['label'], 'url' => route('lir.sso.redirect', [], false), 'only' => $settings->only()],
            'ssoConflict' => is_array($pending) ? $pending['conflict'] : null,
        ];
    }

    /**
     * For the password sign-in: the account when the login (email, or username when switched on) and password are
     * right and it is active; null otherwise, and always null while SSO is the only way in. With Fortify:
     *   Fortify::authenticateUsing(fn (Request $request) => LirKit::attemptLogin((string) $request->input('email'), (string) $request->input('password')));
     */
    public static function attemptLogin(string $login, string $password): ?Authenticatable
    {
        if (app(LoginMethod::class)->ssoOnly()) {
            return null;
        }

        return app(UsernameLogin::class)->attempt($login, $password);
    }

    /**
     * Users this viewer must not learn about (hidden superadmins), for the application's own lists:
     *   User::query()->whereNotIn('id', LirKit::hiddenUserIds($request->user()))
     * Empty unless config 'lir-kit.hide_superadmin' is on and the viewer is not a superadmin.
     *
     * @return list<string>
     */
    public static function hiddenUserIds(?Authenticatable $viewer): array
    {
        return app(SuperadminVisibility::class)->hiddenUserIds($viewer);
    }

    /**
     * Which parts of the kit are switched on (config 'lir-kit.features'), to share with every page (e.g. as the Inertia
     * prop `features`) so the starter's menu leaves out what is off. Every part is on unless the application says otherwise.
     *
     * @return array<string, bool>
     */
    public static function features(): array
    {
        // `tenants` only appears while on, and `subscription` only while off under companies, so a menu shows the pages
        // of both exactly then.
        // `api` and `webhooks` are off unless switched on, so they too only appear while on.
        // `license` stays off for the pages until the license limits something (a public key and enforcement on), so the
        // License page leaves the menu of an application that is not sold with a license.
        return array_merge(Features::all(), ['license' => Features::enabled(Features::LICENSE) && LicenseConfig::enforced() && LicenseConfig::configured()])
            + (ApiTokens::enabled() ? ['api' => true] : [])
            + (Webhooks::enabled() ? ['webhooks' => true] : [])
            + (Tenancy::enabled() ? ['tenants' => true] : [])
            + (Tenancy::enabled() && ! Subscription::enabled() ? ['subscription' => false] : []);
    }

    /**
     * To share with every page (as the Inertia prop `tenancy`) for the company switcher; null while companies are off
     * or for a guest.
     *
     * @return array{current: ?string, slug: ?string, can_create: bool, items: list<array{id: string, slug: string, name: string, level: string}>}|null
     */
    public static function tenancy(?Authenticatable $user): ?array
    {
        if (! Tenancy::enabled() || $user === null) {
            return null;
        }

        $tenancy = app(Tenancy::class);
        $items = $tenancy->of($user);
        $current = $tenancy->current($user);

        return [
            'current' => $current?->ulid,
            'slug' => $current?->slug,
            'can_create' => $tenancy->canCreate($user),
            // False: the menu leaves out what every company shares (sign-in, site, design, license).
            'platform' => $tenancy->runsPlatform($user),
            'items' => $items->map(fn ($tenant) => ['id' => $tenant->ulid, 'slug' => $tenant->slug, 'name' => $tenant->name, 'level' => $tenant->getAttribute('level')])->values()->all(),
        ];
    }

    /**
     * The slug of the company in use, for addresses such as "/{company}/dashboard"; null without one.
     */
    public static function companySlug(?Authenticatable $user = null): ?string
    {
        return Tenancy::enabled() ? app(Tenancy::class)->current($user)?->slug : null;
    }

    /**
     * Whether the current company's package and the installation's license allow a feature such as "SALES.invoice".
     */
    public static function companyAllows(string $feature): bool
    {
        $company = Tenancy::enabled() ? app(Tenancy::class)->current() : null;

        return app(Subscription::class)->allows($company, $feature);
    }

    /**
     * To share with every page (e.g. as the Inertia prop `subscription`) for a banner; null while companies or subscriptions are off.
     *
     * @return array{status: string, read_only: bool, expires_at: string|null, days_left: int|null, grace_ends_at: string|null}|null
     */
    public static function subscription(): ?array
    {
        return Tenancy::enabled() ? app(Subscription::class)->shared() : null;
    }

    /**
     * Tells the webhooks listening to this event, in the company given or the one in use. Nothing happens while
     * webhooks are off. Name your events in config 'lir-kit.webhooks.events' so they can be chosen on the screen.
     *
     * @param  array<string, mixed>  $data
     */
    public static function webhook(string $event, array $data = [], ?int $tenantId = null): void
    {
        app(Webhooks::class)->dispatch($event, $data, $tenantId);
    }

    /**
     * The primary key of the company in use, for the application's own queries and relations; null without one.
     */
    public static function tenantId(): ?int
    {
        return Tenancy::enabled() ? app(Tenancy::class)->currentId() : null;
    }

    /**
     * Runs the callback inside a company (queued jobs, commands).
     */
    public static function actingAsTenant(int $tenantId, \Closure $callback): mixed
    {
        return app(Tenancy::class)->actingAs($tenantId, $callback);
    }

    /**
     * The language of this request and the ones on offer, to share with every page (e.g. as the Inertia prop
     * `lirLocale`): the kit's React texts follow `current`, and the language switch shows `available`.
     *
     * @return array{current: string, available: list<array{code: string, label: string}>}
     */
    public static function locale(): array
    {
        $available = [];

        if (Features::enabled(Features::LOCALE)) {
            foreach (app(Locales::class)->available() as $code => $label) {
                $available[] = ['code' => (string) $code, 'label' => (string) $label];
            }
        }

        return ['current' => app()->getLocale(), 'available' => $available];
    }

    /**
     * What this person may do, to share with every page (as the Inertia prop `menuPermissions`) so the menu can hide
     * what they cannot open. Empty for a guest; every permission for a superadmin. With the `access` part off there
     * are no kit roles to read, so it lists the known permissions the application's Gate allows.
     *
     * @return list<string>
     */
    public static function permissions(?Authenticatable $user): array
    {
        $access = app(Access::class);

        if ($user === null || Features::enabled(Features::ACCESS)) {
            return self::withPageAbilities($access->permissionsOf($user));
        }

        $gate = Gate::forUser($user);

        return self::withPageAbilities(array_values(array_filter($access->keys(), fn (string $ability) => $gate->allows($ability))));
    }

    /**
     * The starter menu asks for "lir-kit.menu", ".audit", ".mail", ".design", ".health" and ".api". Without an
     * ability of their own, those pages follow 'ability'.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private static function withPageAbilities(array $permissions): array
    {
        $general = in_array(config('lir-kit.ability'), $permissions, true);

        // The API & Webhook page only exists while one of the two is on.
        $pages = ['menu', 'audit', 'mail', 'design', 'health', ...(ApiTokens::enabled() || Webhooks::enabled() ? ['api'] : [])];

        foreach ($pages as $page) {
            if ($general && config("lir-kit.{$page}_ability") === null) {
                $permissions[] = "lir-kit.{$page}";
            }
        }

        return $permissions;
    }

    /**
     * How the site presents itself (Pengaturan > Situs), to share with every page, also the sign-in ones (e.g. as the
     * Inertia prop `site`): the name (the app's own name until one is saved), a short line, a contact email, and the
     * URLs of the logo and favicon (null until uploaded), the design (see design()), which the kit's page frames apply,
     * and the words of the sign-in pages' branded panel (see authPage()).
     *
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string, design: array<string, ?string>, auth: array{headline: ?string, tagline: ?string, points: list<array{icon: ?string, text: string}>, footer: ?string}}
     */
    public static function site(): array
    {
        $preferences = self::preferences();

        return self::identity() + ['design' => self::design(), 'auth' => self::authPage()] + ($preferences === null ? [] : ['preferences' => $preferences]);
    }

    /**
     * The words saved for the branded panel of the sign-in pages (Pengaturan > Desain); null and no points where the
     * page keeps its own. Already part of site().
     *
     * @return array{headline: ?string, tagline: ?string, points: list<array{icon: ?string, text: string}>, footer: ?string}
     */
    public static function authPage(): array
    {
        return Features::enabled(Features::DESIGN)
            ? app(AuthPageSettings::class)->all()
            : ['headline' => null, 'tagline' => null, 'points' => [], 'footer' => null];
    }

    /**
     * The signed-in person's theme and sidebar; null for a guest. Part of site() once signed in.
     *
     * @return array{appearance: ?string, sidebar_open: ?bool}|null
     */
    public static function preferences(): ?array
    {
        $user = Auth::guard(config('lir-kit.guard'))->user();

        return $user === null ? null : Arr::only(app(UserPreferences::class)->of($user), ['appearance', 'sidebar_open']);
    }

    /**
     * How the application looks (Pengaturan > Desain, falling back to config 'lir-kit.design'). Already part of site().
     * A null setting means the page keeps its own look.
     *
     * @return array<string, ?string>
     */
    public static function design(): array
    {
        return app(DesignSettings::class)->effective();
    }

    /**
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    private static function identity(): array
    {
        if (! Features::enabled(Features::SITE)) {
            return ['name' => (string) config('app.name'), 'tagline' => null, 'contact_email' => null, 'logo' => null, 'favicon' => null];
        }

        try {
            return app(SiteSettings::class)->present();
        } catch (\Throwable) {
            // The settings table does not exist yet (fresh install, running migrations).
            return ['name' => (string) config('app.name'), 'tagline' => null, 'contact_email' => null, 'logo' => null, 'favicon' => null];
        }
    }

    /**
     * What every page needs for a license banner (share it as the Inertia prop `license`): the status, whether the
     * app is read-only, a message for the person, and the expiry. Quiet (no message) until enforcement is on.
     *
     * @return array{status: string, read_only: bool, message: string|null, expires_at: string|null, days_left: int|null}
     */
    public static function license(): array
    {
        if (! Features::enabled(Features::LICENSE)) {
            return ['status' => 'unconfigured', 'read_only' => false, 'message' => null, 'expires_at' => null, 'days_left' => null];
        }

        try {
            return app(LicenseState::class)->shared();
        } catch (\Throwable) {
            return ['status' => 'unconfigured', 'read_only' => false, 'message' => null, 'expires_at' => null, 'days_left' => null];
        }
    }

    /**
     * The id of a user to send to the browser: the ulid when config 'lir-kit.ulid.enabled' is on, otherwise the
     * primary key. Use it for `auth.user.id`, so the kit's screens recognise the person signed in.
     */
    public static function userId(?Authenticatable $user): int|string|null
    {
        if ($user === null) {
            return null;
        }

        $publicIds = app(Support\UserPublicId::class);

        return $publicIds->enabled() && $user instanceof Model ? $publicIds->of($user) : $user->getAuthIdentifier();
    }

    /**
     * The saved sidebar arrangement, to share with every page (e.g. as the Inertia prop `menuOverrides`).
     * Pass the tenant when the current one is not known yet at that point (null = the resolver's tenant).
     *
     * @return list<array<string, mixed>>
     */
    public static function menuOverrides(int|string|null $tenant = null): array
    {
        if (! Features::enabled(Features::MENU)) {
            return [];
        }

        $query = $tenant === null ? MenuSetting::query() : MenuSetting::withoutGlobalScopes()->where('tenant_id', (string) $tenant);

        return $query->orderBy('order_column')->orderBy('id')
            ->get(['key', 'title', 'icon', 'is_visible', 'order_column', 'parent_key', 'kind', 'url', 'new_tab'])
            ->map(fn (MenuSetting $m) => $m->toArray())
            ->all();
    }

    /**
     * Puts a notice behind the bell of one person or several, for the application's own events:
     * LirKit::notify($user->id, 'Tagihan baru', 'Tagihan :number menunggu.', '/tagihan', ['number' => 'INV-1']).
     * Title and message go through __() in the reader's language.
     *
     * @param  int|string|iterable<int|string>  $userIds
     * @param  array<string, string|int>  $params
     */
    public static function notify(int|string|iterable $userIds, string $title, ?string $message = null, ?string $url = null, array $params = [], string $type = 'info'): void
    {
        app(Services\Notifier::class)->send($userIds, $title, $message, $url, $params, $type);
    }
}
