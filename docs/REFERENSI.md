# Referensi lir-kit

Rujukan lengkap tiap bagian kit: pemasangan manual, konfigurasi, dan cara memakai tiap fitur. Ringkasannya ada di
[README](../README.md); langkah demi langkah memasang ke proyek ada di [panduan penerapan](PENERAPAN.md).

## Isi paket

| Bagian | Lokasi | Cara sampai ke aplikasi |
|---|---|---|
| Backend (rute, controller, model, migrasi, notifikasi, layanan) | `src/`, `routes/`, `database/` | otomatis (service provider + `composer update`) |
| Konfigurasi | `config/lir-kit.php` | `vendor:publish --tag=lir-kit-config` |
| Layout email | `resources/views/mail` | otomatis; salin bila ingin mengubah: `--tag=lir-kit-views` |
| Pesan Laravel dan Fortify berbahasa Indonesia | `lang/id`, `lang/id.json` | `--tag=lir-kit-lang` (sudah ikut di `--fresh`) |
| Komponen dan layout React (shell, layout auth, kartu pengaturan) | `resources/js` | disalin ke `resources/js/lir-kit` dengan `--tag=lir-kit-js` (boleh ditimpa saat update) |
| **Starter** (halaman auth, layout aplikasi, menu, merek) | `stubs/starter` | diterbitkan **sekali** dengan `--tag=lir-kit-starter`; setelah itu milik proyek Anda |
| Ikon install (PWA) | `stubs/pwa` | disalin ke `public/pwa` oleh `lir-kit:install`, atau `--tag=lir-kit-pwa`; setelah itu milik proyek Anda (ganti dengan logo aplikasi) |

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
(mis. `select`) tetap bisa dipasang ke sana dengan `npx shadcn@latest add <nama>`. Untuk starter dengan **teams** (SaaS), ikuti [panduan penerapan](PENERAPAN.md) bagian C.

**Isian formulir.** Beri `required` atau `aria-required` pada kontrol di dalam `<Field>`: tanda `*` merah muncul di labelnya (untuk `SearchSelect` dan `DatePicker` pakai prop `required`). Tanggal memakai `DatePicker` / `DateTimePicker` (`@/lir-kit/date-picker`, nilai `yyyy-mm-dd`), dan pratinjau gambar bisa dibungkus `ImageZoom` (`@/lir-kit/image-zoom`) agar bisa diperbesar.

