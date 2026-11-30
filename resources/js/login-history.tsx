import {
  ChevronLeftIcon,
  ChevronRightIcon,
  HistoryIcon,
  MonitorSmartphoneIcon,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { ApiError, api, notify, t } from './adapters';
import { CollapsibleCard } from './collapsible-card';
import { pageLocale, timeAgo } from './time-ago';

export type LoginEntry = {
  id: string;
  event: string;
  identifier: string | null;
  ip: string | null;
  device: string | null;
  location: string | null;
  user_agent: string | null;
  detail: string | null;
  waktu: string | null;
};
export type ActiveSession = {
  ip: string | null;
  device: string;
  location: string | null;
  last_activity: string | null;
  current?: boolean;
};
export type LoginOverview = { sessions: ActiveSession[]; data: LoginEntry[] };

const PER_PAGE = 10;
/** The server sends at most this many rows. */
const LIMIT = 100;

const EVENTS: Record<string, { label: () => string; style: string }> = {
  berhasil: {
    label: () => t('Masuk'),
    style: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
  },
  gagal: {
    label: () => t('Gagal masuk'),
    style: 'border-destructive/30 bg-destructive/10 text-destructive',
  },
  keluar: { label: () => t('Keluar'), style: '' },
  diakhiri: {
    label: () => t('Sesi diakhiri'),
    style: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400',
  },
};

/** Where a person is signed in now, and their sign-ins, ten per page. */
export function LoginHistory({ sessions, data }: LoginOverview) {
  const [page, setPage] = useState(1);
  const pages = Math.max(1, Math.ceil(data.length / PER_PAGE));
  const current = Math.min(page, pages);
  const rows = data.slice((current - 1) * PER_PAGE, current * PER_PAGE);

  return (
    <div className="flex flex-col gap-5">
      <div>
        <h3 className="mb-2 text-sm font-medium">{t('Sesi aktif')}</h3>
        {sessions.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {t('Tidak sedang masuk di perangkat mana pun.')}
          </p>
        ) : (
          <ul className="flex flex-col gap-2">
            {sessions.map((s, i) => (
              <li key={i} className="flex items-center gap-3 rounded-lg border p-3 text-sm">
                <MonitorSmartphoneIcon className="size-5 shrink-0 text-muted-foreground" />
                <div className="flex min-w-0 flex-1 flex-col">
                  <span className="flex flex-wrap items-center gap-2 font-medium">
                    {s.device}
                    {s.current && <Badge variant="secondary">{t('Perangkat ini')}</Badge>}
                  </span>
                  <span className="text-xs text-muted-foreground">
                    {s.location ? `${s.location} · ` : ''}IP {s.ip ?? '—'} ·{' '}
                    {t('aktif {kapan}', { kapan: timeAgo(s.last_activity) })}
                  </span>
                </div>
              </li>
            ))}
          </ul>
        )}
      </div>

      <div>
        <h3 className="mb-2 text-sm font-medium">{t('Riwayat login')}</h3>
        {data.length === 0 ? (
          <p className="text-sm text-muted-foreground">{t('Belum ada riwayat login.')}</p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('Waktu')}</TableHead>
                <TableHead>{t('Kejadian')}</TableHead>
                <TableHead>{t('Perangkat')}</TableHead>
                <TableHead>{t('Lokasi')}</TableHead>
                <TableHead>{t('Alamat IP')}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((r) => (
                <TableRow key={r.id}>
                  <TableCell className="whitespace-nowrap text-muted-foreground">
                    {r.waktu ? new Date(r.waktu).toLocaleString(pageLocale()) : '—'}
                  </TableCell>
                  <TableCell>
                    <div className="flex flex-col gap-1">
                      <Badge variant="outline" className={`w-fit ${EVENTS[r.event]?.style ?? ''}`}>
                        {EVENTS[r.event]?.label() ?? r.event}
                      </Badge>
                      {r.detail && (
                        <span className="text-xs whitespace-normal text-muted-foreground">
                          {r.detail}
                        </span>
                      )}
                    </div>
                  </TableCell>
                  <TableCell title={r.user_agent ?? undefined}>{r.device ?? '—'}</TableCell>
                  <TableCell>{r.location ?? '—'}</TableCell>
                  <TableCell className="text-muted-foreground">{r.ip ?? '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        {data.length > PER_PAGE && (
          <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
            <span className="text-muted-foreground">
              {t('Menampilkan {dari}-{sampai} dari {total}', {
                dari: (current - 1) * PER_PAGE + 1,
                sampai: (current - 1) * PER_PAGE + rows.length,
                total: data.length,
              })}
            </span>
            <div className="flex items-center gap-2">
              <Button
                variant="outline"
                size="sm"
                disabled={current <= 1}
                onClick={() => setPage(current - 1)}
              >
                <ChevronLeftIcon data-icon="inline-start" />
                {t('Sebelumnya')}
              </Button>
              <span className="tabular-nums">
                {current} / {pages}
              </span>
              <Button
                variant="outline"
                size="sm"
                disabled={current >= pages}
                onClick={() => setPage(current + 1)}
              >
                {t('Berikutnya')}
                <ChevronRightIcon data-icon="inline-end" />
              </Button>
            </div>
          </div>
        )}
        {data.length >= LIMIT && (
          <p className="mt-2 text-xs text-muted-foreground">
            {t('Menampilkan {jumlah} catatan terakhir.', { jumlah: LIMIT })}
          </p>
        )}
      </div>
    </div>
  );
}

/**
 * The signed-in person's own sessions and sign-in history, in a card that starts closed. For the Keamanan page.
 * Renders nothing when that part of the kit is off.
 */
export function OwnLoginHistory() {
  const [data, setData] = useState<LoginOverview | null>(null);
  const [missing, setMissing] = useState(false);

  useEffect(() => {
    api<LoginOverview>('/login-history')
      .then(setData)
      .catch((e: ApiError) => {
        if (e.status === 404) {
          setMissing(true);
        } else {
          notify(e.message, true);
          setData({ sessions: [], data: [] });
        }
      });
  }, []);

  if (missing) {
    return null;
  }

  return (
    <CollapsibleCard
      title={t('Sesi & riwayat login')}
      description={t(
        'Di mana akun Anda sedang masuk dan percobaan login terakhir. Segera ganti kata sandi bila ada yang tidak Anda kenali.',
      )}
      icon={<HistoryIcon className="size-4" />}
    >
      {data === null ? <Skeleton className="h-40 w-full" /> : <LoginHistory {...data} />}
    </CollapsibleCard>
  );
}
