import { usePage } from '@inertiajs/react';
import { CopyIcon, PlugZapIcon, TriangleAlertIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Alert, AlertDescription } from './ui/alert';
import { Button } from './ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from './ui/card';
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
} from './ui/field';
import { Input } from './ui/input';
import { Skeleton } from './ui/skeleton';
import { Spinner } from './ui/spinner';
import { Switch } from './ui/switch';
import { ApiError, api, notify, t } from './adapters';
import { HelpLabel } from './help-label';

type Payload = {
  enabled: boolean;
  label: string;
  issuer: string;
  client_id: string;
  scopes: string;
  allowed_domains: string[];
  auto_create: boolean;
  require_verified_email: boolean;
  only: boolean;
  has_secret: boolean;
  /** False while the values still come from .env and config. */
  saved: boolean;
  callback_url: string;
};

type Form = {
  enabled: boolean;
  label: string;
  issuer: string;
  client_id: string;
  client_secret: string;
  scopes: string;
  allowed_domains: string;
  auto_create: boolean;
  require_verified_email: boolean;
  only: boolean;
};

/**
 * Starting points for common providers. Parts in capitals are yours to replace. `match` tells from the issuer which
 * one is in use, so the choice stays marked after those parts are filled in and after a reload.
 */
const PRESETS = [
  {
    name: 'Google',
    label: 'Google',
    issuer: 'https://accounts.google.com',
    match: /^https:\/\/accounts\.google\.com/i,
  },
  {
    name: 'Microsoft',
    label: 'Microsoft',
    issuer: 'https://login.microsoftonline.com/TENANT-ID/v2.0',
    match: /^https:\/\/login\.microsoftonline\.com\//i,
  },
  {
    name: 'Keycloak',
    label: 'SSO',
    issuer: 'https://sso.perusahaan.co.id/realms/NAMA-REALM',
    match: /\/realms\//i,
  },
  {
    name: 'Okta',
    label: 'Okta',
    issuer: 'https://NAMA.okta.com',
    match: /^https:\/\/[^/]+\.okta\.com/i,
  },
];

const formOf = (data: Payload): Form => ({
  enabled: data.enabled,
  label: data.label,
  issuer: data.issuer,
  client_id: data.client_id,
  client_secret: '',
  scopes: data.scopes,
  allowed_domains: data.allowed_domains.join(', '),
  auto_create: data.auto_create,
  require_verified_email: data.require_verified_email,
  only: data.only,
});

/**
 * Pengaturan > Metode Masuk: single sign-on through an OpenID Connect provider. Talks to /lir-kit/sso, and renders
 * nothing when that part of the kit is off.
 */
