import { BadgeCheckIcon } from 'lucide-react';
import { Badge } from '../ui/badge';
import { t } from '../adapters';

/** Tanda kecil "Terverifikasi" untuk email yang sudah dibuktikan pemiliknya (dipakai di dalam kolom email). */
export function VerifiedBadge() {
  return (
    <Badge
      variant="outline"
      className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400"
      title={t('Email ini sudah diverifikasi')}
    >
      <BadgeCheckIcon data-icon="inline-start" />
      {t('Terverifikasi')}
    </Badge>
  );
}
