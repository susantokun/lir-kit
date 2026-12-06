# Changelog

Mengikuti [Semantic Versioning](https://semver.org/lang/id/). Tulis tiap rilis dengan bagian
**Backend**, **Frontend** (apakah perlu `vendor:publish --tag=lir-kit-js --force`), dan **Upgrade** (langkah khusus).

## [0.33.0] - 2026-12-06: kartu Halaman masuk dengan pratinjau

### Backend
- Tidak ada perubahan.

### Frontend
- Pengaturan > Desain ditata ulang: semua pengaturan dalam **satu kolom** berurutan (Warna, Huruf dan bentuk, Tata letak aplikasi, Halaman masuk, Tulisan halaman masuk), dengan **pratinjau halaman masuk yang tetap terlihat di samping** saat halaman digulir (di layar sempit, di bawah kartu Halaman masuk). Pratinjau ikut berubah oleh warna, huruf, tata letak, latar, dan tulisan sebelum disimpan. Desain milik perusahaan tetap dua kolom tanpa bagian halaman masuk.
- **Setiap bagian bisa dilipat** (Tema siap pakai, Warna, Huruf dan bentuk, Tata letak aplikasi, Halaman masuk, Tulisan halaman masuk), terlipat saat halaman dibuka kecuali Tema siap pakai. Bagian yang punya perubahan belum disimpan diberi tanda **Belum disimpan**; bagian yang ditolak saat menyimpan terbuka sendiri dengan tanda **Perlu diperbaiki**.
- `CollapsibleCard` menerima prop opsional `open` dan `onOpenChange` untuk membuka atau menutupnya dari luar.
- Kartu baru **Tulisan halaman masuk** menggantikan kartu "Isi halaman masuk"; keterangannya menyebut bahwa tulisan berlaku di semua halaman auth, dan kolom yang tidak tampil pada tata letak Di tengah diberi tahu.
- **Satu tombol simpan:** "Simpan desain" kini juga menyimpan tulisan halaman masuk; tombol simpan terpisah di kartu lama dihapus, dan bilah bawah menandai tulisan yang belum disimpan. "Reset" dan "Kembalikan semua ke bawaan" ikut berlaku untuk tulisan.
- `DesignSettingsCard` menerima prop opsional `authBrand` (`AuthBrand` dari `config/brand.ts`): kolom kosong menampilkan teks bawaan sebagai placeholder, dan pratinjau memakainya. Tanpa prop ini kolom tetap kosong.
- `auth-page-card.tsx` (`AuthPageCard`) diganti `auth-page-fields.tsx` dan `auth-page-preview.tsx`.
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Starter: `pages/settings/design.tsx` mengirim `authBrand={authBrand}`.

### Upgrade
- Hapus `resources/js/lir-kit/auth-page-card.tsx` yang tertinggal setelah publish ulang (tidak dipakai lagi).
- Agar placeholder dan pratinjau memakai teks bawaan proyek, ubah halaman Desain proyek menjadi `<DesignSettingsCard authBrand={authBrand} />` dengan `import { authBrand } from '@/config/brand';`.

## [0.32.0] - 2026-12-06: masuk hanya lewat SSO, isi halaman masuk dari UI, skill Boost

### Backend
- Baru: **Hanya lewat SSO**. Bila dinyalakan (kartu SSO di Pengaturan > Metode Masuk, atau `LIR_SSO_ONLY=true` selama pengaturan dari `.env`), kata sandi dan kode email ditutup untuk semua orang. Hanya berlaku selama SSO siap, dan layar menolak menyalakannya bila yang menyimpan belum pernah masuk lewat SSO, supaya tidak terkunci.
- `lir.password-allowed`, `LirKit::attemptLogin()`, dan rute kode email menolak dengan pesan "Masuk hanya bisa lewat {nama tombol}." `LoginMethod::passwordAllowed()` dan `otpAllowed()` bernilai false; `LoginMethod::ssoOnly()` baru.
- Prop `ssoLogin` dari `LirKit::loginProps()` mendapat kunci baru `only`. `GET /lir-kit/sso` mengirim `only`, `GET /lir-kit/login-method` mengirim `sso_only`. Layar lama yang tidak mengirim `only` tidak mengubahnya.
- Undangan pengguna saat hanya lewat SSO berisi petunjuk masuk lewat SSO, tanpa tautan membuat kata sandi.
- Perintah baru `php artisan lir-kit:sso-only off|on`: jalan keluar bila penyedia SSO bermasalah dan tidak ada yang bisa masuk.
- Baru: **isi halaman masuk dari UI.** Judul, kalimat di bawahnya, sampai 5 poin (teks dan ikon), dan catatan bawah panel samping halaman masuk disimpan di `lir_settings` kunci `auth_page` (tanpa migrasi). Rute `GET|PUT /lir-kit/auth-page` (ability desain, hanya aplikasi atau MAIN), dicatat di log audit sebagai `ubah_halaman_masuk`. `LirKit::site()` mendapat kunci baru `auth` (juga `LirKit::authPage()`).
- Laravel Boost: paket kini membawa skill `git-commit` dan `changelog-generator` (`resources/boost/skills`). Proyek dengan `susantokun/lir-kit` di `packages` pada `boost.json` mendapatkannya lewat `php artisan boost:update`.

### Frontend
- Kartu SSO: tombol **Hanya lewat SSO** (tampil saat SSO aktif). Kartu Metode masuk memberi tahu bila pilihannya sedang tidak berlaku karena hanya lewat SSO.
- Pengaturan > Desain: kartu baru **Isi halaman masuk** (`auth-page-card.tsx`), tampil di bawah pengaturan halaman masuk bila desain milik aplikasi atau MAIN. Pemilih ikon menu pindah ke `icon-picker.tsx` dan dipakai bersama editor menu.
- `AuthSplitLayout`: **deskripsi singkat dari Pengaturan > Situs kini tampil di bawah nama** (kiri atas, dan di atas formulir pada layar kecil), tidak lagi menggantikan kalimat di bawah judul. Judul, kalimat di bawahnya, poin, dan catatan bawah memakai isi yang disimpan, lalu `config/brand.ts` untuk yang kosong.
- `SsoLogin`: saat `only`, tombolnya menjadi tombol utama tanpa pemisah "atau", dan menampilkan pesan bila masuk lewat SSO gagal.
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Starter: `pages/auth/login.tsx` hanya menampilkan tombol SSO saat `ssoLogin.only`.
- Starter: catatan bawah bawaan di `config/brand.ts` kini "Ubah teks ini di Pengaturan > Desain."

### Upgrade
- Halaman masuk adalah berkas starter milik proyek, jadi tidak ikut diperbarui. Tanpa diperbarui, formulir kata sandi tetap tampil tetapi ditolak server dengan pesan di atas. Untuk tampilan yang sesuai, salin perubahan `ssoOnly` dari `vendor/susantokun/lir-kit/stubs/starter/js/pages/auth/login.tsx`.
- **Perubahan tampilan:** deskripsi singkat situs pindah dari bawah judul panel ke bawah nama aplikasi. Kalimat di bawah judul kembali ke `tagline` di `config/brand.ts` sampai diisi di Pengaturan > Desain.
- Proyek yang tidak memasang `lir.password-allowed` tetap aman bila memakai `LirKit::attemptLogin()`; login kata sandi buatan sendiri perlu memeriksa `app(\Lir\Kit\Services\LoginMethod::class)->passwordAllowed()`.

## [0.31.1] - 2026-12-06: favicon mengikuti perusahaan yang dipakai

### Backend
- Tab peramban kini memakai **favicon perusahaan yang sedang dipakai** bila perusahaan itu punya favicon sendiri (diunggah di halaman detail Perusahaan); bila tidak, favicon dari Pengaturan > Situs (MAIN). `LirKit::site()['favicon']` dan halaman undangan perusahaan mengikuti aturan ini. Nama, logo, dan deskripsi tetap milik aplikasi.

### Frontend
- Tidak ada perubahan; tidak perlu `vendor:publish`. Starter sudah memasang favicon dari prop `site`.

### Upgrade
- Tidak ada langkah khusus.

## [0.31.0] - 2026-12-05: menu License tersembunyi bila license tidak diberlakukan

### Backend
- Menu **License** kini otomatis tersembunyi selama license tidak membatasi apa pun: kunci publik kosong (`LIR_LICENSE_PUBLIC_KEY`) atau `LIR_LICENSE_ENFORCE=false`. Prop `features` mengirim `license: false` dalam keadaan itu; rute dan halamannya tetap ada bila dibuka lewat alamatnya.

### Frontend
- Tidak ada perubahan; tidak perlu `vendor:publish`. Menu memakai peta `FEATURE` di `config/nav.ts` yang sudah ada (`'/settings/license': 'license'`).

### Upgrade
- Aplikasi yang memakai license: pastikan `LIR_LICENSE_PUBLIC_KEY` terisi dan `LIR_LICENSE_ENFORCE=true` agar menu License tetap tampil. Saat pembatasan baru dinyalakan, aplikasi baca-saja sampai license diaktifkan di menu itu.

## [0.30.1] - 2026-12-05: `.env` aplikasi baru lebih rapi, license tidak diberlakukan

### Backend
- `lir-kit:install --fresh` kini menulis baris `LIR_` di `.env` sebagai satu blok dengan baris kosong di atasnya, dan `APP_TIMEZONE` ditaruh bersama baris `APP_` lainnya, tidak lagi di paling bawah.
- License di aplikasi baru kini kosong dan tidak diberlakukan: `LIR_LICENSE_SERVER_URL=`, `LIR_LICENSE_PUBLIC_KEY=`, `LIR_LICENSE_ENFORCE=false`. Isi dan nyalakan sendiri bila aplikasinya dijual dengan license.

### Frontend
- Tidak ada perubahan; tidak perlu `vendor:publish`.

### Upgrade
- Hanya berlaku untuk aplikasi baru. Aplikasi yang sudah terpasang tidak berubah: `.env` dan `config/lir-kit.php` milik proyek tetap seperti sebelumnya.

## [0.30.0] - 2026-12-05: komponen UI milik kit, License untuk Admin MAIN

### Frontend
- **Kit kini membawa komponen dasarnya sendiri** di `@/lir-kit/ui/*` (30 komponen: `button`, `card`, `field`, `input`, `dropdown-menu`, `dialog`, `sidebar`, `table`, `calendar`, dan lainnya, plus `help-tip`). Isinya shadcn/ui Base UI yang sudah disesuaikan, sama dengan playground. Sebelumnya kit memakai `@/components/ui` milik proyek, sehingga proyek yang memasang komponen standar shadcn tampil lebih rapat daripada playground (tombol, menu dropdown, kartu).
- Semua komponen kit dan halaman starter memakai `@/lir-kit/ui/*`. `@/components/ui` dan `@/hooks/use-mobile` milik proyek tidak lagi dipakai kit.
- `HelpTip` pindah ke `ui/help-tip.tsx`; `@/lir-kit/help-label` tetap mengekspornya.
- Keterangan slug di halaman Perusahaan kini berupa ikon "?" di label, tidak lagi teks di bawah isian.
- Perbaikan: kartu Webhook (dan Token API) di halaman API & Webhook tidak lagi muncul dan tertahan di skeleton saat bagiannya dimatikan (`LIR_WEBHOOKS=false`) sementara yang lain menyala.
- Starter: License pindah dari `PLATFORM_PAGES` ke `MAIN_PAGES` di `config/nav.ts`, jadi menunya tampil di MAIN bagi pemegang **Kelola pengaturan**.
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).

### Backend
- **Admin MAIN kini bisa membuka License** (lihat, aktifkan, unggah berkas, periksa ulang), sama seperti metode masuk dan Situs: rutenya memakai `lir.platform:main` dan hak **Kelola pengaturan**. Yang tetap khusus Superadmin: kesiapan sistem, verifikasi integritas log audit, membuat dan menghapus perusahaan.
- `lir-kit:install --fresh` tidak lagi mengambil komponen dari registry shadcn; `react-day-picker` masuk paket yang dipasang.
- Pemeriksaan frontend pemasang kini memeriksa paket npm yang dipakai komponen kit (`StarterSetup::PACKAGES`) dan `@/lib/utils`, bukan daftar komponen shadcn. `StarterSetup::COMPONENTS` dihapus.

### Upgrade
- `composer update susantokun/lir-kit`, lalu `php artisan vendor:publish --tag=lir-kit-js --force` dan pulihkan `adapters.ts`. Pastikan paket `@base-ui/react`, `class-variance-authority`, `clsx`, `tailwind-merge`, `lucide-react`, dan `react-day-picker` ada (proyek yang sudah memasang komponen shadcn kit biasanya sudah punya semuanya).
- Halaman starter dan halaman aplikasi Anda: ganti impor `@/components/ui/<nama>` menjadi `@/lir-kit/ui/<nama>` agar memakai komponen yang sama dengan kit. Tanpa itu tetap jalan, hanya tampilannya mengikuti komponen shadcn milik proyek. Di PowerShell, dari root proyek:
  ```powershell
  Get-ChildItem resources/js -Recurse -Include *.ts,*.tsx | Where-Object { $_.FullName -notmatch '\\(lir-kit|components\\ui)\\' } | ForEach-Object { $c = Get-Content $_ -Raw; $n = $c -replace '@/components/ui/', '@/lir-kit/ui/'; if ($n -ne $c) { Set-Content $_ $n -NoNewline -Encoding utf8 } }
  ```
- `@/components/ui` milik proyek boleh dibiarkan untuk komponen shadcn yang tidak dibawa kit.
- Menu License untuk Admin MAIN di proyek yang menyalin starter: di `config/nav.ts` pindahkan `'/settings/license'` dari `PLATFORM_PAGES` ke `MAIN_PAGES`. Bila License harus tetap hanya untuk Superadmin, jangan beri tingkat Pemilik/Admin MAIN atau hak Kelola pengaturan di MAIN kepada orang lain.

## [0.29.0] - 2026-12-05: MAIN mewakili aplikasi

