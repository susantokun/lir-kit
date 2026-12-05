import { router } from '@inertiajs/react';
import { Building2Icon, CheckIcon, PlusIcon, Settings2Icon, XIcon } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { ApiError, api, notify, t } from '../adapters';
import { EmptyState } from '../empty-state';
import { FormDrawer } from '../form-drawer';
import { PageActions } from '../layouts/page-actions';
import { NewCompanyFields } from './new-company-fields';
import { type Listing, type Renewal, errorText, levelLabel, termLabel } from './shared';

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
        <Card className="py-0">
          <ul className="divide-y">
            {listing.data.map((company) => (
              <li key={company.id} className="flex items-center justify-between gap-3 px-5 py-3">
                <div className="grid min-w-0 gap-0.5">
                  <span className="flex flex-wrap items-center gap-2 font-medium">
                    <span className="truncate">{company.name}</span>
                    {company.id === listing.current && <Badge>{t('Aktif dipakai')}</Badge>}
                    {!company.is_active && <Badge variant="outline">{t('Nonaktif')}</Badge>}
                  </span>
                  <span className="truncate text-xs text-muted-foreground">
                    /{company.slug} · {company.level ? `${levelLabel(company.level)} · ` : ''}
                    {t('{n} anggota', { n: company.members_count })}
                  </span>
                </div>
                {company.can_manage && (
                  <Button variant="outline" size="sm" onClick={() => router.visit(`${basePath}/${company.slug}`)}>
                    <Settings2Icon data-icon="inline-start" />
                    {t('Kelola')}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        </Card>
      )}

      <FormDrawer open={adding} onClose={() => setAdding(false)} title={t('Tambah perusahaan')} busy={busy} onSubmit={create}>
        <NewCompanyFields name={name} slug={slug} errors={errors} onName={setName} onSlug={setSlug} />
      </FormDrawer>
    </div>
  );
}
