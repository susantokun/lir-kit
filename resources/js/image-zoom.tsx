import { useState, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { t } from './adapters';

/**
 * Makes a small picture clickable and shows it large. Wrap your own thumbnail in it; without `src` the thumbnail
 * is shown as it is.
 */
export function ImageZoom({
  src,
  alt = '',
  className,
  children,
}: {
  src?: string | null;
  alt?: string;
  className?: string;
  children: ReactNode;
}) {
  const [open, setOpen] = useState(false);

  if (!src) {
    return children;
  }

  return (
    <>
      <button
        type="button"
        aria-label={t('Perbesar gambar')}
        title={t('Perbesar gambar')}
        onClick={() => setOpen(true)}
        className={cn(
          'flex size-full cursor-zoom-in items-center justify-center overflow-hidden outline-none focus-visible:ring-3 focus-visible:ring-ring/50',
          className,
        )}
      >
        {children}
      </button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="w-fit max-w-[calc(100%-2rem)] pt-12 sm:max-w-3xl">
          <DialogTitle className="sr-only">{alt || t('Perbesar gambar')}</DialogTitle>
          {/* A tiny picture such as a favicon is enlarged too. */}
          <img src={src} alt={alt} className="mx-auto max-h-[75vh] w-full min-w-64 rounded-md bg-muted object-contain" />
        </DialogContent>
      </Dialog>
    </>
  );
}