### Backend
- **Admin MAIN kini mengatur pengaturan seluruh aplikasi** yang sebelumnya hanya untuk Superadmin: metode masuk, isi email kode masuk, aturan sesi, SSO, Situs (nama, logo, favicon, deskripsi, termasuk halaman masuk), Desain, dan Email. Syaratnya bekerja di MAIN dan memegang hak layar itu (**Kelola pengaturan**, **Mengatur desain**, **Mengatur email**); Pemilik dan Admin MAIN memegangnya otomatis. Untuk on-premise satu perusahaan cukup pakai MAIN dan ganti namanya.
- Tetap khusus Superadmin: License, kesiapan sistem, verifikasi integritas log audit, membuat dan menghapus perusahaan.
- Middleware `lir.platform` mendapat varian `lir.platform:main` (juga meloloskan yang sedang bekerja di MAIN), dan `Tenancy::runsApplication($user)` untuk pemeriksaan yang sama di kode aplikasi. `lir.platform` tanpa parameter tidak berubah.
- Perubahan dari MAIN oleh selain Superadmin tercatat di log audit MAIN. Perubahan oleh Superadmin tetap di luar log perusahaan mana pun.
- Dialog peran di MAIN kini menawarkan **Kelola pengaturan** walau menu, log audit, email, dan desain punya hak sendiri, karena di MAIN hak itu membuka metode masuk dan Situs.
- Server email aplikasi dan uji SSO dari MAIN tidak dibatasi ke alamat publik, sama seperti saat diatur Superadmin. Berikan tingkat Admin MAIN dan hak di atas hanya kepada orang yang dipercaya mengatur seluruh aplikasi.

### Frontend
- Starter: `APP_IN_MAIN` dihapus; `PLATFORM_PAGES` kini hanya kesiapan sistem dan License, dan `MAIN_PAGES` baru (metode masuk, Situs) tampil hanya di MAIN, di `config/nav.ts`, `layouts/app-layout.tsx`, dan `pages/settings/menu.tsx`. Komponen kit tidak berubah, tidak perlu `vendor:publish --tag=lir-kit-js`.

### Upgrade
- Server langsung mengizinkan setelah `composer update`. Untuk menampilkan menunya di proyek yang menyalin starter, salin `config/nav.ts`, `layouts/app-layout.tsx`, dan `pages/settings/menu.tsx` dari starter, atau ubah sendiri:
  - `config/nav.ts`: hapus `APP_IN_MAIN`, kurangi `PLATFORM_PAGES` menjadi `['/settings/system-health', '/settings/license']`, tambahkan `export const MAIN_PAGES = ['/settings/login-method', '/settings/site'];`.
  - `layouts/app-layout.tsx`: syaratnya menjadi `platform || !(PLATFORM_PAGES.includes(href) || (MAIN_PAGES.includes(href) && current.slug !== 'main'))`.
  - `pages/settings/menu.tsx`: sembunyikan `main ? PLATFORM_PAGES : [...PLATFORM_PAGES, ...MAIN_PAGES]`.
- Bila pengaturan seluruh aplikasi harus tetap hanya untuk Superadmin: periksa siapa yang menjadi Pemilik atau Admin di MAIN (keduanya memegang haknya otomatis), dan jangan centang **Kelola pengaturan**, **Mengatur desain**, atau **Mengatur email** pada peran MAIN.

## [0.28.1] - 2026-12-05: migrasi enkripsi pengaturan dihapus

### Backend
- Migrasi `2026_12_05_000020_encrypt_lir_kit_settings` dihapus. Isinya hanya mengenkripsi baris pengaturan lama, jadi di pemasangan baru tidak berbuat apa-apa. Baris yang ditulis sebelum 0.26.0 tetap terbaca dan terenkripsi saat disimpan lagi dari layar. Kata sandi SMTP dan Client Secret SSO sudah terenkripsi sejak awal.

### Upgrade
- Tidak ada langkah wajib. Catatan migrasi lama di tabel `migrations` boleh dibiarkan (`migrate:rollback` hanya menulis "Migration not found") atau dihapus:
  ```sql
  delete from migrations where migration = '2026_12_05_000020_encrypt_lir_kit_settings';
  ```

## [0.28.0] - 2026-12-05: nama dan logo situs di halaman masuk

### Frontend
- Halaman masuk (`AuthSplitLayout`) kini memakai **nama** dan **logo** dari Pengaturan > Situs, sama seperti menu samping. Logo yang belum diunggah diganti `logo` dari `config/brand.ts` (bila ada), lalu tanda bawaan.
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).

### Upgrade
- Nama di halaman masuk kini sama dengan nama di menu samping: Nama situs di Pengaturan > Situs, atau `APP_NAME` di `.env` bila belum diisi. `APP_NAME` di `config/brand.ts` tidak lagi tampil di halaman masuk; bila keduanya berbeda, isi Nama situs.

## [0.27.0] - 2026-12-05: deskripsi situs di halaman masuk

### Frontend
- Halaman masuk (`AuthSplitLayout`) kini menampilkan **Deskripsi singkat** dari Pengaturan > Situs di bawah nama aplikasi. Selama deskripsi itu kosong, yang tampil tetap `tagline` dari `config/brand.ts`, jadi tampilan proyek yang belum mengisinya tidak berubah.
- Label "Deskripsi singkat" di Pengaturan > Situs diberi keterangan tempat teksnya tampil.
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).

### Upgrade
- Starter lama masih membawa kalimat contoh "Masuk, menu, dan pengaturan siap pakai." di `config/brand.ts`. Isi Deskripsi singkat di Pengaturan > Situs, atau ganti/kosongkan `tagline` di `brand.ts`. Syaratnya prop `site` dibagikan di halaman masuk (bagian 6c).

## [0.26.2] - 2026-12-05: urutan menu tetap saat admin menyimpan

### Frontend
- Editor menu: admin perusahaan yang menyimpan menu tidak lagi menggeser urutan halaman yang hanya terlihat oleh Superadmin. Sebelumnya, sesudah admin menyimpan (walau tanpa mengubah urutan), Superadmin bisa melihat mis. Menu pindah ke atas Desain. Prop opsional baru `fullMenu` pada `MenuEditor`: menu bawaan lengkap, dipakai bila `base` menyembunyikan sebagian halaman. Tanpa prop itu perilakunya sama seperti sebelumnya.
- Dialog Peran: daftar hak akses kini mengisi sisa tinggi laci, tidak lagi menggulir sementara di bawahnya masih ada ruang kosong. Di layar yang sangat pendek, lacinya yang menggulir.
- Pratinjau di editor menu (layar lebar) memakai tinggi layar yang tersisa, bukan 60% layar.
- Halaman Perusahaan tidak lagi meminta daftar perpanjangan langganan saat langganan dimatikan (`LIR_SUBSCRIPTION=false`), yang dulu berakhir 404 di konsol.
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).

### Upgrade
- Starter: salin perubahan `pages/settings/menu.tsx` (mengirim `fullMenu={buildNav(undefined, features)}` ke `MenuEditor`). Tanpa itu perbaikan urutan menu tidak berlaku. Urutan yang terlanjur bergeser bisa dirapikan sekali dari layar Menu sebagai Superadmin.

## [0.26.1] - 2026-12-05: daftar hak token dan susunan menu Pengaturan

### Backend
- Hak yang bisa dicentang pada token API kini hanya yang dipakai API: dari rute `lir.api:...`, alamat `users` bawaan, dan config baru `api.abilities`. Sebelumnya semua hak aplikasi tampil walau tidak membuka apa pun. Token lama tetap bekerja.

### Frontend
- Starter: menu Pengaturan disusun menurut cakupan. Perusahaan, Langganan, Email, Desain, dan Menu langsung di bawah Pengaturan; folder baru **Integrasi** (API & Webhook, tempat sambungan milik aplikasi); folder **Sistem** hanya berisi urusan seluruh aplikasi (Situs, Kesiapan Sistem, License). Halaman "Integrasi" lama berganti nama menjadi **Kesiapan Sistem**, dan pindah dari `/settings/integrations` ke `/settings/system-health`. API & Webhook pindah dari `/settings/api` ke `/settings/integrations/api`.
- `SystemHealthCard` dan `CollapsibleCard` menerima `collapsible={false}`; halaman Kesiapan Sistem tidak lagi bisa dilipat. Perlu `vendor:publish --tag=lir-kit-js --force`.
- Form token menjelaskan bila belum ada hak yang bisa dipilih, dan mengubah token lama tidak lagi terganjal hak yang sudah tidak ditawarkan. Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).

### Upgrade
- Susunan menu dan alamat baru hanya untuk yang menyalin dari starter: `config/nav.ts`, `routes/lir-kit-pages.php`, `pages/settings/system-health.tsx`, dan `pages/settings/integrations/api.tsx`; sesudah itu hapus `pages/settings/integrations.tsx` dan `pages/settings/api.tsx` yang lama. Tautan atau bookmark ke alamat lama tidak dialihkan. Bila susunan menu pernah disimpan dari layar Menu dan terlihat janggal sesudahnya, kembalikan ke bawaan.
- Bila Anda memeriksa hak token di dalam kode (bukan lewat `lir.api:nama.hak`), daftarkan haknya di `api.abilities` pada `config/lir-kit.php`. Config yang sudah diterbitkan: tambahkan `'abilities' => [],` di bagian `api`.

## [0.26.0] - 2026-12-05: REST API, webhook, perapian migrasi dan bawaan proyek baru

### Backend
- **REST API (opsional, mati secara bawaan: `LIR_API`).** Token untuk aplikasi luar yang bertindak sebagai pembuatnya, di perusahaannya, tidak pernah melebihi hak pembuatnya. Middleware `lir.api:nama.hak` untuk rute aplikasi; bawaan `GET /lir-api/v1/me` dan `/users`. Tanpa dependensi baru.
- **Webhook keluar (opsional, mati secara bawaan: `LIR_WEBHOOKS`).** Kejadian pengguna bawaan dan kejadian aplikasi lewat `LirKit::webhook()`, bertanda tangan HMAC, hanya ke alamat https publik, dengan riwayat pengiriman dan percobaan ulang.
- **Isi tabel pengaturan (`settings`) kini terenkripsi** dengan `APP_KEY`, begitu juga salinannya di cache. Migrasi baru mengenkripsi baris yang sudah ada; baris lama yang belum dimigrasikan tetap terbaca.
- Config baru `api`, `webhooks`, `api_ability`, tabel `api_tokens`, `webhooks`, `webhook_deliveries` (migrasi baru). `LirKit::features()` memuat `api` dan `webhooks` hanya saat dinyalakan.
- Sakelar baru `LIR_SUBSCRIPTION` (config `lir-kit.tenants.subscription`, bawaan `true`): `false` mematikan langganan sambil perusahaan tetap jalan, untuk pemasangan di server pelanggan. Rute langganan tidak didaftarkan, tanggal berakhir, batas user, dan paket tidak diberlakukan, pengingat tidak dikirim, dan `LirKit::features()` memuat `subscription => false`. Proyek baru (`--fresh`) memakai `false`.
- Pesan validasi, masuk, dan reset kata sandi dari Laravel dan Fortify kini tersedia dalam Bahasa Indonesia, termasuk nama isiannya ("Alamat pengirim harus berupa alamat email yang valid."). Ikut terpasang di `--fresh`; tag publish baru `lir-kit-lang`.
- Config baru `mail_ability`: Pengaturan > Email bisa diberi hak aksesnya sendiri (kosong = tetap `ability`). Proyek baru (`--fresh`) memisahkan Kelola menu, Melihat log audit, dan Mengatur email.
- Layar Peran tidak lagi menawarkan centang yang tidak berpengaruh (dengan perusahaan terpisah: kesiapan sistem, dan Kelola pengaturan bila semua halamannya sudah punya hak akses sendiri).
- Proyek baru: hak akses aplikasi ditulis di `config/permissions.php`; peran Admin bawaan tercentang semua yang bisa dipegang admin, dan peran awal dibuat juga di luar `APP_ENV=local`.
- Proyek baru (`--fresh`): license diarahkan ke portal penerbit dengan kunci publiknya serta `LIR_LICENSE_ENFORCE=true`. Ditulis ke `.env` dan menjadi bawaan config proyek. Proyek yang sudah ada tidak berubah.
- Proyek baru kini masuk dengan **kata sandi saja** (`LIR_LOGIN_MODE=password`), bukan `both`. Kode email dinyalakan dari layar pengaturan atau `.env`.
- Pemasang `--fresh` mengingatkan, di awal dan di akhir, untuk membuat database MySQL lebih dulu (nama folder dengan `-` menjadi `_`) dan mengisi akun demo di sana.
- Kolom bukti bayar (`proof_path`, `proof_name`) kini bagian dari migrasi tabel perusahaan; migrasi `add_proof_to_lir_subscription_renewals_table` dihapus.
- Migrasi log audit berganti nama menjadi `2026_03_01_000001_create_lir_kit_audit_tables`, seragam dengan yang lain. Isi tabelnya tidak berubah.

### Frontend
- Layar baru **API & Webhook**: komponen `api-panel.tsx`, halaman starter `pages/settings/api.tsx`, menu dan rutenya. Token dan rahasia webhook bisa dilihat lagi, disalin, diubah, dan dibuat ulang. Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Editor menu tidak lagi memperlihatkan halaman khusus Superadmin kepada admin, dan menyimpan tidak membuang susunan yang sudah dibuat untuk halaman itu.
- Label di samping checkbox tidak bisa lagi terblok saat diklik.
- Pengaturan SSO: tombol penyedia (Google, Microsoft, Keycloak, Okta) yang sedang dipakai kini ditandai warna utama, dibaca dari alamat issuer.
- Daftar hak akses di dialog peran mengikuti tinggi layar, tidak lagi menggulir padahal ruangnya masih ada.
- Kolom Langganan di daftar perusahaan hanya tampil bila ada datanya. Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Starter: `config/nav.ts` dan `routes/lir-kit-pages.php` mengikuti `LIR_SUBSCRIPTION`.
- Starter: `pages/settings/menu.tsx` menyaring halaman khusus Superadmin; `APP_IN_MAIN` pindah ke `config/nav.ts` (dipakai juga `layouts/app-layout.tsx`).
- Starter: menu Log Audit, Email, dan Menu kini meminta `lir-kit.audit`, `lir-kit.mail`, dan `lir-kit.menu`. Tanpa ability terpisah, pemegang `lir-kit.manage` tetap melihatnya.

