import {
  ActivityIcon,
  BadgeCheckIcon,
  Building2Icon,
  CalendarClockIcon,
  FileTextIcon,
  GlobeIcon,
  HistoryIcon,
  KeyRoundIcon,
  LayoutDashboardIcon,
  MailCheckIcon,
  MailIcon,
  MenuIcon,
  PaintbrushIcon,
  PaletteIcon,
  PlugIcon,
  ServerCogIcon,
  SettingsIcon,
  ShieldCheckIcon,
  UserRoundIcon,
  UsersIcon,
  WebhookIcon,
} from 'lucide-react';
import { setLockedKeys, type KitNavGroup } from '@/lir-kit/menu';
import { t } from '@/lir-kit/adapters';

/** Entries that cannot be hidden in the menu editor (same list as config/lir-kit.php 'menu_locked'). */
setLockedKeys(['/dashboard', '/settings/menu', 'folder.pengaturan']);

/**
 * Pages that belong to a company: with companies on they live under "/{company}/...", and the layout adds the slug of
 * the one in use. Add your own pages here and register their routes under `Route::prefix('{company}')`.
 */
export const COMPANY_PAGES = ['/dashboard'];

/** Account pages belong to the person, not to a company, so they keep their address. */
export const ACCOUNT_PAGES = ['/settings/profile', '/settings/security', '/settings/appearance'];

/** Pages about the whole application: left out for whoever may not change it (companies on, not the superadmin). */
export const PLATFORM_PAGES = ['/settings/login-method', '/settings/site', '/settings/system-health', '/settings/license'];

/** In the default company these pages set up the whole application, so only the superadmin gets them there. */
export const APP_IN_MAIN = ['/settings/mail', '/settings/design'];

/** The permission a page needs to show in the menu (the same names as your Gate abilities). Pages not listed are open to everyone signed in. */
const REQUIRES: Record<string, string> = {
  '/reports': 'laporan.lihat',
  '/access/users': 'lir-kit.users',
  '/access/roles': 'lir-kit.roles',
  '/access/audit': 'lir-kit.audit',
  '/settings/login-method': 'lir-kit.manage',
  '/settings/site': 'lir-kit.manage',
  '/settings/design': 'lir-kit.design',
  '/settings/system-health': 'lir-kit.health',
  '/settings/mail': 'lir-kit.mail',
  '/settings/license': 'lir-kit.manage',
  '/settings/menu': 'lir-kit.menu',
  '/settings/integrations/api': 'lir-kit.api',
};

/** The part of the kit a page belongs to (config 'lir-kit.features'). A page whose part is off is left out of the menu. */
const FEATURE: Record<string, string> = {
  '/access/users': 'access',
  '/access/roles': 'access',
  '/access/audit': 'audit',
  '/settings/login-method': 'otp',
  '/settings/site': 'site',
  '/settings/design': 'design',
  '/settings/system-health': 'health',
  '/settings/mail': 'mail',
  '/settings/menu': 'menu',
  '/settings/license': 'license',
};

/**
 * Your app's built-in menu: up to three levels (group > entry > sub entry). Give each group and folder a stable `key`;
 * for a page the key is its `href`. Add a page by adding a line, and the sidebar, the search palette and the
 * breadcrumb all follow. The pages under a folder (Akses, Pengaturan, Akun) also make up that folder's side menu
 * on the settings pages.
 *
 * `permissions` is what the person may do (the shared prop from LirKit::permissions()). Leave it out to get the whole
 * menu, which is what the menu editor needs. A page whose permission in REQUIRES the person lacks is left out, and so
 * is a folder left empty. Hiding is cosmetic: the routes stay protected by their abilities.
 *
 * `features` is the shared prop from LirKit::features(): a page of a part that is switched off is left out, for
 * everyone (also in the menu editor). Leave it out to keep every page.
 */
export function buildNav(
  permissions?: string[],
  features?: Record<string, boolean>,
): KitNavGroup[] {
  // Companies are off unless the server says they are on, also in the menu editor.
  // So are the API and webhooks.
  const featureOn = (href: string) => {
    if (href === '/settings/integrations/api') {
      return features?.api === true || features?.webhooks === true;
    }

    return href === '/settings/companies' || href === '/settings/subscription'
      ? features?.tenants === true && (href !== '/settings/subscription' || features.subscription !== false)
      : features === undefined || FEATURE[href] === undefined || features[FEATURE[href]] !== false;
  };
  const allowed = (href: string) =>
    featureOn(href) &&
    (permissions === undefined || REQUIRES[href] === undefined || permissions.includes(REQUIRES[href]));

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
          // Pages of a company first; what is about the whole application sits under Sistem.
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
              // Add your own connections here (/settings/integrations/sap, ...), one page each with its own permission.
              children: [{ href: '/settings/integrations/api', label: t('API & Webhook'), icon: WebhookIcon }],
            },
            {
              key: 'folder.sistem',
              href: '/settings/site',
              label: t('Sistem'),
              icon: ServerCogIcon,
              children: [
                { href: '/settings/site', label: t('Situs'), icon: GlobeIcon },
                { href: '/settings/system-health', label: t('Kesiapan Sistem'), icon: ActivityIcon },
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

  /** Keeps what the person may open; a folder left empty goes too (works at every level). */
  const prune = <T extends { href: string; children?: T[] }>(entries: T[]): T[] =>
    entries
      .map((entry) => (entry.children ? { ...entry, children: prune(entry.children) } : entry))
      .filter((entry) => (entry.children ? entry.children.length > 0 : allowed(entry.href)));

  return groups
    .map((group) => ({ ...group, items: prune(group.items) }))
    .filter((group) => group.items.length > 0);
}
