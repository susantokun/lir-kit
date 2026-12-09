# Cara pakai lir-kit (contekan)

Buka halaman ini bila lupa. Cari situasi Anda, lalu jalankan perintahnya berurutan.

| Saya mau... | Buka bagian |
|---|---|
| Mengubah atau menambah fitur kit | [1. Mengembangkan kit](#1-mengembangkan-kit) |
| Merilis versi baru | [2. Merilis versi](#2-merilis-versi) |
| Memasang kit di proyek baru | [3. Pasang di proyek baru](#3-pasang-di-proyek-baru) |
| Memasang kit di proyek yang sudah berjalan | [4. Pasang di proyek berjalan](#4-pasang-di-proyek-berjalan) |
| Memperbarui kit di suatu proyek | [5. Update di proyek](#5-update-di-proyek) |
| Mengatasi error | [6. Kalau bermasalah](#6-kalau-bermasalah) |
| Mencari perintah artisan kit | [7. Perintah artisan kit](#7-perintah-artisan-kit) |

Rujukan lengkap: [README](../README.md) (ringkasan), [REFERENSI](REFERENSI.md) (fitur dan konfigurasi), [PENGATURAN_ENV](PENGATURAN_ENV.md) (semua variabel `LIR_*` di `.env`), [PENERAPAN](PENERAPAN.md) (langkah pasang dengan checklist), [CHANGELOG](../CHANGELOG.md) (perubahan per versi), [PANDUAN_PENGGUNA](PANDUAN_PENGGUNA.md) (cara memakai aplikasi, untuk admin dan klien).
Panduan, riwayat perubahan, dan daftar perintah juga bisa dibuka **di dalam aplikasi**: Pengaturan > Sistem > Dokumentasi dan Perintah Artisan.

## Ingat dulu

- Ubah kit **di repo lir-kit ini**, bukan di proyek pemakai.
- Backend ada di `vendor/` proyek dan ikut `composer update`. Komponen React **disalin** ke `resources/js/lir-kit` dan diperbarui dengan `php artisan lir-kit:update`.
- Di folder `resources/js/lir-kit` milik proyek, ubah hanya `adapters.ts`.
- Halaman starter (`pages/`, `layouts/app-layout.tsx`, `config/brand.ts`, `config/nav.ts`) disalin sekali dan menjadi milik proyek.

---

## 1. Mengembangkan kit

Pertama kali di komputer baru:

```powershell
composer install
```

```powershell
pnpm install
```

```powershell
composer build
```

Setiap mau bekerja (backend, Vite, **worker antrean**, dan penjadwal sekaligus):

```powershell
composer run dev
```

Buka <http://127.0.0.1:8000>. Halaman Antrean & Jadwal berisi aktivitas sungguhan: playground menjalankan job dan tugas terjadwal sendiri.
Hanya worker dan penjadwalnya (tanpa server): `composer background`.

MySQL (mis. dari Laragon) harus menyala. Database `lir_kit_playground` dibuat otomatis dan **dikosongkan setiap `composer build` atau `composer serve`**; pengaturannya di `testbench.yaml`.

| Akun | Kata sandi | Kegunaan |
|---|---|---|
| `superadmin@example.com` | `password` | Superadmin (akun demo) | <!-- superadmin -->
| `admin@example.com` | `password` | peran Admin |
| `member@example.com` | `password` | peran Anggota |
| `nonaktif@example.com` | `password` | mencoba akun yang tidak boleh masuk |

Di playground, kode OTP tampil di layar dan kode 2FA demo adalah `123456`.

Tempat mengubah:

| Yang diubah | Folder |
|---|---|
| PHP (rute, controller, model, layanan) | `src/`, `routes/` |
| Skema database | `database/migrations/` (**selalu file baru**, jangan ubah yang lama) |
| Konfigurasi | `config/lir-kit.php` (kunci baru wajib punya nilai bawaan) |
| Komponen React | `resources/js/` |
| Halaman starter | `stubs/starter/` |
| Terjemahan Inggris | `lang/en.json` (server), `resources/js/lang.en.json` (React) |
| Tes | `tests/` |

Sebelum commit, keduanya harus bersih:

```powershell
vendor/bin/pest
```

```powershell
pnpm types:check
```

Format commit: `Prefix(scope): deskripsi`, misalnya `Feat(menu): tambah bagian menu buatan sendiri di editor`.
Tanpa `Co-Authored-By`. Scope: `kit`, `auth`, `mail`, `menu`, `playground`, `docs`.

---

## 2. Merilis versi

Hanya perlu bila perubahan ikut terpasang ke proyek lain. Perubahan di `workbench/`, `tests/`, atau dokumentasi saja tidak perlu rilis.

1. Tentukan nomor versi. Rilis pertama adalah `1.0.0` (tulis CHANGELOG-nya langsung, tanpa "dari versi sebelumnya"). Sesudahnya: perbaikan menaikkan patch (`1.0.1`), fitur baru yang kompatibel menaikkan minor (`1.1.0`),
   dan perubahan yang memecah kompatibilitas menaikkan mayor (`2.0.0`) dengan langkahnya di **Upgrade**.
2. Tulis catatannya di paling atas `CHANGELOG.md` (bagian Backend, Frontend, Tooling bila ada, Upgrade).
3. Jalankan tes dan cek tipe (bagian 1), lalu commit.
4. Dorong, buat tag, dorong tag. Contoh untuk `1.0.1` (ganti nomornya):

```powershell
git push origin main
```

```powershell
git tag v1.0.1
```

```powershell
git push origin v1.0.1
```

Packagist membaca tag baru secara otomatis. Tag yang sudah terbit **jangan dipindahkan**; bila ada yang salah, rilis patch baru.

---

## 3. Pasang di proyek baru

Cara tercepat, satu perintah lewat [lir-starter](https://github.com/susantokun/lir-starter) (tanpa pertanyaan, semua sudah tersambung):

```powershell
laravel new nama-proyek --using=susantokun/lir-starter --database=sqlite --pest --npm --boost --no-interaction
```

Selesai. Langkah di bawah hanya untuk memasang kit **tanpa** lir-starter.

> Untuk starter kit React Laravel, **ganti dulu shadcn ke Base UI** ([PENERAPAN](PENERAPAN.md) langkah A0). Tanpa itu build lolos tetapi tampilannya rusak.

Setelah langkah A0, jalankan di folder proyek tujuan:

```powershell
composer require susantokun/lir-kit
```

```powershell
php artisan lir-kit:install --starter --force
```

`--force` hanya untuk proyek baru yang berkasnya belum diubah. Installer menanyakan bagian yang mau dipakai (login OTP, email, menu, pengguna dan peran, audit, situs, license, bahasa, desain, SSO, sesi dan riwayat login) dan **warna utama** proyek.
Tanpa ditanya soal warna: `--color=blue` atau `--color="#0ea5e9"`. Warna, huruf, sidebar, dan halaman masuk bisa diatur nanti di **Pengaturan > Desain** (ada tema siap pakai).
Tanpa pertanyaan: tambahkan `--all`, atau pilih sendiri, misalnya `--only=otp,audit`. Boleh dijalankan lagi untuk mengubah pilihan.

Installer **tidak** mengerjakan semuanya. Lanjutkan [PENERAPAN](PENERAPAN.md) bagian A, langkah 2 sampai 11:

- [ ] `app.tsx` dan Dashboard
- [ ] `require __DIR__.'/lir-kit-pages.php';` di `routes/web.php`
- [ ] Fortify: props halaman login dan pipeline login (termasuk `EnsureSingleSession`)
- [ ] Izin `lir-kit.manage` (tanpa ini layar pengaturan 403)
- [ ] Trait `HasLirRoles` di model User
- [ ] Prop di `share()` middleware Inertia (termasuk `lirLocale`, dan `APP_LOCALE=id`)
- [ ] Superadmin pertama: `php artisan lir-kit:grant email@anda.co.id` (akunnya dibuat bila belum ada) <!-- superadmin -->
- [ ] Bila dipakai: satu sesi per akun, username (`--username`, lalu `php artisan lir-kit:usernames`), nomor telepon (`--phone`), sembunyikan Superadmin ([REFERENSI](REFERENSI.md) 4b sampai 4d) <!-- superadmin -->
- [ ] Sesuaikan `brand.ts`, `nav.ts`, `account.ts`, `adapters.ts`, dan impor CSS starter

---

## 4. Pasang di proyek berjalan

Untuk proyek yang belum memakai kit. Yang sudah memakai kit, lanjut ke [5. Update di proyek](#5-update-di-proyek).

Cadangkan database dan buat branch baru dulu. **Jangan** langsung menerbitkan starter.

```powershell
composer require susantokun/lir-kit
```

```powershell
php artisan lir-kit:install
```

Pilih hanya bagian yang dibutuhkan. Saat ditanya soal halaman starter, **jawab tidak** (pilihan bawaannya ya).
Lanjutkan [PENERAPAN](PENERAPAN.md) bagian B: Gate, `LoginHooks` (aturan akun nonaktif, SSO, sesi, 2FA), lalu nyalakan fitur satu per satu.

---

## 5. Update di proyek

1. Commit dulu pekerjaan Anda, lalu cek versi terpasang:

```powershell
composer show susantokun/lir-kit
```

2. Ambil versi baru. Bila masih di versi mayor yang sama (misalnya `1.0.0` ke `1.2.0`):

```powershell
composer update susantokun/lir-kit
```

Bila naik versi mayor (misalnya dari `1.x` ke `2.x`), `composer update` saja tidak cukup:

```powershell
composer require susantokun/lir-kit:^2.0
```

3. Perbarui komponen React, jalankan migrasi, dan tampilkan langkah Upgrade sekaligus:

```powershell
php artisan lir-kit:update
```

`adapters.ts` yang sudah Anda ubah dipertahankan, dan berkas yang tidak dipakai lagi oleh kit dihapus. Mau lihat rencananya dulu: tambahkan `--dry-run`.
Bila catatan versi (`resources/js/lir-kit/.lir-kit.json`) tidak ada, sebutkan versi dari langkah 1, misalnya:

```powershell
php artisan lir-kit:update --from=1.0.0
```

4. Kerjakan **langkah Upgrade** yang ditampilkan (biasanya mengenai halaman starter, config, atau `share()`).
5. Tinjau perubahan, lalu uji:

```powershell
git diff resources/js/lir-kit
```

```powershell
php artisan test
```

```powershell
pnpm run build
```

Halaman starter tidak ikut diperbarui. Bila ada perbaikan starter yang diinginkan, salin dari `vendor/susantokun/lir-kit/stubs/starter` secara manual.

---

## 6. Kalau bermasalah

Masalah di proyek pemakai ada di tabel [Masalah umum](PENERAPAN.md#masalah-umum). Masalah di playground:

| Gejala | Solusi |
|---|---|
| Error 500 `Target [Inertia\Ssr\Gateway] is not instantiable` | Cek folder `vendor/orchestra/testbench-core/laravel/vendor`. Bila berupa folder biasa yang **kosong**, hapus, lalu `composer run prepare` |
| Perubahan React tidak tampil | Pastikan Vite jalan (`composer run dev`, atau `pnpm dev` di terminal kedua) |
| Data demo kacau atau migrasi baru belum masuk | Jalankan ulang `composer build` |

---

## 7. Perintah artisan kit

Daftar yang sama (dengan contoh dan opsi lengkap) ada di aplikasi, **Pengaturan > Sistem > Perintah Artisan** (khusus superadmin). <!-- superadmin -->

| Perintah | Kapan dipakai |
|---|---|
| `php artisan lir-kit:install` | Sekali, memasang kit (`--fresh` untuk aplikasi Laravel yang masih polos) |
| `php artisan lir-kit:update` | Setiap selesai `composer update susantokun/lir-kit` |
| `php artisan lir-kit:doctor` | Sebelum dan sesudah deploy; memeriksa kesiapan production |
| `php artisan lir-kit:grant email@x.co.id` | Menjadikan akun Superadmin (dibuat bila belum ada) atau memberi peran lain, juga untuk memulihkan akses | <!-- superadmin -->
| `php artisan lir-kit:sso-only off` | Darurat: membuka lagi kata sandi saat SSO gagal |
| `php artisan lir-kit:usernames` | Sekali, mengisi username akun lama |
| `php artisan lir-kit:audit-verify` | Memeriksa keutuhan log audit |
| `php artisan lir-kit:notify` | Pengingat langganan dan license (sudah terjadwal harian) |
| `php artisan lir-kit:license-check` | Memeriksa license ke server (sudah terjadwal harian) |
