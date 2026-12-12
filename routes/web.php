<?php

use Illuminate\Support\Facades\Route;
use Lir\Kit\Features;
use Lir\Kit\Http\Controllers\EmailChangeLinkController;
use Lir\Kit\Http\Controllers\InvitationController;
use Lir\Kit\Http\Controllers\LocaleController;
use Lir\Kit\Http\Controllers\ManifestController;
use Lir\Kit\Http\Controllers\OtpLoginController;
use Lir\Kit\Http\Controllers\PaymentNotificationController;
use Lir\Kit\Http\Controllers\PreferenceController;
use Lir\Kit\Http\Controllers\SiteSettingsController;
use Lir\Kit\Http\Controllers\SsoLoginController;
use Lir\Kit\Services\Tenancy;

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
| Masuk dengan SSO (OpenID Connect). Callback-nya yang didaftarkan di penyedia.
*/
if (Features::enabled(Features::SSO)) {
    Route::middleware(config('lir-kit.routes.web_middleware'))->prefix('login/sso')->name('lir.sso.')->group(function () {
        Route::get('redirect', [SsoLoginController::class, 'redirect'])->middleware('throttle:20,1')->name('redirect');
        Route::get('callback', [SsoLoginController::class, 'callback'])->middleware('throttle:20,1')->name('callback');
        Route::post('continue', [SsoLoginController::class, 'takeover'])->middleware('throttle:10,1')->name('continue');
        Route::post('cancel', [SsoLoginController::class, 'cancel'])->name('cancel');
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
| Manifest install seperti aplikasi (PWA). Terbuka untuk siapa saja: browser mengambilnya sebelum orang masuk.
*/
if (Features::enabled(Features::PWA)) {
    Route::get('site.webmanifest', ManifestController::class)->name('lir-kit.manifest');
}

/*
| Kabar status pembayaran dari payment gateway. Tanpa sesi dan CSRF (gateway bukan browser); dipercaya lewat tanda tangan
| atau token di Payments::receive(), memakai kunci perusahaan di alamatnya ({company} = slug; tanpa itu perusahaan utama).
*/
if (Features::enabled(Features::INTEGRATIONS)) {
    Route::post(trim((string) config('lir-kit.routes.api_prefix'), '/').'/payments/notify/{provider}/{company?}', PaymentNotificationController::class)
        ->middleware('throttle:120,1')->whereIn('provider', ['midtrans', 'xendit'])->name('lir-kit.payments.notify');
}

/*
| Bahasa pilihan sendiri. Terbuka juga untuk tamu (halaman masuk); tamu hanya menyimpan cookie.
*/
if (Features::enabled(Features::LOCALE)) {
    Route::middleware(['web', 'throttle:30,1'])->put(trim((string) config('lir-kit.routes.api_prefix'), '/').'/locale', [LocaleController::class, 'update'])
        ->name('lir-kit.locale.update');
}

/*
| Tema dan menu samping pilihan sendiri.
*/
Route::middleware(['web', 'auth'.(config('lir-kit.guard') ? ':'.config('lir-kit.guard') : ''), 'throttle:60,1'])
    ->put(trim((string) config('lir-kit.routes.api_prefix'), '/').'/preferences', [PreferenceController::class, 'update'])
    ->name('lir-kit.preferences.update');

/*
| Tautan undangan perusahaan. Terbuka untuk tamu: hanya pemegang tautan dari email yang bisa memakainya.
*/
if (Tenancy::enabled()) {
    Route::middleware(['web', 'throttle:20,1'])->prefix('invitations')->name('lir-kit.invitation.')->group(function () {
        Route::get('{token}', [InvitationController::class, 'show'])->name('show');
        Route::get('{token}/login', [InvitationController::class, 'login'])->name('login');
        Route::post('{token}', [InvitationController::class, 'accept'])->name('accept');
    });
}

/*
| Tautan ganti email (ke alamat lama untuk menyetujui, ke alamat baru untuk membuktikan). Terbuka untuk tamu: yang
| membuktikan adalah kepemilikan kotak surat. Membuka tautan tidak mengubah apa pun; tombolnya yang mengirim POST.
*/
Route::middleware(['web', 'throttle:20,1'])->prefix('email-change')->name('lir-kit.email-change.')->group(function () {
    Route::get('{token}', [EmailChangeLinkController::class, 'show'])->name('show');
    Route::post('{token}', [EmailChangeLinkController::class, 'update'])->name('update');
});
