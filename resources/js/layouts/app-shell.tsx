import { Link, usePage } from '@inertiajs/react';
import { Fragment, type ReactNode } from 'react';
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '../ui/breadcrumb';
import { Button } from '../ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuTrigger,
} from '../ui/dropdown-menu';
import {
  SidebarInset,
  SidebarProvider,
  SidebarTrigger,
} from '../ui/sidebar';
import { t } from '../adapters';
import { useDesign } from '../design';
import '../form.css';
import { useSidebarChoice } from '../hooks/use-sidebar-choice';
import type { KitNavGroup } from '../menu';
import { breadcrumbTrail } from '../nav';
import { AppSidebar, type ShellBrand } from '../shell/app-sidebar';
import { SearchDialog, type SearchHit } from '../shell/search-dialog';
import { SwitchConfirm } from '../shell/switch-confirm';
import { ThemeToggle } from '../shell/theme-toggle';
import {
  LogoutConfirm,
  UserAvatar,
  UserMenuItems,
  type ShellUser,
  type UserMenuLink,
} from '../shell/user-menu';
import { SiteHead } from './site-head';

/** Posisi halaman ini di menu; tiap langkah kecuali terakhir berupa tautan ke atas. */
function PageCrumbs({
  groups,
  title,
}: {
  groups: KitNavGroup[];
  title: string;
}) {
  const path = usePage().url.split('?')[0];
  const trail = breadcrumbTrail(groups, path, title);

  return (
    <Breadcrumb className="min-w-0 flex-1">
      <BreadcrumbList className="flex-nowrap">
        {trail.map((crumb, i) => (
          <Fragment key={`${crumb.label}-${i}`}>
            {i > 0 && <BreadcrumbSeparator className="hidden lg:block" />}
            <BreadcrumbItem
              className={`min-w-0 ${i === trail.length - 1 ? '' : 'hidden lg:inline-flex'}`}
            >
              {i === trail.length - 1 ? (
                <BreadcrumbPage className="truncate">
                  {crumb.label}
                </BreadcrumbPage>
              ) : crumb.href ? (
                <BreadcrumbLink render={<Link href={crumb.href} />}>
                  {crumb.label}
                </BreadcrumbLink>
              ) : (
                <span className="truncate">{crumb.label}</span>
              )}
            </BreadcrumbItem>
          </Fragment>
        ))}
      </BreadcrumbList>
    </Breadcrumb>
  );
}

/**
 * Bingkai halaman: sidebar lipat, bilah atas (tombol sidebar, breadcrumb, cari, tema, akun), dan area konten.
 * Tidak tahu apa pun soal aplikasi: menu, pengguna, dan merek dikirim lewat props (lihat layouts/app-layout.tsx starter).
 */
export function AppShell({
  title,
  groups,
  user,
  brand,
  userLinks,
  userMenuExtra,
  headerActions,
  sidebarHeader,
  onSearch,
  onLogout,
  toaster,
  children,
}: {
  title: string;
  /** Menu yang sudah melewati applyMenu(). */
  groups: KitNavGroup[];
  user: ShellUser | null;
  brand: ShellBrand;
  /** Halaman di menu akun (Profil, Keamanan, ...). */
  userLinks?: UserMenuLink[];
  /** Baris tambahan di menu akun, mis. pengganti bahasa (DropdownMenuItem). */
  userMenuExtra?: ReactNode;
  /** Tombol di antara pengganti tema dan menu akun, mis. notifikasi. */
  headerActions?: ReactNode;
  /** Mengganti blok merek di atas sidebar, mis. pemilih perusahaan. */
  sidebarHeader?: ReactNode;
  /** Menambah hasil dari server ke palet pencarian. */
  onSearch?: (query: string) => Promise<SearchHit[]>;
  onLogout?: () => void;
  /** Host toast Anda (render di sini agar notify() punya tempat tampil). */
  toaster?: ReactNode;
  children: ReactNode;
}) {
  // Desain dari Pengaturan > Desain (bagian dari prop bersama `site`).
  const design = useDesign();
  const sidebar = useSidebarChoice();
  const variant =
    design.sidebar_variant === 'floating' || design.sidebar_variant === 'inset'
      ? design.sidebar_variant
      : 'sidebar';

  return (
    <SidebarProvider open={sidebar.open} onOpenChange={sidebar.change}>
      <SiteHead title={title} description={brand.subtitle} />
      {toaster}
      <LogoutConfirm appName={brand.name} onLogout={onLogout} />
      <SwitchConfirm />
      <AppSidebar
        variant={variant}
        groups={groups}
        brand={brand}
        header={sidebarHeader}
        user={user}
        userLinks={userLinks}
        userMenuExtra={userMenuExtra}
      />
      <SidebarInset className="min-w-0">
        <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 rounded-t-[inherit] border-b bg-background/80 px-4 backdrop-blur md:px-6">
          <SidebarTrigger className="-ml-1" />
          <PageCrumbs groups={groups} title={title} />
          <div className="flex shrink-0 items-center gap-1">
            <SearchDialog groups={groups} onSearch={onSearch} />
            <ThemeToggle />
            {headerActions}
            <DropdownMenu>
              <DropdownMenuTrigger
                render={
                  <Button
                    variant="ghost"
                    size="icon"
                    aria-label={t('Menu akun')}
                    className="rounded-full"
                  />
                }
              >
                <UserAvatar user={user} className="size-8" />
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="min-w-52 p-1">
                <UserMenuItems user={user} links={userLinks}>
                  {userMenuExtra}
                </UserMenuItems>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>
        <main
          aria-label={title}
          data-lir-stagger
          className={`flex w-full flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8 ${design.content_width === 'boxed' ? 'mx-auto max-w-6xl' : ''}`}
        >
          {children}
        </main>
      </SidebarInset>
    </SidebarProvider>
  );
}
