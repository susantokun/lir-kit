import { ChevronDownIcon, PartyPopperIcon, RotateCcwIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { Skeleton } from '../ui/skeleton';
import { Spinner } from '../ui/spinner';
import { cn } from '@/lib/utils';
import { api, notify, t } from '../adapters';
import { EmptyState } from '../empty-state';
import { NoticeDialog } from '../shell/notice-dialog';
import { timeAgo } from '../time-ago';
import { splitName } from './format';

type Failed = {
  id: string;
  name: string;
  connection: string | null;
  queue: string | null;
  attempts: number | null;
  message: string;
  trace: string;
  failed_at: string | null;
};

type Confirm = { kind: 'forget'; item: Failed } | { kind: 'retry-all' } | { kind: 'flush' };

/**
 * Job gagal dari tabel failed_jobs Laravel: pesan galat, jejaknya, dan tombol ulangi atau hapus (satu atau semua).
 */
export function FailedPanel({ refreshKey, onChanged }: { refreshKey: number; onChanged: () => void }) {
  const [data, setData] = useState<{ total: number; items: Failed[] } | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [confirm, setConfirm] = useState<Confirm | null>(null);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    api<{ total: number; items: Failed[] }>('/monitor/failed')
      .then(setData)
      .catch(() => setData((current) => current ?? { total: 0, items: [] }));
  }, [refreshKey, reload]);

  const act = async (key: string, url: string, method: 'POST' | 'DELETE') => {
    setBusy(key);

    try {
      const res = await api<{ message: string }>(url, { method });
      notify(res.message);
      setReload((n) => n + 1);
      onChanged();
    } catch (e) {
      notify((e as Error).message, true);
    } finally {
      setBusy(null);
      setConfirm(null);
    }
  };

  const confirmed = () => {
    if (confirm?.kind === 'forget') {
      void act(`forget:${confirm.item.id}`, `/monitor/failed/${encodeURIComponent(confirm.item.id)}`, 'DELETE');
    } else if (confirm?.kind === 'retry-all') {
      void act('retry-all', '/monitor/failed/retry', 'POST');
    } else if (confirm?.kind === 'flush') {
      void act('flush', '/monitor/failed', 'DELETE');
    }
  };

  if (data === null) {
    return (
      <div className="flex flex-col gap-2">
        {Array.from({ length: 3 }, (_, i) => (
          <Skeleton key={i} className="h-20 rounded-xl" />
        ))}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      {data.items.length === 0 ? (
        <EmptyState icon={PartyPopperIcon} title={t('Tidak ada job gagal')} hint={t('Semua job berjalan mulus. Job yang gagal setelah semua percobaannya muncul di sini.')} />
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-2">
            <p className="text-sm text-muted-foreground">
              {data.total > data.items.length
                ? t('{shown} dari {total} job gagal terbaru', { shown: data.items.length, total: data.total })
                : t('{total} job gagal', { total: data.total })}
            </p>
            <div className="ml-auto flex gap-2">
              <Button type="button" variant="outline" size="sm" onClick={() => setConfirm({ kind: 'retry-all' })}>
                <RotateCcwIcon data-icon="inline-start" />
                {t('Ulangi semua')}
              </Button>
              <Button type="button" variant="destructive" size="sm" onClick={() => setConfirm({ kind: 'flush' })}>
                <Trash2Icon data-icon="inline-start" />
                {t('Hapus semua')}
              </Button>
            </div>
          </div>
          <ul className="flex flex-col gap-2">
            {data.items.map((item) => {
              const { base, space } = splitName(item.name);
              const expanded = open === item.id;

              return (
                <li key={item.id} className="overflow-hidden rounded-xl border border-l-4 border-l-destructive bg-card motion-safe:animate-in motion-safe:fade-in">
                  <div className="flex flex-col gap-3 p-4 @lg:flex-row @lg:items-start">
                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{base}</span>
                        {item.queue && <Badge variant="secondary">{item.queue}</Badge>}
                        {item.attempts !== null && <Badge variant="outline">{t('{n} percobaan', { n: item.attempts })}</Badge>}
                        <span className="text-xs text-muted-foreground">{timeAgo(item.failed_at)}</span>
                      </div>
                      {space && <span className="truncate text-xs text-muted-foreground">{space}</span>}
                      <p className="text-sm break-words text-destructive">{item.message}</p>
                    </div>
                    <div className="flex shrink-0 gap-2">
                      <Button type="button" variant="ghost" size="sm" onClick={() => setOpen(expanded ? null : item.id)} aria-expanded={expanded}>
                        <ChevronDownIcon data-icon="inline-start" className={cn('transition-transform', expanded && 'rotate-180')} />
                        {t('Jejak')}
                      </Button>
                      <Button type="button" variant="outline" size="sm" disabled={busy !== null} onClick={() => void act(`retry:${item.id}`, `/monitor/failed/${encodeURIComponent(item.id)}/retry`, 'POST')}>
                        {busy === `retry:${item.id}` ? <Spinner data-icon="inline-start" /> : <RotateCcwIcon data-icon="inline-start" />}
                        {t('Ulangi')}
                      </Button>
                      <Button type="button" variant="ghost" size="icon-sm" disabled={busy !== null} onClick={() => setConfirm({ kind: 'forget', item })} aria-label={t('Hapus')}>
                        <Trash2Icon />
                      </Button>
                    </div>
                  </div>
                  {expanded && (
                    <pre className="max-h-72 overflow-auto border-t bg-muted/40 p-4 font-mono text-xs whitespace-pre-wrap motion-safe:animate-in motion-safe:fade-in">{item.trace}</pre>
                  )}
                </li>
              );
            })}
          </ul>
        </>
      )}
      <NoticeDialog
        open={confirm !== null}
        tone={confirm?.kind === 'retry-all' ? 'warning' : 'danger'}
        title={confirm?.kind === 'retry-all' ? t('Ulangi semua job gagal?') : confirm?.kind === 'flush' ? t('Hapus semua job gagal?') : t('Hapus job gagal ini?')}
        description={
          confirm?.kind === 'retry-all'
            ? t('Semua job gagal dimasukkan lagi ke antrean dan dijalankan worker.')
            : t('Job yang dihapus tidak bisa diulangi lagi.')
        }
        confirmLabel={confirm?.kind === 'retry-all' ? t('Ya, ulangi') : t('Ya, hapus')}
        busy={busy !== null}
        onConfirm={confirmed}
        onCancel={() => setConfirm(null)}
        dismissible
      />
    </div>
  );
}
