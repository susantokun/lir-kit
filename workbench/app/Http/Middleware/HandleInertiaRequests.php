<?php

namespace Workbench\App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Lir\Kit\LirKit;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => $request->user() ? [
                ...$request->user()->only(['name', 'email']),
                'id' => LirKit::userId($request->user()),
                'avatar' => $request->user()->avatar ? url('/avatar/'.LirKit::userId($request->user())).'?v='.md5($request->user()->avatar) : null,
            ] : null],
            // Site name, logo and favicon from Pengaturan > Situs (shared with every page, also the sign-in ones).
            // The language of this request and the ones to choose from (README, "Bahasa per pengguna").
            'lirLocale' => fn () => LirKit::locale(),
            'site' => fn () => LirKit::site(),
            // The license strip: quiet until LIR_LICENSE_ENFORCE is on and the license is about to expire or has lapsed.
            'license' => fn () => LirKit::license(),
            // What this person may do (their roles' permissions), so the menu can leave out what they cannot open.
            'menuPermissions' => fn () => LirKit::permissions($request->user()),
            // Which parts of the kit are on (config 'lir-kit.features'); the menu leaves out the pages of the ones that are off.
            'features' => fn () => LirKit::features(),
            'tenancy' => fn () => LirKit::tenancy($request->user()),
            'subscription' => fn () => $request->user() ? LirKit::subscription() : null,
            'status' => fn () => $request->session()->get('status'),
            // The saved sidebar arrangement, shared with every page (see README, "Pakai editor menu").
            'twoFactor' => fn () => ['enabled' => (bool) $request->session()->get('demo_2fa') && $request->session()->get('demo_2fa_confirmed'), 'pending' => (bool) $request->session()->get('demo_2fa') && ! $request->session()->get('demo_2fa_confirmed')],
            'menuOverrides' => fn () => $request->user() ? LirKit::menuOverrides() : [],
        ];
    }
}
