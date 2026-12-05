import { router, usePage } from '@inertiajs/react';
import { PaletteIcon, ShieldCheckIcon, UserRoundIcon } from 'lucide-react';
import { useEffect, useMemo, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { t } from '@/lir-kit/adapters';
import { formatDate } from '@/lir-kit/dates';
import { AppShell } from '@/lir-kit/layouts/app-shell';
import { applyMenu, type KitNavGroup, type MenuOverride } from '@/lir-kit/menu';
import { LicenseBanner, type SharedLicense } from '@/lir-kit/shell/license-banner';
import { NotificationBell } from '@/lir-kit/shell/notification-bell';
import { TenantSwitcher, type SharedTenancy } from '@/lir-kit/shell/tenant-switcher';
import type { ShellUser } from '@/lir-kit/shell/user-menu';
import { BrandHeader } from '@/lir-kit/shell/app-sidebar';
import { APP_NAME, APP_SUBTITLE } from '@/config/brand';
import { ACCOUNT_PAGES, buildNav, COMPANY_PAGES, PLATFORM_PAGES } from '@/config/nav';

type Shared = {
  auth: { user: ShellUser | null };
  /** From LirKit::site(): the name, logo and favicon saved in Pengaturan > Situs. Without it APP_NAME is used. */
  site?: { name: string; tagline?: string | null; logo: string | null; favicon: string | null };
  /** From LirKit::license(): shows a strip when the license is about to expire or the app is read-only. */
  license?: SharedLicense;
  menuOverrides?: MenuOverride[];
  /** From LirKit::permissions(); when the app does not share it, the whole menu shows. */
  menuPermissions?: string[];
  /** The older name of the same prop. A page may use it for something of its own, so it only counts as a list. */
  permissions?: unknown;
  /** From LirKit::features(): the parts of the kit that are on; a page of a part that is off leaves the menu. */
  features?: Record<string, boolean>;
  /** From LirKit::tenancy(): the companies of this person; null while companies are off. */
  tenancy?: SharedTenancy | null;
  /** From LirKit::subscription(): the current company's subscription; null while companies are off. */
  subscription?: {
    status: string;
    read_only: boolean;
    expires_at: string | null;
    days_left: number | null;
    grace_ends_at?: string | null;
  } | null;
};

/** In the default company these pages set up the whole application, so only the superadmin gets them there. */
const APP_IN_MAIN = ['/settings/mail', '/settings/design'];

/**
 * With companies on, the pages of a company (and the Akses and Pengaturan pages) get its slug in front. The Langganan
 * page is for whoever runs the company, and Perusahaan for whoever runs any company or may make one; the pages about
 * the whole application are for the superadmin, as is the Email
 * page of the default company, whose server carries the whole application's email.
 */
function forCompany(groups: KitNavGroup[], tenancy?: SharedTenancy | null): KitNavGroup[] {
  const current = tenancy?.items.find((item) => item.id === tenancy.current);

  if (!current) {
    return groups;
  }

  const runsIt = (level: string) => level === 'owner' || level === 'admin';
  const runs = runsIt(current.level);
  // An ordinary member has nothing to do on the Perusahaan page.
  const companies = tenancy?.can_create === true || (tenancy?.items.some((item) => runsIt(item.level)) ?? false);
  const platform = tenancy?.platform !== false;
  const shown = (href: string) =>
    (runs || href !== '/settings/subscription') &&
    (companies || href !== '/settings/companies') &&
    (platform || !(PLATFORM_PAGES.includes(href) || (APP_IN_MAIN.includes(href) && current.slug === 'main')));
  const address = (href: string) => {
    const owned =
      COMPANY_PAGES.includes(href) ||
      ((href.startsWith('/access/') || href.startsWith('/settings/')) && !ACCOUNT_PAGES.includes(href));

    return current.slug && owned ? `/${current.slug}${href}` : href;
  };

  const walk = <T extends { href: string; children?: T[] }>(entries: T[]): T[] =>
    entries.flatMap((entry) => {
      if (!entry.children) {
        return shown(entry.href) ? [{ ...entry, href: address(entry.href) }] : [];
      }

      const children = walk(entry.children);

      if (children.length === 0) {
        return [];
      }

      // A folder opens on one of its own pages, so it moves along when that page is left out.
      return [{ ...entry, href: shown(entry.href) ? address(entry.href) : children[0].href, children }];
    });

  return groups.map((group) => ({ ...group, items: walk(group.items) })).filter((group) => group.items.length > 0);
}

/**
 * The menu as the sidebar shows it: your built-in menu, cut down to what this person may open, with the changes
 * saved in the menu editor applied.
 */
export function useNavGroups(): KitNavGroup[] {
  const { menuOverrides, menuPermissions, permissions: olderName, features, tenancy } = usePage<Shared>().props;
  const permissions = menuPermissions ?? (Array.isArray(olderName) ? (olderName as string[]) : undefined);

  return useMemo(
    () => forCompany(applyMenu(buildNav(permissions, features), menuOverrides ?? []), tenancy),
    [menuOverrides, permissions, features, tenancy],
  );
}

/**
 * The frame of every signed-in page. This file is yours: put the menu, the account links, a company switcher
 * (`sidebarHeader`), more buttons (`headerActions`) or your toast host (`toaster`) here and every page follows.
 * Use it in a page as <AppLayout title="Dashboard">...</AppLayout>.
 */
export default function AppLayout({
  title,
  children,
}: {
  title: string;
  children: ReactNode;
}) {
  const { auth, site, license, tenancy, subscription, features } = usePage<Shared>().props;
  const groups = useNavGroups();
  const favicon = site?.favicon ?? null;

  useEffect(() => {
    const found = document.querySelector<HTMLLinkElement>('link[rel~="icon"]');

    if (!favicon) {
      // Back to the application's own icon after leaving a company that had one.
      if (found?.dataset.original !== undefined) {
        found.href = found.dataset.original;
      }

      return;
    }

    const link = found ?? document.head.appendChild(Object.assign(document.createElement('link'), { rel: 'icon' }));
    link.dataset.original ??= link.getAttribute('href') ?? '';
    link.href = favicon;
    link.removeAttribute('type');
  }, [favicon]);

  // Only whoever runs the company can ask for more time.
  const company = tenancy?.items.find((item) => item.id === tenancy.current);
  const renewal =
    company && (company.level === 'owner' || company.level === 'admin') ? `/${company.slug}/settings/subscription` : null;
  const graceEnd = subscription?.grace_ends_at ? formatDate(subscription.grace_ends_at) : null;

  const brand = { name: site?.name ?? APP_NAME, subtitle: site?.tagline ?? APP_SUBTITLE, logo: site?.logo ?? undefined };

  return (
    <AppShell
      title={title}
      groups={groups}
      user={auth.user}
      brand={brand}
      headerActions={features?.notifications ? <NotificationBell /> : undefined}
      sidebarHeader={
        tenancy?.current ? (
          <>
            <BrandHeader brand={brand} />
            <TenantSwitcher tenancy={tenancy} />
          </>
        ) : undefined
      }
      userLinks={[
        { label: t('Profil'), href: '/settings/profile', icon: UserRoundIcon },
        { label: t('Keamanan'), href: '/settings/security', icon: ShieldCheckIcon },
        { label: t('Tampilan'), href: '/settings/appearance', icon: PaletteIcon },
      ]}
    >
      <LicenseBanner license={license} />
      {subscription && subscription.status !== 'valid' && (
        <LicenseBanner
          license={{
            ...subscription,
            message: subscription.read_only
              ? t('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.')
              : graceEnd
                ? t('Langganan perusahaan ini sudah lewat. Setelah {date}, data hanya bisa dibaca.', { date: graceEnd })
                : t('Langganan perusahaan ini sudah lewat dan masih dalam masa tenggang.'),
          }}
          action={
            renewal && (
              <Button variant="outline" size="sm" onClick={() => router.visit(renewal)}>
                {t('Ajukan perpanjangan')}
              </Button>
            )
          }
        />
      )}
      {children}
    </AppShell>
  );
}
