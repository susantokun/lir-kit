import type { ComponentType } from 'react';
import { cn } from '@/lib/utils';
import { Button } from './ui/button';
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover';
import { t } from './adapters';
import { MENU_ICONS } from './menu-icons';

/**
 * Tombol berisi ikon terpilih yang membuka ikon MENU_ICONS untuk dipilih, plus tombol kembali ke `fallback` (null).
 * Dipakai editor menu dan poin halaman masuk.
 */
export function IconPicker({
  value,
  fallback: Fallback,
  onChange,
}: {
  value: string | null;
  fallback: ComponentType<{ className?: string }>;
  onChange: (name: string | null) => void;
}) {
  const Current = value ? MENU_ICONS[value] : Fallback;

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button
            type="button"
            variant="outline"
            size="icon"
            className="size-8 shrink-0"
            aria-label={t('Pilih ikon')}
          />
        }
      >
        <Current />
      </PopoverTrigger>
      <PopoverContent className="w-72">
        <div className="grid grid-cols-8 gap-1">
          {Object.entries(MENU_ICONS).map(([name, Icon]) => (
            <button
              key={name}
              type="button"
              title={name}
              aria-label={name}
              onClick={() => onChange(name)}
              className={cn(
                'flex size-8 items-center justify-center rounded-md hover:bg-accent',
                value === name && 'bg-accent',
              )}
            >
              <Icon className="size-4" />
            </button>
          ))}
        </div>
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="mt-2 w-full"
          onClick={() => onChange(null)}
        >
          {t('Pakai ikon bawaan')}
        </Button>
      </PopoverContent>
    </Popover>
  );
}
