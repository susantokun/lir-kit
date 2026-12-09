import { router, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, SendIcon, Trash2Icon, UsersIcon, XIcon } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { Checkbox } from '../ui/checkbox';
import { Field, FieldError, FieldLabel } from '../ui/field';
import { Input } from '../ui/input';
import { Skeleton } from '../ui/skeleton';
import { DatePicker } from '../date-picker';
import { HelpLabel } from '../help-label';
import { ApiError, api, notify, t } from '../adapters';
import { CollapsibleCard } from '../collapsible-card';
import { PageActions } from '../layouts/page-actions';
import { SearchSelect } from '../search-select';
import { NoticeDialog } from '../shell/notice-dialog';
import type { SharedTenancy } from '../shell/tenant-switcher';
import { CompanyIdentityFields, type Identity, draftOf, identityChanged, saveIdentity } from './company-identity';
import { PromoteMember } from './promote-member';
import { RenewalHistory } from './renewal-history';
import { LEVELS, type Company, type Level, type Listing, type SubscriptionStatus, errorText, levelHint, levelLabel } from './shared';

type Member = { id: string; name: string; email: string; level: Level; is_self: boolean };
type Invitation = { id: string; email: string; level: Level; expired: boolean };
type Detail = {
  company: Company;
  members: Member[];
  invitations: Invitation[];
  subscription: { package: string | null; expires_at: string | null; max_users: number | null; status: SubscriptionStatus };
  packages: { code: string; name: string }[];
  can_subscribe: boolean;
  /** Null bila perusahaan tidak punya sendiri. */
  identity?: Identity | null;
  identity_from_site?: boolean;
};
type Errors = Record<string, string[]>;

/**
 * Halaman satu perusahaan, dicari lewat slug: nama, pemilik dan admin, undangan yang menunggu, dan untuk superadmin,
 * langganan serta penghapusan perusahaan. Anggota biasa dikelola di layar pengguna (`usersPath`, null untuk
 * menghilangkan jalannya).
 */
