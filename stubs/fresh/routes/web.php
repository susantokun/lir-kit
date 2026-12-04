<?php

use App\Http\Controllers\AvatarController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::redirect('settings', '/settings/profile');
    Route::inertia('settings/profile', 'settings/profile')->name('profile.edit');
    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
    Route::inertia('settings/security', 'settings/security')->middleware('password.confirm')->name('security.edit');

    Route::post('profile/avatar', [AvatarController::class, 'store'])->name('avatar.store');
    Route::delete('profile/avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');
    Route::get('avatar/{user}', [AvatarController::class, 'show'])->name('avatar.show');
});

require __DIR__.'/lir-kit-pages.php';
