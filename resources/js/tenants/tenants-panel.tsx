import { router } from '@inertiajs/react';
import { Building2Icon, PencilIcon, PlusIcon, Trash2Icon, UsersIcon } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { ApiError, api, notify, t } from '../adapters';
import { EmptyState } from '../empty-state';
import { FormDrawer } from '../form-drawer';
import { PageActions } from '../layouts/page-actions';
import { SearchSelect } from '../search-select';
import { NoticeDialog } from '../shell/notice-dialog';

type Level = 'owner' | 'admin' | 'member';
type Company = {
  id: string;
  name: string;
  is_active: boolean;
  level: Level | null;
  members_count: number;
  can_manage: boolean;
  can_own: boolean;
};
type Listing = { data: Company[]; current: string | null; can_create: boolean };
type Member = { id: string; name: string; email: string; level: Level; is_self: boolean };
type Form = { id: string | null; name: string; is_active: boolean; can_own: boolean };
type Errors = Record<string, string[]>;

const levelLabel = (level: Level) =>
  ({ owner: t('Pemilik'), admin: t('Admin'), member: t('Anggota') })[level];

const message = (e: unknown) => {
  const error = e as ApiError;

  return error.errors ? Object.values(error.errors).flat().join(' ') : error.message;
};

/**
 * The Perusahaan screen: the companies a person belongs to (all of them for whoever manages the application), and the
 * members of the ones they may manage. Talks to /lir-kit/tenants.
 */
