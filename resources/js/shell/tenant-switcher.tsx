import { router } from '@inertiajs/react';
import { Building2Icon, CheckIcon, ChevronsUpDownIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ApiError, api, notify, t } from '../adapters';

/** From LirKit::tenancy(), shared as the Inertia prop `tenancy`. */
export type SharedTenancy = {
  current: string | null;
  items: { id: string; name: string; level: string }[];
};

/** Chooses the company to work in. Shows nothing for someone who belongs to none. */
export function TenantSwitcher({ tenancy }: { tenancy: SharedTenancy }) {
  const current = tenancy.items.find((item) => item.id === tenancy.current);

  if (!current) {
    return null;
  }

  const choose = async (id: string) => {
    if (id === current.id) {
      return;
    }

    try {
      await api('/tenants/switch', { method: 'POST', body: { tenant: id } });
      router.reload();
    } catch (e) {
      notify((e as ApiError).message, true);
    }
  };

  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        render={<Button variant="outline" className="w-full justify-start overflow-hidden" aria-label={t('Ganti perusahaan')} />}
      >
        <Building2Icon data-icon="inline-start" />
        <span className="truncate group-data-[collapsible=icon]:hidden">{current.name}</span>
        <ChevronsUpDownIcon className="ml-auto group-data-[collapsible=icon]:hidden" />
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start" className="min-w-56">
        {tenancy.items.map((item) => (
          <DropdownMenuItem key={item.id} onClick={() => void choose(item.id)}>
            <span className="truncate">{item.name}</span>
            {item.id === current.id && <CheckIcon className="ml-auto" />}
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
