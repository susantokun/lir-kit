import { CircleHelpIcon } from 'lucide-react';
import { useState, type ComponentProps, type ReactNode } from 'react';
import { FieldLabel } from '@/components/ui/field';
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { t } from './adapters';

/**
 * A small "?" icon that shows an explanation in a tooltip when clicked, and closes on a second click, a click
 * elsewhere, or Esc.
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
        // Only a click opens it; hover and focus do not.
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

/** A field label with its help behind a question-mark icon, so the form stays short. */
export function HelpLabel({
  help,
  ...props
}: ComponentProps<typeof FieldLabel> & { help?: ReactNode }) {
  return (
    <div className="flex items-center gap-1">
      <FieldLabel {...props} />
      {help && <HelpTip className="-my-0.5">{help}</HelpTip>}
    </div>
  );
}
