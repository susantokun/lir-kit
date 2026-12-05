import { DownloadIcon, XIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { t } from './adapters';

/**
 * Makes a small picture clickable and shows it large, with a button to download it. Wrap your own thumbnail in it;
 * without `src` the thumbnail is shown as it is. `downloadName` names the saved file; without it the browser takes
 * the name the server or the address gives.
 */
export function ImageZoom({
  src,
  alt = '',
  className,
  downloadName = '',
  children,
}: {
  src?: string | null;
  alt?: string;
  className?: string;
  downloadName?: string;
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
        <DialogContent showCloseButton={false} className="flex w-[min(80rem,calc(100vw-2rem))] max-w-none flex-col gap-0 overflow-hidden p-0 sm:max-w-none">
          <div className="flex items-center gap-2 border-b py-2.5 pr-3 pl-4">
            <DialogTitle className="min-w-0 flex-1 truncate">{alt || t('Gambar')}</DialogTitle>
            <Button
              variant="outline"
              size="icon-sm"
              nativeButton={false}
              aria-label={t('Unduh')}
              title={t('Unduh')}
              render={<a href={src} download={downloadName} />}
            >
              <DownloadIcon />
            </Button>
            <DialogClose render={<Button variant="outline" size="icon-sm" aria-label={t('Tutup')} title={t('Tutup')} />}>
              <XIcon />
            </DialogClose>
          </div>
          {/* As tall as the picture needs, up to the screen; a tiny one such as a favicon is enlarged too. */}
          <div className="bg-muted/50 p-3">
            <img src={src} alt={alt} className="mx-auto h-auto max-h-[78vh] w-full object-contain" />
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}
