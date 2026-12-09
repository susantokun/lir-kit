import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { PREVIEW_TONE, PreviewBadge } from './preview';

/**
 * Bilah mengambang untuk menyimpan halaman pengaturan panjang: tetap di bawah saat digulir, di kiri menyebut ada
 * tidaknya yang perlu disimpan, dan di kanan memuat tombol. Tulis tombol utama paling akhir agar berada di sudut.
 * Semua halaman dengan bilah ini memakai komponen yang sama.
 */
export function SaveBar({
  dirty,
  preview = false,
  children,
  className,
}: {
  dirty: boolean;
  /** Halaman di sekitarnya sudah menampilkan pilihan yang belum disimpan (halaman desain): tandai bilah sebagai pratinjau. */
  preview?: boolean;
  children: ReactNode;
  className?: string;
}) {
  const previewing = preview && dirty;

  return (
    <div
      className={cn(
        'sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-xl border bg-card/95 p-3 shadow-lg backdrop-blur',
        previewing && 'border-2 border-dashed border-fuchsia-500',
        className,
      )}
    >
      {previewing && <PreviewBadge />}
      <span className="flex items-center gap-2 text-sm text-muted-foreground" aria-live="polite">
        <span
          aria-hidden
          className={cn(
            'size-2 shrink-0 rounded-full',
            previewing ? PREVIEW_TONE.dot : dirty ? 'bg-amber-500' : 'bg-emerald-500',
          )}
        />
        {previewing
          ? t('Halaman ini sedang menampilkan desain yang belum disimpan.')
          : dirty
            ? t('Ada perubahan yang belum disimpan.')
            : t('Semua perubahan tersimpan.')}
      </span>
      <div className="ml-auto flex flex-wrap items-center justify-end gap-2">{children}</div>
    </div>
  );
}
