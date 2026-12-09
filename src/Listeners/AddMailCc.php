<?php

namespace Lir\Kit\Listeners;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Events\MessageSending;
use Lir\Kit\Notifications\EmailChangedNotification;
use Lir\Kit\Notifications\EmailChangeLinkNotification;
use Lir\Kit\Notifications\LoginCodeNotification;
use Lir\Kit\Notifications\TenantInvitationNotification;
use Lir\Kit\Notifications\UserInvitationNotification;
use Lir\Kit\Services\MailSettings;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * Menambahkan alamat CC dari Pengaturan > Email ke email keluar.
 *
 * Email yang membuka akses ke akun tidak pernah disalin: penerima salinan bisa masuk sebagai orang itu. Termasuk kode
 * masuk, undangan (bisa berisi tautan kata sandi), reset kata sandi, verifikasi email, tautan ganti email, turunannya, dan yang didaftar
 * aplikasi di config 'lir-kit.mail_cc_except'.
 */
class AddMailCc
{
    /** @var list<class-string> */
    private const SECRET = [
        LoginCodeNotification::class,
        UserInvitationNotification::class,
        TenantInvitationNotification::class,
        ResetPassword::class,
        VerifyEmail::class,
        // Tautan konfirmasi email baru dan tautan pembatalan dari email lama.
        EmailChangeLinkNotification::class,
        EmailChangedNotification::class,
    ];

    public function __construct(private MailSettings $settings) {}

    public function handle(MessageSending $event): void
    {
        if ($this->carriesSecret($event->data)) {
            return;
        }

        try {
            $addresses = $this->settings->ccAddresses();
        } catch (Throwable) {
            // Tabel pengaturan belum ada: kirim email apa adanya.
            return;
        }

        $already = array_map(
            fn (Address $address) => strtolower($address->getAddress()),
            [...$event->message->getTo(), ...$event->message->getCc(), ...$event->message->getBcc()],
        );

        foreach ($addresses as $address) {
            if (! in_array(strtolower($address), $already, true)) {
                $event->message->addCc($address);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data  info Laravel tentang pesan: class notification atau mailable-nya
     */
    private function carriesSecret(array $data): bool
    {
        $classes = [...self::SECRET, ...(array) config('lir-kit.mail_cc_except', [])];

        foreach (['__laravel_notification', '__laravel_mailable'] as $key) {
            $sent = $data[$key] ?? null;

            foreach ($classes as $class) {
                if (is_string($sent) && is_a($sent, $class, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
