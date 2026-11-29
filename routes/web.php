<?php

use Illuminate\Support\Facades\Route;
use Lir\Kit\Features;
use Lir\Kit\Http\Controllers\LocaleController;
use Lir\Kit\Http\Controllers\OtpLoginController;
use Lir\Kit\Http\Controllers\SiteSettingsController;

/*
| Langkah masuk dengan kode email. Halaman login milik aplikasi menampilkannya (lihat LirKit::loginProps()).
*/
if (Features::enabled(Features::OTP)) {
    Route::middleware(config('lir-kit.routes.web_middleware'))->prefix('login/otp')->name('lir.otp.')->group(function () {
        Route::post('send', [OtpLoginController::class, 'send'])->middleware('throttle:10,1')->name('send');
        Route::post('verify', [OtpLoginController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
        Route::post('resend', [OtpLoginController::class, 'resend'])->middleware('throttle:10,1')->name('resend');
        Route::post('cancel', [OtpLoginController::class, 'cancel'])->name('cancel');
    });
}

/*
| Logo dan favicon situs (Pengaturan > Situs). Terbuka untuk siapa saja karena halaman masuk juga menampilkannya.
*/
if (Features::enabled(Features::SITE)) {
    Route::middleware('web')->get(trim((string) config('lir-kit.routes.api_prefix'), '/').'/site/{kind}', [SiteSettingsController::class, 'asset'])
        ->whereIn('kind', ['logo', 'favicon'])->name('lir-kit.site.asset');
}

/*
| Bahasa pilihan sendiri. Terbuka juga untuk tamu (halaman masuk); tamu hanya menyimpan cookie.
*/
if (Features::enabled(Features::LOCALE)) {
    Route::middleware(['web', 'throttle:30,1'])->put(trim((string) config('lir-kit.routes.api_prefix'), '/').'/locale', [LocaleController::class, 'update'])
        ->name('lir-kit.locale.update');
}
