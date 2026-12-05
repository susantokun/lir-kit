<?php

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Features;
use Lir\Kit\Http\Controllers\PublicApiController;

/*
| Alamat untuk aplikasi luar, dijaga token (tanpa session dan CSRF). Hanya didaftarkan bila API dinyalakan.
*/
Route::prefix((string) config('lir-kit.api.prefix', 'lir-api/v1'))->name('lir-kit.api.')->group(function () {
    Route::get('me', [PublicApiController::class, 'me'])->middleware(['lir.api', SubstituteBindings::class])->name('me');

    if (Features::enabled(Features::ACCESS)) {
        // The users ability is asked in the controller: its name is only read when the call comes in.
        Route::get('users', [PublicApiController::class, 'users'])->middleware(['lir.api', SubstituteBindings::class])->name('users');
    }
});
