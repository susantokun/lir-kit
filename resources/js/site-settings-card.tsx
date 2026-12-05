import { router } from '@inertiajs/react';
import { GlobeIcon, ImageIcon, MailIcon, XIcon } from 'lucide-react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  Field,
  FieldError,
  FieldGroup,
  FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { ApiError, KIT_API, notify, t } from './adapters';
import { ImagePicker } from './image-picker';
import { PreviewCard } from './preview';
import { SaveBar } from './save-bar';
import { HelpLabel } from './help-label';

type Site = {
  name: string;
  tagline: string | null;
  contact_email: string | null;
  logo: string | null;
  favicon: string | null;
  default_name: string;
  /** The company whose identity this is; null for the application's. */
  company: string | null;
};

type Picture = { file: File | null; removed: boolean };

const NONE: Picture = { file: null, removed: false };

const xsrf = () => {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

  return match ? decodeURIComponent(match[1]) : '';
};

/** The settings routes of the kit take JSON; the pictures need multipart, so this one posts a form. */
async function post(form: FormData): Promise<Site> {
  const response = await fetch(`${KIT_API}/site`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
    body: form,
  });
  const data = (await response.json().catch(() => ({}))) as Partial<Site> & {
    message?: string;
    errors?: Record<string, string[]>;
  };

  if (!response.ok) {
    throw new ApiError(
      data.message ?? `HTTP ${response.status}`,
      response.status,
      data.errors,
    );
  }

  return data as Site;
}

/** A URL to show a chosen file before it is uploaded; the saved picture otherwise. */
function usePreview(picture: Picture, saved: string | null | undefined): string | null {
  const url = useMemo(
    () => (picture.file ? URL.createObjectURL(picture.file) : null),
    [picture.file],
  );

  useEffect(() => () => void (url && URL.revokeObjectURL(url)), [url]);

  return url ?? (picture.removed ? null : (saved ?? null));
}

function UploadBox({
  label,
  where,
  children,
}: {
  label: string;
  where: string;
  children: ReactNode;
}) {
  return (
    <div className="flex flex-col gap-3 rounded-xl border bg-muted/20 p-4">
      <div className="flex flex-col gap-0.5">
        <span className="text-sm font-medium">{label}</span>
        <span className="text-xs text-muted-foreground">{where}</span>
      </div>
      {children}
    </div>
  );
}

function Mark({ src, name, className }: { src: string | null; name: string; className: string }) {
  return src ? (
    <img src={src} alt="" className={`shrink-0 object-cover ${className}`} />
  ) : (
    <span
      className={`flex shrink-0 items-center justify-center bg-primary font-semibold text-primary-foreground ${className}`}
    >
      {name.slice(0, 1).toUpperCase()}
    </span>
  );
}

/** How the choices will look, before they are saved. */
function SitePreview({
  name,
  tagline,
  email,
  logo,
  favicon,
  signIn,
}: {
  signIn: boolean;
  name: string;
  tagline: string;
  email: string;
  logo: string | null;
  favicon: string | null;
}) {
  const caption = 'mb-1.5 text-xs font-medium text-muted-foreground';

  return (
    <PreviewCard
      title={t('Tampilan situs')}
      description={t('Berubah selagi Anda mengisi, sebelum disimpan.')}
    >
        <div>
          <p className={caption}>{t('Tab peramban')}</p>
          <div className="rounded-xl border bg-muted px-2 pt-2">
            <div className="flex w-4/5 items-center gap-2 rounded-t-lg border border-b-0 bg-card px-3 py-2">
              <Mark src={favicon} name={name} className="size-4 rounded-sm text-[0.6rem]" />
              <span className="truncate text-xs">{name}</span>
              <XIcon className="ml-auto size-3 shrink-0 text-muted-foreground" />
            </div>
          </div>
        </div>
        <div>
          <p className={caption}>{t('Menu samping')}</p>
          <div className="flex items-center gap-2.5 rounded-xl border bg-card p-3">
            <Mark src={logo} name={name} className="size-9 rounded-lg text-sm" />
            <div className="grid min-w-0 leading-tight">
              <span className="truncate text-sm font-semibold">{name}</span>
              {tagline && (
                <span className="truncate text-xs text-muted-foreground">{tagline}</span>
              )}
            </div>
          </div>
        </div>
        {signIn && (
          <div>
            <p className={caption}>{t('Halaman masuk')}</p>
            <div className="flex flex-col items-center gap-1.5 rounded-xl border bg-card p-4 text-center">
              <Mark src={logo} name={name} className="size-11 rounded-xl text-base" />
              <span className="max-w-full truncate text-sm font-semibold">{name}</span>
              {tagline && <span className="text-xs text-muted-foreground">{tagline}</span>}
              {email && (
                <span className="flex max-w-full items-center gap-1.5 text-xs text-muted-foreground">
                  <MailIcon className="size-3 shrink-0" />
                  <span className="truncate">{email}</span>
                </span>
              )}
            </div>
          </div>
        )}
    </PreviewCard>
  );
}

