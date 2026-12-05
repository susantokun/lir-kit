import { CalendarIcon, XIcon } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { calendarLocale, formatDate, fromIso, toIso } from './dates';

export { fromIso, toIso };

const startOfDay = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate());
const addMonths = (d: Date, n: number) => new Date(d.getFullYear(), d.getMonth() + n, 1);

/**
 * One control for "from – to": a button showing the chosen period, opening a two-month calendar where two clicks
 * pick the range, with quick presets (today, last 7 / 30 days, this month). Dates are yyyy-mm-dd strings; days
 * after today cannot be picked. With `apply`, picking only edits a draft and the range is committed by "Terapkan".
 */
export function DateRangePicker({
  from: appliedFrom,
  to: appliedTo,
  onChange,
  apply,
  className,
}: {
  from: string;
  to: string;
  onChange?: (range: { from: string; to: string }) => void;
  apply?: {
    onApply: (range: { from: string; to: string }) => void;
    onReset: () => void;
    busy?: boolean;
  };
  className?: string;
}) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState({ from: appliedFrom, to: appliedTo });
  // Two months side by side where they fit, one on a phone.
  const months = typeof window !== 'undefined' && window.matchMedia('(min-width: 768px)').matches ? 2 : 1;
  const [month, setMonth] = useState(() => addMonths(appliedFrom ? fromIso(appliedFrom) : new Date(), 1 - months));
  const max = useMemo(() => startOfDay(new Date()), []);

  const from = apply ? draft.from : appliedFrom;
  const to = apply ? draft.to : appliedTo;
  const change = (range: { from: string; to: string }) => (apply ? setDraft(range) : onChange?.(range));

  useEffect(() => {
    if (open) {
      setDraft({ from: appliedFrom, to: appliedTo });
      const anchor = appliedTo ? fromIso(appliedTo) : new Date();
      setMonth(addMonths(anchor, 1 - months));
    }
  }, [open, appliedFrom, appliedTo, months]);

  const fmt = (iso: string) => formatDate(iso, 'short');
  const summary = from ? (to && to !== from ? `${fmt(from)} – ${fmt(to)}` : fmt(from)) : t('Pilih periode');

  const pick = (day: Date) => {
    const iso = toIso(day);

    if (!from || to) {
      change({ from: iso, to: '' });
    } else if (iso < from) {
      change({ from: iso, to: '' });
    } else {
      change({ from, to: iso });

      if (!apply && iso !== from) {
        setOpen(false);
      }
    }
  };

  const preset = (days: number | 'month') => {
    const end = new Date();
    const start =
      days === 'month'
        ? new Date(end.getFullYear(), end.getMonth(), 1)
        : new Date(end.getFullYear(), end.getMonth(), end.getDate() - days + 1);
    change({ from: toIso(start), to: toIso(end) });
    setMonth(addMonths(end, 1 - months));

    if (!apply) {
      setOpen(false);
    }
  };

  return (
    <div className={cn('flex items-center gap-1', className)}>
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger
          render={
            <Button
              type="button"
              variant="outline"
              className="min-w-56 flex-1 justify-start gap-2 font-normal"
              aria-label={t('Periode')}
            />
          }
        >
          <CalendarIcon className="text-muted-foreground" />
          <span className={appliedFrom ? '' : 'text-muted-foreground'}>
            {appliedFrom
              ? appliedTo && appliedTo !== appliedFrom
                ? `${fmt(appliedFrom)} – ${fmt(appliedTo)}`
                : fmt(appliedFrom)
              : t('Pilih periode')}
          </span>
        </PopoverTrigger>
        <PopoverContent align="end" className="w-auto gap-0 p-0">
          <div className="flex flex-col sm:flex-row">
            <div className="flex flex-row flex-wrap gap-1 border-b p-2 sm:w-36 sm:flex-col sm:flex-nowrap sm:border-r sm:border-b-0">
              {[
                { label: t('Hari ini'), value: 1 as const },
                { label: t('7 hari terakhir'), value: 7 as const },
                { label: t('30 hari terakhir'), value: 30 as const },
                { label: t('Bulan ini'), value: 'month' as const },
              ].map((p) => (
                <Button key={p.label} type="button" variant="ghost" size="sm" className="justify-start" onClick={() => preset(p.value)}>
                  {p.label}
                </Button>
              ))}
            </div>
            <Calendar
              mode="range"
              locale={calendarLocale()}
              numberOfMonths={months}
              month={month}
              onMonthChange={setMonth}
              endMonth={max}
              disabled={{ after: max }}
              showOutsideDays={false}
              selected={from ? { from: fromIso(from), to: fromIso(to || from) } : undefined}
              onSelect={(_, day) => pick(day)}
            />
          </div>
          {apply && (
            <div className="flex items-center justify-between gap-2 border-t p-3">
              <span className="text-xs text-muted-foreground">{summary}</span>
              <div className="flex gap-2">
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => {
                    apply.onReset();
                    setOpen(false);
                  }}
                >
                  {t('Atur ulang')}
                </Button>
                <Button
                  type="button"
                  size="sm"
                  disabled={!from || apply.busy}
                  onClick={() => {
                    apply.onApply({ from, to: to || from });
                    setOpen(false);
                  }}
                >
                  {t('Terapkan')}
                </Button>
              </div>
            </div>
          )}
        </PopoverContent>
      </Popover>
      {!apply && appliedFrom && (
        <Button
          type="button"
          variant="ghost"
          size="icon"
          aria-label={t('Hapus periode')}
          onClick={() => onChange?.({ from: '', to: '' })}
        >
          <XIcon />
        </Button>
      )}
    </div>
  );
}
