<?php

namespace Lir\Kit\Listeners;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Events\MessageSending;
use Lir\Kit\Notifications\LoginCodeNotification;
use Lir\Kit\Notifications\TenantInvitationNotification;
use Lir\Kit\Notifications\UserInvitationNotification;
use Lir\Kit\Services\MailSettings;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * Adds the CC addresses of Pengaturan > Email to outgoing mail.
 *
 * Mail that lets its reader into an account is never copied: whoever got the copy could sign in as that person. That
 * covers the sign-in code, the invitation (it may carry a password link), password reset and email verification, their
 * subclasses, and whatever the application lists in config 'lir-kit.mail_cc_except'.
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
            // The settings table is not there yet: send the mail as it is.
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
     * @param  array<string, mixed>  $data  what Laravel says about the message: its notification or mailable class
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
