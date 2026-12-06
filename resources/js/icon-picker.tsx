import type { ComponentType } from 'react';
import { cn } from '@/lib/utils';
import { Button } from './ui/button';
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover';
import { t } from './adapters';
import { MENU_ICONS } from './menu-icons';

/**
 * A button showing the chosen icon that opens the icons of MENU_ICONS to pick from, and one to go back to `fallback`
 * (null). Used by the menu editor and the sign-in page's points.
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
