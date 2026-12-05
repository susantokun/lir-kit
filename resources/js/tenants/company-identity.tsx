import { router } from '@inertiajs/react';
import { GlobeIcon, ImageIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { ApiError, notify, t } from '../adapters';
import { CollapsibleCard } from '../collapsible-card';
import { ImagePicker } from '../image-picker';
import { postForm } from '../multipart';

export type Identity = {
  tagline: string | null;
  contact_email: string | null;
  logo: string | null;
  favicon: string | null;
};

type Picture = { file: File | null; removed: boolean };

const NONE: Picture = { file: null, removed: false };

/** The logo, favicon, short line and contact of one company; its name is set in the card above. */
export function CompanyIdentity<T>({ companyId, identity, onSaved }: { companyId: string; identity: Identity; onSaved: (detail: T) => void }) {
  const [tagline, setTagline] = useState(identity.tagline ?? '');
  const [email, setEmail] = useState(identity.contact_email ?? '');
  const [logo, setLogo] = useState<Picture>(NONE);
  const [favicon, setFavicon] = useState<Picture>(NONE);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  const save = async (event: FormEvent) => {
    event.preventDefault();
    setSaving(true);
    setErrors({});

    const body = new FormData();
    body.set('tagline', tagline);
    body.set('contact_email', email);

    if (logo.file) body.set('logo', logo.file);
    if (logo.removed) body.set('remove_logo', '1');
    if (favicon.file) body.set('favicon', favicon.file);
    if (favicon.removed) body.set('remove_favicon', '1');

    try {
      const detail = await postForm<T>(`/tenants/${companyId}/identity`, body);
      setLogo(NONE);
      setFavicon(NONE);
      onSaved(detail);
      notify(t('Identitas disimpan.'));
      router.reload({ only: ['site'] });
    } catch (e) {
      const error = e as ApiError;
      setErrors(error.errors ?? {});

      if (!error.errors) {
        notify(error.message, true);
      }
    } finally {
      setSaving(false);
    }
  };

  const pictures = [
    { key: 'logo', label: t('Logo'), value: logo, set: setLogo, saved: identity.logo, maxKb: 2048, icon: ImageIcon },
    { key: 'favicon', label: t('Favicon'), value: favicon, set: setFavicon, saved: identity.favicon, maxKb: 512, icon: GlobeIcon },
  ];

  return (
    <CollapsibleCard
      title={t('Identitas')}
      description={t('Tampil di halaman perusahaan ini. Tanpa favicon, dipakai favicon aplikasi.')}
    >
      <form className="flex flex-col gap-4" onSubmit={save}>
        <div className="grid gap-4 sm:grid-cols-2">
          {pictures.map(({ key, label, value, set, saved, maxKb, icon: Icon }) => (
            <div key={key} className="flex flex-col gap-3 rounded-xl border bg-muted/20 p-4">
              <span className="text-sm font-medium">{label}</span>
              <ImagePicker
                current={value.removed ? null : saved}
                file={value.file}
                busy={saving && value.file !== null}
                disabled={saving}
                maxKb={maxKb}
                {...(key === 'favicon'
                  ? {
                      accept: 'image/png,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/webp',
                      hint: t('PNG atau ICO persegi, maksimal 512 KB.'),
                    }
                  : {})}
                onFile={(file) => set({ file, removed: false })}
                onRemove={() => set({ file: null, removed: true })}
                fallback={<Icon className="size-7 text-muted-foreground" />}
              />
              {errors[key] && <FieldError>{errors[key][0]}</FieldError>}
            </div>
          ))}
        </div>
        <Field data-invalid={!!errors.tagline}>
          <FieldLabel htmlFor="company-tagline">{t('Deskripsi singkat')}</FieldLabel>
          <Input id="company-tagline" maxLength={120} value={tagline} aria-invalid={!!errors.tagline} onChange={(e) => setTagline(e.target.value)} />
          {errors.tagline && <FieldError>{errors.tagline[0]}</FieldError>}
        </Field>
        <Field data-invalid={!!errors.contact_email}>
          <FieldLabel htmlFor="company-email">{t('Email kontak')}</FieldLabel>
          <Input id="company-email" type="email" value={email} aria-invalid={!!errors.contact_email} onChange={(e) => setEmail(e.target.value)} />
          {errors.contact_email && <FieldError>{errors.contact_email[0]}</FieldError>}
        </Field>
        <div>
          <Button type="submit" disabled={saving}>
            {saving && <Spinner data-icon="inline-start" />}
            {t('Simpan identitas')}
          </Button>
        </div>
      </form>
    </CollapsibleCard>
  );
}
