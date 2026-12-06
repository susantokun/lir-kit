<?php

namespace Lir\Kit\Http\Controllers;

use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Notifier;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Password;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\TenantInvitation;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\ThemeColor;
use Lir\Kit\Support\UserPublicId;

/**
 * The page behind the link in a company invitation. The link only reaches the invited mailbox, so an account made
 * here counts as having a verified email.
 */
class InvitationController extends Controller
{
    public function __construct(
        private UserDirectory $users,
        private Tenancy $tenancy,
        private LoginHooks $hooks,
    ) {}

    public function show(Request $request, SiteSettings $site, DesignSettings $design, string $token): View|Response
    {
        // Signing in ends with an Inertia visit to this plain page, which Inertia would open in a box on top of the
        // sign-in page. Ask for a full page load instead.
        if ($request->header('X-Inertia')) {
            return response('', 409, ['X-Inertia-Location' => $request->fullUrl()]);
        }

        $invitation = $this->open($token);
        $company = $invitation?->tenant;
        $accent = $design->accent($company) ?? '#171717';
        $look = $design->effective();
        $identity = $site->stored();

        return view('lir-kit::invitation', [
            'invitation' => $invitation,
            'token' => $token,
            'state' => $invitation === null ? null : $this->state($invitation),
            'appName' => $identity['name'] ?? (string) config('app.name'),
            'tagline' => $identity['tagline'],
            'contact' => $identity['contact_email'],
            'layout' => $look['auth_layout'] ?? 'split',
            'background' => $look['auth_background'] ?? 'dots',
            'appLogo' => $site->pictureUrl('logo'),
            'companyLogo' => $company === null || $company->isMain() ? null : $site->pictureUrl('logo', $company),
            'favicon' => ($company === null || $company->isMain() ? null : $site->pictureUrl('favicon', $company)) ?? $site->pictureUrl('favicon'),
            'accent' => $accent,
            'accentText' => ThemeColor::textOn($accent),
        ]);
    }

    /**
     * Sends a guest to the sign-in page and brings them back here afterwards.
     */
    public function login(Request $request, string $token): RedirectResponse
    {
        $request->session()->put('url.intended', route('lir-kit.invitation.show', $token));
        $login = (string) config('lir-kit.login_route');

        return redirect()->to(Route::has($login) ? route($login) : url('/'));
    }

    public function accept(Request $request, LicenseState $license, UsernameLogin $logins, UserPublicId $publicIds, string $token): RedirectResponse
    {
        $invitation = $this->open($token);

        if ($invitation === null) {
            return redirect()->route('lir-kit.invitation.show', $token);
        }

        $state = $this->state($invitation);
        abort_unless($state === 'accept' || $state === 'register', 403);
        // Nobody joins a company that can only be read.
        abort_unless(app(Subscription::class)->isWritable($invitation->tenant), 403, __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.'));

        if ($state === 'register') {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ]);
            $license->guardUserQuota();
        }

        $inviter = $invitation->invited_by;

        $user = DB::transaction(function () use ($invitation, $state, $logins, $publicIds, &$data) {
            $user = $state === 'accept' ? Auth::user() : $this->create($invitation, $data, $logins, $publicIds);

            // Whoever is already a member keeps the level they have.
            if ($this->tenancy->levelOf($user->getAuthIdentifier(), $invitation->tenant) === null) {
                $this->tenancy->add($invitation->tenant, $user->getAuthIdentifier(), $invitation->level);
            }

            $invitation->delete();

            return $user;
        });

        $this->tenancy->actingAs($invitation->tenant->getKey(), fn () => $this->hooks->audit('terima_undangan_perusahaan', $user, null, ['perusahaan' => $invitation->tenant->name, 'email' => $invitation->email]));

        $this->noticeInviter($inviter, $user, $invitation->tenant);

        if ($state === 'register') {
            $login = (string) config('lir-kit.login_route');

            return redirect()->to(Route::has($login) ? route($login) : url('/'))
                ->with('status', __('Akun dibuat. Silakan masuk.'));
        }

        $this->tenancy->switchTo($invitation->tenant);

        return redirect()->to((string) config('lir-kit.redirect_after_login', '/'));
    }

    /**
     * Null when the link is unknown, used, expired, or its company is switched off.
     */
    private function open(string $token): ?TenantInvitation
    {
        $invitation = TenantInvitation::findByToken($token);

        return $invitation === null || $invitation->isExpired() || ! $invitation->tenant->is_active ? null : $invitation;
    }

    /**
     * 'accept' (signed in as the invited address), 'other' (signed in as someone else), 'sign-in' (the address has an
     * account) or 'register' (it does not yet).
     */
    private function state(TenantInvitation $invitation): string
    {
        $user = Auth::user();

        if ($user !== null) {
            return mb_strtolower((string) $user->getAttribute('email')) === $invitation->email ? 'accept' : 'other';
        }

        return $this->users->query()->where('email', $invitation->email)->exists() ? 'sign-in' : 'register';
    }

    /**
     * @param  array{name: string, password: string}  $data
     */
    private function create(TenantInvitation $invitation, array $data, UsernameLogin $logins, UserPublicId $publicIds): Model
    {
        $attributes = ['name' => $data['name'], 'email' => $invitation->email, 'password' => Hash::make($data['password'])];

        if ($this->users->supportsStatus()) {
            $attributes['status'] = 'active';
        }

        if ($logins->enabled()) {
            $attributes[$logins->column()] = $logins->suggest($invitation->email);
        }

        if ($publicIds->enabled()) {
            $attributes[$publicIds->column()] = $publicIds->generate();
        }

        $user = $this->users->create($attributes);

        if (Schema::hasColumn($this->users->table(), 'email_verified_at')) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    /**
     * Tells whoever invited, unless this is an account they may not learn of.
     */
    private function noticeInviter(?string $inviter, Authenticatable $user, Tenant $company): void
    {
        if ($inviter === null || $inviter === (string) $user->getAuthIdentifier()) {
            return;
        }

        if (app(SuperadminVisibility::class)->hidesUser(app(UserDirectory::class)->find($inviter), $user->getAuthIdentifier())) {
            return;
        }

        app(Notifier::class)->send($inviter, 'Undangan diterima', ':name bergabung ke :company.', "/{$company->slug}/settings/companies/{$company->slug}", [
            'name' => (string) $user->getAttribute('name'),
            'company' => $company->name,
        ], 'invitation');
    }
}
