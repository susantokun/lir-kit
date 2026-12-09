import type { KitNavGroup, KitNavLeaf } from './menu';

/** Satu langkah breadcrumb; tiap langkah kecuali terakhir bisa jadi tautan ke atas. */
export type Crumb = { label: string; href?: string };

/** Entri halaman beserta grupnya, untuk palet pencarian. */
export type FlatLeaf = KitNavLeaf & { group: string };

/** Semua halaman di bawah entri level 1, sedalam apa pun, sesuai urutan menu. */
export function leavesOf(item: KitNavGroup['items'][number]): KitNavLeaf[] {
  return (item.children ?? []).flatMap((child) => child.children ?? [child]);
}

/**
 * Posisi halaman aktif di menu, mis. Pengaturan › Akses › Pengguna.
 * Halaman yang tidak ada di menu (detail sebuah data) digantung di bawah halaman menu induknya.
 */
export function breadcrumbTrail(
  groups: KitNavGroup[],
  path: string,
  title: string,
): Crumb[] {
  const found = groups
    .flatMap((group) => group.items)
    .flatMap((item): { trail: Crumb[]; leaf: KitNavLeaf }[] => {
      if (!item.children) {
        return [{ trail: [], leaf: item }];
      }

      return item.children.flatMap((child) =>
        child.children
          ? child.children.map((leaf) => ({
              trail: [{ label: item.label }, { label: child.label }],
              leaf,
            }))
          : [{ trail: [{ label: item.label }], leaf: child }],
      );
    })
    .filter(
      ({ leaf }) => path === leaf.href || path.startsWith(`${leaf.href}/`),
    )
    .sort((a, b) => b.leaf.href.length - a.leaf.href.length)[0];

  if (!found) {
    return [{ label: title }];
  }

  if (found.leaf.href === path) {
    return [...found.trail, { label: found.leaf.label }];
  }

  return [
    ...found.trail,
    { label: found.leaf.label, href: found.leaf.href },
    { label: title },
  ];
}

/** Daftar datar semua halaman, untuk palet pencarian. */
export function flattenNav(groups: KitNavGroup[]): FlatLeaf[] {
  return groups.flatMap((group) =>
    group.items.flatMap((item) => {
      if (!item.children) {
        return [{ ...item, group: group.label }];
      }

      return item.children.flatMap((child) =>
        (child.children ?? [child]).map((leaf) => ({
          ...leaf,
          group: child.children
            ? `${item.label} · ${child.label}`
            : `${group.label} · ${item.label}`,
        })),
      );
    }),
  );
}
