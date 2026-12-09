import {
  ActivityIcon,
  BadgeCheckIcon,
  BookOpenIcon,
  Building2Icon,
  CalendarClockIcon,
  CreditCardIcon,
  FileTextIcon,
  GlobeIcon,
  HistoryIcon,
  KeyRoundIcon,
  LayersIcon,
  LayoutDashboardIcon,
  MailCheckIcon,
  MailIcon,
  MenuIcon,
  BellRingIcon,
  PaintbrushIcon,
  PaletteIcon,
  PlugIcon,
  ServerCogIcon,
  SettingsIcon,
  ShieldCheckIcon,
  TerminalSquareIcon,
  UserRoundIcon,
  UsersIcon,
  WebhookIcon,
} from 'lucide-react';
import { setLockedKeys, type KitNavGroup } from '@/lir-kit/menu';
import { t } from '@/lir-kit/adapters';

/** Entri yang tidak bisa disembunyikan di editor menu (daftar sama dengan config/lir-kit.php 'menu_locked'). */
setLockedKeys(['/dashboard', '/settings/menu', 'folder.pengaturan']);

/**
 * Halaman milik perusahaan: dengan perusahaan menyala berada di bawah "/{company}/...", dan layout menambahkan slug
 * perusahaan aktif. Tambahkan halaman sendiri di sini dan daftarkan rutenya di bawah `Route::prefix('{company}')`.
 */
export const COMPANY_PAGES = ['/dashboard'];

/** Halaman akun milik orangnya, bukan perusahaan, jadi alamatnya tetap. */
export const ACCOUNT_PAGES = ['/settings/profile', '/settings/security', '/settings/appearance'];

/**
 * Halaman tentang seluruh aplikasi: disembunyikan bagi yang tidak boleh mengubahnya
 * (perusahaan menyala, bukan superadmin).
 */
export const PLATFORM_PAGES = ['/settings/system-health', '/settings/commands'];

/**
 * Masuk, identitas, lisensi, dan antrean aplikasi, diatur dari perusahaan default: oleh superadmin dan yang berhak
 * di sana.
 */
export const MAIN_PAGES = ['/settings/login-method', '/settings/site', '/settings/license', '/settings/queue-monitor'];

/**
 * Hak yang dibutuhkan halaman agar tampil di menu (nama sama dengan ability Gate). Halaman yang tidak terdaftar
 * terbuka untuk semua yang masuk.
 */
const REQUIRES: Record<string, string | string[]> = {
  '/reports': 'laporan.lihat',
  '/access/users': 'lir-kit.users',
  '/access/roles': 'lir-kit.roles',
  '/access/audit': 'lir-kit.audit',
  '/settings/login-method': 'lir-kit.manage',
  '/settings/site': 'lir-kit.manage',
  '/settings/design': 'lir-kit.design',
  '/settings/system-health': 'lir-kit.health',
  '/settings/queue-monitor': 'lir-kit.queue',
  '/settings/commands': 'lir-kit.commands',
  // Salah satu cukup: tiap topik dokumentasi punya haknya sendiri.
  '/settings/docs': ['lir-kit.docs', 'lir-kit.changelog', 'lir-kit.docs.usage', 'lir-kit.docs.setup', 'lir-kit.docs.env'],
  // Integrasi milik tiap perusahaan; halaman tampil bila orangnya memegang salah satu hak fiturnya.
  '/settings/integrations/api': ['lir-kit.api', 'lir-kit.webhooks'],
  '/settings/integrations/notifications': ['lir-kit.whatsapp', 'lir-kit.telegram'],
  '/settings/integrations/payment': 'lir-kit.payment',
  '/settings/mail': 'lir-kit.mail',
  '/settings/license': 'lir-kit.manage',
  '/settings/menu': 'lir-kit.menu',
};

/** Bagian kit pemilik halaman (config 'lir-kit.features'). Halaman yang bagiannya mati tidak tampil di menu. */
const FEATURE: Record<string, string> = {
  '/access/users': 'access',
  '/access/roles': 'access',
  '/access/audit': 'audit',
  '/settings/login-method': 'otp',
  '/settings/site': 'site',
  '/settings/design': 'design',
  '/settings/system-health': 'health',
  '/settings/queue-monitor': 'health',
  '/settings/commands': 'commands',
  '/settings/docs': 'docs',
  '/settings/integrations/api': 'integrations',
  '/settings/integrations/notifications': 'integrations',
  '/settings/integrations/payment': 'integrations',
  '/settings/mail': 'mail',
  '/settings/menu': 'menu',
  '/settings/license': 'license',
};

/**
 * Menu bawaan aplikasi: hingga tiga level (grup > entri > subentri). Beri tiap grup dan folder `key` yang tetap;
 * untuk halaman, key-nya adalah `href`. Tambah halaman cukup dengan satu baris, dan sidebar, palet pencarian, serta
 * breadcrumb mengikuti. Halaman di bawah folder (Akses, Pengaturan, Akun) juga menjadi menu samping folder itu di
 * halaman pengaturan.
 *
 * `permissions` adalah yang boleh dilakukan orangnya (prop bersama dari LirKit::permissions()). Kosongkan untuk
 * mendapat seluruh menu, yang dibutuhkan editor menu. Halaman yang haknya di REQUIRES tidak dimiliki orangnya tidak
 * tampil, begitu juga folder yang jadi kosong. Menyembunyikan hanya kosmetik: rute tetap dilindungi ability-nya.
 *
 * `features` adalah prop bersama dari LirKit::features(): halaman dari bagian yang mati tidak tampil untuk semua orang
 * (juga di editor menu). Kosongkan untuk mempertahankan semua halaman.
 */
