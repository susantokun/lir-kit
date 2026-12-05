<?php

use Illuminate\Support\Facades\Route;
use Lir\Kit\Features;
use Lir\Kit\LirKit;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\Webhooks;

/*
| Rute halaman starter lir-kit. Tambahkan di routes/web.php:  require __DIR__.'/lir-kit-pages.php';
| Berkas ini milik proyek Anda. Halaman bagian yang dimatikan tidak didaftarkan; datanya tetap dijaga ability di server.
| Dengan perusahaan dinyalakan, halaman berada di "/{perusahaan}/..." dan alamat tanpa awalan mengalihkan ke sana.
| Halaman akun (settings/profile, settings/security, settings/appearance) memakai rute aplikasi Anda sendiri.
*/
$pages = [
    Features::ACCESS => ['access/users' => 'access/users', 'access/roles' => 'access/roles'],
    Features::AUDIT => ['access/audit' => 'access/audit'],
    Features::OTP => ['settings/login-method' => 'settings/login-method'],
    Features::SITE => ['settings/site' => 'settings/site'],
    Features::DESIGN => ['settings/design' => 'settings/design'],
    Features::MAIL => ['settings/mail' => 'settings/mail'],
    Features::MENU => ['settings/menu' => 'settings/menu'],
    Features::LICENSE => ['settings/license' => 'settings/license'],
    Features::HEALTH => ['settings/system-health' => 'settings/system-health'],
];

$routes = [];

// REST API dan webhook mati secara bawaan: halamannya hanya ada bila salah satunya dinyalakan.
if (ApiTokens::enabled() || Webhooks::enabled()) {
    $pages['api'] = ['settings/integrations/api' => 'settings/integrations/api'];
}

if (Tenancy::enabled()) {
    $routes = [
        'settings/companies' => 'settings/companies',
        'settings/companies/{slug}' => 'settings/company',
    ];

    if (Subscription::enabled()) {
        $routes['settings/subscription'] = 'settings/subscription';
    }
}

foreach ($pages as $feature => $enabled) {
    if ($feature === 'api' || Features::enabled($feature)) {
        $routes += $enabled;
    }
}

if (! Tenancy::enabled()) {
    Route::middleware(['auth'])->group(function () use ($routes) {
        foreach ($routes as $uri => $component) {
            Route::inertia($uri, $component);
        }
    });

    return;
}

Route::middleware(['auth', 'lir.tenant'])->prefix('{company}')->group(function () use ($routes) {
    foreach ($routes as $uri => $component) {
        $route = Route::inertia($uri, $component);

        // Anggota biasa tidak punya urusan di halaman Perusahaan.
        if (str_starts_with($uri, 'settings/companies')) {
            $route->middleware('lir.company-manager');
        }
    }
});

// Alamat tanpa awalan (tautan lama, bookmark) menuju halaman yang sama di perusahaan yang sedang dipakai.
Route::middleware(['auth'])->group(function () use ($routes) {
    foreach (array_keys($routes) as $uri) {
        Route::get($uri, function () {
            $company = LirKit::companySlug(request()->user()) ?? abort(403);
            $query = request()->getQueryString();

            return redirect('/'.$company.'/'.request()->path().($query === null ? '' : '?'.$query));
        });
    }
});
