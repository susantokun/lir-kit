<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Models\LoginHistory;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Support\TenantKey;
use Lir\Kit\Tests\TestUser;

/** Pengguna aplikasi yang mewajibkan verifikasi email. */
class UnverifiedTestUser extends TestUser implements MustVerifyEmail
{
    use Illuminate\Auth\MustVerifyEmail;

    protected $table = 'users';
}

beforeEach(function () {
    Gate::define('lir-kit.manage', fn () => true);
});

it('keeps the last sign-in of every account when old history is cleared', function () {
    config(['lir-kit.sessions.keep_days' => 30]);
    $row = fn (string $user, string $event, int $daysAgo) => LoginHistory::query()->create(['user_id' => $user, 'event' => $event, 'created_at' => now()->subDays($daysAgo)]);
    $older = $row('7', 'berhasil', 400);
    $last = $row('7', 'berhasil', 300);
    $failed = $row('7', 'gagal', 200);
    $recent = $row('8', 'berhasil', 5);

    app(SessionTracker::class)->prune();

    expect(LoginHistory::query()->pluck('id')->sort()->values()->all())->toBe([$last->id, $recent->id])
        ->and(LoginHistory::query()->whereKey([$older->id, $failed->id])->exists())->toBeFalse();
});

it('closes the kit to an account whose email is not verified yet, apart from its own account routes', function () {
    $person = UnverifiedTestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $this->actingAs($person)->getJson('/lir-kit/users')->assertForbidden();
    $this->actingAs($person)->getJson('/lir-kit/email-change')->assertOk();
    $this->actingAs($person)->getJson('/lir-kit/login-history')->assertOk();
    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($person)->postJson('/lir-kit/email-change', ['email' => 'budi.benar@contoh.co.id'])->assertCreated()
        ->assertJsonPath('pending.email', 'budi.benar@contoh.co.id');

    $person->markEmailAsVerified();
    $this->actingAs($person->refresh())->getJson('/lir-kit/users')->assertOk();
});

it('sends the verification and reset emails in the kit template and language', function () {
    app()->setLocale('id');
    Route::get('reset-password/{token}', fn () => '')->name('password.reset');
    Route::get('email/verify/{id}/{hash}', fn () => '')->name('verification.verify');
    app('router')->getRoutes()->refreshNameLookups();
    $person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $verify = (new VerifyEmail)->toMail($person);
    $reset = (new ResetPassword('token-uji'))->toMail($person);

    expect($verify->view)->toBe(['lir-kit::mail.system', 'lir-kit::mail.system-text'])
        ->and($verify->viewData['title'])->toBe('Verifikasi email Anda')
        ->and($verify->viewData['action']['url'])->toContain('/email/verify/')
        ->and($reset->viewData['title'])->toBe('Atur ulang kata sandi')
        ->and($reset->viewData['action']['url'])->toContain('/reset-password/token-uji')
        ->and($reset->viewData['body'])->toContain('Budi,');
});

it('writes links and names as they are in the plain text mail, and escapes them in the html one', function () {
    Route::get('email/verify/{id}/{hash}', fn () => '')->name('verification.verify');
    app('router')->getRoutes()->refreshNameLookups();
    $person = TestUser::query()->create(['name' => "Donna <b>O'Neil</b>", 'email' => 'donna@contoh.co.id']);

    $mail = (new VerifyEmail)->toMail($person);
    [$html, $text] = array_map(fn (string $view) => view($view, $mail->viewData)->render(), $mail->view);
    $url = $mail->viewData['action']['url'];

    expect($url)->toContain('&signature=')
        ->and($text)->toContain("Donna <b>O'Neil</b>,")->toContain($url)
        ->and($html)->toContain('href="'.e($url).'"')->not->toContain('<b>');
});

