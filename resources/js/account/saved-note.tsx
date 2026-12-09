import { CheckIcon } from 'lucide-react';
import { t } from '../adapters';

/** "Tersimpan" di samping tombol form, sesaat setelah disimpan. */
export function SavedNote() {
  return (
    <span className="flex items-center gap-1 text-sm text-emerald-600 dark:text-emerald-400">
      <CheckIcon className="size-4" />
      {t('Tersimpan')}
    </span>
  );
}

/** Tujuan pengiriman form di halaman akun. */
export type Endpoint = { method: 'put' | 'patch'; url: string };
