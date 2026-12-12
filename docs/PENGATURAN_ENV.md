# Pengaturan .env (LIR_*)

Semua variabel `LIR_` yang dibaca kit dari file `.env`. Semuanya **opsional**: tanpa variabel, kit memakai nilai bawaan di kolom "Bawaan".
Nilai `true` dan `false` ditulis apa adanya (`LIR_SINGLE_SESSION=true`). Sesudah mengubah `.env` di server production, jalankan `php artisan config:clear`
(atau `config:cache` ulang) agar terbaca.

Untuk pengaturan yang lebih rinci (daftar, larik, ability), terbitkan config dengan `php artisan vendor:publish --tag=lir-kit-config`
lalu ubah `config/lir-kit.php`. Yang menyangkut rahasia (kunci, secret) **hanya** ditulis di `.env` dan jangan pernah dikomit ke git.

## Login dan akun

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_LOGIN_MODE` | `password` | Metode masuk awal: `password`, `otp` (kode email), atau `both`. Admin bisa menggantinya di Pengaturan > Metode Masuk |
| `LIR_SHOW_CODE_LOCALLY` | `true` | Saat `APP_ENV=local`, kode OTP tampil di layar login. Tidak pernah tampil di production |
| `LIR_USER_MODEL` | `App\Models\User` | Model pengguna yang dipakai kit |
| `LIR_GUARD` | `web` | Nama guard untuk masuk dengan kode email |
| `LIR_LOGIN_USERNAME` | `true` | Boleh masuk dengan username. Menyala bila kolom `username` ada |
| `LIR_USER_PHONE` | `true` | Nomor telepon di layar Pengguna. Menyala bila kolom `phone` ada |
| `LIR_USER_ULID` | `true` | ULID pengguna di browser menggantikan id angka. Menyala bila kolom `ulid` ada |
| `LIR_USER_PROFILE` | otomatis | Profil lengkap pengguna (foto, status, dan lainnya). Kosong = menyala bila kolomnya ada; `true` atau `false` memaksanya |
| `LIR_HIDE_SUPERADMIN` | `true` | Akun Superadmin hanya terlihat oleh sesama Superadmin | <!-- superadmin -->
| `LIR_REGISTER_GATE` | `true` | kit mendaftarkan `Gate::before` sehingga hak dari peran kit otomatis berlaku; `false` bila aplikasi punya aturan Gate sendiri |

## Satu sesi dan riwayat login

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_SINGLE_SESSION` | `false` | `true` = satu akun hanya aktif di satu perangkat (admin bisa mengubahnya di Metode Masuk) |
| `LIR_LOGIN_NOTICE` | `true` | Email peringatan ke pemilik akun saat akunnya dipakai masuk dalam keadaan tidak biasa (admin bisa mengubahnya di Metode Masuk) |
| `LIR_LOGIN_NOTICE_DAYS` | `30` | Peringatan dikirim saat akun masuk lagi setelah tidak dipakai selama sekian hari |
| `LIR_LOGIN_NOTICE_NEW_DEVICE` | `true` | Peringatan juga dikirim saat masuk dari jenis perangkat yang belum pernah dipakai akun itu |
| `LIR_LOGIN_HISTORY_DAYS` | `180` | Umur riwayat login dalam hari (0 = disimpan terus) |
| `LIR_GEOIP_URL` | kosong | Layanan lokasi IP, mis. `https://layanan.contoh/json/{ip}`. Kosong = alamat IP tidak dikirim ke mana pun |

