import { router, usePage } from '@inertiajs/react';
import { ArrowRightIcon, Building2Icon, CheckIcon, HourglassIcon, PlusIcon, SearchIcon, Settings2Icon, XIcon } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { ApiError, api, notify, t } from '../adapters';
import { formatDate } from '../dates';
import { EmptyState } from '../empty-state';
import { FormDrawer } from '../form-drawer';
import { ImageZoom } from '../image-zoom';
import { PageActions } from '../layouts/page-actions';
import { NoticeDialog } from '../shell/notice-dialog';
import { TONES } from '../tones';
import { NewCompanyFields } from './new-company-fields';
import { RenewalProof } from './renewal-proof';
import { type Company, type Listing, type Renewal, errorText, levelLabel, termLabel } from './shared';

/**
 * The Perusahaan screen: the companies a person belongs to (all of them for whoever manages the application), each
 * with its own page. A superadmin also opens new ones here and answers requests to extend a subscription.
 */
export function TenantsPanel({ basePath = '/settings/companies' }: { basePath?: string }) {
  // Without subscriptions (LIR_SUBSCRIPTION=false) there are no renewals, nor a route to ask for them.
  const subscriptionOn = usePage<{ features?: Record<string, boolean> }>().props.features?.subscription !== false;
  const [listing, setListing] = useState<Listing | null>(null);
  const [pending, setPending] = useState<Renewal[]>([]);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [search, setSearch] = useState('');
  const [deciding, setDeciding] = useState<{ renewal: Renewal; approve: boolean } | null>(null);
  const [reason, setReason] = useState('');
  const [reasonError, setReasonError] = useState('');

  const load = useCallback(async () => {
    try {
      setListing(await api<Listing>('/tenants'));
    } catch (e) {
      notify(errorText(e), true);
    }

    if (!subscriptionOn) {
      return;
    }

    // Only the superadmin may see them; anyone else is told no, which is not an error here.
    try {
      setPending((await api<{ data: Renewal[] }>('/subscription-renewals')).data);
    } catch {
      setPending([]);
    }
  }, [subscriptionOn]);

  useEffect(() => {
    void load();
  }, [load]);

  const create = async () => {
    setBusy(true);
    setErrors({});

    try {
      setListing(await api<Listing>('/tenants', { method: 'POST', body: { name, slug: slug || null } }));
      notify(t('Perusahaan disimpan.'));
      setAdding(false);
      router.reload();
    } catch (e) {
      const { errors: fields } = e as ApiError;

      if (fields?.name || fields?.slug) {
        setErrors(fields);
      } else {
        notify(errorText(e), true);
      }
    } finally {
      setBusy(false);
    }
  };

  const decide = async (renewal: Renewal, approve: boolean) => {
    setBusy(true);

    try {
      setPending(
        (await api<{ data: Renewal[] }>(`/subscription-renewals/${renewal.id}`, { method: 'POST', body: { approve, note: approve ? null : reason.trim() } }))
          .data,
      );
      notify(approve ? t('Perpanjangan disetujui.') : t('Perpanjangan ditolak.'));

      // The end date in the list, and the subscription strip of the page, follow the decision.
      if (approve) {
        await load();
        router.reload();
      }
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setBusy(false);
      setDeciding(null);
    }
  };

  const words = search.trim().toLowerCase();
  const found = (listing?.data ?? []).filter((company) =>
    [company.name, company.slug, company.contact_email ?? '', ...(company.owners ?? [])].some((value) => value.toLowerCase().includes(words)),
  );

  // Hidden accounts (a superadmin who owns the company) leave nothing to show.
  const ownersShown = !!listing?.data.some((company) => company.owners?.length);

  // Absent for ordinary members, and for everyone while subscriptions are off.
  const plansShown = !!listing?.data.some((company) => company.subscription);

  const subscription = ({ subscription: plan }: Company) => {
    if (!plan) return '—';
    if (!plan.expires_at) return t('Tanpa batas');

    return (
      <span className="flex flex-wrap items-center gap-2">
        {formatDate(plan.expires_at, 'short')}
        {plan.status !== 'valid' && <Badge variant="outline">{plan.status === 'grace' ? t('Masa tenggang') : t('Berakhir')}</Badge>}
      </span>
    );
  };

  return (
    <div className="flex flex-col gap-4">
      {listing?.can_create && (
        <PageActions>
          <Button
            onClick={() => {
              setName('');
              setSlug('');
              setErrors({});
              setAdding(true);
            }}
          >
            <PlusIcon data-icon="inline-start" />
            {t('Tambah perusahaan')}
          </Button>
        </PageActions>
      )}

      {pending.length > 0 && (
        <Card className="gap-0 py-0">
          <div className="flex items-center gap-3 border-b p-4">
            <span className={cn('flex size-9 items-center justify-center rounded-lg', TONES.warning)}>
              <HourglassIcon className="size-4" />
            </span>
            <div className="grid flex-1 leading-tight">
              <span className="flex items-center gap-2 font-medium">
                {t('Pengajuan perpanjangan')}
                <Badge variant="secondary">{pending.length}</Badge>
              </span>
              <span className="text-xs text-muted-foreground">{t('Menunggu keputusan Anda.')}</span>
            </div>
          </div>
          <Table>
            <TableHeader className="bg-muted/50">
              <TableRow>
                <TableHead className="pl-4">{t('Perusahaan')}</TableHead>
                <TableHead>{t('Lama')}</TableHead>
                <TableHead className="hidden md:table-cell">{t('Berlaku sampai')}</TableHead>
                <TableHead className="hidden lg:table-cell">{t('Catatan')}</TableHead>
                <TableHead>{t('Bukti bayar')}</TableHead>
                <TableHead className="w-48">
                  <span className="sr-only">{t('Aksi')}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {pending.map((renewal) => (
                <TableRow key={renewal.id}>
                  <TableCell className="py-3 pl-4">
                    <div className="grid gap-0.5 leading-tight">
                      <span className="font-medium">{renewal.company}</span>
                      <span className="text-xs text-muted-foreground">
                        {formatDate(renewal.requested_at, 'short')}
                        {renewal.requester ? ` · ${renewal.requester}` : ''}
                      </span>
                    </div>
                  </TableCell>
                  <TableCell>
                    <Badge variant="outline">{termLabel(renewal.months)}</Badge>
                  </TableCell>
                  <TableCell className="hidden md:table-cell">
                    <span className="flex items-center gap-1.5">
                      <span className="text-muted-foreground">
                        {renewal.expires_at ? formatDate(renewal.expires_at, 'short') : '—'}
                      </span>
                      <ArrowRightIcon className="size-3.5 text-muted-foreground" />
                      <span className="font-medium">{renewal.extends_to ? formatDate(renewal.extends_to, 'short') : '—'}</span>
                    </span>
                  </TableCell>
                  <TableCell className="hidden max-w-64 whitespace-normal lg:table-cell">{renewal.note ?? '—'}</TableCell>
                  <TableCell>{renewal.proof ? <RenewalProof proof={renewal.proof} /> : <span className="text-muted-foreground">—</span>}</TableCell>
                  <TableCell className="pr-4">
                    <div className="flex justify-end gap-2">
                      <Button size="sm" disabled={busy} onClick={() => setDeciding({ renewal, approve: true })}>
                        <CheckIcon data-icon="inline-start" />
                        {t('Setujui')}
                      </Button>
                      <Button size="sm" variant="outline" disabled={busy} onClick={() => {
                          setReason('');
                          setReasonError('');
                          setDeciding({ renewal, approve: false });
                        }}>
                        <XIcon data-icon="inline-start" />
                        {t('Tolak')}
                      </Button>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}

      <NoticeDialog
        open={deciding !== null}
        tone={deciding?.approve ? 'info' : 'danger'}
        title={deciding?.approve ? t('Setujui perpanjangan?') : t('Tolak perpanjangan?')}
        description={
          deciding
            ? deciding.approve
              ? t('Langganan {nama} diperpanjang {lama}.', { nama: deciding.renewal.company, lama: termLabel(deciding.renewal.months) })
              : t('Pengajuan {lama} dari {nama} ditolak. Tanggal langganannya tidak berubah.', { nama: deciding.renewal.company, lama: termLabel(deciding.renewal.months) })
            : undefined
        }
        confirmLabel={deciding?.approve ? t('Ya, setujui') : t('Ya, tolak')}
        busy={busy}
        onConfirm={() => {
          if (!deciding) return;

          if (!deciding.approve && !reason.trim()) {
            setReasonError(t('Tulis alasannya agar pengaju tahu.'));

            return;
          }

          void decide(deciding.renewal, deciding.approve);
        }}
        onCancel={() => setDeciding(null)}
        dismissible
      >
        {deciding && !deciding.approve && (
          <Field>
            <FieldLabel htmlFor="reject-reason">{t('Alasan penolakan')}</FieldLabel>
            <Textarea
              id="reject-reason"
              required
              maxLength={255}
              rows={3}
              placeholder={t('mis. bukti transfer tidak terbaca')}
              value={reason}
              onChange={(e) => {
                setReason(e.target.value);
                setReasonError('');
              }}
            />
            {reasonError && <FieldError>{reasonError}</FieldError>}
          </Field>
        )}
      </NoticeDialog>

      {listing === null && <Skeleton className="h-24 w-full" />}
      {listing?.data.length === 0 && (
        <EmptyState icon={Building2Icon} title={t('Belum ada perusahaan')} hint={t('Anda belum menjadi anggota perusahaan mana pun.')} />
      )}

      {!!listing?.data.length && (
        <Card className="gap-0 py-0">
          <div className="border-b p-3">
            <div className="relative sm:max-w-xs">
              <SearchIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                type="search"
                aria-label={t('Cari perusahaan')}
                placeholder={ownersShown ? t('Cari nama, slug, pemilik, atau email…') : t('Cari nama, slug, atau email…')}
                className="pl-9"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>
          </div>
          <Table>
            <TableHeader className="bg-muted/50">
              <TableRow>
                <TableHead className="pl-4">{t('Perusahaan')}</TableHead>
                {ownersShown && <TableHead className="hidden lg:table-cell">{t('Pemilik')}</TableHead>}
                <TableHead>{t('Anggota')}</TableHead>
                <TableHead className="hidden md:table-cell">{t('Tingkat Anda')}</TableHead>
                {plansShown && <TableHead className="hidden xl:table-cell">{t('Langganan')}</TableHead>}
                <TableHead>{t('Status')}</TableHead>
                <TableHead className="hidden xl:table-cell">{t('Dibuat')}</TableHead>
                <TableHead className="w-24">
                  <span className="sr-only">{t('Aksi')}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {found.length === 0 && (
                <TableRow>
                  <TableCell colSpan={6 + (ownersShown ? 1 : 0) + (plansShown ? 1 : 0)} className="py-8 text-center text-muted-foreground">
                    {t('Tidak ada perusahaan yang cocok.')}
                  </TableCell>
                </TableRow>
              )}
              {found.map((company) => (
                <TableRow key={company.id}>
                  <TableCell className="py-3 pl-4">
                    <div className="flex items-center gap-3">
                      <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted/40">
                        {company.logo ? (
                          <ImageZoom src={company.logo} alt={company.name}>
                            <img src={company.logo} alt="" className="size-full object-contain" />
                          </ImageZoom>
                        ) : (
                          <Building2Icon className="size-5 text-muted-foreground" />
                        )}
                      </span>
                      <div className="grid min-w-0 gap-0.5 leading-tight">
                        <span className="flex items-center gap-2">
                          <span className="truncate font-medium">{company.name}</span>
                          {company.id === listing.current && <Badge>{t('Aktif dipakai')}</Badge>}
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                          /{company.slug}
                          {company.contact_email ? ` · ${company.contact_email}` : ''}
                        </span>
                      </div>
                    </div>
                  </TableCell>
                  {ownersShown && <TableCell className="hidden lg:table-cell">{company.owners?.join(', ') || '—'}</TableCell>}
                  <TableCell className="tabular-nums">{company.members_count}</TableCell>
                  <TableCell className="hidden md:table-cell">{company.level ? levelLabel(company.level) : '—'}</TableCell>
                  {plansShown && <TableCell className="hidden xl:table-cell">{subscription(company)}</TableCell>}
                  <TableCell>
                    <Badge variant="outline" className={company.is_active ? TONES.success : TONES.warning}>
                      <span className="size-1.5 rounded-full bg-current" />
                      {company.is_active ? t('Aktif') : t('Nonaktif')}
                    </Badge>
                  </TableCell>
                  <TableCell className="hidden xl:table-cell">{company.created_at ? formatDate(company.created_at, 'short') : '—'}</TableCell>
                  <TableCell>
                    {company.can_manage && (
                      <div className="flex justify-end pr-2">
                        <Button variant="outline" size="sm" onClick={() => router.visit(`${basePath}/${company.slug}`)}>
                          <Settings2Icon data-icon="inline-start" />
                          {t('Kelola')}
                        </Button>
                      </div>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}

      <FormDrawer open={adding} onClose={() => setAdding(false)} title={t('Tambah perusahaan')} busy={busy} onSubmit={create}>
        <NewCompanyFields name={name} slug={slug} errors={errors} onName={setName} onSlug={setSlug} />
      </FormDrawer>
    </div>
  );
}
