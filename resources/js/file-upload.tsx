import { FileTextIcon, Trash2Icon, UploadIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
  Attachment,
  AttachmentAction,
  AttachmentActions,
  AttachmentContent,
  AttachmentDescription,
  AttachmentMedia,
  AttachmentTitle,
  AttachmentTrigger,
} from './ui/attachment';
import { cn } from '@/lib/utils';
import { notify, t } from './adapters';
import { ImageZoom } from './image-zoom';
import { NoticeDialog } from './shell/notice-dialog';

const sizeLabel = (bytes: number) =>
  bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;

/**
 * Satu berkas yang dikirim bersama form, berbasis Attachment shadcn: pilih atau jatuhkan ke kotak, lihat yang
 * dipilih, keluarkan lagi (ditanya dulu). Tidak ada unggahan di sini: `onChange` memberi berkasnya. Dengan `maxKb`
 * berkas yang lebih besar ditolak di sini.
 */
export function FileUpload({
  id,
  file,
  onChange,
  accept,
  maxKb,
  hint,
  disabled = false,
}: {
  id?: string;
  file: File | null;
  onChange: (file: File | null) => void;
  accept?: string;
  maxKb?: number;
  hint?: string;
  disabled?: boolean;
}) {
  const input = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [over, setOver] = useState(false);
  const [removing, setRemoving] = useState(false);

  useEffect(() => {
    if (!file?.type.startsWith('image/')) {
      setPreview(null);

      return;
    }

    const url = URL.createObjectURL(file);
    setPreview(url);

    return () => URL.revokeObjectURL(url);
  }, [file]);

  // Yang tidak ditawarkan pemilih tetap bisa dijatuhkan, jadi tipenya diperiksa juga di sini.
  const allowed = (chosen: File) =>
    !accept ||
    accept.split(',').some((rule) => {
      const type = rule.trim().toLowerCase();

      if (type.startsWith('.')) return chosen.name.toLowerCase().endsWith(type);
      if (type.endsWith('/*')) return chosen.type.startsWith(type.slice(0, -1));

      return chosen.type === type;
    });

  const pick = (chosen: File | null) => {
    if (chosen && !allowed(chosen)) {
      notify(t('Jenis berkas ini tidak diterima.'), true);

      return;
    }

    if (chosen && maxKb && chosen.size > maxKb * 1024) {
      notify(t('Ukuran berkas maksimal {max}.', { max: sizeLabel(maxKb * 1024) }), true);

      return;
    }

    onChange(chosen);
  };

  return (
    <>
      <input
        ref={input}
        id={id}
        type="file"
        accept={accept}
        disabled={disabled}
        className="sr-only"
        tabIndex={-1}
        onChange={(e) => {
          pick(e.target.files?.[0] ?? null);
          // Berkas yang sama bisa dipilih lagi setelah dikeluarkan.
          e.target.value = '';
        }}
      />
      <Attachment
        state={file ? 'done' : 'idle'}
        className={cn('w-full rounded-lg', !file && 'bg-muted/30', over && 'border-primary bg-primary/5')}
        onDragOver={(e) => {
          e.preventDefault();
          setOver(!disabled);
        }}
        onDragLeave={() => setOver(false)}
        onDrop={(e) => {
          e.preventDefault();
          setOver(false);

          if (!disabled) {
            pick(e.dataTransfer.files?.[0] ?? null);
          }
        }}
      >
        <AttachmentMedia
          variant={preview ? 'image' : 'icon'}
          className={cn('size-11', !file && 'bg-primary/10 text-primary')}
        >
          {preview ? (
            <span className="relative z-20 flex size-full">
              <ImageZoom src={preview} alt={file?.name} downloadName={file?.name}>
                <img src={preview} alt="" />
              </ImageZoom>
            </span>
          ) : file ? (
            <FileTextIcon />
          ) : (
            <UploadIcon />
          )}
        </AttachmentMedia>
        <AttachmentContent>
          <AttachmentTitle>{file ? file.name : t('Klik atau seret berkas ke sini')}</AttachmentTitle>
          <AttachmentDescription>{file ? sizeLabel(file.size) : hint}</AttachmentDescription>
        </AttachmentContent>
        {file && (
          <AttachmentActions>
            <AttachmentAction
              variant="destructive"
              size="icon-sm"
              aria-label={t('Hapus berkas')}
              title={t('Hapus berkas')}
              disabled={disabled}
              onClick={() => setRemoving(true)}
            >
              <Trash2Icon />
            </AttachmentAction>
          </AttachmentActions>
        )}
        <AttachmentTrigger aria-label={t('Pilih berkas')} disabled={disabled} onClick={() => input.current?.click()} />
      </Attachment>
      <NoticeDialog
        open={removing}
        tone="danger"
        title={t('Hapus berkas?')}
        description={t('{nama} tidak jadi dilampirkan.', { nama: file?.name ?? '' })}
        confirmLabel={t('Ya, hapus')}
        onConfirm={() => {
          setRemoving(false);
          onChange(null);
        }}
        onCancel={() => setRemoving(false)}
        dismissible
      />
    </>
  );
}
