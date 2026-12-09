import { CalendarIcon, ClockIcon } from 'lucide-react';
import { type RefObject, useRef, useState } from 'react';
import { Button } from './ui/button';
import { Calendar } from './ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { calendarLocale, formatDate, fromIso, toIso } from './dates';

type Props = {
  id?: string;
  /** yyyy-mm-dd, atau '' bila belum dipilih. */
  value: string;
  onChange: (value: string) => void;
  /** Hari pertama dan terakhir yang bisa dipilih, yyyy-mm-dd. */
  min?: string;
  max?: string;
  placeholder?: string;
  invalid?: boolean;
  /** Menandai label kolomnya dengan bintang "wajib". */
  required?: boolean;
  disabled?: boolean;
  className?: string;
};

/** Satu tanggal, dipilih dari kalender shadcn. Pakai ini ketimbang `<Input type="date">`. */
export function DatePicker({
  id,
  value,
  onChange,
  min,
  max,
  placeholder,
  invalid,
  required = false,
  disabled = false,
  className,
}: Props) {
  const [open, setOpen] = useState(false);
  const selected = value ? fromIso(value) : undefined;
  const thisYear = new Date().getFullYear();
  const outside = [...(min ? [{ before: fromIso(min) }] : []), ...(max ? [{ after: fromIso(max) }] : [])];

  const choose = (next: string) => {
    onChange(next);
    setOpen(false);
  };

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger
        disabled={disabled}
        render={
          <Button
            id={id}
            type="button"
            variant="outline"
            aria-invalid={invalid}
            aria-required={required}
            className={cn('w-full justify-between font-normal', !value && 'text-muted-foreground', className)}
          />
        }
      >
        <span className="truncate">{value ? formatDate(value) : (placeholder ?? t('Pilih tanggal'))}</span>
        <CalendarIcon className="text-muted-foreground" />
      </PopoverTrigger>
      <PopoverContent align="start" className="w-auto gap-0 p-0">
        <Calendar
          mode="single"
          captionLayout="dropdown"
          locale={calendarLocale()}
          selected={selected}
          defaultMonth={selected ?? (max && fromIso(max) < new Date() ? fromIso(max) : new Date())}
          startMonth={min ? fromIso(min) : new Date(1900, 0)}
          endMonth={max ? fromIso(max) : new Date(thisYear + 20, 11)}
          disabled={outside}
          onSelect={(_, day) => choose(toIso(day))}
        />
        {value && !required && (
          <div className="border-t p-2">
            <Button type="button" variant="ghost" size="sm" className="w-full" onClick={() => choose('')}>
              {t('Hapus tanggal')}
            </Button>
          </div>
        )}
      </PopoverContent>
    </Popover>
  );
}

/** Tanggal dan jam sebagai satu nilai, yyyy-mm-ddThh:mm. Hari yang dipilih lebih dulu mendapat jam akhir hari itu. */
export function DateTimePicker({ id, value, onChange, min, invalid, required, disabled }: Omit<Props, 'placeholder' | 'max' | 'className'>) {
  const [date = '', time = ''] = value.split(/[T ]/);
  const clock = time.slice(0, 5);

  return (
    <div className="flex gap-2">
      <DatePicker
        id={id}
        value={date}
        min={min}
        invalid={invalid}
        required={required}
        disabled={disabled}
        className="min-w-0 flex-1"
        onChange={(day) => onChange(day ? `${day}T${clock || '23:59'}` : '')}
      />
      <TimePicker
        value={clock}
        invalid={invalid}
        className="w-28 shrink-0"
        disabled={disabled || !date}
        onChange={(next) => onChange(`${date}T${next}`)}
      />
    </div>
  );
}

const HOURS = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
const MINUTES = Array.from({ length: 60 }, (_, i) => String(i).padStart(2, '0'));

/** Jam 24 jam (hh:mm), dipilih dari kolom jam dan menit. Pakai ini ketimbang `<Input type="time">`. */
export function TimePicker({
  id,
  value,
  onChange,
  invalid,
  disabled = false,
  className,
}: Pick<Props, 'id' | 'value' | 'onChange' | 'invalid' | 'disabled' | 'className'>) {
  const [open, setOpen] = useState(false);
  const [hour = '', minute = ''] = value.split(':');
  const current = useRef<HTMLButtonElement>(null);

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger
        disabled={disabled}
        render={
          <Button
            id={id}
            type="button"
            variant="outline"
            aria-label={t('Jam')}
            aria-invalid={invalid}
            className={cn('justify-between font-normal tabular-nums', !value && 'text-muted-foreground', className)}
          />
        }
      >
        <span>{value || '--:--'}</span>
        <ClockIcon className="text-muted-foreground" />
      </PopoverTrigger>
      {/* Fokus awal ke jam terpilih, bukan ke jam 00 di atas kolom. */}
      <PopoverContent align="end" initialFocus={current} className="w-auto flex-row gap-0 divide-x p-0">
        <TimeColumn label={t('Jam')} items={HOURS} picked={hour} current={current} onPick={(h) => onChange(`${h}:${minute || '00'}`)} />
        <TimeColumn
          label={t('Menit')}
          items={MINUTES}
          picked={minute}
          onPick={(m) => {
            onChange(`${hour || '00'}:${m}`);
            setOpen(false);
          }}
        />
      </PopoverContent>
    </Popover>
  );
}

function TimeColumn({
  label,
  items,
  picked,
  current,
  onPick,
}: {
  label: string;
  items: string[];
  picked: string;
  current?: RefObject<HTMLButtonElement | null>;
  onPick: (item: string) => void;
}) {
  return (
    <div className="flex flex-col">
      <span className="border-b px-2 py-1.5 text-center text-xs font-medium text-muted-foreground">{label}</span>
      <div role="listbox" aria-label={label} className="relative flex h-56 flex-col gap-0.5 overflow-x-hidden overflow-y-auto p-1 [scrollbar-width:thin]">
        {items.map((item) => (
          <Button
            key={item}
            type="button"
            size="sm"
            role="option"
            aria-selected={item === picked}
            variant={item === picked ? 'default' : 'ghost'}
            className="w-12 shrink-0 tabular-nums"
            // Yang terpilih langsung terlihat di tengah kolom saat dibuka.
            ref={
              item === picked
                ? (el) => {
                    el?.parentElement?.scrollTo({ top: el.offsetTop - 96 });
                    if (current) {
                      current.current = el;
                    }
                  }
                : undefined
            }
            onClick={() => onPick(item)}
          >
            {item}
          </Button>
        ))}
      </div>
    </div>
  );
}
