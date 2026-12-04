import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { api, notify, t } from '../adapters';
import { TONES } from '../tones';
import { type Renewal, type SubscriptionStatus, errorText, termLabel } from './shared';

type Page = {
  company: string;
  package: string | null;
  expires_at: string | null;
  max_users: number | null;
  status: SubscriptionStatus;
  days_left: number | null;
  grace_days: number;
  terms: number[];
  max_months: number;
  renewals: Renewal[];
};

function StatusBadge({ page }: { page: Page }) {
  if (page.expires_at === null) {
    return <Badge>{t('Tanpa batas waktu')}</Badge>;
  }

  return (
    <Badge variant="outline" className={page.status === 'valid' ? TONES.success : TONES.warning}>
      {page.status === 'valid' ? t('Aktif') : page.status === 'grace' ? t('Masa tenggang') : t('Berakhir')}
    </Badge>
  );
}

const renewalLabel = (status: Renewal['status']) =>
  ({ pending: t('Menunggu'), approved: t('Disetujui'), rejected: t('Ditolak') })[status];

/** The Langganan page of the current company: what it has, asking for an extension, and earlier requests. */
export function SubscriptionPanel() {
  const [page, setPage] = useState<Page | null>(null);
  const [months, setMonths] = useState(12);
  const [years, setYears] = useState('');
  const [note, setNote] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      setPage(await api<Page>('/subscription'));
    } catch (e) {
      setError(errorText(e));
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  if (!page) {
    return error ? <p className="text-sm text-muted-foreground">{error}</p> : <Skeleton className="h-48 w-full" />;
  }

  const maxYears = Math.floor(page.max_months / 12);
  const chosen = years === '' ? months : Number(years) * 12;
  const unlimited = page.expires_at === null;
  const waiting = page.renewals.some((r) => r.status === 'pending');
  const closed = unlimited || waiting;

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setError('');

    try {
      setPage(await api<Page>('/subscription', { method: 'POST', body: { months: chosen, note: note.trim() || null } }));
      setNote('');
      notify(t('Pengajuan perpanjangan terkirim.'));
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  const rows: [string, string][] = [
    [t('Paket'), page.package ?? t('Semua modul')],
    [t('Berlaku sampai'), page.expires_at ?? '—'],
    [t('Batas user'), page.max_users === null ? t('Tanpa batas') : String(page.max_users)],
  ];

  return (
    <div className="flex flex-col gap-4">
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              {t('Status')}
              <StatusBadge page={page} />
            </CardTitle>
            <CardDescription>{page.company}</CardDescription>
          </CardHeader>
          <CardContent>
            <dl className="grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
              {rows.map(([label, value]) => (
                <div key={label} className="contents">
                  <dt className="text-muted-foreground">{label}</dt>
                  <dd>{value}</dd>
                </div>
              ))}
            </dl>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t('Ajukan perpanjangan')}</CardTitle>
            <CardDescription>
              {unlimited
                ? t('Langganan tanpa batas waktu, tidak perlu diperpanjang.')
                : waiting
                  ? t('Masih ada pengajuan yang menunggu keputusan.')
                  : t('Pengajuan diputuskan oleh penerbit.')}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <form className="flex flex-col gap-4" onSubmit={submit}>
              <div className="flex flex-wrap gap-2">
                {page.terms.map((term) => (
                  <Button
                    key={term}
                    type="button"
                    variant={years === '' && months === term ? 'default' : 'outline'}
                    disabled={closed}
                    aria-pressed={years === '' && months === term}
                    onClick={() => {
                      setMonths(term);
                      setYears('');
                    }}
                  >
                    {termLabel(term)}
                  </Button>
                ))}
              </div>
              <Field>
                <FieldLabel htmlFor="s-years">{t('Atau tentukan sendiri (tahun)')}</FieldLabel>
                <Input
                  id="s-years"
                  type="number"
                  min={1}
                  max={maxYears}
                  placeholder="5"
                  disabled={closed}
                  value={years}
                  onChange={(e) => setYears(e.target.value)}
                />
                <span className="text-xs text-muted-foreground">
                  {t('Dipilih: {term}. Maksimal {max} tahun.', { term: termLabel(chosen), max: maxYears })}
                </span>
              </Field>
              <Field>
                <FieldLabel htmlFor="s-note">{t('Catatan (opsional)')}</FieldLabel>
                <Input
                  id="s-note"
                  maxLength={255}
                  placeholder={t('mis. bukti transfer tanggal / bank')}
                  disabled={closed}
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                />
              </Field>
              {error && <FieldError>{error}</FieldError>}
              <div>
                <Button type="submit" disabled={busy || closed || chosen < 1}>
                  {t('Ajukan perpanjangan')}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle>{t('Riwayat pengajuan')}</CardTitle>
        </CardHeader>
        <CardContent className="flex flex-col gap-2 text-sm">
          {page.renewals.length === 0 && <span className="text-muted-foreground">{t('Belum ada pengajuan.')}</span>}
          {page.renewals.map((renewal) => (
            <div key={renewal.id} className="flex flex-wrap items-center gap-2">
              <span className="min-w-0 flex-1">
                {renewal.requested_at} · {termLabel(renewal.months)}
                {renewal.note && <span className="block text-xs text-muted-foreground">{renewal.note}</span>}
              </span>
              <Badge variant="outline" className={renewal.status === 'approved' ? TONES.success : TONES.warning}>
                {renewalLabel(renewal.status)}
              </Badge>
            </div>
          ))}
        </CardContent>
      </Card>
    </div>
  );
}