**Notifikasi.** Lonceng di bilah atas (`NotificationBell`, dipasang starter di `headerActions`). Kit sudah mengirim notifikasi untuk undangan, keanggotaan, langganan, keamanan akun, license, dan log audit. Untuk kejadian aplikasi Anda: `LirKit::notify($userId, 'Tagihan baru', 'Tagihan :number menunggu.', '/tagihan', ['number' => 'INV-1'])`. Pengingat harian (`lir-kit:notify`) butuh scheduler (`php artisan schedule:work` atau cron). Matikan dengan `features.notifications`. Lonceng bisa menyala seketika lewat Laravel Reverb bila proyek menyalakannya — lihat [4i](#4i-notifikasi-lonceng-seketika-laravel-reverb).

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
Rincian dan batasannya ada di [panduan penerapan](PENERAPAN.md) bagian D. Proyek yang sudah berjalan **jangan** memakai `--fresh`.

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
| `pwa` | install seperti aplikasi (manifest `/site.webmanifest` dan ikon di `public/pwa`) | butuh `@include('lir-kit::pwa')` di `<head>` dan HTTPS (bagian 6h) |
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
Sebelum mengubah apa pun ia memeriksa database koneksi bawaan: bila belum ada, ia menawarkan untuk membuatnya (`--create-database` membuatnya tanpa bertanya;
tanpa interaksi ia berhenti dengan petunjuk). Server MCP `shadcn` ditambahkan ke `.mcp.json` proyek bila belum ada. Tambahkan `-v` untuk melihat keluaran tiap perintah.
Proyek yang sudah berjalan tidak perlu apa-apa: tanpa `features`, semuanya tetap aktif seperti sebelumnya.

## 1b. Pasang starter (UI siap pakai, opsional tetapi disarankan)

Starter memberi proyek baru tampilan lengkap seperti aplikasi jadi: halaman masuk berpanel merek, lupa dan atur ulang kata sandi, tantangan 2FA,
verifikasi email, serta kerangka aplikasi (sidebar tiga level yang bisa diciutkan, bilah atas dengan breadcrumb dan pencarian Ctrl K, menu akun, tema terang/gelap, tampilan ponsel).

```bash
php artisan vendor:publish --tag=lir-kit-js        # komponen dan layout inti: resources/js/lir-kit (diperbarui lewat update)
php artisan vendor:publish --tag=lir-kit-starter   # halaman, layout aplikasi, config merek dan menu: milik Anda
```

Tag `lir-kit-starter` menaruh berkas ini (tidak menimpa berkas yang sudah ada kecuali dengan `--force`; proyek dari starter kit React Laravel
sudah punya sebagian berkas ini, jadi baca peringatan di [panduan penerapan](PENERAPAN.md) langkah A1):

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
   ```
   `register_gate` (bawaan `true`, `LIR_REGISTER_GATE`) membuat pemegang hak akses (atau Superadmin) otomatis lolos ability itu. Bila dimatikan, panggil `$user->hasLirPermission('laporan.lihat')` (trait `Lir\Kit\Concerns\HasLirRoles` di model User) dari Gate Anda sendiri.
2. **Buat Superadmin pertama** dari terminal: `php artisan lir-kit:grant email@anda.co.id`. Bila akunnya belum ada, perintah ini menanyakan nama dan kata sandi lalu membuatnya, jadi halaman Daftar tidak diperlukan (peran `superadmin` bawaan memegang semua hak akses dan tidak bisa diubah).
3. **Bagikan hak akses ke halaman** supaya menu menyembunyikan yang tidak boleh dibuka: `'menuPermissions' => fn () => \Lir\Kit\LirKit::permissions($request->user())` di middleware Inertia (dan `auth.user.id`). `config/nav.ts` starter memetakan halaman ke hak akses lewat `REQUIRES`. Bila bagian `access` dimatikan, daftar ini berisi izin yang diloloskan Gate aplikasi.

Pengguna tetap milik aplikasi: kit membacanya lewat `Lir\Kit\Contracts\UserDirectory` (bawaan: model Eloquent di `user_model` dengan kolom `name`, `email`, dan `status` bila ada). Ikat implementasi sendiri bila pengguna Anda hidup di tempat lain. Undangan mengirim email berisi tautan masuk; bila masuk dengan kode email aktif, pengguna cukup memakai kode, jika tidak email membawa tautan atur kata sandi (rute `password.reset` milik aplikasi). Peran dipisah per perusahaan (bagian 4e) atau mengikuti `tenant_resolver`; Superadmin terakhir dan akun yang sedang dipakai tidak bisa dihapus atau dinonaktifkan.

Kolom kit yang merujuk pengguna (`user_id`, `actor_id`, `invited_by`, dan seterusnya) dibuat **setipe dengan `users.id`** agar indeks dan join cepat: `bigint` untuk id angka, `uuid` bila model memakai `HasUuids`, `ulid` bila `HasUlids`. Tipenya dibaca dari `user_model` saat migrasi, jadi tentukan kunci tabel `users` **sebelum** `php artisan migrate` pertama. Bila model tidak bisa dimuat saat migrasi, isi `'user_key' => 'int'|'uuid'|'ulid'|'string'` di `config/lir-kit.php`. Di PHP nilainya selalu dibaca sebagai string.

Saat menambah pengguna ada pilihan **Email langsung terverifikasi**. Bila admin mengganti email seseorang, tanda terverifikasi alamat lama tidak ikut pindah: centang **Email baru langsung terverifikasi** muncul lagi, dan tanpa centang tautan verifikasi dikirim ke alamat baru. Setiap kali email pengguna diganti, alamat lama menerima email pemberitahuan berisi alamat baru yang disamarkan (`b***@contoh.co.id`), siapa yang mengganti, dan kapan; matikan dengan `'email_change_notice' => false` di `config/lir-kit.php`.

**Mengganti email sendiri** (Akun > Profil) tidak langsung berlaku: kit mengirim tautan konfirmasi ke email baru, dan email akun baru diganti (langsung terverifikasi) setelah tautan itu dibuka. Sesudahnya email lama menerima pemberitahuan dengan tombol **Bukan saya, batalkan penggantian** (berlaku `email_change_revert_expires` menit, bawaan 7 hari) yang memulihkan email lama dan mengakhiri semua sesi. Sampai dikonfirmasi email tetap yang lama; halaman Profil menampilkan status menunggu dengan tombol kirim ulang dan batalkan. Tautan hanya berlaku `email_change_expires` menit (bawaan 24 jam), sekali pakai, dan membukanya saja tidak mengubah apa pun (perlu menekan tombol). Kit juga menolak orang mengganti email akunnya sendiri secara langsung (action profil Fortify, rute aplikasi, atau layar Pengguna). Admin yang mengganti email orang lain tetap langsung berlaku, jadi orang yang kehilangan akses ke email lamanya bisa dibantu admin. Kembali ke perilaku lama dengan `'email_change_confirmation' => false`.

**Verifikasi email.** Bila model pengguna memakai `MustVerifyEmail`, API kit (`routes.api_middleware`, bawaan `['web', 'auth', 'lir.verified']`) menolak
akun yang belum verifikasi (403). Yang tetap terbuka hanya milik akun sendiri: ganti email, notifikasi, dan riwayat masuk sendiri. Halaman verifikasi
starter (`pages/auth/verify-email.tsx`) memakai itu untuk **Salah alamat? Ganti email**: tautan konfirmasi dikirim ke alamat yang benar, dan setelah
dibuka alamat itu langsung terverifikasi. Email verifikasi dan atur ulang kata sandi bawaan Laravel memakai template email kit (bahasa aplikasi, warna
aksen); `toMailUsing` milik aplikasi tetap didahulukan, dan `'auth_mails' => false` mengembalikan template Laravel. Menu baris **Atur ulang kata sandi** menetapkan kata sandi baru untuk orang lain: sesi yang dicatat kit (dan sesi driver `database`) diakhiri, dan kejadiannya masuk Log Audit tanpa kata sandinya. Kata sandi sendiri diganti dari halaman Keamanan; kata sandi Superadmin hanya bisa diatur ulang oleh Superadmin.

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
`tenant_resolver` (mis. `fn () => app(CurrentCompany::class)->id()`), `tenant_key` (tipe kolom `tenant_id` di tabel kit: bawaan `'int'` setipe `lir_tenants.id`; isi `'string'` sebelum migrate bila `tenant_resolver` mengembalikan UUID), dan `menu_locked`.

**Halaman error.** Halaman web yang ditolak dengan 403, 404, 419, 429, atau 503, dan galat server 500 selama `APP_DEBUG` mati,
memakai halaman `errors/error` dari starter yang sama di semua proyek: di dalam layout aplikasi (sidebar dan header tetap) bagi yang
sudah masuk, berdiri sendiri dengan nama, logo, dan latar dari Pengaturan > Situs dan Desain bagi tamu. Prop bersama aplikasi ikut
terbawa lewat middleware Inertia aplikasi, dan kit menambah rute fallback (middleware `web`, selain alamat API) agar alamat yang
tidak dikenal tetap membaca sesi; fallback milik aplikasi menggantikannya. Kit hanya memakainya bila berkas halamannya ada di
`inertia.pages.paths` dan aplikasi tidak punya view `resources/views/errors/{status}.blade.php` sendiri; permintaan JSON dan alamat
API tetap mendapat JSON. Aplikasi yang memanggil `Inertia::handleExceptionsUsing()` sendiri tetap memakai halamannya sendiri,
karena callback itu berjalan sesudah kit. Ganti nama halamannya lewat `error_page`, atau isi `null` untuk kembali ke halaman bawaan Laravel.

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
- Undangan pengguna berisi petunjuk masuk lewat SSO, tanpa tautan membuat kata sandi. Undangan perusahaan untuk orang yang belum punya akun cukup meminta nama; akunnya dibuat dengan kata sandi acak yang tidak diketahui siapa pun, lalu ia masuk lewat SSO.
- Penyedia bermasalah dan tidak ada yang bisa masuk: `php artisan lir-kit:sso-only off` membuka lagi cara lain (tercatat di log audit). `on` menyalakannya dari terminal.

## 4b. Riwayat login dan satu sesi per akun

Setelah `php artisan migrate` (tabel `lir_user_sessions` dan `lir_login_history`), kit mencatat setiap login: berhasil, gagal, keluar, dan sesi yang diakhiri, lengkap dengan perangkat, alamat IP, dan waktunya.
Bekerja dengan driver sesi apa pun.

| Layar | Komponen | Starter |
|---|---|---|
| Riwayat akun sendiri | `<OwnLoginHistory />` dari `@/lir-kit/login-history` | `pages/settings/security.tsx` |
| Riwayat pengguna lain (ability `users_ability`) | menu **Riwayat login** di layar Pengguna | sudah ada di `UsersPanel` |
| Saklar satu sesi per akun (ability `lir-kit.manage`) | `<SessionPolicyCard />` dari `@/lir-kit/session-policy-card` | `pages/settings/login-method.tsx` |
| Email peringatan masuk (ability `lir-kit.manage`) | `<LoginNoticeCard />` dari `@/lir-kit/login-notice-card` | `pages/settings/login-method.tsx` |

**Satu sesi per akun** (mati secara bawaan; nyalakan di layar atau `LIR_SINGLE_SESSION=true`): saat akun yang sedang masuk dipakai login lagi, pengguna diminta konfirmasi.
Jika dilanjutkan, sesi lama otomatis berakhir. Pengaturan disimpan per tenant (`tenant_resolver`), dan pengguna di beberapa perusahaan mengikuti **aturan yang paling ketat**.
Daftar perusahaan seorang pengguna diambil dari `user_tenants_resolver` (mis. `fn ($user) => $user->companies()->pluck('companies.id')->all()`); tanpa itu dipakai tenant dari peran kit, lalu tenant saat ini.

- Login dengan kode email dan SSO sudah menanyakan konfirmasi sendiri.
- Login kata sandi perlu middleware `lir.single-session`. Dengan Fortify, taruh `\Lir\Kit\Http\Middleware\EnsureSingleSession::class` di `Fortify::authenticateThrough()`
  **setelah** pembatas percobaan (`EnsureLoginIsNotThrottled`) dan **sebelum** pengalihan 2FA serta percobaan masuk ([PENERAPAN](PENERAPAN.md) langkah A4). Konfirmasi hanya muncul bila email dan kata sandinya benar.
- Halaman masuk perlu `SessionConflictDialog` yang mengirim ulang dengan `takeover: true` (starter sudah memakainya).
- Perangkat yang sesinya diakhiri keluar pada permintaan berikutnya dan diarahkan ke halaman masuk dengan prop `notice = 'replaced'` (ada di `LirKit::loginProps()`).
- Login lewat "ingat saya" mengambil alih tanpa bertanya.

**Email peringatan masuk** (menyala secara bawaan; matikan di Pengaturan > Metode Masuk atau `LIR_LOGIN_NOTICE=false`): pemilik akun menerima email
saat akunnya dipakai masuk lagi setelah tidak dipakai selama `login_notice_days` hari (bawaan 30), dan saat masuk dari jenis perangkat yang belum
pernah dipakai akun itu (`login_notice_new_device`). Bila keduanya terjadi sekaligus, hanya satu email yang dikirim. Email berisi waktu, perangkat,
IP, dan tombol ke halaman lupa kata sandi (tanpa tombol bila masuk hanya lewat kode email atau SSO: orangnya diminta menghubungi admin).
Perangkat dibandingkan dari jenis peramban, sistem, dan perangkat tanpa versi, jadi peramban yang naik versi tidak dianggap perangkat baru.
Masuk lewat "ingat saya" juga dihitung masuk. Masuk pertama kali tidak diperingatkan. Email dikirim setelah halaman terkirim (`defer`), jadi server
email yang lambat tidak menahan proses masuk, dan bila gagal terkirim orangnya tetap masuk. Pengaturan ini satu untuk seluruh aplikasi (masuk
terjadi sebelum perusahaan dipilih).

| Config `sessions.*` | `.env` | Bawaan |
|---|---|---|
| `single` | `LIR_SINGLE_SESSION` | `false` |
| `keep_days` (lama riwayat disimpan) | `LIR_LOGIN_HISTORY_DAYS` | `180` |
| `geoip_url` | `LIR_GEOIP_URL` | kosong |
| `login_notice` | `LIR_LOGIN_NOTICE` | `true` |
| `login_notice_days` | `LIR_LOGIN_NOTICE_DAYS` | `30` |
| `login_notice_new_device` | `LIR_LOGIN_NOTICE_NEW_DEVICE` | `true` |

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

Menyala secara bawaan (`LIR_TENANTS=false` untuk mematikannya). Langganan juga **mati secara bawaan** (`LIR_SUBSCRIPTION=false`): nyalakan untuk layanan cloud berlangganan.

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

- **MAIN mewakili aplikasi.** Kolom tengah diatur Superadmin dan, di MAIN, pemegang haknya: **Kelola pengaturan** untuk metode masuk, SSO, aturan sesi, Situs, dan License; **Mengatur desain** / **Mengatur email** untuk desain dan email. Siapa yang memegangnya diatur peran di MAIN. Untuk pemasangan on-premise satu perusahaan, cukup pakai MAIN dan ganti namanya. Perubahan oleh selain Superadmin tercatat di log audit MAIN.
- **`LIR_REGISTER_GATE` harus menyala** (bawaannya `true`). Bila dimatikan, peran perusahaan tidak membuka ability apa pun.
- **Hak hanya dari peran.** Tingkat Pemilik/Admin/Anggota mengatur keanggotaan dan profil perusahaan saja, tidak membuka ability apa pun. Agar perusahaan baru tidak terkunci, orang yang menjadi pemilik atau admin perusahaan (selain MAIN) otomatis diberi peran **Admin** perusahaan itu (key `admin`, `Tenancy::ADMIN_ROLE`), berisi hak pengelola: pengaturan, pengguna, menu, email, desain, dan log audit (`Access::companyAdminAbilities()`), digabung dengan isi peran `admin` aplikasi bila ada. **Peran & Hak Akses tidak termasuk**: Superadmin (atau pemegang hak itu) yang memberikannya lewat editor peran. Peran itu terlihat dan bisa diubah di editor peran; yang sudah punya peran di perusahaan itu tidak diubah, dan turun tingkat tidak mencabutnya. Layar Pengguna memberi **satu peran** per orang (API dan `syncRoles()` tetap menerima daftar). Hak Peran & Hak Akses tidak bisa dicabut dari orang terakhir yang memegangnya di sebuah perusahaan (Superadmin yang menjadi anggota ikut dihitung, dan perubahan oleh Superadmin tidak dibatasi).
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

**Untuk aplikasi yang sudah berjalan:** `php artisan migrate`, `LIR_TENANTS` dan `LIR_REGISTER_GATE` menyala (bawaan), terbitkan ulang JS, lalu salin dari starter: `routes/lir-kit-pages.php`, `layouts/app-layout.tsx`, `config/nav.ts`, dan halaman `settings/mail`, `settings/companies`, `settings/company`, `settings/subscription`. Bagikan di middleware Inertia (pakai closure, agar dihitung setelah perusahaan di alamat dibuka):

```php
'features' => fn () => \Lir\Kit\LirKit::features(),
'tenancy' => fn () => \Lir\Kit\LirKit::tenancy($request->user()),
'subscription' => fn () => $request->user() ? \Lir\Kit\LirKit::subscription() : null,
'menuPermissions' => fn () => \Lir\Kit\LirKit::permissions($request->user()),
'menuOverrides' => fn () => $request->user() ? \Lir\Kit\LirKit::menuOverrides() : [],
```

## 4f. REST API dan webhook

Bagian dari **Integrasi** (`features.integrations`). Tidak ada saklar di `.env`: siapa yang boleh memakainya diatur lewat **hak di editor peran**, per perusahaan
(termasuk perusahaan utama). Hak token API `lir-kit.api` (`api_ability`) dan hak webhook `lir-kit.webhooks` (`webhooks_ability`) terpisah, tidak pernah ikut
hak umum, dan tidak ikut tingkat Pemilik/Admin perusahaan: tanpa peran yang memegangnya, kartunya tidak tampil.

Layarnya di **Pengaturan > Integrasi > API & Webhook** (starter: `pages/settings/integrations/api.tsx`, alamat `/settings/integrations/api`; komponen `ApiTokensCard`
dan `WebhooksCard` dari `@/lir-kit/api-panel`). Dengan perusahaan dinyalakan, token dan webhook milik perusahaan yang sedang dipakai.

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

## 4g. Integrasi: notifikasi (WhatsApp, Telegram) dan pembayaran

**Pengaturan > Integrasi** (starter: `pages/settings/integrations/{notifications,payment}.tsx`; komponen `NotificationChannelsPanel` (berisi `WhatsappCard` dan `TelegramCard`, tiap kanal bisa dilipat) dan `PaymentCard` dari `@/lir-kit/integrations-panel`).
Halaman **Notifikasi** (`/settings/integrations/notifications`) berisi kanal pengirim notifikasi aplikasi; kanal lain (mis. SMS) bisa menyusul di halaman yang sama.
Ini berbeda dengan notifikasi lonceng di dalam aplikasi (`features.notifications`).

**Milik tiap perusahaan, diatur lewat hak.** Tidak ada saklar di `.env`. Setiap perusahaan (termasuk perusahaan utama) punya pengaturan WhatsApp, Telegram, dan
pembayarannya sendiri, dan siapa yang boleh mengaturnya ditentukan peran di perusahaan itu:

| Fitur | Hak (config) | Bawaan |
|---|---|---|
| Token API | `api_ability` | `lir-kit.api` |
| Webhook | `webhooks_ability` | `lir-kit.webhooks` |
| WhatsApp | `whatsapp_ability` | `lir-kit.whatsapp` |
| Telegram | `telegram_ability` | `lir-kit.telegram` |
| Pembayaran | `payment_ability` | `lir-kit.payment` |

Hak integrasi tidak pernah ikut hak umum (`lir-kit.manage`) maupun tingkat Pemilik/Admin perusahaan: hanya peran yang dicentang yang membukanya (Superadmin
memegang semuanya). Menu dan halaman hanya tampil bagi yang memegang haknya. Seluruh integrasi dimatikan sekaligus dengan `features.integrations => false`.
Token dan kunci disimpan terenkripsi dan tidak pernah dikirim kembali ke browser; perubahan tercatat di log audit tanpa nilainya.

```php
use Lir\Kit\LirKit;

LirKit::sendWhatsApp('0812-3456-7890', 'Pesanan INV-1 dikirim.');   // ['ok' => bool, 'message' => string]
LirKit::sendTelegram('Pesanan baru masuk.');                         // ke chat bawaan, atau LirKit::sendTelegram($teks, $chatId)
LirKit::createPayment('INV-1', 150000, ['description' => 'Langganan', 'customer' => ['name' => 'Budi', 'email' => 'budi@contoh.co.id'], 'return_url' => 'https://app.test/terima-kasih']);

// Pengaturan perusahaan tertentu (mis. dari job antrean): parameter terakhir berisi model atau id perusahaan.
LirKit::sendWhatsApp('0812-3456-7890', 'Pesanan dikirim.', $company);
LirKit::createPayment('INV-1', 150000, [], $company);
```

Tanpa parameter perusahaan, yang dipakai perusahaan aktif; di job antrean tanpa perusahaan aktif, perusahaan utama.

- **WhatsApp:** Fonnte, WhatsApp Cloud API (Meta), atau gateway sendiri (menerima `POST` JSON `{to, message}`; alamatnya wajib `https` dan beralamat publik, diperiksa seperti webhook). Nomor ditulis bebas (`08...`, `+62...`, `62...`).
- **Telegram:** token dari @BotFather dan Chat ID tujuan.
- **Template pesan** (WhatsApp dan Telegram): diatur di halaman Notifikasi, dengan pratinjau di sebelahnya. Isian `{app}` (nama perusahaan; nama situs untuk perusahaan utama), `{pesan}` (isi dari `sendWhatsApp()`/`sendTelegram()`, wajib), dan `{waktu}`.
  Bawaannya `*{app}*` atau `{app}` di atas `{pesan}`; isi template dengan `{pesan}` saja untuk mengirim pesan apa adanya.
- **Pembayaran:** Midtrans (Snap) dan Xendit (Invoice), mode sandbox menyala secara bawaan. `createPayment()` mengembalikan `['ok', 'url', ...]`. Daftarkan **alamat notifikasi** yang tampil di halamannya
  di dashboard penyedia: `/lir-kit/payments/notify/{midtrans|xendit}` untuk perusahaan utama, dan `/lir-kit/payments/notify/{midtrans|xendit}/{slug-perusahaan}` untuk perusahaan lain.
  Kabar hanya diterima bila tanda tangannya benar dengan kunci perusahaan di alamat itu (Midtrans: SHA-512 dari order, status, jumlah, dan server key; Xendit: callback token),
  lalu dikirim sebagai event `Lir\Kit\Events\PaymentNotificationReceived` (`orderId`, `status` = `paid|pending|failed|expired`, `amount`, `payload`, `company` = slug atau `null`
  untuk perusahaan utama). Kabar yang sama bisa datang berulang: tangani dengan idempoten.

## 4h. Perintah Artisan dan Dokumentasi di dalam aplikasi

- **Pengaturan > Sistem > Perintah Artisan** (`features.commands`, starter `pages/settings/commands.tsx`) menjelaskan perintah kit dan perintah Laravel yang sering dipakai: kapan dipakai, contoh, opsi (dibaca dari perintahnya),
  dan tingkat risikonya. Halaman ini **tidak menjalankan** apa pun. Hanya Superadmin yang melihatnya: hak `commands_ability` (`lir-kit.commands`) tidak tampil di editor peran bagi admin, dan admin tidak bisa memberikan atau mencabutnya;
  Superadmin boleh memberikannya ke peran lain. Tambahkan perintah aplikasi lewat `commands.prefixes` (mis. `['lir-kit:', 'app:']`) dan `commands.notes`.
- **Pengaturan > Sistem > Dokumentasi** (`features.docs`, starter `pages/settings/docs.tsx`) menampilkan dokumen yang ikut dalam paket (markdown tanpa HTML mentah), agar klien bisa membacanya langsung.
  **Tiap topik punya haknya sendiri**, dan menu Dokumentasi tampil bila orangnya memegang salah satunya:

  | Topik | Hak (config) | Bawaan |
  |---|---|---|
  | Panduan pengguna | `docs_ability` | `null` = hak umum (`ability`) |
  | Riwayat perubahan | `changelog_ability` | `null` = mengikuti `docs_ability` |
  | Cara pakai | `docs_usage_ability` | `lir-kit.docs.usage`, khusus superadmin |
  | Penerapan | `docs_setup_ability` | `lir-kit.docs.setup`, khusus superadmin |
  | Pengaturan .env (`docs/PENGATURAN_ENV.md`, semua `LIR_*`) | `docs_env_ability` | `lir-kit.docs.env`, khusus superadmin |

  Hak khusus superadmin tidak tampil di editor peran bagi admin dan tidak bisa diberikan atau dicabut admin.

## 4i. Notifikasi lonceng seketika (Laravel Reverb)

Bawaan: lonceng bertanya sendiri tiap 60 detik (`GET /lir-kit/notifications`), dan berhenti bertanya saat tab tidak terlihat
atau 5 menit tidak ada aktivitas. Tidak ada paket, proses, atau langganan tambahan. Bila notifikasi baru harus muncul dalam
hitungan detik, nyalakan realtime lewat **Laravel Reverb** — server WebSocket milik Laravel sendiri, tanpa biaya/langganan.

Kit hanya menumpang di broadcasting aplikasi. Yang tetap milik proyek: paket `laravel/reverb`, proses `reverb:start`, kredensial
`REVERB_*`, dan `window.Echo` di frontend. Kit yang menyediakan event, izin kanal, dan cara lonceng mendengarnya.

### A. Proyek yang sudah memakai lir-kit

```bash
composer require susantokun/lir-kit:^1.1
php artisan lir-kit:update          # menyalin ulang resources/js/lir-kit (adapters.ts dipertahankan) + migrasi
git diff resources/js/lir-kit       # tinjau; adapters.ts milik proyek, pulihkan bila ikut berubah
php artisan lir-kit:doctor          # baris "Notifikasi seketika" sudah muncul (masih "Mati" sebelum dinyalakan)
```

Langkah pertama **tidak boleh dilewati**: tanpa `lir-kit:update`, `notification-bell.tsx` di proyek masih versi lama yang tidak
mengenal kanal, sehingga realtime tidak akan pernah aktif walau `REVERB_*` sudah benar.

Tidak butuh realtime? Berhenti di sini. Perilaku lonceng tetap polling 60 detik, tanpa paket atau proses baru.

### B. Server: pasang Reverb

```bash
composer require laravel/reverb
php artisan install:broadcasting --reverb
```

Yang ditulis perintah itu (semuanya milik proyek):

- `config/broadcasting.php` (koneksi `reverb`), `config/reverb.php`
- `routes/channels.php` dan `channels:` di `bootstrap/app.php` → rute `/broadcasting/auth`
- `.env`: `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`,
  `REVERB_PORT`, `REVERB_SCHEME`, serta pasangannya `VITE_REVERB_*` untuk browser
- paket npm `laravel-echo` dan `pusher-js` (di proyek React juga `@laravel/echo-react`), lalu build

`routes/channels.php` **tidak perlu diisi**: kanal `lir-kit.user.{id}` didaftarkan kit sendiri. Jangan daftarkan ulang.

**Dari mana nilainya.** Tidak ada dashboard Reverb. `REVERB_APP_ID` (angka acak), `REVERB_APP_KEY` dan `REVERB_APP_SECRET`
(string acak) dibuat sendiri — `reverb:install` membuatkannya. `REVERB_HOST/PORT/SCHEME` adalah alamat server Reverb:
`localhost`/`8080`/`http` untuk lokal, domain/`443`/`https` di produksi. `REVERB_APP_KEY` (server) harus **sama** dengan
`VITE_REVERB_APP_KEY` (browser); `REVERB_APP_SECRET` hanya untuk server dan jangan pernah dipakai di `VITE_*`.

Di VPS ada **dua pasang alamat** yang jangan tertukar. `REVERB_HOST/PORT/SCHEME` adalah alamat yang dipakai **backend** saat
mengirim event dan **browser** saat menyambung. Selain itu ada `REVERB_SERVER_HOST`/`REVERB_SERVER_PORT`: alamat yang
**di-bind** proses `reverb:start` itu sendiri (bawaan `0.0.0.0:8080`). Isi yang kedua dengan `127.0.0.1` dan biarkan Nginx
yang mem-proxy (bagian E), supaya port WebSocket tidak terekspos langsung ke internet. Bila `reverb:start` diberi `--host`/
`--port` di baris perintah — seperti unit systemd di bagian E — nilai baris perintah yang menang atas keduanya; anggap
`REVERB_SERVER_*` sebagai cadangan bila proses dinyalakan tanpa argumen.

### C. Nyalakan saklar kit

```php
// config/lir-kit.php milik proyek, di dalam 'notifications' => [...]
'realtime' => env('LIR_NOTIFY_REALTIME', true),
```
```dotenv
# .env
LIR_NOTIFY_REALTIME=true
```

Config proyek yang dipublikasikan versi lama **belum memuat kunci ini**, dan `lir-kit:update` tidak menyentuh config. Jadi
menaruh `LIR_NOTIFY_REALTIME=true` saja di `.env` belum berefek sebelum baris di atas ada. (Alternatif:
`php artisan lir-kit:install --realtime` — tetapi installer juga menulis ulang blok `features`.)

### D. Frontend: sambungkan `window.Echo`

`NotificationBell` membaca **`window.Echo`**, karena kit tidak memasang paket npm apa pun. Buat di `resources/js/app.tsx`
(entry Vite proyek), **di level modul** — bukan di dalam komponen — karena lonceng membaca nilainya saat mount.

Bungkus seluruh setup dengan **guard `VITE_REVERB_APP_KEY`** (pola yang sama dengan playground): bila variabel itu kosong,
Echo tidak dibuat sama sekali dan lonceng memakai polling. Dengan begitu menyalakan dan mematikan realtime di browser
**cukup lewat `.env`** — isi atau hapus `VITE_REVERB_APP_KEY`, lalu `npm run build` — tanpa menyentuh kode lagi. Tanpa
guard, `new Echo()` tetap membuka koneksi WebSocket walau server sudah berhenti menyiarkan (bagian I).

**D1. Proyek React hasil `install:broadcasting`** (paling umum). Perintah itu menyisipkan `configureEcho()` yang **tidak**
membuat `window.Echo`. Ganti sisipannya dengan blok berikut — sama isinya, plus guard:

```tsx
import { configureEcho, echo } from '@laravel/echo-react';

// Guard VITE_REVERB_APP_KEY: kosong = realtime mati di browser, tanpa koneksi WebSocket (bagian I).
if (import.meta.env.VITE_REVERB_APP_KEY) {
    configureEcho({
        broadcaster: 'reverb',
    });

    // Lonceng lir-kit mendengarkan kanal privatnya lewat window.Echo.
    (window as unknown as { Echo: unknown }).Echo = echo();
}
```

Urutannya penting: `echo()` harus dipanggil **setelah** `configureEcho()`, dan sebelum `void createInertiaApp({...})`.

**D2. Proyek tanpa `@laravel/echo-react`** — pakai Echo klasik:

```bash
npm install --save-dev laravel-echo pusher-js
```

```js
// resources/js/app.tsx (atau bootstrap.ts)
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
window.Pusher = Pusher;

// Guard VITE_REVERB_APP_KEY: kosong = realtime mati di browser, tanpa koneksi WebSocket (bagian I).
if (import.meta.env.VITE_REVERB_APP_KEY) {
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}
```

### E. Jalankan servernya

```bash
php artisan reverb:start     # development
```

Produksi — **systemd** (proses ini harus hidup terus, seperti worker antrean). Berkas unit `/etc/systemd/system/lir-reverb.service`:

```ini
[Unit]
Description=Laravel Reverb (lir-kit notifications)
After=network.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/app
# Path PHP absolut: systemd tidak memakai PATH shell Anda.
ExecStart=/usr/bin/php /var/www/app/artisan reverb:start --host=127.0.0.1 --port=8080
Restart=always
RestartSec=3
KillSignal=SIGTERM
TimeoutStopSec=10
StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now lir-reverb
sudo systemctl status lir-reverb
journalctl -u lir-reverb -f        # log langsung
```

Ingin log di berkas seperti cara lama? Ganti dua baris terakhir dengan
`StandardOutput=append:/var/www/app/storage/logs/reverb.log` dan `StandardError=append:/var/www/app/storage/logs/reverb.log`.

Unit di atas menunggu jaringan saja (`After=network.target`). Bila server juga menjalankan Redis untuk antrean dan ingin
Reverb menyala sesudah Redis siap, ganti baris itu menjadi `After=network.target redis-server.service` dan tambahkan
`Wants=redis-server.service` di bawahnya. Tanpa itu keduanya tetap jalan; urutan ini hanya menjamin Redis siap lebih dulu.

Tiga hal yang sering terlewat: **path PHP absolut** (`/usr/bin/php` atau `/usr/bin/php8.3`), `WorkingDirectory` adalah akar
proyek karena systemd tidak membaca `.env` (Laravel yang membacanya), dan bind ke `127.0.0.1` saja lalu biarkan Nginx
mem-proxy — port `8080` tidak perlu terbuka ke internet. Jangan jalankan sebagai `root`.

Nginx, supaya browser bisa WebSocket lewat domain yang sama (HTTPS):

```nginx
location ~ ^/(app|apps) {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_read_timeout 60s;
}
```

Bentuk akhir blok Reverb di `.env` VPS — tiga baris kredensialnya hasil `reverb:install` di proyek, `domain-anda` diganti
domain aplikasi, sisanya boleh disalin apa adanya:

```dotenv
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=456789
REVERB_APP_KEY=9f8e7d6c5b4a3210fedcba98
REVERB_APP_SECRET=5a4b3c2d1e0f9a8b7c6d5e4f3a2b1c0d
REVERB_HOST="domain-anda"
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

`REVERB_HOST/PORT/SCHEME` diisi domain publik karena itu alamat yang dipakai backend saat mengirim event (Nginx di atas
mem-proxy `/apps/...` juga, bukan hanya `/app/...` milik browser) dan browser saat menyambung. `REVERB_SERVER_HOST/PORT`
menahan proses Reverb di `127.0.0.1:8080`. Ekspansi `${REVERB_APP_KEY}` di `.env` valid: itulah bentuk yang ditulis
`reverb:install` (pola yang sama dengan `VITE_APP_NAME="${APP_NAME}"` bawaan Laravel), dan Vite pun memakai dotenv-expand
saat `npm run build` membaca `VITE_*` — satu nilai kunci untuk server dan browser, tanpa celah salah ketik. Sesudah
mengubah `.env`: `php artisan config:cache` saat deploy.

**Worker antrean wajib berjalan.** Event broadcaster dikirim lewat antrean, bukan langsung dari request yang menyimpan
notifikasi. Tanpa worker, lonceng tidak berbunyi walau WebSocket tersambung. Unit kedua, `/etc/systemd/system/lir-queue.service`:

```ini
[Unit]
Description=Laravel queue worker (lir-kit)
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/app
# --max-time + Restart=always = worker didaur ulang tiap jam (mencegah bocor memori).
ExecStart=/usr/bin/php /var/www/app/artisan queue:work --sleep=1 --tries=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

Setelah mengubah `.env` atau men-deploy: `php artisan config:cache && sudo systemctl restart lir-reverb lir-queue`.
`php artisan reverb:restart` hanya menulis penanda di cache (berguna untuk banyak server dengan cache bersama); untuk satu
server, `systemctl restart` adalah cara paling pasti.

### F. Yang dikirim kit

Setelah pemberitahuan tersimpan (dan setelah transaksi database selesai), kit menyiarkan event
`notice.sent` ke kanal privat `lir-kit.user.{id}`, hanya ke pemiliknya (izin didaftarkan `Broadcast::channel()`; rute
`/broadcasting/auth` milik aplikasi). Isinya **hanya kanal**: lonceng lalu mengambil daftar dari `GET /lir-kit/notifications`,
sehingga judul dan pesan tampil dalam bahasa pembaca dan status terbaca tidak basi. Pemberitahuan yang sudah pernah diterima
(dedupe) tidak disiarkan dua kali.

### G. Memeriksa

```bash
php artisan lir-kit:doctor                    # baris "Notifikasi seketika" → OK
php artisan route:list | grep broadcasting    # ada GET|POST broadcasting/auth
```

Di browser: Console `window.Echo` **bukan** `undefined`; Network → filter **WS** menunjukkan koneksi
`ws://localhost:8080/app/<key>` dengan status `101 Switching Protocols`. (`window.Echo` = `undefined` juga sah **bila**
memang dimatikan lewat `VITE_REVERB_APP_KEY` kosong — itu saklarnya, bukan gejala — lihat bagian I.)

