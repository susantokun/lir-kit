import { router, usePage } from '@inertiajs/react';
import { PaletteIcon, ShieldCheckIcon, UserRoundIcon } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';
import { Button } from '@/lir-kit/ui/button';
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
import { ACCOUNT_PAGES, buildNav, COMPANY_PAGES, MAIN_PAGES, PLATFORM_PAGES } from '@/config/nav';

type Shared = {
  auth: { user: ShellUser | null };
  /** Dari LirKit::site(): nama, logo, dan favicon yang disimpan di Pengaturan > Situs. Tanpa itu dipakai APP_NAME. */
  site?: { name: string; tagline?: string | null; logo: string | null; favicon: string | null };
  /** Dari LirKit::license(): menampilkan strip bila lisensi hampir habis atau aplikasi hanya-baca. */
  license?: SharedLicense;
  menuOverrides?: MenuOverride[];
  /** Dari LirKit::permissions(); bila aplikasi tidak membagikannya, seluruh menu tampil. */
  menuPermissions?: string[];
  /** Dari LirKit::features(): bagian kit yang menyala; halaman dari bagian yang mati keluar dari menu. */
  features?: Record<string, boolean>;
  /** Dari LirKit::tenancy(): perusahaan milik orang ini; null selama perusahaan mati. */
  tenancy?: SharedTenancy | null;
  /** Dari LirKit::subscription(): langganan perusahaan aktif; null selama perusahaan mati. */
  subscription?: {
    status: string;
    read_only: boolean;
    expires_at: string | null;
    days_left: number | null;
    grace_ends_at?: string | null;
  } | null;
};

/**
 * Dengan perusahaan menyala, halaman perusahaan (dan halaman Akses serta Pengaturan) diawali slug-nya. Halaman
 * Langganan untuk pengelola perusahaan, dan Perusahaan untuk pengelola perusahaan mana pun atau yang boleh membuatnya;
 * halaman tentang seluruh aplikasi untuk superadmin, begitu juga halaman Email perusahaan default, yang servernya
 * membawa email seluruh aplikasi.
 */
function forCompany(groups: KitNavGroup[], tenancy?: SharedTenancy | null): KitNavGroup[] {
  const current = tenancy?.items.find((item) => item.id === tenancy.current);

  if (!current) {
    return groups;
  }

  const runsIt = (level: string) => level === 'owner' || level === 'admin';
  const runs = runsIt(current.level);
  // Anggota biasa tidak punya keperluan di halaman Perusahaan.
  const companies = tenancy?.can_create === true || (tenancy?.items.some((item) => runsIt(item.level)) ?? false);
  const platform = tenancy?.platform !== false;
  const shown = (href: string) =>
    (runs || href !== '/settings/subscription') &&
    (companies || href !== '/settings/companies') &&
    (platform || !(PLATFORM_PAGES.includes(href) || (MAIN_PAGES.includes(href) && current.slug !== 'main')));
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

      // Folder membuka salah satu halamannya, jadi ikut pindah bila halaman itu disembunyikan.
      return [{ ...entry, href: shown(entry.href) ? address(entry.href) : children[0].href, children }];
    });

  return groups.map((group) => ({ ...group, items: walk(group.items) })).filter((group) => group.items.length > 0);
}

/**
 * Menu seperti ditampilkan sidebar: menu bawaan, dipangkas ke yang boleh dibuka orang ini, dengan perubahan dari
 * editor menu diterapkan.
 */
export function useNavGroups(): KitNavGroup[] {
  const { menuOverrides, menuPermissions, features, tenancy } = usePage<Shared>().props;

  return useMemo(
    () => forCompany(applyMenu(buildNav(menuPermissions, features), menuOverrides ?? []), tenancy),
    [menuOverrides, menuPermissions, features, tenancy],
  );
}

/**
 * Bingkai semua halaman yang memerlukan masuk. Berkas ini milik Anda: taruh menu, tautan akun, pemilih perusahaan
 * (`sidebarHeader`), tombol tambahan (`headerActions`), atau host toast (`toaster`) di sini dan semua halaman mengikuti.
 * Pakai di halaman sebagai <AppLayout title="Dashboard">...</AppLayout>.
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
  // Hanya pengelola perusahaan yang bisa meminta perpanjangan.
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
