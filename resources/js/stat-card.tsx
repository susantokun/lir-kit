import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { TONES, type Tone } from './tones';

/**
 * One figure with an icon, for the row above a list or a report. With `onSelect` it becomes a button (e.g. to show
 * only those rows), and `selected` marks the one in use.
 */
export function StatCard({
  icon: Icon,
  tone = 'neutral',
  label,
  value,
  selected = false,
  onSelect,
}: {
  icon: LucideIcon;
  tone?: Tone;
  label: string;
  value: ReactNode;
  selected?: boolean;
  onSelect?: () => void;
}) {
  const card = (
    <Card
      size="sm"
      className={cn(
        'h-full',
        onSelect && 'transition-colors hover:bg-muted/40',
        selected && 'ring-2 ring-primary',
      )}
    >
      <CardContent className="flex items-center gap-3">
        <span className={cn('flex size-11 shrink-0 items-center justify-center rounded-xl', TONES[tone])}>
          <Icon className="size-5" />
        </span>
        <div className="flex min-w-0 flex-col gap-1">
          <span className="text-xs text-muted-foreground">{label}</span>
          <span className="truncate text-2xl leading-none font-semibold tabular-nums">{value}</span>
        </div>
      </CardContent>
    </Card>
  );

  return onSelect ? (
    <button
      type="button"
      aria-pressed={selected}
      onClick={onSelect}
      className="rounded-xl text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
    >
      {card}
    </button>
  ) : (
    card
  );
}