Uji notifikasi tanpa reload (pilih satu):

```bash
php artisan tinker
>>> \Lir\Kit\LirKit::notify(\App\Models\User::first()->id, 'Tes realtime', 'Cek lonceng', '/dashboard');
```

```bash
php artisan tinker --execute='\Lir\Kit\LirKit::notify(\App\Models\User::first()->id, "Tes realtime", "Cek lonceng", "/dashboard");'
```

Badge lonceng harus berubah dalam ±2 detik untuk user yang sedang login di browser. Perhatikan: `>>>` adalah prompt Tinker,
bukan bagian perintah — jangan digabung dengan `php artisan tinker` dalam satu baris.

### H. Bila gagal

| Gejala | Sebab | Perbaikan |
|---|---|---|
| `Pusher\Pusher::__construct(): Argument #1 ($auth_key) must be of type string, null given` — di **semua** perintah artisan | Kunci `REVERB_*` belum terbaca. Sejak `install:broadcasting`, `routes/channels.php` dijalankan **setiap boot** dan memanggil `Broadcast::channel()`, jadi driver broadcaster dibuat sebelum perintah apa pun berjalan | 1) `php artisan tinker --execute="dump(config('broadcasting.connections.reverb'));"` — `key`/`secret`/`app_id` harus terisi. 2) Isi `.env` yang benar-benar dipakai (dengan `--env=production`, berkasnya `.env.production`). 3) `php artisan config:clear` — config ter-cache menyimpan nilai `env()` lama (null) sampai dibersihkan |
| Baris `REVERB_APP_KEY=` ada tetapi kosong, dan `reverb:install` tidak mengisinya | `reverb:install` **melewati** variabel yang sudah ada di `.env`, termasuk baris kosong | Hapus baris `REVERB_*`/`VITE_REVERB_*` yang kosong lalu jalankan `php artisan reverb:install`; atau isi manual — nilainya dibuat sendiri, bebas, yang penting konsisten |
| `php artisan reverb:install` seperti menggantung | `config/reverb.php` sudah ada, dan `vendor:publish` di dalamnya menunggu jawaban "overwrite?" yang **tidak ditampilkan** | `Ctrl+C` (aman). Ulangi dengan `php artisan reverb:install -n`, atau hapus `config/reverb.php` lebih dulu |
| `> was unexpected at this time.` | `>>>` dianggap bagian perintah; `>` adalah redireksi di PowerShell/cmd | Ketik `php artisan tinker` dulu, baru perintahnya di prompt `>>>` (bagian G) |
| `window.Echo` = `undefined` di Console | Baris D1/D2 belum ditambahkan, build lama, atau `VITE_REVERB_APP_KEY` kosong (saklar bagian I) | Tambahkan di `resources/js/app.tsx` lalu `npm run build`; isi kuncinya bila realtime dimaukan |
| Koneksi WS ditolak / `403` di `/broadcasting/auth` | Rute izin kanal tidak memakai sesi login yang sama, atau pengunjung tamu | Pastikan `/broadcasting/auth` berada di middleware `web` dan guard-nya sama dengan `LIR_GUARD` (bawaan `web`) |
| WS tersambung (`101`) tetapi badge tidak berubah | Worker antrean mati, `LIR_NOTIFY_REALTIME` belum terbaca, atau `notification-bell.tsx` masih versi lama | Jalankan `php artisan queue:work`; cek `config('lir-kit.notifications.realtime')`; jalankan `php artisan lir-kit:update` |
| `reverb:start` gagal karena port dipakai | Port `8080` dipakai proses lain | Ganti `REVERB_PORT` **dan** `VITE_REVERB_PORT` dengan nilai sama, lalu `php artisan config:clear` dan build ulang |

