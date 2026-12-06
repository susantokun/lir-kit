# lir-kit

Paket Laravel + Inertia + React yang berisi tiga fitur siap pakai:

1. **Login tanpa kata sandi (email + OTP)** yang bisa diatur: kata sandi saja, kode email saja, atau keduanya.
   Kode disimpan ter-hash, sekali pakai, kedaluwarsa, dibatasi percobaan, dan tidak membocorkan apakah email terdaftar.
2. **Email pengirim dari UI**: server SMTP, alamat pengirim, kata sandi terenkripsi, tombol kirim email uji, dan
   **template email kode** (subjek + isi) yang bisa diubah, dengan layout HTML yang sudah rapi.
3. **Editor menu sidebar**: ganti judul dan ikon, ubah urutan, sembunyikan, tambah tautan atau folder sendiri
   (sampai tiga level) serta bagian menu baru, per tenant bila aplikasi Anda multi-tenant.

## Pasang proyek baru (satu perintah)

```bash
laravel new nama-proyek --using=susantokun/lir-starter --database=sqlite --pest --npm --boost --no-interaction
cd nama-proyek
composer run dev
```

Buka `/login`, masuk dengan `superadmin@example.com` / `password` (hanya saat `APP_ENV=local`; **hapus akun demo sebelum dipakai sungguhan**).

- Tidak ada pertanyaan sama sekali. Tidak mau Laravel Boost: ganti `--boost` dengan `--no-boost`. Pertanyaan Boost milik `laravel new`, jadi hanya bisa dilewati dengan opsi ini.
- Mau MySQL (`--database=mysql`): **buat databasenya dulu, sebelum `laravel new`**. Namanya nama folder dengan `-` menjadi `_` (proyek `nama-proyek`: `CREATE DATABASE nama_proyek`); tanpa itu muncul `Unknown database`. Setelah terpasang jalankan `php artisan db:seed`, karena data awal dari pemasangan masuk ke SQLite. Database belum sempat dibuat: buat sekarang, lalu `php artisan migrate` dan `php artisan db:seed`.

Lupa perintahnya? Buka [contekan cara pakai](docs/CARA_PAKAI.md): mengembangkan kit, merilis, memasang, dan memperbarui.

Di kode kit, teks sumber ditulis Bahasa Indonesia (`__()` dan `t()`); terjemahan Inggris ikut dikirim, dan tiap pengguna bisa memilih bahasanya sendiri (bagian 6e).

## Isi paket

| Bagian | Lokasi | Cara sampai ke aplikasi |
|---|---|---|
| Backend (rute, controller, model, migrasi, notifikasi, layanan) | `src/`, `routes/`, `database/` | otomatis (service provider + `composer update`) |
| Konfigurasi | `config/lir-kit.php` | `vendor:publish --tag=lir-kit-config` |
| Layout email | `resources/views/mail` | otomatis; salin bila ingin mengubah: `--tag=lir-kit-views` |
| Pesan Laravel dan Fortify berbahasa Indonesia | `lang/id`, `lang/id.json` | `--tag=lir-kit-lang` (sudah ikut di `--fresh`) |
| Komponen dan layout React (shell, layout auth, kartu pengaturan) | `resources/js` | disalin ke `resources/js/lir-kit` dengan `--tag=lir-kit-js` (boleh ditimpa saat update) |
| **Starter** (halaman auth, layout aplikasi, menu, merek) | `stubs/starter` | diterbitkan **sekali** dengan `--tag=lir-kit-starter`; setelah itu milik proyek Anda |

## Syarat

PHP 8.3+, Laravel 12/13, Inertia (React), Tailwind v4, paket npm `@base-ui/react`, `class-variance-authority`, `clsx`, `tailwind-merge`, `lucide-react`,
dan `react-day-picker`, serta `cn()` di `@/lib/utils` (bawaan `shadcn init`). `php artisan lir-kit:install` menyebut yang belum ada.

**Komponen UI milik kit.** Kit membawa komponen dasarnya sendiri di `@/lir-kit/ui/*` (`button`, `card`, `field`, `input`, `dropdown-menu`, `dialog`, `sidebar`, `table`,
`calendar`, `help-tip`, dan lainnya): berbasis shadcn/ui Base UI (base-nova) dengan ukuran dan gaya yang sudah disesuaikan. Layar kit, halaman starter, dan halaman aplikasi
memakai komponen yang sama, jadi tampilannya seragam:

```tsx
import { Button } from '@/lir-kit/ui/button';
import { Field, FieldLabel } from '@/lir-kit/ui/field';
```

Komponen ini ikut diperbarui lewat `vendor:publish --tag=lir-kit-js --force`. `@/components/ui` milik proyek tidak dipakai kit; komponen shadcn yang belum ada di kit
(mis. `select`) tetap bisa dipasang ke sana dengan `npx shadcn@latest add <nama>`. Untuk starter dengan **teams** (SaaS), ikuti [panduan penerapan](docs/PENERAPAN.md) bagian C.

**Isian formulir.** Beri `required` atau `aria-required` pada kontrol di dalam `<Field>`: tanda `*` merah muncul di labelnya (untuk `SearchSelect` dan `DatePicker` pakai prop `required`). Tanggal memakai `DatePicker` / `DateTimePicker` (`@/lir-kit/date-picker`, nilai `yyyy-mm-dd`), dan pratinjau gambar bisa dibungkus `ImageZoom` (`@/lir-kit/image-zoom`) agar bisa diperbesar.

**Notifikasi.** Lonceng di bilah atas (`NotificationBell`, dipasang starter di `headerActions`). Kit sudah mengirim notifikasi untuk undangan, keanggotaan, langganan, keamanan akun, license, dan log audit. Untuk kejadian aplikasi Anda: `LirKit::notify($userId, 'Tagihan baru', 'Tagihan :number menunggu.', '/tagihan', ['number' => 'INV-1'])`. Pengingat harian (`lir-kit:notify`) butuh scheduler (`php artisan schedule:work` atau cron). Matikan dengan `features.notifications`.

## 0. Proyek baru dari nol

Buat aplikasi Laravel **tanpa starter kit**, lalu biarkan kit memasang semuanya: Inertia, React, Tailwind v4, shadcn **Base UI** (tanpa Radix), Fortify (daftar, masuk, lupa kata sandi, verifikasi email, 2FA), dashboard, dan halaman pengaturan.

```bash
laravel new nama-proyek          # starter kit: no
cd nama-proyek
git init && git add -A && git commit -m "Chore: laravel baru"
composer require susantokun/lir-kit
php artisan lir-kit:install --fresh
```

Hasilnya mengikuti playground: masuk dengan email atau username memakai kata sandi (kode email bisa dinyalakan dari layar pengaturan), foto profil, dan huruf Geist. Pendaftaran umum tertutup: halaman masuk meminta menghubungi administrator.

Lalu `composer run dev` dan buka `/login`. Saat `APP_ENV=local` ada akun demo `superadmin@example.com` / `password` (Superadmin), serta peran awal **Admin** dan **Anggota** beserta akun contoh `admin@`, `member@`, dan `nonaktif@example.com` (kata sandi sama). Halaman masuk hanya menampilkan akun Admin dan Member. **Hapus semua akun `@example.com` itu sebelum aplikasi dipakai sungguhan**; `--no-demo` bila tidak mau.
Rincian dan batasannya ada di [panduan penerapan](docs/PENERAPAN.md) bagian D. Proyek yang sudah berjalan **jangan** memakai `--fresh`.

## 1. Pasang

Paket ada di Packagist, jadi cukup:

```bash
composer require susantokun/lir-kit
php artisan migrate
php artisan vendor:publish --tag=lir-kit-config
php artisan vendor:publish --tag=lir-kit-js
```

`migrate` membuat tabel berawalan `lir_` (instalasi `--fresh` memakai nama tanpa awalan; semua nama bisa diubah di config `tables`): `lir_login_codes`, `lir_settings`, `lir_menu_settings`, ditambah `lir_roles`, `lir_role_permissions`, `lir_role_user` (peran), `lir_user_preferences` (bahasa pilihan), `lir_sso_identities` (tautan akun SSO), `lir_user_sessions` dan `lir_login_history` (sesi dan riwayat login).

## 1a. Pilih bagian yang dipakai (opsional)

Secara bawaan semua bagian aktif. Bila hanya butuh sebagian, jalankan installer, atau ubah `features` di `config/lir-kit.php`:

```bash
php artisan lir-kit:install                                    # pilih lewat daftar, bisa diulang untuk mengubah pilihan
php artisan lir-kit:install --only=otp,audit --starter         # tanpa tanya (untuk skrip dan CI); --all untuk semuanya
```

| Bagian | Isi | Catatan |
|---|---|---|
| `otp` | login kode email dan pengaturan metode masuk | butuh `mail` (ikut dinyalakan otomatis) |
| `mail` | email pengirim dan template email | saat mati, `MAIL_*` di `.env` tidak ditimpa |
| `menu` | editor menu sidebar | |
| `access` | pengguna, peran, hak akses | perintah `lir-kit:grant` |
| `audit` | log audit tahan-ubah | perintah `lir-kit:audit-verify`; mati = aksi hanya masuk `Log::info` |
| `site` | nama, logo, favicon | |
| `license` | license aplikasi | perintah `lir-kit:license-check`; tetap tidak membatasi apa pun sebelum `license.enforce` |
| `locale` | pilihan bahasa per pengguna | tidak mengubah apa pun sebelum ada yang memilih bahasa (bagian 6e) |
| `sso` | masuk dengan SSO (OpenID Connect) | tombolnya tersembunyi sampai diatur (bagian 4a) |
| `sessions` | sesi aktif, riwayat login, dan satu sesi per akun | riwayat dicatat setelah `migrate`; satu sesi mati sampai dinyalakan (bagian 4b) |
| `design` | desain aplikasi (warna, huruf, sudut, sidebar, halaman masuk) di Pengaturan > Desain | warna dari `design.color` saat pemasangan tetap berlaku walau bagiannya mati (bagian 6f) |
| `health` | kesiapan sistem di Pengaturan > Sistem > Kesiapan Sistem | perintah `lir-kit:doctor` (bagian 6g) |

