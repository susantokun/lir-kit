<?php

namespace Lir\Kit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Lir\Kit\Http\Controllers\SsoLoginController;
use Lir\Kit\Http\Middleware\TrackSession;
use Lir\Kit\Models\MenuSetting;
use Lir\Kit\Services\Access;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\AuthPageSettings;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Services\Integrations\Payments;
use Lir\Kit\Services\Integrations\Telegram;
use Lir\Kit\Services\Integrations\Whatsapp;
use Lir\Kit\Services\Locales;
use Lir\Kit\Services\LoginMethod;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\SsoSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\SuperadminVisibility;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Services\UsernameLogin;
use Lir\Kit\Services\UserPreferences;
use Lir\Kit\Services\Webhooks;
use Lir\Kit\Support\Licensing\LicenseConfig;
use Lir\Kit\Support\Licensing\LicenseState;

/**
 * Yang dibutuhkan halaman aplikasi dari kit.
 */
class LirKit
{
    /**
     * Props untuk digabung ke halaman login, mis.
     *   Inertia::render('auth/login', [...] + LirKit::loginProps($request))
     * Halaman lalu menampilkan form kata sandi, form kode email, atau pengalih di antara keduanya.
     *
     * @return array{loginMode: string, otpEmail: ?string, otpLength: int, resendIn: int, devCode: ?string, usernameLogin: bool, ssoLogin: ?array{label: string, url: string, only: bool}, ssoConflict: ?array<string, mixed>, notice?: string}
     */
    public static function loginProps(Request $request): array
    {
        $method = app(LoginMethod::class);
        $email = $method->otpAllowed() ? $request->session()->get('lir_otp_email') : null;
        $email = is_string($email) ? $email : null;

        return [
            'loginMode' => $method->mode(),
            'otpEmail' => $email,
            'otpLength' => $method->all()['length'],
            'resendIn' => $email === null ? 0 : RateLimiter::availableIn('lir-code:wait:'.$email),
            'devCode' => $email !== null && $method->showsCodeLocally() ? $request->session()->get('lir_otp_dev_code') : null,
            'usernameLogin' => app(UsernameLogin::class)->enabled(),
        ] + self::noticeProps($request) + self::ssoProps($request);
    }

    /**
     * Memberi tahu halaman login bahwa sesi browser ini diakhiri oleh masuk di tempat lain. Selain itu kuncinya tidak
     * dikirim, agar `notice` yang dibagikan aplikasi sendiri tidak terhapus.
     *
     * @return array{notice?: string}
     */
    private static function noticeProps(Request $request): array
    {
        $kept = $request->cookie(TrackSession::NOTICE_COOKIE) === 'replaced';

        if ($kept) {
            Cookie::queue(Cookie::forget(TrackSession::NOTICE_COOKIE));
        }

        return $kept || $request->session()->get('notice') === 'replaced' ? ['notice' => 'replaced'] : [];
    }

    /**
     * Tombol SSO (null selama SSO mati atau belum lengkap; `only` bila SSO satu-satunya jalan masuk), dan sesi lain yang
     * ditawarkan untuk diakhiri kepada orang yang kembali dari penyedia.
     *
     * @return array{ssoLogin: ?array{label: string, url: string, only: bool}, ssoConflict: ?array<string, mixed>}
     */
    private static function ssoProps(Request $request): array
    {
        $settings = app(SsoSettings::class);

        if (! Features::enabled(Features::SSO) || ! $settings->ready()) {
            return ['ssoLogin' => null, 'ssoConflict' => null];
        }

        $pending = $request->session()->get(SsoLoginController::PENDING);

        return [
            'ssoLogin' => ['label' => $settings->all()['label'], 'url' => route('lir.sso.redirect', [], false), 'only' => $settings->only()],
            'ssoConflict' => is_array($pending) ? $pending['conflict'] : null,
        ];
    }

    /**
     * Untuk masuk dengan kata sandi: akunnya bila login (email, atau username bila dinyalakan) dan kata sandi benar serta
     * akun aktif; selain itu null, dan selalu null selama SSO satu-satunya jalan masuk. Dengan Fortify:
     *   Fortify::authenticateUsing(fn (Request $request) => LirKit::attemptLogin((string) $request->input('email'), (string) $request->input('password')));
     */
    public static function attemptLogin(string $login, string $password): ?Authenticatable
    {
        if (app(LoginMethod::class)->ssoOnly()) {
            return null;
        }

        return app(UsernameLogin::class)->attempt($login, $password);
    }

