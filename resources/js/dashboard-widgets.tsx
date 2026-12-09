import { HistoryIcon, UserCheckIcon, UserXIcon, UsersIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from './ui/card';
import { Skeleton } from './ui/skeleton';
import { api, t } from './adapters';
import { actionLabel } from './access/audit-labels';
import { SummaryCard } from './summary-card';
import { timeAgo } from './time-ago';

type Stats = { total: number; active: number | null; inactive: number | null };
type Entry = { id: string; waktu: string; aktor: { nama: string } | null; aksi: string; hasil: string };

/**
 * Baris kartu jumlah pengguna (semua, aktif, nonaktif) dari data nyata (/lir-kit/users). Hilang sendiri bagi yang tidak
 * boleh melihat pengguna, atau bila bagian pengguna dimatikan.
 */
export function UsersSummary() {
  const [stats, setStats] = useState<Stats | null | false>(null);

  useEffect(() => {
    api<{ stats: Stats }>('/users')
      .then((r) => setStats(r.stats))
      .catch(() => setStats(false));
  }, []);

  if (stats === false) {
    return null;
  }

  if (stats === null) {
    return (
      <div className="grid gap-4 sm:grid-cols-3">
        {[0, 1, 2].map((i) => (
          <Skeleton key={i} className="h-24" />
        ))}
      </div>
    );
  }

  return (
    <section aria-label={t('Pengguna')} className="grid gap-4 sm:grid-cols-3">
      <SummaryCard icon={UsersIcon} label={t('Pengguna')} to={stats.total} hint={t('Semua akun terdaftar')} />
      {stats.active !== null && <SummaryCard icon={UserCheckIcon} label={t('Aktif')} to={stats.active} color="green" hint={t('Bisa masuk')} />}
      {stats.inactive !== null && <SummaryCard icon={UserXIcon} label={t('Nonaktif')} to={stats.inactive} color="amber" hint={t('Tidak bisa masuk')} />}
    </section>
  );
}

/**
 * Aktivitas terbaru dari log audit nyata (/lir-kit/audit-log): siapa mengubah apa dan kapan. Hilang sendiri bagi yang
 * tidak boleh melihat log audit.
 */
export function RecentActivityWidget({ limit = 8 }: { limit?: number }) {
  const [entries, setEntries] = useState<Entry[] | null | false>(null);

  useEffect(() => {
    api<{ data: Entry[] }>(`/audit-log?per_page=${Math.max(5, limit)}`)
      .then((r) => setEntries(r.data.slice(0, limit)))
      .catch(() => setEntries(false));
  }, [limit]);

  if (entries === false) {
    return null;
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <HistoryIcon className="size-4" />
          {t('Aktivitas terbaru')}
        </CardTitle>
        <CardDescription>{t('Dari log audit aplikasi ini.')}</CardDescription>
      </CardHeader>
      <CardContent>
        {entries === null ? (
          <Skeleton className="h-40 w-full" />
        ) : entries.length === 0 ? (
          <p className="text-sm text-muted-foreground">{t('Belum ada aktivitas tercatat.')}</p>
        ) : (
          <ul className="flex flex-col divide-y">
            {entries.map((entry, i) => (
              <li
                key={entry.id}
                className="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0 motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-left-2 motion-safe:fill-mode-backwards"
                style={{ animationDelay: `${i * 50}ms` }}
              >
                <div className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate text-sm font-medium">{actionLabel(entry.aksi)}</span>
                  <span className="truncate text-xs text-muted-foreground">{entry.aktor?.nama ?? t('Sistem')}</span>
                </div>
                <span className="shrink-0 text-xs text-muted-foreground">{timeAgo(entry.waktu)}</span>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
