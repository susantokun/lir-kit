import {
  BadgeCheckIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  HistoryIcon,
  KeyRoundIcon,
  MailCheckIcon,
  MailIcon,
  MailPlusIcon,
  MoreHorizontalIcon,
  PencilIcon,
  PhoneIcon,
  PlusIcon,
  SearchIcon,
  SendIcon,
  ShieldCheckIcon,
  ShieldIcon,
  Trash2Icon,
  UserCheckIcon,
  UserRoundXIcon,
  UsersRoundIcon,
  XIcon,
} from 'lucide-react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { Card } from '../ui/card';
import { Checkbox } from '../ui/checkbox';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '../ui/dropdown-menu';
import { Field, FieldError, FieldLabel } from '../ui/field';
import { Input } from '../ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '../ui/input-group';
import { Skeleton } from '../ui/skeleton';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '../ui/dialog';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '../ui/table';
import { ApiError, api, notify, t } from '../adapters';
import { EmptyState } from '../empty-state';
import { FormDialog } from '../form-dialog';
import { FormDrawer } from '../form-drawer';
import { HelpLabel, HelpTip } from '../help-label';
import { PageActions } from '../layouts/page-actions';
import { LoginHistory, LoginHistorySkeleton, type LoginOverview } from '../login-history';
import { SearchSelect } from '../search-select';
import { StatCard } from '../stat-card';
import { pageLocale, timeAgo } from '../time-ago';
import { RolePicker, type RoleChoice } from './role-picker';
import { VerifiedBadge } from '../account/verified-badge';
import { TONES } from '../tones';
import { NoticeDialog } from '../shell/notice-dialog';
import { UserAvatar } from '../shell/user-menu';
import { cn } from '@/lib/utils';
import {
  AvatarField,
  EMPTY_PROFILE,
  ProfileFields,
  StatusFields,
  profileBody,
  statusName,
  type ProfileSupport,
  type ProfileValues,
  type UserStatus,
} from './user-profile-fields';

type RoleRef = { id: number | string; key: string; name: string };
type UserRow = {
  id: string;
  name: string;
  email: string;
  username?: string | null;
  /** Nilai awal untuk orang yang belum punya username. */
  suggested_username?: string | null;
  phone?: string | null;
  last_login_at?: string | null;
  online?: boolean;
  status: UserStatus | null;
  roles: RoleRef[];
  /** Hanya dikirim bila aplikasi menyimpan profil lengkap. */
  email_verified?: boolean;
  avatar?: string | null;
  birthday?: string | null;
  gender?: string | null;
  biodata?: string | null;
  status_reason?: string | null;
  suspended_until?: string | null;
  /** Hanya dikirim selama pengguna dipisah per perusahaan. False: hanya peran di sini yang bisa diubah. */
  managed?: boolean;
  /** Juga anggota perusahaan lain, jadi menghapus hanya mengeluarkannya dari perusahaan ini. */
  shared?: boolean;
};
type Listing = {
  /** Perusahaan yang membatasi daftar; kosong atau null bila pengguna tidak dipisah per perusahaan. */
  company?: string | null;
  data: UserRow[];
  meta: { total: number; page: number; last_page: number; per_page: number };
  roles: RoleChoice[];
  supports_status: boolean;
  supports_username?: boolean;
  supports_phone?: boolean;
  supports_activity?: boolean;
  supports_verification?: boolean; supports_reset_link?: boolean;
  /** Model pengguna memakai MustVerifyEmail: email verifikasi bisa dikirim ulang. */
  supports_verification_mail?: boolean;
  supports_profile?: ProfileSupport | null;
  statuses?: UserStatus[];
  stats: { total: number; active: number | null; inactive: number | null };
};
/** Bagian yang diubah dialog: semuanya (menambah), profil, atau peran. */
type Part = 'all' | 'profile' | 'roles';
type Form = {
  id: string | null;
  part: Part;
  name: string;
  email: string;
  username: string;
  phone: string;
  status: UserStatus;
  roles: (number | string)[];
  send_invitation: boolean;
  email_verified: boolean;
  /** Email yang diganti admin dinyatakan langsung terverifikasi. */
  email_vouched: boolean;
  avatar: string | null;
} & ProfileValues;

/** Warna lembut untuk inisial, dipilih dari nama agar tiap orang tetap dengan warnanya. */
const AVATAR_TINTS = [
  '[&_[data-slot=avatar-fallback]]:bg-sky-500/15 [&_[data-slot=avatar-fallback]]:text-sky-700 dark:[&_[data-slot=avatar-fallback]]:text-sky-300',
  '[&_[data-slot=avatar-fallback]]:bg-violet-500/15 [&_[data-slot=avatar-fallback]]:text-violet-700 dark:[&_[data-slot=avatar-fallback]]:text-violet-300',
  '[&_[data-slot=avatar-fallback]]:bg-emerald-500/15 [&_[data-slot=avatar-fallback]]:text-emerald-700 dark:[&_[data-slot=avatar-fallback]]:text-emerald-300',
  '[&_[data-slot=avatar-fallback]]:bg-amber-500/15 [&_[data-slot=avatar-fallback]]:text-amber-700 dark:[&_[data-slot=avatar-fallback]]:text-amber-300',
  '[&_[data-slot=avatar-fallback]]:bg-rose-500/15 [&_[data-slot=avatar-fallback]]:text-rose-700 dark:[&_[data-slot=avatar-fallback]]:text-rose-300',
];