Bagian yang dimatikan **tidak mendaftarkan rute dan perintah artisan** (jawabannya 404, bukan 403). Menunya hilang di starter bila Anda membagikan prop `features`
(`'features' => fn () => \Lir\Kit\LirKit::features()` di middleware Inertia); tanpa prop itu semua menu tampil. Mode "OTP saja" yang pernah tersimpan diabaikan bila `otp` dimatikan.
Tabel `lir_*` tetap dibuat oleh `migrate` walau bagiannya mati (kosong dan tidak berbahaya). Installer: menulis `features`, menjalankan `migrate` (kecuali `--no-migrate`),
menyalin komponen React (kecuali `--no-js`), dan dengan `--starter` menyalin hanya halaman starter milik bagian yang dipilih (berkas yang ada tidak ditimpa tanpa `--force`).
Proyek yang sudah berjalan tidak perlu apa-apa: tanpa `features`, semuanya tetap aktif seperti sebelumnya.

## 1b. Pasang starter (UI siap pakai, opsional tetapi disarankan)

Starter memberi proyek baru tampilan lengkap seperti aplikasi jadi: halaman masuk berpanel merek, lupa dan atur ulang kata sandi, tantangan 2FA,
verifikasi email, serta kerangka aplikasi (sidebar tiga level yang bisa diciutkan, bilah atas dengan breadcrumb dan pencarian Ctrl K, menu akun, tema terang/gelap, tampilan ponsel).

```bash
php artisan vendor:publish --tag=lir-kit-js        # komponen dan layout inti: resources/js/lir-kit (diperbarui lewat update)
php artisan vendor:publish --tag=lir-kit-starter   # halaman, layout aplikasi, config merek dan menu: milik Anda
```

Tag `lir-kit-starter` menaruh berkas ini (tidak menimpa berkas yang sudah ada kecuali dengan `--force`; proyek dari starter kit React Laravel
sudah punya sebagian berkas ini, jadi baca peringatan di [panduan penerapan](docs/PENERAPAN.md) langkah A1):

| Berkas | Isi |
|---|---|
| `resources/js/pages/auth/{login,forgot-password,reset-password,two-factor-challenge,verify-email,confirm-password}.tsx` | halaman auth (memanggil URL bawaan Fortify: `/login`, `/forgot-password`, `/reset-password`, `/two-factor-challenge`, `/email/verification-notification`, `/user/confirm-password`) |
| `resources/js/pages/settings/{login-method,mail,menu,profile,security,appearance}.tsx` | halaman pengaturan: metode masuk, email pengirim dan template, editor menu, profil, keamanan (kata sandi dan 2FA), tema |
| `resources/js/layouts/app-layout.tsx`, `settings-page.tsx` | bingkai halaman: `<AppLayout title="...">`, dan `<SettingsPage title="...">` untuk halaman pengaturan (menu samping dari folder menu yang memuatnya) |
| `resources/js/config/brand.ts` | nama aplikasi dan teks panel kiri halaman masuk |
| `resources/js/config/nav.ts` | menu aplikasi (tiga level); satu baris per halaman |
| `resources/js/config/account.ts` | alamat yang dipakai halaman Profil dan Keamanan (bawaan rute Fortify; installer menyesuaikannya dengan rute starter Laravel) |
| `routes/lir-kit-pages.php` | rute halaman pengaturan, pengguna, peran, dan audit; panggil dengan `require` dari `routes/web.php` |
| `resources/css/lir-kit-starter.css` | animasi panel masuk; `@import` dari `app.css` Anda |

Halaman profil dan keamanan memakai alamat di `config/account.ts`, dan 2FA memanggil endpoint Fortify (`/user/two-factor-*`); bagikan prop `twoFactor: { enabled, pending }` ke halaman (mis. di middleware Inertia). Halaman pengaturan kit (metode masuk, email, menu) tetap memerlukan ability `lir-kit.manage` di server.

Halaman Inertia dipetakan dari `resources/js/pages`, jadi di Laravel Fortify cukup `Fortify::loginView(fn () => Inertia::render('auth/login', LirKit::loginProps(request())))` dan seterusnya.
Pembagian tugasnya: **layout dan komponen inti ada di paket** (`@/lir-kit/layouts/app-shell`, `auth-split-layout`, `shell/*`) dan ikut diperbarui; **halaman dan konfigurasi ada di proyek Anda** dan boleh diubah bebas.
Kerangka menerima merek, menu, pengguna, dan slot (`sidebarHeader`, `headerActions`, `userMenuExtra`, `toaster`, `onSearch`) lewat props, jadi fitur khusus aplikasi (pilih perusahaan, notifikasi) dipasang di `app-layout.tsx` tanpa mengubah kit.

## 1c. Pengguna, peran, dan hak akses (opsional)

Kit membawa layar **Pengguna** (cari, undang, ubah, nonaktifkan, hapus) dan **Peran** (kumpulan hak akses), lengkap dengan komponen `UsersPanel`/`RolesPanel` dan halaman starter `pages/access/{users,roles}.tsx`. Setelah `php artisan migrate` (membuat `lir_roles`, `lir_role_permissions`, `lir_role_user`):

1. **Daftarkan hak akses aplikasi** di `config/lir-kit.php`. Kunci hak akses sama dengan nama ability Gate:
   ```php
   'users_ability' => 'lir-kit.users',
   'roles_ability' => 'lir-kit.roles',
   'permissions' => ['Laporan' => ['laporan.lihat' => 'Melihat laporan']],
   'register_gate' => true,   // pemegang hak akses (atau Superadmin) otomatis lolos ability itu
   ```
   Tanpa `register_gate`, panggil `$user->hasLirPermission('laporan.lihat')` (trait `Lir\Kit\Concerns\HasLirRoles` di model User) dari Gate Anda sendiri.
2. **Buat Superadmin pertama** dari terminal: `php artisan lir-kit:grant email@anda.co.id` (peran `superadmin` bawaan memegang semua hak akses dan tidak bisa diubah).
3. **Bagikan hak akses ke halaman** supaya menu menyembunyikan yang tidak boleh dibuka: `'menuPermissions' => fn () => \Lir\Kit\LirKit::permissions($request->user())` di middleware Inertia (dan `auth.user.id`). `config/nav.ts` starter memetakan halaman ke hak akses lewat `REQUIRES`.
   (Nama lama `permissions` masih dibaca starter, tetapi bisa tertimpa prop halaman bernama sama.) Bila bagian `access` dimatikan, daftar ini berisi izin yang diloloskan Gate aplikasi.

Pengguna tetap milik aplikasi: kit membacanya lewat `Lir\Kit\Contracts\UserDirectory` (bawaan: model Eloquent di `user_model` dengan kolom `name`, `email`, dan `status` bila ada). Ikat implementasi sendiri bila pengguna Anda hidup di tempat lain. Undangan mengirim email berisi tautan masuk; bila masuk dengan kode email aktif, pengguna cukup memakai kode, jika tidak email membawa tautan atur kata sandi (rute `password.reset` milik aplikasi). Peran dipisah per perusahaan (bagian 4e) atau mengikuti `tenant_resolver`; Superadmin terakhir dan akun yang sedang dipakai tidak bisa dihapus atau dinonaktifkan.

Saat menambah pengguna ada pilihan **Email langsung terverifikasi**. Menu baris **Atur ulang kata sandi** menetapkan kata sandi baru untuk orang lain: sesi yang dicatat kit (dan sesi driver `database`) diakhiri, dan kejadiannya masuk Log Audit tanpa kata sandinya. Kata sandi sendiri diganti dari halaman Keamanan; kata sandi Superadmin hanya bisa diatur ulang oleh Superadmin.

## 2. Beri izin (wajib)

Semua layar pengaturan dijaga ability `lir-kit.manage`. **Tanpa definisi, semuanya tertutup (403)**. Di `AppServiceProvider::boot()`:

```php
// Sesuaikan syaratnya dengan aplikasi Anda, atau pakai peran bawaan kit (`register_gate`, bagian 1c).
Gate::define('lir-kit.manage', fn ($user) => $user->email === 'admin@perusahaan.co.id');
```

## 3. Hubungkan ke aturan aplikasi (opsional tapi disarankan)

Kit bekerja apa adanya, tetapi aplikasi Anda mungkin punya aturan sendiri: akun nonaktif, SSO wajib, satu sesi
per orang, 2FA, riwayat login, audit. Buat satu kelas yang mengimplementasikan `Lir\Kit\Contracts\LoginHooks`:

```php
class AppLoginHooks implements LoginHooks
{
    public function canReceiveCode(Authenticatable $user): bool { return $user->isActive() && ! $user->mustUseSso(); }
    public function sessionConflict(Authenticatable $user): ?array { /* ['ip','device','location','last_activity'] atau null */ }
    public function requiresSecondFactor(Authenticatable $user): bool { return $user->two_factor_confirmed_at !== null; }
    public function signedIn(Authenticatable $user): void { /* akhiri sesi lain, catat login terakhir */ }
    public function recordLogin(string $event, ?Authenticatable $user, ?string $identifier, ?string $detail): void { /* riwayat login */ }
    public function audit(string $action, ?Authenticatable $actor, mixed $before = null, mixed $after = null): void { /* log audit */ }
}

// AppServiceProvider::register()
$this->app->bind(\Lir\Kit\Contracts\LoginHooks::class, AppLoginHooks::class);
```

Pengaturan lain di `config/lir-kit.php`: `menu_ability`, `mail_ability`, dan `audit_ability` (izin terpisah untuk editor menu, Email, dan Log audit; aplikasi `--fresh` sudah memisahkannya, dan menaruh hak akses aplikasi di `config/permissions.php`), `user_model`, `guard`, `login_route`, `two_factor_route`, `redirect_after_login`,
`tenant_resolver` (mis. `fn () => app(CurrentCompany::class)->id()`), dan `menu_locked`.

## 4. Pakai login OTP

**Server.** Di tempat Anda merender halaman login, gabungkan props kit; dan tutup form kata sandi saat mode "OTP saja":

```php
Inertia::render('auth/login', [/* props Anda */] + \Lir\Kit\LirKit::loginProps($request));
```

Middleware `lir.password-allowed` (alias dari kit) menutup login kata sandi bila admin memilih "OTP saja". Pasang di rute POST login Anda;
dengan Fortify, tambahkan `Lir\Kit\Http\Middleware\EnsurePasswordLoginAllowed::class` paling awal di `Fortify::authenticateThrough()`.

**React.** Di halaman login Anda:

```tsx
import { OtpLoginForm } from '@/lir-kit/otp-login-form';

const { loginMode, otpEmail, otpLength, resendIn, devCode } = usePage().props;
const showOtp = loginMode === 'otp' || (loginMode === 'both' && (chooseOtp || !!otpEmail));

{showOtp
    ? <OtpLoginForm otpEmail={otpEmail} length={otpLength} resendIn={resendIn} devCode={devCode} />
    : /* form kata sandi Anda */}
{loginMode === 'both' && <Button onClick={() => setChooseOtp(!chooseOtp)}>…</Button>}
```

Rute yang dipakai (sudah terdaftar kit): `POST /login/otp/send|verify|resend|cancel`.
Saat `APP_ENV=local`, kode juga ditampilkan di halaman (matikan dengan `LIR_SHOW_CODE_LOCALLY=false`). Di environment lain tidak pernah.

## 4a. Masuk dengan SSO (OpenID Connect)

Untuk Google, Microsoft Entra, Keycloak, Okta, Authentik, dan penyedia OpenID Connect lain. **SAML tidak didukung.** Tanpa dependensi tambahan.

1. Jalankan `php artisan migrate`.
2. Di penyedia, buat aplikasi web (confidential client) dan daftarkan **redirect URI**: `{APP_URL}/login/sso/callback`, sama persis. Alamat ini juga tampil di layar pengaturan.
3. Isi pengaturan di **Pengaturan > Metode Masuk** (`<SsoSettingsCard />` dari `@/lir-kit/sso-settings-card`) atau di `.env`:

```dotenv
LIR_SSO_ENABLED=true
LIR_SSO_LABEL=Perusahaan
LIR_SSO_ISSUER=https://sso.perusahaan.co.id/realms/utama
LIR_SSO_CLIENT_ID=aplikasi-saya
LIR_SSO_CLIENT_SECRET=
LIR_SSO_SCOPES="openid email profile"
LIR_SSO_DOMAINS=perusahaan.co.id
LIR_SSO_AUTO_CREATE=false
LIR_SSO_REQUIRE_VERIFIED_EMAIL=true
```

Setelah disimpan di layar, isian layar yang dipakai (kecuali Client Secret: bila belum diisi di layar, yang di `.env` tetap dipakai). Client Secret disimpan terenkripsi.

| Penyedia | Issuer |
|---|---|
| Google | `https://accounts.google.com` |
| Microsoft Entra (satu tenant) | `https://login.microsoftonline.com/{tenant-id}/v2.0` |
| Keycloak | `https://host/realms/{realm}` |
| Okta | `https://{nama}.okta.com` |

4. Tampilkan tombolnya. Starter sudah memakainya; halaman masuk buatan sendiri:

```tsx
import { SsoLogin } from '@/lir-kit/sso-login';

const { ssoLogin, ssoConflict } = usePage().props; // dari LirKit::loginProps()

<SsoLogin ssoLogin={ssoLogin} ssoConflict={ssoConflict} />
```

**Siapa yang bisa masuk:**

- Bawaannya **hanya akun yang sudah terdaftar**, dicocokkan lewat email yang sudah diverifikasi penyedia. Setelah cocok, akun ditautkan ke ID dari penyedia (`sub`); selanjutnya dicari lewat ID itu, sehingga email yang diganti atau dipakai ulang orang lain tidak bisa mengambil alih akun.
- `LIR_SSO_DOMAINS` membatasi domain email.
- **Buat akun otomatis** hanya bekerja bila domain diisi. Akun baru tidak punya peran. Bila akun baru di aplikasi Anda belum aktif secara bawaan, orang itu ditolak sampai diaktifkan.
- Akun dengan `isActive()` bernilai false ditolak. Untuk aturan sendiri (mis. hanya yang wajib SSO), buat kelas `LoginHooks` Anda juga mengimplementasikan `Lir\Kit\Contracts\SsoHooks` (`canSignInWithSso`). `canReceiveCode` sengaja tidak dipakai di sini.
- 2FA (`requiresSecondFactor`), konfirmasi sesi ganda (`sessionConflict`), dan audit (`masuk_sso`) berlaku sama seperti cara masuk lain.

> **Wajib email terverifikasi** jangan dimatikan, kecuali penyedia tidak mengirim `email_verified` **dan** emailnya dikendalikan organisasi Anda sendiri (mis. Microsoft Entra satu tenant). Selain itu akun bisa diambil alih.

SSO menambah satu cara masuk; cara lain mengikuti **Metode masuk** seperti biasa. Alamat penyedia wajib `https://` (`http://localhost` hanya saat `APP_ENV=local`).
ID token hanya dibaca dari token endpoint lewat TLS dan klaimnya (`iss`, `aud`, `azp`, `exp`, `nonce`, `sub`) diperiksa; alur memakai `state` sekali pakai dan PKCE.

**Hanya lewat SSO.** Nyalakan **Hanya lewat SSO** di kartu SSO (atau `LIR_SSO_ONLY=true` selama pengaturan masih dari `.env`): kata sandi dan kode email ditutup untuk semua orang, apa pun pilihan **Metode masuk**.

- Hanya berlaku selama SSO siap (aktif, issuer, Client ID, dan Client Secret terisi), jadi pengaturan setengah jadi tidak mengunci siapa pun.
- Layar menolak menyalakannya bila Anda sendiri belum pernah masuk lewat SSO.
- `lir.password-allowed` dan `LirKit::attemptLogin()` menolak kata sandi; rute kode email menolak kode. Pesannya: "Masuk hanya bisa lewat {nama tombol}."
- `ssoLogin.only` di `LirKit::loginProps()` bernilai `true`; halaman masuk starter lalu hanya menampilkan tombol SSO (dan pesan bila SSO gagal).
- Undangan pengguna berisi petunjuk masuk lewat SSO, tanpa tautan membuat kata sandi.
- Penyedia bermasalah dan tidak ada yang bisa masuk: `php artisan lir-kit:sso-only off` membuka lagi cara lain (tercatat di log audit). `on` menyalakannya dari terminal.

## 4b. Riwayat login dan satu sesi per akun

Setelah `php artisan migrate` (tabel `lir_user_sessions` dan `lir_login_history`), kit mencatat setiap login: berhasil, gagal, keluar, dan sesi yang diakhiri, lengkap dengan perangkat, alamat IP, dan waktunya.
Bekerja dengan driver sesi apa pun.

| Layar | Komponen | Starter |
|---|---|---|
| Riwayat akun sendiri | `<OwnLoginHistory />` dari `@/lir-kit/login-history` | `pages/settings/security.tsx` |
| Riwayat pengguna lain (ability `users_ability`) | menu **Riwayat login** di layar Pengguna | sudah ada di `UsersPanel` |
| Saklar satu sesi per akun (ability `lir-kit.manage`) | `<SessionPolicyCard />` dari `@/lir-kit/session-policy-card` | `pages/settings/login-method.tsx` |

**Satu sesi per akun** (mati secara bawaan; nyalakan di layar atau `LIR_SINGLE_SESSION=true`): saat akun yang sedang masuk dipakai login lagi, pengguna diminta konfirmasi.
Jika dilanjutkan, sesi lama otomatis berakhir. Pengaturan disimpan per tenant (`tenant_resolver`), dan pengguna di beberapa perusahaan mengikuti **aturan yang paling ketat**.
Daftar perusahaan seorang pengguna diambil dari `user_tenants_resolver` (mis. `fn ($user) => $user->companies()->pluck('companies.id')->all()`); tanpa itu dipakai tenant dari peran kit, lalu tenant saat ini.