    /**
     * Pengguna yang tidak boleh diketahui penampil ini (superadmin tersembunyi), untuk daftar milik aplikasi:
     *   User::query()->whereNotIn('id', LirKit::hiddenUserIds($request->user()))
     * Kosong kecuali config 'lir-kit.hide_superadmin' menyala dan penampilnya bukan superadmin.
     *
     * @return list<string>
     */
    public static function hiddenUserIds(?Authenticatable $viewer): array
    {
        return app(SuperadminVisibility::class)->hiddenUserIds($viewer);
    }

    /**
     * Bagian kit yang menyala (config 'lir-kit.features'), untuk dibagikan ke setiap halaman (mis. sebagai prop Inertia
     * `features`) agar menu starter menghilangkan yang mati. Semua bagian menyala kecuali aplikasi menyatakan lain.
     *
     * @return array<string, bool>
     */
    public static function features(): array
    {
        // `tenants` hanya muncul saat menyala, dan `subscription` hanya saat mati di bawah perusahaan, agar menu menampilkan
        // halaman keduanya tepat pada saat itu.
        // `api` dan `webhooks` ikut bagian integrasi; siapa yang boleh memakainya diatur lewat hak di tiap perusahaan.
        // `license` tetap mati untuk halaman sampai lisensi membatasi sesuatu (public key dan penegakan menyala), agar halaman
        // Lisensi tidak ada di menu aplikasi yang tidak dijual dengan lisensi.
        return array_merge(Features::all(), ['license' => Features::enabled(Features::LICENSE) && LicenseConfig::enforced() && LicenseConfig::configured()])
            + (ApiTokens::enabled() ? ['api' => true] : [])
            + (Webhooks::enabled() ? ['webhooks' => true] : [])

            + (Tenancy::enabled() ? ['tenants' => true] : [])
            + (Tenancy::enabled() && ! Subscription::enabled() ? ['subscription' => false] : []);
    }

    /**
     * Untuk dibagikan ke setiap halaman (sebagai prop Inertia `tenancy`) bagi pemilih perusahaan; null selama perusahaan
     * mati atau untuk tamu.
     *
     * @return array{current: ?string, slug: ?string, can_create: bool, items: list<array{id: string, slug: string, name: string, level: string}>}|null
     */
    public static function tenancy(?Authenticatable $user): ?array
    {
        if (! Tenancy::enabled() || $user === null) {
            return null;
        }

        $tenancy = app(Tenancy::class);
        $items = $tenancy->of($user);
        $current = $tenancy->current($user);

        return [
            'current' => $current?->ulid,
            'slug' => $current?->slug,
            'can_create' => $tenancy->canCreate($user),
            // False: menu menghilangkan yang dipakai bersama semua perusahaan (masuk, situs, desain, lisensi).
            'platform' => $tenancy->runsPlatform($user),
            'items' => $items->map(fn ($tenant) => ['id' => $tenant->ulid, 'slug' => $tenant->slug, 'name' => $tenant->name, 'level' => $tenant->getAttribute('level')])->values()->all(),
        ];
    }

    /**
     * Slug perusahaan aktif, untuk alamat seperti "/{company}/dashboard"; null bila tidak ada.
     */
    public static function companySlug(?Authenticatable $user = null): ?string
    {
        return Tenancy::enabled() ? app(Tenancy::class)->current($user)?->slug : null;
    }

    /**
     * Apakah paket perusahaan aktif dan lisensi instalasi mengizinkan fitur seperti "SALES.invoice".
     */
    public static function companyAllows(string $feature): bool
    {
        $company = Tenancy::enabled() ? app(Tenancy::class)->current() : null;

        return app(Subscription::class)->allows($company, $feature);
    }

    /**
     * Untuk dibagikan ke setiap halaman (mis. sebagai prop Inertia `subscription`) bagi banner; null selama perusahaan atau langganan mati.
     *
     * @return array{status: string, read_only: bool, expires_at: string|null, days_left: int|null, grace_ends_at: string|null}|null
     */
    public static function subscription(): ?array
    {
        return Tenancy::enabled() ? app(Subscription::class)->shared() : null;
    }

