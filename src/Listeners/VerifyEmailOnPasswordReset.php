<?php

namespace Lir\Kit\Listeners;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\MustVerifyEmail;

/**
 * Tautan atur ulang kata sandi dibuka dari email akun, jadi alamatnya terbukti milik orangnya: tandai terverifikasi,
 * seperti masuk dengan kode email dan menerima undangan.
 */
class VerifyEmailOnPasswordReset
{
    public function handle(PasswordReset $event): void
    {
        if ($event->user instanceof MustVerifyEmail && ! $event->user->hasVerifiedEmail()) {
            $event->user->markEmailAsVerified();
        }
    }
}
