import { router } from '@inertiajs/react';
import { Building2Icon, CheckIcon, ChevronsUpDownIcon, PlusIcon, SettingsIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '../ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '../ui/dropdown-menu';
import { ApiError, api, notify, t } from '../adapters';
import { FormDrawer } from '../form-drawer';
import { NewCompanyFields } from '../tenants/new-company-fields';

/** Dari LirKit::tenancy(), dibagikan sebagai prop Inertia `tenancy`. */
export type SharedTenancy = {
  current: string | null;
  slug?: string | null;
  can_create?: boolean;
  /** False: yang dipakai bersama semua perusahaan (masuk, situs, desain, lisensi) bukan hak orang ini untuk diubah. */
  platform?: boolean;
  items: { id: string; slug?: string; name: string; level: string }[];
};

/**
 * Memilih perusahaan tempat bekerja. Di samping perusahaan yang dimiliki atau dikelola ada jalan ke halamannya
 * (`settingsPath`, null untuk menghilangkannya). Dengan satu perusahaan, tanpa yang dikelola dan tanpa hak membuat
 * yang baru, hanya namanya yang tampil. Halaman di bawah "/{company}/..." pindah ke halaman yang sama di perusahaan terpilih.
 */
export function TenantSwitcher({ tenancy, settingsPath = '/settings/companies' }: { tenancy: SharedTenancy; settingsPath?: string | null }) {
  const current = tenancy.items.find((item) => item.id === tenancy.current);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);

  if (!current) {
    return null;
  }

  const settingsOf = (item: SharedTenancy['items'][number]) =>
    settingsPath && item.slug && (item.level === 'owner' || item.level === 'admin') ? `${settingsPath}/${item.slug}` : null;

  if (tenancy.items.length === 1 && !tenancy.can_create && !settingsOf(current)) {
    return (
      <span className="truncate px-2 text-sm font-semibold text-sidebar-foreground group-data-[collapsible=icon]:hidden">{current.name}</span>
    );
  }

  const switchTo = async (id: string) => {
    if (id !== current.id) {
      await api('/tenants/switch', { method: 'POST', body: { tenant: id } });
    }
  };

  const choose = async (id: string, slug?: string) => {
    if (id === current.id) {
      return;
    }

    try {
      await switchTo(id);
      const path = window.location.pathname;

      if (slug && current.slug && path.startsWith(`/${current.slug}/`)) {
        const rest = path.slice(current.slug.length + 1);

        // Di halaman perusahaan yang ditinggalkan, berikutnya halaman perusahaan terpilih.
        router.visit(`/${slug}${settingsPath && rest === `${settingsPath}/${current.slug}` ? `${settingsPath}/${slug}` : rest}`);
      } else {
        router.reload();
      }
    } catch (e) {
      notify((e as ApiError).message, true);
    }
  };

  /** Halaman perusahaan dilihat dari dalam perusahaan itu, jadi perusahaan itu menjadi yang aktif. */
  const openSettings = async (id: string, path: string) => {
    try {
      await switchTo(id);
      router.visit(path);
    } catch (e) {
      notify((e as ApiError).message, true);
    }
  };

  const create = async () => {
    setBusy(true);
    setErrors({});

    try {
      await api('/tenants', { method: 'POST', body: { name, slug: slug || null } });
      notify(t('Perusahaan disimpan.'));
      setAdding(false);
      router.reload();
    } catch (e) {
      const err = e as ApiError;

      if (err.errors?.name || err.errors?.slug) {
        setErrors(err.errors);
      } else {
        notify(err.errors ? Object.values(err.errors).flat().join(' ') : err.message, true);
      }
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
          {tenancy.items.map((item) => {
            const settings = settingsOf(item);

            return (
              <div key={item.id} className="flex items-center gap-1 rounded-md has-[[data-settings]:focus]:bg-accent has-[[data-settings]:focus]:text-accent-foreground">
                <DropdownMenuItem className="min-w-0 flex-1" onClick={() => void choose(item.id, item.slug)}>
                  <span className="truncate">{item.name}</span>
                  {item.id === current.id && <CheckIcon className="ml-auto" />}
                </DropdownMenuItem>
                {settings && (
                  <DropdownMenuItem
                    className="shrink-0"
                    data-settings
                    title={t('Pengaturan {name}', { name: item.name })}
                    aria-label={t('Pengaturan {name}', { name: item.name })}
                    onClick={() => void openSettings(item.id, settings)}
                  >
                    <SettingsIcon />
                  </DropdownMenuItem>
                )}
              </div>
            );
          })}
          {tenancy.can_create && <DropdownMenuSeparator />}
          {tenancy.can_create && (
            <DropdownMenuItem
              onClick={() => {
                setName('');
                setSlug('');
                setErrors({});
                setAdding(true);
              }}
            >
              <PlusIcon />
              {t('Perusahaan baru')}
            </DropdownMenuItem>
          )}
        </DropdownMenuContent>
      </DropdownMenu>

      <FormDrawer open={adding} onClose={() => setAdding(false)} title={t('Perusahaan baru')} busy={busy} onSubmit={create}>
        <NewCompanyFields name={name} slug={slug} errors={errors} onName={setName} onSlug={setSlug} />
      </FormDrawer>
    </>
  );
}
