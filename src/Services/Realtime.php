<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Broadcast;
use Lir\Kit\Events\NoticeSent;
use Lir\Kit\Features;
use Throwable;

/**
 * Notifikasi lonceng seketika lewat Laravel Reverb (atau broadcaster lain yang memakai protokol Pusher).
 *
 * Kit hanya menumpang di broadcasting aplikasi: paket `laravel/reverb`, proses `reverb:start`, dan `window.Echo` tetap
 * milik proyek. Bagian ini mati secara bawaan (config 'lir-kit.notifications.realtime'), jadi proyek yang tidak
 * menyalakannya berjalan persis seperti sebelumnya: lonceng bertanya sendiri tiap 60 detik.
 */
class Realtime
{
    /** Pola kanal privat satu orang; Echo menambahkan awalan "private-" sendiri. */
    public const CHANNEL = 'lir-kit.user.{userId}';

    /** Nama event yang didengar lonceng. Di frontend ditulis dengan awalan titik ('.notice.sent'). */
    public const EVENT = 'notice.sent';

    /** Driver broadcast yang tidak sampai ke browser: pengaturan menyala, tetapi tidak ada yang mendengar. */
    public const SILENT_DRIVERS = ['null', 'log', 'array'];

    /**
     * Apakah aplikasi meminta lonceng seketika. Dibaca dengan nilai bawaan karena config proyek yang sudah terpasang
     * (dan tidak diperbarui `lir-kit:update`) belum memuat kunci ini.
     */
    public function enabled(): bool
    {
        return Features::enabled(Features::NOTIFICATIONS) && (bool) config('lir-kit.notifications.realtime', false);
    }

    /**
     * Menyala dan benar-benar sampai ke browser. Inilah yang dipakai lonceng dan pengirim pemberitahuan.
     */
    public function active(): bool
    {
        return $this->enabled() && ! $this->silent();
    }

    /**
     * Driver broadcast yang diam (null, log, atau array): tidak ada pesan yang keluar, jadi lonceng tetap memakai
     * polling. Dilaporkan Kesiapan Sistem agar salah setel tidak lolos diam-diam.
     */
    public function silent(): bool
    {
        return in_array((string) config('broadcasting.default'), self::SILENT_DRIVERS, true);
    }

    /**
     * Kanal privat milik satu orang. Primary key, bukan ulid: nilainya tetap dan hanya pemiliknya yang boleh mendengar.
     */
    public function channelFor(int|string $userId): string
    {
        return 'lir-kit.user.'.$userId;
    }

    /**
     * Hanya pemilik kanal. Dipakai Broadcast::channel() saat klien meminta izin berlangganan, dan bisa diuji langsung.
     */
    public function authorizes(?Authenticatable $user, int|string $userId): bool
    {
        return $user !== null && (string) $user->getAuthIdentifier() === (string) $userId;
    }

    /**
     * Mendaftarkan izin kanal; dipanggil sekali saat aplikasi menyala. Rute `/broadcasting/auth` tetap milik aplikasi
     * (`php artisan install:broadcasting`), karena kit tidak mendaftarkan rute halaman milik proyek.
     */
    public function register(): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            Broadcast::channel(self::CHANNEL, fn (Authenticatable $user, string $userId) => $this->authorizes($user, $userId));
        } catch (Throwable $e) {
            // Aplikasi memakai pengelola broadcast sendiri, atau belum memasang broadcasting sama sekali.
            report($e);
        }
    }

    /**
     * Memberi tahu browser orang ini bahwa ada pemberitahuan baru. Kegagalan tidak pernah menggagalkan pengirimnya.
     */
    public function ping(int|string $userId): void
    {
        if (! $this->active()) {
            return;
        }

        try {
            NoticeSent::dispatch($this->channelFor($userId));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Driver broadcast yang dipakai, untuk pesan Kesiapan Sistem.
     */
    public function driver(): string
    {
        return (string) config('broadcasting.default');
    }

    /**
     * Apakah aplikasi sudah punya rute izin kanal (`php artisan install:broadcasting` mendaftarkannya).
     */
    public function hasAuthRoute(): bool
    {
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if ($route->uri() === 'broadcasting/auth') {
                return true;
            }
        }

        return false;
    }
}