## SSO (OpenID Connect)

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_SSO_ENABLED` | `false` | Menyalakan tombol masuk dengan SSO |
| `LIR_SSO_LABEL` | `SSO` | Teks tombol, mis. `Google` |
| `LIR_SSO_ISSUER` | kosong | Alamat penyedia (Google, Microsoft Entra, Keycloak, dan sebagainya) |
| `LIR_SSO_CLIENT_ID` | kosong | Client ID dari penyedia |
| `LIR_SSO_CLIENT_SECRET` | kosong | Client secret dari penyedia. **Rahasia** |
| `LIR_SSO_SCOPES` | `openid email profile` | Scope yang diminta |
| `LIR_SSO_DOMAINS` | kosong | Domain email yang boleh masuk, dipisah koma. Kosong = semua akun yang sudah terdaftar |
| `LIR_SSO_AUTO_CREATE` | `false` | Buat akun otomatis bagi yang belum terdaftar (hanya bila `LIR_SSO_DOMAINS` diisi) |
| `LIR_SSO_REQUIRE_VERIFIED_EMAIL` | `true` | Tolak email yang belum diverifikasi penyedia. Matikan hanya bila Anda paham risikonya |
| `LIR_SSO_ONLY` | `false` | Hanya lewat SSO: kata sandi dan kode email ditutup. Darurat: `php artisan lir-kit:sso-only off` |

## Tampilan

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_THEME_COLOR` | kosong | Warna utama awal, nama (`blue`) atau kode (`#0ea5e9`). Admin mengubahnya di Pengaturan > Desain |

## Perusahaan (multi-tenant) dan langganan

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_TENANTS` | `true` | Satu aplikasi dipakai banyak perusahaan; `false` untuk satu perusahaan tanpa pemilih perusahaan |
| `LIR_TENANTS_ALLOW_CREATE` | `false` | `true` = setiap pengguna boleh membuat perusahaan |
| `LIR_TENANTS_ISOLATE` | `true` | Pengguna, peran, menu, email, dan log audit terpisah per perusahaan |
| `LIR_SUBSCRIPTION` | `false` | `true` = langganan per perusahaan (layanan cloud berbayar) |
| `LIR_SUBSCRIPTION_GRACE_DAYS` | `7` | Hari setelah langganan berakhir sebelum data hanya bisa dibaca |
| `LIR_PROOF_DISK` | `local` | Disk **privat** untuk bukti bayar perpanjangan. Jangan disk publik |

## License

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_LICENSE_SERVER_URL` | kosong | Alamat portal license (`https://...`) |
| `LIR_LICENSE_PUBLIC_KEY` | kosong | Kunci publik Ed25519 produk ini (base64) |
| `LIR_LICENSE_ENFORCE` | `false` | `true` = tanpa license yang berlaku, aplikasi baca-saja |
| `LIR_LICENSE_AUTO_CHECK` | `true` | Kit menjadwalkan `lir-kit:license-check` harian (tetap butuh cron `schedule:run`) |

## Integrasi

API, webhook, WhatsApp, Telegram, dan pembayaran **tidak dinyalakan lewat `.env`**: masing-masing punya hak sendiri di editor peran, dan pengaturannya
milik tiap perusahaan (diisi di Pengaturan > Integrasi). Yang ada di `.env` hanya penyetelan teknisnya:

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_API_PREFIX` | `lir-api/v1` | Awalan alamat API bawaan kit |
| `LIR_API_RATE_LIMIT` | `60` | Permintaan per menit untuk tiap token API |
| `LIR_WEBHOOKS_QUEUE` | kosong | Nama antrean pengirim webhook. Kosong = antrean bawaan. Pakai antrean sungguhan di server |
| `LIR_WEBHOOKS_ALLOW_PRIVATE` | `false` | Boleh mengirim ke alamat jaringan lokal atau `http`. **Hanya untuk development** |

## Notifikasi lonceng

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_NOTIFY_REALTIME` | `false` | Lonceng menyala seketika lewat Laravel Reverb (WebSocket): event `notice.sent` di kanal privat `lir-kit.user.{id}`. Butuh `laravel/reverb`, `php artisan install:broadcasting --reverb`, `BROADCAST_CONNECTION=reverb` dan `REVERB_*`, proses `reverb:start`, serta `window.Echo` di frontend ([REFERENSI](REFERENSI.md) bagian 4i). Mati = lonceng bertanya sendiri tiap 60 detik, tanpa paket atau proses tambahan |

## Antrean dan jadwal

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `LIR_MONITOR_RECORD` | `true` | Catat tiap job antrean dan tugas terjadwal untuk halaman Antrean & Jadwal. Matikan bila halaman itu tidak dipakai |
