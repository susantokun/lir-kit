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
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\TenantInvitation;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\SsoSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Support\Licensing\LicenseState;
use Lir\Kit\Support\ThemeColor;
use Lir\Kit\Support\UserPublicId;

/**
 * Halaman di balik tautan undangan perusahaan. Tautan hanya sampai ke kotak surat yang diundang, jadi akun yang dibuat
 * di sini dianggap emailnya sudah terverifikasi.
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
        // Masuk diakhiri kunjungan Inertia ke halaman polos ini, yang akan dibuka Inertia di kotak di atas halaman masuk.
        // Minta muat ulang halaman penuh.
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
            'sso' => $this->ssoOnly(),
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
     * Mengirim tamu ke halaman masuk lalu mengembalikannya ke sini.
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
        // Tidak ada yang bergabung ke perusahaan yang hanya-baca.
        abort_unless(app(Subscription::class)->isWritable($invitation->tenant), 403, __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.'));

        $sso = $this->ssoOnly();

        if ($state === 'register') {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                // Bila SSO satu-satunya jalan masuk, kata sandi tidak akan pernah dipakai: akun diberi kata sandi yang tidak diketahui siapa pun.
                ...($sso === null ? ['password' => ['required', 'string', 'confirmed', Password::defaults()]] : []),
            ]);
            $license->guardUserQuota();
        }

        $inviter = $invitation->invited_by;

        $user = DB::transaction(function () use ($invitation, $state, $logins, $publicIds, &$data) {
            $user = $state === 'accept' ? Auth::user() : $this->create($invitation, $data, $logins, $publicIds);

            // Yang sudah jadi anggota tetap dengan tingkatnya.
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
                ->with('status', $sso === null ? __('Akun dibuat. Silakan masuk.') : __('Akun dibuat. Silakan masuk lewat :name.', ['name' => $sso]));
        }

        $this->tenancy->switchTo($invitation->tenant);

        return redirect()->to((string) config('lir-kit.redirect_after_login', '/'));
    }

    /**
     * Nama di tombol SSO selama SSO satu-satunya jalan masuk; selain itu null.
     */
    private function ssoOnly(): ?string
    {
        return app(LoginMethod::class)->ssoOnly() ? app(SsoSettings::class)->all()['label'] : null;
    }

    /**
     * Null bila tautan tidak dikenal, sudah dipakai, kedaluwarsa, atau perusahaannya dimatikan.
     */
    private function open(string $token): ?TenantInvitation
    {
        $invitation = TenantInvitation::findByToken($token);

        return $invitation === null || $invitation->isExpired() || ! $invitation->tenant->is_active ? null : $invitation;
    }

    /**
     * 'accept' (masuk sebagai alamat yang diundang), 'other' (masuk sebagai orang lain), 'sign-in' (alamatnya punya akun),
     * atau 'register' (belum punya).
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
     * @param  array{name: string, password?: string}  $data
     */
    private function create(TenantInvitation $invitation, array $data, UsernameLogin $logins, UserPublicId $publicIds): Model
    {
        $attributes = ['name' => $data['name'], 'email' => $invitation->email, 'password' => Hash::make($data['password'] ?? Str::random(64))];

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
     * Memberi tahu pengundang, kecuali akun ini tidak boleh diketahuinya.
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