Kesiapan Sistem (dan `php artisan lir-kit:doctor`) punya pemeriksaan **Notifikasi seketika** yang menyebut penyebabnya: saklar
mati, `BROADCAST_CONNECTION` masih `null`/`log`, kunci broadcaster kosong, atau rute `/broadcasting/auth` belum ada. Selama itu,
lonceng tetap memakai polling — realtime yang salah setel tidak membuat notifikasi hilang. Kit sendiri (sejak 1.1.1) tidak
membuat driver broadcaster bila kunci kosong; yang tetap menuntut kunci adalah `routes/channels.php` milik aplikasi.

### I. Mematikan

Nyala-mati realtime cukup lewat `.env` — dua saklar, satu untuk tiap sisi:

```dotenv
LIR_NOTIFY_REALTIME=false
VITE_REVERB_APP_KEY=
```

`LIR_NOTIFY_REALTIME=false` (atau hapus barisnya): server berhenti mendaftarkan kanal dan mengirim event, Kesiapan Sistem
kembali "Mati", lonceng memakai polling. `VITE_REVERB_APP_KEY` dikosongkan (atau barisnya dihapus — di contoh produksi
bagian E berarti menghapus `VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"`): guard di D1/D2 membuat Echo tidak dibuat, jadi
browser tidak membuka koneksi WebSocket sama sekali. `BROADCAST_CONNECTION` tidak perlu diubah — dengan saklar server
mati, kit memang tidak mengirim apa pun; driver `reverb` maupun `log` sama-sama diam.

