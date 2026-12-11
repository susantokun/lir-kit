<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Lir\Kit\LirKit;
use Workbench\App\Http\Middleware\HandleInertiaRequests;
use Workbench\App\Models\User;

/*
 * Playground tidak punya Fortify. Rute ini menjawab URL yang sama dengan Fortify (halaman starter mengirim ke sana),
 * jadi halaman berjalan sama persis seperti di proyek yang memakai Fortify.
 */
Route::middleware(['web', HandleInertiaRequests::class])->group(function () {
    Route::get('/', fn () => redirect('/dashboard'));

    // Favicon playground (tanda yang sama dengan kotak logo sidebar); proyek menaruh miliknya di public/.
    Route::get('favicon.svg', fn () => response(file_get_contents(dirname(__DIR__).'/resources/favicon.svg'), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=3600']));

    Route::middleware('guest')->group(function () {
        Route::get('login', fn (Request $request) => Inertia::render('auth/login', [
            'demo' => [
                ['email' => 'admin@example.com', 'password' => 'password', 'label' => 'Admin'],
                ['email' => 'member@example.com', 'password' => 'password', 'label' => 'Member'],
            ],
        ] + LirKit::loginProps($request)))->name('login');

        // Form kata sandi, ditutup kit bila admin memilih "hanya kode email".
        Route::post('login', function (Request $request) {
            // Email atau username (README, "Masuk dengan username").
            $user = LirKit::attemptLogin((string) $request->input('email'), (string) $request->input('password'));

            if ($user === null) {
                throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
            }

            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->intended('/dashboard');
        })->middleware(['lir.password-allowed', 'lir.single-session']);

        Route::get('forgot-password', fn () => Inertia::render('auth/forgot-password'))->name('password.request');

        // Tanpa server mail tautannya ditampilkan di halaman (hanya lokal), seperti kode OTP.
        Route::post('forgot-password', function (Request $request) {
            $request->validate(['email' => ['required', 'email']]);

            $link = null;
            Password::sendResetLink($request->only('email'), function ($user, string $token) use (&$link) {
                $link = url('reset-password/'.$token.'?email='.urlencode($user->email));
            });

            // Jawaban sama, alamatnya punya akun atau tidak, agar halaman tidak membocorkan siapa yang terdaftar.
            return back()->with('status', 'Jika email terdaftar, tautan atur ulang sudah dikirim.'.($link ? ' (Lokal: '.$link.')' : ''));
        })->name('password.email');

        Route::get('reset-password/{token}', fn (Request $request, string $token) => Inertia::render('auth/reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email'),
        ]))->name('password.reset');

        Route::post('reset-password', function (Request $request) {
            $request->validate([
                'token' => ['required'],
                'email' => ['required', 'email'],
                'password' => ['required', 'confirmed', 'min:8'],
            ]);

            $status = Password::reset(
                $request->only('email', 'password', 'password_confirmation', 'token'),
                function (User $user, string $password) {
                    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                    event(new PasswordReset($user));
                },
            );

            if ($status !== Password::PASSWORD_RESET) {
                throw ValidationException::withMessages(['email' => __($status)]);
            }

            return redirect()->route('login')->with('status', 'Kata sandi diubah. Silakan masuk.');
        })->name('password.update');
    });

    // Kit memasukkan orang lalu mengarahkan ke alamat ini (config 'redirect_after_login').
    Route::post('logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');

    // Ditanyakan lagi sebelum halaman sensitif (Fortify: GET dan POST /user/confirm-password).
    Route::get('user/confirm-password', fn () => Inertia::render('auth/confirm-password'))->middleware('auth')->name('password.confirm');
    Route::post('user/confirm-password', function (Request $request) {
        $request->validate(['password' => ['required', 'current_password']]);
        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended('/dashboard');
    })->middleware(['auth', 'throttle:6,1']);

    // Hanya tampilan: playground tidak punya faktor kedua. Kode "123456" lolos tantangan.
    Route::get('two-factor-challenge', fn () => Inertia::render('auth/two-factor-challenge'))->name('two-factor.login');
    Route::post('two-factor-challenge', function (Request $request) {
        if ($request->input('code') !== '123456' && $request->input('recovery_code') !== 'recovery-demo') {
            throw ValidationException::withMessages(['code' => 'Kode tidak valid. Di playground, pakai 123456.']);
        }

        return redirect('/dashboard');
    });

    // Verifikasi email seperti Fortify: tautan bertanda tangan dikirim ke email (driver log di playground).
    Route::get('email/verify', fn (Request $request) => $request->user()->hasVerifiedEmail()
        ? redirect('/dashboard')
        : Inertia::render('auth/verify-email'))->middleware('auth')->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        return redirect('/dashboard?verified=1');
    })->middleware(['auth', 'signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('email/verification-notification', function (Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect('/dashboard');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    })->middleware(['auth', 'throttle:6,1'])->name('verification.send');

    Route::middleware(['auth', 'verified'])->group(function () {
        // Seperti aplikasi baru: dengan perusahaan menyala, dashboard berada di bawah "/{company}/".
        Route::get('dashboard', function () {
            $company = LirKit::companySlug(request()->user());

            return $company === null ? Inertia::render('dashboard') : redirect("/{$company}/dashboard");
        })->name('playground.dashboard');
        Route::get('{company}/dashboard', fn () => Inertia::render('dashboard'))->middleware('lir.tenant');
        Route::get('reports', fn () => Inertia::render('reports'));
        Route::redirect('settings', '/settings/profile');
        foreach (['profile', 'security', 'appearance'] as $page) {
            Route::get('settings/'.$page, fn () => Inertia::render('settings/'.$page))->name('playground.settings.'.$page);
        }

        // Berkas yang sama dengan yang didapat proyek: dengan perusahaan menyala, halaman ini berada di bawah "/{company}/".
        require __DIR__.'/../../stubs/starter/routes/lir-kit-pages.php';

        // Endpoint akun Fortify dalam beberapa baris: profil, kata sandi, dan authenticator tiruan (hanya sesi).
        // Foto profil: rute milik aplikasi (kit hanya memberi pemilihnya). Disajikan lewat rute, tidak di disk publik.
        Route::post('profile/avatar', function (Request $request) {
            $data = $request->validate(
                ['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
                ['avatar.max' => 'Ukuran foto maksimal 2 MB.', 'avatar.image' => 'Berkas harus berupa gambar.', 'avatar.mimes' => 'Foto harus JPG, PNG, atau WebP.'],
            );
            $user = $request->user();
            $user->avatar && Storage::disk('local')->delete($user->avatar);
            $user->forceFill(['avatar' => $data['avatar']->store('avatars', 'local')])->save();

            return back();
        });
        Route::delete('profile/avatar', function (Request $request) {
            $user = $request->user();
            $user->avatar && Storage::disk('local')->delete($user->avatar);
            $user->forceFill(['avatar' => null])->save();

            return back();
        });
        Route::get('avatar/{user}', function (string $user) {
            $path = User::query()->where('ulid', $user)->value('avatar');
            abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

            return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
        });

        Route::put('user/profile-information', function (Request $request) {
            $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255']]);
            $request->user()->forceFill($data)->save();

            return back();
        });
        Route::put('user/password', function (Request $request) {
            $request->validate([
                'current_password' => ['required', 'current_password'],
                'password' => ['required', 'confirmed', 'min:8'],
            ]);
            $request->user()->forceFill(['password' => $request->input('password')])->save();

            return back();
        });
        Route::post('user/two-factor-authentication', fn (Request $request) => tap(back(), fn () => $request->session()->put('demo_2fa', true)));
        Route::delete('user/two-factor-authentication', fn (Request $request) => tap(back(), fn () => $request->session()->forget(['demo_2fa', 'demo_2fa_confirmed'])));
        Route::get('user/two-factor-qr-code', fn () => [
            'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 8 8"><path fill-rule="evenodd" d="M0 0h3v3H0zM5 0h3v3H5zM0 5h3v3H0zM1 1h1v1H1zM6 1h1v1H6zM1 6h1v1H1zM4 4h1v1H4zM6 5h2v1H6zM5 7h1v1H5z"/></svg>',
            'url' => 'otpauth://totp/playground',
        ]);
        Route::get('user/two-factor-secret-key', fn () => ['secretKey' => 'PLAYGROUNDSECRET']);
        Route::get('user/two-factor-recovery-codes', fn () => ['abcd-1234', 'efgh-5678', 'ijkl-9012', 'mnop-3456']);
        Route::post('user/confirmed-two-factor-authentication', function (Request $request) {
            if ($request->input('code') !== '123456') {
                throw ValidationException::withMessages(['code' => 'Kode tidak valid. Di playground, pakai 123456.']);
            }
            $request->session()->put('demo_2fa_confirmed', true);

            return back();
        });
    });

    // Playground memasang middleware Inertia per grup (bukan di grup web), jadi punya fallback sendiri agar 404 membawa
    // akun dan menu. Fallback aplikasi menggantikan fallback kit, seperti di proyek pemakai.
    Route::fallback(fn () => abort(404))->where('fallbackPlaceholder', '^(?!(?:api|lir-api|lir-kit)(?:/|$)).*');
});
