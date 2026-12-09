import { ActivityIcon, CircleCheckIcon, TriangleAlertIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from './ui/badge';
import { Skeleton } from './ui/skeleton';
import { api, t } from './adapters';
import { CollapsibleCard } from './collapsible-card';
import { TONES } from './tones';

type Check = {
  key: string;
  label: string;
  status: 'ok' | 'warn' | 'fail';
  detail: string;
};

const TILE: Record<Check['status'], string> = {
  ok: '',
  warn: 'border-amber-500/30 bg-amber-500/5',
  fail: 'border-destructive/30 bg-destructive/5',
};

/**
 * Kesiapan instalasi: pemeriksaan yang sama dengan `php artisan lir-kit:doctor`. Beri `collapsible={false}` bila ini
 * satu-satunya isi halaman.
 */
export function SystemHealthCard({ defaultOpen = true, collapsible = true }: { defaultOpen?: boolean; collapsible?: boolean }) {
  const [checks, setChecks] = useState<Check[] | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api<{ data: Check[] }>('/health')
      .then((res) => setChecks(res.data))
      .catch((e: Error) => setError(e.message || t('Kesiapan sistem tidak dapat dimuat.')));
  }, []);

  const issues = (checks ?? []).filter((c) => c.status !== 'ok');
  const failed = issues.some((c) => c.status === 'fail');

  return (
    <CollapsibleCard
      defaultOpen={defaultOpen}
      collapsible={collapsible}
      icon={<ActivityIcon className="size-4" />}
      title={t('Kesiapan sistem')}
      description={t('Pemeriksaan konfigurasi, antrean, penjadwal, dan integritas log untuk production.')}
      badge={
        checks === null ? undefined : (
          <Badge variant="outline" className={failed ? TONES.danger : issues.length ? TONES.warning : TONES.success}>
            {failed
              ? t('Perlu perbaikan')
              : issues.length
                ? t('{count} peringatan', { count: issues.length })
                : t('Siap')}
          </Badge>
        )
      }
    >
      {error && <p className="text-sm text-destructive">{error}</p>}
      {checks === null && !error && (
        <div className="grid gap-2 md:grid-cols-2">
          {Array.from({ length: 6 }, (_, i) => (
            <Skeleton key={i} className="h-16" />
          ))}
        </div>
      )}
      {checks !== null && (
        <ul className="grid gap-2 md:grid-cols-2">
          {checks.map((check) => (
            <li key={check.key} className={`flex items-start gap-3 rounded-lg border px-3 py-2.5 ${TILE[check.status]}`}>
              {check.status === 'ok' ? (
                <CircleCheckIcon className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
              ) : (
                <TriangleAlertIcon
                  className={`mt-0.5 size-4 shrink-0 ${check.status === 'fail' ? 'text-destructive' : 'text-amber-500 dark:text-amber-400'}`}
                />
              )}
              <div className="min-w-0 flex-1">
                <p className="text-sm font-medium">{check.label}</p>
                <p className="text-sm wrap-break-word text-muted-foreground">{check.detail}</p>
              </div>
            </li>
          ))}
        </ul>
      )}
      <p className="text-xs text-muted-foreground">
        {t('Perintah yang sama tersedia di server:')}{' '}
        <code className="rounded bg-muted px-1">php artisan lir-kit:doctor</code>
      </p>
    </CollapsibleCard>
  );
}