### Upgrade
- **Simpan `APP_KEY` baik-baik.** Sesudah migrasi, pengaturan hanya terbaca dengan kunci itu. Bila diganti tanpa `APP_PREVIOUS_KEYS`, pengaturan kembali ke bawaan `.env`/config dan harus diisi ulang. Server yang berbagi satu database harus memakai `APP_KEY` yang sama.
- Kode aplikasi yang membaca tabel `settings` langsung (`DB::table`) kini mendapat teks terenkripsi: pakai `Lir\Kit\Models\Setting`.
- `php artisan migrate` membuat tabel API dan webhook. Tanpa `LIR_API` / `LIR_WEBHOOKS` tidak ada yang berubah. Untuk memakainya: nyalakan di `.env`; bila config sudah diterbitkan, salin bagian `api`, `webhooks`, `api_ability` hanya jika ingin mengubah bawaannya; salin `pages/settings/api.tsx` serta perubahan `config/nav.ts` dan `routes/lir-kit-pages.php` dari starter.
- Pesan berbahasa Indonesia di proyek lama: `php artisan vendor:publish --tag=lir-kit-lang` (berkas yang sudah ada tidak ditimpa).
- Langganan tetap aktif tanpa perubahan apa pun. Untuk mematikannya di proyek lama: tambahkan `'subscription' => env('LIR_SUBSCRIPTION', true),` di bagian `tenants` pada `config/lir-kit.php` yang sudah diterbitkan, isi `LIR_SUBSCRIPTION=false` di `.env`, lalu salin perubahan `config/nav.ts` dan `routes/lir-kit-pages.php` dari starter.

**Memecah kompatibilitas untuk database yang sudah ada.** Pemasangan baru tidak perlu apa-apa. Database pengembangan paling mudah dibuat ulang dengan `php artisan migrate:fresh`. Bila datanya harus dipertahankan, sebelum `php artisan migrate`:
- Pernah migrate di 0.3.0 sampai 0.25.0: beri tahu Laravel nama barunya, kalau tidak `migrate` gagal dengan "table already exists".
  ```sql
  update migrations set migration = '2026_03_01_000001_create_lir_kit_audit_tables' where migration = '2026_03_01_000001_create_lir_audit_tables';
  ```
- Pernah migrate di 0.17.0 sampai 0.24.0 (belum menjalankan 0.25.0): tambahkan sendiri kolom `proof_path` dan `proof_name` (string, boleh kosong) ke tabel pengajuan perpanjangan.

## [0.25.0] - 2026-12-05: notifikasi, bukti bayar, dan perapian langganan

### Backend
- `LirKit::subscription()` menambah `grace_ends_at`: hari terakhir data perusahaan masih bisa diubah.
- **Notifikasi di dalam aplikasi** (bagian baru `notifications`, menyala bawaan). Tabel baru `lir_notifications`; tabel `notifications` milik aplikasi tidak disentuh. Rute `GET /lir-kit/notifications` dan `POST /lir-kit/notifications/read/{notification?}`.
- Yang diberi tahu: undangan ke akun yang sudah ada, undangan diterima, tingkat diubah atau dikeluarkan dari perusahaan, pengajuan perpanjangan (ke Superadmin), keputusannya (ke pengaju), langganan diubah, hampir habis, masa tenggang, atau berakhir (ke Pemilik dan Admin), kata sandi diatur ulang admin, peran diubah, masuk dari perangkat baru, serta license dan keutuhan log audit (ke Superadmin).
- Notifikasi milik aplikasi: `LirKit::notify($userId, 'Judul', 'Pesan', '/alamat', $params)`.
- Perintah `lir-kit:notify` (dijadwalkan sendiri tiap 07:00) mengirim pengingat langganan dan license serta menghapus notifikasi lama. Config baru `notifications.remind_days` dan `notifications.keep_days`.
- Bukti bayar: migrasi menambah kolom pada tabel pengajuan, berkas disimpan di disk privat (`tenants.proof_disk`, bawaan `local`), dan dibaca lewat `GET /lir-kit/subscription-renewals/{renewal}/proof` oleh Superadmin serta Pemilik dan Admin perusahaan itu.
- `GET /lir-kit/subscription-renewals` menambah `expires_at`, `extends_to`, dan `requester`.
- Rute baru `GET /lir-kit/subscription/history` dan `GET /lir-kit/tenants/{tenant}/renewals` (Superadmin): riwayat pengajuan dengan `search`, `status`, dan `page` (10 per halaman).
- **Username, nomor telepon, dan ULID pengguna menyala secara bawaan**: cukup kolomnya ada di tabel pengguna, tanpa `LIR_LOGIN_USERNAME`, `LIR_USER_PHONE`, atau `LIR_USER_ULID`. Id peran memakai ULID hanya bila id pengguna juga ULID.
- **Profil pengguna lengkap** juga menyala sendiri, bila kolom `status_reason` dan `suspended_until` ada; `LIR_USER_PROFILE` hanya perlu untuk memaksa menyala atau mati.
- **Cek license harian dijadwalkan sendiri** (`lir-kit:license-check`) begitu alamat portal dan kunci publik terisi; matikan dengan `LIR_LICENSE_AUTO_CHECK=false` (config baru `license.auto_check`). Server tetap perlu menjalankan `schedule:run`.

### Frontend
- **Perlu** `npx shadcn@latest add attachment`, lalu `vendor:publish --tag=lir-kit-js --force` (dan pulihkan `adapters.ts`). Tanpa komponen itu build gagal.
- Lonceng notifikasi: komponen baru `shell/notification-bell.tsx` (`NotificationBell`); starter memasangnya di `headerActions`. Ia berhenti bertanya ke server bila layar ditinggal lebih dari 5 menit.
- Tampilan gambar yang diperbesar (`ImageZoom`) hampir selayar, dengan judul dan tombol unduh.
- **Riwayat pengajuan** punya pencarian, filter status, dan pagination.
- Kartu di halaman Langganan bisa dilipat; **Status** dan **Ajukan perpanjangan** terbuka bawaan.
- Halaman satu perusahaan: kartu **Langganan** (Superadmin) menampilkan **Riwayat pengajuan** perusahaan itu.
- Pengaturan **Desain**: warna sendiri bisa dipilih dari kotak warna (komponen baru `color-picker.tsx`), selain diketik. Tanpa dependensi tambahan.
- **Tema siap pakai** tampil dengan pratinjau mini aplikasi, warna, dan nama huruf (komponen baru `theme-card.tsx`), ditambah tiga tema: **Hutan**, **Manis**, dan **Minimal**.
- Tema yang dipilih untuk sebuah **perusahaan** tetap bercentang setelah disimpan (sebelumnya hilang karena pengaturan halaman masuk hanya milik aplikasi).
- Semua tema siap pakai memakai lebar isi **Penuh**.
- Pengaturan Desain: tombol **Reset** mengembalikan pilihan ke desain yang tersimpan; **Kembalikan semua ke bawaan** tetap seperti sebelumnya.
- Halaman License: **Cek sekarang** menampilkan notifikasi gagal bila server license tidak bisa dihubungi, atau license ditolak/dicabut (sebelumnya selalu "Pengecekan selesai").
- Pengalih perusahaan: menunjuk ikon gerigi menyorot seluruh baris beserta nama perusahaannya.
- Isian lama sendiri dan bukti bayar di halaman Langganan berdampingan dua kolom.
- Bila pemilik perusahaan adalah akun tersembunyi (Superadmin), Admin tidak lagi melihat kolom **Pemilik** di daftar Perusahaan, penjelasan tingkat Pemilik, maupun sebutan Pemilik di kartu anggotanya.
- `LicenseBanner` menerima `action` (tombol di ujung peringatan).
- Mengajukan, menyetujui, dan menolak perpanjangan meminta konfirmasi dulu. Menolak wajib disertai **alasan**, yang tampil di riwayat dan notifikasi pengaju.
- Komponen baru `file-upload.tsx` (`FileUpload`, memakai **Attachment shadcn**): seret-lepas, pratinjau, ukuran, dan tombol hapus merah dengan konfirmasi.
- Setelah perpanjangan disetujui, tanggal di daftar Perusahaan dan peringatan langganan langsung ikut berubah (sebelumnya baru berubah setelah halaman dimuat ulang).
- Pengajuan perpanjangan bisa dilampiri **bukti bayar** (JPG, PNG, WEBP, atau PDF, maksimal 5 MB).
- Daftar pengajuan menunggu dan **Riwayat pengajuan** menjadi tabel: tanggal, pengaju, lama, tanggal berlaku lama ke baru, catatan, bukti bayar, status, dan tanggal keputusan.
- Starter: kotak akun demo di halaman masuk menampilkan akun **Admin** dan **Member**, bukan Superadmin. Prop `demo` menerima satu akun (seperti sebelumnya) atau daftar.
- Starter: peringatan masa tenggang menyebut **tanggal** mulai baca-saja, dan Pemilik atau Admin mendapat tombol **Ajukan perpanjangan**.

### Upgrade
- `composer update susantokun/lir-kit` (naikkan ke `^0.25`), `php artisan migrate`, lalu terbitkan ulang JS.
- Proyek yang sudah ada: pasang lonceng di `layouts/app-layout.tsx` Anda (`headerActions={features?.notifications ? <NotificationBell /> : undefined}`), dan pastikan scheduler berjalan agar pengingat terkirim.
- Proyek dengan daftar `features` di config: tambahkan `'notifications' => true` atau `false` (bila tidak ditulis, menyala).
- Proyek yang sudah ada: untuk peringatan yang baru, salin bagian peringatan langganan dari starter `layouts/app-layout.tsx` (opsional).
- **Periksa tabel pengguna Anda**: bila sudah punya kolom `username`, `phone`, atau `ulid` tetapi fiturnya sengaja tidak dipakai, setel `LIR_LOGIN_USERNAME=false`, `LIR_USER_PHONE=false`, atau `LIR_USER_ULID=false`. Config yang pernah Anda terbitkan tetap memakai nilai bawaannya yang lama.
- Bila migrasi `lir-kit-profile` pernah dijalankan tetapi profil lengkap sengaja dimatikan, setel `LIR_USER_PROFILE=false`.
- Hapus baris `Schedule::command('lir-kit:license-check ...')` di `routes/console.php` Anda agar cek license tidak berjalan dua kali.

## [0.24.0] - 2026-12-05: tanda wajib, kalender shadcn, tabel perusahaan

### Backend
- Rute baru `POST /lir-kit/users/{user}/reset-link`: mengirim tautan reset kata sandi bawaan Laravel ke email pengguna. Kata sandi dan sesinya tidak berubah sampai tautan dipakai. Batasnya sama dengan mengatur ulang kata sandi (bukan akun sendiri; Superadmin hanya oleh Superadmin), dicatat di log audit sebagai `kirim_tautan_kata_sandi`. Daftar pengguna menambah `supports_reset_link`.
- `GET /lir-kit/tenants` menambah `owners`, `contact_email`, `logo`, `created_at`, dan `subscription` pada perusahaan yang boleh Anda kelola.
- `calendar` masuk daftar komponen shadcn wajib (`lir-kit:install` memeriksa dan memasangnya).

### Frontend
- **Perlu** `npx shadcn@latest add calendar` (membawa `react-day-picker`), lalu `vendor:publish --tag=lir-kit-js --force` (dan pulihkan `adapters.ts`). Tanpa komponen itu build gagal.
- Isian wajib bertanda **\*** merah di samping labelnya, sebelum ikon bantuan. Berlaku untuk semua `Field` yang berisi kontrol `required` atau `aria-required`, termasuk milik aplikasi Anda (berkas baru `form.css`, diimpor `AppShell` dan `AuthSplitLayout`).
- Pesan error isian lebih kecil dan lebih rapat ke isiannya.
- Semua isian tanggal memakai **Calendar shadcn**: komponen baru `date-picker.tsx` (`DatePicker`, `DateTimePicker`) dan `dates.ts`. `DateRangePicker` memakai kalender yang sama; propsnya tidak berubah.
- Klik gambar unggahan (foto profil, logo, favicon) untuk memperbesarnya (komponen baru `image-zoom.tsx`).
- Daftar Perusahaan menjadi **tabel** dengan pencarian: logo, nama, slug, email kontak, pemilik, jumlah anggota, tingkat Anda, langganan, status, dan tanggal dibuat.
- Menu aksi pengguna: **Kirim email reset kata sandi** (muncul bila aplikasi punya rute `password.reset`).
- Catatan "Data milik perusahaan ini…" di halaman Perusahaan dihapus.
- `SearchSelect` menerima `required`; `OtpCodeInput` menerima `aria-required`.

### Upgrade
- `composer update susantokun/lir-kit` (naikkan ke `^0.24`), pasang `calendar`, lalu terbitkan ulang JS.
- Email reset kata sandi memakai teks bawaan Laravel; terjemahkan lewat `lang/id.json` aplikasi bila perlu.
- Proyek yang sudah ada: tambahkan `aria-required` pada isian di halaman masuk milik proyek agar tanda wajibnya muncul (lihat `pages/auth/*` di starter, opsional). Tampilan undangan yang sudah diterbitkan perlu diterbitkan ulang.

## [0.23.0] - 2026-12-05: data diri lengkap di halaman Profil

### Backend
- Halaman Perusahaan (daftar dan detail) ditolak (403) untuk anggota biasa, juga bila alamatnya diketik langsung. Middleware baru `lir.company-manager`.
- Menonaktifkan perusahaan yang sedang dipakai tidak lagi berakhir di halaman 403 "bukan anggota". Pemilik dan Superadmin dialihkan ke halaman yang sama dari perusahaan lain, sehingga bisa mengaktifkannya kembali. Anggota lain mendapat keterangan bahwa perusahaannya dinonaktifkan.
- Pemilik yang menonaktifkan satu-satunya perusahaan aktifnya tidak bisa mengaktifkannya sendiri; Superadmin yang melakukannya.
- **Nama, deskripsi, logo, dan favicon di aplikasi selalu dari Pengaturan > Situs**, tidak lagi diganti milik perusahaan yang sedang dipakai (termasuk favicon halaman undangan). Data per perusahaan tetap tersimpan; logo perusahaan tetap tampil di halaman undangannya.
- `/lir-kit/username` juga membaca dan menyimpan **tanggal lahir, jenis kelamin, dan biodata** milik sendiri (prop `profile`; `null` bila profil lengkap mati). Status dan alasannya tetap hanya diatur lewat layar Pengguna.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Ketiga isian itu tampil di halaman Profil lewat `<AccountFields />`, tanpa mengubah halaman proyek. Tiap isian muncul bila kolomnya ada, di bawah judul **Data diri**.
- Di halaman detail Perusahaan, kartu data dan kartu Identitas digabung menjadi satu dengan satu tombol Simpan; nama dan slug URL, serta deskripsi singkat dan email kontak, berdampingan.
- Kartu Pemilik & Admin menjelaskan singkat beda Pemilik, Admin, dan Anggota.
- Kartu foto di halaman Profil setinggi isinya, tidak lagi ditarik sepanjang formulir.
- Starter: menu **Perusahaan** hanya tampil bagi Pemilik atau Admin salah satu perusahaan, Superadmin, dan yang boleh membuat perusahaan.