- Login dengan kode email dan SSO sudah menanyakan konfirmasi sendiri.
- Login kata sandi perlu middleware `lir.single-session`. Dengan Fortify, taruh `\Lir\Kit\Http\Middleware\EnsureSingleSession::class` di `Fortify::authenticateThrough()`
  **setelah** pembatas percobaan (`EnsureLoginIsNotThrottled`) dan **sebelum** pengalihan 2FA serta percobaan masuk ([PENERAPAN](docs/PENERAPAN.md) langkah A4). Konfirmasi hanya muncul bila email dan kata sandinya benar.
- Halaman masuk perlu `SessionConflictDialog` yang mengirim ulang dengan `takeover: true` (starter sudah memakainya).
- Perangkat yang sesinya diakhiri keluar pada permintaan berikutnya dan diarahkan ke halaman masuk dengan prop `notice = 'replaced'` (ada di `LirKit::loginProps()`).
- Login lewat "ingat saya" mengambil alih tanpa bertanya.

| Config `sessions.*` | `.env` | Bawaan |
|---|---|---|
| `single` | `LIR_SINGLE_SESSION` | `false` |
| `keep_days` (lama riwayat disimpan) | `LIR_LOGIN_HISTORY_DAYS` | `180` |
| `geoip_url` | `LIR_GEOIP_URL` | kosong |

> **Lokasi:** alamat IP lokal tampil sebagai "Jaringan lokal". Nama kota hanya dicari bila `geoip_url` diisi; itu berarti **alamat IP pengguna dikirim ke layanan pihak ketiga**.

Aplikasi yang punya `LoginHooks` sendiri tetap memakai aturannya sendiri untuk konfirmasi sesi. Bila tidak ingin kit mencatat apa pun, setel `features.sessions` ke `false`.

## 4c. Username, nomor telepon, dan ULID

Ketiganya menyala sendiri begitu kolomnya ada di tabel pengguna, tanpa isian `.env`. Untuk mematikan: `LIR_LOGIN_USERNAME=false`, `LIR_USER_PHONE=false`, atau `LIR_USER_ULID=false`. Untuk masuk dengan username:

```bash
php artisan lir-kit:install --username     # atau manual:
php artisan vendor:publish --tag=lir-kit-username && php artisan migrate
```

Lalu tambahkan `username` ke `$fillable` model User bila model Anda memakainya, dan dengan Fortify:

```php
Fortify::authenticateUsing(fn (Request $request) => \Lir\Kit\LirKit::attemptLogin(
    (string) $request->input('email'),
    (string) $request->input('password'),
));
```

Nama field di formulir tetap `email`; isian yang mengandung `@` dibaca sebagai email. `attemptLogin()` juga menolak akun nonaktif.
Field **username** lalu muncul di layar Pengguna dan di Profil; halaman masuk memakai prop `usernameLogin`.
Aturannya 3-40 karakter: huruf kecil, angka, titik, strip, garis bawah, dan unik. Migrasi hanya menambah kolom bila belum ada. Login kode email dan lupa kata sandi tetap memakai email.

**Username bawaan.** Pengguna yang dibuat lewat layar Pengguna tanpa username mendapat username dari emailnya (`sari.w@...` menjadi `sari.w`, lalu `sari.w2` bila sudah dipakai).
Untuk akun yang sudah ada, jalankan sekali:

```bash
php artisan lir-kit:usernames
```

Akun yang dibuat di luar layar itu (halaman daftar atau SSO) belum punya username sampai perintah ini dijalankan lagi.

**Nomor telepon:** `php artisan lir-kit:install --phone` (atau `vendor:publish --tag=lir-kit-phone` lalu `migrate`). Fieldnya muncul di layar Pengguna dan ikut bisa dicari.

**ULID pengguna:** yang terlihat di browser (juga id peran) diganti ULID, sedangkan database tetap berelasi lewat id angka. Aplikasi dari `--fresh` sudah memakainya. Untuk aplikasi yang sudah berjalan:

```bash
php artisan vendor:publish --tag=lir-kit-ulid && php artisan migrate
```

Lalu pasang trait `\Lir\Kit\Concerns\HasLirUlid` di model User, dan di middleware Inertia bagikan `'id' => LirKit::userId($user)` sebagai `auth.user.id` (tanpa ini layar Pengguna tidak mengenali akun Anda sendiri).
Migrasinya menaruh `ulid` setelah `id` dan memindahkan `username` ke belakangnya (urutan kolom hanya di MySQL/MariaDB). Trait itu juga membuat `route()` dan route model binding untuk User memakai ULID, jadi periksa rute Anda sendiri yang masih menerima id angka.

**Di halaman Profil** (starter), keduanya menjadi bagian formulir "Informasi akun" dengan satu tombol Simpan. Untuk halaman profil sendiri:

```tsx
import { AccountFields, useAccountFields } from '@/lir-kit/account-fields';

const extras = useAccountFields();
// di dalam FormGrid: <AccountFields fields={extras} />
// sebelum mengirim formulir Anda: if (await extras.save()) { ... }
```

Kartu terpisah `<UsernameCard />` tetap tersedia.

**Profil lengkap pengguna** (layar Pengguna; foto, tanggal lahir, jenis kelamin, dan biodata juga diisi sendiri di halaman Profil): foto, tanggal lahir, jenis kelamin, biodata, status Diaktifkan/Dinonaktifkan/Ditangguhkan/Diblokir beserta alasannya, kata sandi, dan tanda email terverifikasi. Aplikasi dari `--fresh` sudah memakainya. Untuk aplikasi yang sudah berjalan:

```bash
php artisan vendor:publish --tag=lir-kit-profile && php artisan migrate
```

Lalu terbitkan ulang JS; profil lengkap menyala sendiri karena kolomnya sudah ada (`LIR_USER_PROFILE=false` mematikannya). Field hanya muncul bila kolomnya ada. Akun yang dinonaktifkan, diblokir, atau masih ditangguhkan ditolak oleh `LirKit::attemptLogin()`, kode email, dan SSO; sesinya diakhiri. `LoginHooks` buatan sendiri tetap memakai aturannya (pakai `\Lir\Kit\Support\AccountStatus::allows($user)`). Foto disimpan di disk `profile.disk` (bawaan `local`, tidak publik).

## 4d. Sembunyikan Superadmin

Aktif secara bawaan (config `hide_superadmin`): akun developer atau akun di belakang layar tidak terlihat oleh yang lain. Setel `LIR_HIDE_SUPERADMIN=false` bila Superadmin boleh terlihat semua orang.
Bagi yang **bukan** Superadmin:

- pengguna Superadmin tidak muncul di daftar, pencarian, filter, dan angka ringkasan; alamat langsungnya menjawab 404, termasuk riwayat loginnya;
- peran Superadmin tidak muncul dan tidak bisa diberikan, diubah, atau dicabut;
- Log Audit (daftar, filter, dan ekspor) tidak memuat aksi mereka maupun catatan tentang mereka.

Superadmin tetap melihat semuanya. Di layar buatan aplikasi sendiri, pakai `\Lir\Kit\LirKit::hiddenUserIds($viewer)` untuk menyaring.
Batasannya: validasi "email sudah dipakai" masih bisa menandakan bahwa sebuah alamat terdaftar, dan log server atau tabel milik aplikasi tidak ikut disaring.

## 4e. Perusahaan (multi-tenant / SaaS)

Mati secara bawaan; aplikasi dari `--fresh` sudah menyalakannya, **tanpa langganan** (`LIR_SUBSCRIPTION=false`).

| Dipakai untuk | `LIR_TENANTS` | `LIR_SUBSCRIPTION` | `LIR_LICENSE_ENFORCE` |
|---|---|---|---|
| Cloud di server Anda (pelanggan berlangganan) | `true` | `true` | `false` |
| Dipasang di server pelanggan (on-premise) | `true` | `false` | `true` |

Dengan `LIR_SUBSCRIPTION=false` menu, halaman, dan isian Langganan hilang, dan tanggal berakhir, batas user, serta paket perusahaan yang masih tersimpan tidak diberlakukan; yang membatasi hanya license (isi `max_companies` di sana, dan hitung MAIN).

**Perusahaan utama** bernama MAIN (slug `main`). Akun yang belum punya perusahaan otomatis masuk ke sana (Superadmin sebagai Pemilik); matikan dengan `tenants.join_main = false`.
**Hanya Superadmin** yang membuat dan menghapus perusahaan (MAIN tidak bisa dihapus). `LIR_TENANTS_ALLOW_CREATE=true` membuka pembuatan untuk semua pengguna.
Pengalih di sidebar hanya menampilkan nama bila orang itu cuma punya satu perusahaan dan tidak boleh membuat yang baru.

| Tingkat | Boleh |
|---|---|
| Pemilik | semua yang boleh Admin, menetapkan Pemilik lain, menonaktifkan perusahaan |
| Admin | mengganti nama, mengundang dan mengeluarkan anggota (bukan Pemilik), mengajukan perpanjangan |
| Anggota | memakai perusahaan itu sesuai perannya, dan keluar sendiri (lewat API) |

Superadmin mengelola semua perusahaan.

**Anggota.** Halaman perusahaan hanya menampilkan Pemilik dan Admin. Anggota biasa dicari di sana untuk diangkat, atau diatur di Akses > Pengguna. Anggota biasa tidak bisa membuka halaman Perusahaan: rutenya dijaga middleware `lir.company-manager` (lihat `routes/lir-kit-pages.php`).

