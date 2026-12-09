import { HistoryIcon, SearchIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Alert, AlertDescription } from '../ui/alert';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { InputGroup, InputGroupAddon, InputGroupInput } from '../ui/input-group';
import { Skeleton } from '../ui/skeleton';
import { cn } from '@/lib/utils';
import { api, t } from '../adapters';
import { EmptyState } from '../empty-state';
import { SearchSelect } from '../search-select';
import { timeAgo } from '../time-ago';
import { duration, splitName, type RunStatus } from './format';
import { StatusIcon, statusLabel } from './status';

export type Run = {
  id: number;
  kind: 'job' | 'task';
  name: string;
  connection: string | null;
  queue: string | null;
  status: RunStatus;
  attempt: number;
  exception: string | null;
  started_at: string;
  finished_at: string | null;
  duration_ms: number | null;
};

const FILTERS: (RunStatus | '')[] = ['', 'running', 'done', 'failed', 'released', 'skipped'];

/**
 * Riwayat job dan tugas terjadwal, terbaru di atas. Baris baru muncul dengan animasi saat halaman diperbarui;
 * klik baris yang gagal untuk melihat galatnya.
 */
export function RunsPanel({ refreshKey, recording, now }: { refreshKey: number; recording: boolean; now: number }) {
  const [kind, setKind] = useState<'job' | 'task'>('job');
  const [status, setStatus] = useState<RunStatus | ''>('');
  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');
  const [runs, setRuns] = useState<Run[] | null>(null);
  const [more, setMore] = useState(false);
  const [open, setOpen] = useState<number | null>(null);
  const seen = useRef<Set<number>>(new Set());
  const [fresh, setFresh] = useState<Set<number>>(new Set());

  useEffect(() => {
    const timer = setTimeout(() => setQuery(search.trim()), 300);

    return () => clearTimeout(timer);
  }, [search]);

  const params = (before?: number) =>
    new URLSearchParams(Object.entries({ kind, status, search: query, before: before ? String(before) : '' }).filter(([, v]) => v !== '')).toString();

  // Filter baru memulai daftar dari awal, tanpa animasi "baris baru".
  useEffect(() => {
    seen.current = new Set();
    setRuns(null);
    setMore(false);
  }, [kind, status, query]);

  useEffect(() => {
    // Selama halaman berikutnya terbuka, daftar tidak diganti dari atas.
    if (more) {
      return;
    }

    api<{ data: Run[] }>(`/monitor/runs?${params()}`)
      .then((res) => {
        const known = seen.current;
        const added = known.size === 0 ? new Set<number>() : new Set(res.data.filter((r) => !known.has(r.id)).map((r) => r.id));
        res.data.forEach((r) => known.add(r.id));
        setFresh(added);
        setRuns(res.data);
      })
      .catch(() => setRuns((current) => current ?? []));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [kind, status, query, refreshKey, more]);

  const loadMore = () => {
    const last = runs?.[runs.length - 1];

    if (!last) {
      return;
    }

    setMore(true);
    api<{ data: Run[] }>(`/monitor/runs?${params(last.id)}`).then((res) => setRuns((current) => [...(current ?? []), ...res.data]));
  };

  const longest = Math.max(1, ...(runs ?? []).map((r) => r.duration_ms ?? 0));

  return (
    <div className="flex flex-col gap-4">
      {!recording && (
        <Alert>
          <AlertDescription>{t('Pencatatan riwayat dimatikan (LIR_MONITOR_RECORD=false): job baru tidak tercatat di sini.')}</AlertDescription>
        </Alert>
      )}
      <div className="flex flex-col gap-3 @lg:flex-row @lg:items-center">
        <div className="flex flex-wrap gap-1.5">
          {FILTERS.map((value) => (
            <Button key={value || 'all'} type="button" size="sm" variant={status === value ? 'default' : 'outline'} className="rounded-full" onClick={() => setStatus(value)}>
              {value === '' ? t('Semua') : statusLabel(value)}
            </Button>
          ))}
        </div>
        <div className="flex gap-2 @lg:ml-auto">
          <SearchSelect
            className="w-44 shrink-0"
            value={kind}
            onChange={(value) => setKind(value as 'job' | 'task')}
            ariaLabel={t('Jenis')}
            options={[
              { value: 'job', label: t('Job antrean') },
              { value: 'task', label: t('Tugas terjadwal') },
            ]}
          />
          <InputGroup className="w-full @lg:w-56">
            <InputGroupAddon>
              <SearchIcon />
            </InputGroupAddon>
            <InputGroupInput value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari nama...')} />
          </InputGroup>
        </div>
      </div>

      {runs === null ? (
        <div className="flex flex-col gap-2">
          {Array.from({ length: 5 }, (_, i) => (
            <Skeleton key={i} className="h-14 rounded-xl" />
          ))}
        </div>
      ) : runs.length === 0 ? (
        <EmptyState
          icon={HistoryIcon}
          title={t('Belum ada yang tercatat')}
          hint={kind === 'job' ? t('Job yang dijalankan worker muncul di sini secara langsung.') : t('Tugas terjadwal muncul di sini setiap kali penjadwal menjalankannya.')}
        />
      ) : (
        <ul className="flex flex-col divide-y overflow-hidden rounded-xl border bg-card">
          {runs.map((run) => {
            const { base, space } = splitName(run.name);
            const elapsed = run.status === 'running' ? now - new Date(run.started_at).getTime() : run.duration_ms;

            return (
              <li key={run.id} className={cn(fresh.has(run.id) && 'bg-primary/5 motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-top-2 motion-safe:duration-500')}>
                <button
                  type="button"
                  disabled={!run.exception}
                  onClick={() => setOpen(open === run.id ? null : run.id)}
                  className="grid w-full grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 px-4 py-3 text-left transition-colors enabled:hover:bg-muted/40 disabled:cursor-default"
                >
                  <StatusIcon status={run.status} />
                  <span className="flex min-w-0 flex-col gap-0.5">
                    <span className="flex min-w-0 items-center gap-2">
                      <span className="truncate font-medium">{base}</span>
                      {run.attempt > 1 && <Badge variant="outline">{t('percobaan {n}', { n: run.attempt })}</Badge>}
                      {run.queue && <Badge variant="secondary" className="hidden @md:inline-flex">{run.queue}</Badge>}
                    </span>
                    <span className="truncate text-xs text-muted-foreground">
                      {space || run.connection || t('Tugas terjadwal')} · {timeAgo(run.started_at)}
                    </span>
                  </span>
                  <span className="flex w-24 flex-col items-end gap-1 @md:w-36">
                    <span className="text-sm font-medium tabular-nums">{duration(elapsed)}</span>
                    <span className="h-1 w-full overflow-hidden rounded-full bg-muted">
                      <span
                        className={cn('block h-full rounded-full transition-all duration-700', run.status === 'failed' ? 'bg-destructive' : run.status === 'running' ? 'bg-primary motion-safe:animate-pulse' : 'bg-emerald-500')}
                        style={{ width: `${Math.max(4, Math.min(100, ((elapsed ?? 0) / longest) * 100))}%` }}
                      />
                    </span>
                  </span>
                </button>
                {open === run.id && run.exception && (
                  <pre className="mx-4 mb-3 overflow-x-auto rounded-lg bg-destructive/5 p-3 font-mono text-xs whitespace-pre-wrap text-destructive motion-safe:animate-in motion-safe:fade-in">
                    {run.exception}
                  </pre>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {runs !== null && runs.length >= 40 && (
        <Button type="button" variant="outline" className="self-center" onClick={loadMore}>
          {t('Muat lebih banyak')}
        </Button>
      )}
    </div>
  );
}
