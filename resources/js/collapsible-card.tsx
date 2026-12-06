import { ChevronDownIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Card } from './ui/card';
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from './ui/collapsible';

/**
 * A card whose header (icon, title, one line of help, optional badge) opens and closes its body, closed by default.
 * Use it for secondary information that should not push the main content down. With `collapsible={false}` the same
 * card stands open, with nothing to click. Pass `open` and `onOpenChange` to open it from outside, e.g. on an error.
 */
export function CollapsibleCard({
  title,
  description,
  badge,
  icon,
  defaultOpen = false,
  collapsible = true,
  open: openFromOutside,
  onOpenChange,
  children,
}: {
  title: ReactNode;
  description?: ReactNode;
  badge?: ReactNode;
  icon?: ReactNode;
  defaultOpen?: boolean;
  collapsible?: boolean;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  children: ReactNode;
}) {
  const [openInside, setOpenInside] = useState(defaultOpen);
  const open = openFromOutside ?? openInside;
  const setOpen = (next: boolean) => {
    setOpenInside(next);
    onOpenChange?.(next);
  };

  const heading = (
    <>
      {icon && (
        <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted">
          {icon}
        </span>
      )}
      <span className="flex min-w-0 flex-1 flex-col">
        <span className="text-sm font-medium">{title}</span>
        {description && (
          <span className="truncate text-sm text-muted-foreground">{description}</span>
        )}
      </span>
      {badge}
    </>
  );
  const body = <div className="flex flex-col gap-5 border-t px-5 py-5">{children}</div>;

  if (!collapsible) {
    return (
      <Card className="gap-0 py-0">
        <div className="flex items-center gap-3 px-5 py-4">{heading}</div>
        {body}
      </Card>
    );
  }

  return (
    <Collapsible open={open} onOpenChange={setOpen} render={<Card className="gap-0 py-0" />}>
      <CollapsibleTrigger
        className={`flex w-full items-center gap-3 px-5 py-4 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${open ? 'rounded-t-xl bg-primary/8 hover:bg-primary/10' : 'rounded-xl hover:bg-muted/40'}`}
      >
        {heading}
        <ChevronDownIcon
          className={`size-4 shrink-0 text-muted-foreground transition-transform duration-200 ${open ? 'rotate-180' : ''}`}
        />
      </CollapsibleTrigger>
      <CollapsibleContent>{body}</CollapsibleContent>
    </Collapsible>
  );
}