### Upgrade
- `composer update susantokun/lir-kit` (naikkan ke `^0.23`), lalu terbitkan ulang JS.
- **Perubahan perilaku (hanya bila perusahaan dipakai):** perusahaan selain MAIN kembali memakai nama dan logo aplikasi. Kode yang butuh identitas perusahaan membacanya dengan `app(\Lir\Kit\Services\SiteSettings::class)->presentFor($company)`.
- Proyek yang sudah ada: pasang `lir.company-manager` pada rute `settings/companies` di `routes/lir-kit-pages.php` (lihat berkas yang sama di starter). Tanpa itu anggota biasa masih bisa membuka halamannya.
- Proyek yang sudah ada: untuk menyembunyikan menu Perusahaan dari anggota biasa, salin bagian `forCompany` dari starter `layouts/app-layout.tsx` (opsional).

## [0.22.0] - 2026-12-05: tombol pengaturan per perusahaan, daftar jadi list

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Di pemilih perusahaan, tiap perusahaan yang Anda miliki atau kelola (Pemilik, Admin, Superadmin) punya **tombol pengaturan** di samping namanya. Tombol itu membuka halaman perusahaan tersebut sekaligus memakainya.
- Berpindah perusahaan saat berada di halaman detail perusahaan sekarang membuka halaman perusahaan yang dipilih, bukan tetap menampilkan yang lama.
- Daftar di halaman Perusahaan menjadi list satu kolom, satu baris per perusahaan.
- Form **Perusahaan baru** di pemilih perusahaan sekarang punya isian Slug URL, sama dengan Tambah perusahaan (berkas baru `tenants/new-company-fields.tsx`).
- Pilihan di menu dropdown dan daftar pilihan memakai kursor tangan (`css/lir-kit-starter.css`).
- Kartu anggota di halaman detail Perusahaan menjadi **Pemilik & Admin**: hanya mereka yang dimuat, sehingga perusahaan dengan ribuan anggota tetap ringan. Anggota biasa dicari lewat nama atau email untuk diangkat, atau diatur di layar Pengguna (berkas baru `tenants/promote-member.tsx`; `CompanyPanel` menerima `usersPath`).
- `members` pada jawaban halaman perusahaan kini hanya berisi Pemilik dan Admin; jumlah seluruhnya ada di `company.members_count`. `GET /lir-kit/tenants/{tenant}/members` tetap mengirim semua, dan menerima `?search=` (paling banyak 10 anggota biasa).
- `TenantSwitcher` menerima `settingsPath` (bawaan `/settings/companies`; `null` untuk menyembunyikan tombolnya).

### Upgrade
- `composer update susantokun/lir-kit` (naikkan ke `^0.22`), lalu terbitkan ulang JS.
- Proyek yang sudah ada: salin aturan kursor dari `vendor/susantokun/lir-kit/stubs/starter/css/lir-kit-starter.css` ke `resources/css/lir-kit-starter.css` (opsional).

## [0.21.1] - 2026-12-05: "Slug URL", bukan "Alamat"

### Backend
- Pesan validasi slug perusahaan menyebut "slug", agar tidak terbaca sebagai alamat kantor.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).
- Isian "Alamat (slug)" menjadi **Slug URL**, di halaman detail Perusahaan dan di Tambah perusahaan.
- Tombol **Hapus perusahaan** pindah ke kanan atas halaman, sejajar judul.
- Keterangan di Tambah perusahaan tidak lagi menyebut slug tidak bisa diubah setelah dibuat.

### Upgrade
- `composer update susantokun/lir-kit`, lalu terbitkan ulang JS.

## [0.21.0] - 2026-12-05: identitas pindah ke halaman Perusahaan

### Backend
- Logo, favicon, deskripsi singkat, dan email kontak perusahaan diatur di **halaman detail Perusahaan**, oleh Pemilik atau Admin-nya. Rute baru `POST /lir-kit/tenants/{tenant}/identity`.
- Nama perusahaan menjadi satu-satunya nama: "nama situs" per perusahaan yang disimpan di 0.20 tidak dipakai lagi. Gambar dan isian lainnya tetap.
- **Pengaturan > Situs** kembali hanya milik aplikasi: rute `/lir-kit/site` untuk Superadmin saja.
- Alamat (slug) perusahaan bisa diubah di halaman detailnya oleh Pemilik atau Superadmin. Tautan dengan alamat lama tidak berlaku lagi. Alamat MAIN tetap.
- Pemasangan baru (`lir-kit:install --fresh`) memakai nama `LIR-KIT` dan zona waktu `Asia/Jakarta` (`APP_TIMEZONE`). Nama atau zona waktu yang sudah Anda pilih tidak diubah, dan proyek yang sudah ada tidak tersentuh.
- Halaman tautan undangan memakai bingkai yang sama dengan halaman masuk (tata letak dan latar dari Pengaturan > Desain), menampilkan tingkat dan batas berlaku undangan, serta email kontak situs bila diisi.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`): berkas baru `tenants/company-identity.tsx` dan `multipart.ts`.
- Kartu di halaman detail Perusahaan (data, Identitas, Langganan, Anggota) bisa dilipat dan tertutup sejak awal.
- Starter: menu **Perusahaan** pindah dari Akun ke Pengaturan; alamat halamannya tetap.
- Starter: menu Situs hanya untuk Superadmin (`config/nav.ts`, `layouts/app-layout.tsx`).

### Upgrade
- `composer update susantokun/lir-kit` (naikkan ke `^0.21`), terbitkan ulang JS, lalu `php artisan view:clear`.
- Di proyek yang sudah ada, pindahkan baris `/settings/companies` di `config/nav.ts` dari folder Akun ke folder Pengaturan (opsional).
- Di proyek yang sudah ada, pindahkan `'/settings/site'` ke `PLATFORM_PAGES` di `config/nav.ts` dan keluarkan dari `APP_IN_MAIN` di `layouts/app-layout.tsx`. Tanpa itu menu Situs masih tampil untuk Admin perusahaan tetapi ditolak.

## [0.20.1] - 2026-12-05

### Backend
- Saat menambah perusahaan, alamatnya (slug) bisa diisi sendiri; kosong berarti mengikuti nama. `POST /lir-kit/tenants` menerima `slug` (opsional).
- **Perbaikan:** setelah masuk dari tautan undangan, halaman undangan muncul di kotak melayang di atas halaman login dan terasa macet. Kini dimuat sebagai halaman penuh.
- Halaman tautan undangan perusahaan dirapikan: logo dan nama aplikasi, logo atau inisial perusahaan, warna utama perusahaan, dan isian yang lebih jelas. Bila view `lir-kit::invitation` pernah Anda timpa, punya Anda tetap dipakai.

### Frontend
- Isian **Alamat (slug)** di form Tambah perusahaan.
- Halaman detail Perusahaan jadi dua kolom di layar lebar: nama dan langganan di kiri, anggota dan undangan di kanan.
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`).

### Upgrade
- `composer update susantokun/lir-kit`, lalu terbitkan ulang JS. Bila view di-cache, jalankan `php artisan view:clear`.

## [0.20.0] - 2026-12-05: identitas per perusahaan

### Backend
- Dengan perusahaan menyala dan terpisah, **Situs** (nama, deskripsi, email kontak, logo, favicon) dan **Desain** (warna, huruf, tata letak) kini milik tiap perusahaan, diatur Pemilik atau Admin-nya. Sebelum diisi: nama perusahaan, tanpa logo, favicon dan desain mengikuti aplikasi.
- Identitas aplikasi (diatur Superadmin dari perusahaan MAIN) tetap dipakai halaman masuk. Tata letak halaman masuk hanya milik aplikasi.
- Email undangan perusahaan memakai warna perusahaan pengundang.
- Form email perusahaan tidak lagi terisi alamat dan nama pengirim aplikasi: nama pengirimnya nama perusahaan, alamatnya kosong sampai diisi.
- **Preferensi pengguna** bertambah: tema terang atau gelap, menu samping terbuka atau tertutup, dan perusahaan yang terakhir dibuka, selain bahasa. Rute baru `PUT /lir-kit/preferences`. Proyek yang sudah berjalan: `php artisan vendor:publish --tag=lir-kit-preferences && php artisan migrate` (tanpa itu pilihan hanya tersimpan di peramban, seperti sebelumnya).
- Aplikasi baru dari `--fresh`: `php artisan db:seed` mengisi data demo yang sama di database apa pun (hanya saat `APP_ENV=local`).
- Perusahaan baru langsung punya perannya sendiri, tidak menunggu dibuka dulu.
- Menghapus perusahaan ikut menghapus identitasnya beserta berkas gambarnya.
- Aplikasi baru dari `lir-kit:install --fresh` kini membuat seluruh tabel `users` di migrasi awalnya (`0001_01_01_000000_create_users_table.php`); kolom foto langsung bernama `avatar`. Tag publish `lir-kit-ulid` dan `lir-kit-profile` tidak berubah.
- **Migrasi kit diringkas:** kolom tambahan (ULID peran, alamat dan langganan perusahaan, perusahaan pada log audit) kini ada di migrasi pembuat tabelnya. Empat berkas tambahan dihapus.
- **Fitur Jabatan dihapus:** tombol dan isian Jabatan di layar Pengguna, rute `/lir-kit/positions`, model `Position`, config `tables.positions`, dan kolom `position_id`. Di proyek yang sudah berjalan, tabel dan kolomnya tetap ada beserta isinya, hanya tidak dipakai lagi.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`): layar Situs, Desain, Email, dan Pengguna, serta penyimpanan tema dan menu samping (`preferences.ts`, `hooks/use-sidebar-choice.ts`). Tidak ada komponen shadcn baru.
- Starter: menu Situs dan Desain tampil untuk Admin perusahaan (`config/nav.ts`, `layouts/app-layout.tsx`), menu samping memakai deskripsi singkat dan favicon kembali saat pindah perusahaan, dan judul tab mengikuti nama situs (`app.tsx` aplikasi baru).

### Upgrade
- **Wajib dulu, sebelum ke 0.20:** proyek yang sudah berjalan harus berada di `0.19.1` dan sudah `php artisan migrate`. Dari versi yang lebih lama langsung ke 0.20, kolom tambahan tidak akan pernah dibuat: `composer require susantokun/lir-kit:^0.19`, `php artisan migrate`, baru naikkan.
- Lalu `composer update susantokun/lir-kit` (naikkan ke `^0.20`), terbitkan ulang JS. Satu-satunya migrasi tambahan adalah preferensi (opsional, lihat Backend).
- Hapus `resources/js/lir-kit/access/positions-drawer.tsx`: `vendor:publish` tidak menghapus berkas lama.
- Salin `layouts/app-layout.tsx`, `config/nav.ts`, dan halaman `settings/site` serta `settings/design` dari starter. Agar judul tab mengikuti, ubah `title` di `app.tsx` seperti `stubs/fresh/resources/js/app.tsx`.
- **Perubahan perilaku (hanya bila perusahaan dipakai):** perusahaan selain MAIN tidak lagi memakai nama dan logo aplikasi; isi identitasnya di Pengaturan > Situs. Pemilik dan Admin perusahaan otomatis memegang ability desain di perusahaannya.

## [0.19.1] - 2026-12-05

### Backend
- **Perbaikan:** perusahaan yang langganannya sudah berakhir (lewat masa tenggang) masih bisa diubah lewat rute `/lir-kit/...`. Kini pengguna, peran, jabatan, menu, email pengirim, nama perusahaan, anggota, dan undangannya hanya bisa dibaca (403), dan undangannya tidak bisa diterima. Mengeluarkan atau menghapus orang, membatalkan undangan, dan mengajukan perpanjangan tetap bisa. Superadmin tidak dibatasi.
- Middleware baru `lir.company-writable`, bisa dipakai di rute aplikasi sendiri yang mengubah data perusahaan.

### Frontend
- Tidak berubah.

### Upgrade
- `composer update susantokun/lir-kit`. Bila rute di-cache, jalankan ulang `php artisan route:cache`.

## [0.19.0] - 2026-12-05: semuanya per perusahaan

### Backend
- Dengan perusahaan menyala, **pengguna, peran dan hak akses, jabatan, menu, server email pengirim, dan log audit dipisah per perusahaan** (`tenants.isolate`, bawaan `true`). Peta lengkapnya di README bagian 4e.
- Pemilik dan Admin perusahaan otomatis mengelola perusahaannya sendiri. Pengaturan untuk seluruh aplikasi (metode masuk, sesi, SSO, situs, desain, license, kesiapan sistem, verifikasi audit) hanya untuk Superadmin, lewat middleware baru `lir.platform`.
- Layar Pengguna hanya menampilkan anggota perusahaan; email yang sudah punya akun dikirimi undangan; akun yang dipakai bersama hanya bisa diatur perannya dan "hapus" mengeluarkannya.
- `lir-kit:grant` punya opsi `--company`; peran selain `superadmin` tanpa opsi itu masuk ke MAIN.
- **Perbaikan keamanan:** tautan undangan perusahaan tidak lagi disalin ke alamat CC.
- Migrasi baru: `tenant_id` pada tabel jabatan (kode jabatan unik per perusahaan) dan pada log audit. Catatan audit lama tetap lolos verifikasi.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`): layar Pengguna (undangan, akun bersama, keluarkan dari perusahaan), Log Audit (tombol verifikasi hanya untuk Superadmin), dan tipe `SharedTenancy.platform`. Tidak ada komponen shadcn baru.
- Starter: halaman Akses dan Pengaturan beralamat `/{perusahaan}/...` (`routes/lir-kit-pages.php`), menu menyembunyikan halaman seluruh aplikasi dari yang bukan Superadmin (`layouts/app-layout.tsx`, `config/nav.ts`), dan halaman Email.

