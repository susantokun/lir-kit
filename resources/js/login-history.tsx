import {
  ChevronLeftIcon,
  ChevronRightIcon,
  CircleXIcon,
  HistoryIcon,
  LogInIcon,
  LogOutIcon,
  MonitorIcon,
  MonitorOffIcon,
  MonitorSmartphoneIcon,
  ShieldAlertIcon,
  SmartphoneIcon,
  TabletIcon,
  UnplugIcon,
  type LucideIcon,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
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
import { cn } from '@/lib/utils';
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

const GOOD = 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
const BAD = 'bg-destructive/10 text-destructive';
const WARN = 'bg-amber-500/10 text-amber-700 dark:text-amber-400';
const PLAIN = 'bg-muted text-muted-foreground';

const EVENTS: Record<string, { label: () => string; icon: LucideIcon; style: string }> = {
  berhasil: { label: () => t('Masuk'), icon: LogInIcon, style: GOOD },
  gagal: { label: () => t('Gagal masuk'), icon: CircleXIcon, style: BAD },
  keluar: { label: () => t('Keluar'), icon: LogOutIcon, style: PLAIN },
  diakhiri: { label: () => t('Sesi diakhiri'), icon: UnplugIcon, style: WARN },
};

/** The server describes a device as "Chrome 158 · Android 14 · Ponsel", in the reader's language. */
function deviceIcon(device: string | null): LucideIcon {
  if (/tablet/i.test(device ?? '')) {
    return TabletIcon;
  }

  return /ponsel|phone/i.test(device ?? '') ? SmartphoneIcon : MonitorIcon;
}

function IconTile({ icon: Icon, style = PLAIN }: { icon: LucideIcon; style?: string }) {
  return (
    <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', style)}>
      <Icon className="size-4" />
    </span>
  );
}

function Stat({
  icon,
  style,
  label,
  value,
}: {
  icon: LucideIcon;
  style: string;
  label: string;
  value: ReactNode;
}) {
  return (
    <div className="flex items-center gap-3 rounded-xl border p-3">
      <IconTile icon={icon} style={style} />
      <div className="flex min-w-0 flex-col">
        <span className="text-xs text-muted-foreground">{label}</span>
        <span className="truncate text-sm font-semibold tabular-nums">{value}</span>
      </div>
    </div>
  );
}

function Nothing({
  icon: Icon,
  title,
  hint,
}: {
  icon: LucideIcon;
  title: string;
  hint: string;
}) {
  return (
    <div className="flex flex-col items-center gap-1 rounded-xl border border-dashed bg-muted/30 px-4 py-8 text-center">
      <span className="mb-1 flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
        <Icon className="size-5" />
      </span>
      <p className="text-sm font-medium">{title}</p>
      <p className="max-w-sm text-xs text-muted-foreground">{hint}</p>
    </div>
  );
}

function Heading({ title, count }: { title: string; count: number }) {
  return (
    <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
      {title}
      {count > 0 && (
        <Badge variant="secondary" className="tabular-nums">
          {count}
        </Badge>
      )}
    </h3>
  );
}

/** Where a person is signed in now, and their sign-ins, ten per page. */
export function LoginHistory({ sessions, data }: LoginOverview) {
  const [page, setPage] = useState(1);
  const pages = Math.max(1, Math.ceil(data.length / PER_PAGE));
  const current = Math.min(page, pages);
  const rows = data.slice((current - 1) * PER_PAGE, current * PER_PAGE);
  const lastSignIn = data.find((r) => r.event === 'berhasil');
  const failed = data.filter((r) => r.event === 'gagal').length;

  return (
    <div className="flex flex-col gap-6">
      <div className="grid gap-3 sm:grid-cols-3">
        <Stat
          icon={LogInIcon}
          style={GOOD}
          label={t('Terakhir masuk')}
          value={lastSignIn ? timeAgo(lastSignIn.waktu) : t('Belum pernah')}
        />
        <Stat
          icon={MonitorSmartphoneIcon}
          style="bg-primary/10 text-primary"
          label={t('Perangkat aktif')}
          value={sessions.length}
        />
        <Stat
          icon={ShieldAlertIcon}
          style={failed > 0 ? BAD : PLAIN}
          label={t('Gagal masuk')}
          value={failed}
        />
      </div>

      <section>
        <Heading title={t('Sesi aktif')} count={sessions.length} />
        {sessions.length === 0 ? (
          <Nothing
            icon={MonitorOffIcon}
            title={t('Tidak sedang masuk di perangkat mana pun.')}
            hint={t('Perangkat muncul di sini selama akun ini masih masuk.')}
          />
        ) : (
          <ul className="grid gap-2 sm:grid-cols-[repeat(auto-fit,minmax(18rem,1fr))]">
            {sessions.map((s, i) => (
              <li
                key={i}
                className={cn(
                  'flex items-center gap-3 rounded-xl border p-3 text-sm',
                  s.current && 'border-emerald-500/40 bg-emerald-500/5',
                )}
              >
                <IconTile icon={deviceIcon(s.device)} />
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                  <span className="flex flex-wrap items-center gap-2 font-medium">
                    {s.device}
                    {s.current && <Badge variant="secondary">{t('Perangkat ini')}</Badge>}
                  </span>
                  <span className="flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground">
                    <span className="size-1.5 rounded-full bg-emerald-500" />
                    {t('aktif {kapan}', { kapan: timeAgo(s.last_activity) })}
                    <span>·</span>
                    {s.location ? `${s.location} · ` : ''}IP {s.ip ?? '—'}
                  </span>
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section>
        <Heading title={t('Riwayat login')} count={data.length} />
        {data.length === 0 ? (
          <Nothing
            icon={HistoryIcon}
            title={t('Belum ada riwayat login.')}
            hint={t('Login, percobaan yang gagal, dan keluar akan tercatat di sini mulai sekarang.')}
          />
        ) : (
          <div className="overflow-hidden rounded-xl border">
            <Table>
              <TableHeader className="bg-muted/50">
                <TableRow>
                  <TableHead className="pl-3">{t('Waktu')}</TableHead>
                  <TableHead>{t('Kejadian')}</TableHead>
                  <TableHead>{t('Perangkat')}</TableHead>
                  <TableHead>{t('Lokasi')}</TableHead>
                  <TableHead className="pr-3">{t('Alamat IP')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((r) => {
                  const event = EVENTS[r.event];
                  const EventIcon = event?.icon ?? HistoryIcon;
                  const DeviceIcon = deviceIcon(r.device);

                  return (
                    <TableRow key={r.id}>
                      <TableCell className="pl-3 whitespace-nowrap">
                        <div className="flex flex-col">
                          <span className="font-medium">{timeAgo(r.waktu)}</span>
                          <span className="text-xs text-muted-foreground tabular-nums">
                            {r.waktu
                              ? new Date(r.waktu).toLocaleString(pageLocale(), {
                                  dateStyle: 'medium',
                                  timeStyle: 'short',
                                })
                              : '—'}
                          </span>
                        </div>
                      </TableCell>
                      <TableCell>
                        <div className="flex flex-col gap-1">
                          <Badge variant="outline" className={cn('w-fit border-transparent', event?.style)}>
                            <EventIcon data-icon="inline-start" />
                            {event?.label() ?? r.event}
                          </Badge>
                          {r.detail && (
                            <span className="max-w-64 text-xs whitespace-normal text-muted-foreground">
                              {r.detail}
                            </span>
                          )}
                        </div>
                      </TableCell>
                      <TableCell title={r.user_agent ?? undefined}>
                        <span className="flex items-center gap-2">
                          <DeviceIcon className="size-4 shrink-0 text-muted-foreground" />
                          {r.device ?? '—'}
                        </span>
                      </TableCell>
                      <TableCell>{r.location ?? '—'}</TableCell>
                      <TableCell className="pr-3 font-mono text-xs text-muted-foreground">
                        {r.ip ?? '—'}
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
          </div>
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
      </section>
    </div>
  );
}

/** The shape of LoginHistory while it loads. */
export function LoginHistorySkeleton() {
  return (
    <div className="flex flex-col gap-6">
      <div className="grid gap-3 sm:grid-cols-3">
        <Skeleton className="h-16 rounded-xl" />
        <Skeleton className="h-16 rounded-xl" />
        <Skeleton className="h-16 rounded-xl" />
      </div>
      <Skeleton className="h-40 rounded-xl" />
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
      {data === null ? <LoginHistorySkeleton /> : <LoginHistory {...data} />}
    </CollapsibleCard>
  );
}
