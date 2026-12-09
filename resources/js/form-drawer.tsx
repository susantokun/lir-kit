import type { FormEvent, ReactNode } from 'react';
import { Button } from './ui/button';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from './ui/sheet';
import { Spinner } from './ui/spinner';
import { t } from './adapters';

/**
 * Form di laci (Sheet shadcn): judul, kolom yang menggulir bila panjang, dan Batal / Kirim di bawah. Props sama dengan
 * FormDialog; pakai untuk form dengan banyak kolom. Bawaannya muncul dari kanan; `side="bottom"` muncul dari bawah,
 * lebar dan di tengah, untuk isian yang butuh ruang (mis. daftar hak akses).
 */
export function FormDrawer({
  open,
  onClose,
  title,
  description,
  children,
  onSubmit,
  submitLabel = t('Simpan'),
  busy = false,
  wide = false,
  side = 'right',
  fullHeight = false,
}: {
  open: boolean;
  onClose: () => void;
  title: string;
  description?: string;
  children: ReactNode;
  onSubmit: () => void | Promise<unknown>;
  submitLabel?: string;
  busy?: boolean;
  /** Ruang untuk dua kolom. */
  wide?: boolean;
  /** Arah munculnya laci. */
  side?: 'right' | 'bottom';
  /** Laci bawah setinggi tetap (hampir penuh), agar tidak naik-turun saat isinya berganti. */
  fullHeight?: boolean;
}) {
  const submit = (event: FormEvent) => {
    event.preventDefault();
    void onSubmit();
  };

  return (
    <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
      <SheetContent
        side={side}
        className={
          side === 'bottom'
            ? `mx-auto w-full max-w-5xl rounded-t-2xl sm:border-x ${fullHeight ? 'data-[side=bottom]:h-[92svh]' : 'max-h-[92svh]'}`
            : wide
              ? 'w-full data-[side=right]:sm:max-w-2xl'
              : 'w-full data-[side=right]:sm:max-w-lg'
        }
      >
        {side === 'bottom' && <div aria-hidden className="mx-auto mt-2.5 h-1.5 w-12 shrink-0 rounded-full bg-muted-foreground/25" />}
        <form noValidate onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
          <SheetHeader className="border-b pr-12">
            <SheetTitle>{title}</SheetTitle>
            {description && <SheetDescription>{description}</SheetDescription>}
          </SheetHeader>
          <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4">
            {children}
          </div>
          <SheetFooter className="flex-row justify-end border-t">
            <Button type="button" variant="outline" onClick={onClose}>
              {t('Batal')}
            </Button>
            <Button type="submit" disabled={busy}>
              {busy && <Spinner data-icon="inline-start" />}
              {submitLabel}
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
