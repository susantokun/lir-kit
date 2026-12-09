import {
  ActivityIcon,
  CalendarClockIcon,
  CircleCheckIcon,
  CircleXIcon,
  CpuIcon,
  HistoryIcon,
  LayersIcon,
  PauseIcon,
  PlayIcon,
  RefreshCwIcon,
  TimerIcon,
  TriangleAlertIcon,
  type LucideIcon,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Alert, AlertDescription } from './ui/alert';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from './ui/card';
import { Skeleton } from './ui/skeleton';
import { cn } from '@/lib/utils';
import { api, t } from './adapters';
import { AnimatedNumber } from './animated-number';
import { SummaryCard } from './summary-card';
import { pageLocale, timeAgo } from './time-ago';
import { ActivityChart, type HourPoint } from './monitor/activity-chart';
import { FailedPanel } from './monitor/failed-panel';
import { duration, splitName } from './monitor/format';
import { RunsPanel } from './monitor/runs-panel';
import { LiveDot } from './monitor/status';
import { TasksPanel } from './monitor/tasks-panel';

type Overview = {
  connection: string;
  driver: string;
  recording: boolean;
  keep_days: number;
  worker: { status: 'ok' | 'warn' | 'fail' | 'sync'; detail: string; last_beat: string | null; pid: number | null };
  scheduler: { alive: boolean; last_beat: string | null };
  queues: { name: string; pending: number | null; delayed: number | null; reserved: number | null; oldest_wait: number | null; error: string | null }[];
  totals: {
    processed: number;
    failed: number;
    released: number;
    running: number;
    avg_ms: number | null;
    p95_ms: number | null;
    per_minute: number;
    tasks: number;
    tasks_failed: number;
  };
  chart: HourPoint[];
  top: { name: string; total: number; failed: number; avg_ms: number | null; max_ms: number | null }[];
  failed: number;
};

type Tab = 'runs' | 'failed' | 'tasks';

/** Halaman diperbarui sesering ini selama "Langsung" menyala dan tab browser terlihat. */
const REFRESH_MS = 5000;

/** Waktu sekarang yang berdetak, untuk hitung mundur dan durasi yang sedang berjalan. */
function useNow(every = 1000): number {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), every);

    return () => clearInterval(timer);
  }, [every]);

  return now;
}

/** Satu layanan di bilah atas: titik hidup, nama, dan keterangannya. */
function Service({ icon: Icon, tone, title, state, detail }: { icon: LucideIcon; tone: 'ok' | 'warn' | 'fail' | 'idle'; title: string; state: string; detail: ReactNode }) {
  return (
    <div className="flex min-w-0 items-start gap-3 rounded-xl border bg-background/60 p-3 backdrop-blur">
      <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted">
        <Icon className="size-5" />
      </span>
      <div className="flex min-w-0 flex-col gap-0.5">
        <span className="flex items-center gap-2 text-sm font-medium">
          <LiveDot tone={tone} />
          {title}
          <span className={cn('text-xs font-normal', { ok: 'text-emerald-600 dark:text-emerald-400', warn: 'text-amber-600 dark:text-amber-400', fail: 'text-destructive', idle: 'text-sky-600 dark:text-sky-400' }[tone])}>{state}</span>
        </span>
        <span className="line-clamp-2 text-xs text-muted-foreground">{detail}</span>
      </div>
    </div>
  );
}

/** Lama menunggu dalam detik menjadi kalimat pendek. */
const waited = (seconds: number | null) => (seconds === null ? null : duration(seconds * 1000));

/**
 * Pantauan antrean, job, dan jadwal: worker dan penjadwal hidup atau tidak, isi tiap antrean, aktivitas 24 jam,
 * job terbanyak, riwayat langsung, job gagal (ulangi atau hapus), dan tugas terjadwal dengan hitung mundurnya.
 * Data dari /lir-kit/monitor; diperbarui tiap 5 detik selama "Langsung" menyala.
 */
