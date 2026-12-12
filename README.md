# lir-kit

Paket Laravel + Inertia + React berisi bagian siap pakai untuk aplikasi bisnis. Pilih bagian yang dipakai; sisanya bisa dimatikan.

- **Masuk:** kata sandi, kode email (OTP), SSO OpenID Connect, username atau nomor telepon, riwayat login, satu sesi per akun.
- **Pengguna dan akses:** pengguna, peran, hak akses berbasis Gate, profil, dan bahasa per pengguna.
- **Perusahaan (multi-tenant):** perusahaan dengan slug, undangan, pengaturan per perusahaan, dan langganan (opsional).
- **Pengaturan dari UI:** email pengirim dan template, situs, desain, editor menu, License.
- **Install seperti aplikasi (PWA):** manifest dan ikon; Chrome/Edge menampilkan tombol Install tanpa perlu service worker.
- **Operasional:** log audit, kesiapan sistem, antrean dan jadwal, notifikasi lonceng (opsional seketika lewat Laravel Reverb), REST API dan webhook, dokumentasi di dalam aplikasi.
- **Integrasi:** WhatsApp, Telegram, dan payment gateway (Midtrans, Xendit).
- **Tampilan:** shell aplikasi, halaman auth, dan komponen berbasis shadcn/ui (Base UI).

Syarat: PHP 8.3+, Laravel 12/13, Inertia React, Tailwind v4.

## 1. Proyek baru

```bash
laravel new nama-proyek --using=susantokun/lir-starter --database=sqlite --pest --npm --boost --no-interaction
cd nama-proyek
composer run dev
```

Buka `/login` dan masuk dengan `superadmin@example.com` / `password`.

- Akun demo hanya dibuat saat `APP_ENV=local`. **Hapus sebelum aplikasi dipakai sungguhan.**
- MySQL: pakai `--database=mysql` tanpa `--no-interaction` (databasenya ditawarkan untuk dibuat bila belum ada), lalu jalankan `php artisan db:seed`.
- Di server, buat akun pertama dengan `php artisan lir-kit:grant email@anda.co.id`.

## 2. Proyek yang sudah berjalan

```bash
composer require susantokun/lir-kit
php artisan lir-kit:install
```

`lir-kit:install` menanyakan bagian yang dipakai, memeriksa database, menjalankan migrasi, dan menyalin komponen React.
Langkah lengkapnya ada di [panduan penerapan](docs/PENERAPAN.md).

## 3. Update

```bash
composer update susantokun/lir-kit
php artisan lir-kit:update
git diff resources/js/lir-kit
php artisan test && npm run build
```

`lir-kit:update` memperbarui komponen React (tanpa menimpa `adapters.ts` Anda), menjalankan migrasi, lalu menampilkan langkah
**Upgrade** dari [CHANGELOG](CHANGELOG.md) untuk versi yang dilewati.

- Backend tinggal di `vendor/`; ubah perilakunya lewat `config/lir-kit.php` dan `LoginHooks`, bukan dengan mengedit paket.
- Komponen React disalin ke `resources/js/lir-kit`; satu-satunya berkas yang boleh diubah adalah `adapters.ts`.
- Halaman starter (`pages/`, `layouts/`, `config/`) milik proyek dan tidak ikut diperbarui.

## 4. Dokumentasi

| Dokumen | Isi |
|---|---|
| [Referensi](docs/REFERENSI.md) | Semua bagian kit: konfigurasi, cara pakai tiap fitur, komponen, dan update secara rinci |
| [Panduan penerapan](docs/PENERAPAN.md) | Memasang kit ke proyek, langkah demi langkah |
| [Cara pakai](docs/CARA_PAKAI.md) | Contekan perintah: mengembangkan, merilis, memasang, memperbarui |
| [Pengaturan .env](docs/PENGATURAN_ENV.md) | Semua variabel `LIR_*` dan nilai bawaannya |
| [Panduan pengguna](docs/PANDUAN_PENGGUNA.md) | Untuk pemakai aplikasi (juga tampil di dalam aplikasi) |
| [CHANGELOG](CHANGELOG.md) | Riwayat perubahan dan langkah upgrade |

## 5. Mengembangkan kit

Kit punya aplikasi contoh sendiri (**playground**, folder `workbench/`) yang menampilkan source asli kit dan starter.

```bash
composer install && pnpm install
composer build          # sekali: database, migrasi, akun demo
composer run dev        # http://127.0.0.1:8000
```

Sebelum commit: `vendor/bin/pest` dan `pnpm types:check` harus bersih. Rilis: perbarui `CHANGELOG.md`, commit, `git tag vX.Y.Z`,
`git push origin main --tags`. Rinciannya ada di [referensi bagian 9](docs/REFERENSI.md#9-pengembangan-paket-playground-rinci).
