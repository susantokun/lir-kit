<?php

namespace Lir\Kit\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Models\Setting;
use Lir\Kit\Notifications\LoginNoticeNotification;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Email peringatan masuk: dikirim ke pemilik akun saat akunnya dipakai masuk lagi setelah lama tidak dipakai, atau
 * dari jenis perangkat yang belum pernah dipakai. Satu pilihan untuk seluruh aplikasi (masuk terjadi sebelum
 * perusahaan dipilih), berawal dari config 'lir-kit.sessions.login_notice*'; admin bisa menggantinya di Metode Masuk.
 */
class LoginNotice
{
    private const KEY = 'login_notice';

    public function __construct(private Locales $locales, private LoginMethod $methods) {}

    /**
     * @return array{enabled: bool, days: int, new_device: bool}
     */
    public function settings(): array
    {
        try {
            $stored = Setting::read(self::KEY);
        } catch (Throwable) {
            $stored = [];
        }

        return [
            'enabled' => (bool) ($stored['enabled'] ?? filter_var(config('lir-kit.sessions.login_notice', true), FILTER_VALIDATE_BOOL)),
            'days' => max(1, (int) ($stored['days'] ?? config('lir-kit.sessions.login_notice_days', 30))),
            'new_device' => (bool) ($stored['new_device'] ?? filter_var(config('lir-kit.sessions.login_notice_new_device', true), FILTER_VALIDATE_BOOL)),
        ];
    }

    /**
     * @param  array{enabled: bool, days: int, new_device: bool}  $settings
     */
    public function save(array $settings): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'enabled' => (bool) $settings['enabled'],
            'days' => max(1, (int) $settings['days']),
            'new_device' => (bool) $settings['new_device'],
        ]]);
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    /**
     * Dipanggil saat berhasil masuk, sebelum riwayat mencatat yang ini. $lastLogin null = masuk pertama kali (tidak
     * diperingatkan). Gagal mengirim tidak pernah menggagalkan proses masuk.
     */
    public function check(Authenticatable $user, ?CarbonInterface $lastLogin, bool $newDevice, string $device, string $ip): void
    {
        $settings = $this->settings();
        $email = trim((string) ($user->email ?? ''));

        if (! $settings['enabled'] || $lastLogin === null || $email === '') {
            return;
        }

        $idleDays = (int) floor($lastLogin->diffInDays(now(), true));
        $idle = $idleDays >= $settings['days'];
        $newDevice = $newDevice && $settings['new_device'];

        if (! $idle && ! $newDevice) {
            return;
        }

        $notification = new LoginNoticeNotification(
            (string) ($user->name ?? ''),
            $idle ? $idleDays : null,
            $newDevice,
            $device,
            $ip,
            now()->translatedFormat('j F Y H:i'),
            // Tanpa kata sandi (hanya kode email atau SSO), mengatur ulang kata sandi tidak menolong: arahkan ke admin.
            $this->methods->passwordAllowed() && Route::has('password.request') ? route('password.request') : null,
        );

        if (($locale = $this->locales->ofUser($user)) !== null) {
            $notification->locale($locale);
        }

        // Dikirim setelah halaman terkirim, agar server email yang lambat tidak menahan proses masuk.
        defer(function () use ($email, $notification) {
            try {
                Notification::route('mail', $email)->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }, always: true);
    }
}
