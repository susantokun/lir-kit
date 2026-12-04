<?php

use Illuminate\Support\Facades\Route;
use Lir\Kit\Features;
use Lir\Kit\Services\Tenancy;

/*
| Rute halaman starter lir-kit. Tambahkan di routes/web.php:  require __DIR__.'/lir-kit-pages.php';
| Berkas ini milik proyek Anda. Halaman bagian yang dimatikan tidak didaftarkan; datanya tetap dijaga ability di server.
| Halaman akun (settings/profile, settings/security, settings/appearance) memakai rute aplikasi Anda sendiri.
*/
Route::middleware(['auth'])->group(function () {
    $pages = [
        Features::ACCESS => ['access/users' => 'access/users', 'access/roles' => 'access/roles'],
        Features::AUDIT => ['access/audit' => 'access/audit'],
        Features::OTP => ['settings/login-method' => 'settings/login-method'],
        Features::SITE => ['settings/site' => 'settings/site'],
        Features::DESIGN => ['settings/design' => 'settings/design'],
        Features::MAIL => ['settings/mail' => 'settings/mail'],
        Features::MENU => ['settings/menu' => 'settings/menu'],
        Features::LICENSE => ['settings/license' => 'settings/license'],
        Features::HEALTH => ['settings/integrations' => 'settings/integrations'],
    ];

    if (Tenancy::enabled()) {
        Route::inertia('settings/companies', 'settings/companies');
        Route::inertia('settings/companies/{slug}', 'settings/company');
        Route::inertia('settings/subscription', 'settings/subscription');
    }

    foreach ($pages as $feature => $routes) {
        if (Features::enabled($feature)) {
            foreach ($routes as $uri => $component) {
                Route::inertia($uri, $component);
            }
        }
    }
});