### Upgrade
- `composer update susantokun/lir-kit` (naikkan ke `^0.19`), `php artisan migrate`, terbitkan ulang JS. Tanpa perusahaan (`LIR_TENANTS` mati) tidak ada perubahan.
- **Memecah kompatibilitas (hanya bila perusahaan dipakai).** `LIR_TENANTS_ISOLATE=false` mengembalikan perilaku 0.18.
  - Pastikan `LIR_REGISTER_GATE=true`.
  - Peran, jabatan, dan menu yang sudah ada menjadi milik MAIN; perusahaan lain mendapat salinan perannya (tanpa pemegang). Beri peran kepada anggota di perusahaan masing-masing.
  - Pemegang `lir-kit.manage` yang bukan Superadmin tidak lagi membuka pengaturan seluruh aplikasi atau mengelola semua perusahaan. Beri Superadmin dengan `php artisan lir-kit:grant email`.
  - Halaman aplikasi yang menyangkut seluruh aplikasi dan dijaga `lir-kit.manage` kini terbuka untuk Admin perusahaan: tambahkan `lir.platform`.
  - Salin `routes/lir-kit-pages.php`, `layouts/app-layout.tsx`, `config/nav.ts`, dan `pages/settings/mail.tsx` dari starter.
  - Catatan audit sebelum upgrade hanya terlihat oleh Superadmin.

## [0.18.0] - 2026-12-04: perusahaan seperti Teams, langganan, dan profil lengkap

### Backend
- **Perusahaan** dirombak: perusahaan utama MAIN (slug `main`) yang otomatis diisi akun tanpa perusahaan; hanya Superadmin membuat dan menghapus; anggota baru lewat **undangan email** yang kedaluwarsa dan harus diterima; tiap perusahaan punya slug dan halaman beralamat `/{perusahaan}/...` lewat middleware `lir.tenant`.
- **Langganan per perusahaan:** paket, tanggal berakhir, batas user, masa tenggang lalu baca-saja, pengajuan perpanjangan dan persetujuannya. `LirKit::subscription()`, `companySlug()`, `companyAllows()`; license membaca `max_companies`.
- **Profil pengguna lengkap** (mati secara bawaan, `LIR_USER_PROFILE=true`, tag publish `lir-kit-profile`): foto, tanggal lahir, jenis kelamin, jabatan, biodata, status beserta alasan dan batas penangguhan, kata sandi, email terverifikasi.
- Migrasi baru: tabel jabatan; slug dan kolom langganan pada perusahaan; tabel undangan dan perpanjangan.
- Config baru: `profile.*`, `tenants.join_main`, `tenants.invite_days`, `tenants.grace_days`, `tenants.packages`, dan nama tabel `positions`, `tenants`, `tenant_user`, `tenant_invitations`, `subscription_renewals`.
- `lir-kit:install --fresh`: nama tabel kit **tanpa awalan `lir_`**, profil lengkap aktif, dashboard di `/{perusahaan}/dashboard`, akun contoh masuk MAIN.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`): layar Pengguna, drawer Jabatan, pengalih perusahaan, daftar dan halaman perusahaan, halaman Langganan. `FormDrawer` punya prop `wide`. Tidak ada komponen shadcn baru.
- Starter: halaman `settings/company` dan `settings/subscription`, menu Langganan, `COMPANY_PAGES` di `config/nav.ts`, dan strip langganan di `layouts/app-layout.tsx`.

### Upgrade
- `composer update susantokun/lir-kit`, `php artisan migrate`, lalu terbitkan ulang JS. Aplikasi yang sudah terpasang tetap memakai nama tabel `lir_*`.
- **Memecah kompatibilitas (hanya bila perusahaan dipakai):**
  - `POST /lir-kit/tenants/{id}/members` dihapus; pakai undangan (`POST /lir-kit/tenants/{id}/invitations`).
  - Membuat dan menghapus perusahaan hanya untuk Superadmin; `lir-kit.manage` saja tidak cukup.
  - Akun tanpa perusahaan otomatis masuk MAIN (`tenants.join_main = false` untuk mematikan).
  - `PUT /lir-kit/tenants/{id}` menjawab detail perusahaan, bukan daftar.
  - Halaman `settings/companies` lama memakai komponen yang berubah: salin halaman, rute, menu, dan layout baru dari starter (README bagian 4e).
- Memakai profil lengkap: README, "Profil lengkap pengguna".

## [0.17.0] - 2026-12-04: ULID dan perusahaan (multi-tenant)

### Backend
- **Perusahaan / SaaS** (mati secara bawaan, `LIR_TENANTS=true`): tabel `lir_tenants` dan `lir_tenant_user`, rute `/lir-kit/tenants`, anggota bertingkat Pemilik, Admin, Anggota, pemilih perusahaan, trait `Lir\Kit\Concerns\BelongsToTenant` untuk memisahkan data aplikasi per perusahaan, middleware `lir.tenant`, ability `lir-kit.tenant.admin` dan `lir-kit.tenant.owner`, serta `LirKit::tenancy()`, `tenantId()`, dan `actingAsTenant()`. Config baru `tenants.enabled` dan `tenants.allow_create`.
- **ULID** (mati secara bawaan, `LIR_USER_ULID=true`): layar Pengguna dan Peran, riwayat masuk, dan log audit mengirim ULID sebagai `id`, dan rute `/lir-kit/users/...` serta `/lir-kit/roles/...` dibaca sebagai ULID. Id angka ditolak (404). Relasi di database tetap memakai id angka.
- Config baru `ulid.enabled` dan `ulid.column`, trait `Lir\Kit\Concerns\HasLirUlid`, `LirKit::userId()`, dan tag publish `lir-kit-ulid`.
- Migrasi kit baru: kolom `ulid` di `lir_roles` (peran lama ikut diisi) dan dua tabel perusahaan.
- `lir-kit:install --fresh`: ULID dan perusahaan langsung aktif; kolom foto bernama `avatar`; urutan kolom `users` dirapikan dengan `created_at` dan `updated_at` paling akhir (urutan hanya di MySQL/MariaDB); data demo mendapat "Perusahaan Contoh".
- Ekspor CSV log audit tetap berisi id angka, sama seperti yang di-hash.

### Frontend
- **Perlu** `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`) untuk layar Perusahaan dan pemilih perusahaan: `tenants/tenants-panel.tsx`, `shell/tenant-switcher.tsx`, `BrandHeader` kini diekspor dari `shell/app-sidebar.tsx`, dan tipe id peran menerima teks.
- Starter: halaman `settings/companies`, menu Akun > Perusahaan, dan pemilih perusahaan di `layouts/app-layout.tsx`. Tidak ada komponen shadcn baru.

### Upgrade
- `composer update susantokun/lir-kit` lalu `php artisan migrate`. Tanpa menyalakan apa pun, aplikasi yang sudah terpasang tidak berubah.
- Memakai ULID: README bagian 4c, "ULID pengguna".
- Memakai perusahaan: README bagian 4e.
- Aplikasi yang sudah terpasang tetap memakai kolom `avatar_path` miliknya; tidak perlu diganti.

## [0.16.3] - 2026-12-04: akun contoh memakai example.com

### Backend
- `lir-kit:install --fresh`: akun contoh kini `superadmin@example.com` (SuperAdmin), `admin@example.com` (Administrator, peran Admin), `member@example.com` (Member, peran Anggota), dan `nonaktif@example.com`. Username mengikuti bagian sebelum `@`; kata sandi tidak berubah. Menggantikan `demo@` dan `*@lir-kit.test`.

### Upgrade
- Aplikasi yang sudah terpasang tidak berubah. Untuk memakai akun baru: hapus akun contoh lama (`@lir-kit.test`), salin `stubs/fresh/database/seeders/DemoSeeder.php` dari paket ke `database/seeders/`, lalu `php artisan db:seed --class=DemoSeeder`.

## [0.16.2] - 2026-12-04: pengguna contoh pada install baru

### Backend
- `lir-kit:install --fresh`: data demo kini juga membuat pengguna contoh seperti playground: `ani@lir-kit.test` (Admin), `budi@lir-kit.test` dan `citra@lir-kit.test` (Anggota), serta `nonaktif@lir-kit.test`, dengan kata sandi sama seperti akun demo. Hanya saat `APP_ENV=local`.

### Upgrade
- Aplikasi yang sudah terpasang tidak berubah. Bila ingin pengguna contoh itu, salin `stubs/fresh/database/seeders/DemoSeeder.php` dari paket ke `database/seeders/`, lalu `php artisan db:seed --class=DemoSeeder`.
- Sebelum aplikasi dipakai sungguhan, hapus **semua** akun `@lir-kit.test`.

## [0.16.1] - 2026-12-04: peran awal dan bahasa pada install baru

### Backend
- `lir-kit:install --fresh`: selain Superadmin, data demo kini membuat peran **Admin** (kelola pengaturan dan pengguna) dan **Anggota** (tanpa hak), seperti playground. Hanya saat `APP_ENV=local` dan tanpa `--no-demo`.
- Perbaikan `--fresh`: langkah lanjutan masih membaca `APP_LOCALE=en` dari `.env` lama, sehingga teks yang disimpan saat pemasangan (mis. keterangan peran Superadmin) berbahasa Inggris.

### Upgrade
- Tidak ada langkah khusus; aplikasi yang sudah terpasang tidak berubah. Peran dan keterangannya bisa diatur di Akses > Peran & Hak Akses.

## [0.16.0] - 2026-12-04: kesiapan sistem, atur ulang sandi, Superadmin tersembunyi

### Backend
- **Berubah:** `hide_superadmin` kini aktif secara bawaan. Yang bukan Superadmin tidak lagi melihat akun Superadmin, perannya, dan jejaknya di log audit.
- Bagian baru `health` (aktif secara bawaan): `GET /lir-kit/health` dan `php artisan lir-kit:doctor` memeriksa kesiapan server. Kit menjadwalkan satu detak tiap menit (`lir-kit-heartbeat`) dan mencatat detak worker antrean di cache. Config baru `health_ability` (bawaan `null` = sama dengan `ability`).
- Pengguna: `POST /lir-kit/users/{user}/reset-password` menetapkan kata sandi baru dan mengakhiri sesi orang itu; tambah pengguna menerima `email_verified`.
- `lir-kit:install --fresh`: semua kolom tambahan tabel `users` (termasuk dua langkah Fortify) kini dalam satu migrasi, dan bawaan masuk dengan username, nomor telepon, serta "kata sandi atau kode email" juga ditulis ke `config/lir-kit.php`. Aplikasi yang sudah terpasang tidak berubah.
- Config baru `design_ability` (bawaan `null` = sama dengan `ability`). Bila diisi `lir-kit.design`, Pengaturan > Desain hanya untuk Superadmin dan peran yang diberi hak **Mengatur desain**. `lir-kit:install --fresh` (dengan bagian `access`) sudah mengisinya.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. `ProfileCard` dan `FormCard` mengisi penuh tinggi baris bila direntangkan (isi profil di tengah, tombol formulir tetap di bawah).
- Pengguna: pilihan **Email langsung terverifikasi** saat menambah, dan menu **Atur ulang kata sandi**.
- Komponen baru `system-health-card.tsx` dan halaman starter **Pengaturan > Sistem > Integrasi** (`pages/settings/integrations.tsx`).
- Starter: menu **Desain** pindah ke Pengaturan > Sistem (alamatnya tetap `/settings/design`) dan meminta `lir-kit.design`; kartu profil dan informasi akun kini sama tinggi.

### Tooling
- Panduan Laravel Boost kini menyuruh memakai `HelpLabel` untuk bantuan pada isian, bukan teks di bawah input.

### Upgrade
- `composer update susantokun/lir-kit`, publish ulang komponen, pulihkan `adapters.ts`, lalu `php artisan boost:update`.
- Ingin Superadmin tetap terlihat semua orang: setel `LIR_HIDE_SUPERADMIN=false`. Config yang sudah diterbitkan memuat bawaan lama (`false`); untuk menyembunyikan, setel `LIR_HIDE_SUPERADMIN=true`.
- Desain khusus Superadmin di proyek lama: tambahkan `'design_ability' => 'lir-kit.design'` di `config/lir-kit.php` (butuh `register_gate`, atau definisikan Gate-nya sendiri).
- Halaman Integrasi di proyek lama: `vendor:publish --tag=lir-kit-starter` hanya menyalin berkas yang belum ada (`pages/settings/integrations.tsx`); tambahkan sendiri `Features::HEALTH => ['settings/integrations' => 'settings/integrations']` di `routes/lir-kit-pages.php`, dan di `config/nav.ts` baris Integrasi dengan `REQUIRES` `lir-kit.health` serta `FEATURE` `health`. Untuk Superadmin saja: `'health_ability' => 'lir-kit.health'`. Tidak ingin bagian ini: `'health' => false` di `features`.
- Halaman starter sudah menjadi milik proyek, ubah sendiri bila mau: di `config/nav.ts` pindahkan baris Desain ke folder Sistem dan ganti haknya di `REQUIRES` menjadi `lir-kit.design`; di `pages/settings/profile.tsx` hapus `items-start` pada grid dan tambahkan `*:h-full` pada pembungkus `AccountInfoCard`.

## [0.15.0] - 2026-12-04: ikon submenu dan ikon bantuan di input

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Menu samping kini menampilkan ikon di semua tingkat (submenu, folder, dan menu pop-up saat sidebar diciutkan), sama seperti pratinjau di editor menu. Sebelumnya ikon submenu yang dipilih di editor tidak pernah tampil.
- Teks bantuan di bawah input kini disembunyikan di balik ikon bantuan di sebelah label, tampil sebagai tooltip saat diklik (komponen baru `help-label.tsx`, `HelpLabel`). Halaman atur ulang dan lupa kata sandi di starter ikut berubah untuk proyek baru; proyek lama tidak berubah di bagian itu.

### Upgrade
- `composer update susantokun/lir-kit`, publish ulang komponen, lalu pulihkan `adapters.ts`.

## [0.14.0] - 2026-12-04: grafik dan panduan tampilan untuk Claude Code

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `charts.tsx` (`BarChart`, `DonutChart`, `HorizontalBars`, `Legend`, `CHART_COLORS`) dan `summary-card.tsx` (`SummaryCard`), sebelumnya hanya ada di playground. Tanpa pustaka tambahan; warna grafik dari `--chart-1` sampai `--chart-5`.

### Tooling
- Panduan Laravel Boost (`resources/boost/guidelines`): bingkai halaman, posisi, daftar, formulir, dan dashboard mengikuti kit.

### Upgrade
- `composer update susantokun/lir-kit`, publish ulang komponen, lalu pulihkan `adapters.ts`.
- Untuk panduannya: `php artisan boost:install` dan pilih `susantokun/lir-kit` (bila belum ditawarkan, tambahkan ke `packages` di `boost.json` lalu `php artisan boost:update`).

## [0.13.2] - 2026-12-04: menu Pengguna dan Peran di proyek baru

### Backend
- `lir-kit:install --fresh` mengisi `users_ability` dan `roles_ability`. Sebelumnya menu **Pengguna** dan **Peran & Hak Akses** tidak tampil di proyek baru, juga untuk Superadmin.

### Upgrade
- Proyek yang sudah dibuat dengan `--fresh`: di `config/lir-kit.php` setel `'users_ability' => 'lir-kit.users'` dan `'roles_ability' => 'lir-kit.roles'`.

## [0.13.1] - 2026-12-04: tes gagal setelah memilih Pest

### Backend
- `lir-kit:install --fresh` mengganti `tests/Feature/ExampleTest.php` alih-alih menghapusnya. Sebelumnya, bila Pest dipilih saat `laravel new`, Pest menambahkan contoh tes sendiri yang mengharapkan `/` menjawab 200, padahal `/` mengalihkan ke dashboard.

### Upgrade
- Tidak ada. Proyek yang sudah dibuat: ubah tes itu menjadi `$this->get('/')->assertRedirect('/dashboard')`, atau hapus.

## [0.13.0] - 2026-12-04: --fresh mengikuti playground

### Backend
- `lir-kit:install --fresh` kini menghasilkan aplikasi seperti playground: semua bagian dipasang, metode masuk "kata sandi atau kode email", username dan nomor telepon, kolom `status` dan foto profil, dan pendaftaran umum **tertutup**.
- Akun demo `demo@lir-kit.test` / `password` (Superadmin) dibuat hanya saat `APP_ENV=local` dan ditampilkan di halaman masuk hanya di lokal. Opsi `--no-demo` melewatinya.
- `--fresh` diam selama installer Laravel masih membuat proyek, sehingga bisa dipakai kerangka `laravel new --using`.

### Frontend
- Hanya proyek baru dari `--fresh`: huruf Geist (paket `@fontsource-variable/geist`). Komponen kit tidak berubah.

### Upgrade
- Tidak ada untuk proyek yang sudah berjalan. Proyek yang dibuat dengan `--fresh` 0.12 tidak diubah otomatis.

## [0.12.0] - 2026-12-03: proyek baru dari nol

### Backend
- `lir-kit:install --fresh`: menyiapkan aplikasi Laravel 12/13 **tanpa starter kit** menjadi Inertia + React + shadcn Base UI + Fortify + kit, tanpa Radix dan tanpa passkeys. Menolak aplikasi yang sudah punya pekerjaan sendiri (panduan penerapan bagian D). Opsi `--no-steps` menyembunyikan daftar langkah manual.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force` bila aplikasi memakai Fortify tanpa controller sendiri: pesan error di kartu **Profil** dan **Ganti kata sandi** sebelumnya tidak tampil, karena Fortify menaruhnya di error bag bernama.
- Starter halaman masuk: prop `canRegister` menampilkan tautan Daftar. Tanpa prop itu tampilannya sama seperti sebelumnya.
- Terjemahan baru di `lang.en.json`.