Tiga langkah penerapannya, dan dua jebakannya:

```bash
npm run build                    # nilai VITE_* ditempel saat build, bukan saat halaman dibuka
php artisan config:clear         # config ter-cache mengabaikan seluruh perubahan .env; cache ulang bila deploy memakai cache
php artisan octane:reload        # aplikasi di Octane/FrankenPHP menahan config lama di memori; bila driver tidak mendukung, restart layanannya
```

Setelah itu proses `reverb:start` boleh dihentikan — `sudo systemctl disable --now lir-reverb` (nama unit milik Anda) —
karena tidak ada yang menyambung lagi; atau dibiarkan menyala tanpa pemakai. Paket Reverb boleh tetap terpasang. Untuk
mematikan loncengnya sekalian: `features.notifications => false`.

## 5. Pakai layar pengaturan

**CC email** (Pengaturan > Email, paling banyak 10 alamat) menerima salinan email aplikasi selama "Pakai server email ini" menyala.
Email yang bisa dipakai masuk ke akun **tidak pernah disalin**: kode masuk, undangan, atur ulang kata sandi, verifikasi email, dan tautan ganti email
(konfirmasi alamat baru dan pembatalan dari alamat lama), termasuk turunannya.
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
Tautan buatan sendiri hanya menerima `https://`, `http://`, atau alamat internal berawalan `/` (tidak `javascript:`, tidak `//host` atau `/\host`, dan tanpa backslash). Tautan lama yang tidak memenuhi aturan ini tidak dikirim ke halaman.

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
Starter memakainya di sidebar (`layouts/app-layout.tsx`). Halaman masuk (`AuthSplitLayout`) juga memakai nama dan logonya, dengan deskripsi singkat di bawah nama; logo yang belum diisi diganti `logo` dari `config/brand.ts`. Berkas disimpan di disk `lir-kit.disk` (null = disk bawaan) dan disajikan lewat rute kit, jadi disk privat pun aman.
**SEO.** `AppShell` dan `AuthSplitLayout` mengisi `<head>` lewat `SiteHead` (`@/lir-kit/layouts/site-head`): judul, deskripsi (tagline situs), `robots`, `canonical`, Open Graph, kartu Twitter, dan favicon situs atau perusahaan aktif.
Halaman di balik login dan halaman auth lain `noindex, nofollow`; halaman masuk (dan daftar) memberi `indexable` sehingga boleh diindeks. Untuk mesin pencari dan pratinjau tautan
(WhatsApp, Slack) yang tidak menjalankan JavaScript, pasang meta sisi server di `<head>` `app.blade.php`, sebelum `@inertiaHead`:
```blade
@include('lir-kit::seo')
```
Setelah halaman jalan, `SiteHead` menggantinya sesuai halaman. Bingkai buatan sendiri cukup memakai `<SiteHead title="..." />` menggantikan `<Head>`.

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
starter: `pages/settings/design.tsx`). Perubahan langsung terlihat sebelum disimpan. **Tema siap pakai** mengisi semua pengaturan sekali klik: Korporat, Modern (ungu di atas putih bersih), Elegan (abu kebiruan), Hutan, Grafit (gelap dengan aksen hijau limau), Minimal,
tema bidang usaha Kesehatan (biru kehijauan yang bersih), Keuangan (zamrud dan emas), Pendidikan (biru dan kuning), Konstruksi (arang dan kuning keselamatan),
Kuliner (merah tomat dan krem), Logistik (jingga dengan menu gelap), Kreatif (fuksia, huruf Bricolage Grotesque), Nusantara (batik kawung), Samudra, dan Mewah, ditambah dua tema premium Keraton (biru tua dan emas) dan Galaksi (nila dan sian, kartu kaca),
Hacker (hijau terminal di atas hitam, huruf JetBrains Mono, hujan kode biner, dan halaman masuk dengan panel terminal),
Programmer (biru editor di atas abu gelap, simbol kode, dan halaman masuk dengan jendela editor kode), serta SAP Signature (biru pucat, tombol dan menu terpilih kuning, kartu berbilah judul, dan halaman masuk dengan editor ABAP, meniru tema SAP Signature di SAP GUI).

