import { ImageUpIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { notify, t } from './adapters';
import { ImageZoom } from './image-zoom';
import { PREVIEW_TONE, PreviewBadge } from './preview';
import { NoticeDialog } from './shell/notice-dialog';

/**
 * Pick-and-preview control for a picture (profile photo, logo, favicon): a preview, a button to choose a file,
 * and one to remove it. `current` is what is saved now; `fallback` shows when there is nothing. The control does
 * not upload anything: `onFile` hands you the chosen file, `onRemove` tells you to delete the saved one. A click on
 * the picture shows it large.
 * While `busy`, a spinner covers the preview (with the percentage when you pass `progress`). With `maxKb`, a
 * bigger file is refused here with a message and never reaches `onFile`.
 */
export function ImagePicker({
  current,
  fallback,
  file = null,
  onFile,
  onRemove,
  busy = false,
  progress = null,
  disabled = false,
  maxKb,
  shape = 'square',
  stacked = false,
  accept = 'image/png,image/jpeg,image/webp',
  hint,
}: {
  current?: string | null;
  fallback: ReactNode;
  file?: File | null;
  onFile: (file: File | null) => void;
  onRemove?: () => void;
  busy?: boolean;
  /** Upload progress, 0 to 100. */
  progress?: number | null;
  /** Locks the buttons without showing the spinner. */
  disabled?: boolean;
  maxKb?: number;
  shape?: 'square' | 'round';
  /** A bigger preview with the buttons and hint centred under it, for a narrow column. */
  stacked?: boolean;
  accept?: string;
  hint?: string;
}) {
  const input = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<string | null>(null);

  useEffect(() => {
    if (!file) {
      setPreview(null);

      return;
    }

    const url = URL.createObjectURL(file);
    setPreview(url);

    return () => URL.revokeObjectURL(url);
  }, [file]);

  const choose = (chosen: File | null) => {
    if (chosen && maxKb !== undefined && chosen.size > maxKb * 1024) {
      notify(
        t('Ukuran berkas terlalu besar. Maksimal {size}.', {
          size: maxKb >= 1024 ? `${maxKb / 1024} MB` : `${maxKb} KB`,
        }),
        true,
      );

      return;
    }

    onFile(chosen);
  };

  const locked = busy || disabled;
  const shown = preview ?? current ?? null;
  /** A chosen picture that nothing is uploading yet: what you see is not saved. */
  const unsaved = preview !== null && !busy;
  const [confirming, setConfirming] = useState(false);

  const remove = () => {
    setConfirming(false);
    onFile(null);
    onRemove?.();
  };

  return (
    <div className={stacked ? 'flex flex-col items-center gap-3 text-center' : 'flex items-center gap-4'}>
      <div
        aria-busy={busy}
        className={`relative flex ${stacked ? 'size-28' : 'size-20'} shrink-0 items-center justify-center overflow-hidden border bg-muted ${shape === 'round' ? 'rounded-full' : 'rounded-2xl'} ${unsaved ? PREVIEW_TONE.outline : ''}`}
      >
        {shown ? (
          <ImageZoom src={shown}>
            <img src={shown} alt="" className="size-full object-cover" />
          </ImageZoom>
        ) : (
          fallback
        )}
        {busy && (
          <div className="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-background/70 backdrop-blur-[1px] motion-safe:animate-in motion-safe:fade-in">
            <Spinner className="size-6" />
            {progress !== null && (
              <span className="text-xs font-medium tabular-nums">
                {Math.round(progress)}%
              </span>
            )}
          </div>
        )}
      </div>
      <div className={stacked ? 'flex flex-col items-center gap-2' : 'flex flex-col gap-2'}>
        <div className={stacked ? 'flex flex-wrap justify-center gap-2' : 'flex flex-wrap gap-2'}>
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={locked}
            onClick={() => input.current?.click()}
          >
            {busy ? <Spinner /> : <ImageUpIcon />}
            {busy ? t('Memproses…') : shown ? t('Ganti gambar') : t('Pilih gambar')}
          </Button>
          {(shown || file) && onRemove && (
            <Button
              type="button"
              variant="destructive"
              size="sm"
              disabled={locked}
              onClick={() => (current ? setConfirming(true) : remove())}
            >
              <Trash2Icon />
              {t('Hapus')}
            </Button>
          )}
        </div>
        {unsaved && <PreviewBadge className="w-fit" />}
        <p className="text-xs text-muted-foreground">
          {hint ?? t('JPG, PNG, atau WebP, maksimal 2 MB.')}
        </p>
      </div>
      <input
        ref={input}
        type="file"
        accept={accept}
        className="hidden"
        onChange={(e) => {
          choose(e.target.files?.[0] ?? null);
          e.target.value = '';
        }}
      />
      <NoticeDialog
        open={confirming}
        tone="danger"
        icon={Trash2Icon}
        title={t('Hapus gambar?')}
        description={t('Gambar yang tersimpan akan dihapus. Tindakan ini tidak bisa dibatalkan.')}
        confirmLabel={t('Ya, hapus')}
        onConfirm={remove}
        onCancel={() => setConfirming(false)}
      />
    </div>
  );
}
