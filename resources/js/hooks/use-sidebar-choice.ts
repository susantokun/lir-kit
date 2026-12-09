import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { rememberPreference, type Preferences } from '../preferences';

/* Pilihan terakhir sejak halaman dimuat: tiap halaman membawa bingkainya sendiri, yang tidak boleh membuka ulang menu. */
let chosen: boolean | null = null;

/** Setelah keluar. */
export function forgetSidebarChoice(): void {
  chosen = null;
}

/** Apakah sidebar terbuka: dipertahankan antarhalaman, dan disimpan di akun untuk kunjungan berikutnya. */
export function useSidebarChoice() {
  const preferences = usePage<{ site?: { preferences?: Preferences | null } }>().props.site?.preferences;
  const [open, setOpen] = useState(() => chosen ?? preferences?.sidebar_open ?? true);

  const change = (next: boolean) => {
    chosen = next;
    setOpen(next);
    rememberPreference({ sidebar_open: next });
  };

  return { open, change };
}