| Kunci config `design.*` | Pilihan |
|---|---|
| `color` | `blue`, `green`, `teal`, `violet`, `rose`, `red`, `orange`, `slate`, `lime`, `health`, `finance`, `education`, `construction`, `culinary`, `logistics`, `creative`, `batik`, `ocean`, `sunset`, `gold`, `royal`, `galaxy`, `hacker`, `programmer`, `sap` (tombol utamanya kuning), `#rrggbb`, atau `default` |
| `font` | `system`, `inter`, `jakarta`, `poppins`, `nunito`, `manrope`, `outfit`, `space` (Space Grotesk), `bricolage` (Bricolage Grotesque), `sora`, `lora` (huruf berkait), `mono` (JetBrains Mono, selebar mesin tik) |
| `font_size` | `small`, `normal`, `large` |
| `radius` | `none`, `small`, `medium`, `large` |
| `appearance` | `light`, `dark`, `system`: mode awal bagi yang belum memilih sendiri |
| `sidebar_style` | `plain`, `tinted`, `dark`, `brand` |
| `sidebar_variant` | `sidebar`, `floating`, `inset` |
| `content_width` | `full`, `boxed` |
| `background` | `plain`, `tinted`, `gradient`, `dots`, `grid`, `kawung`, `geometric`, `binary` (hujan kode biner), `code` (simbol kode), `window` (lebih pekat, bilah atas bergradasi seperti aplikasi desktop): latar isi; selain `plain`, latar, garis, dan warna redup diwarnai tipis warna utama |
| `card_style` | `bordered`, `elevated`, `glass` (kaca buram, paling terlihat di atas `gradient`), `titled` (judul kartu menjadi bilah bergradasi) |
| `auth_layout` | `split`, `split-right`, `centered` |
| `auth_background` | `dots`, `grid`, `aurora`, `binary` (hujan kode biner; pada tata letak dua sisi panelnya menjadi layar terminal hitam yang mengetik poin unggulan; diam bila animasi dikurangi), `code` dan `abap` (sama, tetapi panelnya berisi jendela editor kode atau editor ABAP bergaya SAP GUI), `plain` |

Semua bawaannya `null`, artinya halaman memakai tampilannya sendiri. Nilai di config adalah bawaan pemasangan; admin boleh menimpanya, dan pilihan **Bawaan** kembali ke config.

**Warna saat pemasangan:**

```bash
php artisan lir-kit:install --color=blue          # atau --color="#0ea5e9"; tanpa --color, installer bertanya
```

Nilainya disimpan di `config/lir-kit.php` (`design.color`); `LIR_THEME_COLOR` di `.env` didahulukan. Pengaturan lain diisi langsung di config. Bila config di-cache, jalankan `php artisan config:clear`.

> **Google Fonts:** selain `system`, huruf dimuat peramban pengunjung dari `fonts.googleapis.com` (permintaan ke pihak ketiga). Untuk aplikasi tertutup, tanpa internet, atau dengan CSP ketat,
> pakai `system` atau biarkan kosong.

Syaratnya prop `site` dibagikan (`LirKit::site()`, lihat 6c) dan halaman memakai `AppShell` atau `AuthSplitLayout`. Untuk bingkai buatan sendiri, panggil `useDesign()` dari `@/lir-kit/design`
(mengembalikan desain yang berlaku; huruf, warna, dan sudut diterapkan otomatis). Warna utama juga dipakai pada garis atas email kit dan grafik: selama ada warna utama, `--chart-1` adalah warna itu
dan `--chart-2` sampai `--chart-5` dipilih kit: warna kedua tema (bila ronanya cukup jauh), lalu warna palet yang ronanya berjauhan satu sama lain dan tidak memasangkan merah dengan hijau,
digelapkan atau diterangkan seperlunya agar kontrasnya terhadap kartu minimal 3:1 di mode terang dan gelap (warna grafik di `app.css` dipakai lagi bila warnanya `default`). Untuk kode warna sendiri, warna teks tombol dipilih otomatis,
tetapi periksa sendiri warna yang sangat terang di mode terang.

**Animasi.** `useDesign()` memasang gaya animasi kit (`motion.ts`, elemen `<style id="lir-motion">`): anak langsung elemen bertanda `data-lir-stagger`
(isi halaman `AppShell`) naik sedikit berurutan, kartu (`data-slot="card"`) mendapat bayangan tipis berwarna saat disorot (lewat `--tw-shadow` di layer `components`,
jadi garis tepi dan bayangan gaya kartu tetap ada), dan garis grafik bertanda `data-lir-draw` tergambar saat pertama tampil. Memilih tema siap pakai dan ganti terang/gelap
memakai View Transitions (lingkaran dari titik klik; `theme-transition.ts`).
Bila perangkat meminta gerakan dikurangi (`prefers-reduced-motion`) atau orangnya menyalakan **Kurangi animasi** di Akun > Tampilan (`AppearanceCard`), animasi tidak
dimatikan semua: geser, membesar, dan berputar dihapus (termasuk animasi `animate-in` tw-animate dan elemen bertanda `data-lir-lift`), kilau `data-lir-shine` disembunyikan,
dan sisanya (isi halaman, grafik, ganti tema, angka) memudar atau bergerak singkat. Pilihan itu disimpan di `localStorage` (`lir-reduce-motion`) dan di akun
(`lir_user_preferences.reduce_motion`, lewat `PUT /lir-kit/preferences`), lalu menandai `<html data-lir-motion="reduce">`. Untuk animasi buatan sendiri, cek `reducedMotion()`
dari `@/lir-kit/motion` lalu ganti gerakan dengan pudar, atau beri `data-lir-lift` pada elemen yang terangkat atau membesar saat disorot.

