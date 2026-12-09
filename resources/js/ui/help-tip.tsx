import { CircleHelpIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { t } from '../adapters';
import { Tooltip, TooltipContent, TooltipTrigger } from './tooltip';

/**
 * Ikon "?" kecil yang menampilkan penjelasan dalam tooltip saat diklik, dan menutup pada klik kedua, klik di luar, atau Esc.
 */
export function HelpTip({
  children,
  className,
}: {
  children: ReactNode;
  className?: string;
}) {
  const [open, setOpen] = useState(false);

  return (
    <Tooltip
      open={open}
      onOpenChange={(next, details) => {
        // Hanya klik yang membukanya; hover dan fokus tidak.
        const reason = details?.reason as string | undefined;

        if (!next || reason === 'outside-press' || reason === 'escape-key') {
          setOpen(next);
        }
      }}
    >
      <TooltipTrigger
        closeOnClick={false}
        render={
          <button
            type="button"
            aria-label={t('Bantuan')}
            aria-expanded={open}
            onClick={(e) => {
              e.preventDefault();
              e.stopPropagation();
              setOpen((o) => !o);
            }}
            className={cn(
              'inline-flex size-5 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
              open && 'bg-muted text-foreground',
              className,
            )}
          />
        }
      >
        <CircleHelpIcon className="size-3.5" />
      </TooltipTrigger>
      <TooltipContent
        side="top"
        className="max-w-72 text-left leading-relaxed text-pretty"
      >
        {children}
      </TooltipContent>
    </Tooltip>
  );
}