export function CompanyPanel({
  slug,
  basePath = '/settings/companies',
  usersPath = '/access/users',
}: {
  slug: string;
  basePath?: string;
  usersPath?: string | null;
}) {
  const { features, tenancy } = usePage<{ features?: Record<string, boolean>; tenancy?: SharedTenancy | null }>().props;
  const accessOn = features?.access !== false;
  const [detail, setDetail] = useState<Detail | null>(null);
  const [missing, setMissing] = useState(false);
  const [name, setName] = useState('');
  const [address, setAddress] = useState('');
  const [active, setActive] = useState(true);
  const [draft, setDraft] = useState(draftOf);
  const [email, setEmail] = useState('');
  const [level, setLevel] = useState<Level>('member');
  const [plan, setPlan] = useState({ package: '', expires_at: '', max_users: '' });
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);
  const [removing, setRemoving] = useState(false);
  const [leaving, setLeaving] = useState<Member | null>(null);

  const show = useCallback((next: Detail) => {
    setDetail(next);
    setName(next.company.name);
    setAddress(next.company.slug);
    setActive(next.company.is_active);
    setDraft(draftOf(next.identity));
    setPlan({
      package: next.subscription.package ?? '',
      expires_at: next.subscription.expires_at ?? '',
      max_users: next.subscription.max_users?.toString() ?? '',
    });
  }, []);

  const load = useCallback(async () => {
    try {
      const company = (await api<Listing>('/tenants')).data.find((c) => c.slug === slug);

      if (!company?.can_manage) {
        setMissing(true);

        return;
      }

      show(await api<Detail>(`/tenants/${company.id}`));
    } catch (e) {
      notify(errorText(e), true);
    }
  }, [slug, show]);

  useEffect(() => {
    void load();
  }, [load]);

  if (missing) {
    return <p className="text-sm text-muted-foreground">{t('Perusahaan ini tidak ada atau Anda tidak boleh mengelolanya.')}</p>;
  }

  if (!detail) {
    return <Skeleton className="h-48 w-full" />;
  }

  const { company } = detail;
  const levels = company.can_own ? LEVELS : LEVELS.filter((l) => l !== 'owner');
  // Pemilik hanya disebut kepada yang boleh menunjuknya, atau bila memang ada yang tampil.
  const ownersShown = company.can_own || detail.members.some((member) => member.level === 'owner');

  /** Mengirim perubahan; jawabannya, bila berupa seluruh halaman lagi, ditampilkan. */
  const send = async (url: string, method: string, body: unknown, done: string): Promise<boolean> => {
    setBusy(true);
    setErrors({});

    try {
      const next = await api<Partial<Detail>>(url, { method, body });

      if (next.company) {
        show(next as Detail);
      } else {
        await load();
      }

      notify(done);

      return true;
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});

      if (!error.errors || error.errors.user || error.errors.tenant) {
        notify(errorText(e), true);
      }

      return false;
    } finally {
      setBusy(false);
    }
  };

  const submit = (run: () => void) => (event: FormEvent) => {
    event.preventDefault();
    run();
  };

  const invite = async () => {
    if (await send(`/tenants/${company.id}/invitations`, 'POST', { email, level }, t('Undangan dikirim ke {email}.', { email }))) {
      setEmail('');
    }
  };

  /** Layar pengguna menampilkan perusahaan aktif, jadi perusahaan ini dijadikan aktif dulu. */
  const openUsers = async (path: string) => {
    try {
      await api('/tenants/switch', { method: 'POST', body: { tenant: company.id } });
      router.visit(path);
    } catch (e) {
      notify(errorText(e), true);
    }
  };

  /**
   * Satu tombol untuk keduanya: identitas dulu, agar gambar atau alamat yang ditolak membiarkan semua seperti diketik,
   * lalu nama, slug, dan status.
   */
  const saveCompany = async () => {
    const slug = address.replace(/-$/, '');
    const moved = slug !== company.slug;
    const body = { name, is_active: active, ...(moved ? { slug } : {}) };

    if (detail.identity && identityChanged(detail.identity, draft)) {
      setBusy(true);
      setErrors({});

      try {
        await saveIdentity(company.id, draft);
      } catch (e) {
        const error = e as ApiError;
        setErrors(error.errors ?? {});

        if (!error.errors) {
          notify(error.message, true);
        }

        return;
      } finally {
        setBusy(false);
      }
    }

    if (!(await send(`/tenants/${company.id}`, 'PUT', body, t('Perusahaan disimpan.')))) {
      return;
    }

    // Alamat lama tidak lagi membuka apa pun.
    if (moved) {
      router.visit(`${basePath}/${slug}`);
    } else {
      router.reload();
    }
  };

  const removeMember = async (member: Member) => {
    setLeaving(null);

    if (await send(`/tenants/${company.id}/members/${member.id}`, 'DELETE', undefined, t('Anggota dikeluarkan.'))) {
      if (member.is_self) {
        // Yang tidak mengelola perusahaan lain tidak boleh lagi membuka daftar.
        const stillRuns = tenancy?.can_create || tenancy?.items.some((item) => item.id !== company.id && item.level !== 'member');
        router.visit(stillRuns ? basePath : '/');
      }
    }
  };

  const destroy = async () => {
    setRemoving(false);

    try {
      await api(`/tenants/${company.id}`, { method: 'DELETE' });
      notify(t('Perusahaan dihapus.'));
      router.visit(basePath);
    } catch (e) {
      notify(errorText(e), true);
    }
  };

  return (
    <div className="flex flex-col gap-4">
      <div>
        <Button variant="ghost" size="sm" onClick={() => router.visit(basePath)}>
          <ArrowLeftIcon data-icon="inline-start" />
          {t('Semua perusahaan')}
        </Button>
      </div>

      <div className="grid items-start gap-4 xl:grid-cols-2">
        <div className="flex min-w-0 flex-col gap-4">
          <CollapsibleCard
            defaultOpen
            title={company.name}
            description={detail.identity ? t('Nama, slug URL, status, dan identitas.') : t('Nama, slug URL, dan status.')}
          >
            <form
              className="@container flex flex-col gap-3"
              onSubmit={submit(() => void saveCompany())}
            >
              <div className="grid items-start gap-3 @sm:grid-cols-2">
                <Field data-invalid={!!errors.name}>
                  <FieldLabel htmlFor="company-name">{t('Nama perusahaan')}</FieldLabel>
                  <Input id="company-name" aria-required value={name} aria-invalid={!!errors.name} onChange={(e) => setName(e.target.value)} />
                  {errors.name && <FieldError>{errors.name[0]}</FieldError>}
                </Field>
                <Field data-invalid={!!errors.slug}>
                  <HelpLabel
                    htmlFor="company-slug"
                    help={
                      company.is_main
                        ? t('Slug perusahaan utama tidak bisa diubah.')
                        : t('Dipakai di tautan: /{slug}/… Mengubahnya memutus tautan lama.', { slug: address || company.slug })
                    }
                  >
                    {t('Slug URL')}
                  </HelpLabel>
                  <Input
                    id="company-slug"
                    aria-required={company.can_own && !company.is_main}
                    value={address}
                    maxLength={100}
                    disabled={!company.can_own || company.is_main}
                    aria-invalid={!!errors.slug}
                    onChange={(e) => setAddress(e.target.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-/, ''))}
                  />
                  {errors.slug && <FieldError>{errors.slug[0]}</FieldError>}
                </Field>
              </div>
              {detail.identity && (
                <CompanyIdentityFields identity={detail.identity} draft={draft} errors={errors} busy={busy} onChange={setDraft} />
              )}
              {detail.identity_from_site && (
                <p className="text-sm text-muted-foreground">{t('Logo dan favicon perusahaan utama mengikuti Pengaturan > Situs.')}</p>
              )}
              {!company.is_active && (
                <p className="text-sm text-muted-foreground">{t('Perusahaan ini nonaktif: tidak bisa dipakai sampai diaktifkan lagi.')}</p>
              )}
              {company.can_own && !company.is_main && (
                <label className="flex items-center gap-2 text-sm select-none">
                  <Checkbox checked={active} onCheckedChange={(v) => setActive(v === true)} />
                  {t('Aktif')}
                </label>
              )}
              <div>
                <Button type="submit" disabled={busy}>
                  {t('Simpan')}
                </Button>
              </div>
            </form>
          </CollapsibleCard>

          {detail.can_subscribe && (
            <CollapsibleCard
              title={t('Langganan')}
              description={t('Kosong berarti tanpa batas. Hanya Superadmin yang melihat bagian ini.')}
            >
              <form
                className="flex flex-col gap-3"
                onSubmit={submit(
                  () =>
                    void send(
                      `/tenants/${company.id}/subscription`,
                      'PUT',
                      {
                        ...(detail.packages.length > 0 ? { package: plan.package || null } : {}),
                        expires_at: plan.expires_at || null,
                        max_users: plan.max_users === '' ? null : Number(plan.max_users),
                      },
                      t('Langganan disimpan.'),
                    ),
                )}
              >
                <div className="grid gap-3 sm:grid-cols-2">
                  {detail.packages.length > 0 && (
                    <Field data-invalid={!!errors.package}>
                      <FieldLabel htmlFor="plan-package">{t('Paket')}</FieldLabel>
                      <SearchSelect
                        id="plan-package"
                        value={plan.package}
                        options={[{ value: '', label: t('Semua modul') }, ...detail.packages.map((p) => ({ value: p.code, label: p.name }))]}
                        onChange={(value) => setPlan({ ...plan, package: value })}
                      />
                    </Field>
                  )}
                  <Field data-invalid={!!errors.expires_at}>
                    <FieldLabel htmlFor="plan-expires">{t('Berlaku sampai')}</FieldLabel>
                    <DatePicker
                      id="plan-expires"
                      value={plan.expires_at}
                      invalid={!!errors.expires_at}
                      placeholder={t('Tanpa batas')}
                      onChange={(expires_at) => setPlan({ ...plan, expires_at })}
                    />
                    {errors.expires_at && <FieldError>{errors.expires_at[0]}</FieldError>}
                  </Field>
                  <Field data-invalid={!!errors.max_users}>
                    <FieldLabel htmlFor="plan-users">{t('Batas user')}</FieldLabel>
                    <Input id="plan-users" type="number" min={1} value={plan.max_users} onChange={(e) => setPlan({ ...plan, max_users: e.target.value })} />
                    {errors.max_users && <FieldError>{errors.max_users[0]}</FieldError>}
                  </Field>
                </div>
                <div>
                  <Button type="submit" disabled={busy}>
                    {t('Simpan langganan')}
                  </Button>
                </div>
              </form>
              <div className="flex flex-col gap-2">
                <span className="text-sm font-medium">{t('Riwayat pengajuan')}</span>
                <div className="overflow-hidden rounded-lg border">
                  <RenewalHistory url={`/tenants/${company.id}/renewals`} />
                </div>
              </div>
            </CollapsibleCard>
          )}
        </div>

        <div className="min-w-0">
          <CollapsibleCard
            defaultOpen
            title={ownersShown ? t('Pemilik & Admin') : t('Admin')}
            description={t('{n} anggota di perusahaan ini.', { n: company.members_count })}
          >
            <div className="@container flex flex-col gap-4">
              <dl className="grid gap-1.5 rounded-lg border bg-muted/20 p-3 text-sm">
                {(ownersShown ? LEVELS : levels).map((l) => (
                  <div key={l} className="grid gap-x-3 sm:grid-cols-[5rem_1fr]">
                    <dt className="font-medium">{levelLabel(l)}</dt>
                    <dd className="text-muted-foreground">{levelHint(l, ownersShown)}</dd>
                  </div>
                ))}
              </dl>

              <ul className="flex flex-col gap-3">
                {detail.members.map((member) => (
                  <li key={member.id} className="flex items-center gap-2">
                    <div className="grid min-w-0 flex-1 leading-tight">
                      <span className="truncate text-sm font-medium">{member.name}</span>
                      <span className="truncate text-xs text-muted-foreground">{member.email}</span>
                    </div>
                    <SearchSelect
                      ariaLabel={t('Tingkat')}
                      className="w-32 shrink-0"
                      value={member.level}
                      disabled={member.level === 'owner' && !company.can_own}
                      options={(member.level === 'owner' ? LEVELS : levels).map((l) => ({ value: l, label: levelLabel(l) }))}
                      onChange={(value) =>
                        void send(`/tenants/${company.id}/members/${member.id}`, 'PUT', { level: value }, t('Tingkat diubah.'))
                      }
                    />
                    <Button type="button" variant="ghost" size="icon" aria-label={t('Keluarkan')} onClick={() => setLeaving(member)}>
                      <Trash2Icon />
                    </Button>
                  </li>
                ))}
              </ul>

              {detail.invitations.length > 0 && (
                <div className="flex flex-col gap-2 border-t pt-3">
                  <span className="text-sm font-medium">{t('Undangan tertunda')}</span>
                  {detail.invitations.map((invitation) => (
                    <div key={invitation.id} className="flex items-center gap-2 text-sm">
                      <span className="min-w-0 flex-1 truncate">
                        {invitation.email} · {levelLabel(invitation.level)}
                      </span>
                      {invitation.expired && <Badge variant="outline">{t('Kedaluwarsa')}</Badge>}
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={t('Kirim ulang undangan')}
                        disabled={busy}
                        onClick={() => void send(`/tenants/${company.id}/invitations/${invitation.id}`, 'POST', undefined, t('Undangan dikirim ke {email}.', { email: invitation.email }))}
                      >
                        <SendIcon />
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={t('Batalkan undangan')}
                        disabled={busy}
                        onClick={() => void send(`/tenants/${company.id}/invitations/${invitation.id}`, 'DELETE', undefined, t('Undangan dibatalkan.'))}
                      >
                        <XIcon />
                      </Button>
                    </div>
                  ))}
                </div>
              )}

              {usersPath && accessOn && (
                <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                  <span>{t('Anggota biasa diatur di layar Pengguna.')}</span>
                  <Button type="button" variant="outline" size="sm" onClick={() => void openUsers(usersPath)}>
                    <UsersIcon data-icon="inline-start" />
                    {t('Buka Pengguna')}
                  </Button>
                </div>
              )}

              <PromoteMember
                key={company.id}
                companyId={company.id}
                levels={levels}
                busy={busy}
                title={ownersShown ? t('Jadikan Pemilik atau Admin') : t('Jadikan Admin')}
                onPromote={(member, to) => send(`/tenants/${company.id}/members/${member.id}`, 'PUT', { level: to }, t('Tingkat diubah.'))}
              />

              <p className="-mb-2 border-t pt-3 text-sm text-muted-foreground">{t('Orang bergabung setelah menerima undangan lewat email.')}</p>

              <form className="grid items-end gap-3 @md:grid-cols-[1fr_10rem_auto]" onSubmit={submit(() => void invite())}>
                <Field data-invalid={!!errors.email}>
                  <FieldLabel htmlFor="invite-email">{t('Email yang diundang')}</FieldLabel>
                  <Input id="invite-email" aria-required type="email" value={email} aria-invalid={!!errors.email} onChange={(e) => setEmail(e.target.value)} />
                </Field>
                <Field>
                  <FieldLabel htmlFor="invite-level">{t('Tingkat')}</FieldLabel>
                  <SearchSelect
                    id="invite-level"
                    required
                    value={level}
                    options={levels.map((l) => ({ value: l, label: levelLabel(l) }))}
                    onChange={(value) => setLevel(value as Level)}
                  />
                </Field>
                <Button type="submit" disabled={busy || email.trim() === ''}>
                  {t('Kirim undangan')}
                </Button>
                {errors.email && <FieldError className="@md:col-span-3">{errors.email[0]}</FieldError>}
              </form>
            </div>
          </CollapsibleCard>
        </div>
      </div>

      {company.can_delete && (
        <PageActions>
          <Button variant="destructive" onClick={() => setRemoving(true)}>
            <Trash2Icon data-icon="inline-start" />
            {t('Hapus perusahaan')}
          </Button>
        </PageActions>
      )}

      <NoticeDialog
        open={removing}
        tone="danger"
        title={t('Hapus perusahaan?')}
        description={t('{nama} dan keanggotaannya dihapus. Data aplikasi milik perusahaan ini tidak ikut terhapus.', { nama: company.name })}
        confirmLabel={t('Hapus')}
        onConfirm={() => void destroy()}
        onCancel={() => setRemoving(false)}
      />

      <NoticeDialog
        open={leaving !== null}
        tone="danger"
        title={leaving?.is_self ? t('Keluar dari perusahaan?') : t('Keluarkan anggota?')}
        description={
          leaving?.is_self
            ? t('Anda keluar dari {perusahaan} beserta peran Anda di sana, dan tidak bisa membukanya lagi sampai diundang kembali.', { perusahaan: company.name })
            : t('{nama} dikeluarkan dari {perusahaan} beserta perannya di sana. Akunnya tetap ada dan bisa diundang lagi.', {
                nama: leaving?.name ?? '',
                perusahaan: company.name,
              })
        }
        confirmLabel={leaving?.is_self ? t('Ya, keluar') : t('Keluarkan')}
        onConfirm={() => leaving && void removeMember(leaving)}
        onCancel={() => setLeaving(null)}
      />
    </div>
  );
}