**Isi halaman masuk.** Kartu **Halaman masuk** dan **Tulisan halaman masuk** di Pengaturan > Desain (bagian dari `DesignSettingsCard`, hanya untuk aplikasi atau MAIN) mengatur tata letak, latar, dan tulisan panel samping semua halaman auth (masuk, lupa dan atur ulang kata sandi, konfirmasi kata sandi, verifikasi dua langkah dan email): judul, kalimat di bawahnya, sampai 5 poin (teks dan ikon dari daftar ikon menu), dan catatan bawah.
Pratinjaunya berubah selagi diketik, dan tombol **Simpan desain** menyimpan desain dan tulisan sekaligus. Beri `<DesignSettingsCard authBrand={authBrand} />` (seperti halaman starter) agar kolom yang kosong menampilkan teks bawaan dari `config/brand.ts`.
Disimpan di `lir_settings` kunci `auth_page` (tanpa migrasi), lewat `GET|PUT /lir-kit/auth-page` (ability desain, `lir.platform:main`), dan dibagikan sebagai `site.auth` (`LirKit::authPage()`).
`AuthSplitLayout` memakainya di atas `headline`, `tagline`, `points`, dan `footer` dari `config/brand.ts`; isian yang kosong tetap memakai `brand.ts`. Teks yang disimpan tampil apa adanya di semua bahasa.
## 6g. Kesiapan sistem

**Pengaturan > Sistem > Kesiapan Sistem** (`<SystemHealthCard />` dari `@/lir-kit/system-health-card`; starter: `pages/settings/system-health.tsx`, alamat `/settings/system-health`) dan `php artisan lir-kit:doctor` memeriksa hal yang sama: `APP_ENV`, mode debug, HTTPS, cookie sesi aman, database dan migrasi, penyimpanan berkas, antrean dan workernya, penjadwal, pengiriman email, serta keutuhan log audit. Perintahnya berstatus gagal bila ada pemeriksaan yang gagal, jadi bisa dipakai di skrip deploy.

Pemasangan kit juga diperiksa:

| Pemeriksaan | Hasil |
|---|---|
| Akun demo | akun `@example.com` (kata sandi akun demo diketahui umum): **gagal** di production, peringatan di luar mesin lokal |
| Pengiriman email | peringatan bila mailer `log` atau `array` di production (kode masuk, undangan, dan atur ulang kata sandi tidak terkirim) |
| Izin pengaturan | peringatan bila ability `lir-kit.manage` (config `ability`) belum didefinisikan dan tidak diberikan lewat peran kit |
| Superadmin | peringatan bila belum ada yang memegangnya; hanya bila bagian `access` aktif dan `register_gate` menyala |
| Komponen React kit | peringatan bila versi di `resources/js/lir-kit` belum tercatat atau berbeda dari paket (jalankan `lir-kit:update`); hanya bila folder itu ada |


- Yang boleh melihat: config `health_ability` (bawaan `null` = `lir-kit.manage`; setel `'lir-kit.health'` agar hanya Superadmin dan peran yang diberi hak **Memantau sistem**). Antrean & Jadwal punya hak sendiri, `queue_ability` (`'lir-kit.queue'`, hak **Melihat antrean & jadwal** di editor peran); selama belum diatur, ia mengikuti `health_ability`.
- Penjadwal dikenali dari detak yang dijadwalkan kit tiap menit, jadi cron `schedule:run` (atau `schedule:work`) harus berjalan. Worker antrean dikenali dari detaknya sendiri. Keduanya disimpan di cache: pakai driver cache yang dibagi antar proses (bukan `array`).
- Integrasi milik aplikasi (SAP, OCR, AI, dan lainnya) bukan di halaman ini: tambahkan halamannya di folder **Pengaturan > Integrasi** (`folder.integrasi` pada `config/nav.ts`), satu halaman dan satu hak akses per sambungan. Bila pengaturannya per perusahaan, simpan di tabel milik aplikasi dengan trait `BelongsToTenant` dan kredensialnya ber-cast `encrypted:array`.

### Antrean & Jadwal

Halaman **Pengaturan > Sistem > Antrean & Jadwal** (`<QueueMonitor />` dari `@/lir-kit/queue-monitor`; starter: `pages/settings/queue-monitor.tsx`) memantau secara langsung (diperbarui tiap 5 detik, bisa dijeda):

- **Worker dan penjadwal**: hidup atau berhenti, dari detak yang sama dengan Kesiapan Sistem.
- **Ringkasan 24 jam**: job selesai, gagal, rata-rata dan p95 durasi, job per menit, serta isi tiap antrean (menunggu, tertunda, dikerjakan, terlama menunggu).
- **Aktivitas per jam** (selesai dan gagal) dan **job terbanyak** dengan durasinya.
- **Riwayat** job dan tugas terjadwal: saring per status, cari nama, klik yang gagal untuk melihat galatnya.
- **Job gagal** dari tabel `failed_jobs` Laravel: lihat jejaknya, ulangi (`queue:retry`) atau hapus, satu atau semua. Keduanya dicatat di log audit (`ulang_job_gagal`, `hapus_job_gagal`).
- **Jadwal**: semua tugas `routes/console.php` dalam kalimat ("Setiap hari pukul 07:00"), hitung mundur ke jalan berikutnya, dan hasil terakhirnya. Tiap tugas punya keterangan dan, setelah konfirmasi, bisa:
  - **dijalankan sekarang**, di proses konsol tersendiri (`proc_open` dan PHP CLI harus tersedia bagi server web). Syarat `->when()`/`->skip()` tidak diperiksa, tetapi `->environments()` dan `->withoutOverlapping()` tetap berlaku. Di Linux tugas yang lebih dari 20 detik diteruskan di latar belakang;
  - **dinonaktifkan** dan diaktifkan lagi. Pilihannya mengikuti nama dan waktu jadwalnya: bila salah satunya diubah di kode, tugas itu aktif lagi. Pilihannya disimpan di `lir_settings` dan dibaca lewat cache, jadi server web dan cron harus memakai cache yang sama.
  - Dicatat di log audit (`jalankan_jadwal`, `nonaktifkan_jadwal`, `aktifkan_jadwal`). `lir-kit-heartbeat` tidak bisa dijalankan atau dinonaktifkan, dan `lir-kit-license-check` tidak bisa dinonaktifkan. Closure tanpa nama yang waktunya sama juga tidak: beri `->name('...')`.

Riwayat dicatat kit dari event antrean dan penjadwal Laravel ke tabel `lir_job_runs` (migrasi kit) dan dibersihkan tiap hari oleh penjadwal. Pencatatan tidak pernah menggagalkan job.
Hak aksesnya `queue_ability` (bila kosong, sama dengan Kesiapan Sistem: `health_ability`); bagiannya `features.health`. Datanya selalu dari antrean dan penjadwal proyek itu sendiri, jadi di proyek yang baru dipasang halamannya kosong sampai ada job dan tugas terjadwal yang berjalan (tugas bawaan kit sudah tercatat). Atur di config:
```php
'monitor' => [
    'record' => env('LIR_MONITOR_RECORD', true), // false = tidak mencatat riwayat
    'keep_days' => 7,                             // lama riwayat disimpan
    'queues' => [],                               // antrean lain yang dipantau, mis. ['emails', 'reports']
    'tasks' => [                                  // keterangan tugas terjadwal, per nama atau perintah
        'laporan:kirim' => ['summary' => 'Mengirim laporan harian.', 'detail' => 'Penjelasan panjang di tombol bantuan.'],
    ],
],
```

## 6h. Install seperti aplikasi (PWA)

Chrome dan Edge menampilkan tombol **Install** di address bar (dan menu ⋮ > **Install …**) saat aplikasi memenuhi syarat installability: dibuka lewat **HTTPS atau localhost**, punya `<link rel="manifest">`, dan manifestnya memuat `name`/`short_name`, ikon 192px dan 512px, `start_url`, serta `display`. **Service worker tidak diperlukan** untuk tombol itu sejak Chrome 108 (ponsel) dan 112 (desktop); service worker baru dibutuhkan bila aplikasi harus jalan offline, atau bila Anda memakai `beforeinstallprompt` untuk tombol install sendiri.

Dengan bagian `pwa` menyala (bawaan), kit menyediakan:

