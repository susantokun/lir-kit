import { ActivityIcon, CalendarClockIcon, CircleCheckIcon, LayersIcon, TriangleAlertIcon } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from './ui/card';
import { Skeleton } from './ui/skeleton';
import { api, t } from './adapters';
import { AnimatedNumber } from './animated-number';
import { LiveDot } from './monitor/status';
import { cn } from '@/lib/utils';

type Check = { key: string; label: string; status: 'ok' | 'warn' | 'fail'; detail: string };
type Monitor = {
  worker: { status: 'ok' | 'warn' | 'fail' | 'sync'; detail: string };
  scheduler: { alive: boolean };
  queues: { pending: number | null }[];
  totals: { processed: number; failed: number };
  failed: number;
};

function Line({ icon: Icon, label, tone, state, children }: { icon: typeof ActivityIcon; label: string; tone: 'ok' | 'warn' | 'fail' | 'idle'; state: string; children?: ReactNode }) {
  return (
    <li className="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0">
      <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted">
        <Icon className="size-4" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col">
        <span className="flex items-center gap-2 text-sm font-medium">
          <LiveDot tone={tone} />
          {label}
        </span>
        <span className="truncate text-xs text-muted-foreground">{state}</span>
      </div>
      {children && <span className="shrink-0 text-right text-sm font-semibold tabular-nums">{children}</span>}
    </li>
  );
}

/**
 * Ringkasan kesehatan aplikasi untuk dasbor, dari data nyata: kesiapan (/lir-kit/health), worker, penjadwal, dan antrean
 * (/lir-kit/monitor). Bagian yang tidak boleh dilihat orangnya (403) dilewati; tanpa satu pun yang boleh, widget hilang.
 * `healthHref` dan `queueHref` membuat judulnya menjadi tautan ke halaman lengkap.
 */
export function SystemStatusWidget({ healthHref, queueHref }: { healthHref?: string; queueHref?: string }) {
  const [checks, setChecks] = useState<Check[] | null | false>(null);
  const [monitor, setMonitor] = useState<Monitor | null | false>(null);

  useEffect(() => {
    api<{ data: Check[] }>('/health').then((r) => setChecks(r.data)).catch(() => setChecks(false));
    api<Monitor>('/monitor').then(setMonitor).catch(() => setMonitor(false));
  }, []);

  if (checks === false && monitor === false) {
    return null;
  }

  const loading = checks === null || monitor === null;
  const issues = checks ? checks.filter((c) => c.status !== 'ok') : [];
  const healthTone = issues.some((c) => c.status === 'fail') ? 'fail' : issues.length ? 'warn' : 'ok';
  const pending = monitor ? monitor.queues.reduce((sum, q) => sum + (q.pending ?? 0), 0) : 0;
  const worker = monitor ? monitor.worker : null;

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <ActivityIcon className="size-4" />
          {t('Status sistem')}
        </CardTitle>
        <CardDescription>{t('Data langsung dari server aplikasi ini.')}</CardDescription>
      </CardHeader>
      <CardContent>
        {loading ? (
          <Skeleton className="h-40 w-full" />
        ) : (
          <ul className="flex flex-col divide-y">
            {checks && (
              <Line icon={healthTone === 'ok' ? CircleCheckIcon : TriangleAlertIcon} label={t('Kesiapan sistem')} tone={healthTone} state={issues.length ? t('{count} pemeriksaan perlu perhatian', { count: issues.length }) : t('Semua pemeriksaan lolos')}>
                <a className={cn(!healthHref && 'pointer-events-none', 'hover:underline')} href={healthHref}>
                  {checks.length - issues.length}/{checks.length}
                </a>
              </Line>
            )}
            {monitor && worker && (
              <>
                <Line icon={LayersIcon} label={t('Worker antrean')} tone={worker.status === 'sync' ? 'idle' : worker.status} state={worker.detail}>
                  <a className="hover:underline" href={queueHref}>
                    <AnimatedNumber value={pending} /> {t('menunggu')}
                  </a>
                </Line>
                <Line icon={CalendarClockIcon} label={t('Penjadwal')} tone={monitor.scheduler.alive ? 'ok' : 'warn'} state={monitor.scheduler.alive ? t('Berdetak tiap menit') : t('Belum berdetak: pasang cron schedule:run')} />
                <Line icon={ActivityIcon} label={t('Job 24 jam')} tone={monitor.failed > 0 ? 'warn' : 'ok'} state={monitor.failed > 0 ? t('{count} job gagal menunggu ditinjau', { count: monitor.failed }) : t('Tidak ada job gagal')}>
                  <AnimatedNumber value={monitor.totals.processed} />
                </Line>
              </>
            )}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
