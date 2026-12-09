import { CheckIcon, LayoutGridIcon, LockIcon, PencilIcon, PlusIcon, SearchIcon, SearchXIcon, Trash2Icon, UsersIcon } from 'lucide-react';
import { type ReactNode, useCallback, useEffect, useState } from 'react';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { Card, CardContent } from '../ui/card';
import { Checkbox } from '../ui/checkbox';
import { Field, FieldError, FieldLabel } from '../ui/field';
import { Input } from '../ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '../ui/input-group';
import { Skeleton } from '../ui/skeleton';
import { cn } from '@/lib/utils';
import { ApiError, api, notify, t } from '../adapters';
import { FormDrawer } from '../form-drawer';
import { PageActions } from '../layouts/page-actions';
import { NoticeDialog } from '../shell/notice-dialog';

type Role = {
  id: number | string;
  key: string;
  name: string;
  description: string | null;
  is_system: boolean;
  permissions: string[];
  users_count: number;
};
type Group = { label: string; permissions: { key: string; label: string; description?: string }[] };
type Form = { id: number | string | null; name: string; description: string; permissions: string[]; system: boolean };
type Show = 'all' | 'picked' | 'unpicked';
type Hue = { chip: string; bar: string; tile: string; check: string };

/** Warna tiap menu hak akses, bergiliran menurut urutan menunya. */
const HUES: Hue[] = [
  { chip: 'bg-sky-500/15 text-sky-700 dark:text-sky-300', bar: 'bg-sky-500', tile: 'border-sky-500/40 bg-sky-500/5 hover:bg-sky-500/10', check: 'data-checked:border-sky-600 data-checked:bg-sky-600 dark:data-checked:bg-sky-600' },
  { chip: 'bg-violet-500/15 text-violet-700 dark:text-violet-300', bar: 'bg-violet-500', tile: 'border-violet-500/40 bg-violet-500/5 hover:bg-violet-500/10', check: 'data-checked:border-violet-600 data-checked:bg-violet-600 dark:data-checked:bg-violet-600' },
  { chip: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300', bar: 'bg-emerald-500', tile: 'border-emerald-500/40 bg-emerald-500/5 hover:bg-emerald-500/10', check: 'data-checked:border-emerald-600 data-checked:bg-emerald-600 dark:data-checked:bg-emerald-600' },
  { chip: 'bg-amber-500/15 text-amber-700 dark:text-amber-300', bar: 'bg-amber-500', tile: 'border-amber-500/40 bg-amber-500/5 hover:bg-amber-500/10', check: 'data-checked:border-amber-600 data-checked:bg-amber-600 dark:data-checked:bg-amber-600' },
  { chip: 'bg-rose-500/15 text-rose-700 dark:text-rose-300', bar: 'bg-rose-500', tile: 'border-rose-500/40 bg-rose-500/5 hover:bg-rose-500/10', check: 'data-checked:border-rose-600 data-checked:bg-rose-600 dark:data-checked:bg-rose-600' },
  { chip: 'bg-cyan-500/15 text-cyan-700 dark:text-cyan-300', bar: 'bg-cyan-500', tile: 'border-cyan-500/40 bg-cyan-500/5 hover:bg-cyan-500/10', check: 'data-checked:border-cyan-600 data-checked:bg-cyan-600 dark:data-checked:bg-cyan-600' },
  { chip: 'bg-orange-500/15 text-orange-700 dark:text-orange-300', bar: 'bg-orange-500', tile: 'border-orange-500/40 bg-orange-500/5 hover:bg-orange-500/10', check: 'data-checked:border-orange-600 data-checked:bg-orange-600 dark:data-checked:bg-orange-600' },
  { chip: 'bg-fuchsia-500/15 text-fuchsia-700 dark:text-fuchsia-300', bar: 'bg-fuchsia-500', tile: 'border-fuchsia-500/40 bg-fuchsia-500/5 hover:bg-fuchsia-500/10', check: 'data-checked:border-fuchsia-600 data-checked:bg-fuchsia-600 dark:data-checked:bg-fuchsia-600' },
  { chip: 'bg-teal-500/15 text-teal-700 dark:text-teal-300', bar: 'bg-teal-500', tile: 'border-teal-500/40 bg-teal-500/5 hover:bg-teal-500/10', check: 'data-checked:border-teal-600 data-checked:bg-teal-600 dark:data-checked:bg-teal-600' },
  { chip: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300', bar: 'bg-indigo-500', tile: 'border-indigo-500/40 bg-indigo-500/5 hover:bg-indigo-500/10', check: 'data-checked:border-indigo-600 data-checked:bg-indigo-600 dark:data-checked:bg-indigo-600' },
];
const NEUTRAL: Hue = { chip: 'bg-primary/10 text-primary', bar: 'bg-primary', tile: '', check: '' };

/**
 * Layar Peran: daftar peran dan haknya. Peran adalah kumpulan hak (daftarnya dari config 'lir-kit.permissions');
 * Superadmin bawaan memegang semuanya dan tidak bisa diubah. Memanggil /lir-kit/roles.
 */
export function RolesPanel() {
  const [roles, setRoles] = useState<Role[] | null>(null);
  const [groups, setGroups] = useState<Group[]>([]);
  const [form, setForm] = useState<Form | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);
  const [removing, setRemoving] = useState<Role | null>(null);
  const [query, setQuery] = useState('');
  const [show, setShow] = useState<Show>('all');
  const [focus, setFocus] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await api<{ roles: Role[]; groups: Group[] }>('/roles');
      setRoles(res.roles);
      setGroups(res.groups);
    } catch (e) {
      notify((e as ApiError).message, true);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const edit = (role: Role | null) => {
    setErrors({});
    setQuery('');
    setShow('all');
    setFocus(null);
    setForm(
      role
        ? {
            id: role.id,
            name: role.name,
            description: role.description ?? '',
            permissions: role.permissions,
            system: role.is_system,
          }
        : { id: null, name: '', description: '', permissions: [], system: false },
    );
  };

  const save = async () => {
    if (!form || form.system) {
      setForm(null);

      return;
    }

    setSaving(true);
    setErrors({});

    try {
      const res = await api<{ roles: Role[] }>(form.id ? `/roles/${form.id}` : '/roles', {
        method: form.id ? 'PUT' : 'POST',
        body: { name: form.name, description: form.description || null, permissions: form.permissions },
      });
      setRoles(res.roles);
      notify(t('Peran disimpan.'));
      setForm(null);
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      // Galat hak akses tampil di atas daftar hak yang panjang; diberi tahu juga agar tidak terlewat.
      if (!err.errors || err.errors.permissions) {
        notify(err.errors?.permissions?.[0] ?? err.message, true);
      }
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    if (!removing) {
      return;
    }

    try {
      const res = await api<{ roles: Role[] }>(`/roles/${removing.id}`, { method: 'DELETE' });
      setRoles(res.roles);
      notify(t('Peran dihapus.'));
    } catch (e) {
      const err = e as ApiError;
      notify(err.errors ? Object.values(err.errors).flat().join(' ') : err.message, true);
    }

    setRemoving(null);
  };

  const toggle = (key: string, on: boolean) =>
    form &&
    setForm({
      ...form,
      permissions: on ? [...form.permissions, key] : form.permissions.filter((p) => p !== key),
    });

  /** Hak yang ditawarkan editor ini; hitungan memakai ini agar sama dengan centang yang terlihat. */
  const offered = new Set(groups.flatMap((group) => group.permissions.map((p) => p.key)));

  /** Centang atau kosongkan semua hak dalam satu menu. */
  const toggleAll = (keys: string[], on: boolean) =>
    form &&
    setForm({
      ...form,
      permissions: on ? [...new Set([...form.permissions, ...keys])] : form.permissions.filter((p) => !keys.includes(p)),
    });

  return (
    <div className="flex flex-col gap-4">
      <PageActions>
        <Button onClick={() => edit(null)}>
          <PlusIcon data-icon="inline-start" />
          {t('Tambah peran')}
        </Button>
      </PageActions>

      {roles === null && <Skeleton className="h-24 w-full" />}
      <div className="grid gap-3 md:grid-cols-2">
        {roles?.map((role) => (
          <Card key={role.id}>
            <CardContent className="flex flex-col gap-3">
              <div className="flex items-start justify-between gap-3">
                <div className="grid gap-0.5">
                  <span className="flex items-center gap-2 font-medium">
                    {role.name}
                    {role.is_system && (
                      <Badge variant="outline">
                        <LockIcon data-icon="inline-start" />
                        {t('Bawaan')}
                      </Badge>
                    )}
                  </span>
                  {role.description && (
                    <span className="text-sm text-muted-foreground">{role.description}</span>
                  )}
                </div>
                <div className="flex shrink-0 gap-1">
                  <Button variant="ghost" size="icon" aria-label={t('Ubah')} onClick={() => edit(role)}>
                    <PencilIcon />
                  </Button>
                  {!role.is_system && (
                    <Button
                      variant="ghost"
                      size="icon"
                      aria-label={t('Hapus')}
                      onClick={() => setRemoving(role)}
                    >
                      <Trash2Icon />
                    </Button>
                  )}
                </div>
              </div>
              <p className="text-xs text-muted-foreground">
                {/* Peran bawaan memegang semuanya, termasuk hak yang tidak ditawarkan di editor ini. */}
                {role.is_system ? t('Semua hak akses') : t('{n} hak akses', { n: role.permissions.filter((key) => offered.has(key)).length })} ·{' '}
                {t('{n} pengguna', { n: role.users_count })}
              </p>
            </CardContent>
          </Card>
        ))}
      </div>

      <FormDrawer
        open={form !== null}
        onClose={() => setForm(null)}
        title={form?.system ? form.name : form?.id ? t('Ubah peran') : t('Tambah peran')}
        description={form?.system ? t('Peran bawaan memegang semua hak akses dan tidak bisa diubah.') : undefined}
        submitLabel={form?.system ? t('Tutup') : t('Simpan')}
        busy={saving}
        onSubmit={save}
        side="bottom"
        fullHeight
      >
        {form && (
          <>
            {error(errors, 'role') && <FieldError>{error(errors, 'role')}</FieldError>}
            {!form.system && (
              <div className="grid items-start gap-4 sm:grid-cols-2">
                <Field data-invalid={!!error(errors, 'name')}>
                  <FieldLabel htmlFor="r-name">{t('Nama peran')}</FieldLabel>
                  <Input
                    id="r-name"
                    aria-required
                    value={form.name}
                    aria-invalid={!!error(errors, 'name')}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                  />
                  {error(errors, 'name') && <FieldError>{error(errors, 'name')}</FieldError>}
                </Field>
                <Field>
                  <FieldLabel htmlFor="r-desc">{t('Keterangan')}</FieldLabel>
                  <Input
                    id="r-desc"
                    value={form.description}
                    onChange={(e) => setForm({ ...form, description: e.target.value })}
                  />
                </Field>
              </div>
            )}
            <PermissionPicker
              groups={groups}
              value={form.permissions}
              readOnly={form.system}
              users={roles?.find((role) => role.id === form.id)?.users_count ?? null}
              error={error(errors, 'permissions')}
              query={query}
              onQuery={setQuery}
              show={show}
              onShow={setShow}
              focus={focus}
              onFocus={setFocus}
              onToggle={toggle}
              onToggleAll={toggleAll}
            />
          </>
        )}
      </FormDrawer>

      <NoticeDialog
        open={removing !== null}
        tone="danger"
        title={t('Hapus peran?')}
        description={t('Peran "{nama}" akan dihapus. Peran yang masih dipakai pengguna tidak bisa dihapus.', {
          nama: removing?.name,
        })}
        confirmLabel={t('Ya, hapus')}
        onConfirm={remove}
        onCancel={() => setRemoving(null)}
        dismissible
      />
    </div>
  );
}

/**
 * Daftar hak akses yang tetap mudah dipakai walau menunya bertambah: navigasi per menu, pencarian, dan saring
 * yang dipilih atau belum.
 */
function PermissionPicker({
  groups,
  value,
  readOnly,
  users,
  error,
  query,
  onQuery,
  show,
  onShow,
  focus,
  onFocus,
  onToggle,
  onToggleAll,
}: {
  groups: Group[];
  value: string[];
  readOnly: boolean;
  users: number | null;
  error?: string;
  query: string;
  onQuery: (query: string) => void;
  show: Show;
  onShow: (show: Show) => void;
  focus: string | null;
  onFocus: (group: string | null) => void;
  onToggle: (key: string, on: boolean) => void;
  onToggleAll: (keys: string[], on: boolean) => void;
}) {
  const total = groups.reduce((sum, group) => sum + group.permissions.length, 0);
  // Hanya hak yang tampil di editor ini; hak tersembunyi yang masih dipegang peran tidak ikut dihitung.
  const picked = groups.flatMap((group) => group.permissions).filter((p) => value.includes(p.key)).length;
  const needle = query.trim().toLowerCase();
  const hueOf = (label: string) => HUES[Math.max(0, groups.findIndex((group) => group.label === label)) % HUES.length];

  const visible = groups
    .filter((group) => focus === null || group.label === focus)
    .map((group) => ({
      ...group,
      permissions: group.permissions.filter(
        (p) =>
          (show === 'all' || (show === 'picked') === value.includes(p.key)) &&
          (needle === '' || [p.label, p.description ?? '', p.key, group.label].some((text) => text.toLowerCase().includes(needle))),
      ),
    }))
    .filter((group) => group.permissions.length > 0);
  const shownKeys = visible.flatMap((group) => group.permissions.map((p) => p.key));
  const allShownPicked = shownKeys.length > 0 && shownKeys.every((key) => value.includes(key));

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
        <div className="flex flex-col gap-0.5">
          <span className="text-sm font-medium">{t('Hak akses')}</span>
          {users !== null && (
            <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
              <UsersIcon className="size-3.5" />
              {users > 0
                ? t('Dipakai {n} pengguna. Perubahan langsung berlaku untuk mereka.', { n: users })
                : t('Belum dipakai pengguna.')}
            </span>
          )}
        </div>
        <div className="flex min-w-48 flex-col gap-1">
          <span className="text-right text-xs text-muted-foreground tabular-nums">
            {t('{n} dari {total} dipilih', { n: picked, total })}
          </span>
          <Meter value={picked} total={total} />
        </div>
      </div>
      {error && <FieldError>{error}</FieldError>}

      <div className="grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
        {/* Daftar menu: di layar lebar jadi kolom kiri yang menempel, di layar kecil jadi deretan yang bisa digeser. */}
        <nav aria-label={t('Menu')} className="flex gap-1 overflow-x-auto pb-1 [scrollbar-width:thin] lg:sticky lg:top-0 lg:flex-col lg:overflow-visible lg:pb-0">
          <GroupButton
            label={t('Semua menu')}
            hue={NEUTRAL}
            icon={<LayoutGridIcon className="size-3.5" />}
            picked={picked}
            total={total}
            active={focus === null}
            onClick={() => onFocus(null)}
          />
          {groups.map((group) => (
            <GroupButton
              key={group.label}
              label={group.label}
              hue={hueOf(group.label)}
              picked={group.permissions.filter((p) => value.includes(p.key)).length}
              total={group.permissions.length}
              active={focus === group.label}
              onClick={() => onFocus(focus === group.label ? null : group.label)}
            />
          ))}
        </nav>

        <div className="flex min-w-0 flex-col gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <InputGroup className="min-w-48 flex-1">
              <InputGroupAddon>
                <SearchIcon />
              </InputGroupAddon>
              <InputGroupInput
                aria-label={t('Cari hak akses…')}
                placeholder={t('Cari hak akses…')}
                value={query}
                onChange={(e) => onQuery(e.target.value)}
              />
            </InputGroup>
            <div role="group" aria-label={t('Tampilkan')} className="flex rounded-lg border p-0.5">
              {(
                [
                  ['all', t('Semua')],
                  ['picked', t('Dipilih')],
                  ['unpicked', t('Belum dipilih')],
                ] as const
              ).map(([key, label]) => (
                <Button
                  key={key}
                  type="button"
                  size="xs"
                  variant={show === key ? 'secondary' : 'ghost'}
                  aria-pressed={show === key}
                  onClick={() => onShow(key)}
                >
                  {label}
                </Button>
              ))}
            </div>
            {!readOnly && shownKeys.length > 0 && (
              <Button type="button" variant="outline" size="sm" onClick={() => onToggleAll(shownKeys, !allShownPicked)}>
                {allShownPicked ? t('Kosongkan yang tampil') : t('Pilih semua yang tampil')}
              </Button>
            )}
          </div>

          {visible.length === 0 ? (
            <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed px-4 py-10 text-center text-sm text-muted-foreground">
              <SearchXIcon className="size-5" />
              {t('Tidak ada hak akses yang cocok.')}
            </div>
          ) : (
            visible.map((group) => {
              const keys = group.permissions.map((p) => p.key);
              const count = keys.filter((key) => value.includes(key)).length;
              const hue = hueOf(group.label);

              return (
                <section key={group.label} className="flex flex-col gap-2">
                  <header className="flex items-center gap-2">
                    <Initial label={group.label} hue={hue} />
                    <span className="text-sm font-medium">{group.label}</span>
                    <Badge variant="outline" className={cn('font-normal tabular-nums', count > 0 && cn('border-transparent', hue.chip))}>
                      {count}/{keys.length}
                    </Badge>
                    <span className="h-px flex-1 bg-border" />
                    {!readOnly && (
                      <Button type="button" variant="ghost" size="xs" onClick={() => onToggleAll(keys, count < keys.length)}>
                        {count < keys.length ? t('Pilih semua') : t('Kosongkan')}
                      </Button>
                    )}
                  </header>
                  <div className="grid gap-2 sm:grid-cols-2 2xl:grid-cols-3">
                    {group.permissions.map((p) => {
                      const on = value.includes(p.key);

                      return (
                        <label
                          key={p.key}
                          className={cn(
                            'flex cursor-pointer items-start gap-2.5 rounded-lg border p-3 text-sm transition-colors select-none hover:bg-muted/50 has-disabled:cursor-default',
                            on && hue.tile,
                          )}
                        >
                          <Checkbox
                            className={cn('mt-0.5', hue.check)}
                            disabled={readOnly}
                            checked={on}
                            onCheckedChange={(next) => onToggle(p.key, !!next)}
                          />
                          <span className="flex min-w-0 flex-col gap-0.5">
                            <span className="leading-snug font-medium">{p.label}</span>
                            {p.description && <span className="text-xs leading-snug text-muted-foreground">{p.description}</span>}
                          </span>
                        </label>
                      );
                    })}
                  </div>
                </section>
              );
            })
          )}
        </div>
      </div>
    </div>
  );
}

/** Satu menu di daftar kiri, dengan jumlah hak yang dipilih dan batangnya. */
function GroupButton({
  label,
  hue,
  icon,
  picked,
  total,
  active,
  onClick,
}: {
  label: string;
  hue: Hue;
  icon?: ReactNode;
  picked: number;
  total: number;
  active: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      aria-pressed={active}
      onClick={onClick}
      className={cn(
        'flex shrink-0 flex-col gap-1.5 rounded-lg border border-transparent px-3 py-2 text-left text-sm transition-colors outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50',
        active && 'border-border bg-muted',
      )}
    >
      <span className="flex items-center gap-2">
        <Initial label={label} hue={hue} icon={icon} />
        <span className={cn('min-w-0 flex-1 truncate', active && 'font-medium')}>{label}</span>
        {total > 0 && picked === total ? (
          <CheckIcon className={cn('size-3.5', hue.chip, 'bg-transparent')} />
        ) : (
          <span className="text-xs text-muted-foreground tabular-nums">
            {picked}/{total}
          </span>
        )}
      </span>
      <Meter value={picked} total={total} bar={hue.bar} className="hidden lg:block" />
    </button>
  );
}

/** Kotak kecil berwarna dengan huruf awal menu (atau ikon). */
function Initial({ label, hue, icon }: { label: string; hue: Hue; icon?: ReactNode }) {
  return (
    <span className={cn('flex size-6 shrink-0 items-center justify-center rounded-md text-xs font-semibold', hue.chip)}>
      {icon ?? label.trim().charAt(0).toUpperCase()}
    </span>
  );
}

function Meter({ value, total, bar = 'bg-primary', className }: { value: number; total: number; bar?: string; className?: string }) {
  return (
    <span className={cn('block h-1 w-full overflow-hidden rounded-full bg-muted', className)}>
      <span
        className={cn('block h-full rounded-full transition-[width]', bar)}
        style={{ width: `${total > 0 ? (value / total) * 100 : 0}%` }}
      />
    </span>
  );
}

function error(errors: Record<string, string[]>, key: string): string | undefined {
  return errors[key]?.[0];
}