**Undangan.** Anggota baru diundang lewat email dari halaman perusahaan (`/settings/companies/{slug}`). Tautannya berlaku `invite_days` hari (bawaan 7), dan orang itu baru menjadi anggota setelah menerimanya; yang belum punya akun membuatnya di halaman itu. Jawaban untuk email terdaftar dan tidak terdaftar sama. Perlu email yang bisa terkirim.

**Semuanya per perusahaan.** Dengan perusahaan menyala (`tenants.isolate`, bawaan `true`):

| Per perusahaan | Seluruh aplikasi, diatur dari MAIN | Hanya Superadmin |
|---|---|---|
| daftar Pengguna, Peran dan hak akses | Metode masuk, isi email kode masuk, aturan sesi, SSO | kesiapan sistem |
| susunan Menu | Situs: identitas aplikasi, termasuk halaman masuk | verifikasi integritas log audit |
| server dan alamat pengirim email | Desain aplikasi dan halaman masuk | membuat dan menghapus perusahaan |
| identitas (halaman detail Perusahaan) dan Desain | server email aplikasi | |
| Log audit (hanya kejadian di perusahaan itu) | License | |

- **MAIN mewakili aplikasi.** Kolom tengah diatur Superadmin dan, di MAIN, pemegang haknya: **Kelola pengaturan** untuk metode masuk, SSO, aturan sesi, Situs, dan License; **Mengatur desain** / **Mengatur email** untuk desain dan email. Pemilik dan Admin MAIN memegang semuanya. Untuk pemasangan on-premise satu perusahaan, cukup pakai MAIN dan ganti namanya. Perubahan oleh selain Superadmin tercatat di log audit MAIN.
- **Wajib `LIR_REGISTER_GATE=true`** (aplikasi `--fresh` sudah begitu). Tanpa itu peran perusahaan dan tingkat Pemilik/Admin tidak membuka ability apa pun.
- Pemilik dan Admin perusahaan otomatis memegang ability pengaturan, pengguna, peran, menu, email, desain, dan log audit **di perusahaannya**, apa pun centang perannya. Anggota hanya mendapat yang diberikan perannya.
- Perusahaan baru mendapat salinan peran yang dibuat di luar perusahaan (mis. dari seeder); bila tidak ada, peran **Admin** dan **Anggota** tanpa hak akses. Peran Superadmin tetap satu, dan hanya Superadmin yang bisa memberikannya.
- **Tambah pengguna** memasukkan orang ke perusahaan yang sedang dipakai. Email yang sudah punya akun tidak ditambahkan langsung, melainkan dikirimi undangan.
- Akun yang juga dipakai perusahaan lain (atau milik Superadmin, atau tingkatnya di atas Anda) hanya bisa diatur perannya: nama, email, kata sandi, foto, status, dan riwayat masuknya tidak. "Hapus" hanya mengeluarkannya dari perusahaan.
- **Identitas perusahaan.** Nama, slug URL, logo, favicon, deskripsi singkat, dan email kontak diatur di halaman detail Perusahaan oleh Pemilik atau Admin-nya; slug hanya oleh Pemilik atau Superadmin, karena tautan lama jadi tidak berlaku. Semua itu data milik perusahaan: nama, deskripsi, dan logo yang tampil di aplikasi tetap dari Pengaturan > Situs, perusahaan mana pun yang dipakai. Favicon di tab peramban memakai milik perusahaan yang sedang dipakai, atau milik Pengaturan > Situs bila perusahaan itu belum punya. Untuk dokumen milik perusahaan (mis. kop surat) baca dengan `app(\Lir\Kit\Services\SiteSettings::class)->presentFor($company)`. Logo perusahaan juga tampil di halaman undangannya. Desain tetap per perusahaan, mengikuti aplikasi sebelum diisi.
- Server email perusahaan (selain MAIN) dipakai untuk email aplikasi yang dikirim saat membuka halaman `/{perusahaan}/...`. Kode masuk, undangan, dan email dari antrean tetap lewat server aplikasi. Alamatnya harus publik, port 25, 465, 587, atau 2525.
- Perusahaan utama MAIN mewarisi peran dan menu yang sudah ada sebelumnya, dan akun yang belum punya perusahaan dimasukkan ke sana.
- Dari terminal: `php artisan lir-kit:grant email peran --company=slug` (tanpa `--company` memakai MAIN). Peran `superadmin` tidak memakai perusahaan.
- **Ability milik aplikasi Anda.** Admin perusahaan memegang `lir-kit.manage` di perusahaannya, jadi jangan pakai ability itu untuk halaman yang menyangkut seluruh aplikasi. Jaga halaman seperti itu dengan middleware `lir.platform` (hanya Superadmin) atau `lir.platform:main` (juga yang bekerja di MAIN), atau `app(\Lir\Kit\Services\Tenancy::class)->runsPlatform($user)` / `runsApplication($user)`.
- Rute `/lir-kit/...` memakai perusahaan yang terakhir dibuka di sesi itu. Dua tab dengan perusahaan berbeda: muat ulang tab sebelum menyimpan.
- `LIR_TENANTS_ISOLATE=false` mengembalikan satu daftar pengguna, peran, dan pengaturan untuk semua perusahaan. Aplikasi dengan `tenant_resolver` sendiri tidak berubah.

**Alamat halaman.** Halaman milik perusahaan, termasuk Akses dan Pengaturan, beralamat `/{perusahaan}/...`; yang bukan anggota ditolak (403). `routes/lir-kit-pages.php` sudah mendaftarkannya begitu dan mengalihkan alamat lama. Halaman akun (profil, keamanan, tampilan) tanpa awalan. Halaman Anda sendiri:

```php
Route::middleware(['auth', 'verified', 'lir.tenant'])->prefix('{company}')->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('company.dashboard');
});
```

Daftarkan alamatnya (tanpa awalan) di `COMPANY_PAGES` pada `config/nav.ts`; layout starter menambahkan slug perusahaan yang dipakai. Di PHP, `LirKit::companySlug()` memberi slug itu.

**Langganan** per perusahaan (halaman Pengaturan > Sistem > Langganan untuk Pemilik dan Admin):

- Superadmin mengisi paket, tanggal berakhir, dan batas user di halaman perusahaan. Kosong berarti tanpa batas. Batas user menghitung anggota dan undangan yang masih berlaku.
- Setelah berakhir ada masa tenggang (`LIR_SUBSCRIPTION_GRACE_DAYS`, bawaan 7), lalu perusahaan itu **baca-saja** pada rute ber-middleware `lir.tenant` dan pada layar kit (pengguna, peran, menu, email, anggota, undangan). Mengeluarkan orang dan mengajukan perpanjangan tetap bisa; Superadmin tidak dibatasi di layar kit. Rute aplikasi sendiri di luar `/{perusahaan}/` yang mengubah data perusahaan bisa memakai `lir.company-writable`.
- Pemilik atau Admin mengajukan perpanjangan; Superadmin menyetujui atau menolaknya di halaman Perusahaan. Persetujuan menambah bulan dari tanggal berakhir (atau hari ini bila sudah lewat). Tidak ada pembayaran otomatis.
- Paket diatur di config; `modules` null berarti semua modul, dan `LirKit::companyAllows('SALES.invoice')` memeriksa paket **dan** license instalasi:

```php
'packages' => [
    'basic' => ['name' => 'Basic', 'modules' => ['SALES']],
    'pro' => ['name' => 'Pro', 'modules' => null],
],
```

License instalasi (bagian 6d) tetap terpisah; `max_companies` di license membatasi jumlah perusahaan.

**Memisahkan data aplikasi.** Beri tabel kolom `tenant_id`, lalu:

```php
class Invoice extends Model
{
    use \Lir\Kit\Concerns\BelongsToTenant;
}
```

Query hanya melihat baris perusahaan aktif, dan baris baru otomatis masuk ke sana. Tanpa perusahaan aktif tidak ada baris yang terlihat dan membuat baris melempar `LogicException`. Di antrean atau perintah artisan pakai `LirKit::actingAsTenant($id, fn () => ...)`. Query lewat `DB::table()` **tidak** tersaring.

Untuk rute: middleware `lir.tenant`, serta `can:lir-kit.tenant.admin` atau `can:lir-kit.tenant.owner`.

**Untuk aplikasi yang sudah berjalan:** `php artisan migrate`, `LIR_TENANTS=true`, `LIR_REGISTER_GATE=true`, terbitkan ulang JS, lalu salin dari starter: `routes/lir-kit-pages.php`, `layouts/app-layout.tsx`, `config/nav.ts`, dan halaman `settings/mail`, `settings/companies`, `settings/company`, `settings/subscription`. Bagikan di middleware Inertia (pakai closure, agar dihitung setelah perusahaan di alamat dibuka):

```php
'features' => fn () => \Lir\Kit\LirKit::features(),
'tenancy' => fn () => \Lir\Kit\LirKit::tenancy($request->user()),
'subscription' => fn () => $request->user() ? \Lir\Kit\LirKit::subscription() : null,
'menuPermissions' => fn () => \Lir\Kit\LirKit::permissions($request->user()),
'menuOverrides' => fn () => $request->user() ? \Lir\Kit\LirKit::menuOverrides() : [],
```

## 4f. REST API dan webhook (opsional)

Keduanya **mati secara bawaan**. Nyalakan yang dipakai di `.env`, lalu jalankan `php artisan migrate`:

```env
LIR_API=true
LIR_WEBHOOKS=true
```