export function TenantsPanel() {
  const [listing, setListing] = useState<Listing | null>(null);
  const [form, setForm] = useState<Form | null>(null);
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);
  const [removing, setRemoving] = useState<Company | null>(null);
  const [team, setTeam] = useState<Company | null>(null);
  const [members, setMembers] = useState<Member[] | null>(null);
  const [invite, setInvite] = useState<{ email: string; name: string; level: Level }>({ email: '', name: '', level: 'member' });

  const load = useCallback(async () => {
    try {
      setListing(await api<Listing>('/tenants'));
    } catch (e) {
      notify(message(e), true);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  /** The list changed: show it, and refresh the switcher in the sidebar. */
  const changed = (next: Listing) => {
    setListing(next);
    router.reload();
  };

  const edit = (company: Company | null) => {
    setErrors({});
    setForm(
      company
        ? { id: company.id, name: company.name, is_active: company.is_active, can_own: company.can_own }
        : { id: null, name: '', is_active: true, can_own: true },
    );
  };

  const save = async () => {
    if (!form) {
      return;
    }

    setBusy(true);
    setErrors({});

    try {
      changed(
        await api<Listing>(form.id ? `/tenants/${form.id}` : '/tenants', {
          method: form.id ? 'PUT' : 'POST',
          body: form.id ? { name: form.name, is_active: form.is_active } : { name: form.name },
        }),
      );
      notify(t('Perusahaan disimpan.'));
      setForm(null);
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});

      if (!error.errors) {
        notify(error.message, true);
      }
    } finally {
      setBusy(false);
    }
  };

  const remove = async () => {
    if (!removing) {
      return;
    }

    try {
      changed(await api<Listing>(`/tenants/${removing.id}`, { method: 'DELETE' }));
      notify(t('Perusahaan dihapus.'));
    } catch (e) {
      notify(message(e), true);
    }

    setRemoving(null);
  };

  const openTeam = async (company: Company) => {
    setErrors({});
    setInvite({ email: '', name: '', level: 'member' });
    setMembers(null);
    setTeam(company);

    try {
      setMembers((await api<{ data: Member[] }>(`/tenants/${company.id}/members`)).data);
    } catch (e) {
      notify(message(e), true);
      setTeam(null);
    }
  };

  const addMember = async () => {
    if (!team) {
      return;
    }

    if (invite.email.trim() === '') {
      setTeam(null);

      return;
    }

    setBusy(true);
    setErrors({});

    try {
      const res = await api<{ data: Member[] }>(`/tenants/${team.id}/members`, {
        method: 'POST',
        body: { email: invite.email, name: invite.name || null, level: invite.level },
      });
      setMembers(res.data);
      setInvite({ email: '', name: '', level: 'member' });
      notify(t('Anggota ditambahkan.'));
      void load();
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});

      if (!error.errors) {
        notify(error.message, true);
      }
    } finally {
      setBusy(false);
    }
  };

  const changeMember = async (member: Member, level: Level | null) => {
    if (!team) {
      return;
    }

    try {
      await api(`/tenants/${team.id}/members/${member.id}`, level ? { method: 'PUT', body: { level } } : { method: 'DELETE' });

      if (member.is_self) {
        setTeam(null);
        router.reload();
      } else {
        setMembers((await api<{ data: Member[] }>(`/tenants/${team.id}/members`)).data);
      }

      void load();
    } catch (e) {
      notify(message(e), true);
    }
  };

  const levels: Level[] = team?.can_own ? ['owner', 'admin', 'member'] : ['admin', 'member'];

  return (
    <div className="flex flex-col gap-4">
      {listing?.can_create && (
        <PageActions>
          <Button onClick={() => edit(null)}>
            <PlusIcon data-icon="inline-start" />
            {t('Tambah perusahaan')}
          </Button>
        </PageActions>
      )}

      {listing === null && <Skeleton className="h-24 w-full" />}
      {listing?.data.length === 0 && (
        <EmptyState icon={Building2Icon} title={t('Belum ada perusahaan')} hint={t('Anda belum menjadi anggota perusahaan mana pun.')} />
      )}

      <div className="grid gap-3 md:grid-cols-2">
        {listing?.data.map((company) => (
          <Card key={company.id}>
            <CardContent className="flex items-start justify-between gap-3">
              <div className="grid min-w-0 gap-1">
                <span className="flex flex-wrap items-center gap-2 font-medium">
                  <span className="truncate">{company.name}</span>
                  {company.id === listing.current && <Badge>{t('Aktif dipakai')}</Badge>}
                  {!company.is_active && <Badge variant="outline">{t('Nonaktif')}</Badge>}
                </span>
                <span className="text-xs text-muted-foreground">
                  {company.level ? `${levelLabel(company.level)} · ` : ''}
                  {t('{n} anggota', { n: company.members_count })}
                </span>
              </div>
              {company.can_manage && (
                <div className="flex shrink-0 gap-1">
                  <Button variant="ghost" size="icon" aria-label={t('Anggota')} onClick={() => void openTeam(company)}>
                    <UsersIcon />
                  </Button>
                  <Button variant="ghost" size="icon" aria-label={t('Ubah')} onClick={() => edit(company)}>
                    <PencilIcon />
                  </Button>
                  {company.can_own && (
                    <Button variant="ghost" size="icon" aria-label={t('Hapus')} onClick={() => setRemoving(company)}>
                      <Trash2Icon />
                    </Button>
                  )}
                </div>
              )}
            </CardContent>
          </Card>
        ))}
      </div>

      <FormDrawer
        open={form !== null}
        onClose={() => setForm(null)}
        title={form?.id ? t('Ubah perusahaan') : t('Tambah perusahaan')}
        busy={busy}
        onSubmit={save}
      >
        {form && (
          <>
            <Field data-invalid={!!errors.name}>
              <FieldLabel htmlFor="c-name">{t('Nama perusahaan')}</FieldLabel>
              <Input id="c-name" value={form.name} aria-invalid={!!errors.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
              {errors.name && <FieldError>{errors.name[0]}</FieldError>}
            </Field>
            {form.id && form.can_own && (
              <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={form.is_active} onCheckedChange={(v) => setForm({ ...form, is_active: v === true })} />
                {t('Aktif')}
              </label>
            )}
          </>
        )}
      </FormDrawer>

      <FormDrawer
        open={team !== null}
        onClose={() => setTeam(null)}
        title={t('Anggota {nama}', { nama: team?.name })}
        description={t('Orang yang belum punya akun menerima undangan lewat email.')}
        submitLabel={invite.email.trim() === '' ? t('Tutup') : t('Tambah anggota')}
        busy={busy}
        onSubmit={addMember}
      >
        {members === null && <Skeleton className="h-20 w-full" />}
        {errors.user && <FieldError>{errors.user[0]}</FieldError>}
        <ul className="flex flex-col gap-3">
          {members?.map((member) => (
            <li key={member.id} className="flex items-center gap-2">
              <div className="grid min-w-0 flex-1 leading-tight">
                <span className="truncate text-sm font-medium">{member.name}</span>
                <span className="truncate text-xs text-muted-foreground">{member.email}</span>
              </div>
              <SearchSelect
                ariaLabel={t('Tingkat')}
                className="w-32 shrink-0"
                value={member.level}
                disabled={member.level === 'owner' && !team?.can_own}
                options={(member.level === 'owner' && !team?.can_own ? (['owner'] as Level[]) : levels).map((level) => ({ value: level, label: levelLabel(level) }))}
                onChange={(v) => void changeMember(member, v as Level)}
              />
              <Button type="button" variant="ghost" size="icon" aria-label={t('Hapus')} onClick={() => void changeMember(member, null)}>
                <Trash2Icon />
              </Button>
            </li>
          ))}
        </ul>
        <Field data-invalid={!!errors.email}>
          <FieldLabel htmlFor="m-email">{t('Email anggota baru')}</FieldLabel>
          <Input id="m-email" type="email" value={invite.email} aria-invalid={!!errors.email} onChange={(e) => setInvite({ ...invite, email: e.target.value })} />
          {errors.email && <FieldError>{errors.email[0]}</FieldError>}
        </Field>
        <Field data-invalid={!!errors.name}>
          <FieldLabel htmlFor="m-name">{t('Nama (bila belum punya akun)')}</FieldLabel>
          <Input id="m-name" value={invite.name} aria-invalid={!!errors.name} onChange={(e) => setInvite({ ...invite, name: e.target.value })} />
          {errors.name && <FieldError>{errors.name[0]}</FieldError>}
        </Field>
        <Field>
          <FieldLabel htmlFor="m-level">{t('Tingkat')}</FieldLabel>
          <SearchSelect
            id="m-level"
            value={invite.level}
            options={levels.map((level) => ({ value: level, label: levelLabel(level) }))}
            onChange={(v) => setInvite({ ...invite, level: v as Level })}
          />
        </Field>
      </FormDrawer>

      <NoticeDialog
        open={removing !== null}
        tone="danger"
        title={t('Hapus perusahaan?')}
        description={t('{nama} dan keanggotaannya dihapus. Data aplikasi milik perusahaan ini tidak ikut terhapus.', { nama: removing?.name })}
        confirmLabel={t('Hapus')}
        onConfirm={() => void remove()}
        onCancel={() => setRemoving(null)}
      />
    </div>
  );
}