export function QueueMonitor() {
  const [data, setData] = useState<Overview | null>(null);
  const [error, setError] = useState('');
  const [live, setLive] = useState(true);
  const [loading, setLoading] = useState(false);
  const [updatedAt, setUpdatedAt] = useState<string | null>(null);
  const [tick, setTick] = useState(0);
  const [tab, setTab] = useState<Tab>('runs');
  const now = useNow();

  const load = useCallback(() => {
    setLoading(true);
    api<Overview>('/monitor')
      .then((res) => {
        setData(res);
        setError('');
        setUpdatedAt(new Date().toISOString());
      })
      .catch((e: Error) => setError(e.message || t('Data antrean tidak dapat dimuat.')))
      .finally(() => setLoading(false));
  }, []);

  const refresh = useCallback(() => {
    load();
    setTick((n) => n + 1);
  }, [load]);

  useEffect(load, [load]);

  useEffect(() => {
    if (!live) {
      return;
    }

    const timer = setInterval(() => {
      if (!document.hidden) {
        refresh();
      }
    }, REFRESH_MS);

    return () => clearInterval(timer);
  }, [live, refresh]);

  if (data === null) {
    return error ? (
      <Alert variant="destructive">
        <TriangleAlertIcon />
        <AlertDescription>{error}</AlertDescription>
      </Alert>
    ) : (
      <div className="grid gap-4">
        <Skeleton className="h-28 rounded-2xl" />
        <div className="grid gap-4 md:grid-cols-4">
          {Array.from({ length: 4 }, (_, i) => (
            <Skeleton key={i} className="h-24 rounded-xl" />
          ))}
        </div>
        <Skeleton className="h-72 rounded-xl" />
      </div>
    );
  }

  const { totals, worker, scheduler } = data;
  const pending = data.queues.reduce((sum, q) => sum + (q.pending ?? 0), 0);
  const delayed = data.queues.reduce((sum, q) => sum + (q.delayed ?? 0), 0);
  const failRate = totals.processed + totals.failed > 0 ? (totals.failed / (totals.processed + totals.failed)) * 100 : 0;
  const workerTone = worker.status === 'sync' ? 'idle' : worker.status;
  const busiest = Math.max(1, ...data.queues.map((q) => (q.pending ?? 0) + (q.delayed ?? 0) + (q.reserved ?? 0)));
  const ago = (value: string | null) => (value ? timeAgo(value) : t('belum pernah'));
  const seconds = updatedAt ? Math.max(0, Math.round((now - new Date(updatedAt).getTime()) / 1000)) : null;

  const tabs: { key: Tab; label: string; icon: LucideIcon; count?: number }[] = [
    { key: 'runs', label: t('Riwayat'), icon: HistoryIcon },
    { key: 'failed', label: t('Gagal'), icon: CircleXIcon, count: data.failed },
    { key: 'tasks', label: t('Jadwal'), icon: CalendarClockIcon },
  ];

  return (
    <div className="@container flex flex-col gap-6">
      {/* Bilah status: worker, penjadwal, dan kendali pembaruan langsung. */}
      <section className="relative overflow-hidden rounded-2xl border bg-gradient-to-br from-primary/10 via-card to-emerald-500/10 p-4 sm:p-5">
        <div aria-hidden className="pointer-events-none absolute inset-0 [background-image:radial-gradient(currentColor_1px,transparent_1px)] [background-size:18px_18px] text-foreground opacity-[0.04]" />
        <div aria-hidden className="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-primary/20 blur-3xl motion-safe:animate-pulse" />
        <div className="relative flex flex-col gap-4">
          <div className="flex flex-wrap items-center gap-2">
            <Badge variant="outline" className="gap-1.5 bg-background/70">
              <LayersIcon />
              {data.connection}
              {data.driver !== data.connection && <span className="text-muted-foreground">({data.driver})</span>}
            </Badge>
            <div className="ml-auto flex items-center gap-2">
              <span className="hidden items-center gap-2 rounded-full border bg-background/70 px-3 py-1 text-xs @md:flex">
                <LiveDot tone={live ? 'ok' : 'idle'} />
                {live ? t('Langsung') : t('Dijeda')}
                {seconds !== null && <span className="text-muted-foreground tabular-nums">· {t('{n} dtk lalu', { n: seconds })}</span>}
              </span>
              <Button type="button" variant="outline" size="icon-sm" onClick={() => setLive(!live)} aria-label={live ? t('Jeda pembaruan') : t('Lanjutkan pembaruan')}>
                {live ? <PauseIcon /> : <PlayIcon />}
              </Button>
              <Button type="button" variant="outline" size="icon-sm" onClick={refresh} aria-label={t('Muat ulang')}>
                <RefreshCwIcon className={cn(loading && 'animate-spin')} />
              </Button>
            </div>
          </div>
          <div className="grid gap-3 @2xl:grid-cols-2">
            <Service
              icon={CpuIcon}
              tone={workerTone}
              title={t('Worker antrean')}
              state={worker.status === 'sync' ? t('sync') : worker.status === 'ok' ? t('aktif') : worker.status === 'warn' ? t('perlu perhatian') : t('berhenti')}
              detail={worker.detail}
            />
            <Service
              icon={CalendarClockIcon}
              tone={scheduler.alive ? 'ok' : 'fail'}
              title={t('Penjadwal (cron)')}
              state={scheduler.alive ? t('aktif') : t('berhenti')}
              detail={t('Detak terakhir: {time}', { time: ago(scheduler.last_beat) })}
            />
          </div>
        </div>
      </section>

      {error && (
        <Alert variant="destructive">
          <TriangleAlertIcon />
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}

      <div className="grid gap-4 @lg:grid-cols-2 @4xl:grid-cols-4">
        <SummaryCard
          icon={CircleCheckIcon}
          color="green"
          label={t('Selesai (24 jam)')}
          value={<AnimatedNumber value={totals.processed} />}
          hint={t('{n} job per menit, 1 jam terakhir', { n: totals.per_minute.toLocaleString(pageLocale()) })}
        />
        <SummaryCard
          icon={CircleXIcon}
          color="rose"
          label={t('Gagal (24 jam)')}
          value={<AnimatedNumber value={totals.failed} />}
          hint={t('{p}% dari semua job · {r} diulang', { p: failRate.toLocaleString(pageLocale(), { maximumFractionDigits: 1 }), r: totals.released })}
        />
        <SummaryCard icon={TimerIcon} color="violet" label={t('Rata-rata durasi')} value={duration(totals.avg_ms)} hint={t('95% job selesai dalam {d}', { d: duration(totals.p95_ms) })} />
        <SummaryCard
          icon={LayersIcon}
          color="amber"
          label={t('Menunggu di antrean')}
          value={<AnimatedNumber value={pending} />}
          hint={t('{r} sedang berjalan · {d} tertunda', { r: totals.running, d: delayed })}
        />
      </div>

      <div className="grid gap-4 @4xl:grid-cols-3">
        <Card className="@4xl:col-span-2">
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <ActivityIcon className="size-4" />
              {t('Aktivitas 24 jam')}
            </CardTitle>
            <CardDescription>{t('Job selesai (area) dan gagal (batang) per jam.')}</CardDescription>
          </CardHeader>
          <CardContent>
            <ActivityChart points={data.chart} />
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>{t('Job terbanyak')}</CardTitle>
            <CardDescription>{t('Sehari terakhir, dengan rata-rata durasinya.')}</CardDescription>
          </CardHeader>
          <CardContent>
            {data.top.length === 0 ? (
              <p className="text-sm text-muted-foreground">{t('Belum ada job sehari terakhir.')}</p>
            ) : (
              <ul className="flex flex-col gap-4">
                {data.top.map((job) => {
                  const { base, space } = splitName(job.name);
                  const most = Math.max(1, ...data.top.map((j) => j.total));

                  return (
                    <li key={job.name} className="flex flex-col gap-1.5">
                      <div className="flex items-baseline justify-between gap-3">
                        <span className="truncate text-sm font-medium" title={job.name}>{base}</span>
                        <span className="text-sm font-semibold tabular-nums">{job.total.toLocaleString(pageLocale())}</span>
                      </div>
                      <div className="flex h-2 overflow-hidden rounded-full bg-muted">
                        <div className="h-full bg-gradient-to-r from-emerald-500/70 to-emerald-500 transition-[width] duration-700" style={{ width: `${((job.total - job.failed) / most) * 100}%` }} />
                        <div className="h-full bg-destructive transition-[width] duration-700" style={{ width: `${(job.failed / most) * 100}%` }} />
                      </div>
                      <div className="flex justify-between gap-2 text-xs text-muted-foreground">
                        <span className="truncate">{t('rata-rata {avg} · terlama {max}', { avg: duration(job.avg_ms), max: duration(job.max_ms) })}</span>
                        {job.failed > 0 && <span className="shrink-0 text-destructive">{t('{n} gagal', { n: job.failed })}</span>}
                      </div>
                      {space && <span className="sr-only">{space}</span>}
                    </li>
                  );
                })}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <LayersIcon className="size-4" />
            {t('Antrean')}
          </CardTitle>
          <CardDescription>{t('Job yang menunggu, tertunda, dan sedang dikerjakan di tiap antrean.')}</CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          {data.queues.map((queue) => {
            const parts = [
              { value: queue.pending ?? 0, label: t('menunggu'), color: 'bg-sky-500' },
              { value: queue.delayed ?? 0, label: t('tertunda'), color: 'bg-amber-500' },
              { value: queue.reserved ?? 0, label: t('dikerjakan'), color: 'bg-violet-500' },
            ];

            return (
              <div key={queue.name} className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                  <span className="font-mono font-medium">{queue.name}</span>
                  {queue.error ? (
                    <span className="text-xs text-destructive">{queue.error}</span>
                  ) : (
                    <>
                      {parts.map((part) => (
                        <span key={part.label} className="flex items-center gap-1.5 text-xs text-muted-foreground">
                          <span className={cn('size-2 rounded-full', part.color)} />
                          <span className="font-medium text-foreground tabular-nums">{part.value.toLocaleString(pageLocale())}</span> {part.label}
                        </span>
                      ))}
                      {waited(queue.oldest_wait) && (
                        <span className="ml-auto text-xs text-muted-foreground">{t('terlama menunggu {d}', { d: waited(queue.oldest_wait) })}</span>
                      )}
                    </>
                  )}
                </div>
                <div className="flex h-2.5 overflow-hidden rounded-full bg-muted">
                  {parts.map((part) => (
                    <div key={part.label} className={cn('h-full transition-[width] duration-700', part.color)} style={{ width: `${(part.value / busiest) * 100}%` }} />
                  ))}
                </div>
              </div>
            );
          })}
        </CardContent>
      </Card>

      <section className="flex flex-col gap-4">
        <div role="tablist" className="flex w-fit gap-1 rounded-xl border bg-muted/40 p-1">
          {tabs.map(({ key, label, icon: Icon, count }) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={tab === key}
              onClick={() => setTab(key)}
              className={cn(
                'flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition-all outline-none focus-visible:ring-3 focus-visible:ring-ring/50',
                tab === key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
              )}
            >
              <Icon className="size-4" />
              {label}
              {count !== undefined && count > 0 && <Badge className="h-5 min-w-5 rounded-full bg-destructive px-1.5 text-white">{count}</Badge>}
            </button>
          ))}
        </div>
        {tab === 'runs' && <RunsPanel refreshKey={tick} recording={data.recording} now={now} />}
        {tab === 'failed' && <FailedPanel refreshKey={tick} onChanged={load} />}
        {tab === 'tasks' && <TasksPanel refreshKey={tick} now={now} schedulerAlive={scheduler.alive} />}
        <p className="text-xs text-muted-foreground">{t('Riwayat disimpan {n} hari.', { n: data.keep_days })}</p>
      </section>
    </div>
  );
}
