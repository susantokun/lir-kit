# Changelog

Mengikuti [Semantic Versioning](https://semver.org/lang/id/). Tulis tiap rilis dengan bagian
**Backend**, **Frontend** (apakah perlu `vendor:publish --tag=lir-kit-js --force`), dan **Upgrade** (langkah khusus).

## [1.5.0] - 2026-12-29

### Backend
- **Nilai desain baru:** warna `programmer` dan `sap`, latar isi `code` dan `window`, gaya kartu `titled`, dan latar halaman
  masuk `code` dan `abap`. Halaman undangan ikut memakai latar `code` dan `abap`. Desain yang sudah tersimpan tidak berubah.

### Frontend
- **Tema siap pakai Programmer:** biru editor di atas abu gelap, huruf JetBrains Mono, dan simbol kode di latar isi. Panel
  halaman masuknya jendela editor kode yang menampilkan poin unggulan dari Pengaturan > Desain, dan formnya bertab berkas.
- **Tema siap pakai SAP Signature:** meniru tema SAP Signature di SAP GUI, dengan latar biru pucat, tombol utama dan menu
  terpilih kuning, kartu berbilah judul, dan bilah atas seperti toolbar. Panel halaman masuknya editor ABAP (SE38) yang
  menampilkan poin unggulan sebagai program. Tanpa logo SAP, dan hurufnya huruf sistem (tidak memuat Google Fonts).
- Latar **Simbol kode** dan **Jendela klasik**, kartu **Berbilah judul**, serta latar halaman masuk **Editor kode** dan
  **Editor ABAP** juga bisa dipilih sendiri-sendiri untuk tema lain.
- Perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts` (`php artisan lir-kit:update` melakukan keduanya).

### Upgrade
- `composer update susantokun/lir-kit` lalu `php artisan lir-kit:update`. Tidak ada migrasi atau config yang wajib diubah.

## [1.4.0] - 2026-12-29

### Frontend
- **Halaman masuk tema Hacker lebih hidup:** formnya kini di sisi kanan, bukan di tengah, dan panel kirinya menjadi layar
  terminal hitam: hujan kode yang jatuh per kolom, garis pindai, serta jendela terminal yang mengetik dan menampilkan poin
  unggulan dari Pengaturan > Desain. Di layar kecil hujannya tampil di belakang form. Semua diam bila animasi dikurangi.
- Berlaku untuk latar halaman masuk **Hujan kode** dengan warna utama apa pun, juga di halaman galat dan pratinjau di
  Pengaturan > Desain. Latar lain tidak berubah.
- Perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts` (`php artisan lir-kit:update` melakukan keduanya).

### Upgrade
- `composer update susantokun/lir-kit` lalu `php artisan lir-kit:update`. Tidak ada migrasi atau config yang berubah.
- Aplikasi yang sudah menyimpan tema Hacker dari 1.3.0 tetap memakai form di tengah. Pilih lagi temanya, atau ubah
  **Halaman masuk > Tata letak** menjadi **Panel di kiri**, lalu simpan.

## [1.3.0] - 2026-12-29

### Backend
- **Nilai desain baru:** warna `hacker`, huruf `mono` (JetBrains Mono), latar isi `binary`, dan latar halaman masuk `binary`.
  Halaman undangan ikut memakai latar `binary`. Desain yang sudah tersimpan tidak berubah.

### Frontend
- **Tema siap pakai Hacker** di Pengaturan > Desain: hijau terminal di atas hitam, langsung gelap, sudut siku, huruf
  JetBrains Mono, dan hujan kode biner di latar isi serta halaman masuk (diam bila animasi dikurangi). Warna, huruf, dan
  latar "Hujan kode" juga bisa dipilih sendiri-sendiri untuk tema lain.
- **Label sumbu grafik tidak lagi berimpitan:** `BarChart` dan `AreaChart` menampilkan label sebanyak yang muat di lebar grafik,
  tepat di bawah datanya. Sebelumnya label bertumpuk pada rentang panjang dan bergeser dari datanya di layar kecil. Label
  yang tidak tampil tetap terbaca di keterangan saat grafik disorot atau disentuh. Cara memakai komponennya tidak berubah.
- Perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts` (`php artisan lir-kit:update` melakukan keduanya).

### Upgrade
- `composer update susantokun/lir-kit` lalu `php artisan lir-kit:update`. Tidak ada migrasi atau config yang wajib diubah.

## [1.2.3] - 2026-12-27

### Backend
- **Ganti email di Laravel Octane:** konfirmasi email baru oleh orang yang sedang masuk tidak lagi ditolak dengan pesan
  "Email sudah dipakai" pada worker yang baru menyala. Mengganti email sendiri tanpa konfirmasi tetap ditolak.
  Aplikasi di PHP-FPM tidak terpengaruh.

### Upgrade
- `composer update susantokun/lir-kit`, lalu `php artisan octane:reload` di server. Tidak ada berkas React yang berubah.

## [1.2.2] - 2026-12-27

### Backend
- **Tautan di email teks biasa berfungsi lagi:** versi teks dari email sistem kit menulis `&` di tautan sebagai `&amp;`, sehingga
  tautan verifikasi email yang dibuka atau disalin dari sana selalu ditolak dengan pesan kedaluwarsa atau tidak valid. Nama yang
  memuat tanda petik juga tampil apa adanya. Versi HTML tidak berubah.

### Upgrade
- `composer update susantokun/lir-kit`. Tidak ada berkas React yang berubah. Hapus
  `resources/views/vendor/lir-kit/mail/system-text.blade.php` bila Anda sempat menggantinya sendiri untuk masalah ini.

## [1.2.1] - 2026-12-27

### Frontend
- **Keterangan formulir yang hilang tampil lagi:** `FieldDescription` di luar `Field` yang punya label (misalnya langsung di
  dalam `FieldSet`) tidak mencetak isinya. Yang berada di `Field` berlabel tetap menjadi ikon "?" seperti sebelumnya.
- Perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts` (`php artisan lir-kit:update` melakukan keduanya).

### Upgrade
- `composer update susantokun/lir-kit` lalu `php artisan lir-kit:update`. Periksa formulir yang memakai `FieldDescription`
  di dalam `FieldSet`: teks yang selama ini tidak terlihat akan muncul.

## [1.2.0] - 2026-12-12

### Backend
- **Install seperti aplikasi (PWA, bagian `pwa`):** `GET /site.webmanifest` (`lir-kit.manifest`) menyajikan manifest dari
  nama di Pengaturan > Situs (lalu `APP_NAME`), warna di Pengaturan > Desain, dan ikon di `public/pwa`.
  `@include('lir-kit::pwa')` menulis `<link rel="manifest">`, `theme-color` (bila aplikasi punya warna), dan judul iOS di
  `<head>`. Chrome dan Edge menampilkan tombol **Install** di address bar tanpa service worker (sejak Chrome 108 di ponsel
  dan 112 di desktop), asalkan aplikasi dibuka lewat HTTPS atau localhost.
- **Ikon bawaan** `public/pwa/icon-192.png` dan `icon-512.png` disalin `lir-kit:install` (tag `lir-kit-pwa`); berkas yang
  sudah ada tidak ditimpa tanpa `--force`, dan `lir-kit:update` tidak menyentuhnya. Ganti dengan logo aplikasi.
  Proyek dari `lir-kit:install --fresh` langsung memuat `@include('lir-kit::pwa')` di `app.blade.php`.
- Grup config `pwa`: `name`, `short_name`, `start_url`, `scope`, `display`, `theme_color`, `background_color`, `icons`.

### Upgrade
- `composer require susantokun/lir-kit:^1.2.0` lalu `php artisan lir-kit:update`. Tidak ada perubahan config yang wajib:
  bagian `pwa` menyala sendiri pada config lama.
- Proyek yang sudah berjalan: `php artisan vendor:publish --tag=lir-kit-pwa`, lalu tambahkan `@include('lir-kit::pwa')`
  di `<head>` `resources/views/app.blade.php` (docs/REFERENSI.md bagian 6h). Tanpa dua langkah itu tidak ada yang berubah.

## [1.1.2] - 2026-12-12

### Docs
- **Tutorial notifikasi seketika (Laravel Reverb)** di `docs/REFERENSI.md` bagian 4i kini lengkap: langkah untuk proyek yang
  sudah memakai kit, apa saja yang ditulis `install:broadcasting`, saklar `notifications.realtime`, dua cara menyambungkan
  `window.Echo` (termasuk `@laravel/echo-react` yang tidak membuat global), unit **systemd** untuk Reverb dan worker antrean,
  Nginx, cara memeriksa, dan tabel masalah yang sering muncul (`Pusher ... $auth_key ... null given`, `reverb:install` yang
  seperti menggantung, `>>>` Tinker yang dikira bagian perintah, port bentrok).

### Upgrade
- Tidak ada langkah khusus.

## [1.1.1] - 2026-12-12

### Backend
- **Realtime lebih tahan salah setel:** bila kunci broadcaster (`REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`) belum
  terbaca, kit tidak lagi membuat driver broadcaster (yang melempar `Pusher\Pusher::__construct(): Argument #1 ($auth_key)
  must be of type string, null given`). Kanal tidak didaftarkan, pemberitahuan tidak disiarkan, lonceng kembali ke polling.
- **Kesiapan Sistem** menyebut variabel mana yang kosong dan menyuruh `php artisan config:clear`, bukan sekadar "driver diam".

### Upgrade
- `composer require susantokun/lir-kit:^1.1.1` lalu `php artisan lir-kit:update`. Tidak ada perubahan config.
- Bila `php artisan lir-kit:doctor` masih gagal karena galat Pusher di atas, itu dari `routes/channels.php` milik aplikasi:
  isi `REVERB_*` di `.env` yang dipakai, lalu `php artisan config:clear` (REFERENSI bagian 4i, "Bila gagal").

## [1.1.0] - 2026-12-12

### Backend
- **Notifikasi seketika (Laravel Reverb):** lonceng tidak lagi menunggu polling 60 detik bila proyek menyalakannya lewat
  `LIR_NOTIFY_REALTIME=true` / `notifications.realtime`. Kit menyiarkan event `notice.sent` ke kanal privat `lir-kit.user.{id}`
  sesudah transaksi database selesai; isinya hanya kanal, teksnya tetap diambil lonceng dari `GET /lir-kit/notifications`
  (bahasa pembaca, status terbaca akurat). **Mati secara bawaan**, jadi proyek tanpa Reverb berjalan persis seperti sebelumnya.
- Izin kanal hanya untuk pemiliknya (`Broadcast::channel()`); `GET /lir-kit/notifications` menyebut kanal itu pada `channel`.
- Pemberitahuan yang sudah pernah diterima (dedupe, mis. pengingat harian) tidak lagi menggetarkan lonceng dua kali.
- **Kesiapan Sistem:** pemeriksaan **Notifikasi seketika** memperingatkan bila saklarnya menyala tetapi `BROADCAST_CONNECTION`
  masih `null`/`log`, atau rute `/broadcasting/auth` belum ada.
- `lir-kit:install --realtime` (atau pertanyaan sesudah memilih bagian notifikasi) menulis saklar itu ke `config/lir-kit.php`.

### Frontend
- `NotificationBell` berlangganan `window.Echo` (kanal dari `/notifications`) bila ada, dan tetap memakai polling bila tidak.
  Kit **tidak** memasang `laravel-echo`/`pusher-js`; proyek membuat `window.Echo` sendiri (REFERENSI bagian 4i).
- Perlu `vendor:publish --tag=lir-kit-js --force` (atau `php artisan lir-kit:update`), lalu pulihkan `adapters.ts`.

### Upgrade
- Tidak ada perubahan wajib. Untuk realtime: `composer require laravel/reverb`, `php artisan install:broadcasting --reverb`,
  isi `REVERB_*` di `.env`, jalankan `php artisan reverb:start` (Supervisor), buat `window.Echo`, lalu `LIR_NOTIFY_REALTIME=true`.
  Worker antrean tetap dibutuhkan karena event broadcaster dikirim lewat antrean.

## [1.0.3] - 2026-12-11

### Backend
- **Kesiapan Sistem:** pemeriksaan jumlah pemegang peran tertinggi kini hanya tampil bagi pemegang peran itu sendiri; pengguna lain
  dengan hak Kesiapan Sistem tidak lagi melihatnya. `php artisan lir-kit:doctor` tetap menampilkannya.

### Frontend
- Label submenu sidebar (level 2 dan 3) kini selalu satu baris dan dipotong dengan elipsis bila terlalu panjang (misalnya
  "Queues & Schedule" dalam bahasa Inggris), sama seperti menu level 1. Teks lengkapnya tetap tampil sebagai tooltip.
- Perlu `vendor:publish --tag=lir-kit-js --force` (atau `php artisan lir-kit:update`), lalu pulihkan `adapters.ts`.

## [1.0.2] - 2026-12-11

### Backend
- **Halaman error sama di semua proyek:** bagi yang sudah masuk, halaman error kini tampil di dalam layout aplikasi (sidebar dan
  header tetap); tamu tetap mendapat halaman bermerek yang berdiri sendiri. Prop bersama aplikasi (akun, menu, situs) ikut terbawa
  lewat middleware Inertia aplikasi.
- Kit menambah **rute fallback** (middleware `web`, selain `api/`, `lir-api/`, dan `lir-kit/`) agar alamat yang tidak dikenal tetap
  membaca sesi, sehingga 404 tahu siapa yang masuk. Fallback milik aplikasi menggantikannya. Rute ini hanya ada bila halaman error menyala.
- Status yang ditangani bertambah: **419** (sesi berakhir, tombol Muat ulang) dan **500** untuk galat server, hanya selama `APP_DEBUG` mati.
  Galat validasi, login, dan respons jadi tetap ditangani Laravel; bila halaman error ikut gagal, halaman bawaan Laravel yang tampil.

### Frontend
- `layouts/error-page.tsx` kini mengekspor `ErrorPage` (tamu), `ErrorPanel` (di dalam layout aplikasi), dan `errorCopy(status)`.
- Halaman starter `pages/errors/error.tsx` memilih di antara keduanya menurut status masuk.
- `ErrorPanel` menyatu dengan area konten: angka besar dengan cahaya warna tema, alamat yang dibuka (404), dan tombol
  **Cari halaman** yang membuka pencarian header (Ctrl K).
- Perlu `vendor:publish --tag=lir-kit-js --force` (atau `php artisan lir-kit:update`), lalu pulihkan `adapters.ts`.

### Upgrade
- Salin ulang `vendor/susantokun/lir-kit/stubs/starter/js/pages/errors/error.tsx` ke `resources/js/pages/errors/error.tsx`.
- Proyek yang sudah punya halaman error sendiri lewat `Inertia::handleExceptionsUsing()` di `bootstrap/app.php` tetap memakai miliknya.
  Untuk memakai halaman kit: hapus blok itu dan halaman error milik proyek, lalu salin halaman starter di atas. `Route::fallback`
  milik proyek boleh dihapus (kit menyediakannya) atau dibiarkan.

## [1.0.1] - 2026-12-11

### Backend
- **Aman untuk Octane dan worker antrean:** daftar hak per pengguna (`Access`) dan status lisensi (`LicenseState`) kini dibuat ulang tiap
  permintaan atau job (`scoped`, sebelumnya `singleton`). Di Octane, hak yang dicabut tidak lagi tetap berlaku di worker lain sampai worker
  di-restart, dan status lisensi dihitung untuk domain permintaan yang sedang berjalan. Di PHP-FPM perilakunya tidak berubah.
- **Halaman error bermerek** untuk halaman web yang ditolak dengan 403, 404, 429, atau 503, menggantikan halaman polos bawaan Laravel. Dipakai hanya
  bila berkas halaman `errors/error` ada dan aplikasi tidak punya view `errors/{status}.blade.php` sendiri; permintaan JSON tidak berubah.
  Config baru `error_page` (bawaan `'errors/error'`, `null` untuk mematikan).

### Frontend
- Komponen baru `layouts/error-page.tsx` (`ErrorPage`) dan halaman starter `pages/errors/error.tsx`.
- Sidebar sedikit lebih lebar (16rem menjadi 17rem), agar menu bertingkat seperti Antrean & Jadwal muat satu baris.
- Perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts`.

### Upgrade
- Terbitkan ulang komponen kit (`vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts`).
- Untuk halaman error bermerek, salin `vendor/susantokun/lir-kit/stubs/starter/js/pages/errors/error.tsx` ke `resources/js/pages/errors/error.tsx`.
  Tanpa berkas itu halaman bawaan Laravel tetap dipakai.

## [1.0.0] - 2026-12-10: rilis pertama

Paket Laravel + Inertia + React untuk masuk, pengguna, pengaturan, dan kerangka aplikasi yang siap pakai. Syarat: PHP 8.3+, Laravel 12/13,
Inertia React, Tailwind v4. Setiap bagian bisa dimatikan lewat `config('lir-kit.features')`; rute, menu, dan jadwalnya ikut hilang.

### Backend
- **Masuk dengan kode email (OTP):** mode kata sandi, kode email, atau keduanya, diatur dari UI. Kode disimpan ter-hash, sekali pakai, kedaluwarsa,
  dibatasi percobaan, dan jawabannya sama untuk email yang tidak terdaftar; kode hanya tampil di layar saat `APP_ENV=local`. Masuk dengan username
  atau nomor telepon menyala sendiri begitu kolomnya ada (`lir-kit:install --username`, `lir-kit:usernames`).
- **SSO (OpenID Connect)** dengan penautan akun, dan mode **Hanya lewat SSO** (`lir-kit:sso-only` untuk keadaan darurat).
- **Sesi dan riwayat login:** setiap login berhasil, gagal, keluar, dan sesi yang diakhiri dicatat dengan perangkat dan IP; kebijakan satu sesi per akun
  dengan dialog konflik; bekerja dengan driver sesi apa pun.
- **Email pengirim dari UI:** SMTP dan alamat pengirim per instalasi atau per perusahaan, kata sandi terenkripsi, kirim email uji, CC (email yang bisa
  dipakai masuk tidak pernah disalin), dan template email kode yang bisa diubah dengan layout HTML.
- **Pengguna, peran, dan hak akses:** tabel `lir_roles`, `lir_role_permissions`, `lir_role_user`; hak akses = nama ability Gate. Di editor peran hak kit
  dikelompokkan per menu (Akses, Pengaturan, Integrasi, Sistem), diikuti grup milik aplikasi dari `lir-kit.permissions`. Peran bawaan memegang semuanya
  (`lir-kit:grant`) dan bisa disembunyikan dari pengguna lain. Pengguna tetap milik aplikasi lewat kontrak `UserDirectory`; undangan, aktif/nonaktif,
  atur ulang kata sandi, dan ULID sebagai id publik (`vendor:publish --tag=lir-kit-ulid`).
- **Admin mengganti email pengguna:** status terverifikasi alamat lama tidak ikut pindah. Email baru terverifikasi hanya bila admin mencentang
  "Email baru langsung terverifikasi"; tanpa centang, tautan verifikasi dikirim ke alamat baru (model `MustVerifyEmail`).
- **Pemberitahuan ke email lama:** setiap kali email pengguna diganti (oleh admin atau oleh orangnya sendiri), alamat lama menerima email
  berisi alamat baru yang disamarkan, siapa yang mengganti, dan kapan, agar pengambilalihan akun ketahuan. Config `email_change_notice` (bawaan `true`).
- **Ganti email sendiri harus dikonfirmasi:** email baru dari halaman Profil disimpan sebagai permintaan (tabel `lir_email_changes`) dan tautan
  konfirmasi dikirim ke email baru; setelah tautan itu dibuka email akun diganti dan langsung terverifikasi. Email lama lalu menerima pemberitahuan
  dengan tombol "Bukan saya, batalkan penggantian" (berlaku `email_change_revert_expires`, bawaan 7 hari) yang memulihkan email lama dan mengakhiri
  semua sesi. Tautan sekali pakai, ter-hash, dan kedaluwarsa (`email_change_expires`, bawaan 24 jam); membukanya saja tidak mengubah apa pun. Penggantian email sendiri secara langsung (action Fortify, rute aplikasi, layar
  Pengguna) ditolak; admin yang mengganti email orang lain tidak terpengaruh. Matikan dengan `email_change_confirmation => false`.
- **Kolom kit yang merujuk pengguna setipe dengan `users.id`** (`bigint`, `uuid`, atau `ulid`, dibaca dari `user_model`; paksa dengan `lir-kit.user_key`),
  sehingga indeks dan join secepat kolom aslinya. Nilainya selalu dibaca sebagai string di PHP.
- **Kolom `tenant_id` kit setipe `lir_tenants.id` (`bigint`)** di menu, peran, log audit, token API, dan webhook, dengan `0` untuk "milik aplikasi".
  Di PHP tetap dibaca sebagai string (hash log audit tidak berubah). Aplikasi yang `tenant_resolver`-nya mengembalikan id bukan angka (mis. UUID) mengisi
  `'tenant_key' => 'string'` sebelum migrate. Peran bawaan yang memegang semua hak dibuat saat migrasi, sehingga instalasi baru memberinya id 1.
- **Perusahaan (multi-tenant / SaaS):** perusahaan seperti Teams dengan slug di URL, perusahaan utama MAIN, undangan, tingkat Pemilik/Admin/Anggota,
  peran dan pengaturan per perusahaan, langganan dengan permintaan perpanjangan dan bukti bayar (mati secara bawaan, `LIR_SUBSCRIPTION=true` untuk layanan cloud).
  **Hak hanya dari peran:** tingkat Pemilik/Admin/Anggota hanya mengatur keanggotaan dan profil perusahaan, tidak memberi hak apa pun di aplikasi.
  Orang yang menjadi pemilik atau admin perusahaan (selain MAIN) diberi peran **Admin** perusahaan itu, yang berisi hak pengelola (pengguna, menu, email,
  desain, log audit; tanpa Peran & Hak Akses) dan terlihat serta bisa diubah di editor peran. Hak Peran & Hak Akses tidak bisa dicabut dari orang terakhir yang
  memegangnya di sebuah perusahaan.
- **Log audit** berantai hash dengan titik acuan, verifikasi integritas (`lir-kit:audit-verify`), ekspor CSV, dan penyamaran nilai rahasia.
- **Pengaturan situs:** nama, deskripsi, email kontak, logo, favicon (per perusahaan), dan isi panel halaman masuk.
- **Desain:** font, ukuran teks, sudut, mode terang/gelap, warna utama, gaya dan varian sidebar, lebar konten, latar isi, gaya kartu, tata letak dan
  latar halaman masuk, per aplikasi atau per perusahaan. 18 tema siap pakai yang masing-masing punya karakter sendiri, termasuk Modern (ungu di atas putih bersih),
  Elegan (abu kebiruan), Grafit (gelap dengan aksen hijau limau), tema bidang usaha (Kesehatan biru kehijauan, Keuangan zamrud dan emas, Pendidikan
  biru dan kuning, Konstruksi arang dan kuning keselamatan, Kuliner merah tomat dan krem, Logistik jingga dengan menu gelap, Kreatif fuksia),
  Nusantara dengan motif batik kawung, Samudra, Mewah, serta tema premium
  Keraton (huruf berkait Lora) dan Galaksi yang langsung gelap. Warna `slate` (Batu), `lime` (Limau), `health` (Kesehatan), `finance` (Keuangan), `education` (Pendidikan), `construction` (Konstruksi), `culinary` (Kuliner), `logistics` (Logistik), dan `creative` (Kreatif),
  huruf `manrope`, `outfit`, `space` (Space Grotesk), `bricolage` (Bricolage Grotesque), `sora`, dan `lora`. Latar isi (`design.background`: polos, berwarna lembut, gradasi, titik, kotak,
  batik kawung, bintang geometris) mewarnai latar, garis, dan warna redup dengan warna utama di mode terang dan gelap; gaya kartu
  (`design.card_style`): bergaris, berbayang, atau kaca buram. Semua tema diperiksa di mode terang dan gelap: teks, tombol, dan menu sidebar minimal 4,5:1 (WCAG AA).
  Grafik ikut warna utama: seri utama memakai warnanya, seri lain memakai warna kedua tema lalu rona yang berjauhan (tanpa pasangan merah-hijau),
  disesuaikan agar kontrasnya terhadap kartu minimal 3:1. Tooltip grafik selebar isinya dan tidak keluar dari tepi grafik.
  Memilih tema siap pakai menyebarkan warna baru dalam lingkaran dari kartu yang diklik (View Transitions; langsung berganti bila
  peramban tidak mendukung; memudar singkat bila pengguna memilih gerakan dikurangi). Kartu tema dan kartu ringkasan diberi animasi masuk dan kilau tipis saat disorot.
- **Animasi di seluruh aplikasi:** isi halaman naik sedikit berurutan per blok, kartu mendapat bayangan tipis berwarna saat disorot (garis tepi tetap), garis grafik tergambar saat
  pertama tampil, dan ganti terang/gelap menyebar dalam lingkaran dari tombol yang diklik. Pilihan **Kurangi animasi** di Akun > Tampilan
  (disimpan di browser dan di akun, kolom `reduce_motion` di `lir_user_preferences`) tidak mematikan semuanya: geser, membesar, berputar, dan kilau dihapus,
  sisanya memudar singkat (termasuk ganti tema). Pengaturan "kurangi gerakan" perangkat diperlakukan sama.
- **Bahasa per pengguna** (Indonesia dan Inggris dibawa kit), preferensi pribadi, dan profil lengkap.
- **Susunan dashboard per orang:** kolom `layouts` (JSON) di `lir_user_preferences` menyimpan urutan, lebar, dan kartu tersembunyi per halaman
  (`PUT /lir-kit/preferences` dengan `layout: { key, items }`, `items: null` mengembalikan bawaan; maksimal 30 halaman per orang), dibagikan sebagai
  `site.preferences.layouts`.
- **License** (Ed25519, aktivasi online atau berkas `.lic`) dengan mode baca-saja, batas pengguna, modul, dan cek harian terjadwal; mati secara bawaan.
- **REST API dan webhook** per perusahaan: token API berhak terbatas, webhook bertanda tangan dengan riwayat pengiriman; alamat webhook hanya ke jaringan
  publik dan IP tujuan dipatok (tahan DNS rebinding). Tanpa saklar di `.env`: masing-masing punya hak sendiri (`lir-kit.api`, `lir-kit.webhooks`) yang
  diberikan lewat peran.
- **Notifikasi lonceng** dari kejadian kit dan `LirKit::notify()` untuk aplikasi, dengan pengingat harian (`lir-kit:notify`).
- **Editor menu sidebar:** judul, ikon, urutan, sembunyikan, tautan dan folder sendiri sampai tiga level, bagian menu baru, per perusahaan. Alamat
  hanya `http(s)://` atau `/path`.
- **Kesiapan sistem** (`lir-kit:doctor` dan halaman): konfigurasi production, antrean, penjadwal, log audit, dan pemasangan kit.
- **Pemantauan antrean dan jadwal:** job berjalan, selesai, gagal, dan diulang dicatat ke `lir_job_runs` (`monitor.record`, disimpan `monitor.keep_days`
  hari); ukuran tiap antrean, throughput, durasi rata-rata dan p95, job gagal (ulang atau hapus, satu atau semua, tercatat di log audit), serta tugas
  terjadwal dengan jadwal berikutnya dan hasil terakhirnya. Semua angka datang dari antrean dan penjadwal proyek itu sendiri, tanpa data contoh, jadi
  halaman langsung berguna di proyek mana pun. Hak aksesnya terpisah (`queue_ability`, hak **Melihat antrean & jadwal** di editor peran, juga untuk peran di
  perusahaan default); selama belum diatur, mengikuti `health_ability`.
- **Integrasi** (Pengaturan > Integrasi; `features.integrations`): API, webhook, WhatsApp, Telegram, dan pembayaran, **milik tiap perusahaan** (termasuk
  perusahaan utama), tanpa saklar di `.env`. Satu hak per fitur (`api_ability`, `webhooks_ability`, `whatsapp_ability`, `telegram_ability`, `payment_ability`;
  bawaan `lir-kit.api` dan seterusnya) yang tidak pernah ikut hak umum maupun tingkat Pemilik/Admin perusahaan: hanya lewat peran. Menu, halaman, dan isinya
  hanya tampil bagi yang memegang haknya. `features.integrations => false` mematikan semuanya sekaligus.
  - **WhatsApp** (Fonnte, WhatsApp Cloud API Meta, atau gateway sendiri lewat HTTPS publik) dan **Telegram** (bot), dipakai lewat `LirKit::sendWhatsApp()` dan
    `LirKit::sendTelegram()` (parameter terakhir opsional: perusahaan yang pengaturannya dipakai). Tiap kanal punya **template pesan** (isian `{app}` = nama
    perusahaan, `{pesan}`, `{waktu}`; bawaannya nama perusahaan di atas `{pesan}`; isi `{pesan}` saja untuk mengirim apa adanya). Template yang diisi wajib
    memuat `{pesan}`.
  - **Payment gateway** (Midtrans Snap dan Xendit Invoice) dengan uji kunci dan mode sandbox, lewat `LirKit::createPayment()`. Kabar status pembayaran masuk ke
    `lir-kit/payments/notify/{midtrans|xendit}` (perusahaan utama) atau `.../{slug-perusahaan}`, hanya diterima bila tanda tangan (Midtrans) atau callback
    token (Xendit) benar dengan kunci perusahaan itu, lalu dikirim sebagai event `PaymentNotificationReceived` (dengan `company`).
  - Token dan kunci tersimpan terenkripsi dan tidak pernah dikirim balik ke browser; perubahan tercatat di log audit tanpa nilainya.
<!-- superadmin:begin -->
- **Perintah Artisan** (Pengaturan > Sistem; `features.commands`): daftar perintah kit dan perintah Laravel yang sering dipakai dengan kapan dipakai,
  contoh, opsi (dibaca dari perintahnya), dan tingkat risikonya; perintah aplikasi bisa ditambahkan lewat `commands.prefixes` dan `commands.notes`.
  Hanya menjelaskan, tidak menjalankan apa pun dari web. **Khusus superadmin**: hak `commands_ability` (`lir-kit.commands`) tidak terlihat dan tidak bisa
  diberikan oleh admin, hanya oleh superadmin.
<!-- superadmin:end -->
- **Dokumentasi dan riwayat perubahan di aplikasi** (Pengaturan > Sistem > Dokumentasi; `features.docs`): panduan pengguna dan CHANGELOG
  yang ikut dalam paket, ditampilkan dari berkas markdown (tanpa HTML mentah) agar klien bisa membacanya langsung. Tiap topik punya haknya sendiri:
  `docs_ability` (panduan pengguna) dan `changelog_ability` (riwayat perubahan; selama kosong mengikuti `docs_ability`).
<!-- superadmin:begin -->
  Topik pengembang juga masing-masing punya hak, khusus superadmin seperti Perintah Artisan: `docs_usage_ability` (cara pakai), `docs_setup_ability`
  (penerapan), dan `docs_env_ability` (daftar variabel `.env` `LIR_*` di `docs/PENGATURAN_ENV.md`). Bagian dokumentasi yang menyangkut superadmin hanya
  tampil bagi superadmin.
<!-- superadmin:end -->
- **SEO sisi server:** `@include('lir-kit::seo')` mengisi deskripsi, `canonical`, Open Graph, dan kartu Twitter dari Pengaturan Situs untuk mesin pencari
  dan pratinjau tautan.
- **Pemasangan dan pembaruan:** `lir-kit:install` (pilih bagian, `--starter`, `--fresh` untuk aplikasi baru lengkap dengan seeder demo; peran Admin demo mengelola pengaturan, pengguna, menu, log audit,
  email, dan desain, tanpa Peran & Hak Akses, Antrean & Jadwal, Dokumentasi, Integrasi, dan API & Webhook) dan
  `lir-kit:update` (salin komponen baru tanpa menimpa `adapters.ts` yang sudah diubah, hapus berkas kit yang tidak dipakai, `migrate`, dan tampilkan
  langkah Upgrade yang dilewati). Semua teks server lewat `__()` dengan terjemahan Inggris di `lang/en.json`, plus pesan Laravel/Fortify berbahasa Indonesia.
- Perilaku yang bergantung pada aturan aplikasi (akun nonaktif, SSO, sesi, 2FA, audit) lewat kontrak `LoginHooks` dengan bawaan `DefaultLoginHooks`.
- **`lir-kit:install` memeriksa database dulu:** sebelum mengubah apa pun, perintah ini memastikan database koneksi bawaan sudah ada (berkas SQLite,
  atau database MySQL/MariaDB/PostgreSQL). Bila belum, ia menanyakan apakah database itu dibuat sekarang; tanpa interaksi (`laravel new`) ia berhenti
  dengan petunjuk, dan bila servernya tidak bisa dihubungi ia menampilkan galat koneksinya. Dilewati bersama `--no-migrate`.
  `--create-database` membuatnya tanpa bertanya (untuk skrip dan CI).
- **Tampilan `lir-kit:install` lebih jelas:** setiap tahap tampil bernomor (`2/6 Memasang paket npm ..... DONE`), keluaran composer, npm, dan
  migrasi disembunyikan dan baru ditampilkan bila tahapnya gagal (atau langsung dengan `-v`), lalu ditutup dengan ringkasan: cara menjalankan
  aplikasi, alamat masuk, akun demo, dan langkah berikutnya.
- **Peran kit langsung menjadi ability Gate:** `register_gate` (`LIR_REGISTER_GATE`) bawaannya `true`, sehingga pemegang hak dari peran lolos
  `Gate::allows`, `@can`, dan `authorize()` tanpa `Gate::define` per hak. Aplikasi dengan aturan Gate sendiri: `LIR_REGISTER_GATE=false`.
- **Bawaan `.env` lebih ringkas:** `LIR_TENANTS` bawaannya `true` dan `LIR_LOGIN_MODE` bawaannya `password`, jadi keduanya tidak ditulis ke `.env`
  oleh `--fresh`. Baris yang ditulis tinggal `LIR_LICENSE_SERVER_URL`, `LIR_LICENSE_PUBLIC_KEY`, `LIR_LICENSE_ENFORCE`, dan `LIR_SUBSCRIPTION`, dengan urutan itu.
- **Asisten AI:** skill Laravel Boost `git-commit`, `changelog-generator`, dan `shadcn` ikut terpasang saat `boost:install` atau `boost:update`.
  `lir-kit:install` dan `lir-kit:update` menambahkan server MCP `shadcn` ke `.mcp.json` proyek (dibuat bila belum ada); server lain dan `shadcn`
  yang sudah diatur proyek tidak diubah, dan di production langkah ini dilewati.

- **Email peringatan masuk:** pemilik akun diberi email saat akunnya dipakai masuk lagi setelah tidak dipakai selama 30 hari, atau dari jenis
  perangkat baru (satu email bila keduanya). Bisa dinyalakan/dimatikan dan jumlah harinya diatur di Pengaturan > Metode Masuk
  (`GET/PUT /lir-kit/login-notice`, kunci `login_notice` di `lir_settings`); bawaannya dari `sessions.login_notice`, `sessions.login_notice_days`,
  dan `sessions.login_notice_new_device` (`LIR_LOGIN_NOTICE*`). Perubahannya tercatat di log audit (`ubah_peringatan_masuk`).
- **Perangkat baru** dikenali dari jenis peramban, sistem, dan perangkat tanpa versi dan tanpa terjemahan (`ClientInfo::deviceKey()`), jadi
  peramban yang naik versi atau bahasa yang berganti tidak lagi memicu peringatan "Masuk dari perangkat baru".

- **Riwayat masuk:** saat riwayat lama dibersihkan (`sessions.keep_days`), masuk berhasil terakhir tiap akun tetap disimpan, agar akun yang
  lama tidak dipakai tetap diperingatkan saat masuk lagi.
- **API kit butuh email terverifikasi** (`routes.api_middleware` kini `['web', 'auth', 'lir.verified']`): bila model pengguna memakai `MustVerifyEmail`,
  akun yang belum verifikasi ditolak (403) lewat middleware `lir.verified` dengan pesan dalam bahasa aplikasi. Rute milik akun sendiri tetap
  terbuka: ganti email, notifikasi, dan riwayat masuk sendiri.
- **Atur ulang kata sandi lewat tautan email memverifikasi email** (listener `PasswordReset`), seperti menerima undangan dan masuk dengan kode email.
- **Pengguna baru** yang belum diverifikasi hanya dikirimi tautan verifikasi bila tanpa undangan: undangan sudah memverifikasi email saat diterima.
- **Saringan `verification=unverified`** di listing Pengguna.
- **Notifikasi lonceng "Masuk dari perangkat baru"** menyarankan menghubungi admin bila aplikasi tidak memakai kata sandi, sama dengan emailnya.
- **Data penggantian email dibersihkan:** permintaan yang kedaluwarsa dan penggantian yang masa pembatalannya lewat dihapus (saat riwayat masuk
  dibersihkan dan saat ada permintaan ganti email baru), begitu juga semua penggantian milik pengguna yang dihapus, oleh kit maupun aplikasi.
- **Objek di Log Audit:** aksi perusahaan (tambah, ubah, hapus, identitas, anggota, undangan, langganan, perpanjangan) tercatat sebagai
  `perusahaan`; token API dan webhook sebagai `integrasi`; ganti email, kirim tautan kata sandi, kirim verifikasi, dan undang anggota sebagai
  `user`. Sebelumnya semuanya `sistem`. Catatan yang sudah ada tidak diubah.
- **Tautan verifikasi yang kedaluwarsa atau rusak** tidak lagi berakhir di "403 Invalid signature.": akun yang belum verifikasi kembali ke
  halaman verifikasi dengan status sesi `verification-link-invalid`, akun yang sudah terverifikasi diantar ke `redirect_after_login`.
- **Kirim ulang verifikasi dan undangan** dibatasi satu kali per menit untuk tiap penerima, siapa pun admin yang mengirim.
- **Masuk lewat SSO memverifikasi email** bila penyedia mengirim `email_verified` dan alamatnya sama dengan email akun, seperti masuk dengan kode email.
- **Kirim ulang verifikasi** untuk admin: `POST users/{user}/verification` (`users.verification`), hanya bagi akun yang belum verifikasi; listing
  Pengguna menyertakan `supports_verification_mail`. Dicatat di audit sebagai `kirim_verifikasi_email`.
- **Email verifikasi dan reset kata sandi** memakai template email kit (bahasa aplikasi, warna aksen), sama dengan email kit lainnya.
  Matikan dengan `'auth_mails' => false`; `toMailUsing` milik aplikasi tetap didahulukan.
- **CC email** tidak pernah menyalin tautan ganti email (konfirmasi ke alamat baru dan pembatalan dari alamat lama).
- **Kolom `tenant_id`** dibuat lewat `TenantKey::column()` langsung di migrasi tabelnya (bigint, atau string bila `tenant_key = 'string'`).

- **`lir-kit:grant` bisa membuat akun pertama:** bila emailnya belum terdaftar, perintah ini menawarkan membuat akunnya sebagai pemegang semua hak,
  dengan menanyakan nama dan kata sandi (tidak tampil di layar). Halaman Daftar atau `tinker` tidak diperlukan. Peran lain dan `--no-interaction`
  tidak membuat akun. Pesan akhir `lir-kit:install --fresh` menyebut `php artisan db:seed` untuk MySQL sebagai langkah tersendiri.
- **Apache Windows (Laragon, XAMPP):** `lir-kit:install --fresh` menambahkan penjaga di `bootstrap/app.php` agar permintaan bersamaan tidak sesekali
  gagal dengan `No application encryption key has been specified`. Server lain tidak terpengaruh.
- **Jadwal bisa dikelola dari Antrean & Jadwal:** tiap tugas terjadwal punya keterangan, bisa dijalankan saat itu juga, dan bisa dinonaktifkan lalu
  diaktifkan lagi. Haknya sama dengan halamannya (`queue_ability`), dan setiap tindakan dicatat di log audit (`jalankan_jadwal`, `nonaktifkan_jadwal`,
  `aktifkan_jadwal`). Hanya tugas yang terdaftar di jadwal aplikasi yang bisa dijalankan. `lir-kit-heartbeat` dikunci karena menjadi penanda
  penjadwal hidup, dan cek license tidak bisa dinonaktifkan. Config `lir-kit.monitor.tasks` (bawaan kosong) untuk keterangan tugas milik aplikasi;
  tanpa itu dipakai deskripsi perintah artisan-nya.
- **Pemberitahuan "masuk dari perangkat lain" selalu tampil di halaman masuk** saat aturan satu sesi mengeluarkan sesi lama, walau permintaan latar
  (notifikasi, status) datang lebih dulu.
- **Tombol di Antrean & Jadwal** (Ulangi semua, Hapus semua) tidak ditolak "Too Many Attempts" selama halaman memperbarui diri.
- **`composer update` di production** tidak gagal dengan `There are no commands defined in the "boost" namespace`: bila Laravel Boost tidak aktif,
  `boost:update` dilewati. Di lokal Boost tetap bekerja seperti biasa.
- **Akun nonaktif saat masuk dengan kata sandi:** akun yang dinonaktifkan, diblokir, atau ditangguhkan mendapat alasannya (mis. "Akun Anda dinonaktifkan.
  Hubungi administrator.") di field email, bukan "Email atau kata sandi salah.". Alasan hanya muncul bila kata sandinya benar; email tak terdaftar dan
  kata sandi salah tetap mendapat jawaban yang sama. `LirKit::attemptLogin()` melempar `ValidationException` (key `email`) untuk akun seperti itu.

### Frontend
- **Komponen kit** (`--tag=lir-kit-js`, disalin ke `resources/js/lir-kit`): shell aplikasi (`AppShell`, sidebar, pemilih perusahaan, lonceng),
  layout auth, kartu dan panel untuk setiap bagian di atas, serta komponen dasar milik kit di `@/lir-kit/ui/*` berbasis shadcn/ui (Base UI) yang dipakai
  kit, starter, dan aplikasi. Satu-satunya berkas yang disesuaikan proyek adalah `adapters.ts`. Semua pilihan memakai `SearchSelect` (dropdown dengan kotak cari).
- **Layar Pengguna:** email yang belum diverifikasi ditandai **Belum verifikasi** (juga di tampilan ponsel), bisa disaring lewat filter status, dan menu baris punya **Kirim ulang verifikasi**
  (perlu `vendor:publish --tag=lir-kit-js --force`).
- **Tanda "Terverifikasi"** (`account/verified-badge.tsx`) di kolom email kartu Informasi akun dan dialog Ubah profil di layar Pengguna, selama alamatnya
  belum diubah. Kartu profil membacanya dari `auth.user.email_verified_at` (`ShellUser`, opsional), yang sudah dibagikan proyek `--fresh`.
- **Kartu Peringatan masuk** (`login-notice-card.tsx`, starter `pages/settings/login-method.tsx`): saklar email peringatan, jumlah hari, dan
  saklar perangkat baru.
- **Log Audit:** label (dan terjemahan Inggris) untuk aksi perusahaan, ganti email, foto pengguna, dan atur ulang kata sandi pengguna, serta
  objek **Perusahaan** di filter (perlu `vendor:publish --tag=lir-kit-js --force`).
- **Editor menu** (starter `pages/settings/menu.tsx`) hanya menampilkan halaman yang boleh dibuka orangnya (`menuPermissions`), sama dengan
  sidebar. Susunan halaman lain yang sudah disimpan tetap utuh saat menyimpan.
- **Halaman verifikasi email** (starter `pages/auth/verify-email.tsx`): **Salah alamat? Ganti email** mengirim tautan konfirmasi ke alamat yang
  benar, dengan status menunggu, kirim ulang, dan batalkan. Tautan verifikasi yang kedaluwarsa memunculkan pesan untuk mengirim ulang.
- **`FormDrawer` `fullHeight`:** laci bawah setinggi tetap (92% layar). Dialog peran memakainya, jadi tingginya tidak naik-turun saat
  berpindah grup hak akses.
- **Layar Pengguna:** satu peran per orang lewat `RolePicker` (`access/role-picker.tsx`) dengan pratinjau keterangan dan hak peran per menu; "Ubah peran"
  berupa dialog ringkas, dan form tambah atau ubah profil muncul dari bawah dengan isian di kiri dan akses di kanan. Halaman Perusahaan meminta
  konfirmasi sebelum mengeluarkan anggota. Centang "Email terverifikasi" hanya muncul bila email orang itu belum terverifikasi.
- **Editor peran:** daftar menu dengan jumlah hak terpilih di kiri, kotak cari, saring "Dipilih" atau "Belum dipilih", dan "Pilih semua yang tampil",
  sehingga tetap rapi walau hak milik aplikasi bertambah banyak. Tiap menu punya warnanya sendiri, dan editor menampilkan berapa pengguna yang memakai peran itu.
- **Kartu Informasi akun** (`account/account-info-card.tsx`): mengganti email meminta konfirmasi bahwa tautan dikirim ke email baru,
  lalu menampilkan status menunggu konfirmasi dengan tombol kirim ulang dan batalkan.
- **Halaman tautan ganti email** (starter `pages/auth/email-change.tsx`): konfirmasi email baru, pembatalan dari email lama, dan hasilnya
  tampil dengan layout halaman masuk (`AuthSplitLayout`), mengikuti Pengaturan > Desain.
- **`TimePicker`** (`date-picker.tsx`): pemilih jam 24 jam (kolom jam dan menit) yang menggantikan `<Input type="time">` bawaan peramban,
  dipakai `DateTimePicker`.
- **Starter** (`--tag=lir-kit-starter`, diterbitkan sekali lalu milik proyek): halaman auth dengan URL Fortify, layout aplikasi, menu (`config/nav.ts`),
  merek (`config/brand.ts`), dan semua halaman pengaturan, akses, dan akun, termasuk `settings/integrations/{notifications,payment}.tsx`,
  `settings/commands.tsx`, dan `settings/docs.tsx`.
- **`SiteHead`** (`@/lir-kit/layouts/site-head`) mengisi judul, deskripsi, `robots`, `canonical`, Open Graph, kartu Twitter, dan favicon. Halaman di balik
  login `noindex, nofollow`; halaman masuk dan daftar memberi `indexable`.
- **Halaman Antrean & Jadwal** (`QueueMonitor`): ringkasan hidup tiap 5 detik, grafik aktivitas 24 jam, antrean, riwayat dengan filter, job gagal,
  dan jadwal dengan hitung mundur.
- **Halaman Notifikasi** (Integrasi > Notifikasi, `NotificationChannelsPanel`): dua kolom selebar halaman. Kiri: kartu lipat tiap kanal (`CollapsibleCard`,
  prop baru `iconClassName`), tertutup sejak awal dan hanya satu yang terbuka sekaligus; judulnya memuat ikon berwarna merek, ringkasan (penyedia, Chat ID,
  atau "Belum diatur"), dan status. Kanan: pratinjau pesan bergaya WhatsApp atau Telegram untuk kanal yang sedang dibuka, langsung mengikuti template yang diketik.
- **Editor peran** muncul dari bawah, lebar dan di tengah (`FormDrawer side="bottom"`; bawaannya tetap dari kanan): hak akses dalam kotak lipat per menu dengan
  hitungan dan tombol Pilih semua / Kosongkan. Hitungan hanya memuat hak yang ditawarkan editor; kartu peran bawaan menulis "Semua hak akses".
- **Perintah Artisan** (`CommandsPanel`): satu baris per perintah yang bisa dibuka, dengan pencarian dan filter tingkat risiko.
- **Dokumentasi** (`DocsPanel`): daftar topik menempel di bawah header saat digulir, tabel lebar bisa digulir ke samping.
- **Dasbor yang hidup:** grafik (`BarChart`, `DonutChart`, `HorizontalBars`) tumbuh dari nol saat tampil dan bergerak halus ke nilai barunya saat data
  berganti (mis. rentang tanggal diubah); angka menghitung naik atau turun (`AnimatedNumber`, `SummaryCard to=...`), dan semuanya berhenti bagi pengguna
  yang memilih gerakan dikurangi. Komponen: `AreaChart` (tren), `RingGauge` (pencapaian target), `Heatmap` (jam sibuk), `SummaryCard` dengan persentase
  naik/turun (`delta`), tooltip saat kursor atau sentuhan di `AreaChart` dan `BarChart` (garis bantu, nilai tiap seri, prop `format` mis. rupiah), dan `SystemStatusWidget` (kesiapan, worker, penjadwal, dan antrean dari data nyata, otomatis hilang bagi yang tidak berhak).
- **`DashboardGrid`** (`dashboard-grid.tsx`) dan **`ArrangeLayoutButton`**: kisi kartu yang bisa diatur tiap orang. Seret kartu, pindahkan dengan tombol panah
  (nyaman di HP dan papan ketik), pilih lebarnya (seperempat sampai penuh), sembunyikan, atau kembalikan bawaan; susunan tersimpan di browser dan akun.
  Kolom mengikuti lebar area isi, jadi rapi di HP, tablet, dan saat sidebar dibuka atau ditutup. Susunan milik tiap orang; tombol pembukanya
  berupa ikon agar hemat tempat di header.
- **`DateRangePicker`:** pilihan cepat **90 hari terakhir** sesudah 30 hari terakhir, dan pilihan cepat yang sama dengan rentang terpilih (mis. Bulan ini) kini ditandai. Kartu baru muncul di dekat tempat bawaannya tanpa
  merusak susunan lama. Hak akses per kartu tetap di aplikasi (cukup tidak memasukkan kartunya).
- **Sidebar:** nama menu yang panjang di tingkat 2 dan 3 turun ke baris kedua (maksimal dua baris) dan nama lengkapnya muncul saat disorot, jadi
  tidak lagi terpotong. Sidebar gaya merek memakai warna sorotan tema (mis. emas di Keraton, kuning di Pendidikan dan Konstruksi) untuk menu aktif.
- **Animasi lebih halus:** sorotan kartu tidak lagi membesarkan kartu atau menghapus garis tepinya; deskripsi `CollapsibleCard` boleh dua baris
  (nama lengkap saat disorot) alih-alih terpotong di layar sempit.
- Latar halaman masuk (titik, grid, aurora) bergerak halus dan berhenti saat `prefers-reduced-motion`.
- **Tab Jadwal** di Antrean & Jadwal: keterangan singkat dengan tombol bantuan, serta tombol **Jalankan** dan **Nonaktifkan**/**Aktifkan** yang selalu
  meminta konfirmasi.
- **Dialog tidak melebar keluar kotaknya** bila isinya panjang (mis. **Ubah peran** dengan nama hak akses yang panjang); nama hak yang panjang turun baris.
- Semua teks UI Bahasa Indonesia lewat `t()`, dengan terjemahan Inggris di `lang.en.json`.

### Tooling
- README dipersingkat (pasang, update, daftar dokumen); rincian tiap bagian pindah ke `docs/REFERENSI.md`.
- Playground (`workbench/`) yang menjalankan starter apa adanya, tes Pest dengan Orchestra Testbench, dan skill Laravel Boost yang ikut terpasang.
  Antrean dan jadwal di playground sungguhan: `composer run dev` menjalankan worker dan penjadwal, dan data awalnya dibuat dengan memproses job asli.
- Logo dan favicon ada di `assets/` (set lengkap dalam satu berkas zip).

### Upgrade
- `LIR_TENANTS` bawaannya `true`. Proyek satu perusahaan yang belum menerbitkan config dan tidak menulisnya di `.env`: tulis `LIR_TENANTS=false`.
- `LIR_REGISTER_GATE` bawaannya `true`. Proyek yang config-nya sudah diterbitkan memakai nilainya sendiri; proyek yang hak aksesnya diatur
  Gate sendiri (bukan peran kit) dan belum menerbitkan config: tulis `LIR_REGISTER_GATE=false` di `.env`.
- Jalankan `php artisan migrate`: kolom `tenant_id` kit diubah ke `bigint` (data angka dipertahankan; tabel yang berisi id bukan angka dibiarkan),
  dan tabel `lir_email_changes` dibuat.
- Terbitkan ulang komponen kit (`vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts`) untuk tema, huruf, sidebar, dan `DashboardGrid` yang baru.
- Mengganti email sendiri kini harus dikonfirmasi lewat tautan ke email baru. Terbitkan ulang komponen kit
  (`vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts`) agar halaman Profil memakai alurnya; tanpa itu formulir lama mendapat
  pesan bahwa email harus diganti lewat Profil. Rute profil milik aplikasi tidak perlu diubah.
- **Proyek baru:** ikuti README (`laravel new ... --using=susantokun/lir-starter`, atau `composer require susantokun/lir-kit` lalu `php artisan lir-kit:install`).
- Pembersihan riwayat harian (`lir-kit-monitor-prune`) dan detak penjadwal butuh `php artisan schedule:run` tiap menit (cron); worker antrean butuh
  `php artisan queue:work`. Matikan pencatatan antrean dengan `LIR_MONITOR_RECORD=false`.
- Integrasi (API, webhook, WhatsApp, Telegram, pembayaran) tidak dinyalakan lewat `.env`: beri hak fiturnya lewat peran di tiap perusahaan. Daftar semua
  variabel `LIR_*` ada di `docs/PENGATURAN_ENV.md`.
- Tingkat Pemilik/Admin tidak lagi memberi hak: pemilik atau admin perusahaan yang belum punya peran (termasuk admin MAIN) beri peran yang sesuai di
  Akses > Pengguna. Pemilik dan admin yang ditambahkan sesudah ini otomatis mendapat peran Admin perusahaannya (selain MAIN).
- Proyek yang dibuka lewat Apache `mod_php` di Windows dan tidak dibuat dengan `--fresh`: tambahkan di `bootstrap/app.php`, sebelum
  `return Application::configure(...)`: `if (PHP_ZTS && PHP_SAPI === 'apache2handler') { \Illuminate\Support\Env::disablePutenv(); }`
- Peran yang memegang hak Antrean & Jadwal juga bisa menjalankan dan menonaktifkan jadwal. Tinjau siapa yang memegangnya.
- Langganan per perusahaan mati secara bawaan: layanan cloud berlangganan menulis `LIR_SUBSCRIPTION=true` di `.env`.
- Halaman starter milik proyek. `lir-kit:install --starter` sudah memasangnya; bagian di `config/nav.ts` dan `routes/lir-kit-pages.php` mengikuti
  bagian kit yang dinyalakan. Rutenya memakai middleware `auth` dan `verified`, sama dengan dashboard: pengguna yang emailnya belum diverifikasi
  diarahkan ke halaman verifikasi.
- Pasang hak aksesnya dengan `'queue_ability' => 'lir-kit.queue'`, `'docs_ability' => 'lir-kit.docs'`, dan `'changelog_ability' => 'lir-kit.changelog'`
  di config bila ingin hak itu bisa diberikan terpisah (proyek `--fresh` sudah memakainya).
<!-- superadmin:begin -->
  `commands_ability`, `docs_usage_ability`, `docs_setup_ability`, dan `docs_env_ability` bawaannya sudah khusus superadmin.
<!-- superadmin:end -->