Layarnya di **Pengaturan > API & Webhook** (starter: `pages/settings/integrations/api.tsx`, alamat `/settings/integrations/api`; komponen `ApiTokensCard` dan `WebhooksCard` dari `@/lir-kit/api-panel`). Yang boleh mengaturnya: config `api_ability` (bawaan `null` = `lir-kit.manage`; proyek `--fresh` memakai `lir-kit.api`). Dengan perusahaan dinyalakan, token dan webhook milik perusahaan yang sedang dipakai.

### Token API

- Token bertindak sebagai **pembuatnya**, di perusahaan tempat ia dibuat, dengan hak yang dicentang saja, dan tidak pernah lebih dari hak pembuatnya saat itu. Token berhenti bila kedaluwarsa, dicabut, akun pembuatnya nonaktif atau dikeluarkan, atau perusahaannya dimatikan.
- Nilainya bisa dilihat lagi dan disalin oleh pembuatnya atau Superadmin (tersimpan terenkripsi dengan `APP_KEY`; pencariannya lewat hash). Pemegang hak lain hanya bisa melihat daftar dan mencabut. Setiap kali dibuka tercatat di log audit.
- Bawaan kit: `GET /lir-api/v1/me` dan `GET /lir-api/v1/users` (perlu hak **Mengelola pengguna** pada token). Awalan: `LIR_API_PREFIX`; batas per token per menit: `LIR_API_RATE_LIMIT` (60).

Rute milik aplikasi dijaga middleware `lir.api`, ditaruh di `routes/api.php` atau rute lain **tanpa session dan CSRF**:

```php
Route::middleware(['lir.api:laporan.lihat', SubstituteBindings::class])->get('api/laporan', LaporanController::class);
```

Daftar centang pada token hanya memuat hak yang dipakai API: yang disebut di rute `lir.api:...`, **Mengelola pengguna** untuk alamat `users`, dan yang ada di config `api.abilities` (untuk hak yang Anda periksa sendiri di dalam kode). Di aplikasi tanpa `routes/api.php`, buat berkasnya lalu daftarkan di `bootstrap/app.php`: `withRouting(api: __DIR__.'/../routes/api.php', ...)`; alamatnya berawalan `/api`.

Taruh `SubstituteBindings` sesudah `lir.api` agar model milik perusahaan dicari di perusahaan token. Panggilan memakai header `Authorization: Bearer lir_...`.

### Webhook

- Kejadian bawaan: `user.created`, `user.updated`, `user.deleted` (dari layar Pengguna; Superadmin tidak pernah dikirim). Kejadian aplikasi didaftarkan di config, lalu dikirim sendiri:

```php
// config/lir-kit.php
'webhooks' => [..., 'events' => ['invoice.paid' => 'Tagihan lunas']],

// di kode Anda
LirKit::webhook('invoice.paid', ['number' => 'INV-1']);          // perusahaan yang sedang dipakai
LirKit::webhook('invoice.paid', ['number' => 'INV-1'], $tenantId); // dari job atau command
```

- Isi: `{"id", "event", "created_at", "data"}`. Header `X-Lir-Signature: t=<waktu>,v1=<HMAC-SHA256 dari "waktu.isi">` memakai rahasia webhook itu; penerima sebaiknya menolak `t` yang sudah lama. `X-Lir-Delivery` sama di setiap percobaan ulang.
- Hanya alamat `https` publik, tanpa mengikuti pengalihan. Untuk development: `LIR_WEBHOOKS_ALLOW_PRIVATE=true`.
- Pakai antrean sungguhan (`QUEUE_CONNECTION` selain `sync`, dengan worker): gagal dicoba lagi sampai lima kali. Dengan `sync` hanya sekali, sesudah jawaban terkirim ke pengguna.

## 5. Pakai layar pengaturan

**CC email** (Pengaturan > Email, paling banyak 10 alamat) menerima salinan email aplikasi selama "Pakai server email ini" menyala.
Email yang bisa dipakai masuk ke akun **tidak pernah disalin**: kode masuk, undangan, atur ulang kata sandi, dan verifikasi email, termasuk turunannya.
Bila aplikasi Anda punya email lain yang memuat kode atau tautan masuk, daftarkan kelas Notification atau Mailable-nya di `lir-kit.mail_cc_except`; kit tidak bisa menebaknya.
Penerima CC terlihat oleh penerima utama.

**Bilah simpan** untuk halaman panjang memakai satu komponen, `<SaveBar dirty={...}>` dari `@/lir-kit/save-bar`: status di kiri, tombol di kanan (tulis tombol utama paling akhir).

Kit hanya menyediakan **komponen**; Anda menaruhnya di halaman pengaturan sendiri:

```tsx
import { LoginMethodCard } from '@/lir-kit/login-method-card';
import { MailSettingsCard } from '@/lir-kit/mail-settings-card';
import { LoginCodeEmailCard } from '@/lir-kit/login-code-email-card';

<LoginMethodCard /> <LoginCodeEmailCard /> <MailSettingsCard />
```

Komponen memanggil `GET/PUT /lir-kit/...` (ubah awalan lewat `routes.api_prefix` dan `KIT_API` di `adapters.ts`).
Email pengirim yang disimpan menimpa `MAIL_*` di `.env` untuk **semua** email aplikasi saat saklarnya menyala.
Menyimpan mode OTP ditolak di server produksi bila email belum bisa terkirim (mailer `log`/`array`), supaya tidak mengunci semua orang.

## 6. Pakai editor menu

1. **Bagikan susunan tersimpan** ke semua halaman (Inertia middleware `share()`):
   ```php
   'menuOverrides' => fn () => $request->user() ? \Lir\Kit\LirKit::menuOverrides() : [],
   ```
2. **Terapkan ke menu Anda.** Beri tiap kelompok dan folder `key` yang tetap (halaman: kuncinya `href`), lalu:
   ```ts
   import { applyMenu, setLockedKeys } from '@/lir-kit/menu';
   setLockedKeys(['/dashboard', '/settings/menu']);            // samakan dengan config 'menu_locked'
   const groups = applyMenu(buildMyNav(permissions), menuOverrides);
   ```
   Tautan buatan sendiri ke situs luar punya `external`/`newTab`; render sebagai `<a target="_blank" rel="noopener noreferrer">`.
3. **Halaman editor**:
   ```tsx
   import { MenuEditor } from '@/lir-kit/menu-editor';
   <MenuEditor base={buildMyNav(ALL_PERMISSIONS)} onSaved={() => router.reload({ only: ['menuOverrides'] })} />
   ```
   `base` adalah menu bawaan **lengkap** (semua izin dianggap ada) supaya editor melihat semua entri.
   Bila `base` sengaja menyembunyikan halaman dari orang tertentu (starter: halaman khusus Superadmin bagi admin perusahaan), kirim juga menu lengkapnya sebagai `fullMenu`: saat ia menyimpan, halaman yang tidak ia lihat tetap di urutannya.

Di editor, **Tambah bagian** membuat bagian menu baru (disimpan sebagai baris `kind: group`, tanpa migrasi). Isinya tautan dan folder buatan sendiri
(tetap sampai tiga level); menu bawaan tidak bisa dipindah ke sana. Bagian kosong tidak tampil di sidebar, dan hanya bagian buatan sendiri yang bisa dihapus.

Menyembunyikan menu hanya soal tampilan; rute dan izin tetap menjadi pagar yang sebenarnya.
Tautan buatan sendiri hanya menerima `https://`, `http://`, atau alamat internal berawalan `/` (tidak `javascript:`, tidak `//host`).

## 6b. Pakai Log Audit

Setiap aksi yang dicatat kit (pengguna, peran, menu, metode masuk, email, situs) masuk ke tabel `lir_audit_logs` lewat `LoginHooks::audit()` bawaan
(`php artisan migrate`). Tiap entri menyimpan hash entri sebelumnya, jadi entri yang diubah, dihapus, atau rantai yang ditulis ulang ketahuan saat **Verifikasi integritas**;
setiap verifikasi bersih menyimpan *titik acuan* (salin ke luar database sebagai bukti tambahan). Halamannya: `<AuditPanel />` dari `@/lir-kit/access/audit-panel`
(starter: `pages/access/audit.tsx`), dijaga `audit_ability` (null = `ability`).

- Jadwalkan pemeriksaan harian: `Schedule::command('lir-kit:audit-verify')->dailyAt('03:00');` (gagal bila rantai rusak; kejadian juga masuk `Log::critical`).
- Aksi dari aplikasi Anda sendiri: panggil `app(\Lir\Kit\Services\AuditTrail::class)->log('nama_aksi', $user, $before, $after, 'objek', $id)`. Nilai berkunci `password`/`token`/`secret` disamarkan otomatis.
- Bila Anda mengikat `LoginHooks` sendiri, `audit()` milik Anda tetap yang dipakai; teruskan ke `AuditTrail` bila ingin tabel ini.

## 6c. Pakai Pengaturan Situs

Nama, deskripsi, email kontak, logo, dan favicon: `<SiteSettingsCard />` dari `@/lir-kit/site-settings-card` (starter: `pages/settings/site.tsx`). Bagikan hasilnya ke semua halaman:
```php
'site' => fn () => \Lir\Kit\LirKit::site(),   // name (nama aplikasi bila belum diisi), tagline, contact_email, logo, favicon (URL atau null)
```
Starter memakainya di sidebar dan favicon (`layouts/app-layout.tsx`). Halaman masuk (`AuthSplitLayout`) juga memakai nama dan logonya, dengan deskripsi singkat di bawah nama; logo yang belum diisi diganti `logo` dari `config/brand.ts`. Berkas disimpan di disk `lir-kit.disk` (null = disk bawaan) dan disajikan lewat rute kit, jadi disk privat pun aman.
Foto profil adalah urusan aplikasi: halaman Profil starter memakai `ImagePicker` dan memanggil `POST|DELETE /profile/avatar` (simpan berkasnya, bagikan URL-nya sebagai `auth.user.avatar`).