it('makes the tenant columns text when the app uses string tenant ids', function () {
    config(['lir-kit.tenant_key' => 'string']);
    Schema::create('uji_tenant', fn (Blueprint $table) => TenantKey::column($table));
    Schema::create('uji_tenant_kosong', fn (Blueprint $table) => TenantKey::column($table, nullable: true));

    expect(Schema::getColumnType('uji_tenant', 'tenant_id'))->toBe('varchar')
        ->and(Schema::getColumnType('uji_tenant_kosong', 'tenant_id'))->toBe('varchar');
});

it('answers an unverified account in the app language', function () {
    app()->setLocale('en');
    $person = UnverifiedTestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $this->actingAs($person)->getJson('/lir-kit/users')->assertForbidden()->assertJsonPath('message', 'Your email address is not verified.');
    app()->setLocale('id');
    $this->actingAs($person)->getJson('/lir-kit/users')->assertForbidden()->assertJsonPath('message', 'Email Anda belum diverifikasi.');
});

it('lets an admin resend the verification email to an unverified account only', function () {
    config(['lir-kit.user_model' => UnverifiedTestUser::class, 'lir-kit.hide_superadmin' => false]);
    Route::get('email/verify/{id}/{hash}', fn () => '')->name('verification.verify');
    app('router')->getRoutes()->refreshNameLookups();
    Illuminate\Support\Facades\Notification::fake();
    $admin = UnverifiedTestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $admin->markEmailAsVerified();
    $person = UnverifiedTestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $this->actingAs($admin)->getJson('/lir-kit/users')->assertJsonPath('supports_verification_mail', true);
    $this->actingAs($admin)->postJson("/lir-kit/users/{$person->id}/verification")->assertOk();

    Illuminate\Support\Facades\Notification::assertSentTo($person, VerifyEmail::class);
    expect(Lir\Kit\Models\AuditLog::query()->where('action', 'kirim_verifikasi_email')->exists())->toBeTrue();

    $person->markEmailAsVerified();
    $this->actingAs($admin)->postJson("/lir-kit/users/{$person->id}/verification")->assertUnprocessable()->assertJsonValidationErrors('user');
});

it('does not resend verification when the app does not require it', function () {
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $this->actingAs($admin)->getJson('/lir-kit/users')->assertJsonPath('supports_verification_mail', false);
    $this->actingAs($admin)->postJson("/lir-kit/users/{$person->id}/verification")->assertUnprocessable();
});

it('sends the verification link to a new account only when no invitation goes out', function (bool $invite) {
    config(['lir-kit.user_model' => UnverifiedTestUser::class, 'lir-kit.hide_superadmin' => false]);
    Route::get('email/verify/{id}/{hash}', fn () => '')->name('verification.verify');
    app('router')->getRoutes()->refreshNameLookups();
    Illuminate\Support\Facades\Notification::fake();
    $admin = UnverifiedTestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $admin->markEmailAsVerified();

    $this->actingAs($admin)->postJson('/lir-kit/users', ['name' => 'Baru', 'email' => 'baru@contoh.co.id', 'email_verified' => false, 'send_invitation' => $invite])
        ->assertSuccessful();

    $person = UnverifiedTestUser::query()->where('email', 'baru@contoh.co.id')->firstOrFail();
    $invite
        ? Illuminate\Support\Facades\Notification::assertNotSentTo($person, VerifyEmail::class)
        : Illuminate\Support\Facades\Notification::assertSentTo($person, VerifyEmail::class);
})->with(['with an invitation' => [true], 'without an invitation' => [false]]);

it('lists only the accounts that have not verified their email', function () {
    config(['lir-kit.hide_superadmin' => false]);
    $admin = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id', 'email_verified_at' => now()]);
    TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $this->actingAs($admin)->getJson('/lir-kit/users?verification=unverified')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'budi@contoh.co.id');
});

it('verifies the email once the password is reset from the emailed link', function () {
    $person = UnverifiedTestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    event(new Illuminate\Auth\Events\PasswordReset($person));

    expect($person->refresh()->hasVerifiedEmail())->toBeTrue();
});

