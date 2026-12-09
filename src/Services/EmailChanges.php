<?php

namespace Lir\Kit\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Notifications\EmailChangedNotification;
use Lir\Kit\Notifications\EmailChangeLinkNotification;

/**
 * Mengganti email sendiri: tautan konfirmasi dikirim ke email baru, dan email akun baru diganti setelah tautan itu
 * dibuka. Sesudahnya email lama diberi tahu, dengan tautan untuk membatalkan penggantian bila bukan dia yang memintanya
 * (email lama dipulihkan dan semua sesi diakhiri). Token hanya disimpan sebagai hash, sekali pakai, dan berlaku terbatas.
 */
class EmailChanges
{
    public const VERIFY = 'verify';

    public const REVERT = 'revert';

    /** Sedang menerapkan penggantian yang sah; penjaga dan pemberitahuan di model pengguna membiarkannya lewat. */
    private bool $applying = false;

    public function __construct(
        private UserDirectory $users,
        private Locales $locales,
        private LoginHooks $hooks,
        private SessionTracker $sessions,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('lir-kit.email_change_confirmation', true);
    }

    public function applying(): bool
    {
        return $this->applying;
    }

    /**
     * Penggantian yang masih menunggu konfirmasi email baru.
     */
    public function pending(Model $user): ?EmailChange
    {
        return EmailChange::query()
            ->where('user_id', (string) $user->getKey())
            ->whereNull('verified_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    /**
     * Memulai penggantian: permintaan lain yang belum dikonfirmasi diganti, tautan konfirmasi dikirim ke email baru.
     * Pembatalan dari email lama atas penggantian sebelumnya tetap berlaku.
     */
    public function request(Model $user, string $email): EmailChange
    {
        EmailChange::prune();
        $token = Str::random(64);

        $change = DB::transaction(function () use ($user, $email, $token) {
            $this->cancel($user);

            return EmailChange::query()->create([
                'user_id' => (string) $user->getKey(),
                'email' => $email,
                'old_email' => (string) $user->getAttribute('email'),
                'verify_token' => hash('sha256', $token),
                'expires_at' => $this->minutes('email_change_expires', 60 * 24),
            ]);
        });

        $this->sendLink($user, $change, $token);
        $this->hooks->audit('minta_ganti_email', $this->actor($user), ['email' => $change->old_email], ['email' => $email]);

        return $change;
    }

    /**
     * Mengirim ulang tautan konfirmasi dengan token baru (yang lama tidak berlaku lagi).
     */
    public function resend(Model $user): bool
    {
        $change = $this->pending($user);

        if ($change === null) {
            return false;
        }

        $token = Str::random(64);
        $change->forceFill(['verify_token' => hash('sha256', $token), 'expires_at' => $this->minutes('email_change_expires', 60 * 24)])->save();
        $this->sendLink($user, $change, $token);

        return true;
    }

    /**
     * Membatalkan penggantian yang belum dikonfirmasi.
     */
    public function cancel(Model $user): void
    {
        EmailChange::query()->where('user_id', (string) $user->getKey())->whereNull('verified_at')->delete();
    }

    /**
     * Penggantian di balik tautan, beserta langkahnya (VERIFY atau REVERT); null bila tautan salah, sudah dipakai, atau kedaluwarsa.
     *
     * @return array{0: EmailChange, 1: string, 2: Model}|null
     */
    public function open(string $token): ?array
    {
        $hash = hash('sha256', $token);

        $change = EmailChange::query()->where('verify_token', $hash)->whereNull('verified_at')->where('expires_at', '>', now())->first();
        $stage = self::VERIFY;

        if ($change === null) {
            $change = EmailChange::query()->where('revert_token', $hash)->whereNotNull('verified_at')->where('revert_until', '>', now())->first();
            $stage = self::REVERT;
        }

        $user = $change === null ? null : $this->users->find($change->user_id);

        return $user === null ? null : [$change, $stage, $user];
    }

    /**
     * Email baru terbukti: email akun diganti (langsung terverifikasi), lalu email lama diberi tahu dengan tautan pembatalan.
     */
    public function confirm(EmailChange $change, Model $user): void
    {
        $this->guardAvailable($change->email, $user, fn () => $change->delete());

        $revert = Str::random(64);

        $this->allowing(function () use ($user, $change, $revert) {
            DB::transaction(function () use ($user, $change, $revert) {
                $this->users->update($user, $this->emailAttributes($user, $change->email));
                $change->forceFill([
                    'verified_at' => now(),
                    'verify_token' => null,
                    'revert_token' => hash('sha256', $revert),
                    'revert_until' => $this->minutes('email_change_revert_expires', 60 * 24 * 7),
                ])->save();
                // Permintaan lain yang belum dikonfirmasi tidak berlaku lagi.
                EmailChange::query()->where('user_id', (string) $user->getKey())->whereNull('verified_at')->delete();
            });
        });

        $this->hooks->audit('ganti_email', $this->actor($user), ['email' => $change->old_email], ['email' => $change->email]);
        $this->noticeOldAddress($user, $change, $revert);
    }

    /**
     * Email lama membatalkan penggantian: email lama dipulihkan, semua sesi diakhiri, dan semua penggantian orang ini dihapus.
     */
    public function revert(EmailChange $change, Model $user): void
    {
        $this->guardAvailable($change->old_email, $user, fn () => $change->delete());

        $current = (string) $user->getAttribute('email');

        $this->allowing(function () use ($user, $change) {
            DB::transaction(function () use ($user, $change) {
                $this->users->update($user, $this->emailAttributes($user, $change->old_email));
                EmailChange::query()->where('user_id', (string) $user->getKey())->delete();
            });
        });

        // Siapa pun yang sedang masuk ke akun ini (termasuk yang mengganti email tanpa izin) dikeluarkan.
        $this->sessions->endAll($user->getKey());
        $this->hooks->audit('batalkan_ganti_email', null, ['email' => $current], ['email' => $change->old_email]);
    }

    /**
     * Menjalankan perubahan email yang sah tanpa dicegat penjaga model pengguna.
     */
    public function allowing(Closure $change): mixed
    {
        $previous = $this->applying;
        $this->applying = true;

        try {
            return $change();
        } finally {
            $this->applying = $previous;
        }
    }

    /**
     * Email tujuan tidak boleh sudah dipakai akun lain; bila dipakai, penggantiannya dibuang.
     */
    private function guardAvailable(string $email, Model $user, Closure $discard): void
    {
        $taken = $this->users->query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($taken) {
            $discard();

            throw ValidationException::withMessages(['email' => __('Email itu sudah dipakai akun lain.')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function emailAttributes(Model $user, string $email): array
    {
        $attributes = ['email' => $email];

        // Pemilik kotak surat itu baru saja membuka tautan, jadi emailnya terbukti.
        if (array_key_exists('email_verified_at', $user->getAttributes())) {
            $attributes['email_verified_at'] = now();
        }

        return $attributes;
    }

    private function sendLink(Model $user, EmailChange $change, string $token): void
    {
        $notification = new EmailChangeLinkNotification(
            (string) $user->getAttribute('name'),
            $change->email,
            route('lir-kit.email-change.show', $token),
            $change->expires_at->translatedFormat('j F Y H:i'),
        );

        $this->deliver($user, $change->email, $notification);
    }

    private function noticeOldAddress(Model $user, EmailChange $change, string $revert): void
    {
        if (! config('lir-kit.email_change_notice', true)) {
            return;
        }

        $notification = new EmailChangedNotification(
            (string) $user->getAttribute('name'),
            $change->email,
            null,
            now()->translatedFormat('j F Y H:i'),
            route('lir-kit.email-change.show', $revert),
            $change->revert_until?->translatedFormat('j F Y H:i'),
        );

        $this->deliver($user, $change->old_email, $notification);
    }

    private function deliver(Model $user, string $to, BaseNotification $notification): void
    {
        if ($user instanceof Authenticatable && ($locale = $this->locales->ofUser($user)) !== null) {
            $notification->locale($locale);
        }

        Notification::route('mail', $to)->notify($notification);
    }

    private function minutes(string $key, int $default): Carbon
    {
        return now()->addMinutes(max(5, (int) config("lir-kit.{$key}", $default)));
    }

    private function actor(Model $user): ?Authenticatable
    {
        return $user instanceof Authenticatable ? $user : null;
    }
}
