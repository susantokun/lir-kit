# Menerapkan lir-kit

Panduan langkah demi langkah. Rujukan lengkap ada di `README.md`; perubahan per versi di `CHANGELOG.md`.

Kit punya dua lapis:

- **Paket**: backend di `vendor/` (diperbarui lewat Composer) dan komponen React yang disalin ke `resources/js/lir-kit` (boleh ditimpa saat update).
- **Starter**: halaman, `app-layout`, `config/brand.ts`, `config/nav.ts`, CSS. Diterbitkan sekali, lalu **milik proyek**.

## Prasyarat

- [ ] PHP 8.3+, Laravel 12/13, Inertia (React), Tailwind v4
- [ ] `lucide-react` terpasang
- [ ] Paket npm `@base-ui/react`, `class-variance-authority`, `clsx`, `tailwind-merge`, `react-day-picker`, dan `cn()` di `@/lib/utils` (lihat A0)
  - Komponen dasar (button, card, field, sidebar, dan lainnya) dibawa kit sendiri di `@/lir-kit/ui/*`; `@/components/ui` milik proyek tidak dipakai kit
- [ ] Ekstensi PHP `sodium` bila memakai License
- [ ] Tag versi terbaru sudah terbit di Packagist dan `CHANGELOG.md` mencakup fitur yang ingin dipakai

---

## Memilih jalur

