import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { rememberPreference, type Preferences } from '../preferences';

/* The last choice made since the page was loaded: each page brings its own frame, which must not reopen the menu. */
let chosen: boolean | null = null;

/** After signing out. */
export function forgetSidebarChoice(): void {
  chosen = null;
}

/** Whether the sidebar is open: kept while moving between pages, and on the account for the next visit. */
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
