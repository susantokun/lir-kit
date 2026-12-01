import { CheckIcon } from 'lucide-react';
import { t } from '../adapters';

/** "Tersimpan" beside a form's button, right after a save. */
export function SavedNote() {
  return (
    <span className="flex items-center gap-1 text-sm text-emerald-600 dark:text-emerald-400">
      <CheckIcon className="size-4" />
      {t('Tersimpan')}
    </span>
  );
}

/** Where a form of the account pages is sent. */
export type Endpoint = { method: 'put' | 'patch'; url: string };
