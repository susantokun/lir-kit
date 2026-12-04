import { router } from '@inertiajs/react';
import { Building2Icon, CheckIcon, ChevronsUpDownIcon, PlusIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { ApiError, api, notify, t } from '../adapters';
import { FormDrawer } from '../form-drawer';

/** From LirKit::tenancy(), shared as the Inertia prop `tenancy`. */
export type SharedTenancy = {
  current: string | null;
  slug?: string | null;
  can_create?: boolean;
  /** False: what every company shares (sign-in, site, design, license) is not this person's to change. */
  platform?: boolean;
  items: { id: string; slug?: string; name: string; level: string }[];
};

/**
 * Chooses the company to work in. With a single company and no right to make more, only its name shows. Pages under
 * "/{company}/..." move to the same page of the chosen company.
 */
export function TenantSwitcher({ tenancy }: { tenancy: SharedTenancy }) {
  const current = tenancy.items.find((item) => item.id === tenancy.current);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  if (!current) {
    return null;
  }

  if (tenancy.items.length === 1 && !tenancy.can_create) {
    return (
      <span className="truncate px-2 text-sm font-semibold text-sidebar-foreground group-data-[collapsible=icon]:hidden">{current.name}</span>
    );
  }

  const choose = async (id: string, slug?: string) => {
    if (id === current.id) {
      return;
    }

    try {
      await api('/tenants/switch', { method: 'POST', body: { tenant: id } });
      const path = window.location.pathname;

      if (slug && current.slug && path.startsWith(`/${current.slug}/`)) {
        router.visit(`/${slug}${path.slice(current.slug.length + 1)}`);
      } else {
        router.reload();
      }
    } catch (e) {
      notify((e as ApiError).message, true);
    }
  };

  const create = async () => {
    setBusy(true);
    setError('');

    try {
      await api('/tenants', { method: 'POST', body: { name } });
      notify(t('Perusahaan disimpan.'));
      setAdding(false);
      router.reload();
    } catch (e) {
      const err = e as ApiError;
      setError(err.errors ? Object.values(err.errors).flat().join(' ') : err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger
          render={
            <Button
              variant="ghost"
              className="w-full justify-start overflow-hidden border border-sidebar-border text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground aria-expanded:bg-sidebar-accent aria-expanded:text-sidebar-accent-foreground"
              aria-label={t('Ganti perusahaan')}
            />
          }
        >
          <Building2Icon data-icon="inline-start" />
          <span className="truncate group-data-[collapsible=icon]:hidden">{current.name}</span>
          <ChevronsUpDownIcon className="ml-auto group-data-[collapsible=icon]:hidden" />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="min-w-56">
          {tenancy.items.map((item) => (
            <DropdownMenuItem key={item.id} onClick={() => void choose(item.id, item.slug)}>
              <span className="truncate">{item.name}</span>
              {item.id === current.id && <CheckIcon className="ml-auto" />}
            </DropdownMenuItem>
          ))}
          {tenancy.can_create && (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem
                onClick={() => {
                  setName('');
                  setError('');
                  setAdding(true);
                }}
              >
                <PlusIcon />
                {t('Perusahaan baru')}
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>

      <FormDrawer open={adding} onClose={() => setAdding(false)} title={t('Perusahaan baru')} busy={busy} onSubmit={create}>
        <Field data-invalid={!!error}>
          <FieldLabel htmlFor="switcher-company">{t('Nama perusahaan')}</FieldLabel>
          <Input id="switcher-company" value={name} aria-invalid={!!error} onChange={(e) => setName(e.target.value)} />
          {error && <FieldError>{error}</FieldError>}
        </Field>
      </FormDrawer>
    </>
  );
}
