<?php

namespace Lir\Kit\Listeners;

use Lir\Kit\Support\ClientInfo;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\LoginNotice;
use Lir\Kit\Services\Notifier;
use Lir\Kit\Models\LoginHistory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Lir\Kit\Services\SessionTracker;
use Lir\Kit\Services\UsernameLogin;

/**
 * Mengikuti event masuk bawaan Laravel, agar semua cara masuk tercakup: form kata sandi, kode email, single sign-on,
 * dan "ingat saya".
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
        $this->noticeNewDevice($event->user);
        $this->tracker->record('berhasil', $event->user);
    }

    /**
     * Membandingkan dengan riwayat sebelum yang ini dicatat: perangkat baru diberi tahu di lonceng, dan pemilik akun
     * diberi email bila akunnya lama tidak dipakai atau masuk dari perangkat baru (LoginNotice, bisa dimatikan).
     */
    private function noticeNewDevice(Authenticatable $user): void
    {
        $device = (string) ClientInfo::device(request()->userAgent());
        $ip = (string) request()->ip();
        $logins = fn () => LoginHistory::query()->where('user_id', (string) $user->getAuthIdentifier())->where('event', 'berhasil');
        $agents = rescue(fn () => $logins()->distinct()->pluck('user_agent'), null, false);

        // Masuk pertama kali tidak perlu diperingatkan.
        if ($agents === null || $agents->isEmpty()) {
            return;
        }

        // Dibandingkan tanpa versi dan bahasa: peramban yang naik versi tetap perangkat yang sama.
        $newDevice = ! $agents->map(fn ($agent) => ClientInfo::deviceKey($agent))->contains(ClientInfo::deviceKey(request()->userAgent()));
        $lastLogin = rescue(fn () => $logins()->latest('created_at')->first()?->created_at, null, false);

        if ($newDevice) {
            // Tanpa kata sandi (hanya kode email atau SSO), mengganti kata sandi tidak menolong: arahkan ke admin.
            $advice = app(LoginMethod::class)->passwordAllowed()
                ? 'Akun Anda masuk dari :device (:ip). Bila bukan Anda, segera ganti kata sandi.'
                : 'Akun Anda masuk dari :device (:ip). Bila bukan Anda, segera hubungi admin.';

            app(Notifier::class)->send($user->getAuthIdentifier(), 'Masuk dari perangkat baru', $advice, '/settings/security', [
                'device' => $device,
                'ip' => $ip,
            ], 'security');
        }

        app(LoginNotice::class)->check($user, $lastLogin, $newDevice, $device, $ip);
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

        // Sesi yang baru diakhiri kit karena digantikan sudah punya baris sendiri di riwayat.
        if ($row !== null && $row->ended_at !== null) {
            return;
        }

        if ($row !== null) {
            $this->tracker->end($row, 'logout');
        }

        $this->tracker->record('keluar', $event->user);
    }
}
