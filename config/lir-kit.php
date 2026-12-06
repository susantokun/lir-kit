<?php

return [
    /*
    | Bagian kit yang dipakai. Yang dimatikan tidak mendaftarkan rute dan perintah artisan, dan menunya hilang di starter.
    | Semua aktif secara bawaan. Ubah dengan `php artisan lir-kit:install` atau langsung di sini.
    |   otp     : login kode email dan metode masuk       mail   : email pengirim dan template (otp butuh mail)
    |   menu    : editor menu                              access : pengguna, peran, hak akses
    |   audit   : log audit                                site   : pengaturan situs
    |   license : license aplikasi (tetap tidak membatasi apa pun sebelum `license.enforce` dinyalakan)
    |   locale  : pilihan bahasa per pengguna            design : desain aplikasi
    |   sso     : masuk dengan SSO (tetap tersembunyi sampai diatur)
    |   sessions : riwayat login, sesi aktif, satu sesi per akun
    |   health   : kesiapan sistem (halaman Kesiapan Sistem dan `lir-kit:doctor`)
    | Tabel `lir_*` tetap dibuat oleh migrasi walau bagiannya dimatikan (kosong dan tidak berbahaya).
    */
    'features' => [
        'otp' => true,
        'mail' => true,
        'menu' => true,
        'access' => true,
        'audit' => true,
        'site' => true,
        'license' => true,
        'locale' => true,
        'design' => true,
        'sso' => true,
        'sessions' => true,
        'health' => true,
        'notifications' => true,
    ],

    /*
    | Notifikasi lonceng. `remind_days`: pengingat langganan dikirim saat sisa harinya mencapai angka ini.
    | `keep_days`: notifikasi yang lebih lama dihapus (0 = disimpan terus).
    */
    'notifications' => [
        'remind_days' => [14, 7, 1],
        'keep_days' => 90,
    ],

    /*
    | Bahasa yang bisa dipilih pengguna: kode => nama dalam bahasanya sendiri. Kit membawa terjemahan Indonesia dan
    | Inggris; bahasa lain perlu terjemahan Anda sendiri (lihat README, "Bahasa per pengguna").
    */
    'locales' => ['id' => 'Bahasa Indonesia', 'en' => 'English'],

    // True = pilihan pengguna diterapkan ke semua rute grup `web`. Matikan bila ingin memasang middleware `lir.locale` sendiri.
    'locale_middleware' => true,

    /*
    | Desain bawaan aplikasi ini. Admin bisa menggantinya di Pengaturan > Desain.
    |   color : warna utama: blue, green, teal, violet, rose, red, orange, kode "#rrggbb", atau "default".
    |           Kosong atau "default" = warna dari CSS aplikasi sendiri.
    |           Diisi lewat `php artisan lir-kit:install --color=blue`, di sini, atau LIR_THEME_COLOR di .env.
    | Pengaturan lain bernilai null = tampilan bawaan halaman:
    |   font            : system, inter, jakarta, poppins, nunito (selain system dimuat dari Google Fonts)
    |   font_size       : small, normal, large
    |   radius          : none, small, medium, large (kelengkungan sudut)
    |   appearance      : light, dark, system (mode awal bagi yang belum memilih)
    |   sidebar_style   : plain, tinted, dark, brand
    |   sidebar_variant : sidebar, floating, inset
    |   content_width   : full, boxed
    |   auth_layout     : split, split-right, centered
    |   auth_background : dots, grid, aurora, plain
    */
    'design' => [
        'color' => env('LIR_THEME_COLOR'),
        'font' => null,
        'font_size' => null,
        'radius' => null,
        'appearance' => null,
        'sidebar_style' => null,
        'sidebar_variant' => null,
        'content_width' => null,
        'auth_layout' => null,
        'auth_background' => null,
    ],

    /*
    | Masuk dengan SSO lewat penyedia OpenID Connect (Google, Microsoft Entra, Keycloak, Okta, dan lainnya).
    | Isi lewat .env di sini, atau di Pengaturan > Metode Masuk; setelah disimpan di layar itu, isian layar yang dipakai.
    | Alamat callback yang didaftarkan di penyedia: {APP_URL}/login/sso/callback
    |   issuer                 : alamat penyedia, mis. https://accounts.google.com,
    |                            https://login.microsoftonline.com/{tenant-id}/v2.0, https://sso.perusahaan.id/realms/utama
    |   allowed_domains        : domain email yang boleh masuk, dipisah koma; kosong = semua akun yang sudah terdaftar
    |   auto_create            : buat akun otomatis bagi yang belum terdaftar (hanya bila allowed_domains diisi)
    |   require_verified_email : tolak email yang belum diverifikasi penyedia. Matikan hanya untuk penyedia yang tidak
    |                            mengirim "email_verified" DAN yang emailnya dikendalikan organisasi Anda sendiri
    |                            (mis. Microsoft Entra satu tenant); selain itu akun bisa diambil alih.
    */
    'sso' => [
        'enabled' => env('LIR_SSO_ENABLED', false),
        'label' => env('LIR_SSO_LABEL', 'SSO'),
        'issuer' => env('LIR_SSO_ISSUER'),
        'client_id' => env('LIR_SSO_CLIENT_ID'),
        'client_secret' => env('LIR_SSO_CLIENT_SECRET'),
        'scopes' => env('LIR_SSO_SCOPES', 'openid email profile'),
        'allowed_domains' => env('LIR_SSO_DOMAINS', ''),
        'auto_create' => env('LIR_SSO_AUTO_CREATE', false),
        'require_verified_email' => env('LIR_SSO_REQUIRE_VERIFIED_EMAIL', true),
        // Hanya lewat SSO: kata sandi dan kode email ditutup untuk semua orang selama SSO siap dipakai.
        // Darurat (penyedia bermasalah): php artisan lir-kit:sso-only off
        'only' => env('LIR_SSO_ONLY', false),
        'timeout' => 10,
    ],

    /*
    | Sesi dan riwayat login (bagian `sessions`).
    |   single    : true = satu akun hanya boleh aktif di satu perangkat. Saat dipakai login lagi, orangnya diminta
    |               konfirmasi; bila dilanjutkan, sesi lama berakhir. Ini bawaan; admin bisa menggantinya per tenant di
    |               Pengaturan > Metode Masuk. Orang yang ada di beberapa tenant mengikuti aturan yang paling ketat.
    |   keep_days : umur riwayat login dalam hari (0 = disimpan terus)
    |   geoip_url : layanan lokasi IP, mis. "https://layanan.contoh/json/{ip}". Kosong = tidak dipakai (alamat IP
    |               pengunjung tidak dikirim ke mana pun); jaringan lokal tetap diberi label.
    */
    'sessions' => [
        'single' => env('LIR_SINGLE_SESSION', false),
        'keep_days' => env('LIR_LOGIN_HISTORY_DAYS', 180),
        'geoip_url' => env('LIR_GEOIP_URL'),
    ],

    /*
    | Tenant yang diikuti seorang pengguna, untuk aturan satu sesi. Callable(user) mengembalikan daftar id.
    | Null = tenant dari peran kit miliknya.
    */
    'user_tenants_resolver' => null,

    /*
    | Sembunyikan Superadmin: true = akun Superadmin (mis. developer atau pengelola di belakang layar) dan perannya
    | hanya terlihat oleh sesama Superadmin: tidak muncul di daftar pengguna dan peran, log audit, maupun riwayat
    | login yang dilihat orang lain, dan perannya tidak bisa diberikan. False = terlihat oleh semua.
    */
    'hide_superadmin' => env('LIR_HIDE_SUPERADMIN', true),

    /*
    | CC di Pengaturan > Email tidak pernah dikirim untuk email yang bisa dipakai masuk ke akun: kode masuk, undangan,
    | atur ulang kata sandi, dan verifikasi email. Bila aplikasi punya email lain yang memuat kode atau tautan masuk,
    | daftarkan kelas Notification atau Mailable-nya di sini.
    */
    'mail_cc_except' => [],

    /*
    | Masuk dengan username selain email. Menyala bila kolomnya ada di tabel pengguna:
    |   php artisan vendor:publish --tag=lir-kit-username && php artisan migrate
    */
    'username' => [
        'enabled' => env('LIR_LOGIN_USERNAME', true),
        'column' => 'username',
    ],

    /*
    | Nomor telepon di layar Pengguna. Menyala bila kolomnya ada di tabel pengguna:
    |   php artisan vendor:publish --tag=lir-kit-phone && php artisan migrate
    */
    'phone' => [
        'enabled' => env('LIR_USER_PHONE', true),
        'column' => 'phone',
    ],

    /*
    | ULID pengguna: yang terlihat di browser (layar Pengguna, log audit, auth.user.id) menggantikan id angka.
    | Relasi di database tetap memakai id. Menyala (juga untuk id peran) bila kolomnya ada di tabel pengguna:
    |   php artisan vendor:publish --tag=lir-kit-ulid && php artisan migrate
    */
    'ulid' => [
        'enabled' => env('LIR_USER_ULID', true),
        'column' => 'ulid',
    ],

    /*
    | Profil lengkap di layar Pengguna: foto, tanggal lahir, jenis kelamin, biodata, kata sandi, status
    | (aktif, dinonaktifkan, ditangguhkan sampai tanggal tertentu, dilarang) beserta alasannya. Menyala bila kolom
    | `status_reason` dan `suspended_until` ada; true atau false memaksanya.
    | Tanggal lahir, jenis kelamin, dan biodata juga bisa diisi sendiri di halaman Profil.
    | Tiap isian muncul bila kolomnya ada:
    |   php artisan vendor:publish --tag=lir-kit-profile && php artisan migrate
    |   avatar_column : kolom foto (`avatar_path` juga dikenali)    disk : disk tempat foto disimpan
    */
    'profile' => [
        'enabled' => env('LIR_USER_PROFILE'),
        'avatar_column' => 'avatar',
        'disk' => 'local',
    ],

    /*
    | Perusahaan (multi-tenant / SaaS): satu aplikasi dipakai banyak perusahaan. Mati secara bawaan.
    | Hanya Superadmin yang membuat dan menghapus perusahaan. Anggota punya tingkat Pemilik, Admin, atau Anggota,
    | dan bergabung lewat undangan email. Model milik aplikasi yang datanya per perusahaan memakai trait
    | \Lir\Kit\Concerns\BelongsToTenant (kolom tenant_id).
    |   allow_create : true = setiap pengguna juga boleh membuat perusahaan
    |   join_main    : akun yang belum punya perusahaan masuk ke perusahaan utama (MAIN, alamat "main")
    |   invite_days  : lama tautan undangan berlaku
    |   subscription : false = perusahaan tanpa langganan (mis. dipasang di server pelanggan): tanpa menu dan halaman
    |                  Langganan; tanggal berakhir, batas user, dan paket tidak diberlakukan
    |   grace_days   : hari setelah langganan perusahaan berakhir sebelum datanya hanya bisa dibaca
    |   packages     : paket langganan, mis. ['basic' => ['name' => 'Basic', 'modules' => ['SALES']]];
    |                  'modules' => null berarti semua modul. Diperiksa dengan LirKit::companyAllows('SALES.invoice').
    */
    'tenants' => [
        'enabled' => env('LIR_TENANTS', false),
        'allow_create' => env('LIR_TENANTS_ALLOW_CREATE', false),
        'subscription' => env('LIR_SUBSCRIPTION', true),
        // Pengguna, peran, menu, email pengirim, dan log audit milik tiap perusahaan. false = satu untuk
        // seluruh aplikasi (perilaku 0.18).
        'isolate' => env('LIR_TENANTS_ISOLATE', true),
        'join_main' => true,
        'invite_days' => 7,
        // Disk privat untuk bukti bayar perpanjangan; jangan disk publik.
        'proof_disk' => env('LIR_PROOF_DISK', 'local'),

        'grace_days' => env('LIR_SUBSCRIPTION_GRACE_DAYS', 7),
        'packages' => [],
    ],

    /*
    | Model pengguna dan nama guard yang dipakai untuk masuk dengan kode email.
    */
    'user_model' => env('LIR_USER_MODEL', 'App\\Models\\User'),
    'guard' => env('LIR_GUARD', 'web'),

    /*
    | Ability Gate yang dibutuhkan untuk membuka pengaturan (metode masuk, email pengirim, template, menu).
    | Definisikan di aplikasi, mis. Gate::define('lir-kit.manage', fn ($user) => $user->isSuperadmin());
    | Tanpa definisi, semua pengaturan tertutup (aman secara bawaan).
    */
    'ability' => 'lir-kit.manage',

    // Ability khusus untuk editor menu. Null = memakai 'ability' di atas.
    'menu_ability' => null,

    // Ability untuk Pengaturan > Desain. Null = memakai 'ability'. Dengan 'lir-kit.design' hanya Superadmin (dan peran yang diberi) yang bisa.
    'design_ability' => null,

    // Ability untuk Pengaturan > Sistem > Kesiapan Sistem. Null = memakai 'ability'. Dengan 'lir-kit.health' hanya Superadmin (dan peran yang diberi) yang bisa.
    'health_ability' => null,

    /*
    | Pengguna dan peran. Ability untuk layar Pengguna dan layar Peran (null = memakai 'ability').
    | Disarankan: 'lir-kit.users' dan 'lir-kit.roles'.
    */
    'users_ability' => null,
    'roles_ability' => null,

    // Ability untuk layar Log Audit (lihat, ekspor, verifikasi integritas). Null = memakai 'ability'.
    'audit_ability' => null,

    // Ability untuk Pengaturan > Email. Null = memakai 'ability'.
    'mail_ability' => null,

    // Ability untuk Pengaturan > API & Webhook. Null = memakai 'ability'.
    'api_ability' => null,

    /*
    | REST API untuk aplikasi luar (mati secara bawaan). Token dibuat di Pengaturan > API & Webhook; rute Anda dijaga
    | middleware 'lir.api:nama.hak' (tanpa session dan CSRF, mis. di routes/api.php).
    |   prefix     : awalan alamat bawaan kit (me, users)
    |   rate_limit : permintaan per menit untuk tiap token
    |   abilities  : hak yang bisa dicentang pada token selain yang dipakai di rute 'lir.api:...', bila Anda
    |                memeriksanya sendiri di dalam kode, mis. ['laporan.lihat']
    */
    'api' => [
        'enabled' => env('LIR_API', false),
        'prefix' => env('LIR_API_PREFIX', 'lir-api/v1'),
        'rate_limit' => env('LIR_API_RATE_LIMIT', 60),
        'abilities' => [],
    ],

    /*
    | Webhook keluar (mati secara bawaan): aplikasi memberi tahu alamat lain saat sesuatu terjadi.
    |   events        : kejadian milik aplikasi Anda, ['invoice.paid' => 'Tagihan lunas'], dikirim dengan
    |                   LirKit::webhook('invoice.paid', [...])
    |   queue         : nama antrean pengirim; null = antrean bawaan. Pakai antrean sungguhan di server.
    |   allow_private : boleh ke alamat jaringan lokal atau http (hanya untuk development)
    */
    'webhooks' => [
        'enabled' => env('LIR_WEBHOOKS', false),
        'events' => [],
        'queue' => env('LIR_WEBHOOKS_QUEUE'),
        'allow_private' => env('LIR_WEBHOOKS_ALLOW_PRIVATE', false),
    ],

    /*
    | Hak akses milik aplikasi Anda, ditampilkan di editor peran: ['Nama kelompok' => ['ability.kunci' => 'Label']].
    | Kunci hak akses sama dengan nama ability Gate.
    */
    'permissions' => [],

    /*
    | Bila true, kit mendaftarkan Gate::before: pengguna yang perannya memegang suatu hak akses (atau Superadmin)
    | otomatis lolos ability itu. Bila false, Anda memanggil $user->hasLirPermission() sendiri.
    */
    'register_gate' => env('LIR_REGISTER_GATE', false),

    /*
    | License aplikasi (Pengaturan > Sistem > License). Semuanya mati secara bawaan: tanpa server dan kunci publik,
    | halaman License hanya menjelaskan cara memasangnya, dan tanpa `enforce` license tidak membatasi apa pun.
    |   server_url : alamat portal license (https://...), memakai POST /api/licenses/activate dan /validate
    |   public_key : kunci publik Ed25519 produk ini (base64), untuk memeriksa tanda tangan berkas license
    |   enforce    : true = tanpa license yang berlaku aplikasi baca-saja (middleware `lir.license-writable`),
    |                kuota user dan modul dari license berlaku
    |   exempt_routes : nama rute milik aplikasi yang tetap terbuka saat baca-saja
    |   auto_check : true = kit menjadwalkan `lir-kit:license-check` harian sendiri (tetap butuh cron `schedule:run`)
    */
    'license' => [
        'server_url' => env('LIR_LICENSE_SERVER_URL'),
        'public_key' => env('LIR_LICENSE_PUBLIC_KEY'),
        'enforce' => env('LIR_LICENSE_ENFORCE', false),
        'path' => storage_path('app/private/lir-license'),
        'timeout' => 10,
        'exempt_routes' => [],
        'auto_check' => env('LIR_LICENSE_AUTO_CHECK', true),
    ],

    // Disk untuk logo dan favicon situs (Pengaturan > Situs). Null = disk bawaan aplikasi. Berkas disajikan lewat rute kit, jadi disk privat pun aman.
    'disk' => null,

    /*
    | Rute. `web` untuk halaman masuk (tamu), `api` untuk layar pengaturan (harus login).
    */
    'routes' => [
        'web_middleware' => ['web', 'guest'],
        'api_prefix' => 'lir-kit',
        'api_middleware' => ['web', 'auth'],
    ],

    /*
    | Nama rute milik aplikasi.
    */
    'login_route' => 'login',
    'two_factor_route' => 'two-factor.login',
    'redirect_after_login' => '/',

    /*
    | Nama tabel. Bawaannya berawalan agar tidak bentrok dengan tabel aplikasi yang sudah ada; aplikasi dari
    | `--fresh` memakai nama tanpa awalan. Ganti hanya sebelum tabelnya dipakai.
    */
    'tables' => [
        'codes' => 'lir_login_codes',
        'notifications' => 'lir_notifications',
        'settings' => 'lir_settings',
        'menu' => 'lir_menu_settings',
        'roles' => 'lir_roles',
        'role_permissions' => 'lir_role_permissions',
        'role_user' => 'lir_role_user',
        'audit_logs' => 'lir_audit_logs',
        'audit_checkpoints' => 'lir_audit_checkpoints',
        'preferences' => 'lir_user_preferences',
        'sso_identities' => 'lir_sso_identities',
        'user_sessions' => 'lir_user_sessions',
        'login_history' => 'lir_login_history',
        'tenants' => 'lir_tenants',
        'tenant_user' => 'lir_tenant_user',
        'tenant_invitations' => 'lir_tenant_invitations',
        'subscription_renewals' => 'lir_subscription_renewals',
        'api_tokens' => 'lir_api_tokens',
        'webhooks' => 'lir_webhooks',
        'webhook_deliveries' => 'lir_webhook_deliveries',
    ],

    /*
    | Default metode masuk. Admin mengubahnya di layar pengaturan (disimpan di tabel settings).
    | mode: password | otp | both
    */
    'login' => [
        'mode' => env('LIR_LOGIN_MODE', 'password'),
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
        'max_requests_per_hour' => 5,
        'per_ip_per_hour' => 20,
        // Saat APP_ENV=local, tampilkan kode di halaman login (tanpa perlu membuka email).
        'show_code_locally' => env('LIR_SHOW_CODE_LOCALLY', true),
    ],

    /*
    | Penyedia tenant untuk menu (mis. perusahaan aktif). Callable mengembalikan id atau null.
    | Tanpa ini, satu susunan menu berlaku untuk seluruh aplikasi.
    */
    'tenant_resolver' => null,

    /*
    | Ikon yang boleh dipilih untuk menu (harus ada di resources/js/lir-kit/menu-icons.ts).
    */
    'menu_icons' => [
        'LayoutDashboard', 'Inbox', 'Gauge', 'Store', 'Package', 'ShieldCheck', 'SlidersHorizontal', 'Users',
        'KeyRound', 'History', 'Fingerprint', 'MailCheck', 'Building', 'BellRing', 'FileStack', 'ListChecks',
        'LayoutTemplate', 'Plug', 'BadgeCheck', 'Cog', 'UserRound', 'Palette', 'FileText', 'Folder', 'Link',
        'BookOpen', 'Star', 'Tag', 'Wallet', 'Truck', 'Calculator', 'BarChart3', 'Settings', 'Briefcase',
        'ShoppingCart', 'Globe', 'LifeBuoy', 'Receipt', 'Layers', 'Bell',
    ],

    // Kunci menu yang tidak boleh disembunyikan (supaya layar pengaturan menu tidak terkunci).
    'menu_locked' => [],
];