    /**
     * Mengabari webhook yang mendengarkan event ini, di perusahaan yang diberikan atau yang aktif. Tidak terjadi apa pun
     * selama webhook mati. Daftarkan nama event di config 'lir-kit.webhooks.events' agar bisa dipilih di layar.
     *
     * @param  array<string, mixed>  $data
     */
    public static function webhook(string $event, array $data = [], ?int $tenantId = null): void
    {
        app(Webhooks::class)->dispatch($event, $data, $tenantId);
    }

    /**
     * Primary key perusahaan aktif, untuk query dan relasi milik aplikasi; null bila tidak ada.
     */
    public static function tenantId(): ?int
    {
        return Tenancy::enabled() ? app(Tenancy::class)->currentId() : null;
    }

    /**
     * Menjalankan callback di dalam sebuah perusahaan (job queue, perintah).
     */
    public static function actingAsTenant(int $tenantId, \Closure $callback): mixed
    {
        return app(Tenancy::class)->actingAs($tenantId, $callback);
    }

    /**
     * Bahasa permintaan ini dan pilihan yang tersedia, untuk dibagikan ke setiap halaman (mis. sebagai prop Inertia
     * `lirLocale`): teks React kit mengikuti `current`, dan pengganti bahasa menampilkan `available`.
     *
     * @return array{current: string, available: list<array{code: string, label: string}>}
     */
    public static function locale(): array
    {
        $available = [];

        if (Features::enabled(Features::LOCALE)) {
            foreach (app(Locales::class)->available() as $code => $label) {
                $available[] = ['code' => (string) $code, 'label' => (string) $label];
            }
        }

        return ['current' => app()->getLocale(), 'available' => $available];
    }

    /**
     * Yang boleh dilakukan orang ini, untuk dibagikan ke setiap halaman (sebagai prop Inertia `menuPermissions`) agar menu
     * bisa menyembunyikan yang tidak bisa dibukanya. Kosong untuk tamu; semua hak untuk superadmin. Bila bagian `access`
     * mati tidak ada peran kit yang dibaca, jadi yang didaftar adalah hak yang diizinkan Gate aplikasi.
     *
     * @return list<string>
     */
    public static function permissions(?Authenticatable $user): array
    {
        $access = app(Access::class);

        if ($user === null || Features::enabled(Features::ACCESS)) {
            return self::withPageAbilities($access->permissionsOf($user));
        }

        $gate = Gate::forUser($user);

        return self::withPageAbilities(array_values(array_filter($access->keys(), fn (string $ability) => $gate->allows($ability))));
    }

    /**
     * Menu starter meminta "lir-kit.users", ".roles", ".menu", ".audit", ".mail", ".design", ".health", ".queue", ".docs",
     * dan ".changelog". Tanpa ability sendiri, halaman itu mengikuti 'ability'; Antrean & Jadwal mengikuti Kesiapan Sistem
     * selama 'queue_ability' belum diatur, dan riwayat perubahan mengikuti panduan pengguna selama 'changelog_ability'
     * belum diatur. ".commands" dan hak integrasi tidak pernah ikut: hanya superadmin atau peran yang diberinya.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private static function withPageAbilities(array $permissions): array
    {
        $general = in_array(config('lir-kit.ability'), $permissions, true);

        // Hak integrasi (API, webhook, WhatsApp, Telegram, pembayaran) tidak pernah mengikuti 'ability': hanya lewat peran.
        $pages = ['users', 'roles', 'menu', 'audit', 'mail', 'design', 'health', 'queue', 'docs', 'changelog'];

        foreach ($pages as $page) {
            if (config("lir-kit.{$page}_ability") !== null) {
                continue;
            }

            $follows = match (true) {
                $page === 'queue' && config('lir-kit.health_ability') !== null => in_array(config('lir-kit.health_ability'), $permissions, true),
                $page === 'changelog' => in_array('lir-kit.docs', $permissions, true) || in_array(Access::docsAbility(), $permissions, true),
                default => $general,
            };

            if ($follows) {
                $permissions[] = "lir-kit.{$page}";
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Identitas situs (Pengaturan > Situs), untuk dibagikan ke setiap halaman, termasuk halaman masuk (mis. sebagai prop
     * Inertia `site`): nama (nama aplikasi sampai ada yang disimpan), satu baris deskripsi, email kontak, URL logo dan
     * favicon (null sampai diunggah), desain (lihat design()) yang dipasang bingkai halaman kit, dan teks panel bermerek
     * halaman masuk (lihat authPage()).
     *
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string, design: array<string, ?string>, auth: array{headline: ?string, tagline: ?string, points: list<array{icon: ?string, text: string}>, footer: ?string}}
     */
    public static function site(): array
    {
        $preferences = self::preferences();

        return self::identity() + ['design' => self::design(), 'auth' => self::authPage()] + ($preferences === null ? [] : ['preferences' => $preferences]);
    }

