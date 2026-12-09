<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;

/**
 * Cara orang masuk (kata sandi, kode email, atau keduanya) dan aturan kode sekali pakai. Berlaku untuk seluruh
 * instalasi: harus diketahui sebelum ada yang masuk. Nilai default ada di config/lir-kit.php. Bila SSO diatur sebagai
 * satu-satunya jalan masuk (SsoSettings::only()), kata sandi maupun kode tidak diizinkan, apa pun modenya.
 */
class LoginMethod
{
    public const PASSWORD = 'password';

    public const OTP = 'otp';

    public const BOTH = 'both';

    public const MODES = [self::PASSWORD, self::OTP, self::BOTH];

    private const KEY = 'login_method';

    private const FIELDS = ['mode', 'length', 'ttl_minutes', 'max_attempts', 'resend_seconds', 'max_requests_per_hour'];

    /**
     * @return array{mode: string, length: int, ttl_minutes: int, max_attempts: int, resend_seconds: int, max_requests_per_hour: int}
     */
    public function all(): array
    {
        $stored = Setting::read(self::KEY);
        $merged = array_merge(array_intersect_key((array) config('lir-kit.login'), array_flip(self::FIELDS)), (array) $stored);

        return [
            // Bila bagian kode email dimatikan, hanya kata sandi yang berlaku apa pun simpanannya.
            'mode' => Features::enabled(Features::OTP) && in_array($merged['mode'], self::MODES, true) ? $merged['mode'] : self::PASSWORD,
            'length' => (int) $merged['length'],
            'ttl_minutes' => (int) $merged['ttl_minutes'],
            'max_attempts' => (int) $merged['max_attempts'],
            'resend_seconds' => (int) $merged['resend_seconds'],
            'max_requests_per_hour' => (int) $merged['max_requests_per_hour'],
        ];
    }

    /**
     * @param  array<string, int|string>  $values
     */
    public function save(array $values): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => array_intersect_key($values, array_flip(self::FIELDS))]);
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    public function mode(): string
    {
        return $this->all()['mode'];
    }

    public function passwordAllowed(): bool
    {
        return $this->mode() !== self::OTP && ! $this->ssoOnly();
    }

    public function otpAllowed(): bool
    {
        return $this->mode() !== self::PASSWORD && ! $this->ssoOnly();
    }

    /**
     * Apakah SSO satu-satunya jalan masuk.
     */
    public function ssoOnly(): bool
    {
        return Features::enabled(Features::SSO) && app(SsoSettings::class)->only();
    }

    /**
     * Pesan untuk kata sandi atau kode yang ditolak selama SSO satu-satunya jalan masuk.
     */
    public function ssoOnlyMessage(): string
    {
        return __('Masuk hanya bisa lewat :name.', ['name' => app(SsoSettings::class)->all()['label']]);
    }

    /**
     * Apakah kode boleh ditampilkan di halaman: hanya saat development (APP_ENV=local), tidak pernah di tempat lain.
     */
    public function showsCodeLocally(): bool
    {
        return app()->environment('local') && (bool) config('lir-kit.login.show_code_locally');
    }
}