/** Akun yang juga dipakai di tempat lain hanya dikeluarkan dari perusahaan, tidak pernah dihapus. */
const leaves = (user: UserRow | null) => user?.shared === true || user?.managed === false;

const tintOf = (name: string) =>
  AVATAR_TINTS[[...name].reduce((sum, c) => sum + c.charCodeAt(0), 0) % AVATAR_TINTS.length];

function UnverifiedBadge() {
  return (
    <Badge variant="outline" className="shrink-0 border-amber-500/40 text-amber-700 dark:text-amber-400">
      {t('Belum verifikasi')}
    </Badge>
  );
}

function RoleBadge({ role }: { role: RoleRef }) {
  return role.key === 'superadmin' ? (
    <Badge variant="outline" className={TONES.accent}>
      <ShieldCheckIcon data-icon="inline-start" />
      {role.name}
    </Badge>
  ) : (
    <Badge variant="secondary">{role.name}</Badge>
  );
}

function LastSeen({ user }: { user: UserRow }) {
  if (user.online) {
    return (
      <span className="text-sm font-medium text-emerald-700 dark:text-emerald-400">
        {t('Sedang aktif')}
      </span>
    );
  }

  return user.last_login_at ? (
    <span className="text-sm" title={new Date(user.last_login_at).toLocaleString(pageLocale())}>
      {timeAgo(user.last_login_at)}
    </span>
  ) : (
    <span className="text-sm text-muted-foreground">{t('Belum pernah masuk')}</span>
  );
}

const EMPTY: Form = {
  id: null,
  part: 'all',
  name: '',
  email: '',
  username: '',
  phone: '',
  status: 'active',
  roles: [],
  send_invitation: true,
  email_verified: true,
  email_vouched: false,
  avatar: null,
  ...EMPTY_PROFILE,
};

/**
 * Layar Pengguna: daftar orang beserta perannya, dengan pencarian dan halaman; undang, ubah nama, email, status,
 * dan peran, kirim ulang undangan, atau hapus. Memanggil GET/POST/PUT/DELETE /lir-kit/users.
 */