### Upgrade
- `composer require susantokun/lir-kit:^0.12`.
- Proyek yang sudah berjalan tidak perlu melakukan apa-apa selain publish ulang komponen bila ingin perbaikan di atas. Jangan menjalankan `--fresh` padanya.

## [0.11.0] - 2026-12-01: halaman konfirmasi kata sandi

### Backend
- `lir-kit:install --starter` ikut menyalin halaman konfirmasi kata sandi.

### Frontend
- Starter punya `pages/auth/confirm-password.tsx`: teks Indonesia dan Inggris, tombol **Kembali ke dashboard**, dan **Lupa kata sandi?** yang keluar dari akun lalu membuka halaman atur ulang (halaman itu hanya untuk yang belum masuk).
- Terjemahan baru di `lang.en.json`: perlu `vendor:publish --tag=lir-kit-js --force` bila memakai bahasa Inggris.

### Upgrade
- `composer require susantokun/lir-kit:^0.11`.
- Proyek yang sudah punya `resources/js/pages/auth/confirm-password.tsx` (mis. dari starter kit Laravel) tidak berubah sendiri. Salin dari `vendor/susantokun/lir-kit/stubs/starter/js/pages/auth/confirm-password.tsx`.
  Halaman ini memakai alamat Fortify `POST /user/confirm-password` dan `/logout`, dan tombol kembalinya menuju `/dashboard`; sesuaikan bila alamat aplikasi Anda berbeda.

## [0.10.1] - 2026-12-01: menu saat bagian access mati

### Backend
- `LirKit::permissions()`: saat bagian `access` dimatikan, kini mengembalikan izin yang diloloskan Gate aplikasi (sebelumnya mengikuti tabel peran kit, yang biasanya kosong, sehingga menu pengaturan hilang). Saat `access` aktif tidak berubah.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force` bila ingin: kartu SSO dan Keamanan sesi tidak lagi memanggil server saat bagiannya dimatikan (dibaca dari prop `features`). Tampilannya sama.
- Starter `layouts/app-layout.tsx`: daftar izin menu kini dibaca dari prop `menuPermissions`. Nama lama `permissions` masih dibaca bila berupa daftar. Halaman yang punya prop `permissions` sendiri (halaman tim starter Laravel) tidak lagi membuat halaman putih.

### Tooling
- Panduan penerapan: bagian C untuk starter Laravel dengan teams, catatan shadcn yang memakai pnpm, dan cara sementara bila Composer belum melihat versi terbaru.

### Upgrade
- `composer update susantokun/lir-kit`.
- Berkas starter milik proyek tidak ikut diperbarui. Disarankan: bagikan `menuPermissions` di `share()`, lalu salin perubahan `app-layout.tsx` dari starter. Lakukan keduanya sekaligus; bila hanya nama prop yang diganti, menu tidak lagi disaring menurut izin.
- Bila `access` dimatikan dan Anda mengisi daftar izin sendiri di `share()`, cara itu tetap berjalan.

## [0.10.0] - 2026-12-01: komponen siap pakai ulang, editor menu, dan penanda pratinjau

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `preview.tsx` (`PreviewCard`, `PreviewBadge`, `PREVIEW_TONE`).
- Editor menu dirancang ulang: ringkasan dan tombol di atas, bagian yang lebih padat (isi terlihat walau ditutup), alamat tiap menu, label Tersembunyi, serta pratinjau menu samping yang langsung mengikuti perubahan.
- Semua pratinjau kini memakai satu warna khusus dengan garis putus-putus dan label **Pratinjau**: kartu pratinjau di Pengaturan Situs, gambar yang dipilih tetapi belum disimpan, dan bilah simpan Desain saat halaman menampilkan desain yang belum disimpan.
- **Komponen baru yang bisa dipakai di layar aplikasi sendiri:** `account/profile-card`, `account/account-info-card`, `account/password-card`, `account/two-factor-card`, `stat-card`, `empty-state`, `tones` (README 7b).
  Halaman Profil dan Keamanan di starter kini hanya menyusun komponen tersebut, jadi perbaikan berikutnya ikut lewat update.
- Daftar pengguna: email kini teks biasa, bukan tautan.
- Daftar pengguna: **Kirim ulang undangan** dan **Aktifkan kembali** kini meminta konfirmasi dulu.
- Template email kode masuk: daftar isian (`{kode}`, `{nama}`, dan lainnya) tidak lagi berantakan di dalam tooltip. Kini tampil di bawah isi email sebagai tombol, lengkap dengan artinya; klik untuk menyisipkannya di posisi kursor.

### Upgrade
- `composer require susantokun/lir-kit:^0.10`, lalu `vendor:publish --tag=lir-kit-js --force` dan pulihkan `adapters.ts`.
- Halaman Profil dan Keamanan milik proyek tetap berjalan tanpa diubah. Agar ikut diperbarui di masa depan, ganti isinya dengan versi starter (salin dari `vendor/susantokun/lir-kit/stubs/starter`).

## [0.9.0] - 2026-12-01: daftar pengguna, telepon, CC email, dan URL bahasa Inggris

### Backend
- Layar Pengguna: filter `?status=active|inactive`, serta `last_login_at` dan `online` per pengguna (dari bagian `sessions`; `supports_activity` bernilai `false` bila mati).
- Username bawaan dari email untuk pengguna baru tanpa username; perintah baru `lir-kit:usernames` mengisi akun lama. Daftar pengguna menawarkan `suggested_username`.
- Nomor telepon (opsional, mati secara bawaan): config `phone.*` (`LIR_USER_PHONE`), publish tag `lir-kit-phone`, opsi `lir-kit:install --phone`. Tag `lir-kit-username` kini hanya menerbitkan migrasi username.
- `GET/PUT /lir-kit/username` juga membaca dan mengubah nomor telepon sendiri (`phone_enabled`, `phone`).
- CC email di Pengaturan > Email (field baru `cc` pada kunci `mail`, tanpa migrasi). Email kode masuk, undangan, atur ulang kata sandi, dan verifikasi email tidak pernah di-CC; tambahan lewat config `mail_cc_except`.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `save-bar.tsx` dan `account-fields.tsx`.
- Layar Pengguna dirancang ulang: kolom kontak dan terakhir masuk, penanda online, kartu ringkasan yang bisa diklik, filter status, dan footer tabel. Formulirnya dua kolom.
- Riwayat login dirancang ulang: ringkasan, tampilan kosong, dan ikon perangkat.
- Pengaturan Situs dirancang ulang: dua kolom dengan pratinjau tab peramban, menu samping, dan halaman masuk.
- Bilah simpan Desain, Menu, dan Situs memakai `SaveBar`: tombol di kanan. Tombol di `FormCard` juga pindah ke kanan.
- `ImagePicker` punya pilihan `stacked`.
- Starter: halaman Profil baru (satu formulir). **Alamat halaman kini bahasa Inggris**: `/access/users`, `/access/roles`, `/access/audit`.

### Upgrade
- `composer require susantokun/lir-kit:^0.9`, `php artisan migrate`, lalu `vendor:publish --tag=lir-kit-js --force` dan pulihkan `adapters.ts`.
- Proyek yang sudah memakai starter **tidak berubah**: rute dan menunya milik proyek. Bila ingin ikut alamat baru, ubah `routes/lir-kit-pages.php` dan `config/nav.ts` bersamaan
  (`/akses/pengguna` ke `/access/users`, `/akses/peran` ke `/access/roles`, `/akses/audit` ke `/access/audit`, dan `/laporan` bawaan contoh ke `/reports`), perbarui tautan sendiri atau tambahkan `Route::redirect`.
  Pengaturan di editor menu tersimpan berdasarkan alamat, jadi atur ulang entri yang alamatnya berubah.
- Username sudah menyala: jalankan `php artisan lir-kit:usernames` sekali.

## [0.8.0] - 2026-11-30: riwayat login, satu sesi per akun, username, dan Superadmin tersembunyi

Versi 0.4.1 sampai 0.7.0 di bawah tidak diberi tag sendiri: semuanya terbit bersama rilis ini. Dari 0.4.0, baca bagian **Upgrade** tiap versi tersebut.

### Backend
- Baru: bagian `sessions`. Mencatat sesi aktif dan riwayat login (berhasil, gagal, keluar, sesi diakhiri). Rute `GET /lir-kit/login-history`, `GET /lir-kit/users/{user}/login-history` (ability pengguna), `GET/PUT /lir-kit/session-policy` (ability `lir-kit.manage`, tercatat sebagai `ubah_keamanan_sesi`).
- Satu sesi per akun dengan konfirmasi: mati secara bawaan, diatur per tenant, dan pengguna di beberapa perusahaan mengikuti aturan paling ketat. Middleware baru `lir.single-session` (`EnsureSingleSession`) untuk login kata sandi.
- `DefaultLoginHooks` kini mengisi `sessionConflict()` dan `recordLogin()`. Kontrak `LoginHooks` tidak berubah; aplikasi dengan implementasi sendiri tidak terpengaruh.
- Masuk dengan username (opsional): `LirKit::attemptLogin()`, `GET/PUT /lir-kit/username`, publish tag `lir-kit-username`, opsi `lir-kit:install --username`.
- `hide_superadmin` (opsional): Superadmin dan perannya tersembunyi dari yang bukan Superadmin, termasuk di Log Audit. `LirKit::hiddenUserIds()` untuk layar aplikasi.
- `LirKit::loginProps()` bertambah `usernameLogin`, serta `notice` saat sesi diakhiri dari perangkat lain.
- Migrasi baru: `lir_user_sessions`, `lir_login_history`. Config baru `sessions.*`, `user_tenants_resolver`, `hide_superadmin`, `username.*`, `tables.user_sessions`, `tables.login_history`.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `login-history.tsx`, `session-policy-card.tsx`, `username-card.tsx`, `time-ago.ts`.
- `session-conflict-dialog.tsx` tampil baru (rincian perangkat, lokasi, IP, terakhir aktif); props-nya tetap.
- `UsersPanel`: menu Riwayat login, dan field username bila dinyalakan.
- Editor menu: bilah simpan kini selebar kartu di atasnya.
- Starter: halaman Masuk, Keamanan, Profil, dan Metode Masuk memakai komponen di atas.

### Upgrade
- `composer require susantokun/lir-kit:^0.8`, `php artisan migrate`, lalu `vendor:publish --tag=lir-kit-js --force` dan pulihkan `adapters.ts`.
- Setelah `migrate`, riwayat login langsung dicatat (disimpan 180 hari). Tidak ingin: `features.sessions` = `false`.
- Satu sesi per akun, username, dan Superadmin tersembunyi **mati** sampai dinyalakan (README 4b sampai 4d).
- Starter milik proyek tidak berubah otomatis: tambahkan `<OwnLoginHistory />`, `<SessionPolicyCard />`, `<UsernameCard />`, dan label `usernameLogin` di halaman masuk.

## [0.7.0] - 2026-11-30: masuk dengan SSO

### Backend
- Baru: bagian `sso`, masuk lewat penyedia **OpenID Connect** (authorization code dengan PKCE), tanpa dependensi tambahan. Rute `GET /login/sso/redirect|callback`, `POST /login/sso/continue|cancel`; pengaturan `GET/PUT /lir-kit/sso` dan `POST /lir-kit/sso/test` (ability `lir-kit.manage`, tercatat sebagai `ubah_sso`; masuk tercatat sebagai `masuk_sso`).
- Migrasi baru: tabel `lir_sso_identities`. Config baru `sso.*` (`LIR_SSO_*`) dan `tables.sso_identities`; SSO mati sampai diatur.
- Bawaannya hanya akun terdaftar dengan email terverifikasi; pembuatan akun otomatis wajib dibatasi domain. Client Secret terenkripsi.
- Kontrak opsional baru `SsoHooks`. `LoginHooks` tidak berubah.
- `LirKit::loginProps()` bertambah `ssoLogin` dan `ssoConflict`.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `sso-login.tsx` (tombol di halaman masuk) dan `sso-settings-card.tsx`.
- Starter: `pages/auth/login.tsx` menampilkan tombol SSO; `pages/settings/login-method.tsx` menaruh Metode masuk dan SSO berdampingan.

### Upgrade
- `composer update susantokun/lir-kit`, `php artisan migrate`, lalu `vendor:publish --tag=lir-kit-js --force`.
- Starter milik proyek tidak berubah otomatis: tambahkan `<SsoLogin />` di halaman masuk dan `<SsoSettingsCard />` di halaman Metode Masuk (README 4a).
- Tidak memakai SSO: tidak perlu apa-apa, atau setel `features.sso` ke `false`.

## [0.6.0] - 2026-11-29: menu Desain

### Backend
- Baru: bagian `design` dengan `GET/PUT /lir-kit/design` (ability `lir-kit.manage`, tercatat di audit sebagai `ubah_desain`). Disimpan di tabel `lir_settings` kunci `design`; tanpa migrasi.
- Config baru `design.*`: `color` (`LIR_THEME_COLOR`), `font`, `font_size`, `radius`, `appearance`, `sidebar_style`, `sidebar_variant`, `content_width`, `auth_layout`, `auth_background`. Semuanya kosong secara bawaan sehingga tampilan tidak berubah (daftar pilihan di README 6f).
- `lir-kit:install` punya opsi `--color` dan menanyakan warna utama.
- `lir-kit:install` memperingatkan bila shadcn masih Radix, komponen belum lengkap, atau `@base-ui/react` belum ada. Dengan `--starter`, ia menyalin `routes/lir-kit-pages.php` dan menyesuaikan `config/account.ts` dengan rute aplikasi (Fortify atau starter kit React Laravel).
- Panduan pemasangan proyek baru ditulis ulang berdasarkan uji pada starter kit React Laravel: beralih ke Base UI, `app.tsx`, rute halaman, Fortify, dan izin.
- `LirKit::site()` bertambah kunci `design`; ada juga `LirKit::design()`. Garis atas email kode dan undangan mengikuti warna utama (tanpa warna tetap seperti sebelumnya).

### Frontend
- Starter: setiap halaman memakai `layout = []`, sehingga layout bawaan di `app.tsx` tidak membungkusnya dua kali. Halaman Profil dan Keamanan membaca alamat dari berkas baru `config/account.ts` (bawaannya rute Fortify seperti sebelumnya); kartu foto profil tersembunyi bila `avatar` null. Berkas baru `routes/lir-kit-pages.php` mendaftarkan halaman starter.
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `design.ts`, `design-settings-card.tsx`, `design-options.tsx`, `theme-color.ts`, `theme-color-picker.tsx`, dan `layouts/auth-decoration.tsx`.
- Halaman Desain: tema siap pakai, warna, jenis huruf dan ukuran teks, lengkung sudut, mode awal, warna dan bentuk menu samping, lebar isi, serta tata letak dan latar halaman masuk, dengan pratinjau langsung.
- `AppShell` dan `AuthSplitLayout` menerapkan `site.design`; `AuthSplitLayout` punya tata letak panel kanan dan form di tengah. `AppSidebar` menerima prop opsional `variant`. `useAppearance()` memakai mode awal dari desain bila pengguna belum memilih.
- Huruf selain Sistem dimuat dari Google Fonts, hanya bila dipilih.
- Editor menu: bagian dan folder bisa dilipat dan **tertutup saat dibuka**, dengan jumlah menu di judulnya serta tombol **Buka semua / Tutup semua**.
- Ganti tema dan bahasa sekarang meminta konfirmasi dulu, di halaman Tampilan, bilah atas, menu akun, dan halaman masuk (`shell/switch-confirm.tsx`, sudah terpasang di `AppShell` dan `AuthSplitLayout`). Tombol tema dan kartu tema kini selalu menunjukkan tema yang sama. Bingkai buatan sendiri yang ingin konfirmasi ini perlu merender `<SwitchConfirm />`; tanpanya pergantian langsung diterapkan.
- Toast kit tampil baru: kartu polos di kanan atas dengan ikon, judul Berhasil atau Gagal, dan garis sisa waktu yang tipis; berhenti selama ditunjuk atau difokuskan. `showToast()` menerima `title` opsional.

### Upgrade
- `composer update susantokun/lir-kit` lalu `vendor:publish --tag=lir-kit-js --force`. Proyek dengan batas versi `0.x` lama perlu menaikkannya: `composer require susantokun/lir-kit:^0.6`.
- Menu Desain: `config/nav.ts` dan halaman starter milik proyek tidak diperbarui otomatis. Salin `pages/settings/design.tsx`, buat rute `settings/design`, lalu tambahkan di `nav.ts` baris menu `{ href: '/settings/design', label: t('Desain'), icon: PaintbrushIcon }`, juga `'/settings/design': 'lir-kit.manage'` di `REQUIRES` dan `'/settings/design': 'design'` di `FEATURE`.
- Pastikan prop `site` dibagikan (`LirKit::site()`), karena desain dibawa di dalamnya.
- Starter milik proyek tidak berubah. Bila Anda menyalin ulang `pages/settings/profile.tsx` atau `security.tsx`, salin juga `config/account.ts`.
- Aplikasi dengan CSP ketat perlu mengizinkan `fonts.googleapis.com` dan `fonts.gstatic.com`, atau tidak memakai huruf Google.

## [0.5.0] - 2026-11-29: pilihan bahasa per pengguna

### Backend
- Baru: bagian `locale`. `PUT /lir-kit/locale` (juga untuk tamu, dibatasi 30 per menit) menyimpan pilihan bahasa ke tabel baru `lir_user_preferences` (migrasi baru) dan cookie `lir_locale`.
- Middleware `lir.locale` dipasang di grup `web`; hanya mengubah bahasa bila orangnya sudah memilih. Email kode masuk dan undangan mengikuti bahasa pilihan penerima.
- `LirKit::locale()` untuk dibagikan sebagai prop Inertia `lirLocale`. Config baru: `locales`, `locale_middleware`, `tables.preferences` (semua punya nilai bawaan).

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`. Berkas baru `i18n.ts` dan `shell/language.tsx` (`LanguageCard`, `LanguageSwitch`, `LanguageMenuItems`). `t()` bawaan di `adapters.ts` sekarang menerjemahkan mengikuti prop `lirLocale`; tanpa prop itu teks tetap Indonesia. `i18n.ts` mengimpor `lang.en.json` (butuh `resolveJsonModule` di tsconfig, bawaan starter Laravel).
- Pemilih bahasa tampil di menu akun dan halaman masuk bila `lirLocale` dibagikan.
- Perbaikan terjemahan Inggris: tombol "Masuk" menjadi "Sign in" (sebelumnya "Signed in").