    /**
     * Teks panel bermerek halaman masuk yang tersimpan (Pengaturan > Desain); null dan tanpa poin bila halaman memakai
     * teksnya sendiri. Sudah termasuk di site().
     *
     * @return array{headline: ?string, tagline: ?string, points: list<array{icon: ?string, text: string}>, footer: ?string}
     */
    public static function authPage(): array
    {
        return Features::enabled(Features::DESIGN)
            ? app(AuthPageSettings::class)->all()
            : ['headline' => null, 'tagline' => null, 'points' => [], 'footer' => null];
    }

    /**
     * Tema, sidebar, animasi dikurangi, dan susunan kartu milik orang yang masuk; null untuk tamu. Bagian dari site() setelah masuk.
     *
     * @return array{appearance: ?string, sidebar_open: ?bool, reduce_motion: ?bool, layouts: array<string, list<array{id: string, size?: string, hidden?: bool}>>}|null
     */
    public static function preferences(): ?array
    {
        $user = Auth::guard(config('lir-kit.guard'))->user();

        return $user === null ? null : Arr::only(app(UserPreferences::class)->of($user), ['appearance', 'sidebar_open', 'reduce_motion', 'layouts']);
    }

    /**
     * Tampilan aplikasi (Pengaturan > Desain, dengan cadangan config 'lir-kit.design'). Sudah termasuk di site().
     * Pengaturan null berarti halaman memakai tampilannya sendiri.
     *
     * @return array<string, ?string>
     */
    public static function design(): array
    {
        return app(DesignSettings::class)->effective();
    }

    /**
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    private static function identity(): array
    {
        if (! Features::enabled(Features::SITE)) {
            return ['name' => (string) config('app.name'), 'tagline' => null, 'contact_email' => null, 'logo' => null, 'favicon' => null];
        }

        try {
            return app(SiteSettings::class)->present();
        } catch (\Throwable) {
            // Tabel pengaturan belum ada (instalasi baru, migrasi sedang berjalan).
            return ['name' => (string) config('app.name'), 'tagline' => null, 'contact_email' => null, 'logo' => null, 'favicon' => null];
        }
    }

    /**
     * Yang dibutuhkan setiap halaman untuk banner lisensi (bagikan sebagai prop Inertia `license`): status, apakah aplikasi
     * hanya-baca, pesan untuk orangnya, dan masa berlaku. Diam (tanpa pesan) sampai penegakan menyala.
     *
     * @return array{status: string, read_only: bool, message: string|null, expires_at: string|null, days_left: int|null}
     */
    public static function license(): array
    {
        if (! Features::enabled(Features::LICENSE)) {
            return ['status' => 'unconfigured', 'read_only' => false, 'message' => null, 'expires_at' => null, 'days_left' => null];
        }

        try {
            return app(LicenseState::class)->shared();
        } catch (\Throwable) {
            return ['status' => 'unconfigured', 'read_only' => false, 'message' => null, 'expires_at' => null, 'days_left' => null];
        }
    }

    /**
     * Id pengguna untuk dikirim ke browser: ulid bila config 'lir-kit.ulid.enabled' menyala, selain itu primary key.
     * Pakai untuk `auth.user.id`, agar layar kit mengenali orang yang masuk.
     */
    public static function userId(?Authenticatable $user): int|string|null
    {
        if ($user === null) {
            return null;
        }

        $publicIds = app(Support\UserPublicId::class);

        return $publicIds->enabled() && $user instanceof Model ? $publicIds->of($user) : $user->getAuthIdentifier();
    }

