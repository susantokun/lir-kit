import { usePage } from '@inertiajs/react';
import { CopyIcon, EyeIcon, PencilIcon, PlusIcon, RefreshCwIcon, SendIcon, Trash2Icon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useCallback, useEffect, useState } from 'react';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from './ui/card';
import { Checkbox } from './ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from './ui/dialog';
import { Field, FieldError, FieldLabel } from './ui/field';
import { Input } from './ui/input';
import { Skeleton } from './ui/skeleton';
import { ApiError, api, notify, t } from './adapters';
import { FormDrawer } from './form-drawer';
import { NoticeDialog } from './shell/notice-dialog';

type Option = { key: string; label: string };
type Token = {
  id: string;
  name: string;
  prefix: string;
  abilities: string[];
  owner: string | null;
  can_open: boolean;
  expires_at: string | null;
  expired: boolean;
  last_used_at: string | null;
};
type Hook = {
  id: string;
  url: string;
  events: string[];
  is_active: boolean;
  last: { status: string; response_code: number | null } | null;
};
type Delivery = {
  id: string;
  event: string;
  status: 'pending' | 'delivered' | 'failed';
  response_code: number | null;
  error: string | null;
  created_at: string;
};

type Errors = Record<string, string[]>;

const date = (value: string) => new Date(value).toLocaleDateString(document.documentElement.lang || 'id', { dateStyle: 'medium' });
const dateTime = (value: string) =>
  new Date(value).toLocaleString(document.documentElement.lang || 'id', { dateStyle: 'medium', timeStyle: 'short' });

const fail = (e: unknown) => {
  const err = e as ApiError;
  notify(err.errors ? Object.values(err.errors).flat().join(' ') : err.message, true);
};

/**
 * Apakah bagian integrasi menyala (prop bersama `features`). Siapa yang boleh memakai token API dan webhook diatur lewat
 * hak di tiap perusahaan: kartunya hilang sendiri bila server menjawab 403.
 */
function useFeature(name: 'api' | 'webhooks'): boolean {
  const features = usePage<{ features?: Record<string, boolean> }>().props.features;

  return features?.integrations !== false && features?.[name] !== false;
}

/**
 * Pengaturan > API & Webhook: token yang dipakai aplikasi luar untuk masuk. Memanggil /lir-kit/api-tokens dan tidak
 * menampilkan apa pun selama API mati.
 */
