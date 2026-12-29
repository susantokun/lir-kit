<?php

return [
    /*
    | Bagian kit yang dipakai. Semua menyala secara bawaan; ubah dengan `php artisan lir-kit:install` atau di sini.
    | Bagian yang dimatikan tidak mendaftarkan rute dan perintah artisan, dan menunya hilang di starter.
    | Tabel `lir_*` tetap dibuat oleh migrasi walau bagiannya dimatikan (kosong dan tidak berbahaya).
    |   otp           : masuk dengan kode email dan pengaturan metode masuk (butuh mail)
    |   mail          : email pengirim dan template email
    |   menu          : editor menu sidebar
    |   access        : pengguna, peran, dan hak akses
    |   audit         : log audit
    |   site          : pengaturan situs (nama, logo, favicon)
    |   pwa           : install seperti aplikasi (manifest /site.webmanifest dan ikon di public/pwa)
    |   license       : license aplikasi (tidak membatasi apa pun sebelum `license.enforce` dinyalakan)
    |   locale        : pilihan bahasa per pengguna
    |   design        : desain aplikasi (warna, huruf, tata letak)
    |   sso           : masuk dengan SSO (tersembunyi sampai diatur)
    |   sessions      : riwayat login, sesi aktif, dan satu sesi per akun
    |   health        : Kesiapan Sistem, Antrean & Jadwal, dan `lir-kit:doctor`
    |   notifications : notifikasi lonceng di dalam aplikasi
    |   integrations  : API, webhook, WhatsApp, Telegram, dan payment gateway
    |   commands      : daftar perintah artisan
    |   docs          : dokumentasi dan riwayat perubahan di dalam aplikasi
    */
    'features' => [
        'otp' => true,
        'mail' => true,
        'menu' => true,
        'access' => true,
        'audit' => true,
        'site' => true,
        'pwa' => true,
        'license' => true,
        'locale' => true,
        'design' => true,
        'sso' => true,
        'sessions' => true,
        'health' => true,
        'notifications' => true,
        'integrations' => true,
        'commands' => true,
        'docs' => true,
    ],

    /*
    | Notifikasi lonceng.
    |   realtime    : lonceng menyala seketika lewat Laravel Reverb (WebSocket). Butuh `laravel/reverb`,
    |                 `php artisan install:broadcasting --reverb`, BROADCAST_CONNECTION=reverb dan REVERB_* di .env,
    |                 proses `php artisan reverb:start`, serta `window.Echo` di frontend (docs/REFERENSI.md, "Notifikasi").
    |                 Mati = lonceng bertanya sendiri tiap 60 detik; tidak ada proses atau paket tambahan.
    |   remind_days : pengingat langganan dikirim saat sisa harinya mencapai angka ini
    |   keep_days   : notifikasi yang lebih lama dihapus (0 = disimpan terus)
    */
    'notifications' => [
        'realtime' => env('LIR_NOTIFY_REALTIME', false),
        'remind_days' => [14, 7, 1],
        'keep_days' => 90,
    ],

    /*
    | Bahasa yang bisa dipilih pengguna: kode => nama dalam bahasanya sendiri. Kit membawa terjemahan Indonesia dan
    | Inggris; bahasa lain perlu terjemahan Anda sendiri (lihat docs/REFERENSI.md, "Bahasa per pengguna").
    */
    'locales' => ['id' => 'Bahasa Indonesia', 'en' => 'English'],

    /*
    | True = pilihan bahasa pengguna diterapkan ke semua rute grup `web`.
    | Matikan bila ingin memasang middleware `lir.locale` sendiri.
    */
    'locale_middleware' => true,

    /*
    | Desain bawaan aplikasi ini. Admin bisa menggantinya di Pengaturan > Desain.
    |   color           : warna utama: blue, green, teal, violet, rose, red, orange, slate, lime, health,
    |                     finance, education, construction, culinary, logistics, creative, batik, ocean, sunset, gold, royal, galaxy, hacker, programmer, sap, kode "#rrggbb", atau "default".
    |                     Kosong atau "default" = warna dari CSS aplikasi sendiri. Diisi lewat
    |                     `php artisan lir-kit:install --color=blue`, di sini, atau LIR_THEME_COLOR di .env.
    | Pengaturan lain bernilai null = tampilan bawaan halaman:
    |   font            : system, inter, jakarta, poppins, nunito, manrope, outfit, space, bricolage, sora, lora, mono
    |                     (selain system dimuat dari Google Fonts; lora berkait/serif, mono JetBrains Mono)
    |   font_size       : small, normal, large
    |   radius          : none, small, medium, large (kelengkungan sudut)
    |   appearance      : light, dark, system (mode awal bagi yang belum memilih)
    |   sidebar_style   : plain, tinted, dark, brand
    |   sidebar_variant : sidebar, floating, inset
    |   content_width   : full, boxed
    |   background      : plain, tinted, gradient, dots, grid, kawung, geometric, binary, code, window (latar isi, diwarnai warna utama)
    |   card_style      : bordered, elevated, glass, titled (kartu bergaris, berbayang, kaca buram, atau berbilah judul)
    |   auth_layout     : split, split-right, centered
    |   auth_background : dots, grid, aurora, binary, code, abap, plain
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
        'background' => null,
        'card_style' => null,
        'auth_layout' => null,
        'auth_background' => null,
    ],

    /*
    | Install seperti aplikasi (bagian `pwa`). Chrome dan Edge menampilkan tombol Install di address bar saat
    | /site.webmanifest terbaca, ikon 192px dan 512px bisa diambil, dan aplikasi dibuka lewat HTTPS (atau localhost);
    | service worker tidak diperlukan untuk itu. Pasang tag-nya di <head> dengan @include('lir-kit::pwa').
    |   name             : null = nama dari Pengaturan > Situs, lalu APP_NAME
    |   short_name       : null = nama yang dipendekkan; itulah yang tampil di bawah ikon layar utama
    |   start_url, scope : alamat dan cakupan aplikasi terpasang; ubah bila aplikasi ada di subfolder
    |   display          : standalone (tanpa address bar), minimal-ui, fullscreen, atau browser
    |   theme_color      : null = warna dari Pengaturan > Desain (design.color); tanpa warna, tidak ada meta theme-color
    |   background_color : warna layar pembuka sebelum aplikasi tergambar
    |   icons            : ikon aplikasi, PNG 192x192 dan 512x512. Berkas bawaannya di public/pwa; ganti dengan logo
    |                      aplikasi Anda (nama berkas boleh tetap). `purpose` maskable untuk ikon yang tahan dipotong
    |                      bentuk bulat atau persegi di layar utama.
    */
    'pwa' => [
        'name' => null,
        'short_name' => null,
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'theme_color' => null,
        'background_color' => '#ffffff',
        'icons' => [
            ['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ],

    /*
    | Masuk dengan SSO lewat penyedia OpenID Connect (Google, Microsoft Entra, Keycloak, Okta, dan lainnya).
    | Isi lewat .env di sini, atau di Pengaturan > Metode Masuk; setelah disimpan di layar itu, isian layar yang
    | dipakai.
    | Alamat callback yang didaftarkan di penyedia: {APP_URL}/login/sso/callback
    |   issuer                 : alamat penyedia, mis. https://accounts.google.com,
    |                            https://login.microsoftonline.com/{tenant-id}/v2.0,
    |                            https://sso.perusahaan.id/realms/utama
    |   allowed_domains        : domain email yang boleh masuk, dipisah koma; kosong = semua akun yang sudah terdaftar
    |   auto_create            : buat akun otomatis bagi yang belum terdaftar (hanya bila allowed_domains diisi)
    |   require_verified_email : tolak email yang belum diverifikasi penyedia. Matikan hanya untuk penyedia yang tidak
    |                            mengirim "email_verified" DAN yang emailnya dikendalikan organisasi Anda sendiri
    |                            (mis. Microsoft Entra satu tenant); selain itu akun bisa diambil alih.
    |   only                   : hanya lewat SSO; kata sandi dan kode email ditutup untuk semua orang selama SSO siap
    |                            dipakai. Darurat (penyedia bermasalah): php artisan lir-kit:sso-only off
    |   timeout                : batas waktu permintaan ke penyedia, dalam detik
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
        'only' => env('LIR_SSO_ONLY', false),
        'timeout' => 10,
    ],

    /*
    | Sesi dan riwayat login (bagian `sessions`).
    |   single                  : true = satu akun hanya boleh aktif di satu perangkat. Saat dipakai login lagi,
    |                             orangnya diminta konfirmasi; bila dilanjutkan, sesi lama berakhir. Ini bawaan; admin
    |                             bisa menggantinya per tenant di Pengaturan > Metode Masuk. Orang yang ada di beberapa
    |                             tenant mengikuti aturan yang paling ketat.
    |   keep_days               : umur riwayat login dalam hari (0 = disimpan terus)
    |   geoip_url               : layanan lokasi IP, mis. "https://layanan.contoh/json/{ip}". Kosong = tidak dipakai
    |                             (alamat IP pengunjung tidak dikirim ke mana pun); jaringan lokal tetap diberi label.
    |   login_notice            : email peringatan ke pemilik akun saat akunnya dipakai masuk dalam keadaan tidak biasa.
    |                             Ini bawaan; admin bisa menyalakan atau mematikannya di Pengaturan > Metode Masuk.
    |   login_notice_days       : dikirim saat akun masuk lagi setelah tidak dipakai selama sekian hari
    |   login_notice_new_device : dikirim juga saat masuk dari jenis perangkat yang belum pernah dipakai akun itu
    */
    'sessions' => [
        'single' => env('LIR_SINGLE_SESSION', false),
        'keep_days' => env('LIR_LOGIN_HISTORY_DAYS', 180),
        'geoip_url' => env('LIR_GEOIP_URL'),
        'login_notice' => env('LIR_LOGIN_NOTICE', true),
        'login_notice_days' => env('LIR_LOGIN_NOTICE_DAYS', 30),
        'login_notice_new_device' => env('LIR_LOGIN_NOTICE_NEW_DEVICE', true),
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
    | Profil lengkap di layar Pengguna: foto, tanggal lahir, jenis kelamin, biodata, kata sandi, dan status
    | (aktif, dinonaktifkan, ditangguhkan sampai tanggal tertentu, dilarang) beserta alasannya. Tanggal lahir,
    | jenis kelamin, dan biodata juga bisa diisi sendiri di halaman Profil. Tiap isian muncul bila kolomnya ada:
    |   php artisan vendor:publish --tag=lir-kit-profile && php artisan migrate
    |   enabled       : null = menyala bila kolom `status_reason` dan `suspended_until` ada; true atau false memaksanya
    |   avatar_column : kolom foto (`avatar_path` juga dikenali)
    |   disk          : disk tempat foto disimpan
    */
    'profile' => [
        'enabled' => env('LIR_USER_PROFILE'),
        'avatar_column' => 'avatar',
        'disk' => 'local',
    ],

    /*
    | Perusahaan (multi-tenant / SaaS): satu aplikasi dipakai banyak perusahaan. Menyala secara bawaan.
    | Hanya Superadmin yang membuat dan menghapus perusahaan. Anggota punya tingkat Pemilik, Admin, atau Anggota,
    | dan bergabung lewat undangan email. Model milik aplikasi yang datanya per perusahaan memakai trait
    | \Lir\Kit\Concerns\BelongsToTenant (kolom tenant_id).
    |   enabled      : false = satu perusahaan, tanpa pemilih perusahaan
    |   allow_create : true = setiap pengguna juga boleh membuat perusahaan
    |   subscription : langganan per perusahaan (layanan cloud berbayar); mati secara bawaan. False = tanpa menu dan
    |                  halaman Langganan; tanggal berakhir, batas user, dan paket tidak diberlakukan
    |   isolate      : pengguna, peran, menu, email pengirim, dan log audit milik tiap perusahaan.
    |                  False = satu untuk seluruh aplikasi
    |   join_main    : akun yang belum punya perusahaan masuk ke perusahaan utama (MAIN, alamat "main")
    |   invite_days  : lama tautan undangan berlaku, dalam hari
    |   proof_disk   : disk privat untuk bukti bayar perpanjangan; jangan disk publik
    |   grace_days   : hari setelah langganan perusahaan berakhir sebelum datanya hanya bisa dibaca
    |   packages     : paket langganan, mis. ['basic' => ['name' => 'Basic', 'modules' => ['SALES']]];
    |                  'modules' => null berarti semua modul. Diperiksa dengan LirKit::companyAllows('SALES.invoice').
    */
    'tenants' => [
        'enabled' => env('LIR_TENANTS', true),
        'allow_create' => env('LIR_TENANTS_ALLOW_CREATE', false),
        'subscription' => env('LIR_SUBSCRIPTION', false),
        'isolate' => env('LIR_TENANTS_ISOLATE', true),
        'join_main' => true,
        'invite_days' => 7,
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
    | Tipe users.id untuk kolom kit yang merujuk pengguna (user_id, actor_id, ...). Null = dibaca dari user_model:
    | bigint untuk id angka, uuid (HasUuids), atau ulid (HasUlids). Isi 'int', 'uuid', 'ulid', atau 'string'
    | untuk memaksa.
    */
    'user_key' => null,

    /*
    | Email pengguna.
    |   email_change_notice         : saat email diganti (oleh orangnya sendiri atau oleh admin), alamat lama diberi
    |                                 tahu lewat email, agar pemiliknya tahu bila bukan dia yang menggantinya
    |   auth_mails                  : email verifikasi dan reset kata sandi bawaan Laravel memakai template email kit
    |                                 (bahasa aplikasi, warna aksen). False bila aplikasi memakai template sendiri;
    |                                 toMailUsing milik aplikasi tetap didahulukan
    |   email_change_confirmation   : mengganti email sendiri (Akun > Profil) harus dikonfirmasi lewat tautan ke email
    |                                 baru; sampai itu email tetap yang lama. Setelah diganti, email lama menerima
    |                                 pemberitahuan dengan tautan untuk membatalkannya. Admin yang mengganti email orang
    |                                 lain tidak perlu. False = perilaku Fortify biasa (langsung diganti)
    |   email_change_expires        : masa berlaku tautan konfirmasi ke email baru, dalam menit
    |   email_change_revert_expires : berapa lama email lama masih bisa membatalkan penggantian, dalam menit
    */
    'email_change_notice' => true,
    'auth_mails' => true,
    'email_change_confirmation' => true,
    'email_change_expires' => 60 * 24,
    'email_change_revert_expires' => 60 * 24 * 7,

    /*
    | Ability Gate yang dibutuhkan untuk membuka pengaturan (metode masuk, email pengirim, template, menu).
    | Definisikan di aplikasi, mis. Gate::define('lir-kit.manage', fn ($user) => $user->isSuperadmin());
    | Tanpa definisi, semua pengaturan tertutup (aman secara bawaan).
    */
    'ability' => 'lir-kit.manage',

    /*
    | Ability tiap layar. Null = memakai 'ability' di atas, kecuali disebut lain. Dengan nama sendiri
    | (mis. 'lir-kit.design'), hanya Superadmin dan peran yang diberi hak itu yang bisa membukanya.
    |   menu_ability      : editor menu
    |   design_ability    : Pengaturan > Desain
    |   health_ability    : Pengaturan > Sistem > Kesiapan Sistem
    |   queue_ability     : Pengaturan > Sistem > Antrean & Jadwal. Null = mengikuti 'health_ability', lalu 'ability'
    |   docs_ability      : Pengaturan > Sistem > Dokumentasi (panduan pengguna)
    |   changelog_ability : riwayat perubahan (CHANGELOG) di halaman Dokumentasi. Null = mengikuti 'docs_ability'
    */
    'menu_ability' => null,
    'design_ability' => null,
    'health_ability' => null,
    'queue_ability' => null,
    'docs_ability' => null,
    'changelog_ability' => null,

    /*
    | Ability untuk Pengaturan > Sistem > Perintah Artisan. Hanya Superadmin yang memegangnya; admin tidak melihat
    | hak ini di editor peran dan tidak bisa memberikannya. Superadmin boleh memberikannya ke peran lain.
    | Nama ability tidak boleh null: tanpa itu halaman tertutup untuk semua kecuali Superadmin.
    */
    'commands_ability' => 'lir-kit.commands',

    /*
    | Ability tiap topik dokumentasi pengembang di Pengaturan > Sistem > Dokumentasi, satu hak per topik. Sama seperti
    | 'commands_ability': hanya Superadmin yang memegangnya dan memberikannya, dan tidak pernah jatuh ke hak umum.
    |   docs_usage_ability : Cara pakai (perintah sehari-hari kit)
    |   docs_setup_ability : Penerapan (memasang kit di proyek)
    |   docs_env_ability   : Pengaturan .env (semua variabel LIR_*)
    */
    'docs_usage_ability' => 'lir-kit.docs.usage',
    'docs_setup_ability' => 'lir-kit.docs.setup',
    'docs_env_ability' => 'lir-kit.docs.env',

    /*
    | Daftar di Pengaturan > Sistem > Perintah Artisan (khusus superadmin).
    |   prefixes : perintah berawalan ini tampil otomatis, mis. ['lir-kit:', 'app:']
    |   also     : perintah lain yang ikut tampil. Null = perintah Laravel yang sering dipakai
    |              (queue:work, migrate, ...)
    |   notes    : penjelasan untuk perintah aplikasi, mis. ['app:laporan' => ['group' => 'Laporan',
    |              'level' => 'aman'|'ubah'|'darurat', 'when' => 'Kapan dipakai.',
    |              'example' => 'php artisan app:laporan --bulan=12']]
    */
    'commands' => [
        'prefixes' => ['lir-kit:'],
        'also' => null,
        'notes' => [],
    ],

    /*
    | Pengaturan > Sistem > Antrean & Jadwal (bagian health, ability 'queue_ability').
    |   record    : catat tiap job antrean dan tugas terjadwal. Matikan bila halaman itu tidak dipakai
    |   keep_days : lama riwayat disimpan; yang lebih tua dibersihkan tiap hari oleh penjadwal
    |   queues    : antrean yang dipantau selain antrean bawaan koneksi, mis. ['emails', 'reports']
    |   tasks     : keterangan tugas terjadwal aplikasi, per nama (->name()) atau perintahnya. Teks singkat, atau
    |               ['laporan:kirim' => ['summary' => 'Mengirim laporan harian.', 'detail' => 'Penjelasan panjang.']].
    |               Tanpa ini dipakai deskripsi perintah artisan-nya
    */
    'monitor' => [
        'record' => env('LIR_MONITOR_RECORD', true),
        'keep_days' => 7,
        'queues' => [],
        'tasks' => [],
    ],

    /*
    | Ability layar pengguna, peran, log audit, dan email. Null = memakai 'ability'.
    |   users_ability : layar Pengguna (disarankan 'lir-kit.users')
    |   roles_ability : layar Peran (disarankan 'lir-kit.roles')
    |   audit_ability : layar Log Audit (lihat, ekspor, verifikasi integritas)
    |   mail_ability  : Pengaturan > Email
    */
    'users_ability' => null,
    'roles_ability' => null,
    'audit_ability' => null,
    'mail_ability' => null,

    /*
    | Hak tiap fitur di Pengaturan > Integrasi, diberikan lewat peran di tiap perusahaan (termasuk perusahaan utama).
    | Pengaturannya juga milik tiap perusahaan. Tidak pernah jatuh ke 'ability' umum: tanpa hak ini fiturnya tertutup.
    | Seluruh integrasi bisa dimatikan sekaligus lewat features.integrations.
    |   api_ability      : token API untuk aplikasi luar
    |   webhooks_ability : webhook keluar
    |   whatsapp_ability : gateway WhatsApp
    |   telegram_ability : bot Telegram
    |   payment_ability  : payment gateway (Midtrans, Xendit)
    */
    'api_ability' => 'lir-kit.api',
    'webhooks_ability' => 'lir-kit.webhooks',
    'whatsapp_ability' => 'lir-kit.whatsapp',
    'telegram_ability' => 'lir-kit.telegram',
    'payment_ability' => 'lir-kit.payment',

    /*
    | REST API untuk aplikasi luar. Token dibuat di Pengaturan > Integrasi > API & Webhook oleh yang berhak; rute Anda
    | dijaga middleware 'lir.api:nama.hak' (tanpa session dan CSRF, mis. di routes/api.php).
    |   prefix     : awalan alamat bawaan kit (me, users)
    |   rate_limit : permintaan per menit untuk tiap token
    |   abilities  : hak yang bisa dicentang pada token selain yang dipakai di rute 'lir.api:...', bila Anda
    |                memeriksanya sendiri di dalam kode, mis. ['laporan.lihat']
    */
    'api' => [
        'prefix' => env('LIR_API_PREFIX', 'lir-api/v1'),
        'rate_limit' => env('LIR_API_RATE_LIMIT', 60),
        'abilities' => [],
    ],

    /*
    | Webhook keluar: aplikasi memberi tahu alamat lain saat sesuatu terjadi. Webhook didaftarkan per perusahaan.
    |   events        : kejadian milik aplikasi Anda, ['invoice.paid' => 'Tagihan lunas'], dikirim dengan
    |                   LirKit::webhook('invoice.paid', [...])
    |   queue         : nama antrean pengirim; null = antrean bawaan. Pakai antrean sungguhan di server
    |   allow_private : boleh ke alamat jaringan lokal atau http (hanya untuk development)
    */
    'webhooks' => [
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
    | True (bawaan) = kit mendaftarkan Gate::before: pengguna yang perannya memegang suatu hak akses (atau
    | Superadmin) otomatis lolos ability itu. False untuk aplikasi yang punya aturan Gate sendiri; panggil
    | $user->hasLirPermission() dari Gate Anda.
    */
    'register_gate' => env('LIR_REGISTER_GATE', true),

    /*
    | License aplikasi (Pengaturan > Sistem > License). Semuanya mati secara bawaan: tanpa server dan kunci publik,
    | halaman License hanya menjelaskan cara memasangnya, dan tanpa `enforce` license tidak membatasi apa pun.
    |   server_url    : alamat portal license (https://...), memakai POST /api/licenses/activate dan /validate
    |   public_key    : kunci publik Ed25519 produk ini (base64), untuk memeriksa tanda tangan berkas license
    |   enforce       : true = tanpa license yang berlaku aplikasi baca-saja (middleware `lir.license-writable`),
    |                   kuota user dan modul dari license berlaku
    |   path          : tempat berkas license disimpan
    |   timeout       : batas waktu permintaan ke portal, dalam detik
    |   exempt_routes : nama rute milik aplikasi yang tetap terbuka saat baca-saja
    |   auto_check    : true = kit menjadwalkan `lir-kit:license-check` harian sendiri (tetap butuh cron `schedule:run`)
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

    /*
    | Disk untuk logo dan favicon situs (Pengaturan > Situs). Null = disk bawaan aplikasi.
    | Berkas disajikan lewat rute kit, jadi disk privat pun aman.
    */
    'disk' => null,

    /*
    | Rute. `web` untuk halaman masuk (tamu), `api` untuk layar pengaturan (harus login dan, bila model pengguna memakai
    | MustVerifyEmail, emailnya sudah diverifikasi). Rute milik akun sendiri (ganti email, notifikasi, riwayat masuk)
    | tetap terbuka bagi yang belum verifikasi, agar alamat yang salah ketik bisa diganti.
    */
    'routes' => [
        'web_middleware' => ['web', 'guest'],
        'api_prefix' => 'lir-kit',
        'api_middleware' => ['web', 'auth', 'lir.verified'],
    ],

    /*
    | Nama rute milik aplikasi dan alamat setelah masuk.
    */
    'login_route' => 'login',
    'two_factor_route' => 'two-factor.login',
    'redirect_after_login' => '/',

    /*
    | Halaman Inertia untuk 403, 404, 419, 429, 503, dan 500 (500 hanya selama APP_DEBUG mati) di halaman web: di dalam
    | layout aplikasi bagi yang sudah masuk, berdiri sendiri bagi tamu. Kit menambah rute fallback (middleware `web`,
    | selain alamat API) agar 404 membawa sesi dan akun. Dipakai hanya bila berkasnya ada di `inertia.pages.paths` dan
    | aplikasi tidak punya view `errors/{status}.blade.php` sendiri. Isi null untuk mematikannya.
    */
    'error_page' => 'errors/error',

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
        'job_runs' => 'lir_job_runs',
        'email_changes' => 'lir_email_changes',
    ],

    /*
    | Metode masuk bawaan. Admin mengubahnya di Pengaturan > Metode Masuk (disimpan di tabel settings).
    |   mode                  : password, otp (kode email), atau both
    |   length                : jumlah digit kode
    |   ttl_minutes           : masa berlaku kode, dalam menit
    |   max_attempts          : percobaan salah sebelum kode tidak berlaku
    |   resend_seconds        : jeda sebelum kode boleh dikirim ulang
    |   max_requests_per_hour : permintaan kode per email tiap jam
    |   per_ip_per_hour       : permintaan kode per alamat IP tiap jam
    |   show_code_locally     : saat APP_ENV=local, tampilkan kode di halaman masuk (tanpa perlu membuka email)
    */
    'login' => [
        'mode' => env('LIR_LOGIN_MODE', 'password'),
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
        'max_requests_per_hour' => 5,
        'per_ip_per_hour' => 20,
        'show_code_locally' => env('LIR_SHOW_CODE_LOCALLY', true),
    ],

    /*
    | Penyedia tenant untuk menu (mis. perusahaan aktif). Callable mengembalikan id atau null.
    | Tanpa ini, satu susunan menu berlaku untuk seluruh aplikasi.
    */
    'tenant_resolver' => null,

    /*
    | Tipe kolom tenant_id di tabel kit (menu, peran, log audit, token API, webhook): 'int' setipe lir_tenants.id,
    | 0 untuk "milik aplikasi". Isi 'string' sebelum migrate bila tenant_resolver mengembalikan id bukan angka
    | (mis. UUID).
    */
    'tenant_key' => 'int',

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

    /*
    | Kunci menu yang tidak boleh disembunyikan (supaya layar pengaturan menu tidak terkunci).
    */
    'menu_locked' => [],
];
