import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Card, CardContent } from '@/components/ui/card';

const ACCENTS = {
  blue: { card: 'from-sky-500/15 via-sky-500/5 to-transparent ring-sky-500/20', icon: 'bg-sky-500' },
  rose: { card: 'from-rose-500/15 via-rose-500/5 to-transparent ring-rose-500/20', icon: 'bg-rose-500' },
  green: { card: 'from-emerald-500/15 via-emerald-500/5 to-transparent ring-emerald-500/20', icon: 'bg-emerald-500' },
  violet: { card: 'from-violet-500/15 via-violet-500/5 to-transparent ring-violet-500/20', icon: 'bg-violet-500' },
  amber: { card: 'from-amber-500/15 via-amber-500/5 to-transparent ring-amber-500/20', icon: 'bg-amber-500' },
};

export type SummaryColor = keyof typeof ACCENTS;

/**
 * A coloured headline figure for the top row of a dashboard: icon, label, value and one line of context. For the
 * quieter figures above a list (which can also filter it) use StatCard.
 */
export function SummaryCard({
  icon: Icon,
  label,
  value,
  hint,
  color = 'blue',
}: {
  icon: LucideIcon;
  label: string;
  value: ReactNode;
  hint?: ReactNode;
  color?: SummaryColor;
}) {
  const accent = ACCENTS[color];

  return (
    <Card className={`gap-3 border-0 bg-gradient-to-br py-4 ring-1 ${accent.card}`}>
      <CardContent className="flex items-start gap-4">
        <span className={`flex size-11 shrink-0 items-center justify-center rounded-xl text-white shadow-sm ${accent.icon}`}>
          <Icon className="size-5" />
        </span>
        <div className="flex min-w-0 flex-col">
          <span className="text-sm text-muted-foreground">{label}</span>
          <span className="text-2xl font-semibold tracking-tight tabular-nums">{value}</span>
          {hint && <span className="text-xs text-muted-foreground">{hint}</span>}
        </div>
      </CardContent>
    </Card>
  );
}
