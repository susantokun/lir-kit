import { router } from '@inertiajs/react';
import { Building2Icon, CheckIcon, PlusIcon, SearchIcon, Settings2Icon, XIcon } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ApiError, api, notify, t } from '../adapters';
import { formatDate } from '../dates';
import { EmptyState } from '../empty-state';
import { FormDrawer } from '../form-drawer';
import { ImageZoom } from '../image-zoom';
import { PageActions } from '../layouts/page-actions';
import { TONES } from '../tones';
import { NewCompanyFields } from './new-company-fields';
import { type Company, type Listing, type Renewal, errorText, levelLabel, termLabel } from './shared';

/**
 * The Perusahaan screen: the companies a person belongs to (all of them for whoever manages the application), each
 * with its own page. A superadmin also opens new ones here and answers requests to extend a subscription.
 */
export function TenantsPanel({ basePath = '/settings/companies' }: { basePath?: string }) {
  const [listing, setListing] = useState<Listing | null>(null);
  const [pending, setPending] = useState<Renewal[]>([]);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [search, setSearch] = useState('');

  const load = useCallback(async () => {
    try {
      setListing(await api<Listing>('/tenants'));
    } catch (e) {
      notify(errorText(e), true);
    }

    // Only the superadmin may see them; anyone else is told no, which is not an error here.
    try {
      setPending((await api<{ data: Renewal[] }>('/subscription-renewals')).data);
    } catch {
      setPending([]);
    }
  }, []);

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
        (await api<{ data: Renewal[] }>(`/subscription-renewals/${renewal.id}`, { method: 'POST', body: { approve } })).data,
      );
      notify(approve ? t('Perpanjangan disetujui.') : t('Perpanjangan ditolak.'));
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setBusy(false);
    }
  };

  const words = search.trim().toLowerCase();
  const found = (listing?.data ?? []).filter((company) =>
    [company.name, company.slug, company.contact_email ?? '', ...(company.owners ?? [])].some((value) => value.toLowerCase().includes(words)),
  );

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
        <Card>
          <CardContent className="flex flex-col gap-3">
            <span className="font-medium">{t('Pengajuan perpanjangan')}</span>
            {pending.map((renewal) => (
              <div key={renewal.id} className="flex flex-wrap items-center gap-2 text-sm">
                <span className="min-w-0 flex-1">
                  {renewal.company} · {termLabel(renewal.months)} · {renewal.requested_at}
                  {renewal.note && <span className="block text-xs text-muted-foreground">{renewal.note}</span>}
                </span>
                <Button size="sm" disabled={busy} onClick={() => void decide(renewal, true)}>
                  <CheckIcon data-icon="inline-start" />
                  {t('Setujui')}
                </Button>
                <Button size="sm" variant="outline" disabled={busy} onClick={() => void decide(renewal, false)}>
                  <XIcon data-icon="inline-start" />
                  {t('Tolak')}
                </Button>
              </div>
            ))}
          </CardContent>
        </Card>
      )}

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
                placeholder={t('Cari nama, slug, pemilik, atau email…')}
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
                <TableHead className="hidden lg:table-cell">{t('Pemilik')}</TableHead>
                <TableHead>{t('Anggota')}</TableHead>
                <TableHead className="hidden md:table-cell">{t('Tingkat Anda')}</TableHead>
                <TableHead className="hidden xl:table-cell">{t('Langganan')}</TableHead>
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
                  <TableCell colSpan={8} className="py-8 text-center text-muted-foreground">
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
                  <TableCell className="hidden lg:table-cell">{company.owners?.join(', ') || '—'}</TableCell>
                  <TableCell className="tabular-nums">{company.members_count}</TableCell>
                  <TableCell className="hidden md:table-cell">{company.level ? levelLabel(company.level) : '—'}</TableCell>
                  <TableCell className="hidden xl:table-cell">{subscription(company)}</TableCell>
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
