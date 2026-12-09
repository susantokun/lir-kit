import { TrendingDownIcon, TrendingUpIcon, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Card, CardContent } from './ui/card';
import { AnimatedNumber } from './animated-number';
import { cn } from '@/lib/utils';

const ACCENTS = {
  blue: { card: 'from-sky-500/15 via-sky-500/5 to-transparent ring-sky-500/20', icon: 'bg-sky-500' },
  rose: { card: 'from-rose-500/15 via-rose-500/5 to-transparent ring-rose-500/20', icon: 'bg-rose-500' },
  green: { card: 'from-emerald-500/15 via-emerald-500/5 to-transparent ring-emerald-500/20', icon: 'bg-emerald-500' },
  violet: { card: 'from-violet-500/15 via-violet-500/5 to-transparent ring-violet-500/20', icon: 'bg-violet-500' },
  amber: { card: 'from-amber-500/15 via-amber-500/5 to-transparent ring-amber-500/20', icon: 'bg-amber-500' },
};

export type SummaryColor = keyof typeof ACCENTS;

/**
 * Angka utama berwarna untuk baris atas dasbor: ikon, label, nilai, dan satu baris konteks. Untuk angka yang lebih
 * tenang di atas daftar (yang juga bisa menyaring) pakai StatCard. Tingginya mengisi sel grid, jadi satu baris kartu selalu sama tinggi.
 */
export function SummaryCard({
  icon: Icon,
  label,
  value,
  to,
  format,
  delta,
  deltaLabel,
  hint,
  color = 'blue',
}: {
  icon: LucideIcon;
  label: string;
  /** Teks atau elemen apa adanya. Untuk angka yang menghitung naik saat berganti, pakai `to`. */
  value?: ReactNode;
  /** Angka yang ditampilkan dengan hitungan naik/turun (menggantikan `value`); `format` mengubahnya menjadi teks. */
  to?: number;
  format?: (n: number) => string;
  /** Perubahan dibanding periode sebelumnya, dalam persen; positif naik. Null atau kosong: tidak ditampilkan. */
  delta?: number | null;
  deltaLabel?: string;
  hint?: ReactNode;
  color?: SummaryColor;
}) {
  const accent = ACCENTS[color];
  const up = (delta ?? 0) >= 0;

  return (
    <Card
      data-lir-lift=""
      className={`group/summary relative h-full gap-3 overflow-hidden border-0 bg-gradient-to-br py-4 ring-1 transition duration-300 hover:-translate-y-px ${accent.card}`}
    >
      {/* Kilau yang menyapu kartu saat disorot. */}
      <span
        aria-hidden
        data-lir-shine=""
        className="pointer-events-none absolute inset-y-0 -left-1/2 w-1/3 -skew-x-12 bg-gradient-to-r from-transparent via-white/25 to-transparent opacity-0 transition-[translate,opacity] duration-1000 ease-out group-hover/summary:translate-x-[450%] group-hover/summary:opacity-100 dark:via-white/10"
      />
      <CardContent className="flex items-start gap-4">
        <span
          className={`flex size-11 shrink-0 items-center justify-center rounded-xl text-white shadow-sm transition duration-300 group-hover/summary:scale-105 ${accent.icon}`}
        >
          <Icon className="size-5" />
        </span>
        <div className="flex min-w-0 flex-col">
          <span className="text-sm text-muted-foreground">{label}</span>
          <span className="text-2xl font-semibold tracking-tight tabular-nums">
            {to === undefined ? value : <AnimatedNumber value={to} format={format} />}
          </span>
          {delta !== undefined && delta !== null && (
            <span className={cn('flex items-center gap-1 text-xs font-medium', up ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400')}>
              {up ? <TrendingUpIcon className="size-3.5" /> : <TrendingDownIcon className="size-3.5" />}
              {up ? '+' : ''}
              {delta.toFixed(1)}%{deltaLabel && <span className="font-normal text-muted-foreground"> {deltaLabel}</span>}
            </span>
          )}
          {hint && <span className="text-xs text-muted-foreground">{hint}</span>}
        </div>
      </CardContent>
    </Card>
  );
}
