import { CalendarIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { calendarLocale, formatDate, fromIso, toIso } from './dates';

type Props = {
  id?: string;
  /** yyyy-mm-dd, or '' while nothing is chosen. */
  value: string;
  onChange: (value: string) => void;
  /** First and last day that can be picked, yyyy-mm-dd. */
  min?: string;
  max?: string;
  placeholder?: string;
  invalid?: boolean;
  /** Marks the label of its field with the "required" star. */
  required?: boolean;
  disabled?: boolean;
  className?: string;
};

/** One date, picked from the shadcn calendar. Use it instead of `<Input type="date">`. */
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

/** A date and a time as one value, yyyy-mm-ddThh:mm. A day picked first gets the end of that day. */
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
      <Input
        type="time"
        aria-label={t('Jam')}
        aria-invalid={invalid}
        className="w-28 shrink-0"
        value={clock}
        disabled={disabled || !date}
        onChange={(e) => onChange(`${date}T${e.target.value || '00:00'}`)}
      />
    </div>
  );
}