| Yang disiapkan | Lokasi |
|---|---|
| Manifest; namanya dari Pengaturan > Situs (lalu `APP_NAME`), warnanya dari Pengaturan > Desain | `GET /site.webmanifest` (`lir-kit.manifest`), dibangun `ManifestController` |
| Tag `<head>`: manifest, `theme-color` (bila ada warna), dan judul iOS | `@include('lir-kit::pwa')` di `resources/views/app.blade.php` |
| Ikon 192px dan 512px bawaan kit | `public/pwa/icon-192.png`, `public/pwa/icon-512.png` |
| Nama, short name, `start_url`, `scope`, `display`, warna, dan ikon | grup `pwa` di `config/lir-kit.php` |

Pada proyek yang sudah berjalan, salin ikonnya sekali:

```bash
php artisan vendor:publish --tag=lir-kit-pwa
```

lalu tambahkan satu baris di `<head>` `resources/views/app.blade.php` (proyek dari `lir-kit:install --fresh` sudah memuatnya):

```blade
@include('lir-kit::seo')
@include('lir-kit::pwa')
```

- **Ganti ikonnya** dengan logo aplikasi: `public/pwa/icon-192.png` (192×192) dan `icon-512.png` (512×512), keduanya PNG. Manifest bawaan memakai ikon 512 juga sebagai `maskable`; ikon maskable sebaiknya berlatar penuh dan tanpa sudut transparan. `lir-kit:install` tidak menimpa ikon yang sudah ada tanpa `--force`, dan `lir-kit:update` tidak menyentuhnya.
- **Nama** diambil dari Pengaturan > Situs bila sudah diisi, jadi mengganti nama aplikasi tidak perlu menyunting manifest. `short_name` bawaannya 12 huruf pertama nama itu; isi `pwa.short_name` untuk nama pendek sendiri.
- **Warna:** `pwa.theme_color` null berarti warna Pengaturan > Desain (`design.color`). Tanpa warna sama sekali, `theme-color` tidak ditulis (aplikasi memakai warna CSS-nya sendiri) dan manifest memakai `#171717`.
- **Aplikasi di subfolder:** sesuaikan `pwa.start_url` dan `pwa.scope` (mis. `/app` dan `/app`).
- **Satu manifest per alamat (origin):** nama dan ikon tidak bisa berbeda per perusahaan. Bila tiap perusahaan punya domainnya sendiri, atur `pwa.name` dan ikonnya per domain.
- **Mematikan:** `features.pwa => false` menghapus rute manifest, dan `@include('lir-kit::pwa')` tidak menulis apa pun. Aplikasi yang sudah terpasang tetap ada di perangkat.
- **Batas bagian ini:** tidak ada cache offline dan tidak ada tombol install di dalam aplikasi. Untuk keduanya tambahkan service worker sendiri (mis. `vite-plugin-pwa`); `beforeinstallprompt` mensyaratkan service worker dengan `fetch` handler.
- **Memeriksa:** DevTools > **Application > Manifest** (nama, ikon, dan `start_url` terbaca), lalu **Application > Manifest > Installability**. Di `http://namaprojek.test` (Laragon tanpa SSL) tombol Install biasanya tidak muncul; buka lewat `https://` atau `http://localhost`.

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
| `DashboardGrid`, `ArrangeLayoutButton` | `dashboard-grid` | kisi kartu yang urutan, lebar, dan tampilnya diatur tiap orang | `layoutKey`, `cards`, `editing`, `onEditingChange` |

**Susunan dashboard (`DashboardGrid`).** Kartu dikirim sebagai larik `{ id, title, size, sizes?, content }`; `size` adalah lebar bawaan
(`xs` seperempat, `sm` sepertiga, `md` setengah, `lg` dua pertiga, `full` penuh) dan `sizes` membatasi lebar yang boleh dipilih. Kolomnya mengikuti lebar area isi
(container query), jadi di HP semua kartu penuh dan di tablet dua kolom. Tombol ikon **Atur tata letak** (`ArrangeLayoutButton`, ukurannya sama dengan tombol biasa sehingga muat di samping `DateRangePicker`) membuka mode atur: kartu diseret, dipindah dengan tombol panah
(untuk HP dan papan ketik), diubah lebarnya, atau disembunyikan; **Kembalikan bawaan** menghapus susunan orang itu. Susunan disimpan di `localStorage`
(`lir-layout:{layoutKey}`) dan di akun (`lir_user_preferences.layouts`, JSON per `layoutKey`, maksimal 30 halaman, lewat `PUT /lir-kit/preferences` dengan
`layout: { key, items }`; `items: null` mengembalikan bawaan), lalu dibagikan sebagai `site.preferences.layouts`. Kartu yang belum ada di susunan tersimpan
muncul di dekat tempat bawaannya, dan kartu yang sudah dihapus dari kode diabaikan, jadi menambah atau membuang kartu tidak merusak susunan lama. `id` kartu jangan diganti
(huruf, angka, titik, garis bawah, tanda hubung). Hak akses per kartu tetap urusan aplikasi: cukup jangan masukkan kartunya ke larik.

```tsx
const [arranging, setArranging] = useState(false);
<PageHeader title="Dashboard" actions={<ArrangeLayoutButton editing={arranging} onEditingChange={setArranging} />} />
<DashboardGrid layoutKey="dashboard" cards={cards} editing={arranging} onEditingChange={setArranging} />
```

Tanpa `editing`, tombolnya tampil sendiri di atas kisi.

**Asisten AI (Laravel Boost):** paket menyertakan panduan tampilan (bingkai halaman, posisi tombol, daftar, formulir, dashboard) supaya layar buatan Claude Code sama gayanya dengan kit. Jalankan `php artisan boost:install` lalu pilih `susantokun/lir-kit`, atau tambahkan `"packages": ["susantokun/lir-kit"]` di `boost.json`. Panduan mengarahkan, bukan menjamin: tetap periksa hasilnya.
Paket juga membawa skill `git-commit` (format pesan commit), `changelog-generator` (menyusun CHANGELOG), dan `shadcn` (menambah dan memeriksa komponen shadcn/ui); ketiganya terpasang ke `.claude/skills` saat `boost:install` atau `boost:update`.
`lir-kit:install` dan `lir-kit:update` menambahkan server MCP `shadcn` (`npx shadcn@latest mcp`) ke `.mcp.json` proyek tanpa mengubah server lain (mis. `laravel-boost`) atau `shadcn` yang sudah Anda atur sendiri. Di production langkah ini dilewati.

Halaman masuk, lupa kata sandi, atur ulang, 2FA, dan verifikasi email sengaja tetap berkas starter milik proyek (tempat merek dan teks Anda), sehingga perubahannya tidak ikut lewat update.


## 8. Cara update (rinci)

Kit memakai **semver** dan `CHANGELOG.md` mencatat tiap rilis. Alurnya:

```bash
composer update susantokun/lir-kit      # backend + migrasi baru ikut otomatis
php artisan lir-kit:update              # komponen React, migrate, dan langkah Upgrade dari CHANGELOG
git diff resources/js/lir-kit           # tinjau
php artisan test && pnpm run build
```

`lir-kit:update` menyalin komponen React yang baru dan berubah ke `resources/js/lir-kit`, **mempertahankan `adapters.ts` yang sudah Anda ubah** (yang belum pernah diubah ikut diperbarui),
menghapus berkas yang tidak dipakai lagi oleh kit (bila isinya belum diubah), menjalankan `migrate`, lalu menampilkan bagian **Upgrade** CHANGELOG untuk setiap versi yang dilewati.
`--dry-run` menampilkan rencananya tanpa mengubah apa pun; `--no-migrate` melewati migrasi.
Di production `migrate` meminta konfirmasi dulu: tambahkan `--force` di skrip deploy. Bila migrasi tidak berjalan (dijawab tidak, atau tidak ada terminal untuk bertanya), perintah berakhir gagal (kode keluar bukan 0).

Versi yang terpasang dicatat di `resources/js/lir-kit/.lir-kit.json` (ikut di-commit). Bila catatan itu tidak ada:
sebutkan versi lamanya, misalnya `php artisan lir-kit:update --from=1.0.0`, agar langkah Upgrade yang dilewati ikut tampil. Tanpa catatan, berkas yang tidak ada di kit hanya didaftar, tidak dihapus.
`vendor:publish --tag=lir-kit-js --force` tetap bisa dipakai, tetapi menimpa `adapters.ts`.

Aturan supaya update mulus:

- **Backend tidak perlu disalin**; ia hidup di `vendor/` dan diperbarui lewat Composer. Perilaku diubah lewat `config/lir-kit.php` dan `LoginHooks`, bukan dengan mengedit paket.
- **Frontend disalin** (karena memakai komponen UI dan gaya milik aplikasi Anda). Jangan edit file kit selain `adapters.ts`; bila perlu mengubah, bungkus komponennya di file Anda sendiri. Dengan begitu `--force` aman.
- **Migrasi tidak pernah diubah**; perubahan skema datang sebagai file migrasi baru, jadi `migrate` cukup.
- **Versi mayor (2.0)** boleh memecah kompatibilitas; baca bagian "Upgrade" di CHANGELOG.
- Kunci pengaturan yang tersimpan di tabel `lir_settings` (`login_method`, `mail`, `login_code_email`) dijaga kompatibel; kunci baru selalu punya default.


## 9. Pengembangan paket: playground (rinci)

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
