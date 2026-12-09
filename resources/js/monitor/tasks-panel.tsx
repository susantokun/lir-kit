import { BracesIcon, CalendarClockIcon, PauseIcon, PlayIcon, PowerIcon, TerminalIcon, TriangleAlertIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '../ui/alert';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { HelpTip } from '../ui/help-tip';
import { Skeleton } from '../ui/skeleton';
import { Spinner } from '../ui/spinner';
import { cn } from '@/lib/utils';
import { api, notify, t } from '../adapters';
import { EmptyState } from '../empty-state';
import { NoticeDialog, type NoticeTone } from '../shell/notice-dialog';
import { timeAgo } from '../time-ago';
import { countdown, describeCron, duration, type RunStatus } from './format';
import { StatusBadge } from './status';

type Task = {
  key: string;
  name: string;
  expression: string;
  timezone: string;
  background: boolean;
  without_overlapping: boolean;
  one_server: boolean;
  summary: string | null;
  detail: string | null;
  can_run: boolean;
  can_pause: boolean;
  paused: { by: string | null; at: string | null } | null;
  next_run_at: string | null;
  runs_24h: number;
  failed_24h: number;
  last: { status: RunStatus; started_at: string | null; duration_ms: number | null; exception: string | null } | null;
};

type Action = 'run' | 'pause' | 'resume';

const ACTIONS: Record<Action, { method: 'POST' | 'DELETE'; path: string; tone: NoticeTone; title: () => string; description: () => string; confirm: () => string }> = {
  run: {
    method: 'POST',
    path: 'run',
    tone: 'info',
    title: () => t('Jalankan tugas ini sekarang?'),
    description: () => t('Tugas langsung dikerjakan di server tanpa menunggu jadwalnya. Jadwal berikutnya tidak berubah.'),
    confirm: () => t('Ya, jalankan'),
  },
  pause: {
    method: 'POST',
    path: 'pause',
    tone: 'warning',
    title: () => t('Nonaktifkan jadwal ini?'),
    description: () => t('Tugas tidak lagi berjalan otomatis sampai diaktifkan kembali. Anda tetap bisa menjalankannya manual.'),
    confirm: () => t('Ya, nonaktifkan'),
  },
  resume: {
    method: 'DELETE',
    path: 'pause',
    tone: 'info',
    title: () => t('Aktifkan lagi jadwal ini?'),
    description: () => t('Tugas kembali berjalan otomatis mulai jadwal berikutnya. Jadwal yang terlewat tidak diulang.'),
    confirm: () => t('Ya, aktifkan'),
  },
};

/** Keterangan sepanjang ini dipotong di kartu; isi lengkapnya di balik tombol bantuan. */
const LONG_SUMMARY = 90;

/**
 * Tugas terjadwal aplikasi: untuk apa, kapan jalan (dalam kalimat), hitung mundur ke jalan berikutnya, dan hasil
 * terakhirnya. Tiap tugas bisa dijalankan sekarang atau dinonaktifkan, selalu setelah konfirmasi.
 */
export function TasksPanel({ refreshKey, now, schedulerAlive }: { refreshKey: number; now: number; schedulerAlive: boolean }) {
  const [tasks, setTasks] = useState<Task[] | null>(null);
  const [confirm, setConfirm] = useState<{ action: Action; task: Task } | null>(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [reload, setReload] = useState(0);

  const ask = (action: Action, task: Task) => {
    setConfirm({ action, task });
    setOpen(true);
  };

  const confirmed = async () => {
    if (!confirm) {
      return;
    }

    const { method, path } = ACTIONS[confirm.action];
    setBusy(true);

    try {
      const res = await api<{ message: string }>(`/monitor/tasks/${confirm.task.key}/${path}`, { method });
      notify(res.message);
    } catch (e) {
      notify((e as Error).message, true);
    } finally {
      setBusy(false);
      setOpen(false);
      setReload((n) => n + 1);
    }
  };

  useEffect(() => {
    api<{ data: Task[] }>('/monitor/tasks')
      .then((res) => setTasks(res.data))
      .catch(() => setTasks((current) => current ?? []));
  }, [refreshKey, reload]);

  if (tasks === null) {
    return (
      <div className="grid gap-3 @2xl:grid-cols-2">
        {Array.from({ length: 4 }, (_, i) => (
          <Skeleton key={i} className="h-36 rounded-xl" />
        ))}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      {!schedulerAlive && (
        <Alert>
          <TriangleAlertIcon />
          <AlertTitle>{t('Penjadwal tidak berjalan')}</AlertTitle>
          <AlertDescription>
            {t('Tugas di bawah tidak akan jalan. Di server, pasang cron "* * * * * php artisan schedule:run"; di komputer sendiri, jalankan "php artisan schedule:work".')}
          </AlertDescription>
        </Alert>
      )}
      {tasks.length === 0 ? (
        <EmptyState icon={CalendarClockIcon} title={t('Belum ada tugas terjadwal')} hint={t("Daftarkan di routes/console.php, mis. Schedule::command('laporan:kirim')->dailyAt('07:00').")} />
      ) : (
        <ul className="grid gap-3 @2xl:grid-cols-2">
          {tasks.map((task) => {
            const next = task.next_run_at ? new Date(task.next_run_at).getTime() : null;
            const previous = task.last?.started_at ? new Date(task.last.started_at).getTime() : null;
            const progress = next && previous && next > previous ? Math.min(100, Math.max(0, ((now - previous) / (next - previous)) * 100)) : null;
            const long = (task.summary?.length ?? 0) > LONG_SUMMARY;
            const Icon = task.name === 'Closure' ? BracesIcon : TerminalIcon;

            return (
              <li key={task.key} className={cn('flex flex-col gap-3 rounded-xl border bg-card p-4 transition-shadow hover:shadow-md', task.paused && 'border-dashed')}>
                <div className="flex items-start gap-3">
                  <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', task.paused ? 'bg-muted text-muted-foreground' : 'bg-primary/10 text-primary')}>
                    <Icon className="size-4" />
                  </span>
                  <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="truncate font-mono text-sm font-medium">{task.name}</span>
                    <span className="text-xs text-muted-foreground">
                      {describeCron(task.expression)} · <code className="rounded bg-muted px-1 py-0.5">{task.expression}</code>
                    </span>
                  </div>
                  {task.paused ? (
                    <Badge variant="secondary" className="shrink-0">
                      <PauseIcon data-icon="inline-start" />
                      {t('Nonaktif')}
                    </Badge>
                  ) : (
                    <div className="flex shrink-0 flex-col items-end">
                      <span className="text-[10px] tracking-wide text-muted-foreground uppercase">{t('Berikutnya')}</span>
                      <span className="text-lg leading-tight font-semibold tabular-nums">{countdown(task.next_run_at, now)}</span>
                    </div>
                  )}
                </div>
                <div className="flex items-start gap-1 text-sm">
                  <p className={cn('min-w-0 break-words', long && 'line-clamp-2', !task.summary && 'text-muted-foreground')}>{task.summary ?? t('Belum ada keterangan')}</p>
                  {(task.detail || long || !task.summary) && (
                    <HelpTip>
                      <span className="flex flex-col gap-1.5">
                        {long && <span>{task.summary}</span>}
                        {task.detail && <span>{task.detail}</span>}
                        {!task.summary && <span>{t('Isi keterangan tugas ini di config lir-kit.monitor.tasks, atau di deskripsi perintah artisan-nya.')}</span>}
                      </span>
                    </HelpTip>
                  )}
                </div>
                {progress !== null && (
                  <div className="h-1.5 overflow-hidden rounded-full bg-muted" title={t('Menuju jalan berikutnya')}>
                    <div className="h-full rounded-full bg-gradient-to-r from-primary/40 to-primary transition-[width] duration-1000 ease-linear" style={{ width: `${progress}%` }} />
                  </div>
                )}
                <div className="flex flex-wrap items-center gap-2 text-xs">
                  {task.last ? (
                    <>
                      <StatusBadge status={task.last.status} />
                      <span className="text-muted-foreground">
                        {timeAgo(task.last.started_at)} · {duration(task.last.duration_ms)}
                      </span>
                    </>
                  ) : (
                    <Badge variant="outline">{t('Belum pernah jalan')}</Badge>
                  )}
                  <span className={cn('ml-auto tabular-nums', task.failed_24h > 0 ? 'text-destructive' : 'text-muted-foreground')}>
                    {t('{runs} jalan, {failed} gagal (24 jam)', { runs: task.runs_24h, failed: task.failed_24h })}
                  </span>
                </div>
                {(task.background || task.without_overlapping || task.one_server) && (
                  <div className="flex flex-wrap gap-1.5">
                    {task.background && <Badge variant="secondary">{t('Latar belakang')}</Badge>}
                    {task.without_overlapping && <Badge variant="secondary">{t('Tanpa tumpang tindih')}</Badge>}
                    {task.one_server && <Badge variant="secondary">{t('Satu server')}</Badge>}
                  </div>
                )}
                {task.last?.status === 'failed' && task.last.exception && (
                  <p className="rounded-lg bg-destructive/5 p-2 font-mono text-xs break-words text-destructive">{task.last.exception}</p>
                )}
                {(task.can_run || task.can_pause) && (
                  <div className="mt-auto flex flex-wrap items-center gap-2 border-t pt-3">
                    {task.paused && (
                      <span className="text-xs text-muted-foreground">
                        {task.paused.by
                          ? t('Dinonaktifkan {name}, {time}', { name: task.paused.by, time: timeAgo(task.paused.at) })
                          : t('Dinonaktifkan {time}', { time: timeAgo(task.paused.at) })}
                      </span>
                    )}
                    <div className="ml-auto flex gap-2">
                      {task.can_pause && (
                        <Button type="button" variant="ghost" size="sm" disabled={busy} onClick={() => ask(task.paused ? 'resume' : 'pause', task)}>
                          {task.paused ? <PowerIcon data-icon="inline-start" /> : <PauseIcon data-icon="inline-start" />}
                          {task.paused ? t('Aktifkan') : t('Nonaktifkan')}
                        </Button>
                      )}
                      {task.can_run && (
                        <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => ask('run', task)}>
                          {busy && confirm?.action === 'run' && confirm.task.key === task.key ? <Spinner data-icon="inline-start" /> : <PlayIcon data-icon="inline-start" />}
                          {t('Jalankan')}
                        </Button>
                      )}
                    </div>
                  </div>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {confirm && (
        <NoticeDialog
          open={open}
          tone={ACTIONS[confirm.action].tone}
          title={ACTIONS[confirm.action].title()}
          description={ACTIONS[confirm.action].description()}
          confirmLabel={ACTIONS[confirm.action].confirm()}
          busy={busy}
          onConfirm={() => void confirmed()}
          onCancel={() => setOpen(false)}
          dismissible
        >
          <div className="flex flex-col gap-0.5 rounded-lg bg-muted/50 p-3 text-center text-sm">
            <span className="font-mono font-medium break-all">{confirm.task.name}</span>
            {confirm.task.summary && <span className="text-muted-foreground">{confirm.task.summary}</span>}
          </div>
        </NoticeDialog>
      )}
    </div>
  );
}
