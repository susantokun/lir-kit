<?php

namespace Lir\Kit\Support;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Services\DesignSettings;

/**
 * Email verifikasi dan reset kata sandi bawaan Laravel memakai template sistem kit (bahasa aplikasi, warna aksen),
 * sama dengan email kit lainnya. Aplikasi yang sudah mengatur toMailUsing sendiri tidak diganti.
 */
final class AuthMails
{
    public static function register(): void
    {
        if (VerifyEmail::$toMailCallback === null) {
            VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => self::message(
                __('Verifikasi email :app', ['app' => self::app()]),
                __('Verifikasi email Anda'),
                [
                    __('Halo :nama,', ['nama' => (string) ($notifiable->name ?? '')]),
                    __('Tekan tombol di bawah untuk memastikan email ini milik Anda. Akun :app baru bisa dipakai setelah email diverifikasi.', ['app' => self::app()]),
                    __('Tautan ini berlaku :menit menit. Bila Anda tidak merasa mendaftar, abaikan email ini.', ['menit' => (int) config('auth.verification.expire', 60)]),
                ],
                __('Verifikasi email'),
                $url,
            ));
        }

        if (ResetPassword::$toMailCallback === null) {
            ResetPassword::toMailUsing(fn (object $notifiable, string $token) => self::message(
                __('Atur ulang kata sandi :app', ['app' => self::app()]),
                __('Atur ulang kata sandi'),
                [
                    __('Halo :nama,', ['nama' => (string) ($notifiable->name ?? '')]),
                    __('Kami menerima permintaan mengatur ulang kata sandi akun Anda di :app. Tekan tombol di bawah untuk membuat kata sandi baru.', ['app' => self::app()]),
                    __('Tautan ini berlaku :menit menit. Bila bukan Anda yang memintanya, abaikan email ini; kata sandi Anda tidak berubah.', [
                        'menit' => (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60),
                    ]),
                ],
                __('Atur ulang kata sandi'),
                self::resetUrl($notifiable, $token),
            ));
        }
    }

    private static function resetUrl(object $notifiable, string $token): string
    {
        if (ResetPassword::$createUrlCallback !== null) {
            return (string) call_user_func(ResetPassword::$createUrlCallback, $notifiable, $token);
        }

        $email = method_exists($notifiable, 'getEmailForPasswordReset') ? $notifiable->getEmailForPasswordReset() : ($notifiable->email ?? '');

        return Route::has('password.reset')
            ? route('password.reset', ['token' => $token, 'email' => $email])
            : url('reset-password/'.$token.'?email='.urlencode((string) $email));
    }

    /**
     * @param  list<string>  $lines
     */
    private static function message(string $subject, string $title, array $lines, string $label, string $url): MailMessage
    {
        $accent = app(DesignSettings::class)->mailAccent();

        return (new MailMessage)->subject($subject)->view(['lir-kit::mail.system', 'lir-kit::mail.system-text'], [
            'subject' => $subject,
            'title' => $title,
            'body' => implode("\n\n", $lines),
            'code' => null,
            'action' => ['label' => $label, 'url' => $url, 'text' => ThemeColor::textOn($accent)],
            'accent' => $accent,
            'app' => self::app(),
        ]);
    }

    private static function app(): string
    {
        return (string) config('app.name');
    }
}
