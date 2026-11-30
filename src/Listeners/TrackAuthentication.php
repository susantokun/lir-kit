<?php

namespace Lir\Kit\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Services\UsernameLogin;

/**
 * Follows Laravel's own sign-in events, so every way of signing in is covered: the password form, an emailed code,
 * single sign-on, and "remember me".
 */
class TrackAuthentication
{
    public function __construct(private SessionTracker $tracker) {}

    public function login(Login $event): void
    {
        if ($event->guard !== config('lir-kit.guard') || ! request()->hasSession()) {
            return;
        }

        $this->tracker->start($event->user, request()->session());
        $this->tracker->record('berhasil', $event->user);
    }

    public function failed(Failed $event): void
    {
        if ($event->guard !== config('lir-kit.guard')) {
            return;
        }

        $login = (string) ($event->credentials['email'] ?? $event->credentials[app(UsernameLogin::class)->column()] ?? '');
        $this->tracker->record('gagal', $event->user, $login, $event->user === null ? __('Akun tidak ditemukan') : __('Kata sandi salah'));
    }

    public function logout(Logout $event): void
    {
        if ($event->guard !== config('lir-kit.guard') || $event->user === null) {
            return;
        }

        $row = request()->hasSession() ? rescue(fn () => $this->tracker->current(request()->session()), null, false) : null;

        // A session the kit just ended for being replaced already has its own line in the history.
        if ($row !== null && $row->ended_at !== null) {
            return;
        }

        if ($row !== null) {
            $this->tracker->end($row, 'logout');
        }

        $this->tracker->record('keluar', $event->user);
    }
}