export function SsoSettingsCard() {
  const [data, setData] = useState<Payload | null>(null);
  const [form, setForm] = useState<Form | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState<'save' | 'test' | null>(null);
  // Known to be off from the shared prop `features`: no request that could only answer 404.
  const off = usePage<{ features?: Record<string, boolean> }>().props.features?.sso === false;
  const [missing, setMissing] = useState(off);

  const load = (payload: Payload) => {
    setData(payload);
    setForm(formOf(payload));
  };

  useEffect(() => {
    if (off) {
      return;
    }

    api<Payload>('/sso')
      .then(load)
      .catch((e: ApiError) => {
        if (e.status === 404) {
          setMissing(true);
        } else {
          notify(e.message, true);
        }
      });
  }, [off]);

  if (missing) {
    return null;
  }

  if (data === null || form === null) {
    return <Skeleton className="h-64 w-full" />;
  }

  const set = <K extends keyof Form>(key: K, value: Form[K]) =>
    setForm({ ...form, [key]: value });
  const error = (key: keyof Form) => errors[key]?.[0];

  const save = async () => {
    setBusy('save');
    setErrors({});

    try {
      load(await api<Payload>('/sso', { method: 'PUT', body: form }));
      notify(t('Pengaturan SSO disimpan.'));
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      if (!err.errors) {
        notify(err.message, true);
      }
    } finally {
      setBusy(null);
    }
  };

  const test = async () => {
    setBusy('test');
    setErrors({});

    try {
      const result = await api<{ ok: boolean; pesan: string }>('/sso/test', {
        method: 'POST',
        body: { issuer: form.issuer },
      });
      notify(result.pesan, !result.ok);
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      if (!err.errors) {
        notify(err.message, true);
      }
    } finally {
      setBusy(null);
    }
  };

  const copy = () =>
    navigator.clipboard
      .writeText(data.callback_url)
      .then(() => notify(t('Disalin.')))
      .catch(() => notify(t('Gagal menyalin.'), true));

  const text = (
    key: 'label' | 'issuer' | 'client_id' | 'scopes' | 'allowed_domains',
    label: string,
    options: { placeholder?: string; hint?: string; max?: number } = {},
  ) => (
    <Field data-invalid={!!error(key)}>
      <HelpLabel htmlFor={`sso-${key}`} help={options.hint}>{label}</HelpLabel>
      <Input
        id={`sso-${key}`}
        aria-required={(form.enabled && (key === 'issuer' || key === 'client_id')) || (form.auto_create && key === 'allowed_domains')}
        autoComplete="off"
        spellCheck={false}
        maxLength={options.max ?? 255}
        placeholder={options.placeholder}
        value={form[key]}
        aria-invalid={!!error(key)}
        onChange={(e) => set(key, e.target.value)}
      />
      {error(key) && <FieldError>{error(key)}</FieldError>}
    </Field>
  );

  const toggle = (
    key: 'enabled' | 'auto_create' | 'require_verified_email' | 'only',
    label: string,
    hint: string,
  ) => (
    <Field orientation="horizontal">
      <Switch
        id={`sso-${key}`}
        checked={form[key]}
        onCheckedChange={(on: boolean) => set(key, on)}
      />
      <div className="flex flex-col gap-1">
        <FieldLabel htmlFor={`sso-${key}`}>{label}</FieldLabel>
        <FieldDescription>{hint}</FieldDescription>
        {error(key) && <FieldError>{error(key)}</FieldError>}
      </div>
    </Field>
  );

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Masuk dengan SSO')}</CardTitle>
        <CardDescription>
          {t('Pengguna masuk lewat penyedia OpenID Connect, misalnya Google, Microsoft, atau Keycloak.')}
          {!data.saved && ` ${t('Isian saat ini berasal dari .env.')}`}
        </CardDescription>
      </CardHeader>
      <CardContent className="@container">
        <FieldGroup>
          {toggle(
            'enabled',
            t('Aktifkan SSO'),
            t('Tombol SSO muncul di halaman masuk. Cara masuk yang lain tetap berlaku.'),
          )}
          {form.enabled &&
            toggle(
              'only',
              t('Hanya lewat SSO'),
              t('Kata sandi dan kode email ditutup untuk semua orang. Nyalakan setelah Anda sendiri berhasil masuk lewat SSO. Darurat: php artisan lir-kit:sso-only off'),
            )}

          <Field>
            <FieldLabel>{t('Mulai dari penyedia')}</FieldLabel>
            <div className="flex flex-wrap gap-2">
              {PRESETS.map((preset) => (
                <Button
                  key={preset.name}
                  type="button"
                  size="sm"
                  variant={preset.match.test(form.issuer.trim()) ? 'default' : 'outline'}
                  aria-pressed={preset.match.test(form.issuer.trim())}
                  onClick={() =>
                    setForm({
                      ...form,
                      label: preset.label,
                      issuer: preset.issuer,
                    })
                  }
                >
                  {preset.name}
                </Button>
              ))}
            </div>
          </Field>

          <Field>
            <HelpLabel htmlFor="sso-callback" help={t('Daftarkan alamat ini sebagai "redirect URI" di penyedia, sama persis.')}>{t('Alamat callback')}</HelpLabel>
            <div className="flex gap-2">
              <Input
                id="sso-callback"
                readOnly
                className="font-mono text-xs"
                value={data.callback_url}
              />
              <Button
                type="button"
                variant="outline"
                size="icon"
                aria-label={t('Salin')}
                onClick={() => void copy()}
              >
                <CopyIcon />
              </Button>
            </div>
          </Field>

          {text('issuer', t('Alamat penyedia (issuer)'), {
            placeholder: 'https://accounts.google.com',
          })}
          <div className="grid items-start gap-4 @md:grid-cols-2">
            {text('client_id', 'Client ID')}
            <Field data-invalid={!!error('client_secret')}>
              <HelpLabel htmlFor="sso-secret" help={t('Disimpan terenkripsi dan tidak pernah dikirim kembali ke peramban.')}>Client Secret</HelpLabel>
              <Input
                id="sso-secret"
                aria-required={form.enabled && !data.has_secret}
                type="password"
                autoComplete="new-password"
                maxLength={500}
                placeholder={data.has_secret ? t('Tersimpan. Kosongkan bila tidak diganti.') : ''}
                value={form.client_secret}
                aria-invalid={!!error('client_secret')}
                onChange={(e) => set('client_secret', e.target.value)}
              />
              {error('client_secret') && <FieldError>{error('client_secret')}</FieldError>}
            </Field>
          </div>
          <div className="grid items-start gap-4 @md:grid-cols-2">
            {text('label', t('Nama di tombol'), {
              max: 40,
              hint: t('Tombol bertuliskan "Masuk dengan {name}".', { name: form.label || 'SSO' }),
            })}
            {text('scopes', 'Scope', { hint: t('Harus memuat "openid"; "email" diperlukan untuk mencocokkan akun.') })}
          </div>
          {text('allowed_domains', t('Domain email yang boleh masuk'), {
            max: 1000,
            placeholder: 'perusahaan.co.id, anak-usaha.co.id',
            hint: t('Pisahkan dengan koma. Kosong berarti semua akun yang sudah terdaftar.'),
          })}

          <div className="grid items-start gap-4 @md:grid-cols-2">
            {toggle(
              'auto_create',
              t('Buat akun otomatis'),
              t('Yang belum terdaftar dibuatkan akun tanpa peran. Wajib mengisi domain di atas.'),
            )}
            {toggle(
              'require_verified_email',
              t('Wajib email terverifikasi'),
              t('Email yang belum diverifikasi penyedia ditolak.'),
            )}
          </div>
          {!form.require_verified_email && (
            <Alert variant="destructive">
              <TriangleAlertIcon />
              <AlertDescription>
                {t('Matikan hanya bila email di penyedia dikendalikan organisasi Anda sendiri (mis. Microsoft satu tenant). Selain itu, orang lain bisa mengambil alih akun.')}
              </AlertDescription>
            </Alert>
          )}

          <div className="flex flex-wrap gap-2">
            <Button onClick={() => void save()} disabled={busy !== null}>
              {busy === 'save' && <Spinner data-icon="inline-start" />}
              {t('Simpan pengaturan SSO')}
            </Button>
            <Button
              type="button"
              variant="outline"
              onClick={() => void test()}
              disabled={busy !== null || !form.issuer}
            >
              {busy === 'test' ? (
                <Spinner data-icon="inline-start" />
              ) : (
                <PlugZapIcon data-icon="inline-start" />
              )}
              {t('Uji koneksi')}
            </Button>
          </div>
        </FieldGroup>
      </CardContent>
    </Card>
  );
}
