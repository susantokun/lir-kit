import { EyeIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from './ui/badge';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from './ui/card';
import { cn } from '@/lib/utils';
import { t } from './adapters';

/**
 * Penanda kit untuk segala yang hanya pratinjau, agar tidak tertukar dengan yang asli atau tersimpan. Warnanya
 * bukan salah satu warna tema siap pakai. Semua pratinjau mengambilnya dari sini: ubah sekali, semua mengikuti.
 */
export const PREVIEW_TONE = {
  /** Garis putus-putus dengan latar tipis, untuk satu area. */
  frame: 'border-2 border-dashed border-fuchsia-500/60 bg-fuchsia-500/5',
  /** Garisnya saja, untuk sesuatu yang kecil seperti gambar. */
  outline: 'border-2 border-dashed border-fuchsia-500',
  badge: 'border-transparent bg-fuchsia-600 text-white',
  dot: 'bg-fuchsia-500',
};

export function PreviewBadge({ className }: { className?: string }) {
  return (
    <Badge className={cn(PREVIEW_TONE.badge, className)}>
      <EyeIcon data-icon="inline-start" />
      {t('Pratinjau')}
    </Badge>
  );
}

/** Kartu yang menunjukkan tampilan sesuatu. Isinya tetap dengan warna aslinya. */
export function PreviewCard({
  title,
  description,
  children,
}: {
  title: string;
  description?: string;
  children: ReactNode;
}) {
  return (
    <Card className={cn('ring-0', PREVIEW_TONE.frame)}>
      <CardHeader>
        <CardTitle className="flex flex-wrap items-center gap-2">
          {title}
          <PreviewBadge />
        </CardTitle>
        {description && <CardDescription>{description}</CardDescription>}
      </CardHeader>
      <CardContent className="flex flex-col gap-4">{children}</CardContent>
    </Card>
  );
}
