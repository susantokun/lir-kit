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
                ...$request->user()->only(['name', 'email', 'email_verified_at']),
                'id' => LirKit::userId($request->user()),
                'avatar' => $request->user()->avatar ? url('/avatar/'.LirKit::userId($request->user())).'?v='.md5($request->user()->avatar) : null,
            ] : null],
            // Nama situs, logo, dan favicon dari Pengaturan > Situs (dibagikan ke semua halaman, termasuk halaman masuk).
            // Bahasa permintaan ini dan pilihannya (README, "Bahasa per pengguna").
            'lirLocale' => fn () => LirKit::locale(),
            'site' => fn () => LirKit::site(),
            // Strip lisensi: diam sampai LIR_LICENSE_ENFORCE menyala dan lisensi hampir habis atau sudah lewat.
            'license' => fn () => LirKit::license(),
            // Yang boleh dilakukan orang ini (hak dari perannya), agar menu bisa menyembunyikan yang tidak bisa dibuka.
            'menuPermissions' => fn () => LirKit::permissions($request->user()),
            // Bagian kit yang menyala (config 'lir-kit.features'); menu menyembunyikan halaman dari bagian yang mati.
            'features' => fn () => LirKit::features(),
            'tenancy' => fn () => LirKit::tenancy($request->user()),
            'subscription' => fn () => $request->user() ? LirKit::subscription() : null,
            'status' => fn () => $request->session()->get('status'),
            // Susunan sidebar tersimpan, dibagikan ke semua halaman (lihat README, "Pakai editor menu").
            'twoFactor' => fn () => ['enabled' => (bool) $request->session()->get('demo_2fa') && $request->session()->get('demo_2fa_confirmed'), 'pending' => (bool) $request->session()->get('demo_2fa') && ! $request->session()->get('demo_2fa_confirmed')],
            'menuOverrides' => fn () => $request->user() ? LirKit::menuOverrides() : [],
        ];
    }
}