/**
 * Pengaturan > Situs: the site's name, a short line, a contact email, the logo and the favicon. Saved on the
 * server; share `LirKit::site()` with your pages (the Inertia prop `site`) to show them in the sidebar, the
 * sign-in pages and the browser tab.
 */
export function SiteSettingsCard() {
  const [saved, setSaved] = useState<Site | null>(null);
  const [form, setForm] = useState({ name: '', tagline: '', contact_email: '' });
  const [logo, setLogo] = useState<Picture>(NONE);
  const [favicon, setFavicon] = useState<Picture>(NONE);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);
  const logoPreview = usePreview(logo, saved?.logo);
  const faviconPreview = usePreview(favicon, saved?.favicon);

  const load = (site: Site) => {
    setSaved(site);
    setForm({
      name: site.name === site.default_name ? '' : site.name,
      tagline: site.tagline ?? '',
      contact_email: site.contact_email ?? '',
    });
    setLogo(NONE);
    setFavicon(NONE);
  };

  useEffect(() => {
    fetch(`${KIT_API}/site`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
      .then((r) => (r.ok ? (r.json() as Promise<Site>) : Promise.reject(new ApiError(`HTTP ${r.status}`, r.status))))
      .then(load)
      .catch((e: ApiError) => notify(e.message, true));
  }, []);

  const save = async () => {
    setSaving(true);
    setErrors({});

    const body = new FormData();
    body.set('name', form.name);
    body.set('tagline', form.tagline);
    body.set('contact_email', form.contact_email);

    if (logo.file) body.set('logo', logo.file);
    if (logo.removed) body.set('remove_logo', '1');
    if (favicon.file) body.set('favicon', favicon.file);
    if (favicon.removed) body.set('remove_favicon', '1');

    try {
      load(await post(body));
      notify(t('Pengaturan situs disimpan.'), false);
      router.reload({ only: ['site'] });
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

  const error = (key: string) => errors[key]?.[0];

  if (saved === null) {
    return (
      <div className="grid gap-6 lg:grid-cols-3">
        <Skeleton className="h-96 rounded-xl lg:col-span-2" />
        <Skeleton className="h-96 rounded-xl" />
      </div>
    );
  }

  const changed =
    form.name !== (saved.name === saved.default_name ? '' : saved.name) ||
    form.tagline !== (saved.tagline ?? '') ||
    form.contact_email !== (saved.contact_email ?? '') ||
    [logo, favicon].some((picture) => picture.file !== null || picture.removed);

  return (
    <div className="@container">
      <div className="grid items-start gap-6 @4xl:grid-cols-3">
        <div className="flex flex-col gap-6 @4xl:col-span-2">
          <Card>
            <CardHeader>
              <CardTitle>{t('Identitas situs')}</CardTitle>
              <CardDescription>
                {saved.company
                  ? t('Hanya berlaku di {company}. Halaman masuk tetap memakai identitas aplikasi.', { company: saved.company })
                  : t('Identitas aplikasi, termasuk halaman masuk.')}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <FieldGroup className="grid gap-5 @2xl:grid-cols-2">
                <Field data-invalid={!!error('name')}>
                  <HelpLabel htmlFor="site-name" help={t('Kosongkan untuk memakai {name}.', { name: saved.default_name })}>{t('Nama situs')}</HelpLabel>
                  <Input
                    id="site-name"
                    maxLength={60}
                    placeholder={saved.default_name}
                    value={form.name}
                    aria-invalid={!!error('name')}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                  />
                  {error('name') && <FieldError>{error('name')}</FieldError>}
                </Field>
                <Field data-invalid={!!error('contact_email')}>
                  <FieldLabel htmlFor="site-email">{t('Email kontak')}</FieldLabel>
                  <Input
                    id="site-email"
                    type="email"
                    placeholder="halo@perusahaan.co.id"
                    value={form.contact_email}
                    aria-invalid={!!error('contact_email')}
                    onChange={(e) => setForm({ ...form, contact_email: e.target.value })}
                  />
                  {error('contact_email') && <FieldError>{error('contact_email')}</FieldError>}
                </Field>
                <Field data-invalid={!!error('tagline')} className="@2xl:col-span-2">
                  <div className="flex items-center justify-between gap-2">
                    <FieldLabel htmlFor="site-tagline">{t('Deskripsi singkat')}</FieldLabel>
                    <span className="text-xs text-muted-foreground tabular-nums">
                      {form.tagline.length}/120
                    </span>
                  </div>
                  <Input
                    id="site-tagline"
                    maxLength={120}
                    placeholder={t('Satu kalimat pengenal')}
                    value={form.tagline}
                    aria-invalid={!!error('tagline')}
                    onChange={(e) => setForm({ ...form, tagline: e.target.value })}
                  />
                  {error('tagline') && <FieldError>{error('tagline')}</FieldError>}
                </Field>
              </FieldGroup>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>{t('Logo dan favicon')}</CardTitle>
              <CardDescription>
                {t('Tanpa gambar, dipakai tanda bawaan.')}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="grid gap-4 @2xl:grid-cols-2">
                <UploadBox label={t('Logo')} where={saved.company ? t('Menu samping') : t('Menu samping dan halaman masuk')}>
                  <ImagePicker
                    current={logo.removed ? null : saved.logo}
                    file={logo.file}
                    busy={saving && logo.file !== null}
                    disabled={saving}
                    maxKb={2048}
                    onFile={(file) => setLogo({ file, removed: false })}
                    onRemove={() => setLogo({ file: null, removed: true })}
                    fallback={<ImageIcon className="size-7 text-muted-foreground" />}
                  />
                  {error('logo') && <FieldError>{error('logo')}</FieldError>}
                </UploadBox>
                <UploadBox label={t('Favicon')} where={t('Ikon di tab peramban')}>
                  <ImagePicker
                    current={favicon.removed ? null : saved.favicon}
                    file={favicon.file}
                    busy={saving && favicon.file !== null}
                    disabled={saving}
                    maxKb={512}
                    accept="image/png,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/webp"
                    hint={t('PNG atau ICO persegi, maksimal 512 KB.')}
                    onFile={(file) => setFavicon({ file, removed: false })}
                    onRemove={() => setFavicon({ file: null, removed: true })}
                    fallback={<GlobeIcon className="size-7 text-muted-foreground" />}
                  />
                  {error('favicon') && <FieldError>{error('favicon')}</FieldError>}
                </UploadBox>
              </div>
            </CardContent>
          </Card>

          <SaveBar dirty={changed}>
            {changed && (
              <Button variant="outline" disabled={saving} onClick={() => load(saved)}>
                {t('Batalkan')}
              </Button>
            )}
            <Button onClick={save} disabled={saving || !changed}>
              {saving && <Spinner data-icon="inline-start" />}
              {t('Simpan pengaturan situs')}
            </Button>
          </SaveBar>
        </div>

        <div className="@4xl:sticky @4xl:top-4">
          <SitePreview
            name={form.name.trim() || saved.default_name}
            tagline={form.tagline.trim()}
            email={form.contact_email.trim()}
            logo={logoPreview}
            favicon={faviconPreview}
            signIn={saved.company === null}
          />
        </div>
      </div>
    </div>
  );
}
