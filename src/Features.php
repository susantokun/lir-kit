<?php

namespace Lir\Kit;

/**
 * Bagian kit yang dinyalakan di aplikasi ini (config 'lir-kit.features').
 *
 * Bagian yang mati tidak mendaftarkan rute maupun perintah artisan, dan starter tidak menampilkan halamannya di menu.
 * Semua bagian menyala kecuali aplikasi menyatakan lain, agar proyek yang belum menerbitkan pengaturan ini tetap jalan
 * seperti sebelumnya. Bagian yang butuh bagian lain ikut menyalakannya (lihat REQUIRES).
 */
final class Features
{
    public const OTP = 'otp';

    public const MAIL = 'mail';

    public const MENU = 'menu';

    public const ACCESS = 'access';

    public const AUDIT = 'audit';

    public const SITE = 'site';

    public const PWA = 'pwa';

    public const LICENSE = 'license';

    public const LOCALE = 'locale';

    public const DESIGN = 'design';

    public const SSO = 'sso';

    public const SESSIONS = 'sessions';

    public const HEALTH = 'health';

    public const NOTIFICATIONS = 'notifications';

    public const INTEGRATIONS = 'integrations';

    public const COMMANDS = 'commands';

    public const DOCS = 'docs';

    /**
     * Nama => deskripsi singkat (yang ditampilkan installer).
     *
     * @var array<string, string>
     */
    public const ALL = [
        self::OTP => 'Login kode email (OTP) dan pengaturan metode masuk',
        self::MAIL => 'Email pengirim dan template email',
        self::MENU => 'Editor menu sidebar',
        self::ACCESS => 'Pengguna, peran, dan hak akses',
        self::AUDIT => 'Log audit tahan-ubah',
        self::SITE => 'Pengaturan situs (nama, logo, favicon)',
        self::PWA => 'Install seperti aplikasi (manifest dan ikon PWA)',
        self::LICENSE => 'License aplikasi',
        self::LOCALE => 'Pilihan bahasa per pengguna',
        self::DESIGN => 'Desain aplikasi (warna, huruf, tata letak)',
        self::SSO => 'Masuk dengan SSO (OpenID Connect)',
        self::SESSIONS => 'Riwayat login, sesi aktif, dan satu sesi per akun',
        self::HEALTH => 'Kesiapan sistem (halaman Kesiapan Sistem dan lir-kit:doctor)',
        self::NOTIFICATIONS => 'Notifikasi di dalam aplikasi (lonceng)',
        self::INTEGRATIONS => 'Integrasi WhatsApp, Telegram, dan payment gateway',
        self::COMMANDS => 'Daftar perintah artisan (khusus superadmin)',
        self::DOCS => 'Dokumentasi dan riwayat perubahan di dalam aplikasi',
    ];

    /**
     * Sebuah bagian dan bagian lain yang dibutuhkannya.
     *
     * @var array<string, list<string>>
     */
    public const REQUIRES = [
        self::OTP => [self::MAIL],
    ];

    /**
     * Apakah sebuah bagian menyala. Nama yang tidak dikenal kit dianggap mati.
     */
    public static function enabled(string $feature): bool
    {
        return (self::all()[$feature] ?? false);
    }

    /**
     * Semua bagian dengan statusnya, setelah ketergantungan diterapkan.
     *
     * @return array<string, bool>
     */
    public static function all(): array
    {
        $configured = (array) config('lir-kit.features', []);
        $state = [];

        foreach (array_keys(self::ALL) as $feature) {
            $state[$feature] = (bool) ($configured[$feature] ?? true);
        }

        foreach (self::REQUIRES as $feature => $needs) {
            if ($state[$feature]) {
                foreach ($needs as $need) {
                    $state[$need] = true;
                }
            }
        }

        return $state;
    }

    /**
     * Mengubah daftar nama terpilih menjadi peta lengkap untuk config, dan menyebut mana yang harus ditambahkan.
     *
     * @param  list<string>  $chosen
     * @return array{features: array<string, bool>, added: list<string>}
     */
    public static function resolve(array $chosen): array
    {
        $features = array_fill_keys(array_keys(self::ALL), false);
        foreach ($chosen as $feature) {
            if (array_key_exists($feature, $features)) {
                $features[$feature] = true;
            }
        }

        $added = [];
        foreach (self::REQUIRES as $feature => $needs) {
            if ($features[$feature]) {
                foreach ($needs as $need) {
                    if (! $features[$need]) {
                        $features[$need] = true;
                        $added[] = $need;
                    }
                }
            }
        }

        return ['features' => $features, 'added' => array_values(array_unique($added))];
    }
}