    /**
     * Susunan sidebar tersimpan, untuk dibagikan ke setiap halaman (mis. sebagai prop Inertia `menuOverrides`).
     * Beri tenant bila tenant aktif belum diketahui di titik itu (null = tenant dari resolver).
     *
     * @return list<array<string, mixed>>
     */
    public static function menuOverrides(int|string|null $tenant = null): array
    {
        if (! Features::enabled(Features::MENU)) {
            return [];
        }

        $query = $tenant === null ? MenuSetting::query() : MenuSetting::withoutGlobalScopes()->where('tenant_id', (string) $tenant);

        return $query->orderBy('order_column')->orderBy('id')
            ->get(['key', 'title', 'icon', 'is_visible', 'order_column', 'parent_key', 'kind', 'url', 'new_tab'])
            // Tautan yang tersimpan sebelum aturan alamat diperketat tidak dikirim ke halaman.
            ->reject(fn (MenuSetting $m) => $m->kind === 'link' && ! MenuSetting::safeUrl($m->url))
            ->map(fn (MenuSetting $m) => $m->toArray())
            ->values()
            ->all();
    }

    /**
     * Kirim pesan WhatsApp lewat gateway di Pengaturan > Integrasi: LirKit::sendWhatsApp('0812-3456-7890', 'Pesanan dikirim.').
     * Hasilnya ['ok' => bool, 'message' => string]; tidak pernah melempar galat jaringan. Pengaturan yang dipakai milik
     * $company (model atau id), atau perusahaan aktif bila kosong; di job antrean tanpa perusahaan aktif, perusahaan utama.
     *
     * @return array{ok: bool, message: string}
     */
    public static function sendWhatsApp(string $to, string $message, Model|int|null $company = null): array
    {
        return self::asCompany($company, fn () => app(Whatsapp::class)->send($to, $message));
    }

    /**
     * Kirim pesan ke Telegram lewat bot di Pengaturan > Integrasi (chat bawaan, atau $chatId). Perusahaan seperti
     * sendWhatsApp().
     *
     * @return array{ok: bool, message: string}
     */
    public static function sendTelegram(string $message, ?string $chatId = null, Model|int|null $company = null): array
    {
        return self::asCompany($company, fn () => app(Telegram::class)->send($message, $chatId));
    }

    /**
     * Buat tautan pembayaran di payment gateway terpasang (Midtrans atau Xendit). `$orderId` unik per pesanan; pilihan:
     * description, customer (name, email, phone), return_url, expires_minutes. Kabar statusnya tiba sebagai event
     * PaymentNotificationReceived. Kunci yang dipakai milik $company, seperti sendWhatsApp().
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, url?: string, token?: string, provider?: string}
     */
    public static function createPayment(string $orderId, int $amount, array $options = [], Model|int|null $company = null): array
    {
        return self::asCompany($company, fn () => app(Payments::class)->create($orderId, $amount, $options));
    }

    /**
     * Menjalankan $callback dengan pengaturan milik perusahaan itu (null: perusahaan aktif).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private static function asCompany(Model|int|null $company, callable $callback): mixed
    {
        if ($company === null) {
            return $callback();
        }

        return app(Tenancy::class)->actingAs($company instanceof Model ? (int) $company->getKey() : $company, $callback(...));
    }

    /**
     * Menaruh pemberitahuan di lonceng satu orang atau beberapa, untuk event milik aplikasi:
     * LirKit::notify($user->id, 'Tagihan baru', 'Tagihan :number menunggu.', '/tagihan', ['number' => 'INV-1']).
     * Judul dan pesan lewat __() dalam bahasa pembaca.
     *
     * @param  int|string|iterable<int|string>  $userIds
     * @param  array<string, string|int>  $params
     */
    public static function notify(int|string|iterable $userIds, string $title, ?string $message = null, ?string $url = null, array $params = [], string $type = 'info'): void
    {
        app(Services\Notifier::class)->send($userIds, $title, $message, $url, $params, $type);
    }
}
