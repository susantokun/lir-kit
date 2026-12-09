import { FileTextIcon, ImageOffIcon } from 'lucide-react';
import { useState } from 'react';
import { t } from '../adapters';
import { ImageZoom } from '../image-zoom';
import type { Renewal } from './shared';

/** Bukti pembayaran yang dikirim bersama permintaan: gambar yang bisa diperbesar (dan diunduh), atau berkas untuk dibuka. */
export function RenewalProof({ proof }: { proof: Renewal['proof'] }) {
  const [missing, setMissing] = useState(false);

  if (!proof) {
    return null;
  }

  if (!proof.is_image) {
    return (
      <a
        href={proof.url}
        target="_blank"
        rel="noreferrer"
        className="flex shrink-0 items-center gap-1.5 text-sm underline underline-offset-4"
      >
        <FileTextIcon className="size-4" />
        {t('Lihat bukti bayar')}
      </a>
    );
  }

  if (missing) {
    return (
      <span className="flex shrink-0 items-center gap-1.5 text-xs text-muted-foreground">
        <ImageOffIcon className="size-4" />
        {t('Berkas tidak ditemukan')}
      </span>
    );
  }

  return (
    <span className="flex size-12 shrink-0 overflow-hidden rounded-md border bg-muted/40">
      <ImageZoom src={proof.url} alt={t('Bukti bayar')}>
        <img src={proof.url} alt={t('Bukti bayar')} className="size-full object-cover" onError={() => setMissing(true)} />
      </ImageZoom>
    </span>
  );
}
