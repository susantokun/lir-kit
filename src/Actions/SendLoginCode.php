<?php

namespace Lir\Kit\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Models\LoginCode;
use Lir\Kit\Notifications\LoginCodeNotification;
use Lir\Kit\Services\Locales;
use Lir\Kit\Services\LoginMethod;
use Throwable;

/**
 * Langkah pertama masuk dengan kode: kirim kode sekali pakai lewat email. Isi dan kecepatan jawaban tidak bergantung
 * pada terdaftar tidaknya alamat, jadi tidak bisa dipakai menebak siapa yang punya akun; batasnya menghitung semua
 * permintaan sama rata.
 */
class SendLoginCode
{
    public function __construct(private LoginMethod $method, private LoginHooks $hooks, private Locales $locales) {}

    /**
     * @return string|null kode yang dikirim, atau null bila tidak ada yang dikirim (tidak ada akun yang bisa dipakai)
     */
    public function handle(string $email, ?string $ip, ?string $userAgent): ?string
    {
        $email = Str::lower(trim($email));
        $rules = $this->method->all();

        $this->guard('lir-code:wait:'.$email, 1, __('Tunggu :seconds detik sebelum meminta kode baru.'));
        $this->guard('lir-code:email:'.$email, $rules['max_requests_per_hour'], __('Terlalu banyak permintaan kode. Coba lagi dalam :seconds detik.'));
        $this->guard('lir-code:ip:'.$ip, (int) config('lir-kit.login.per_ip_per_hour', 20), __('Terlalu banyak permintaan kode. Coba lagi dalam :seconds detik.'));

        RateLimiter::hit('lir-code:wait:'.$email, $rules['resend_seconds']);
        RateLimiter::hit('lir-code:email:'.$email, 3600);
        RateLimiter::hit('lir-code:ip:'.$ip, 3600);

        $user = config('lir-kit.user_model')::query()->where('email', $email)->first();
        $usable = $user !== null && $this->hooks->canReceiveCode($user);

        // Dijalankan untuk setiap permintaan, agar alamat tanpa akun tidak menjawab lebih cepat.
        $code = str_pad((string) random_int(0, (10 ** $rules['length']) - 1), $rules['length'], '0', STR_PAD_LEFT);
        $hash = Hash::make($code);
        LoginCode::query()->where('email', $email)->whereNull('used_at')->update(['expires_at' => now()]);
        LoginCode::query()->where('created_at', '<', now()->subDay())->delete();

        if (! $usable) {
            $this->hooks->recordLogin('gagal', null, $email, __('Permintaan kode masuk untuk akun yang tidak bisa dipakai.'));

            return null;
        }

        LoginCode::query()->create([
            'email' => $email,
            'code_hash' => $hash,
            'expires_at' => now()->addMinutes($rules['ttl_minutes']),
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 255, ''),
        ]);

        $this->sendAfterResponse($user, $email, new LoginCodeNotification($code, $rules['ttl_minutes']));

        return $code;
    }

    /**
     * Email dikirim setelah jawaban terkirim, dan kegagalan dilaporkan, bukan dilempar: lama jawaban (server mail lambat)
     * maupun ada tidaknya galat tidak boleh membocorkan bahwa alamat ini punya akun.
     */
    private function sendAfterResponse(Authenticatable $user, string $email, LoginCodeNotification $notification): void
    {
        if (($locale = $this->locales->ofUser($user)) !== null) {
            $notification->locale($locale);
        }

        $sent = false;

        // Proses yang berjalan lama (tes, worker) menyimpan callback terminating dan memanggilnya lagi di setiap akhir.
        app()->terminating(function () use ($user, $email, $notification, &$sent): void {
            if ($sent) {
                return;
            }

            $sent = true;

            try {
                $user->notify($notification);
            } catch (Throwable $e) {
                report($e);
                $this->hooks->recordLogin('gagal', $user, $email, __('Email kode masuk gagal terkirim.'));
            }
        });
    }

    private function guard(string $key, int $max, string $message): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages(['email' => str_replace(':seconds', (string) RateLimiter::availableIn($key), $message)]);
        }
    }
}
