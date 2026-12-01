import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { t } from './adapters';

/**
 * The floating bar that saves a long settings page: it stays at the bottom while the page scrolls, says on the left
 * whether there is anything to save, and holds the buttons on the right. Write the main button last, so it ends up
 * in the corner. Every page with such a bar uses this one, so a change here changes them all.
 */
export function SaveBar({
  dirty,
  children,
  className,
}: {
  dirty: boolean;
  children: ReactNode;
  className?: string;
}) {
  return (
    <div
      className={cn(
        'sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-xl border bg-card/95 p-3 shadow-lg backdrop-blur',
        className,
      )}
    >
      <span className="flex items-center gap-2 text-sm text-muted-foreground" aria-live="polite">
        <span
          aria-hidden
          className={cn('size-2 shrink-0 rounded-full', dirty ? 'bg-amber-500' : 'bg-emerald-500')}
        />
        {dirty ? t('Ada perubahan yang belum disimpan.') : t('Semua perubahan tersimpan.')}
      </span>
      <div className="ml-auto flex flex-wrap items-center justify-end gap-2">{children}</div>
    </div>
  );
}
