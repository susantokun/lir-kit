<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Services\EmailChanges;
use Lir\Kit\Services\SiteSettings;

/**
 * Halaman di balik tautan ganti email: konfirmasi (dari email baru) atau pembatalan (dari email lama), memakai halaman
 * starter `auth/email-change` dengan layout halaman masuk. Membuka tautan belum mengubah apa pun, karena pemindai tautan
 * di kotak surat ikut membukanya; perubahan terjadi saat tombolnya ditekan.
 */
class EmailChangeLinkController extends Controller
{
    /** Nama halaman Inertia di starter. */
    public const PAGE = 'auth/email-change';

    public function __construct(private EmailChanges $changes, private SiteSettings $site) {}

    public function show(string $token): Response
    {
        $found = $this->changes->open($token);

        return $this->page($token, $found === null ? 'invalid' : $found[1], $found[0] ?? null);
    }

    public function update(string $token): Response
    {
        $found = $this->changes->open($token);

        if ($found === null) {
            return $this->page($token, 'invalid');
        }

        [$change, $stage, $user] = $found;

        try {
            $stage === EmailChanges::VERIFY ? $this->changes->confirm($change, $user) : $this->changes->revert($change, $user);
        } catch (ValidationException) {
            return $this->page($token, 'taken', $change);
        }

        return $this->page($token, $stage === EmailChanges::VERIFY ? 'changed' : 'reverted', $change);
    }

    private function page(string $token, string $state, ?EmailChange $change = null): Response
    {
        return Inertia::render(self::PAGE, [
            'state' => $state,
            'action' => route('lir-kit.email-change.update', $token),
            'newEmail' => $change?->email,
            'oldEmail' => $change?->old_email,
            'contact' => $this->site->stored()['contact_email'],
            'home' => url('/'),
            'resetPassword' => Route::has('password.request') ? route('password.request') : null,
        ]);
    }
}
