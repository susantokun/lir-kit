import { ImageUpIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from './ui/button';
import { Spinner } from './ui/spinner';
import { notify, t } from './adapters';
import { ImageZoom } from './image-zoom';
import { PREVIEW_TONE, PreviewBadge } from './preview';
import { NoticeDialog } from './shell/notice-dialog';

/**
 * Kontrol pilih dan pratinjau gambar (foto profil, logo, favicon): pratinjau, tombol pilih berkas, dan tombol hapus.
 * `current` adalah yang tersimpan; `fallback` tampil bila kosong. Kontrol ini tidak mengunggah: `onFile` memberi
 * berkas terpilih, `onRemove` meminta Anda menghapus yang tersimpan. Klik gambar untuk melihatnya besar.
 * Saat `busy`, spinner menutupi pratinjau (dengan persentase bila `progress` diberikan). Dengan `maxKb`, berkas
 * yang lebih besar ditolak di sini dengan pesan dan tidak sampai ke `onFile`.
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
  /** Progres unggah, 0 sampai 100. */
  progress?: number | null;
  /** Mengunci tombol tanpa menampilkan spinner. */
  disabled?: boolean;
  maxKb?: number;
  shape?: 'square' | 'round';
  /** Pratinjau lebih besar dengan tombol dan petunjuk di tengah bawahnya, untuk kolom sempit. */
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
  /** Gambar terpilih yang belum diunggah: yang terlihat belum tersimpan. */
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
