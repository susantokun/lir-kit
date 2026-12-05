import { router, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { t } from '@/lir-kit/adapters';
import type { KitNavGroup } from '@/lir-kit/menu';
import { MenuEditor } from '@/lir-kit/menu-editor';
import type { SharedTenancy } from '@/lir-kit/shell/tenant-switcher';
import { APP_IN_MAIN, buildNav, PLATFORM_PAGES } from '@/config/nav';
import SettingsPage from '@/layouts/settings-page';

/** The built-in menu without the pages this person can never open, so only the superadmin arranges those. */
function arrangeable(groups: KitNavGroup[], tenancy?: SharedTenancy | null): KitNavGroup[] {
  if (!tenancy || tenancy.platform !== false) {
    return groups;
  }

  const main = tenancy.items.find((item) => item.id === tenancy.current)?.slug === 'main';
  const hidden = main ? [...PLATFORM_PAGES, ...APP_IN_MAIN] : PLATFORM_PAGES;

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

/** The menu editor: titles, icons, order, hiding, and your own links and folders. The sidebar updates once saved. */
export default function Menu() {
  const { features, tenancy } = usePage<{ features?: Record<string, boolean>; tenancy?: SharedTenancy | null }>().props;
  // Memoised: the editor starts over whenever its base changes.
  const fullMenu = useMemo(() => buildNav(undefined, features), [features]);
  const base = useMemo(() => arrangeable(fullMenu, tenancy), [fullMenu, tenancy]);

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