it('files each audit action under the object it touches', function (string $action, string $entity) {
    expect(Lir\Kit\Services\AuditTrail::entityFor($action))->toBe($entity);
})->with([
    ['kirim_tautan_kata_sandi', 'user'],
    ['kirim_verifikasi_email', 'user'],
    ['undang_anggota_perusahaan', 'user'],
    ['minta_ganti_email', 'user'],
    ['ganti_email', 'user'],
    ['ubah_perusahaan', 'perusahaan'],
    ['hapus_anggota_perusahaan', 'perusahaan'],
    ['ajukan_perpanjangan', 'perusahaan'],
    ['buat_token_api', 'integrasi'],
    ['lihat_rahasia_webhook', 'integrasi'],
]);

it('sends an expired verification link back to the verification page instead of a bare 403', function () {
    Route::middleware(['web', 'auth'])->group(function () {
        Route::get('email/verify', fn () => 'verifikasi')->name('verification.notice');
        Route::get('email/verify/{id}/{hash}', fn () => 'ok')->middleware('signed')->name('verification.verify');
    });
    app('router')->getRoutes()->refreshNameLookups();
    $person = UnverifiedTestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
    $expired = Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $person->id, 'hash' => sha1($person->email)]);

    $this->actingAs($person)->get($expired)->assertRedirect('/email/verify')->assertSessionHas('status', 'verification-link-invalid');

    $person->markEmailAsVerified();
    $this->actingAs($person->refresh())->get($expired)->assertRedirect('/');
});

it('sends at most one verification email a minute to the same person', function () {
    app()->setLocale('id');
    config(['lir-kit.user_model' => UnverifiedTestUser::class, 'lir-kit.hide_superadmin' => false]);
    Route::get('email/verify/{id}/{hash}', fn () => '')->name('verification.verify');
    app('router')->getRoutes()->refreshNameLookups();
    Illuminate\Support\Facades\Notification::fake();
    $admin = UnverifiedTestUser::query()->create(['name' => 'Admin', 'email' => 'admin@contoh.co.id']);
    $admin->markEmailAsVerified();
    $person = UnverifiedTestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);

    $this->actingAs($admin)->postJson("/lir-kit/users/{$person->id}/verification")->assertOk();
    $this->actingAs($admin)->postJson("/lir-kit/users/{$person->id}/verification")->assertUnprocessable()
        ->assertJsonPath('errors.user.0', 'Email baru saja dikirim. Tunggu sebentar sebelum mengirim lagi.');

    $this->travel(61)->seconds();
    $this->actingAs($admin)->postJson("/lir-kit/users/{$person->id}/verification")->assertOk();
    Illuminate\Support\Facades\Notification::assertSentToTimes($person, VerifyEmail::class, 2);
});

it('clears email changes that can no longer be used', function () {
    $row = fn (array $attributes) => Lir\Kit\Models\EmailChange::query()->create($attributes + ['user_id' => '7', 'email' => 'baru@contoh.co.id', 'old_email' => 'lama@contoh.co.id', 'expires_at' => now()->addDay()]);
    $waiting = $row([]);
    $expired = $row(['expires_at' => now()->subMinute()]);
    $revertable = $row(['verified_at' => now(), 'revert_until' => now()->addDay()]);
    $settled = $row(['verified_at' => now()->subWeeks(2), 'revert_until' => now()->subWeek()]);

    app(SessionTracker::class)->prune();

    expect(Lir\Kit\Models\EmailChange::query()->pluck('id')->sort()->values()->all())->toBe([$waiting->id, $revertable->id]);
});

it('forgets the email changes of a deleted account', function () {
    $person = TestUser::query()->create(['name' => 'Budi', 'email' => 'budi@contoh.co.id']);
    Lir\Kit\Models\EmailChange::query()->create(['user_id' => (string) $person->id, 'email' => 'baru@contoh.co.id', 'old_email' => 'budi@contoh.co.id', 'expires_at' => now()->addDay()]);

    $person->delete();

    expect(Lir\Kit\Models\EmailChange::query()->count())->toBe(0);
});
