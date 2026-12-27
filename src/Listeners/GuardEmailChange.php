<?php

namespace Lir\Kit\Listeners;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Services\EmailChanges;

/**
 * Menolak orang mengganti email akunnya sendiri secara langsung (mis. lewat action profil Fortify atau rute aplikasi):
 * penggantian harus lewat tautan konfirmasi ke email baru. Admin yang mengganti email
 * orang lain, perintah konsol, dan seeder tidak dicegat.
 */
class GuardEmailChange
{
    public function handle(Model $user): void
    {
        // Diambil di sini, bukan lewat constructor: di Octane pendengar event dibuat dari aplikasi induk worker, yang
        // EmailChanges-nya bukan milik permintaan ini.
        if (! EmailChanges::enabled() || app(EmailChanges::class)->applying() || ! $user->isDirty('email')) {
            return;
        }

        if (strcasecmp(trim((string) $user->getOriginal('email')), trim((string) $user->getAttribute('email'))) === 0) {
            return;
        }

        $actor = auth()->user();

        if (! $actor instanceof Authenticatable || (string) $actor->getAuthIdentifier() !== (string) $user->getKey()) {
            return;
        }

        throw ValidationException::withMessages([
            'email' => __('Email baru harus dikonfirmasi lewat tautan yang dikirim ke email itu. Ganti email lewat halaman Profil.'),
        ])->errorBag('updateProfileInformation');
    }
}