export function ApiTokensCard() {
  const on = useFeature('api');
  const [rows, setRows] = useState<Token[] | null>(null);
  const [options, setOptions] = useState<Option[]>([]);
  const [base, setBase] = useState('');
  const [missing, setMissing] = useState(!on);
  const [form, setForm] = useState<{ id: string | null; name: string; abilities: string[]; days: string; forever: boolean } | null>(null);
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);
  const [detail, setDetail] = useState<{ row: Token; token: string } | null>(null);
  const [revoking, setRevoking] = useState<Token | null>(null);
  const [renewing, setRenewing] = useState<Token | null>(null);

  const load = useCallback(() => {
    api<{ data: Token[]; abilities: Option[]; base_url: string }>('/api-tokens')
      .then((res) => {
        setRows(res.data);
        setOptions(res.abilities);
        setBase(res.base_url);
      })
      .catch((e: ApiError) => (e.status === 404 || e.status === 403 ? setMissing(true) : fail(e)));
  }, []);

  useEffect(() => {
    if (on) {
      load();
    }
  }, [on, load]);

  if (missing) {
    return null;
  }

  const open = (row: Token | null) => {
    setErrors({});
    setForm(
      row
        ? {
            id: row.id,
            name: row.name,
            // Hak yang tidak lagi diminta alamat API mana pun tidak bisa disimpan lagi.
            abilities: row.abilities.filter((key) => options.some((option) => option.key === key)),
            days: '',
            forever: row.expires_at === null,
          }
        : { id: null, name: '', abilities: [], days: '', forever: true },
    );
  };

  const reveal = async (row: Token) => {
    try {
      const res = await api<{ data: Token; token: string }>(`/api-tokens/${row.id}`);
      setDetail({ row: res.data, token: res.token });
    } catch (e) {
      fail(e);
    }
  };

  const save = async () => {
    if (!form) {
      return;
    }

    setBusy(true);
    setErrors({});
    // Tanpa angka pada token yang sudah ada, tanggal berakhirnya tetap.
    const expiry = form.forever ? { expires_in_days: null } : form.days === '' ? {} : { expires_in_days: Number(form.days) };

    try {
      const res = await api<{ data: Token; token?: string }>(form.id ? `/api-tokens/${form.id}` : '/api-tokens', {
        method: form.id ? 'PUT' : 'POST',
        body: { name: form.name, abilities: form.abilities, ...expiry },
      });
      setForm(null);
      notify(t('Token disimpan.'));
      load();

      if (res.token) {
        setDetail({ row: res.data, token: res.token });
      }
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      if (!err.errors) {
        notify(err.message, true);
      }
    } finally {
      setBusy(false);
    }
  };

  const revoke = async () => {
    try {
      await api(`/api-tokens/${revoking?.id}`, { method: 'DELETE' });
      notify(t('Token dicabut.'));
      load();
    } catch (e) {
      fail(e);
    }

    setRevoking(null);
  };

  const renew = async () => {
    try {
      const res = await api<{ data: Token; token: string }>(`/api-tokens/${renewing?.id}/regenerate`, { method: 'POST' });
      setDetail({ row: res.data, token: res.token });
      load();
    } catch (e) {
      fail(e);
    }

    setRenewing(null);
  };

  const labels = (keys: string[]) => keys.map((key) => options.find((option) => option.key === key)?.label ?? key).join(', ');

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Token API')}</CardTitle>
        <CardDescription>{t('Dipakai aplikasi lain untuk mengakses aplikasi ini. Token bertindak atas nama pembuatnya.')}</CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        {rows === null && <Skeleton className="h-16 w-full" />}
        {rows?.length === 0 && <p className="text-sm text-muted-foreground">{t('Belum ada token.')}</p>}
        {rows?.map((row) => (
          <Row
            key={row.id}
            title={row.name}
            badge={row.expired ? <Badge variant="destructive">{t('Kedaluwarsa')}</Badge> : null}
            lines={[
              `${row.prefix}… · ${row.owner ?? '-'}`,
              row.abilities.length ? labels(row.abilities) : t('Tanpa hak akses tambahan'),
              `${row.expires_at ? t('Berlaku sampai {tanggal}', { tanggal: date(row.expires_at) }) : t('Tanpa batas waktu')} · ${
                row.last_used_at ? t('Terakhir dipakai {waktu}', { waktu: dateTime(row.last_used_at) }) : t('Belum pernah dipakai')
              }`,
            ]}
          >
            {row.can_open && (
              <>
                <IconButton label={t('Lihat token')} onClick={() => reveal(row)}>
                  <EyeIcon />
                </IconButton>
                <IconButton label={t('Ubah')} onClick={() => open(row)}>
                  <PencilIcon />
                </IconButton>
              </>
            )}
            <IconButton label={t('Cabut')} onClick={() => setRevoking(row)}>
              <Trash2Icon />
            </IconButton>
          </Row>
        ))}
        <Button className="self-start" onClick={() => open(null)}>
          <PlusIcon data-icon="inline-start" />
          {t('Buat token')}
        </Button>
      </CardContent>

      <FormDrawer
        open={form !== null}
        onClose={() => setForm(null)}
        title={form?.id ? t('Ubah token') : t('Buat token')}
        busy={busy}
        onSubmit={save}
      >
        {form && (
          <>
            <Field data-invalid={!!errors.name}>
              <FieldLabel htmlFor="token-name">{t('Nama')}</FieldLabel>
              <Input
                id="token-name"
                aria-required
                maxLength={80}
                value={form.name}
                aria-invalid={!!errors.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
              />
              {errors.name && <FieldError>{errors.name[0]}</FieldError>}
            </Field>
            <Choices
              label={t('Hak akses token')}
              empty={t('Belum ada alamat API yang meminta hak akses.')}
              options={options}
              chosen={form.abilities}
              onChange={(abilities) => setForm({ ...form, abilities })}
              error={Object.entries(errors).find(([key]) => key.startsWith('abilities'))?.[1][0]}
            />
            <label className="flex items-center gap-2 text-sm select-none">
              <Checkbox checked={form.forever} onCheckedChange={(checked) => setForm({ ...form, forever: !!checked })} />
              {t('Tanpa batas waktu')}
            </label>
            {!form.forever && (
              <Field data-invalid={!!errors.expires_in_days}>
                <FieldLabel htmlFor="token-days">{t('Berlaku berapa hari dari sekarang')}</FieldLabel>
                <Input
                  id="token-days"
                  type="number"
                  min={1}
                  max={3650}
                  placeholder={form.id ? t('Kosongkan bila tidak diubah') : '90'}
                  value={form.days}
                  onChange={(e) => setForm({ ...form, days: e.target.value })}
                />
                {errors.expires_in_days && <FieldError>{errors.expires_in_days[0]}</FieldError>}
              </Field>
            )}
          </>
        )}
      </FormDrawer>

      <Dialog open={detail !== null} onOpenChange={(next) => !next && setDetail(null)}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{detail?.row.name}</DialogTitle>
            <DialogDescription>{t('Jangan bagikan token ini: siapa pun yang memegangnya bertindak atas nama pembuatnya.')}</DialogDescription>
          </DialogHeader>
          {detail && (
            <div className="flex min-w-0 flex-col gap-4">
              <Copyable id="token-value" label={t('Token')} value={detail.token} />
              <Copyable id="token-url" label={t('Alamat API')} value={`${base}/me`} />
              <Copyable id="token-header" label={t('Header')} value={`Authorization: Bearer ${detail.token}`} />
              <Button variant="outline" className="self-start" onClick={() => { setRenewing(detail.row); setDetail(null); }}>
                <RefreshCwIcon data-icon="inline-start" />
                {t('Buat ulang token')}
              </Button>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <NoticeDialog
        open={revoking !== null}
        tone="danger"
        title={t('Cabut token?')}
        description={t('Aplikasi yang memakai token "{nama}" langsung kehilangan akses.', { nama: revoking?.name })}
        confirmLabel={t('Ya, cabut')}
        onConfirm={revoke}
        onCancel={() => setRevoking(null)}
        dismissible
      />
      <NoticeDialog
        open={renewing !== null}
        tone="warning"
        title={t('Buat ulang token?')}
        description={t('Nilai lama langsung tidak berlaku. Aplikasi yang memakainya harus diisi nilai yang baru.')}
        confirmLabel={t('Ya, buat ulang')}
        onConfirm={renew}
        onCancel={() => setRenewing(null)}
        dismissible
      />
    </Card>
  );
}

/**
 * Pengaturan > API & Webhook: alamat yang dipanggil aplikasi ini saat sesuatu terjadi. Memanggil /lir-kit/webhooks
 * dan tidak menampilkan apa pun selama webhook mati.
 */
export function WebhooksCard() {
  const on = useFeature('webhooks');
  const [rows, setRows] = useState<Hook[] | null>(null);
  const [events, setEvents] = useState<Option[]>([]);
  const [missing, setMissing] = useState(!on);
  const [form, setForm] = useState<{ id: string | null; url: string; events: string[]; is_active: boolean } | null>(null);
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);
  const [detail, setDetail] = useState<{ row: Hook; secret: string; deliveries: Delivery[] } | null>(null);
  const [removing, setRemoving] = useState<Hook | null>(null);
  const [renewing, setRenewing] = useState<Hook | null>(null);

  const load = useCallback(() => {
    api<{ data: Hook[]; events: Option[] }>('/webhooks')
      .then((res) => {
        setRows(res.data);
        setEvents(res.events);
      })
      .catch((e: ApiError) => (e.status === 404 || e.status === 403 ? setMissing(true) : fail(e)));
  }, []);

  useEffect(() => {
    if (on) {
      load();
    }
  }, [on, load]);

  if (missing) {
    return null;
  }

  const open = (row: Hook | null) => {
    setErrors({});
    setForm(
      row ? { id: row.id, url: row.url, events: row.events, is_active: row.is_active } : { id: null, url: '', events: [], is_active: true },
    );
  };

  const show = async (row: Hook, secret?: string) => {
    try {
      const [value, history] = await Promise.all([
        secret ? Promise.resolve(secret) : api<{ secret: string }>(`/webhooks/${row.id}`).then((res) => res.secret),
        api<{ data: Delivery[] }>(`/webhooks/${row.id}/deliveries`),
      ]);
      setDetail({ row, secret: value, deliveries: history.data });
    } catch (e) {
      fail(e);
    }
  };

  const save = async () => {
    if (!form) {
      return;
    }

    setBusy(true);
    setErrors({});

    try {
      const res = await api<{ data: Hook; secret?: string }>(form.id ? `/webhooks/${form.id}` : '/webhooks', {
        method: form.id ? 'PUT' : 'POST',
        body: { url: form.url, events: form.events, is_active: form.is_active },
      });
      setForm(null);
      notify(t('Webhook disimpan.'));
      load();

      if (res.secret) {
        void show(res.data, res.secret);
      }
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      if (!err.errors) {
        notify(err.message, true);
      }
    } finally {
      setBusy(false);
    }
  };

  const test = async (row: Hook) => {
    try {
      const res = await api<{ ok: boolean; pesan: string }>(`/webhooks/${row.id}/test`, { method: 'POST' });
      notify(res.pesan, !res.ok);
      load();
    } catch (e) {
      fail(e);
    }
  };

  const remove = async () => {
    try {
      await api(`/webhooks/${removing?.id}`, { method: 'DELETE' });
      notify(t('Webhook dihapus.'));
      load();
    } catch (e) {
      fail(e);
    }

    setRemoving(null);
  };

  const renew = async () => {
    const row = renewing;
    setRenewing(null);

    if (!row) {
      return;
    }

    try {
      const res = await api<{ secret: string }>(`/webhooks/${row.id}/secret`, { method: 'POST' });
      void show(row, res.secret);
    } catch (e) {
      fail(e);
    }
  };

  const labels = (keys: string[]) => keys.map((key) => events.find((event) => event.key === key)?.label ?? key).join(', ');

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Webhook')}</CardTitle>
        <CardDescription>{t('Aplikasi ini memanggil alamat berikut saat sesuatu terjadi.')}</CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        {rows === null && <Skeleton className="h-16 w-full" />}
        {rows?.length === 0 && <p className="text-sm text-muted-foreground">{t('Belum ada webhook.')}</p>}
        {rows?.map((row) => (
          <Row
            key={row.id}
            title={row.url}
            badge={
              !row.is_active ? (
                <Badge variant="outline">{t('Nonaktif')}</Badge>
              ) : row.last?.status === 'failed' ? (
                <Badge variant="destructive">{t('Gagal terakhir')}</Badge>
              ) : null
            }
            lines={[labels(row.events)]}
          >
            <IconButton label={t('Lihat rahasia dan riwayat')} onClick={() => show(row)}>
              <EyeIcon />
            </IconButton>
            <IconButton label={t('Kirim percobaan')} onClick={() => test(row)}>
              <SendIcon />
            </IconButton>
            <IconButton label={t('Ubah')} onClick={() => open(row)}>
              <PencilIcon />
            </IconButton>
            <IconButton label={t('Hapus')} onClick={() => setRemoving(row)}>
              <Trash2Icon />
            </IconButton>
          </Row>
        ))}
        <Button className="self-start" onClick={() => open(null)}>
          <PlusIcon data-icon="inline-start" />
          {t('Tambah webhook')}
        </Button>
      </CardContent>

      <FormDrawer
        open={form !== null}
        onClose={() => setForm(null)}
        title={form?.id ? t('Ubah webhook') : t('Tambah webhook')}
        busy={busy}
        onSubmit={save}
      >
        {form && (
          <>
            <Field data-invalid={!!errors.url}>
              <FieldLabel htmlFor="hook-url">{t('Alamat (URL)')}</FieldLabel>
              <Input
                id="hook-url"
                aria-required
                spellCheck={false}
                maxLength={500}
                placeholder="https://"
                value={form.url}
                aria-invalid={!!errors.url}
                onChange={(e) => setForm({ ...form, url: e.target.value })}
              />
              {errors.url && <FieldError>{errors.url[0]}</FieldError>}
            </Field>
            <Choices
              label={t('Kejadian yang dikirim')}
              options={events}
              chosen={form.events}
              onChange={(chosen) => setForm({ ...form, events: chosen })}
              error={Object.entries(errors).find(([key]) => key.startsWith('events'))?.[1][0]}
            />
            <label className="flex items-center gap-2 text-sm select-none">
              <Checkbox checked={form.is_active} onCheckedChange={(checked) => setForm({ ...form, is_active: !!checked })} />
              {t('Aktif')}
            </label>
          </>
        )}
      </FormDrawer>

      <Dialog open={detail !== null} onOpenChange={(next) => !next && setDetail(null)}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle className="break-all">{detail?.row.url}</DialogTitle>
            <DialogDescription>
              {t('Penerima memeriksa header X-Lir-Signature dengan rahasia ini (HMAC SHA-256 dari "waktu.isi").')}
            </DialogDescription>
          </DialogHeader>
          {detail && (
            <div className="flex min-w-0 flex-col gap-4">
              <Copyable id="hook-secret" label={t('Rahasia tanda tangan')} value={detail.secret} />
              <Button variant="outline" className="self-start" onClick={() => { setRenewing(detail.row); setDetail(null); }}>
                <RefreshCwIcon data-icon="inline-start" />
                {t('Buat ulang rahasia')}
              </Button>
              <div className="flex flex-col gap-2">
                <span className="text-sm font-medium">{t('Pengiriman terakhir')}</span>
                {detail.deliveries.length === 0 && <p className="text-sm text-muted-foreground">{t('Belum ada pengiriman.')}</p>}
                <ul className="flex max-h-[30dvh] flex-col gap-2 overflow-y-auto">
                  {detail.deliveries.map((delivery) => (
                    <li key={delivery.id} className="flex items-start justify-between gap-3 text-sm">
                      <span className="flex min-w-0 flex-col">
                        <span>{delivery.event}</span>
                        <span className="text-xs text-muted-foreground">
                          {dateTime(delivery.created_at)}
                          {delivery.error ? ` · ${delivery.error}` : ''}
                        </span>
                      </span>
                      <Badge variant={delivery.status === 'failed' ? 'destructive' : delivery.status === 'delivered' ? 'secondary' : 'outline'}>
                        {delivery.status === 'delivered' ? t('Terkirim') : delivery.status === 'failed' ? t('Gagal') : t('Menunggu')}
                      </Badge>
                    </li>
                  ))}
                </ul>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <NoticeDialog
        open={removing !== null}
        tone="danger"
        title={t('Hapus webhook?')}
        description={t('Alamat ini tidak akan dipanggil lagi dan riwayatnya ikut dihapus.')}
        confirmLabel={t('Ya, hapus')}
        onConfirm={remove}
        onCancel={() => setRemoving(null)}
        dismissible
      />
      <NoticeDialog
        open={renewing !== null}
        tone="warning"
        title={t('Buat ulang rahasia?')}
        description={t('Penerima harus diisi rahasia yang baru, kalau tidak tanda tangannya tidak cocok.')}
        confirmLabel={t('Ya, buat ulang')}
        onConfirm={renew}
        onCancel={() => setRenewing(null)}
        dismissible
      />
    </Card>
  );
}

function Row({ title, badge, lines, children }: { title: string; badge: ReactNode; lines: string[]; children: ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-3 rounded-lg border p-3">
      <div className="flex min-w-0 flex-col gap-0.5">
        <span className="flex flex-wrap items-center gap-2 text-sm font-medium break-all">
          {title}
          {badge}
        </span>
        {lines.map((line) => (
          <span key={line} className="text-xs break-words text-muted-foreground">
            {line}
          </span>
        ))}
      </div>
      <div className="flex shrink-0 gap-1">{children}</div>
    </div>
  );
}

function IconButton({ label, onClick, children }: { label: string; onClick: () => void; children: ReactNode }) {
  return (
    <Button type="button" variant="ghost" size="icon" aria-label={label} title={label} onClick={onClick}>
      {children}
    </Button>
  );
}

function Choices({
  label,
  options,
  chosen,
  onChange,
  error,
  empty,
}: {
  label: string;
  options: Option[];
  chosen: string[];
  onChange: (chosen: string[]) => void;
  error?: string;
  empty?: string;
}) {
  return (
    <Field data-invalid={!!error}>
      <FieldLabel>{label}</FieldLabel>
      <div className="flex max-h-[40dvh] flex-col gap-2 overflow-y-auto rounded-lg border p-3">
        {options.length === 0 && <p className="text-sm text-muted-foreground">{empty}</p>}
        {options.map((option) => (
          <label key={option.key} className="flex items-center gap-2 text-sm select-none">
            <Checkbox
              checked={chosen.includes(option.key)}
              onCheckedChange={(checked) => onChange(checked ? [...chosen, option.key] : chosen.filter((key) => key !== option.key))}
            />
            {option.label}
          </label>
        ))}
      </div>
      {error && <FieldError>{error}</FieldError>}
    </Field>
  );
}

function Copyable({ id, label, value }: { id: string; label: string; value: string }) {
  const copy = () =>
    navigator.clipboard
      .writeText(value)
      .then(() => notify(t('Disalin.')))
      .catch(() => notify(t('Gagal menyalin.'), true));

  return (
    <Field>
      <FieldLabel htmlFor={id}>{label}</FieldLabel>
      <div className="flex gap-2">
        <Input id={id} readOnly value={value} className="font-mono text-xs" onFocus={(e) => e.target.select()} />
        <Button type="button" variant="outline" size="icon" aria-label={t('Salin')} title={t('Salin')} onClick={copy}>
          <CopyIcon />
        </Button>
      </div>
    </Field>
  );
}