## 6d. Pakai License

Halaman License (`<LicensePanel />` dari `@/lir-kit/license-panel`; starter: `pages/settings/license.tsx`) mengaktifkan aplikasi dengan *license key* ke portal license,
atau dengan berkas `.lic` offline. Berkas diperiksa tanda tangan Ed25519-nya dengan kunci publik produk Anda, terikat ke domain, dan disimpan di `storage/app/private/lir-license`.
Semuanya **mati secara bawaan**; nyalakan lewat `.env`:

```
LIR_LICENSE_SERVER_URL=https://license.perusahaan.id   # portal: POST /api/licenses/activate dan /validate
LIR_LICENSE_PUBLIC_KEY=...                              # kunci publik Ed25519 (base64), bukan rahasia
LIR_LICENSE_ENFORCE=true                                # tanpa ini license tidak membatasi apa pun dan menunya tersembunyi
```

Menu License hanya tampil bila kunci publik terisi dan `LIR_LICENSE_ENFORCE=true` (prop `features.license`); halamannya tetap bisa dibuka lewat alamatnya.

Dengan `enforce`: tanpa license yang berlaku (belum aktif, habis lewat masa tenggang, dicabut) aplikasi baca-saja untuk rute yang memakai middleware `lir.license-writable`
(tambahkan ke grup rute Anda; rute License kit dan `lir.otp.*` selalu terbuka, tambah lainnya di `license.exempt_routes`), batas user aktif dari license berlaku di layar Pengguna,
dan `app(LicenseState::class)->allows('MODUL.fitur')` memeriksa modul. Bagikan `'license' => fn () => \Lir\Kit\LirKit::license()` agar starter menampilkan strip peringatan.
Cek harian ke portal (`lir-kit:license-check`) **dijadwalkan sendiri oleh kit** begitu alamat portal dan kunci publik terisi; server cukup menjalankan `php artisan schedule:run` tiap menit (cron). Matikan dengan `LIR_LICENSE_AUTO_CHECK=false`. Butuh ekstensi PHP `sodium`.

## 6e. Bahasa per pengguna

Kit membawa Bahasa Indonesia dan Inggris. Pilihan pengguna yang sudah masuk disimpan di tabel `lir_user_preferences` (tabel pengguna Anda tidak diubah) dan berlaku di perangkat mana pun;
tamu di halaman masuk hanya disimpan di cookie. **Selama belum ada pilihan, `locale` aplikasi Anda dibiarkan.**

1. Jalankan `php artisan migrate`.
2. Bagikan bahasa ke semua halaman (middleware Inertia):
   ```php
   'lirLocale' => fn () => \Lir\Kit\LirKit::locale(),
   ```
3. Pastikan tampilan Blade menulis bahasanya (bawaan Laravel): `<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">`.

> Setelah `lirLocale` dibagikan, teks React mengikuti `app()->getLocale()`. Bawaan Laravel adalah `APP_LOCALE=en`, jadi **setel `APP_LOCALE=id`** bila bahasa awal aplikasi Anda Indonesia.
> Tanpa `lirLocale`, teks React tetap Indonesia seperti sebelumnya.

Pemilih bahasa muncul sendiri di menu akun (`AppShell`) dan di halaman masuk (`AuthSplitLayout`) bila pilihannya lebih dari satu. Untuk halaman Tampilan, pakai `<LanguageCard />` dari `@/lir-kit/shell/language`
(starter `pages/settings/appearance.tsx` sudah memakainya). Mengganti bahasa memuat ulang halaman.

- **Server:** middleware `lir.locale` otomatis dipasang di grup `web` (`locale_middleware => false` untuk memasangnya sendiri). Email kode masuk dan undangan dikirim dalam bahasa pilihan penerima.
  Template email yang sudah ditulis ulang admin dipakai apa adanya untuk semua bahasa. Pesan validasi bawaan Laravel dalam Bahasa Indonesia butuh berkas `lang/id` milik aplikasi.
- **Teks aplikasi Anda:** tambahkan terjemahannya sebelum aplikasi dirender: `addTranslations('en', { 'Laporan': 'Reports' })` dari `@/lir-kit/i18n`. Teks di PHP memakai `lang/en.json` aplikasi.
- **Bahasa lain:** tambahkan di config `locales`, lalu sediakan terjemahannya lewat `addTranslations()` dan `lang/<kode>.json`. Teks yang belum diterjemahkan tampil dalam Bahasa Indonesia.
- **Sudah punya i18n sendiri:** biarkan `t()` di `adapters.ts` memakai milik Anda, atau matikan bagian `locale`.

## 6f. Desain aplikasi

Tiap proyek bisa punya tampilannya sendiri. Yang memegang ability di config `design_ability` (bawaan: sama dengan `lir-kit.manage`; setel `'lir-kit.design'` agar hanya Superadmin) mengaturnya di **Pengaturan > Sistem > Desain** (`<DesignSettingsCard />` dari `@/lir-kit/design-settings-card`;
starter: `pages/settings/design.tsx`). Perubahan langsung terlihat sebelum disimpan. **Tema siap pakai** (Korporat, Modern, Segar, Elegan, Berani) mengisi semua pengaturan sekali klik.

| Kunci config `design.*` | Pilihan |
|---|---|
| `color` | `blue`, `green`, `teal`, `violet`, `rose`, `red`, `orange`, `#rrggbb`, atau `default` |
| `font` | `system`, `inter`, `jakarta`, `poppins`, `nunito` |
| `font_size` | `small`, `normal`, `large` |
| `radius` | `none`, `small`, `medium`, `large` |
| `appearance` | `light`, `dark`, `system`: mode awal bagi yang belum memilih sendiri |
| `sidebar_style` | `plain`, `tinted`, `dark`, `brand` |
| `sidebar_variant` | `sidebar`, `floating`, `inset` |
| `content_width` | `full`, `boxed` |
| `auth_layout` | `split`, `split-right`, `centered` |
| `auth_background` | `dots`, `grid`, `aurora`, `plain` |

Semua bawaannya `null`, artinya halaman memakai tampilannya sendiri. Nilai di config adalah bawaan pemasangan; admin boleh menimpanya, dan pilihan **Bawaan** kembali ke config.

**Warna saat pemasangan:**

```bash
php artisan lir-kit:install --color=blue          # atau --color="#0ea5e9"; tanpa --color, installer bertanya
```

Nilainya disimpan di `config/lir-kit.php` (`design.color`); `LIR_THEME_COLOR` di `.env` didahulukan. Pengaturan lain diisi langsung di config. Bila config di-cache, jalankan `php artisan config:clear`.

> **Google Fonts:** selain `system`, huruf dimuat peramban pengunjung dari `fonts.googleapis.com` (permintaan ke pihak ketiga). Untuk aplikasi tertutup, tanpa internet, atau dengan CSP ketat,
> pakai `system` atau biarkan kosong.

Syaratnya prop `site` dibagikan (`LirKit::site()`, lihat 6c) dan halaman memakai `AppShell` atau `AuthSplitLayout`. Untuk bingkai buatan sendiri, panggil `useDesign()` dari `@/lir-kit/design`
(mengembalikan desain yang berlaku; huruf, warna, dan sudut diterapkan otomatis). Warna utama juga dipakai pada garis atas email kit. Untuk kode warna sendiri, warna teks tombol dipilih otomatis,
tetapi periksa sendiri warna yang sangat terang di mode terang.

**Isi halaman masuk.** Kartu **Halaman masuk** dan **Tulisan halaman masuk** di Pengaturan > Desain (bagian dari `DesignSettingsCard`, hanya untuk aplikasi atau MAIN) mengatur tata letak, latar, dan tulisan panel samping semua halaman auth (masuk, lupa dan atur ulang kata sandi, konfirmasi kata sandi, verifikasi dua langkah dan email): judul, kalimat di bawahnya, sampai 5 poin (teks dan ikon dari daftar ikon menu), dan catatan bawah.
Pratinjaunya berubah selagi diketik, dan tombol **Simpan desain** menyimpan desain dan tulisan sekaligus. Beri `<DesignSettingsCard authBrand={authBrand} />` (seperti halaman starter) agar kolom yang kosong menampilkan teks bawaan dari `config/brand.ts`.
Disimpan di `lir_settings` kunci `auth_page` (tanpa migrasi), lewat `GET|PUT /lir-kit/auth-page` (ability desain, `lir.platform:main`), dan dibagikan sebagai `site.auth` (`LirKit::authPage()`).
`AuthSplitLayout` memakainya di atas `headline`, `tagline`, `points`, dan `footer` dari `config/brand.ts`; isian yang kosong tetap memakai `brand.ts`. Teks yang disimpan tampil apa adanya di semua bahasa.
## 6g. Kesiapan sistem

