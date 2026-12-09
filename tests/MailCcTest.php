<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Notifications\EmailChangedNotification;
use Lir\Kit\Notifications\EmailChangeLinkNotification;
use Lir\Kit\Notifications\LoginCodeNotification;
use Lir\Kit\Notifications\UserInvitationNotification;
use Lir\Kit\Services\MailSettings;

class ReportReady extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Laporan')->line('Siap.');
    }
}

class CompanyResetPassword extends ResetPassword {}

function mailSettings(array $values = []): array
{
    return $values + ['enabled' => true, 'host' => 'smtp.contoh.co.id', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'no-reply@contoh.co.id', 'from_name' => 'Contoh'];
}

/** Menyimpan pengaturan, lalu mengirim lewat mailer di memori dan mengembalikan CC pesan terakhir. */
function copiesOf(Closure $send): array
{
    config(['mail.default' => 'array']);
    Mail::purge('array');
    $send();
    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();

    expect($messages)->not->toBeEmpty();

    return array_map(fn ($address) => $address->getAddress(), $messages->last()->getOriginalMessage()->getCc());
}

beforeEach(function () {
    Route::get('/reset/{token}', fn () => '')->name('password.reset');
    Route::get('/verify/{id}/{hash}', fn () => '')->name('verification.verify');
    $this->admin = $this->manager();
    $this->actingAs($this->admin)->putJson('/lir-kit/mail-settings', mailSettings(['cc' => 'arsip@contoh.co.id; audit@contoh.co.id arsip@contoh.co.id']))
        ->assertOk()->assertJsonPath('cc', 'arsip@contoh.co.id, audit@contoh.co.id');
});

it('copies ordinary mail to the CC addresses', function () {
    expect(copiesOf(fn () => $this->admin->notify(new ReportReady)))->toBe(['arsip@contoh.co.id', 'audit@contoh.co.id']);
});

it('never copies mail that lets its reader into an account', function (Closure $notification) {
    expect(copiesOf(fn () => $this->admin->notify($notification())))->toBe([]);
})->with([
    'sign-in code' => [fn () => new LoginCodeNotification('123456', 10)],
    'invitation' => [fn () => new UserInvitationNotification('https://contoh.test/login', 'https://contoh.test/reset/abc', null, false)],
    'password reset' => [fn () => new ResetPassword('abc')],
    'the application\'s own reset' => [fn () => new CompanyResetPassword('abc')],
    'email verification' => [fn () => new VerifyEmail],
    'email change confirmation' => [fn () => new EmailChangeLinkNotification('Budi', 'budi.baru@contoh.co.id', 'https://contoh.test/email-change/abc', '9 Desember 2026 10:00')],
    'email change undo' => [fn () => new EmailChangedNotification('Budi', 'budi.baru@contoh.co.id', null, '8 Desember 2026 10:00', 'https://contoh.test/email-change/def', '15 Desember 2026 10:00')],
]);

it('leaves out what the application lists as secret', function () {
    config(['lir-kit.mail_cc_except' => [ReportReady::class]]);

    expect(copiesOf(fn () => $this->admin->notify(new ReportReady)))->toBe([]);
});

it('does not copy someone who already gets the message', function () {
    expect(copiesOf(fn () => Mail::raw('Halo', fn ($m) => $m->to('ARSIP@contoh.co.id')->subject('Halo'))))->toBe(['audit@contoh.co.id']);
});

it('copies nothing while the saved mail settings are off', function () {
    $this->putJson('/lir-kit/mail-settings', mailSettings(['enabled' => false]))->assertOk();

    expect(copiesOf(fn () => $this->admin->notify(new ReportReady)))->toBe([]);
});

it('keeps the CC when an older screen saves without it, and clears it when sent empty', function () {
    $this->putJson('/lir-kit/mail-settings', mailSettings())->assertOk()->assertJsonPath('cc', 'arsip@contoh.co.id, audit@contoh.co.id');
    $this->putJson('/lir-kit/mail-settings', mailSettings(['cc' => '']))->assertOk()->assertJsonPath('cc', '');

    expect(app(MailSettings::class)->ccAddresses())->toBe([]);
});

it('refuses a CC list with a bad address or too many', function (string $cc) {
    $this->putJson('/lir-kit/mail-settings', mailSettings(['cc' => $cc]))->assertUnprocessable()->assertJsonValidationErrors('cc');
})->with(['bukan-email', implode(',', array_map(fn ($i) => "a{$i}@contoh.co.id", range(1, 11)))]);
