import { router, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { t } from '@/lir-kit/adapters';
import type { KitNavGroup } from '@/lir-kit/menu';
import { MenuEditor } from '@/lir-kit/menu-editor';
import type { SharedTenancy } from '@/lir-kit/shell/tenant-switcher';
import { buildNav, MAIN_PAGES, PLATFORM_PAGES } from '@/config/nav';
import SettingsPage from '@/layouts/settings-page';

/** Menu bawaan tanpa halaman milik platform atau MAIN yang tidak bisa dibuka di perusahaan ini. */
function arrangeable(groups: KitNavGroup[], tenancy?: SharedTenancy | null): KitNavGroup[] {
  if (!tenancy || tenancy.platform !== false) {
    return groups;
  }

  const main = tenancy.items.find((item) => item.id === tenancy.current)?.slug === 'main';
  const hidden = main ? PLATFORM_PAGES : [...PLATFORM_PAGES, ...MAIN_PAGES];

  const walk = <T extends { href: string; children?: T[] }>(entries: T[]): T[] =>
    entries.flatMap((entry) => {
      if (!entry.children) {
        return hidden.includes(entry.href) ? [] : [entry];
      }

      const children = walk(entry.children);

      return children.length === 0 ? [] : [{ ...entry, children }];
    });

  return groups.map((group) => ({ ...group, items: walk(group.items) })).filter((group) => group.items.length > 0);
}

/** Editor menu: judul, ikon, urutan, sembunyikan, dan tautan serta folder sendiri. Sidebar diperbarui setelah disimpan. */
export default function Menu() {
  const { features, tenancy, menuPermissions } = usePage<{
    features?: Record<string, boolean>;
    tenancy?: SharedTenancy | null;
    menuPermissions?: string[];
  }>().props;
  // Di-memo: editor mulai ulang setiap kali base-nya berubah. Halaman yang tidak boleh dibuka orang ini tidak ikut
  // diatur; susunannya tetap tersimpan lewat fullMenu.
  const fullMenu = useMemo(() => buildNav(undefined, features), [features]);
  const base = useMemo(
    () => arrangeable(buildNav(menuPermissions, features), tenancy),
    [menuPermissions, features, tenancy],
  );

  return (
    <SettingsPage
      title={t('Menu')}
      description={t('Ubah judul, ikon, urutan, dan sembunyikan entri sidebar; tambah tautan atau folder sendiri.')}
    >
      <MenuEditor
        base={base}
        fullMenu={fullMenu}
        onSaved={() => router.reload({ only: ['menuOverrides'] })}
      />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Menu.layout = [] as never[];