export function buildNav(
  permissions?: string[],
  features?: Record<string, boolean>,
): KitNavGroup[] {
  // Perusahaan mati kecuali server menyatakan menyala, juga di editor menu.
  const featureOn = (href: string) => {
    return href === '/settings/companies' || href === '/settings/subscription'
      ? features?.tenants === true && (href !== '/settings/subscription' || features.subscription !== false)
      : features === undefined || FEATURE[href] === undefined || features[FEATURE[href]] !== false;
  };
  const allowed = (href: string) => {
    const needs = REQUIRES[href];

    return (
      featureOn(href) &&
      (permissions === undefined ||
        needs === undefined ||
        (Array.isArray(needs) ? needs.some((need) => permissions.includes(need)) : permissions.includes(needs)))
    );
  };

  const groups: KitNavGroup[] = [
    {
      key: 'group.utama',
      label: t('Utama'),
      items: [
        { href: '/dashboard', label: t('Dashboard'), icon: LayoutDashboardIcon },
        { href: '/reports', label: t('Laporan'), icon: FileTextIcon },
      ],
    },
    {
      key: 'group.admin',
      label: t('Administrasi'),
      items: [
        {
          key: 'folder.akses',
          href: '/access/users',
          label: t('Akses'),
          description: t('Atur siapa yang bisa masuk, apa yang boleh mereka lakukan, dan pantau aktivitasnya.'),
          icon: ShieldCheckIcon,
          children: [
            { href: '/access/users', label: t('Pengguna'), icon: UsersIcon },
            { href: '/access/roles', label: t('Peran & Hak Akses'), icon: KeyRoundIcon },
            { href: '/settings/login-method', label: t('Metode Masuk'), icon: MailCheckIcon },
            { href: '/access/audit', label: t('Log Audit'), icon: HistoryIcon },
          ],
        },
      ],
    },
    {
      key: 'group.lainnya',
      label: t('Lainnya'),
      items: [
        {
          key: 'folder.pengaturan',
          href: '/settings/site',
          label: t('Pengaturan'),
          description: t('Atur perusahaan, email, desain, menu, sambungan ke layanan lain, dan sistem aplikasi.'),
          icon: SettingsIcon,
          // Halaman perusahaan dulu; yang tentang seluruh aplikasi berada di bawah Sistem.
          children: [
            { href: '/settings/companies', label: t('Perusahaan'), icon: Building2Icon },
            { href: '/settings/subscription', label: t('Langganan'), icon: CalendarClockIcon },
            { href: '/settings/mail', label: t('Email'), icon: MailIcon },
            { href: '/settings/design', label: t('Desain'), icon: PaintbrushIcon },
            { href: '/settings/menu', label: t('Menu'), icon: MenuIcon },
            {
              key: 'folder.integrasi',
              href: '/settings/integrations/api',
              label: t('Integrasi'),
              icon: PlugIcon,
              // Tambahkan koneksi sendiri di sini (/settings/integrations/sap, ...),
              // satu halaman per koneksi dengan haknya sendiri.
              children: [
                { href: '/settings/integrations/api', label: t('API & Webhook'), icon: WebhookIcon },
                { href: '/settings/integrations/notifications', label: t('Notifikasi'), icon: BellRingIcon },
                { href: '/settings/integrations/payment', label: t('Pembayaran'), icon: CreditCardIcon },
              ],
            },
            {
              key: 'folder.sistem',
              href: '/settings/site',
              label: t('Sistem'),
              icon: ServerCogIcon,
              children: [
                { href: '/settings/site', label: t('Situs'), icon: GlobeIcon },
                { href: '/settings/system-health', label: t('Kesiapan Sistem'), icon: ActivityIcon },
                { href: '/settings/queue-monitor', label: t('Antrean & Jadwal'), icon: LayersIcon },
                { href: '/settings/commands', label: t('Perintah Artisan'), icon: TerminalSquareIcon },
                { href: '/settings/docs', label: t('Dokumentasi'), icon: BookOpenIcon },
                { href: '/settings/license', label: t('License'), icon: BadgeCheckIcon },
              ],
            },
          ],
        },
        {
          key: 'folder.akun',
          href: '/settings/profile',
          label: t('Akun'),
          description: t('Kelola profil, keamanan, dan tampilan akun Anda.'),
          icon: UserRoundIcon,
          children: [
            { href: '/settings/profile', label: t('Profil'), icon: UserRoundIcon },
            { href: '/settings/security', label: t('Keamanan'), icon: ShieldCheckIcon },
            { href: '/settings/appearance', label: t('Tampilan'), icon: PaletteIcon },
          ],
        },
      ],
    },
  ];

  /** Menyisakan yang boleh dibuka orangnya; folder yang jadi kosong ikut hilang (berlaku di semua level). */
  const prune = <T extends { href: string; children?: T[] }>(entries: T[]): T[] =>
    entries
      .map((entry) => (entry.children ? { ...entry, children: prune(entry.children) } : entry))
      .filter((entry) => (entry.children ? entry.children.length > 0 : allowed(entry.href)));

  return groups
    .map((group) => ({ ...group, items: prune(group.items) }))
    .filter((group) => group.items.length > 0);
}
