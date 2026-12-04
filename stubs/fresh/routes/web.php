<?php

use App\Http\Controllers\AvatarController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Lir\Kit\LirKit;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // With companies on, "/dashboard" leads to the dashboard of the company in use.
    Route::get('dashboard', function () {
        $company = LirKit::companySlug(request()->user());

        return $company === null ? Inertia::render('dashboard') : redirect("/{$company}/dashboard");
    })->name('dashboard');

    Route::redirect('settings', '/settings/profile');
    Route::inertia('settings/profile', 'settings/profile')->name('profile.edit');
    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
    Route::inertia('settings/security', 'settings/security')->middleware('password.confirm')->name('security.edit');

    Route::post('profile/avatar', [AvatarController::class, 'store'])->name('avatar.store');
    Route::delete('profile/avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');
    Route::get('avatar/{user}', [AvatarController::class, 'show'])->name('avatar.show');
});

require __DIR__.'/lir-kit-pages.php';

/*
| Halaman milik perusahaan: /{perusahaan}/... Hanya anggotanya yang boleh membuka, dan datanya hanya bisa dibaca
| bila langganannya berakhir. Tambahkan halaman aplikasi di sini, dan alamatnya di COMPANY_PAGES (config/nav.ts).
*/
Route::middleware(['auth', 'verified', 'lir.tenant'])->prefix('{company}')->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('company.dashboard');
});
