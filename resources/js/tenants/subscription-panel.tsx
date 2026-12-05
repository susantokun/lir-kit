import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { api, notify, t } from '../adapters';
import { CollapsibleCard } from '../collapsible-card';
import { formatDate } from '../dates';
import { FileUpload } from '../file-upload';
import { postForm } from '../multipart';
import { NoticeDialog } from '../shell/notice-dialog';
import { TONES } from '../tones';
import { RenewalHistory } from './renewal-history';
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

/** The Langganan page of the current company: what it has, asking for an extension, and earlier requests. */
export function SubscriptionPanel() {
  const [page, setPage] = useState<Page | null>(null);
  const [months, setMonths] = useState(12);
  const [years, setYears] = useState('');
  const [note, setNote] = useState('');
  const [proof, setProof] = useState<File | null>(null);
  const [asking, setAsking] = useState(false);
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

  const ask = (event: FormEvent) => {
    event.preventDefault();
    setAsking(true);
  };

  const submit = async () => {
    setBusy(true);
    setError('');

    try {
      const form = new FormData();
      form.append('months', String(chosen));

      if (note.trim()) {
        form.append('note', note.trim());
      }

      if (proof) {
        form.append('proof', proof);
      }

      setPage(await postForm<Page>('/subscription', form));
      setNote('');
      setProof(null);
      notify(t('Pengajuan perpanjangan terkirim.'));
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
      setAsking(false);
    }
  };

  const rows: [string, string][] = [
    [t('Paket'), page.package ?? t('Semua modul')],
    [t('Berlaku sampai'), page.expires_at ? formatDate(page.expires_at) : '—'],
    [t('Batas user'), page.max_users === null ? t('Tanpa batas') : String(page.max_users)],
  ];

  return (
    <div className="flex flex-col gap-4">
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <CollapsibleCard title={t('Status')} description={page.company} badge={<StatusBadge page={page} />} defaultOpen>
            <dl className="grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
              {rows.map(([label, value]) => (
                <div key={label} className="contents">
                  <dt className="text-muted-foreground">{label}</dt>
                  <dd>{value}</dd>
                </div>
              ))}
            </dl>
        </CollapsibleCard>

        <CollapsibleCard
          title={t('Ajukan perpanjangan')}
          description={unlimited
                ? t('Langganan tanpa batas waktu, tidak perlu diperpanjang.')
                : waiting
                  ? t('Masih ada pengajuan yang menunggu keputusan.')
                  : t('Pengajuan diputuskan oleh penerbit.')}
          defaultOpen
        >
            <form className="flex flex-col gap-4" onSubmit={ask}>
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
              <div className="@container">
                <div className="grid items-start gap-4 @lg:grid-cols-2">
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
                    <FieldLabel htmlFor="s-proof">{t('Bukti bayar (opsional)')}</FieldLabel>
                    <FileUpload
                      id="s-proof"
                      file={proof}
                      onChange={setProof}
                      accept="image/png,image/jpeg,image/webp,application/pdf"
                      maxKb={5120}
                      hint={t('JPG, PNG, WEBP, atau PDF, maks. 5 MB')}
                      disabled={closed}
                    />
                  </Field>
                </div>
              </div>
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
            <NoticeDialog
              open={asking}
              title={t('Ajukan perpanjangan?')}
              description={t('Perpanjangan {lama} untuk {nama} dikirim ke penerbit untuk diputuskan.', {
                lama: termLabel(chosen),
                nama: page.company,
              })}
              note={proof ? t('Bukti bayar: {nama}', { nama: proof.name }) : t('Tanpa bukti bayar.')}
              confirmLabel={t('Ya, ajukan')}
              busy={busy}
              onConfirm={() => void submit()}
              onCancel={() => setAsking(false)}
              dismissible
            />
        </CollapsibleCard>
      </div>

      <CollapsibleCard title={t('Riwayat pengajuan')} description={t('Pengajuan sebelumnya beserta keputusannya.')}>
        <div className="overflow-hidden rounded-lg border">
          <RenewalHistory url="/subscription/history" version={page.renewals[0]?.id} />
        </div>
      </CollapsibleCard>
    </div>
  );
}