### Upgrade
- `composer update susantokun/lir-kit`, `php artisan migrate`, lalu `vendor:publish --tag=lir-kit-js --force`. Proyek dengan batas `^0.4` perlu menaikkannya: `composer require susantokun/lir-kit:^0.5`.
- Untuk memakai pilihan bahasa: bagikan `'lirLocale' => fn () => \Lir\Kit\LirKit::locale()` dan setel `APP_LOCALE=id` bila bahasa awalnya Indonesia (README 6e). Tanpa langkah ini tampilan tidak berubah.
- `adapters.ts`: bila Anda memulihkan versi lama, panggil `translate()` dari `./i18n` di `t()` Anda agar teks kit ikut diterjemahkan.
- Starter milik proyek: salin `pages/settings/appearance.tsx` (atau tambahkan `<LanguageCard />`) bila ingin pilihan bahasa di halaman Tampilan.
- Tidak ingin fitur ini: setel `features.locale` ke `false`.

## [0.4.1] - 2026-11-29: toast bawaan dan loading saat unggah

### Backend
- Tidak ada perubahan.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force`.
- Galat tidak lagi tampil sebagai dialog `alert()` bawaan browser. `notify()` bawaan di `adapters.ts` sekarang memakai toast kit (berkas baru `toast.tsx`) di pojok bawah, untuk pesan sukses maupun galat. Toast hilang sendiri, bisa ditutup, tidak perlu dipasang di layout, dan tidak menambah dependensi.
- `ImagePicker`: saat `busy`, pratinjau tertutup spinner dan tombol bertuliskan "Memproses…". Prop baru yang opsional: `progress` (persen unggah), `disabled`, dan `maxKb` (menolak berkas terlalu besar sebelum dikirim).
- `SiteSettingsCard`: logo dan favicon menampilkan loading saat disimpan, dan ukurannya diperiksa sebelum dikirim (2 MB dan 512 KB). `LicensePanel`: tombol bertuliskan "Mengunggah…" saat mengirim file.
- Form kit (`FormCard`, `FormDialog`, `FormDrawer`, `OtpLoginForm`) memakai `noValidate`, sehingga gelembung validasi bawaan browser tidak muncul dan validasi mengikuti server. Bila Anda memakai `FormCard`, `FormDialog`, atau `FormDrawer` untuk form sendiri dan mengandalkan validasi browser (`required`, `type="email"`), pastikan server memvalidasinya.

### Upgrade
- `composer update susantokun/lir-kit` lalu `vendor:publish --tag=lir-kit-js --force`.
- `adapters.ts`: bila `notify()` sudah Anda ganti dengan toast sendiri, pulihkan seperti biasa. Bila belum pernah diubah, pakai versi baru; mengembalikan versi lama akan memunculkan `alert()` lagi.
- Halaman starter milik proyek tidak diperbarui otomatis. Untuk persentase dan pratinjau saat unggah foto, serta tanpa validasi bawaan browser di halaman auth, salin perubahan `pages/settings/profile.tsx` (`file`, `progress`, `maxKb` pada `ImagePicker`) dan tambahkan `noValidate` pada `<form>` di halaman auth dan keamanan.

## [0.4.0] - 2026-11-29: bagian menu buatan sendiri

### Backend
- Baru: `PUT /lir-kit/menu` menerima `kind: "group"` untuk **bagian menu buatan sendiri** (kunci `custom.*`, wajib berjudul, tanpa `parent_key`). Bagian tidak dihitung dalam batas tiga level. Tanpa migrasi dan tanpa config baru.

### Frontend
- Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`): editor menu punya tombol **Tambah bagian**; bagian buatan sendiri bisa diganti judulnya, diurutkan, disembunyikan, dan dihapus (dengan konfirmasi). Isinya tautan dan folder buatan sendiri; menu bawaan tidak bisa dipindah ke sana. Bagian kosong tidak tampil di sidebar. `menu.ts`: `MenuOverride.kind` bertambah `'group'` dan `ArrGroup` punya field `custom`. `adapters.ts` tidak berubah. Terjemahan Inggris baru ada di `lang.en.json`.

### Tooling
- Panduan penerapan memperingatkan bahwa berkas starter kit React Laravel yang sudah ada dilewati saat memasang starter, dan bahwa kit memerlukan shadcn Base UI.

### Upgrade
- `composer update susantokun/lir-kit` lalu `vendor:publish --tag=lir-kit-js --force`. Selama komponen React belum diterbitkan ulang, jangan membuat bagian baru: editor lama tidak mengenalnya, dan menyimpan dari editor lama akan menghapus bagian tersebut. Proyek dengan batas `^0.3` perlu menaikkannya: `composer require susantokun/lir-kit:^0.4`.

## [0.3.0] - 2026-11-19: starter kit, pengguna dan peran, audit, situs, license, pilih bagian