**Pengaturan > Sistem > Kesiapan Sistem** (`<SystemHealthCard />` dari `@/lir-kit/system-health-card`; starter: `pages/settings/system-health.tsx`, alamat `/settings/system-health`) dan `php artisan lir-kit:doctor` memeriksa hal yang sama: `APP_ENV`, mode debug, HTTPS, cookie sesi aman, database dan migrasi, penyimpanan berkas, antrean dan workernya, penjadwal, serta keutuhan log audit. Perintahnya berstatus gagal bila ada pemeriksaan yang gagal, jadi bisa dipakai di skrip deploy.

- Yang boleh melihat: config `health_ability` (bawaan `null` = `lir-kit.manage`; setel `'lir-kit.health'` agar hanya Superadmin dan peran yang diberi hak **Melihat kesiapan sistem**).
- Penjadwal dikenali dari detak yang dijadwalkan kit tiap menit, jadi cron `schedule:run` (atau `schedule:work`) harus berjalan. Worker antrean dikenali dari detaknya sendiri. Keduanya disimpan di cache: pakai driver cache yang dibagi antar proses (bukan `array`).
- Integrasi milik aplikasi (SAP, OCR, AI, dan lainnya) bukan di halaman ini: tambahkan halamannya di folder **Pengaturan > Integrasi** (`folder.integrasi` pada `config/nav.ts`), satu halaman dan satu hak akses per sambungan. Bila pengaturannya per perusahaan, simpan di tabel milik aplikasi dengan trait `BelongsToTenant` dan kredensialnya ber-cast `encrypted:array`.

## 7. Sesuaikan tampilan ke aplikasi Anda: `adapters.ts`

`resources/js/lir-kit/adapters.ts` adalah **satu-satunya** file kit yang sebaiknya Anda ubah: isi `t()` dengan sistem terjemahan Anda,
`notify()` dengan toast Anda bila punya (bawaannya sudah memakai toast kit, `toast.tsx`), dan `KIT_API` bila awalan rute berbeda. Terjemahan Inggris kit ada di `resources/js/lang.en.json` (gabungkan ke kamus Anda).

## 7b. Komponen untuk layar Anda sendiri

Semua ada di `@/lir-kit/...` setelah `vendor:publish --tag=lir-kit-js`, mengikuti tema aplikasi, dan teksnya lewat `t()`. Bagian yang dimatikan (atau belum diatur) tidak tampil.

| Komponen | Impor dari | Untuk | Prop utama |
|---|---|---|---|
| `ProfileCard` | `account/profile-card` | foto, nama, username, email | `user`, `username`, `avatarUrl` (kosong: tanpa unggah) |
| `AccountInfoCard` | `account/account-info-card` | formulir nama, email, username, telepon | `user`, `fields` dari `useAccountFields()`, `endpoint` |
| `PasswordCard` | `account/password-card` | ganti kata sandi | `endpoint` (bawaan Fortify) |
| `TwoFactorCard` | `account/two-factor-card` | verifikasi dua langkah (URL Fortify) | `twoFactor: { enabled, pending }` |
| `OwnLoginHistory`, `LoginHistory` | `login-history` | sesi dan riwayat login | `sessions`, `data` |
| `StatCard` | `stat-card` | angka dengan ikon, bisa jadi tombol filter | `icon`, `label`, `value`, `tone`, `selected`, `onSelect` |
| `EmptyState` | `empty-state` | daftar kosong | `icon`, `title`, `hint`, tombol sebagai isi |
| `TONES` | `tones` | warna status: `success`, `warning`, `danger`, `neutral`, `primary`, `accent` | |
| `SummaryCard` | `summary-card` | angka utama berwarna untuk dashboard | `icon`, `label`, `value`, `hint`, `color` |
| `BarChart`, `DonutChart`, `HorizontalBars`, `Legend` | `charts` | grafik tanpa pustaka tambahan, warna dari tema | `labels`, `series`, `values`, `slices`, `rows` |
| `PreviewCard`, `PreviewBadge` | `preview` | menandai pratinjau | `title`, `description` |
| `SaveBar` | `save-bar` | bilah simpan mengambang | `dirty`, `preview`, tombol sebagai isi |
| `FormCard`, `FormGrid` | `layouts/form-card` | kartu formulir | `title`, `onSubmit`, `busy` |
| `HelpLabel`, `HelpTip` | `help-label` | label isian dengan bantuan di ikon "?" (tooltip saat diklik); `HelpTip` ikonnya saja | `help` pada `HelpLabel`, isi pada `HelpTip` |
| `FormDrawer` | `form-drawer` | formulir di panel samping | `open`, `title`, `onSubmit` |
| `SystemHealthCard` | `system-health-card` | kesiapan server (bagian 6g) | `defaultOpen` |
| `ImagePicker` | `image-picker` | pilih dan lihat gambar | `current`, `onFile`, `maxKb`, `stacked` |

**Asisten AI (Laravel Boost):** paket menyertakan panduan tampilan (bingkai halaman, posisi tombol, daftar, formulir, dashboard) supaya layar buatan Claude Code sama gayanya dengan kit. Jalankan `php artisan boost:install` lalu pilih `susantokun/lir-kit`, atau tambahkan `"packages": ["susantokun/lir-kit"]` di `boost.json`. Panduan mengarahkan, bukan menjamin: tetap periksa hasilnya.
Paket juga membawa skill `git-commit` (format pesan commit) dan `changelog-generator` (menyusun CHANGELOG); keduanya terpasang ke `.claude/skills` saat `boost:install` atau `boost:update`.

Halaman masuk, lupa kata sandi, atur ulang, 2FA, dan verifikasi email sengaja tetap berkas starter milik proyek (tempat merek dan teks Anda), sehingga perubahannya tidak ikut lewat update.

## Cara update (penting)

Kit memakai **semver** dan `CHANGELOG.md` mencatat tiap rilis. Alurnya:

```bash
composer update susantokun/lir-kit      # backend + migrasi baru ikut otomatis
php artisan migrate                     # selalu jalankan setelah update
php artisan vendor:publish --tag=lir-kit-js --force   # hanya bila CHANGELOG menyebut perubahan komponen React
git diff resources/js/lir-kit           # tinjau; kembalikan perubahan lokal Anda ke adapters.ts bila tertimpa
php artisan test && pnpm run build
```

Aturan supaya update mulus:

- **Backend tidak perlu disalin**; ia hidup di `vendor/` dan diperbarui lewat Composer. Perilaku diubah lewat `config/lir-kit.php` dan `LoginHooks`, bukan dengan mengedit paket.
- **Frontend disalin** (karena memakai komponen UI dan gaya milik aplikasi Anda). Jangan edit file kit selain `adapters.ts`; bila perlu mengubah, bungkus komponennya di file Anda sendiri. Dengan begitu `--force` aman.
- **Migrasi tidak pernah diubah**; perubahan skema datang sebagai file migrasi baru, jadi `migrate` cukup.
- **Versi mayor (2.0)** boleh memecah kompatibilitas; baca bagian "Upgrade" di CHANGELOG.
- Kunci pengaturan yang tersimpan di tabel `lir_settings` (`login_method`, `mail`, `login_code_email`) dijaga kompatibel; kunci baru selalu punya default.

## Rilis (untuk pemilik paket)

```bash
# ubah CHANGELOG.md, lalu
git tag v0.1.1 && git push --tags
```

## Pengembangan paket: playground

Kit punya aplikasi Laravel mini sendiri (**playground**, di folder `workbench/`) untuk melihat dan mencoba perubahan tanpa membuka proyek lain.
Isinya **starter apa adanya**: halaman masuk (kata sandi dan kode OTP, kode tampil di layar), lupa dan atur ulang kata sandi (tautan tampil di halaman saat lokal),
tantangan 2FA (kode demo `123456`), verifikasi email, kerangka aplikasi dengan sidebar, pencarian, dan tema, lalu halaman pengaturan dan editor menu.
Yang tampil adalah **source asli**: komponen di `resources/js` dan halaman starter di `stubs/starter` (alias `@/lir-kit`, `@/config`, `@/layouts`), jadi ubahan langsung terlihat (hot reload)
dan hasilnya persis seperti yang diterima proyek lewat `vendor:publish`. Rute playground meniru URL Fortify (`workbench/routes/web.php`) karena playground tidak memakai Fortify.

Pertama kali:

```bash
composer install
pnpm install
composer build          # buat database SQLite, migrasi, dan isi akun demo
```

Tiap kali bekerja, cukup satu terminal:

```bash
composer run dev        # backend (http://127.0.0.1:8000) dan Vite (hot reload React) sekaligus
```

Atau jalankan terpisah di dua terminal: `composer serve` dan `pnpm dev`.

Database playground adalah MySQL `lir_kit_playground` (pengaturan di `testbench.yaml`, bawaan Laragon); `composer build` membuatnya bila belum ada, lalu mengosongkan dan mengisinya ulang.

Masuk dengan `superadmin@example.com` (kata sandi `password`), atau pilih mode "kode email" di Pengaturan lalu pakai kode yang tampil di halaman.
Ada juga `admin@` dan `member@example.com`; akun `nonaktif@example.com` dipakai untuk mencoba akun yang tidak boleh masuk. Isi `workbench/` tidak ikut terpasang ke proyek lain (`.gitattributes`).

Memeriksa dan menguji:

```bash
vendor/bin/pest         # tes backend (Orchestra Testbench)
pnpm types:check        # tsc untuk komponen React dan playground
```

Alur merilis: ubah dan coba di playground, perbarui `CHANGELOG.md`, commit, `git tag vX.Y.Z`, `git push --tags`.
Packagist memperbaruinya sendiri; proyek yang memakai kit tinggal `composer update susantokun/lir-kit`.