export function UsersPanel({ currentUserId }: { currentUserId?: string }) {
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [role, setRole] = useState('');
  const [status, setStatusFilter] = useState<'' | UserStatus | 'unverified'>('');
  const [page, setPage] = useState(1);
  const [listing, setListing] = useState<Listing | null>(null);
  const [loading, setLoading] = useState(true);
  const [form, setForm] = useState<Form | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);
  const [removing, setRemoving] = useState<UserRow | null>(null);
  const [deactivating, setDeactivating] = useState<UserRow | null>(null);
  const [reactivating, setReactivating] = useState<UserRow | null>(null);
  /** Orang yang akan diundang lagi: ini email sungguhan, jadi ditanyakan dulu. */
  const [inviting, setInviting] = useState<UserRow | null>(null);
  const [linking, setLinking] = useState<UserRow | null>(null);
  const [verifying, setVerifying] = useState<UserRow | null>(null);
  const [sending, setSending] = useState(false);
  /** Orang yang kata sandinya sedang diatur. */
  const [resetting, setResetting] = useState<UserRow | null>(null);
  const [password, setPassword] = useState('');
  const [passwordError, setPasswordError] = useState('');
  const [savingPassword, setSavingPassword] = useState(false);
  /** Orang yang riwayat masuknya dibuka; `history` tetap null selama dimuat. */
  const [viewing, setViewing] = useState<UserRow | null>(null);
  const [history, setHistory] = useState<LoginOverview | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebounced(search);
      setPage(1);
    }, 300);

    return () => window.clearTimeout(timer);
  }, [search]);

  const load = useCallback(async () => {
    setLoading(true);
    const query = new URLSearchParams({ page: String(page) });

    if (debounced) {
      query.set('q', debounced);
    }

    if (role) {
      query.set('role', role);
    }

    if (status === 'unverified') {
      query.set('verification', 'unverified');
    } else if (status) {
      query.set('status', status);
    }

    try {
      setListing(await api<Listing>(`/users?${query.toString()}`));
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setLoading(false);
    }
  }, [page, debounced, role, status]);

  useEffect(() => {
    void load();
  }, [load]);

  const edit = (user: UserRow | null, part: Part = 'profile') => {
    setErrors({});
    setForm(
      user
        ? {
            id: user.id,
            part,
            name: user.name,
            email: user.email,
            username: user.username || user.suggested_username || '',
            phone: user.phone ?? '',
            status: user.status ?? 'active',
            roles: user.roles.map((r) => r.id),
            send_invitation: false,
            email_verified: user.email_verified ?? false,
            email_vouched: false,
            avatar: user.avatar ?? null,
            password: '',
            password_confirmation: '',
            birthday: user.birthday ?? '',
            gender: user.gender ?? '',
            biodata: user.biodata ?? '',
            status_reason: user.status_reason ?? '',
            suspended_until: user.suspended_until ?? '',
          }
        : { ...EMPTY },
    );
  };

  /** Email diganti: verifikasi alamat lama tidak berlaku untuk alamat baru. */
  const emailChanged = (current: Form) => {
    const before = listing?.data.find((user) => user.id === current.id);

    return !!before && current.email.trim().toLowerCase() !== before.email.toLowerCase();
  };

  /** Kolom kanan laci: peran, verifikasi email, dan undangan, bila salah satunya bisa diatur. */
  const accessShown = (current: Form) =>
    current.part === 'all' || !!listing?.supports_profile || (!!listing?.supports_verification && !current.id);

  const save = async () => {
    if (!form) {
      return;
    }

    setSaving(true);
    setErrors({});

    const support = form.part === 'roles' ? null : listing?.supports_profile;

    try {
      const body = {
        name: form.name,
        email: form.email,
        roles: form.roles,
        // Hanya dikirim bila diisi, agar mengubah peran orang yang belum punya tetap bisa.
        ...(listing?.supports_username && form.username ? { username: form.username } : {}),
        // Tetap dikirim walau kosong, agar nomor bisa dihapus.
        ...(listing?.supports_phone ? { phone: form.phone.trim() || null } : {}),
        // Dengan profil lengkap, mengubah peran saja tidak menyentuh status (dan alasannya).
        ...(listing?.supports_status && (listing.supports_profile ? form.part !== 'roles' : !!form.id)
          ? { status: form.status }
          : {}),
        ...(form.id ? {} : { send_invitation: form.send_invitation }),
        ...(listing?.supports_verification && (!form.id || support) ? { email_verified: emailChanged(form) ? form.email_vouched : form.email_verified } : {}),
        ...(support ? profileBody(form, support, form.status) : {}),
      };
      const result = await api<{ invited?: boolean }>(form.id ? `/users/${form.id}` : '/users', {
        method: form.id ? 'PUT' : 'POST',
        body,
      });
      notify(
        form.id
          ? t('Pengguna diperbarui.')
          : result.invited
            ? t('Email ini sudah punya akun. Undangan bergabung dikirim ke {email}.', { email: form.email })
            : t('Pengguna ditambahkan.'),
      );
      setForm(null);
      await load();
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      if (!err.errors) {
        notify(err.message, true);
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
      const result = await api<{ detached?: boolean }>(`/users/${removing.id}`, { method: 'DELETE' });
      notify(result.detached ? t('Pengguna dikeluarkan dari perusahaan ini.') : t('Pengguna dihapus.'));
      setRemoving(null);
      await load();
    } catch (e) {
      const err = e as ApiError;
      notify(err.errors ? Object.values(err.errors).flat().join(' ') : err.message, true);
      setRemoving(null);
    }
  };

  const setStatus = async (user: UserRow, status: 'active' | 'inactive') => {
    try {
      await api(`/users/${user.id}`, {
        method: 'PUT',
        body: {
          name: user.name,
          email: user.email,
          roles: user.roles.map((r) => r.id),
          status,
        },
      });
      notify(
        status === 'active'
          ? t('Pengguna diaktifkan kembali.')
          : t('Pengguna dinonaktifkan.'),
      );
      await load();
    } catch (e) {
      const err = e as ApiError;
      notify(err.errors ? Object.values(err.errors).flat().join(' ') : err.message, true);
    }

    setDeactivating(null);
    setReactivating(null);
  };

  const invite = async (user: UserRow) => {
    setSending(true);

    try {
      await api(`/users/${user.id}/invite`, { method: 'POST' });
      notify(t('Undangan dikirim ke {email}.', { email: user.email }));
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSending(false);
      setInviting(null);
    }
  };

  const sendResetLink = async (user: UserRow) => {
    setSending(true);

    try {
      await api(`/users/${user.id}/reset-link`, { method: 'POST' });
      notify(t('Tautan reset kata sandi dikirim ke {email}.', { email: user.email }));
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSending(false);
      setLinking(null);
    }
  };

  const sendVerification = async (user: UserRow) => {
    setSending(true);

    try {
      await api(`/users/${user.id}/verification`, { method: 'POST' });
      notify(t('Email verifikasi dikirim ke {email}.', { email: user.email }));
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSending(false);
      setVerifying(null);
    }
  };

  const unverified = (user: UserRow) => !!listing?.supports_verification && user.email_verified === false;

  const askPassword = (user: UserRow) => {
    setPassword('');
    setPasswordError('');
    setResetting(user);
  };

  const resetPassword = async () => {
    if (!resetting) {
      return;
    }

    setSavingPassword(true);
    setPasswordError('');

    try {
      await api(`/users/${resetting.id}/reset-password`, { method: 'POST', body: { password } });
      notify(t('Kata sandi diatur ulang.'));
      setResetting(null);
    } catch (e) {
      const err = e as ApiError;
      setPasswordError(err.errors ? Object.values(err.errors).flat().join(' ') : err.message);
    } finally {
      setSavingPassword(false);
    }
  };

  const showHistory = async (user: UserRow) => {
    setViewing(user);
    setHistory(null);

    try {
      setHistory(await api<LoginOverview>(`/users/${user.id}/login-history`));
    } catch (e) {
      notify((e as ApiError).message, true);
      setViewing(null);
    }
  };

  /** Menonaktifkan seseorang meminta alasan bila alasan disimpan, jadi lewat form. */
  const deactivate = (user: UserRow) => {
    if (!listing?.supports_profile?.status_reason) {
      setDeactivating(user);

      return;
    }

    edit(user, 'profile');
    setForm((current) => current && { ...current, status: 'inactive', status_reason: '' });
  };

  const filtered = search !== '' || role !== '' || status !== '';

  const showOnly = (value: '' | UserStatus | 'unverified') => {
    setStatusFilter(value);
    setPage(1);
  };

  const reset = () => {
    setSearch('');
    setDebounced('');
    setRole('');
    showOnly('');
  };

  const meta = listing?.meta;
  const activityShown = !!listing?.supports_activity;
  const columns = 4 + (listing?.supports_status ? 1 : 0) + (activityShown ? 1 : 0);
  const error = (key: string) => errors[key]?.[0];

  return (
    <div className="flex flex-col gap-4">
      {listing && (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <StatCard
            icon={UsersRoundIcon}
            tone="primary"
            label={t('Total pengguna')}
            value={listing.stats.total}
            selected={status === ''}
            onSelect={() => showOnly('')}
          />
          {listing.stats.active !== null && (
            <StatCard
              icon={UserCheckIcon}
              tone="success"
              label={t('Aktif')}
              value={listing.stats.active}
              selected={status === 'active'}
              onSelect={() => showOnly('active')}
            />
          )}
          {listing.stats.inactive !== null && (
            <StatCard
              icon={UserRoundXIcon}
              tone="warning"
              label={t('Nonaktif')}
              value={listing.stats.inactive}
              selected={status === 'inactive'}
              onSelect={() => showOnly('inactive')}
            />
          )}
        </div>
      )}

      <PageActions>
        <Button onClick={() => edit(null)}>
          <PlusIcon data-icon="inline-start" />
          {t('Tambah pengguna')}
        </Button>
      </PageActions>

      <Card className="gap-0 overflow-hidden py-0">
        <div className="flex flex-col gap-2 border-b p-3 sm:flex-row sm:items-center">
          <div className="relative flex-1 sm:max-w-sm">
            <SearchIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              aria-label={t('Cari pengguna')}
              placeholder={
                listing?.supports_phone
                  ? t('Cari nama, email, username, atau telepon…')
                  : listing?.supports_username
                    ? t('Cari nama, email, atau username…')
                    : t('Cari nama atau email…')
              }
              className="pl-9"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          <div className="flex flex-wrap items-center gap-2 sm:ml-auto">
            {filtered && (
              <Button variant="ghost" size="sm" onClick={reset}>
                <XIcon data-icon="inline-start" />
                {t('Hapus filter')}
              </Button>
            )}
            {(listing?.supports_status || listing?.supports_verification) && (
              <SearchSelect
                ariaLabel={t('Filter status')}
                className="w-full sm:w-40"
                value={status}
                onChange={(v) => showOnly(v as '' | UserStatus | 'unverified')}
                options={[
                  { value: '', label: t('Semua status') },
                  ...(listing.supports_status
                    ? [
                        { value: 'active', label: t('Aktif') },
                        { value: 'inactive', label: t('Nonaktif') },
                        ...(listing.statuses ?? [])
                          .filter((s) => s === 'suspended' || s === 'banned')
                          .map((s) => ({ value: s, label: statusName(s) })),
                      ]
                    : []),
                  ...(listing.supports_verification ? [{ value: 'unverified', label: t('Belum verifikasi') }] : []),
                ]}
              />
            )}
            <SearchSelect
              ariaLabel={t('Filter peran')}
              className="w-full sm:w-48"
              searchPlaceholder={t('Cari peran…')}
              value={role}
              onChange={(v) => {
                setRole(v);
                setPage(1);
              }}
              options={[
                { value: '', label: t('Semua peran') },
                ...(listing?.roles.map((r) => ({ value: String(r.id), label: r.name })) ?? []),
              ]}
            />
          </div>
        </div>
        <Table>
          <TableHeader className="bg-muted/50">
            <TableRow>
              <TableHead className="pl-4">{t('Pengguna')}</TableHead>
              <TableHead className="hidden md:table-cell">{t('Kontak')}</TableHead>
              <TableHead>{t('Peran')}</TableHead>
              {listing?.supports_status && <TableHead>{t('Status')}</TableHead>}
              {activityShown && (
                <TableHead className="hidden lg:table-cell">{t('Terakhir masuk')}</TableHead>
              )}
              <TableHead className="w-16">
                <span className="sr-only">{t('Aksi')}</span>
              </TableHead>
            </TableRow>
          </TableHeader>
          <TableBody className={cn(loading && listing && 'opacity-60')}>
            {loading && !listing
              ? Array.from({ length: 4 }).map((_, i) => (
                  <TableRow key={i}>
                    <TableCell colSpan={columns}>
                      <Skeleton className="h-10 w-full" />
                    </TableCell>
                  </TableRow>
                ))
              : listing?.data.map((user) => (
                  <TableRow key={user.id}>
                    <TableCell className="py-3 pl-4">
                      <div className="flex items-center gap-3">
                        <span className="relative shrink-0">
                          <UserAvatar user={user} className={cn('size-10', tintOf(user.name))} />
                          {user.online && (
                            <span className="absolute right-0 bottom-0 size-3 rounded-full bg-emerald-500 ring-2 ring-card">
                              <span className="sr-only">{t('Sedang aktif')}</span>
                            </span>
                          )}
                        </span>
                        <div className="grid min-w-0 gap-0.5 leading-tight">
                          <span className="flex items-center gap-2">
                            <span className="truncate font-medium">{user.name}</span>
                            {user.id === currentUserId && (
                              <Badge variant="outline">{t('Anda')}</Badge>
                            )}
                          </span>
                          {user.username && (
                            <span className="truncate text-xs text-muted-foreground">
                              @{user.username}
                            </span>
                          )}
                          <span className="grid justify-items-start gap-1 text-xs text-muted-foreground md:hidden">
                            <span className="max-w-full truncate">{user.email}</span>
                            {unverified(user) && <UnverifiedBadge />}
                          </span>
                        </div>
                      </div>
                    </TableCell>
                    <TableCell className="hidden md:table-cell">
                      <div className="flex flex-col gap-1 text-sm">
                        <span className="flex items-center gap-2">
                          <MailIcon className="size-3.5 shrink-0 text-muted-foreground" />
                          {user.email}
                          {unverified(user) && <UnverifiedBadge />}
                        </span>
                        {listing.supports_phone && (
                          <span className="flex items-center gap-2 text-muted-foreground">
                            <PhoneIcon className="size-3.5 shrink-0" />
                            {user.phone || '—'}
                          </span>
                        )}
                      </div>
                    </TableCell>
                    <TableCell>
                      <div className="flex flex-wrap gap-1">
                        {user.roles.length === 0 && (
                          <span className="text-sm text-muted-foreground">{t('Tanpa peran')}</span>
                        )}
                        {user.roles.map((r) => (
                          <RoleBadge key={r.id} role={r} />
                        ))}
                      </div>
                    </TableCell>
                    {listing.supports_status && (
                      <TableCell>
                        <Badge
                          variant="outline"
                          className={user.status && user.status !== 'active' ? TONES.warning : TONES.success}
                          title={user.status_reason ?? undefined}
                        >
                          <span className="size-1.5 rounded-full bg-current" />
                          {user.status === 'suspended' || user.status === 'banned'
                            ? statusName(user.status)
                            : user.status === 'inactive'
                              ? t('Nonaktif')
                              : t('Aktif')}
                        </Badge>
                      </TableCell>
                    )}
                    {activityShown && (
                      <TableCell className="hidden lg:table-cell">
                        <LastSeen user={user} />
                      </TableCell>
                    )}
                    <TableCell>
                      <div className="flex justify-end">
                        <DropdownMenu>
                          <DropdownMenuTrigger
                            render={
                              <Button variant="ghost" size="icon-sm" aria-label={t('Aksi')} />
                            }
                          >
                            <MoreHorizontalIcon />
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end" className="min-w-60">
                            {user.managed !== false && (
                              <DropdownMenuItem onClick={() => edit(user, 'profile')}>
                                <PencilIcon className="text-muted-foreground" />
                                {t('Ubah profil')}
                              </DropdownMenuItem>
                            )}
                            <DropdownMenuItem onClick={() => edit(user, 'roles')}>
                              <ShieldIcon className="text-muted-foreground" />
                              {t('Ubah peran')}
                            </DropdownMenuItem>
                            {user.managed !== false && (
                              <>
                                <DropdownMenuItem onClick={() => setInviting(user)}>
                                  <SendIcon className="text-muted-foreground" />
                                  {t('Kirim ulang undangan')}
                                </DropdownMenuItem>
                                <DropdownMenuItem onClick={() => void showHistory(user)}>
                                  <HistoryIcon className="text-muted-foreground" />
                                  {t('Riwayat login')}
                                </DropdownMenuItem>
                              </>
                            )}
                            {user.id !== currentUserId && (
                              <>
                                {user.managed !== false && listing.supports_verification_mail && unverified(user) && (
                                  <DropdownMenuItem onClick={() => setVerifying(user)}>
                                    <MailCheckIcon className="text-muted-foreground" />
                                    {t('Kirim ulang verifikasi')}
                                  </DropdownMenuItem>
                                )}
                                {user.managed !== false && listing.supports_reset_link && (
                                  <DropdownMenuItem onClick={() => setLinking(user)}>
                                    <MailIcon className="text-muted-foreground" />
                                    {t('Kirim email reset kata sandi')}
                                  </DropdownMenuItem>
                                )}
                                {user.managed !== false && (
                                  <DropdownMenuItem onClick={() => askPassword(user)}>
                                    <KeyRoundIcon className="text-muted-foreground" />
                                    {t('Atur ulang kata sandi')}
                                  </DropdownMenuItem>
                                )}
                                <DropdownMenuSeparator />
                                {user.managed !== false && listing.supports_status &&
                                  (user.status && user.status !== 'active' ? (
                                    <DropdownMenuItem onClick={() => setReactivating(user)}>
                                      <UserCheckIcon className="text-muted-foreground" />
                                      {t('Aktifkan kembali')}
                                    </DropdownMenuItem>
                                  ) : (
                                    <DropdownMenuItem
                                      variant="destructive"
                                      onClick={() => deactivate(user)}
                                    >
                                      <UserRoundXIcon />
                                      {t('Nonaktifkan')}
                                    </DropdownMenuItem>
                                  ))}
                                <DropdownMenuItem
                                  variant="destructive"
                                  onClick={() => setRemoving(user)}
                                >
                                  <Trash2Icon />
                                  {leaves(user) ? t('Keluarkan dari perusahaan') : t('Hapus')}
                                </DropdownMenuItem>
                              </>
                            )}
                          </DropdownMenuContent>
                        </DropdownMenu>
                      </div>
                    </TableCell>
                  </TableRow>
                ))}
            {listing && listing.data.length === 0 && (
              <TableRow className="hover:bg-transparent">
                <TableCell colSpan={columns} className="py-12">
                  <EmptyState
                    icon={UsersRoundIcon}
                    title={t('Tidak ada pengguna yang cocok.')}
                    className="border-0 bg-transparent py-4"
                  >
                    {filtered && (
                      <Button variant="outline" size="sm" onClick={reset}>
                        {t('Hapus filter')}
                      </Button>
                    )}
                  </EmptyState>
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
        {meta && meta.total > 0 && (
          <div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-sm">
            <span className="text-muted-foreground">
              {t('Menampilkan {dari}-{sampai} dari {total}', {
                dari: (meta.page - 1) * meta.per_page + 1,
                sampai: (meta.page - 1) * meta.per_page + (listing?.data.length ?? 0),
                total: meta.total,
              })}
            </span>
            {meta.last_page > 1 && (
              <div className="flex items-center gap-2">
                <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                  <ChevronLeftIcon data-icon="inline-start" />
                  {t('Sebelumnya')}
                </Button>
                <span className="tabular-nums">
                  {meta.page} / {meta.last_page}
                </span>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage(page + 1)}
                >
                  {t('Berikutnya')}
                  <ChevronRightIcon data-icon="inline-end" />
                </Button>
              </div>
            )}
          </div>
        )}
      </Card>

      <FormDrawer
        open={form !== null && form.part !== 'roles'}
        onClose={() => setForm(null)}
        title={
          form?.part === 'roles'
            ? t('Ubah peran')
            : form?.id
              ? t('Ubah profil')
              : t('Tambah pengguna')
        }
        description={
          form?.id
            ? undefined
            : listing?.company
              ? t('Pengguna masuk ke {company}. Email yang sudah punya akun menerima undangan bergabung.', { company: listing.company })
              : t('Pengguna baru menerima email undangan untuk masuk.')
        }
        submitLabel={form?.id ? t('Simpan') : t('Tambah')}
        busy={saving}
        onSubmit={save}
        side="bottom"
      >
        {form && (
          <>
            {error('user') && <FieldError>{error('user')}</FieldError>}
            <div className={cn('grid items-start gap-6', accessShown(form) && 'lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]')}>
              <div className="flex min-w-0 flex-col gap-4">
                {form.part !== 'roles' && form.id && listing?.supports_profile?.avatar && (
                  <AvatarField
                    userId={form.id}
                    name={form.name}
                    avatar={form.avatar}
                    onChanged={() =>
                      void api<Listing>(`/users?page=${page}`).then((next) => {
                        const avatar = next.data.find((u) => u.id === form.id)?.avatar ?? null;
                        setForm((current) => current && { ...current, avatar });
                        void load();
                      })
                    }
                  />
                )}
                {form.part !== 'roles' && (
                  <div className="grid items-start gap-4 sm:grid-cols-2">
                    <Field data-invalid={!!error('name')}>
                      <FieldLabel htmlFor="u-name">{t('Nama')}</FieldLabel>
                      <Input
                        id="u-name"
                        aria-required
                        value={form.name}
                        aria-invalid={!!error('name')}
                        onChange={(e) => setForm({ ...form, name: e.target.value })}
                      />
                      {error('name') && <FieldError>{error('name')}</FieldError>}
                    </Field>
                    <Field data-invalid={!!error('email')}>
                      <FieldLabel htmlFor="u-email">{t('Email')}</FieldLabel>
                      <InputGroup>
                        <InputGroupInput
                          id="u-email"
                          aria-required
                          type="email"
                          value={form.email}
                          aria-invalid={!!error('email')}
                          onChange={(e) => setForm({ ...form, email: e.target.value })}
                        />
                        {!!form.id &&
                          !emailChanged(form) &&
                          listing?.data.find((user) => user.id === form.id)?.email_verified && (
                            <InputGroupAddon align="inline-end">
                              <VerifiedBadge />
                            </InputGroupAddon>
                          )}
                      </InputGroup>
                      {error('email') && <FieldError>{error('email')}</FieldError>}
                    </Field>
                    {listing?.supports_username && (
                      <Field data-invalid={!!error('username')}>
                        <FieldLabel htmlFor="u-username">{t('Username')}</FieldLabel>
                        <Input
                          id="u-username"
                          autoComplete="off"
                          spellCheck={false}
                          maxLength={40}
                          placeholder={form.id ? undefined : t('Otomatis dari email')}
                          value={form.username}
                          aria-invalid={!!error('username')}
                          onChange={(e) =>
                            setForm({ ...form, username: e.target.value.toLowerCase() })
                          }
                        />
                        {error('username') && <FieldError>{error('username')}</FieldError>}
                      </Field>
                    )}
                    {listing?.supports_phone && (
                      <Field data-invalid={!!error('phone')}>
                        <FieldLabel htmlFor="u-phone">{t('Nomor telepon')}</FieldLabel>
                        <Input
                          id="u-phone"
                          type="tel"
                          inputMode="tel"
                          autoComplete="off"
                          maxLength={30}
                          placeholder="0812 3456 7890"
                          value={form.phone}
                          aria-invalid={!!error('phone')}
                          onChange={(e) => setForm({ ...form, phone: e.target.value })}
                        />
                        {error('phone') && <FieldError>{error('phone')}</FieldError>}
                      </Field>
                    )}
                    {listing?.supports_profile && (
                      <>
                        <ProfileFields
                          values={form}
                          support={listing.supports_profile}
                          editing={!!form.id}
                          isSelf={form.id === currentUserId}
                          errors={errors}
                          onChange={(values) => setForm({ ...form, ...values })}
                        />
                        {listing.supports_status && (
                          <StatusFields
                            status={form.status}
                            statuses={listing.statuses ?? []}
                            onStatus={(status) => setForm({ ...form, status })}
                            values={form}
                            support={listing.supports_profile}
                            errors={errors}
                            disabled={form.id === currentUserId}
                            onChange={(values) => setForm({ ...form, ...values })}
                          />
                        )}
                      </>
                    )}
                  </div>
                )}
              </div>
              {accessShown(form) && (
                <div className="flex min-w-0 flex-col gap-4 lg:border-l lg:pl-6">
                  {(form.part === 'all' || !!listing?.supports_profile) && (
                    <RolePicker
                      roles={listing?.roles ?? []}
                      value={form.roles[0] ?? null}
                      onChange={(id) => setForm({ ...form, roles: id === null ? [] : [id] })}
                      error={error('roles')}
                    />
                  )}
                  {/* Email yang sudah terverifikasi tidak perlu dicentang lagi, kecuali alamatnya diganti. */}
                  {form.part !== 'roles' &&
                    listing?.supports_verification &&
                    (!form.id ||
                      (listing.supports_profile &&
                        (emailChanged(form) || !listing.data.find((user) => user.id === form.id)?.email_verified))) && (
                    <div className="flex items-center gap-1">
                      <label className="flex items-center gap-2 text-sm select-none">
                        <Checkbox
                          checked={emailChanged(form) ? form.email_vouched : form.email_verified}
                          onCheckedChange={(on) =>
                            setForm(emailChanged(form) ? { ...form, email_vouched: !!on } : { ...form, email_verified: !!on })
                          }
                        />
                        <BadgeCheckIcon className="size-4 text-muted-foreground" />
                        {!form.id
                          ? t('Email langsung terverifikasi')
                          : emailChanged(form)
                            ? t('Email baru langsung terverifikasi')
                            : t('Email terverifikasi')}
                      </label>
                      <HelpTip>
                        {emailChanged(form)
                          ? t('Tanpa centang, tautan verifikasi dikirim ke email baru dan orangnya harus membuktikan email itu miliknya.')
                          : t('Hilangkan centang bila orangnya harus membuktikan sendiri bahwa email itu miliknya.')}
                      </HelpTip>
                    </div>
                  )}
                  {!form.id && (
                    <label className="flex items-center gap-2 text-sm select-none">
                      <Checkbox
                        checked={form.send_invitation}
                        onCheckedChange={(on) => setForm({ ...form, send_invitation: !!on })}
                      />
                      <MailPlusIcon className="size-4 text-muted-foreground" />
                      {t('Kirim email undangan sekarang')}
                    </label>
                  )}
                </div>
              )}
            </div>
          </>
        )}
      </FormDrawer>

      {/* Mengubah peran saja: dialog ringkas berisi orangnya, pilihan peran, dan apa yang dibuka peran itu. */}
      <FormDialog open={form?.part === 'roles'} onClose={() => setForm(null)} title={t('Ubah peran')} busy={saving} onSubmit={save}>
        {form?.part === 'roles' && (
          <div className="flex flex-col gap-4">
            <div className="flex items-center gap-3 rounded-lg border p-3">
              <UserAvatar user={{ name: form.name, avatar: form.avatar }} className={cn('size-10', tintOf(form.name))} />
              <div className="flex min-w-0 flex-col">
                <span className="truncate text-sm font-medium">{form.name}</span>
                <span className="truncate text-xs text-muted-foreground">{form.email}</span>
              </div>
            </div>
            {error('user') && <FieldError>{error('user')}</FieldError>}
            <RolePicker
              roles={listing?.roles ?? []}
              value={form.roles[0] ?? null}
              onChange={(id) => setForm({ ...form, roles: id === null ? [] : [id] })}
              error={error('roles')}
            />
          </div>
        )}
      </FormDialog>

      <FormDialog
        open={resetting !== null}
        onClose={() => setResetting(null)}
        title={t('Atur ulang kata sandi')}
        description={t('Kata sandi baru untuk {nama}. Semua sesinya diakhiri.', { nama: resetting?.name })}
        busy={savingPassword}
        onSubmit={resetPassword}
      >
        <Field data-invalid={!!passwordError}>
          <HelpLabel htmlFor="u-password" help={t('Gunakan kata sandi yang panjang dan tidak dipakai di layanan lain.')}>
            {t('Kata sandi baru')}
          </HelpLabel>
          <Input
            id="u-password"
            aria-required
            type="password"
            autoComplete="new-password"
            value={password}
            aria-invalid={!!passwordError}
            onChange={(e) => setPassword(e.target.value)}
          />
          {passwordError && <FieldError>{passwordError}</FieldError>}
        </Field>
      </FormDialog>

      <Dialog open={viewing !== null} onOpenChange={(open) => !open && setViewing(null)}>
        <DialogContent className="flex max-h-[88vh] flex-col gap-0 p-0 sm:max-w-4xl">
          <DialogHeader className="flex-row items-center gap-3 border-b p-4 pr-12 text-left">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
              <HistoryIcon className="size-5" />
            </span>
            <div className="flex min-w-0 flex-col gap-1">
              <DialogTitle>{t('Sesi & riwayat login')}</DialogTitle>
              <DialogDescription className="truncate">
                {viewing?.name} · {viewing?.email}
              </DialogDescription>
            </div>
          </DialogHeader>
          <div className="min-h-0 flex-1 overflow-y-auto p-4">
            {history === null ? <LoginHistorySkeleton /> : <LoginHistory {...history} />}
          </div>
        </DialogContent>
      </Dialog>

      <NoticeDialog
        open={inviting !== null}
        tone="info"
        icon={SendIcon}
        title={t('Kirim undangan ke {nama}?', { nama: inviting?.name })}
        description={t('Email undangan berisi cara masuk akan dikirim ke {email}.', {
          email: inviting?.email,
        })}
        confirmLabel={t('Ya, kirim undangan')}
        busy={sending}
        onConfirm={() => inviting && void invite(inviting)}
        onCancel={() => setInviting(null)}
        dismissible
      />

      <NoticeDialog
        open={linking !== null}
        tone="info"
        icon={MailIcon}
        title={t('Kirim reset kata sandi ke {nama}?', { nama: linking?.name })}
        description={t('Tautan untuk membuat kata sandi baru dikirim ke {email}. Kata sandi lamanya tetap berlaku sampai diganti.', {
          email: linking?.email,
        })}
        confirmLabel={t('Ya, kirim')}
        busy={sending}
        onConfirm={() => linking && void sendResetLink(linking)}
        onCancel={() => setLinking(null)}
        dismissible
      />

      <NoticeDialog
        open={verifying !== null}
        tone="info"
        icon={MailCheckIcon}
        title={t('Kirim ulang verifikasi ke {nama}?', { nama: verifying?.name })}
        description={t('Tautan verifikasi dikirim ke {email}. Selama belum diverifikasi, akun ini belum bisa memakai aplikasi.', {
          email: verifying?.email,
        })}
        confirmLabel={t('Ya, kirim')}
        busy={sending}
        onConfirm={() => verifying && void sendVerification(verifying)}
        onCancel={() => setVerifying(null)}
        dismissible
      />

      <NoticeDialog
        open={reactivating !== null}
        tone="info"
        icon={UserCheckIcon}
        title={t('Aktifkan kembali {nama}?', { nama: reactivating?.name })}
        description={t('Akun ini bisa masuk lagi dengan peran yang dimilikinya.')}
        confirmLabel={t('Ya, aktifkan')}
        onConfirm={() => reactivating && void setStatus(reactivating, 'active')}
        onCancel={() => setReactivating(null)}
        dismissible
      />

      <NoticeDialog
        open={removing !== null}
        tone="danger"
        title={leaves(removing) ? t('Keluarkan dari perusahaan?') : t('Hapus pengguna?')}
        description={
          leaves(removing)
            ? t('{nama} tidak lagi menjadi anggota {company}. Akunnya tetap ada.', { nama: removing?.name, company: listing?.company ?? '' })
            : t('{nama} tidak akan bisa masuk lagi. Tindakan ini tidak bisa dibatalkan.', { nama: removing?.name })
        }
        confirmLabel={leaves(removing) ? t('Ya, keluarkan') : t('Ya, hapus')}
        onConfirm={remove}
        onCancel={() => setRemoving(null)}
        dismissible
      />

      <NoticeDialog
        open={deactivating !== null}
        tone="danger"
        title={t('Nonaktifkan {nama}?', { nama: deactivating?.name })}
        description={t('Akun tidak bisa masuk lagi sampai diaktifkan kembali.')}
        confirmLabel={t('Ya, nonaktifkan')}
        onConfirm={() => deactivating && setStatus(deactivating, 'inactive')}
        onCancel={() => setDeactivating(null)}
        dismissible
      />
    </div>
  );
}