### Backend
- Baru: **pilih bagian yang dipakai.** Config baru `features` (`otp`, `mail`, `menu`, `access`, `audit`, `site`, `license`), **semua aktif secara bawaan** sehingga proyek yang sudah berjalan tidak berubah. Bagian yang dimatikan tidak mendaftarkan rute dan perintah artisan (404), `otp` butuh `mail` (ikut dinyalakan), `LoginMethod` mengabaikan mode OTP tersimpan bila `otp` mati, `MailSettings` tidak menimpa `MAIL_*` bila `mail` mati, `DefaultLoginHooks::audit()` hanya menulis `Log::info` bila `audit` mati, middleware `lir.license-writable` meneruskan semua bila `license` mati. Kelas baru `Lir\Kit\Features`, `LirKit::features()` (bagikan sebagai prop `features`), dan perintah `lir-kit:install` (interaktif atau `--only=otp,audit --starter --all --no-migrate --no-js --force`). Tabel `lir_*` tetap dibuat oleh migrasi. `LoginHooks` tidak berubah.
- Baru (Fase 3): pengguna, peran, dan hak akses. Migrasi baru `2026_02_01_000001` membuat `lir_roles`, `lir_role_permissions`, `lir_role_user` (migrasi lama tidak diubah). Rute JSON `/lir-kit/users` (daftar, tambah+undang, ubah, hapus, undang ulang) dan `/lir-kit/roles`, dijaga config baru `users_ability` dan `roles_ability` (null = memakai `ability`). Config baru `permissions`, `register_gate` (Gate::before dari peran), dan tiga nama tabel (semua punya default).
- Baru: kontrak `UserDirectory` (bawaan `EloquentUserDirectory`), layanan `Access`, trait `HasLirRoles`, `LirKit::permissions($user)`, notifikasi undangan, perintah `lir-kit:grant {email} {role=superadmin}`. `LoginHooks` tidak berubah.
- Pengaman: Superadmin terakhir dan akun yang sedang dipakai tidak bisa dihapus atau dinonaktifkan; peran bawaan tidak bisa diubah; peran dipisah per tenant.
- Baru: tag publish `lir-kit-starter` (halaman auth, `layouts/app-layout.tsx`, `config/brand.ts`, `config/nav.ts`, `css/lir-kit-starter.css` dari `stubs/starter`).
- Baru: **Log Audit** tahan-ubah. Migrasi baru `2026_03_01_000001` membuat `lir_audit_logs` dan `lir_audit_checkpoints`. Tiap entri menyimpan hash entri sebelumnya (rantai SHA-256); model `AuditLog` tambah-saja (ubah/hapus ditolak). `DefaultLoginHooks::audit()` kini menulis ke tabel ini (jatuh ke `Log::info` bila tabel belum ada, jadi tidak ada yang rusak). Nilai bernama `password`, `secret`, `token`, atau `kata_sandi` disamarkan. Rute `GET /lir-kit/audit-log` (cari, filter, halaman), `GET .../export` (CSV, sel berawalan `=`, `+`, `-`, `@` dinetralkan, tercatat), `POST .../verify`, `GET .../checkpoints`; perintah `lir-kit:audit-verify` untuk penjadwal. Config baru `audit_ability` (null = memakai `ability`) dan nama tabel `audit_logs`, `audit_checkpoints` (punya default). Proyek yang mengikat `LoginHooks` sendiri tidak terpengaruh.
- Baru: **Pengaturan Situs** (nama, deskripsi singkat, email kontak, logo, favicon). Data di `lir_settings` kunci `site` (tanpa migrasi). Rute `GET|POST /lir-kit/site` (butuh `ability`) dan `GET /lir-kit/site/{logo|favicon}` (publik, agar halaman masuk bisa menampilkannya). Hanya JPG/PNG/WebP (logo) dan PNG/ICO/JPG/WebP (favicon); SVG ditolak. Config baru `disk` (null = disk bawaan aplikasi). `LirKit::site()` untuk dibagikan sebagai prop Inertia `site`.
- Baru: **License** (aktivasi online ke portal license, berkas `.lic` bertanda tangan Ed25519, status aktif/masa tenggang/habis/dicabut/ditolak, pemeriksaan berkala). Kode di `Support/Licensing`; rute `GET /lir-kit/license`, `POST .../activate`, `.../upload`, `.../check` (butuh `ability`, tercatat di log audit dengan key disamarkan); perintah `lir-kit:license-check {--jitter=}`; middleware `lir.license-writable` (aplikasi baca-saja tanpa license yang berlaku; tambahkan sendiri ke grup rute Anda); `LirKit::license()` untuk prop `license` (strip peringatan). Config baru `license` (`server_url`, `public_key`, `enforce`, `path`, `timeout`, `exempt_routes`), **semuanya mati secara bawaan**: tanpa kunci publik halaman hanya menjelaskan cara memasang, dan tanpa `enforce` license tidak membatasi apa pun (kuota user dan modul dari license ikut berlaku hanya saat `enforce` menyala). Butuh ekstensi PHP `sodium` hanya bila fitur ini dipakai. Berkas license disimpan di `storage/app/private/lir-license`, bukan di database.
- Berubah: `GET /lir-kit/users` kini juga mengirim `stats` (`total`, `active`, `inactive`); kunci lama tidak berubah.

### Frontend
- Berubah (perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts`): **konfirmasi sebelum aksi yang tidak biasa.** `ImagePicker` (foto profil, logo, favicon) kini bertanya sebelum menghapus gambar tersimpan; kartu Template email kode bertanya sebelum "Kembalikan ke bawaan"; editor menu bertanya sebelum menghapus entri buatan sendiri (folder berisi dikatakan jelas). Yang sudah bertanya tidak berubah: hapus dan nonaktifkan pengguna, hapus peran, ekspor dan verifikasi log audit, kembalikan menu ke bawaan, keluar. Starter `pages/settings/security.tsx` bertanya sebelum menonaktifkan 2FA (milik proyek: salin sendiri bila halaman Anda sudah diubah).
- Berubah di starter (milik proyek, tidak tertimpa): `config/nav.ts` punya parameter kedua `buildNav(permissions?, features?)` dan halaman tiap bagian hilang dari menu bila `features[bagian]` bernilai false; `layouts/app-layout.tsx` dan `pages/settings/menu.tsx` meneruskan prop `features`. Tanpa prop itu semua menu tampil seperti sebelumnya.
- Baru di paket (disalin dengan `--tag=lir-kit-js`): `layouts/auth-split-layout.tsx` (layout masuk berpanel merek), `layouts/app-shell.tsx` (sidebar tiga level yang bisa diciutkan, bilah atas dengan breadcrumb, pencarian Ctrl K, tema, menu akun, tampilan ponsel), `layouts/page-header.tsx`, `shell/*` (sidebar, pencarian, menu akun, tema, logo, dialog konfirmasi), `hooks/use-appearance.ts`, `nav.ts` (breadcrumb dan daftar halaman dari menu).
- Baru di starter (milik proyek): halaman `auth/{login,forgot-password,reset-password,two-factor-challenge,verify-email}`; memakai URL bawaan Fortify.
- Baru di paket (Fase 2): `layouts/settings-layout.tsx` (menu samping pengaturan dari folder menu), `layouts/form-card.tsx` (`FormCard`, `FormGrid`), `shell/appearance-card.tsx` (pilihan tema).
- Baru di starter (Fase 2): `pages/settings/{login-method,mail,menu,profile,security,appearance}.tsx`, `layouts/settings-page.tsx`; menu bawaan kini punya folder Pengaturan dan Akun saya. Profil, keamanan, dan 2FA memakai endpoint akun Fortify dan prop `twoFactor`.
- Baru di paket (Fase 3): `access/users-panel.tsx`, `access/roles-panel.tsx`. Baru di starter: `pages/access/{users,roles}.tsx`; `config/nav.ts` kini menyembunyikan halaman menurut `permissions` (`buildNav(permissions?)`, peta `REQUIRES`).
- Syarat shadcn bertambah: `table`, `checkbox`.
- Baru di paket (perlu `vendor:publish --tag=lir-kit-js --force`, lalu pulihkan `adapters.ts`): `search-select.tsx` (dropdown ber-pencarian; menggantikan `native-select`, yang tidak lagi dipakai kit), `form-drawer.tsx` (form dalam laci kanan; pengguna dan peran memakainya), `image-picker.tsx`, `site-settings-card.tsx`, `layouts/page-actions.tsx` (`PageActions` menaruh tombol utama di header halaman), `access/audit-panel.tsx`, `access/audit-labels.ts`, `license-panel.tsx`, `shell/license-banner.tsx`, `collapsible-card.tsx` (kartu yang bisa dilipat; kartu Titik acuan di Log Audit memakainya, tertutup bawaan), `date-range-picker.tsx` (pemilih periode dua bulan dengan preset, tanpa dependensi baru; Log Audit memakainya).
- Berubah di paket: editor menu (`menu-editor.tsx`) kini bisa **drag and drop** (genggaman di tiap baris dan bagian; urutan saudara satu daftar, HTML5 bawaan tanpa dependensi; tombol naik/turun tetap ada untuk layar sentuh) dan punya tombol **"Tambah menu"** yang jelas di tiap bagian (menggantikan ikon folder-plus di judul bagian). Bagian (grup) baru belum bisa dibuat: bagian berasal dari menu bawaan aplikasi.
- Berubah di paket: halaman Pengguna kini punya kartu statistik, status berwarna, tombol "Tambah pengguna" di header, dan aksi baris berupa dropdown (Ubah profil, Ubah peran, Kirim ulang undangan, Aktifkan/Nonaktifkan, Hapus). `SettingsLayout` punya tempat tombol di sebelah judul, dan folder menu boleh punya `description` (field baru opsional di `KitNavLeaf`). Animasi `slide-in` pada `<main>` di `app-shell.tsx` dihapus (tinggal fade) agar jarak header tidak melompat.
- Berubah di starter (milik proyek, tidak tertimpa): menu bawaan disusun ulang (Utama; Administrasi > Akses; Lainnya > Pengaturan > Situs, Email, Sistem > Menu, License; Akun) dan kunci grup `group.akun` menjadi `group.lainnya`, jadi override menu tersimpan untuk grup Akun tidak terbawa. `layouts/settings-page.tsx` kini memakai header halaman berlebar penuh (tanpa menu samping). Halaman baru: `pages/access/audit.tsx`, `pages/settings/{site,license}.tsx`; halaman Profil punya kartu Foto profil (rute `POST|DELETE /profile/avatar` milik aplikasi, bagikan `auth.user.avatar`); `layouts/app-layout.tsx` memakai prop `site` untuk nama, logo, dan favicon, dan prop `license` untuk strip peringatan.
- Komponen lama tidak berubah; `adapters.ts` tidak mendapat ekspor baru. Terjemahan Inggris baru ada di `lang.en.json`.
- Syarat shadcn bertambah: `avatar`, `breadcrumb`, `collapsible`, `dropdown-menu`, `input-group`, `kbd`, `scroll-area`, `sheet`, `sidebar`, `tooltip`.

### Tooling
- Tes baru: `FeaturesTest`, `FeaturesOffTest`, `FeaturesPartialTest` (semua aktif, semua mati, dan sebagian; `TestCase::$features` mengatur config sebelum aplikasi menyala).
- Berubah di starter: `css/lir-kit-starter.css` punya aturan cetak (tanpa sidebar dan bilah atas, tabel tidak terpotong atau bergulir).
- Playground: Dashboard berwarna (kartu ringkasan, grafik batang, donat, antrean per tahap, aktivitas) dan Laporan (periode tanggal, saringan, tabel, ekspor CSV dengan konfirmasi, cetak semua baris), keduanya memakai data buatan yang tetap untuk tanggal yang sama (`workbench/resources/js/lib/dummy.ts`); hanya untuk playground, tidak ikut terpasang.
- Playground: nama dan judul tab kini `LIR-KIT`, ada favicon, rute foto profil demo (`/profile/avatar`, kolom `users.avatar_path` lewat migrasi playground), dan `site` dibagikan ke semua halaman. Tes baru: `AuditLogTest`, `SiteSettingsTest`, dan `stats` di `AccessTest`.
- Playground memakai starter apa adanya (alias `@/lir-kit`, `@/config`, `@/layouts`); rute demo meniru URL Fortify (Password broker untuk lupa dan atur ulang kata sandi). Halaman pengaturan dan editor menu kini dibungkus `AppLayout`.

### Upgrade
- Tidak ada langkah wajib untuk fitur pilih-bagian: tanpa `features` semuanya tetap aktif. Untuk mematikan sebagian: `php artisan lir-kit:install` (atau ubah `features` di config, lalu `config:clear` bila config di-cache) dan bagikan `'features' => fn () => \Lir\Kit\LirKit::features()` agar menu starter mengikuti.
- `php artisan migrate` (tabel peran dan tabel log audit). Bagikan `site` ke halaman (`'site' => fn () => LirKit::site()`) bila memakai Pengaturan Situs, jadwalkan `Schedule::command('lir-kit:audit-verify')->dailyAt('03:00')` bila ingin pemeriksaan harian, dan lihat README 6d bila memakai License (config `license` mati secara bawaan). Tidak ada langkah wajib lain. Untuk memakai UI baru: `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`) dan `vendor:publish --tag=lir-kit-starter`.

## [0.2.2] - 2026-11-19

### Backend
- Tidak ada perubahan.

### Frontend
- `otp-login-form.tsx`: perbaiki impor tipe `SessionConflict` yang masih menunjuk ke `@/components/session-conflict-dialog` (milik aplikasi) menjadi `./session-conflict-dialog`. Tanpa ini proyek yang tidak punya file itu gagal build. Ditemukan lewat playground baru. Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts`), atau ubah satu baris impor itu secara manual.

### Tooling
- Playground (`workbench/`) untuk mengembangkan kit; tidak ikut terpasang ke proyek lain.

### Upgrade
- `composer update susantokun/lir-kit`.

## [0.2.1] - 2026-11-19

### Backend
- Tidak ada perubahan.

### Frontend
- `menu-editor.tsx`: bar Simpan menu diberi jarak kiri kanan. Perlu `vendor:publish --tag=lir-kit-js --force` (lalu pulihkan `adapters.ts` Anda), atau tambahkan kelas `mx-3 sm:mx-6` pada bar secara manual.

### Upgrade
- `composer update susantokun/lir-kit`.

## [0.2.0] - 2026-11-18

### Backend
- Baru: config `menu_ability` — ability khusus untuk editor menu (null = memakai `ability`). Berguna bila pengelola menu berbeda dari pengelola login/email.
- Baru: `LirKit::menuOverrides($tenant)` menerima tenant eksplisit, untuk halaman yang dirender sebelum tenant aktif diketahui.

### Frontend
- Tidak ada perubahan; tidak perlu publish ulang.

### Upgrade
- `composer update susantokun/lir-kit`. Tanpa perubahan wajib; perilaku lama tetap.

## [0.1.1] - 2026-11-18

### Backend
- Tambah lisensi MIT (file LICENSE dan composer.json). Tidak ada perubahan perilaku.

### Frontend
- Tidak ada perubahan; tidak perlu publish ulang.

### Upgrade
- `composer update susantokun/lir-kit`.

## [0.1.0] - 2026-11-18

Rilis pertama, diambil dari aplikasi DIVA.

### Backend
- Login email + OTP: kirim, kirim ulang, verifikasi, batal. Kode ter-hash, sekali pakai, kedaluwarsa, dibatasi percobaan dan permintaan, jawaban sama untuk email yang tidak terdaftar.
- Mode masuk (`password` / `otp` / `both`) dan aturan kode (panjang, masa berlaku, batas salah, jeda kirim ulang, batas per jam) yang bisa diubah admin.
- Email pengirim dari UI (SMTP, kata sandi terenkripsi), email uji, template email kode yang bisa diubah dengan layout HTML.
- Editor menu sidebar per tenant: judul, ikon, urutan, sembunyikan, tautan dan folder sendiri sampai tiga level; alamat divalidasi.
- Kontrak `LoginHooks` untuk menyambungkan aturan aplikasi (akun nonaktif, SSO, sesi ganda, 2FA, riwayat, audit).
- Tabel baru: `lir_login_codes`, `lir_settings`, `lir_menu_settings`.

### Frontend
- Komponen React baru di `resources/js` (`adapters.ts` adalah satu-satunya file yang perlu Anda ubah).

### Upgrade
- Pasang pertama kali: lihat README.
