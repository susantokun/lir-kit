import { ChevronLeftIcon, ChevronRightIcon, HistoryIcon, SearchIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { api, notify, t } from '../adapters';
import { formatDate } from '../dates';
import { EmptyState } from '../empty-state';
import { TONES } from '../tones';
import { RenewalProof } from './renewal-proof';
import { type Renewal, errorText, termLabel } from './shared';

const TONE = { pending: 'warning', approved: 'success', rejected: 'danger' } as const;

const label = (status: Renewal['status']) =>
  ({ pending: t('Menunggu'), approved: t('Disetujui'), rejected: t('Ditolak') })[status];

type Result = { data: Renewal[]; meta: { total: number; page: number; last_page: number } };

const FILTERS = ['', 'pending', 'approved', 'rejected'] as const;

/**
 * The requests to extend one company's subscription: a table with a search (in the notes), a status filter and
 * pages, all done by the server. `url` is the history route; change `version` to ask again after something changed.
 */
export function RenewalHistory({ url, version }: { url: string; version?: string }) {
  const [result, setResult] = useState<Result | null>(null);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<(typeof FILTERS)[number]>('');
  const [page, setPage] = useState(1);

  useEffect(() => {
    let current = true;
    // A short wait, so typing does not ask for every letter.
    const timer = window.setTimeout(() => {
      const query = new URLSearchParams({ page: String(page) });

      if (search.trim()) query.set('search', search.trim());
      if (status) query.set('status', status);

      api<Result>(`${url}?${query}`)
        .then((answer) => current && setResult(answer))
        .catch((e) => current && notify(errorText(e), true));
    }, 250);

    return () => {
      current = false;
      window.clearTimeout(timer);
    };
  }, [url, version, search, status, page]);

  if (result === null) {
    return <Skeleton className="m-3 h-24" />;
  }

  const filtered = search.trim() !== '' || status !== '';

  if (result.meta.total === 0 && !filtered) {
    return <EmptyState icon={HistoryIcon} title={t('Belum ada pengajuan.')} />;
  }

  return (
    <div className="flex flex-col">
      <div className="flex flex-wrap items-center gap-2 border-b p-3">
        <div className="relative min-w-48 flex-1 sm:max-w-xs">
          <SearchIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            type="search"
            aria-label={t('Cari catatan atau alasan')}
            placeholder={t('Cari catatan atau alasan…')}
            className="pl-9"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
        </div>
        <div className="flex flex-wrap gap-1">
          {FILTERS.map((option) => (
            <Button
              key={option}
              type="button"
              variant={status === option ? 'default' : 'outline'}
              aria-pressed={status === option}
              onClick={() => {
                setStatus(option);
                setPage(1);
              }}
            >
              {option === '' ? t('Semua') : label(option)}
            </Button>
          ))}
        </div>
      </div>
      <Table>
      <TableHeader className="bg-muted/50">
        <TableRow>
          <TableHead className="pl-4">{t('Diajukan')}</TableHead>
          <TableHead>{t('Lama')}</TableHead>
          <TableHead className="hidden md:table-cell">{t('Catatan')}</TableHead>
          <TableHead>{t('Bukti bayar')}</TableHead>
          <TableHead>{t('Status')}</TableHead>
          <TableHead className="hidden lg:table-cell">{t('Diputuskan')}</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {result.data.length === 0 && (
          <TableRow>
            <TableCell colSpan={6} className="py-8 text-center text-muted-foreground">
              {t('Tidak ada pengajuan yang cocok.')}
            </TableCell>
          </TableRow>
        )}
        {result.data.map((renewal) => (
          <TableRow key={renewal.id}>
            <TableCell className="py-3 pl-4">{formatDate(renewal.requested_at, 'short')}</TableCell>
            <TableCell>{termLabel(renewal.months)}</TableCell>
            <TableCell className="hidden max-w-80 whitespace-normal md:table-cell">{renewal.note ?? '—'}</TableCell>
            <TableCell>
              {renewal.proof ? <RenewalProof proof={renewal.proof} /> : <span className="text-muted-foreground">—</span>}
            </TableCell>
            <TableCell>
              <Badge variant="outline" className={TONES[TONE[renewal.status]]}>
                <span className="size-1.5 rounded-full bg-current" />
                {label(renewal.status)}
              </Badge>
              {renewal.decision_note && (
                <span className="mt-1 block max-w-64 text-xs whitespace-normal text-muted-foreground">
                  {renewal.status === 'rejected' ? t('Alasan: {alasan}', { alasan: renewal.decision_note }) : renewal.decision_note}
                </span>
              )}
            </TableCell>
            <TableCell className="hidden lg:table-cell">
              {renewal.decided_at ? formatDate(renewal.decided_at, 'short') : '—'}
            </TableCell>
          </TableRow>
        ))}
      </TableBody>
      </Table>
      <div className="flex flex-wrap items-center gap-2 border-t px-4 py-2.5 text-sm text-muted-foreground">
        <span className="flex-1">
          {t('{total} pengajuan · halaman {page} dari {last}', {
            total: result.meta.total,
            page: result.meta.page,
            last: result.meta.last_page,
          })}
        </span>
        <Button variant="outline" size="sm" disabled={result.meta.page <= 1} onClick={() => setPage(result.meta.page - 1)}>
          <ChevronLeftIcon data-icon="inline-start" />
          {t('Sebelumnya')}
        </Button>
        <Button
          variant="outline"
          size="sm"
          disabled={result.meta.page >= result.meta.last_page}
          onClick={() => setPage(result.meta.page + 1)}
        >
          {t('Berikutnya')}
          <ChevronRightIcon data-icon="inline-end" />
        </Button>
      </div>
    </div>
  );
}
