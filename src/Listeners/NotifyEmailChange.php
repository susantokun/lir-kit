<?php

namespace Lir\Kit\Listeners;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Lir\Kit\Notifications\EmailChangedNotification;
use Lir\Kit\Services\EmailChanges;
use Lir\Kit\Services\Locales;
use Throwable;

/**
 * Memberi tahu alamat email lama setiap kali email pengguna diganti, oleh orangnya sendiri (Akun > Profil) atau oleh admin.
 * Dipasang pada event "updated" model pengguna; matikan dengan config 'lir-kit.email_change_notice'.
 */
class NotifyEmailChange
{
    public function __construct(private Locales $locales) {}

    public function handle(Model $user): void
    {
        // Penggantian lewat konfirmasi (dan pembatalannya) diberitahukan EmailChanges sendiri, lengkap dengan tautan pembatalan.
        if (! config('lir-kit.email_change_notice', true) || ! $user->wasChanged('email') || app(EmailChanges::class)->applying()) {
            return;
        }

        $old = trim((string) $user->getOriginal('email'));
        $new = trim((string) $user->getAttribute('email'));

        // Hanya beda huruf besar-kecil: alamatnya sama, tidak perlu diberi tahu.
        if ($old === '' || strcasecmp($old, $new) === 0) {
            return;
        }

        $actor = auth()->user();
        $byAdmin = $actor instanceof Authenticatable && (string) $actor->getAuthIdentifier() !== (string) $user->getKey();
        $admin = $byAdmin ? trim((string) ($actor->name ?? '')) : '';

        $notification = new EmailChangedNotification(
            (string) $user->getAttribute('name'),
            $new,
            $admin !== '' ? $admin : null,
            now()->translatedFormat('j F Y H:i'),
        );

        if ($user instanceof Authenticatable && ($locale = $this->locales->ofUser($user)) !== null) {
            $notification->locale($locale);
        }

        // Gagal mengirim tidak boleh membatalkan penggantian email yang sudah tersimpan.
        try {
            Notification::route('mail', $old)->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