| Keadaan | Jalur |
|---|---|
| Proyek baru tanpa tim | [D. Proyek baru dari nol](#d-proyek-baru-dari-nol-tanpa-starter-kit): satu perintah |
| Proyek baru dari starter kit React Laravel | [A](#a-proyek-baru), atau [C](#c-proyek-baru-dengan-teams) bila memakai teams |
| Proyek yang sudah berjalan | [B](#b-proyek-yang-sudah-berjalan) |

## Cara tercepat: installer

```powershell
composer require susantokun/lir-kit
php artisan lir-kit:install
```

Installer menampilkan daftar bagian (login OTP, email, menu, pengguna dan peran, audit, situs, license, bahasa, desain, SSO, sesi dan riwayat login), menulis pilihan ke `config/lir-kit.php`,
menjalankan `migrate`, menyalin komponen React, dan (bila Anda setuju) hanya halaman starter milik bagian yang dipilih. Di akhir ia mencetak langkah manual
yang relevan (Gate, `share()`, dan lainnya). Aman diulang untuk mengubah pilihan.

Tanpa pertanyaan (skrip, CI): `php artisan lir-kit:install --only=otp,audit --starter` atau `--all`. Opsi lain: `--color=blue` (warna utama, README 6f), `--username` dan `--phone` (kolom username dan telepon, README 4c), `--no-migrate`, `--no-js`, `--force`.
Bagian yang dimatikan tidak mendaftarkan rute dan perintahnya (404). `otp` otomatis membawa `mail`.

Langkah manual di bawah tetap berlaku; installer hanya menggantikan perintah publish dan pemilihan bagian.

---

## A. Proyek baru

Langkah ini sudah diuji pada **starter kit React resmi Laravel** (Laravel 13, Fortify, Inertia 3), yaitu yang dibuat `laravel new` dengan pilihan React.
Kerjakan berurutan, dan **commit dulu** sebelum mulai supaya perubahannya bisa ditinjau.

> **Memilih teams saat `laravel new`?** Ikuti [bagian C](#c-proyek-baru-dengan-teams). Di sana langkah 1 berbeda (**tanpa** `--force`) dan daftar berkas yang dihapus juga berbeda.

### 0. Ganti shadcn ke Base UI

Starter kit Laravel memakai shadcn berbasis **Radix**. Kit hanya bekerja dengan **Base UI**. Dengan Radix, build tetap lolos tetapi menu sidebar rusak dan tautannya tidak bisa diklik.

Sejak 0.30.0 kit membawa komponen dasarnya sendiri (`@/lir-kit/ui/*`, Base UI), jadi layar kit tidak lagi bergantung pada komponen shadcn milik proyek.
Yang wajib hanya paketnya:

```powershell
npm install @base-ui/react class-variance-authority clsx tailwind-merge react-day-picker
```

Agar halaman aplikasi memakai komponen yang sama dengan kit, ganti impor `@/components/ui/<nama>` menjadi `@/lir-kit/ui/<nama>`. Mengganti `"style"` di
`components.json` menjadi `"base-nova"` tetap disarankan untuk komponen shadcn yang Anda pasang sendiri.

> **shadcn memakai pnpm padahal proyek Anda memakai npm?** (muncul `pnpm-lock.yaml`, dan `node_modules` berubah susunan.) Pada uji coba, ini terjadi di proyek yang berisi `pnpm-workspace.yaml` bawaan starter.
> Pindahkan sementara berkas itu sebelum `shadcn add`, lalu kembalikan. Bila sudah telanjur: hapus `pnpm-lock.yaml`, lalu jalankan `npm ci`.

3. Hapus berkas bawaan Laravel yang masih memakai gaya Radix (`asChild`) dan sudah digantikan kit (hanya bila belum Anda ubah):
   - di `resources/js/components`: `app-header.tsx`, `app-sidebar.tsx`, `app-sidebar-header.tsx`, `breadcrumbs.tsx`, `delete-user.tsx`, `manage-passkeys.tsx`, `nav-footer.tsx`, `nav-main.tsx`, `nav-user.tsx`, `passkey-item.tsx`, `user-menu-content.tsx`
   - folder `resources/js/layouts/app` dan `resources/js/layouts/settings`

   > Yang ikut hilang: **hapus akun** dan **kelola passkey** dari halaman bawaan Laravel. Halaman Profil dan Keamanan kit belum menyediakannya. Bila Anda memerlukannya, pindahkan dulu komponennya ke Base UI.

4. Di `resources/js/pages/auth/confirm-password.tsx`, tambahkan `type="submit"` pada tombol "Confirm password".
   Tombol Base UI bertipe `button` secara bawaan; tanpa ini formulirnya tidak bisa dikirim, dan halaman Keamanan tidak bisa dibuka. Build dan cek tipe **tidak** menangkapnya.
   Lakukan hal yang sama pada form buatan sendiri yang tombol kirimnya tidak menulis `type`.

### 1. Pasang paket dan starter

```powershell
composer require susantokun/lir-kit
```

```powershell
php artisan lir-kit:install --starter --force
```

Installer menanyakan bagian yang dipakai dan warna utama, menjalankan migrasi, menyalin komponen React dan halaman starter, serta `routes/lir-kit-pages.php`.
Ia juga menulis alamat halaman Profil dan Keamanan ke `resources/js/config/account.ts` sesuai rute aplikasi Anda, dan **memperingatkan** bila langkah 0 belum beres.

> **`--force` menimpa** berkas starter yang namanya sama (halaman auth, halaman pengaturan, `app-layout.tsx`). Pakai hanya pada proyek baru yang berkasnya belum Anda ubah.
> Tanpa `--force`, berkas itu **dilewati** dan starter terpasang setengah. Untuk proyek yang sudah berjalan, lihat bagian B.

### 2. `app.tsx` dan Dashboard

Halaman kit membawa layoutnya sendiri dan menolak layout bawaan. Layout bawaan cukup untuk halaman auth milik Laravel (Daftar dan Konfirmasi kata sandi).
Di `resources/js/app.tsx`:

- ganti seluruh isi `layout` menjadi satu baris:
  ```tsx
  layout: (name) => (name.startsWith('auth/') ? AuthLayout : null),
  ```
- hapus impor `AppLayout` dan `SettingsLayout`;
- ganti `<TooltipProvider delayDuration={0}>` menjadi `<TooltipProvider delay={0}>`.

Bungkus Dashboard dengan layout kit, `resources/js/pages/dashboard.tsx`:

```tsx
import AppLayout from '@/layouts/app-layout';

export default function Dashboard() {
    return (
        <AppLayout title="Dashboard">
            <p>Isi dashboard Anda.</p>
        </AppLayout>
    );
}

Dashboard.layout = [] as never[];
```

Halaman Anda sendiri mengikuti pola yang sama: bungkus dengan `<AppLayout title="...">`, lalu beri `NamaHalaman.layout = [] as never[];`.

### 3. Rute halaman

Di akhir `routes/web.php`:

```php
require __DIR__.'/lir-kit-pages.php';
```

Berkas itu mendaftarkan halaman Pengguna, Peran, Log Audit, dan Pengaturan untuk bagian yang aktif. Halaman akun (profil, keamanan, tampilan) memakai rute aplikasi Anda.
Bila aplikasi Anda bukan dari starter kit Laravel, buat sendiri rute `settings/profile`, `settings/security`, dan `settings/appearance`.

### 4. Fortify

Di `app/Providers/FortifyServiceProvider.php`, gabungkan props kit ke halaman login. Pertahankan props yang sudah ada:

```php
Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
    'canResetPassword' => Features::enabled(Features::resetPasswords()),
    'status' => $request->session()->get('status'),
] + \Lir\Kit\LirKit::loginProps($request)));
```

Di method `boot()` yang sama, tambahkan pipeline login. Isinya pipeline bawaan Fortify ditambah dua penjaga kit: `EnsurePasswordLoginAllowed` menutup login kata sandi saat mode "kode email saja",
dan `EnsureSingleSession` meminta konfirmasi bila satu sesi per akun dinyalakan (selama mati, ia tidak berpengaruh).
`Features` di sini adalah `Laravel\Fortify\Features`. Bila Anda sudah punya `authenticateThrough`, cukup sisipkan kedua baris `\Lir\Kit\...` di posisi yang sama.
`EnsureSingleSession` harus berada **setelah** pembatas percobaan dan **sebelum** 2FA.

```php
Fortify::authenticateThrough(fn () => array_filter([
    \Lir\Kit\Http\Middleware\EnsurePasswordLoginAllowed::class,
    config('fortify.limiters.login') ? null : \Laravel\Fortify\Actions\EnsureLoginIsNotThrottled::class,
    config('fortify.lowercase_usernames') ? \Laravel\Fortify\Actions\CanonicalizeUsername::class : null,
    \Lir\Kit\Http\Middleware\EnsureSingleSession::class,
    Features::enabled(Features::twoFactorAuthentication()) ? \Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable::class : null,
    \Laravel\Fortify\Actions\AttemptToAuthenticate::class,
    \Laravel\Fortify\Actions\PrepareAuthenticatedSession::class,
]));
```

Halaman lupa kata sandi, atur ulang, 2FA, dan verifikasi email memakai view bawaan starter Laravel; tidak perlu diubah.

**Hanya bila ingin masuk dengan username** (README 4c): jalankan `php artisan lir-kit:install --username` (pilih lagi bagian yang sama), 
pastikan `username` boleh diisi di model User, lalu tambahkan di `boot()` yang sama (`Request` adalah `Illuminate\Http\Request`):

```php
Fortify::authenticateUsing(fn (Request $request) => \Lir\Kit\LirKit::attemptLogin(
    (string) $request->input('email'),
    (string) $request->input('password'),
));
```

### 5. Izin (wajib, tanpa ini semua layar pengaturan 403)

Pilih salah satu.

- **Peran bawaan kit (paling mudah):** di `config/lir-kit.php` setel `'register_gate' => env('LIR_REGISTER_GATE', true),`.
- **Aturan sendiri:** di `AppServiceProvider::boot()`, sesuaikan syaratnya dengan aplikasi Anda:
  ```php
  Gate::define('lir-kit.manage', fn (User $user) => $user->email === 'admin@perusahaan.co.id');
  ```

### 6. Model User

```php
use Lir\Kit\Concerns\HasLirRoles;

class User extends Authenticatable
{
    use HasLirRoles; // di samping trait yang sudah ada
}
```

### 7. Middleware Inertia (`share()`)

Tambahkan di `app/Http/Middleware/HandleInertiaRequests.php`:

```php
'menuOverrides' => fn () => $request->user() ? \Lir\Kit\LirKit::menuOverrides() : [],
'menuPermissions' => fn () => \Lir\Kit\LirKit::permissions($request->user()),
'features'      => fn () => \Lir\Kit\LirKit::features(),   // menu starter mengikuti bagian yang aktif
'site'          => fn () => \Lir\Kit\LirKit::site(),       // identitas situs dan desain
'license'       => fn () => \Lir\Kit\LirKit::license(),
'lirLocale'     => fn () => \Lir\Kit\LirKit::locale(),     // pilihan bahasa; setel APP_LOCALE=id (README 6e)
'twoFactor'     => fn () => [
    'enabled' => (bool) $request->user()?->two_factor_confirmed_at,
    'pending' => $request->user()?->two_factor_secret !== null && $request->user()?->two_factor_confirmed_at === null,
],
```

`auth.user` harus memuat `id`, `name`, dan `email` (starter Laravel sudah membagikannya).

> Nama `menuPermissions` sengaja bukan `permissions`: halaman aplikasi boleh punya prop `permissions` sendiri (halaman tim starter Laravel punya), dan prop halaman menimpa nilai bersama.

### 8. Superadmin pertama

Buat dulu akunnya (misalnya lewat halaman Daftar), lalu:

```powershell
php artisan lir-kit:grant email@anda.co.id
```

### 9. Sesuaikan

- [ ] `resources/css/app.css`: tambahkan `@import './lir-kit-starter.css';` di bawah impor yang sudah ada
- [ ] `.env`: `APP_LOCALE=id` bila bahasa awalnya Indonesia
- [ ] `resources/js/config/brand.ts` (nama aplikasi, teks panel masuk)
- [ ] `resources/js/config/nav.ts` (menu, satu baris per halaman; `REQUIRES` memetakan halaman ke hak akses)
- [ ] `resources/js/config/account.ts` (alamat Profil dan Keamanan; `avatar` diisi bila Anda membuat rute `POST|DELETE /profile/avatar`)
- [ ] `resources/js/lir-kit/adapters.ts` (`t()`, `notify()`, `KIT_API`)
- [ ] `config/lir-kit.php`: `permissions` aplikasi, `redirect_after_login` (bawaan `/`; starter Laravel biasanya `/dashboard`), `tenant_resolver` bila multi-tenant

### 10. Opsional

- [ ] `LoginHooks` (akun nonaktif, SSO, sesi tunggal, 2FA, audit); lihat bagian "Hubungkan aturan aplikasi" di README
- [ ] Jadwal: `Schedule::command('lir-kit:audit-verify')->dailyAt('03:00');`
- [ ] SSO: daftarkan `{APP_URL}/login/sso/callback` di penyedia, lalu atur di Pengaturan > Metode Masuk atau `LIR_SSO_*` di `.env` (README 4a)
- [ ] Satu sesi per akun: nyalakan di Pengaturan > Metode Masuk atau `LIR_SINGLE_SESSION=true` (pipeline sudah dipasang di langkah A4; README 4b)
- [ ] Masuk dengan username: langkah A4 bagian username, lalu `php artisan lir-kit:usernames` untuk akun yang sudah ada (README 4c)
- [ ] Nomor telepon: `lir-kit:install --phone` lalu `migrate` (README 4c)
- [ ] CC email: bila aplikasi punya email berisi kode atau tautan masuk buatan sendiri, daftarkan di `lir-kit.mail_cc_except` (README 5)
- [ ] Sembunyikan Superadmin: `LIR_HIDE_SUPERADMIN=true` (README 4d)
- [ ] License: `LIR_LICENSE_SERVER_URL`, `LIR_LICENSE_PUBLIC_KEY`, `LIR_LICENSE_ENFORCE` di `.env`; cron `php artisan schedule:run` tiap menit (cek license harian sudah dijadwalkan kit)

### 11. Verifikasi

```powershell
npm run types:check
```

```powershell
npm run build
```

```powershell
php artisan test
```

Lalu buka `/login`, masuk sebagai Superadmin, dan cek: menu sidebar bisa diklik, halaman Pengaturan terbuka (Desain, Email, Menu, Pengguna, Peran, Audit), serta Profil dan Keamanan bisa disimpan.

Untuk sesi dan riwayat login: halaman Keamanan menampilkan kartu **Sesi & riwayat login**. Bila satu sesi per akun dinyalakan, masuk dari peramban kedua (atau jendela privat) harus meminta konfirmasi,
dan peramban pertama keluar pada klik berikutnya.

---

## B. Proyek yang sudah berjalan

Bagian ini untuk proyek yang **belum** memakai kit. Bila kit sudah terpasang (misalnya versi 0.4), langsung ke [Memperbarui kit](#memperbarui-kit).

Prinsip: **pasang paket dulu, aktifkan fitur satu per satu**. Jangan langsung menerbitkan starter penuh karena akan menambah halaman auth, `app-layout`, dan nav yang bisa bertabrakan dengan milik Anda (berkas yang sudah ada tidak ditimpa tanpa `--force`).

### 1. Persiapan

- [ ] Backup database
- [ ] Commit/stash perubahan; kerjakan di branch terpisah
- [ ] Migrasi kit hanya **menambah** tabel berawalan `lir_`; tabel Anda tidak diubah (kecuali Anda sendiri menerbitkan migrasi username)
- [ ] Cek [Prasyarat](#prasyarat). Bila shadcn proyek masih **Radix**, komponen React kit tidak bisa dipakai sebelum diganti ke Base UI (langkah A0), dan penggantian itu berdampak ke semua halaman Anda
- [ ] Setelah `migrate`, bagian `sessions` **langsung** mencatat riwayat login. Bila belum diinginkan, setel `features.sessions` ke `false`

### 2. Pasang paket

```powershell
composer require susantokun/lir-kit
php artisan migrate
php artisan vendor:publish --tag=lir-kit-config
php artisan vendor:publish --tag=lir-kit-js
```

### 3. Izin

Definisikan Gate `lir-kit.manage`. Bila sudah punya sistem peran sendiri, petakan ke Gate Anda; tidak wajib memakai `lir_roles`.

### 4. Hubungkan aturan aplikasi (`LoginHooks`)

Penting untuk proyek lama: akun nonaktif, SSO, sesi tunggal, 2FA, riwayat login, audit. Buat kelas yang mengimplementasikan `Lir\Kit\Contracts\LoginHooks` dan ikat di `AppServiceProvider::register()`. Tanpa ini kit memakai `DefaultLoginHooks`.

Bila proyek **sudah punya** aturan satu sesi dan riwayat login sendiri, isi `sessionConflict()` dan `recordLogin()` dengan milik Anda, dan setel `features.sessions` ke `false` agar tidak tercatat ganda.
Bila ingin memakai milik kit sambil tetap punya aturan sendiri, turunkan kelas Anda dari `Lir\Kit\Support\DefaultLoginHooks` dan jangan timpa dua method itu.

### 5. Aktifkan fitur bertahap (dari yang paling aman)

Tanpa `features` di config, semua bagian aktif seperti biasa. Untuk proyek yang hanya butuh sebagian, jalankan `php artisan lir-kit:install --only=...` (lihat atas)
dan bagian lain tidak mendaftarkan rute apa pun.

| Urutan | Fitur | Yang dikerjakan | Catatan |
|---|---|---|---|
| 1 | Email pengirim dan template | `<MailSettingsCard />` + `<LoginCodeEmailCard />` di halaman pengaturan Anda | Saat saklar menyala, `MAIL_*` di `.env` ditimpa untuk **semua** email. Uji dengan tombol kirim email uji |
| 2 | Editor menu | share `menuOverrides`; `applyMenu()` di menu Anda; halaman `<MenuEditor />` | Beri tiap kelompok/folder `key` tetap; samakan `setLockedKeys` dengan `menu_locked` |
| 3 | Login OTP | `OtpLoginForm` di halaman login; middleware `EnsurePasswordLoginAllowed` | **Jangan pilih "OTP saja"** sebelum email terbukti terkirim |
| 4 | Pengguna dan peran | config `permissions`, trait `HasLirRoles`, `lir-kit:grant` | Bila tabel pengguna tidak standar, ikat `UserDirectory` sendiri |
| 5 | Audit, Situs, License | lihat README 6b, 6c, 6d | License mati secara bawaan |
| 6 | Sesi dan riwayat login | `<OwnLoginHistory />` di halaman keamanan; `<SessionPolicyCard />` di pengaturan; `SessionConflictDialog` di halaman masuk; `EnsureSingleSession` (langkah A4) atau middleware `lir.single-session` di rute POST login | Nyalakan satu sesi **setelah** halaman masuk bisa menampilkan dialognya. Tanpa dialog, login kedua tertahan |
| 7 | Username dan Superadmin tersembunyi | README 4c dan 4d | Username menambah kolom di tabel `users`; cek dulu apakah kolomnya sudah ada dan unik |

### 6. Starter secara selektif

Salin hanya halaman yang dibutuhkan dari `vendor/susantokun/lir-kit/stubs/starter/js/...`. Berkas starter mengimpor `@/lir-kit/...`, `@/config/...`, `@/layouts/...`, jadi path itu harus ada di proyek. Alternatif: publish `--tag=lir-kit-starter --force` di branch terpisah, lalu tinjau `git diff` dan pertahankan yang berguna.

### 7. Verifikasi

```powershell
php artisan test
pnpm run build
```

Uji manual: login kata sandi tetap jalan, email uji terkirim, akun nonaktif tetap ditolak, menu lama tetap tampil.

---

## C. Proyek baru dengan teams

Untuk SaaS yang pelanggannya berupa tim: starter kit React Laravel dengan **teams**. Sudah diuji pada Laravel 13 (Fortify). Passkeys bawaan starter **tidak didukung** halaman lir-kit: lepas dulu di C6, atau pertahankan halaman Keamanan bawaan (jalur ini belum diuji). Hapus akun dipertahankan (C3).

### C0. Yang perlu diputuskan dulu

| Hal | Penjelasan |
|---|---|
| Bagian yang dipasang | `otp,mail,menu,audit,site,design,locale,sessions`. **`access` dimatikan**: anggota dan peran tim sudah diurus teams, sedangkan layar Pengguna kit menampilkan **semua** akun, dan hapus atau ubah di sana mengenai akunnya, bukan keanggotaan tim |
| Pengaturan kit | Email pengirim, metode masuk, template email, situs, desain, dan log audit berlaku untuk **seluruh aplikasi**. Beri `lir-kit.manage` hanya kepada pemilik platform, jangan kepada admin pelanggan |
| `tenant_resolver` | Biarkan kosong: satu susunan menu untuk semua tim |
| Passkeys | Halaman masuk, konfirmasi kata sandi, dan keamanan versi lir-kit tidak memuatnya. Bila `laravel new` Anda memilih passkeys, lepas di C6. Memilih **tanpa passkeys** saat `laravel new` membuat C6 tidak perlu |

### C1. shadcn Base UI

Seperti A0 langkah 1 dan 2, tambah komponen yang dipakai halaman tim:

```powershell
npx shadcn@latest add label select toggle toggle-group --overwrite
```

**Jangan** ikuti daftar hapus di A0 dulu; lihat C7. Bila shadcn memakai pnpm padahal proyek Anda memakai npm, ikuti catatan di A0.

### C2. Pasang tanpa menimpa

```powershell
composer require susantokun/lir-kit
```

```powershell
php artisan lir-kit:install --only=otp,mail,menu,audit,site,design,locale,sessions --starter
```

Tanpa `--force`, halaman yang sudah ada dilewati. `--force` akan membuang undangan tim di halaman masuk dan hapus akun di Profil.

### C3. Gabungkan halaman

Salin dari `vendor/susantokun/lir-kit/stubs/starter/js`, menimpa milik proyek:

- `pages/auth/{login,forgot-password,reset-password,two-factor-challenge,verify-email,confirm-password}.tsx`
- `pages/settings/{profile,security,appearance}.tsx`
- `layouts/app-layout.tsx`

Lalu:

1. **`pages/auth/login.tsx`**: terima prop `teamInvitation`, tampilkan `<TeamInvitationAlert invitation={teamInvitation} action="Log in" />`, dan ganti teks "hubungi administrator" dengan tautan `/register` (bawa `?invitation=` bila ada).
2. **`pages/settings/profile.tsx`**: tambahkan `<DeleteUser />` (`@/components/delete-user`) di bagian bawah. Halaman Keamanan versi kit tidak punya passkeys; lihat C6.
3. **`layouts/auth-layout.tsx`** (dipakai halaman Daftar): bungkus isinya dengan `AuthSplitLayout` dari `@/lir-kit/layouts/auth-split-layout`, dengan judul dan deskripsi di atas `children`.
4. **`app.tsx`**: seperti A2 (`layout` satu baris, `delay={0}`).
5. **`pages/dashboard.tsx`**: bungkus dengan `<AppLayout title="Dashboard">`, pertahankan `PendingInvitationsModal`.
6. **`pages/teams/{index,edit}.tsx`**: bungkus dengan `<SettingsPage title="...">` (`@/layouts/settings-page`).
7. Semua halaman yang dibungkus diberi `NamaHalaman.layout = [] as never[];`.

**Pengalih tim** di `app-layout.tsx`. Slot `sidebarHeader` **menggantikan** blok merek, jadi sertakan mereknya:

```tsx
sidebarHeader={
  <div className="flex flex-col gap-1">
    <div className="flex items-center gap-2 p-2 text-sm font-semibold group-data-[collapsible=icon]:p-0">
      <BrandMark src={site?.logo ?? undefined} className="size-8" />
      <span className="truncate group-data-[collapsible=icon]:hidden">{site?.name ?? APP_NAME}</span>
    </div>
    <TeamSwitcher />
  </div>
}
```

(`BrandMark` dari `@/lir-kit/shell/brand-mark`.)

**Menu** (`config/nav.ts`). Dashboard berada di `/{tim}/dashboard`. Beri kunci tetap agar susunan di editor menu tidak berbeda per tim: tambah parameter `teamSlug?: string` pada `buildNav` (isi dari `currentTeam?.slug` di `app-layout.tsx`, termasuk di daftar dependensi `useMemo`), lalu:

```ts
{ key: '/dashboard', href: teamSlug ? `/${teamSlug}/dashboard` : '/dashboard', label: t('Dashboard'), icon: LayoutDashboardIcon },
```

Tambahkan juga `/settings/teams` ke folder Akun.

### C4. Ubah komponen tim ke Base UI

Berkasnya: `team-switcher`, semua `*-modal`, `delete-user`, dan `pages/teams/*`. Banyak dari kesalahan ini **lolos** cek tipe dan build, jadi coba setiap tombolnya.

| Radix (bawaan) | Base UI |
|---|---|
| `<XTrigger asChild><Button/></XTrigger>`, `<DialogClose asChild>` | `<XTrigger render={<Button />}>isi</XTrigger>` |
| `<Button asChild><Link/></Button>` | `<Button nativeButton={false} render={<Link href="..." />}>` |
| Tombol kirim tanpa `type` (juga di `confirm-password.tsx`) | tambahkan `type="submit"` |
| `onSelect` pada `DropdownMenuItem` | `onClick` |
| `DropdownMenuLabel` berdiri sendiri | letakkan di dalam `DropdownMenuGroup` |
| `Dialog` di dalam menu (tim baru di pengalih tim) | simpan status `open`, taruh `CreateTeamModal` **di luar** `DropdownMenu`, buka lewat `onClick` item |
| `<Select>` menampilkan nilai mentah | beri `items={daftar}` berisi `{ value, label }` |
| `w-(--radix-dropdown-menu-trigger-width)` | `w-(--anchor-width)` |

### C5. Sambungkan backend

**Rute** (`routes/web.php`). Masuk dengan kode email dan SSO hanya mengenal alamat tetap, jadi sediakan `/dashboard` yang meneruskan ke tim aktif:

```php
Route::get('dashboard', function (Request $request) {
    $team = $request->user()->currentTeam ?? $request->user()->personalTeam();

    abort_if($team === null, 403);

    return redirect()->route('dashboard', ['current_team' => $team->slug]);
})->middleware(['auth', 'verified'])->name('dashboard.current');
```

Setel `'redirect_after_login' => '/dashboard'` di `config/lir-kit.php`, tambahkan `require __DIR__.'/lir-kit-pages.php';`, dan di berkas itu ganti middleware grupnya menjadi `['auth', 'verified', 'can:lir-kit.manage']`.

**Pemilik platform.** Pendaftaran terbuka untuk umum, jadi emailnya wajib sudah terverifikasi. Di `config/lir-kit.php`:

```php
'platform_owners' => array_values(array_filter(array_map(
    fn (string $email) => strtolower(trim($email)),
    explode(',', (string) env('LIR_PLATFORM_OWNERS', '')),
))),
```

Di `AppServiceProvider::boot()`:

```php
Gate::define('lir-kit.manage', fn (User $user) => $user->hasVerifiedEmail()
    && in_array(strtolower($user->email), (array) config('lir-kit.platform_owners'), true));
```

Lalu isi `LIR_PLATFORM_OWNERS=anda@perusahaan.co.id` di `.env`. `HasLirRoles` dan `lir-kit:grant` tidak dipakai.

**Fortify** seperti A4 (props login lewat `LirKit::loginProps`, dan `authenticateThrough`), pertahankan `teamInvitation`.

**`share()`** seperti A7. Walau `access` dimatikan, `LirKit::permissions()` mengembalikan izin yang diloloskan Gate Anda, jadi menu pengaturan tampil untuk pemilik platform.

Sisanya: `@import './lir-kit-starter.css';`, `APP_LOCALE=id`, dan jadwal `lir-kit:audit-verify` di `routes/console.php` (berkas itu sudah mengimpor `Schedule`; jangan impor dua kali).

### C6. Lepas passkeys (hanya bila starter Anda memuatnya)

Kerjakan setelah C3, sebelum C7. Pada uji coba, tabel passkeys masih kosong. **Bila sudah ada passkey terdaftar, pengguna yang memakainya tidak bisa masuk dengan passkey lagi**: pastikan mereka punya kata sandi atau kode email.

1. `config/fortify.php`: hapus `Features::passkeys([...])` dari `features`, entri `'passkeys' => 'passkeys'` dari `limiters`, dan blok pengaturan `'passkeys' => [...]`.
2. `app/Models/User.php`: hapus `PasskeyUser` dari `implements`, trait `PasskeyAuthenticatable`, dan kedua `use`-nya.
3. `app/Providers/FortifyServiceProvider.php`: hapus binding `PasskeyLoginResponseContract`, limiter `passkeys`, dan impor yang terkait. Hapus `app/Http/Responses/PasskeyLoginResponse.php`.
4. `routes/settings.php`: hapus rute `.well-known/passkey-endpoints`.
5. `app/Http/Controllers/Settings/SecurityController.php`: hapus prop `canManagePasskeys` dan `passkeys`. Halaman Keamanan versi kit tidak memakainya.
6. Tes: hapus `Features::passkeys` dan pernyataan `canManagePasskeys` di `tests/Feature/Settings/SecurityTest.php`, serta tes `passkey login response` di `tests/Feature/Auth/AuthenticationTest.php`.
7. Frontend: hapus `components/{manage-passkeys,passkey-item,passkey-register,passkey-verify}.tsx` dan tipe `Passkey` di `types/auth.ts`, lalu `npm uninstall @laravel/passkeys`.
8. Tabel: hapus migrasi `create_passkeys_table`. Pada database yang sudah dimigrasi, hapus juga tabelnya (di proyek baru yang masih kosong: `Schema::dropIfExists('passkeys')` lewat tinker, dan hapus barisnya dari tabel `migrations`).
9. Buat ulang berkas Wayfinder yang masih memuat rute passkey, karena berkas itu tidak dilacak git:

```powershell
Remove-Item -Recurse resources/js/actions, resources/js/routes
```

```powershell
php artisan wayfinder:generate --with-form
```

Pastikan `php artisan route:list` tidak lagi menampilkan rute passkey, dan pencarian "passkey" di `app`, `config`, `routes`, `tests`, dan `resources/js` kosong.

### C7. Bersihkan komponen lama

Setelah C3, C4, dan C6, hapus **hanya** berkas yang sudah tidak diimpor. Pada uji coba, yang tersisa tanpa pengimpor: `components/app-*.tsx`, `appearance-tabs`, `breadcrumbs`, `manage-two-factor`, `two-factor-*`, `nav-*`, `user-info`, `user-menu-content`,
folder `layouts/app`, `layouts/settings`, `layouts/auth`, `components/ui/{navigation-menu,icon,input-otp}`, dan hooks `use-two-factor-auth`, `use-clipboard`, `use-mobile-navigation`, `use-current-url`.
Shadcn juga menambahkan `hooks/use-mobile.ts` di samping `use-mobile.tsx` milik starter; keduanya mengekspor `useIsMobile`, jadi hapus salah satunya (uji coba mempertahankan `.tsx`).
Periksa dengan pencarian di proyek Anda sebelum menghapus, lalu pastikan tidak ada lagi impor Radix atau `asChild`.

### C8. Verifikasi

Jalankan perintah A11 (starter Laravel memakai Pest). Lalu coba di browser: daftar dan verifikasi email, masuk dengan kata sandi dan dengan kode, buat tim, pindah tim, buka halaman edit tim, undang anggota, ubah perannya, keluarkan, undang lagi dan terima dari akun kedua, keluar dari tim, hapus tim, buka halaman Keamanan (konfirmasi kata sandi dulu), dan pastikan akun kedua mendapat **403** di `/settings/mail`.

Bila Anda membuat akun uji dengan factory, ingat bahwa factory starter sudah membuat satu tim pribadi; memanggil `CreateTeam` lagi menghasilkan tim pribadi kedua.

Halaman tim, daftar, dan hapus akun berasal dari starter Laravel, jadi tetap berbahasa Inggris sampai Anda terjemahkan.

---

## D. Proyek baru dari nol (tanpa starter kit)

`lir-kit:install --fresh` mengubah aplikasi Laravel 12/13 yang **masih polos** menjadi aplikasi Inertia + React + shadcn Base UI dengan Fortify dan lir-kit. Sudah diuji pada Laravel 12.75 dan 13.45.

### Syarat

- PHP 8.3+, Composer, Node.js, dan **sambungan internet** (Composer, npm, dan `npx shadcn` mengunduh).
- Aplikasi baru **tanpa starter kit** yang belum diubah. Installer menolak, tanpa mengubah apa pun, bila sudah ada `resources/js/app.tsx` atau Fortify, atau `routes/web.php` sudah berbeda dari bawaan.
- Commit dulu: berkas inti ditulis ulang, dan bila ada langkah yang gagal, kembalikan ke commit itu lalu ulangi.

### Jalankan

```powershell
composer require susantokun/lir-kit
```

```powershell
php artisan lir-kit:install --fresh
```

Bawaannya **semua bagian** dipasang. Ubah dengan `--only=...`; warna dengan `--color=`; `--no-demo` bila tidak mau akun demo.

Pengaturannya mengikuti playground: metode masuk kata sandi (`LIR_LOGIN_MODE=password`; `otp` atau `both` untuk kode email), username, nomor telepon, kolom `status` dan foto profil, huruf Geist, dan pendaftaran umum tertutup. Nilai itu ditulis ke `.env` dan juga menjadi bawaan di `config/lir-kit.php`, sehingga server yang `.env`-nya belum memuatnya berperilaku sama.

Semua kolom tambahan tabel `users` (ULID, username, telepon, status, foto dan profil, serta verifikasi dua langkah) ada di migrasi awalnya, `0001_01_01_000000_create_users_table.php`. Bila aplikasinya sudah terlanjur dimigrasi dan belum punya akun, migrasinya dibatalkan lalu dijalankan ulang. Jangan menjalankan `fortify:install` lagi: ia menerbitkan ulang migrasi dua langkah yang kolomnya sudah ada.

### Yang dilakukan

1. Memasang `laravel/fortify` dan menjalankan `fortify:install`.
2. Menulis ulang `vite.config`, `package.json` (paket frontend), `routes/web.php`, model `User`, `FortifyServiceProvider`, tata letak Blade, dan `app.tsx`; menambah middleware Inertia di `bootstrap/app.php`; kolom dua langkah milik Fortify digabung ke migrasi tabel pengguna.
3. Menghapus yang tidak terpakai: `welcome.blade.php`, `app.js`, `bootstrap.js`, `vite.config.js`, `ExampleTest.php`, dan migrasi passkeys.
4. Memasang paket npm, lalu kit beserta komponen UI-nya (`@/lir-kit/ui`) dan halaman starternya, kemudian build. Komponen shadcn tidak diambil dari registry.

Setelah itu semua berkas **milik proyek**: installer tidak memperbaruinya lagi. Pembaruan kit tetap lewat Composer seperti biasa.

### Sesudahnya

- [ ] `composer run dev`, buka `/login`, pakai **Isi otomatis** untuk akun demo (`superadmin@example.com` / `password`, hanya dibuat dan ditampilkan saat `APP_ENV=local`).
- [ ] **Sebelum dipakai sungguhan:** buat akun Anda, `php artisan lir-kit:grant email-anda`, lalu **hapus akun demo dan pengguna contoh** (`superadmin@`, `admin@`, `member@`, `nonaktif@example.com`; kata sandinya diketahui umum) dan hapus `database/seeders/DemoSeeder.php` beserta pemakaiannya di `FortifyServiceProvider`.
- [ ] `resources/js/config/brand.ts` dan `nav.ts`.
- [ ] Pendaftaran umum tertutup; orang diundang dari layar Pengguna. Untuk membukanya, aktifkan `Features::registration()` di `config/fortify.php`: tautan Daftar dan halamannya muncul.
- [ ] Email sungguhan: Pengaturan > Email, sebelum memilih "kode email saja".
- [ ] `php artisan test` dan `npm run types:check`.

### Dengan `laravel new --using`

Repo kerangka `susantokun/lir-starter` (Laravel polos yang menjalankan `--fresh` sendiri) memungkinkan satu perintah: `laravel new nama-proyek --using=susantokun/lir-starter`. Berlaku setelah repo itu terbit di Packagist. Pilih SQLite; bila memilih database lain, sesudahnya jalankan `php artisan migrate` dan `php artisan db:seed`. Agar tidak ditanya soal Boost, tambahkan `--boost` atau `--no-boost`.

### Batasan

- Tanpa passkeys. Pembagian akses memakai pengguna, peran, dan hak akses bawaan kit; perusahaan (README bagian 4e) aktif: perusahaan utama MAIN, pengguna, peran, menu, dan pengaturan per perusahaan di `/{perusahaan}/...`, dan undangan lewat email. Langganan per perusahaan mati (`LIR_SUBSCRIPTION=false`); nyalakan untuk layanan cloud berlangganan. Matikan perusahaan dengan `LIR_TENANTS=false` sebelum ada data; menggantinya setelah aplikasi berisi data membuat data aplikasi perlu diisi `tenant_id`-nya. Baris license (`LIR_LICENSE_SERVER_URL`, `LIR_LICENSE_PUBLIC_KEY`) ditulis kosong dan `LIR_LICENSE_ENFORCE=false`: isi dan nyalakan bila aplikasi dijual dengan license. Tabel kit dibuat tanpa awalan `lir_`.
- Halaman pengaturan hanya memeriksa sudah masuk; **datanya** yang dijaga hak akses (jawaban 403). Menu menyembunyikan yang tidak boleh dibuka.
- Pesan validasi Laravel dan Fortify berbahasa Indonesia lewat `lang/id` yang ikut dipasang. Nama isian milik aplikasi Anda ditambahkan di `attributes` pada `lang/id/validation.php`.

---

## Memperbarui kit

Selama `0.x`, `composer update` tidak naik seri (misalnya dari 0.9 ke 0.10). Untuk naik seri:

```powershell
composer require susantokun/lir-kit:^0.10
```

Bila masih di seri yang sama:

```powershell
composer update susantokun/lir-kit
```

Lalu:

```powershell
php artisan migrate
php artisan vendor:publish --tag=lir-kit-js --force   # hanya bila CHANGELOG menyebutnya
git diff resources/js/lir-kit                          # pulihkan adapters.ts bila tertimpa
php artisan test; pnpm run build
```

Aturan: hanya ubah `adapters.ts` di folder kit; sisanya dibungkus di berkas Anda sendiri agar `--force` aman. Baca bagian **Upgrade** di `CHANGELOG.md` untuk setiap versi, terutama saat minor di `0.x` atau mayor.

## Masalah umum

| Gejala | Penyebab | Solusi |
|---|---|---|
| Layar pengaturan 403 | Gate `lir-kit.manage` belum didefinisikan | Definisikan Gate (langkah A5/B3) |
| Komponen kit error impor | Paket npm belum ada, atau komponen kit belum diterbitkan ulang | `npm install` paket di Prasyarat, lalu `vendor:publish --tag=lir-kit-js --force` |
| Sebagian halaman starter masih tampilan lama | Berkas sudah ada sehingga dilewati | Lihat peringatan di langkah A1 |
| Cek tipe gagal pada prop `render`, atau menu sidebar berantakan dan tidak bisa diklik | Kit versi lama (sebelum 0.30.0) memakai komponen shadcn Radix milik proyek | Perbarui kit dan terbitkan ulang `lir-kit-js` |
| Build gagal: `@base-ui/react/...` tidak ditemukan | Paket Base UI belum terpasang | `npm install @base-ui/react` |
| Halaman tergencet atau punya dua sidebar | Layout bawaan `app.tsx` membungkus halaman lagi | Langkah A2 |
| Halaman pengaturan 404 | Rute halaman belum didaftarkan | Langkah A3 |
| Profil atau Keamanan tidak bisa menyimpan (404) | Alamat di `config/account.ts` tidak cocok dengan rute aplikasi | Sesuaikan `resources/js/config/account.ts` |
| Tombol kirim form tidak bereaksi | Tombol Base UI bertipe `button` secara bawaan | Tambahkan `type="submit"` (langkah A0) |
| Setelah update, `adapters.ts` kembali bawaan | `--force` menimpanya | Pulihkan dari git |
| Tidak bisa menyimpan mode OTP | Mailer masih `log`/`array` di produksi | Atur SMTP dan kirim email uji dulu |
| SSO: "Akun ini tidak bisa masuk dengan SSO" | Belum terdaftar, domain tidak diizinkan, akun tidak aktif, atau penyedia tidak mengirim email terverifikasi | Alasannya ada di log (`lir-kit: masuk SSO gagal`) |
| Login kedua gagal dengan pesan berisi data perangkat, tanpa dialog | Halaman masuk belum memakai `SessionConflictDialog` | Tambahkan dialognya, atau matikan satu sesi per akun (README 4b) |
| Login lagi tidak diminta konfirmasi | Satu sesi per akun mati, atau `EnsureSingleSession` belum ada di pipeline login | README 4b |
| Masuk dengan username selalu ditolak | `LIR_LOGIN_USERNAME=false`, kolom belum ada, atau `Fortify::authenticateUsing` belum dipasang | README 4c |
| SSO ditolak penyedia | Redirect URI tidak sama persis, atau Client ID/Secret salah | Salin alamat callback dari layar pengaturan; pastikan `APP_URL` benar |
| Menu tidak ikut hak akses | `menuPermissions` belum dibagikan | Tambah ke `share()` (langkah A7) |
| Halaman putih, console: `includes is not a function` | Prop `permissions` milik halaman menimpa daftar izin menu | Bagikan sebagai `menuPermissions`, dan pakai `app-layout.tsx` starter terbaru (bagian C) |
| Composer hanya menemukan versi lama padahal sudah terbit | Data Packagist untuk Composer belum tersegarkan | Tunggu, atau sementara: `composer config repositories.lir-kit vcs https://github.com/susantokun/lir-kit` (hapus lagi sesudahnya) |
