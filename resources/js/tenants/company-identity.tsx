import { GlobeIcon, ImageIcon } from 'lucide-react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { t } from '../adapters';
import { ImagePicker } from '../image-picker';
import { postForm } from '../multipart';

export type Identity = {
  tagline: string | null;
  contact_email: string | null;
  logo: string | null;
  favicon: string | null;
};

type Picture = { file: File | null; removed: boolean };

/** What is typed and chosen but not saved yet. */
export type IdentityDraft = { tagline: string; email: string; logo: Picture; favicon: Picture };

const NONE: Picture = { file: null, removed: false };

export const draftOf = (identity?: Identity | null): IdentityDraft => ({
  tagline: identity?.tagline ?? '',
  email: identity?.contact_email ?? '',
  logo: NONE,
  favicon: NONE,
});

export const identityChanged = (identity: Identity, draft: IdentityDraft) =>
  draft.tagline !== (identity.tagline ?? '') ||
  draft.email !== (identity.contact_email ?? '') ||
  [draft.logo, draft.favicon].some((picture) => picture.file !== null || picture.removed);

export function saveIdentity(companyId: string, draft: IdentityDraft) {
  const body = new FormData();
  body.set('tagline', draft.tagline);
  body.set('contact_email', draft.email);

  if (draft.logo.file) body.set('logo', draft.logo.file);
  if (draft.logo.removed) body.set('remove_logo', '1');
  if (draft.favicon.file) body.set('favicon', draft.favicon.file);
  if (draft.favicon.removed) body.set('remove_favicon', '1');

  return postForm(`/tenants/${companyId}/identity`, body);
}

/** The logo, favicon, short line and contact of one company, as part of the form that also holds its name. */
export function CompanyIdentityFields({
  identity,
  draft,
  errors,
  busy,
  onChange,
}: {
  identity: Identity;
  draft: IdentityDraft;
  errors: Record<string, string[]>;
  busy: boolean;
  onChange: (draft: IdentityDraft) => void;
}) {
  const pictures = [
    { key: 'logo' as const, label: t('Logo'), saved: identity.logo, maxKb: 2048, icon: ImageIcon },
    { key: 'favicon' as const, label: t('Favicon'), saved: identity.favicon, maxKb: 512, icon: GlobeIcon },
  ];

  return (
    <>
      <div className="grid gap-4 @2xl:grid-cols-2">
        {pictures.map(({ key, label, saved, maxKb, icon: Icon }) => (
          <div key={key} className="flex flex-col gap-3 rounded-xl border bg-muted/20 p-4">
            <span className="text-sm font-medium">{label}</span>
            <ImagePicker
              current={draft[key].removed ? null : saved}
              file={draft[key].file}
              busy={busy && draft[key].file !== null}
              disabled={busy}
              maxKb={maxKb}
              {...(key === 'favicon'
                ? {
                    accept: 'image/png,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/webp',
                    hint: t('PNG atau ICO persegi, maksimal 512 KB.'),
                  }
                : {})}
              onFile={(file) => onChange({ ...draft, [key]: { file, removed: false } })}
              onRemove={() => onChange({ ...draft, [key]: { file: null, removed: true } })}
              fallback={<Icon className="size-7 text-muted-foreground" />}
            />
            {errors[key] && <FieldError>{errors[key][0]}</FieldError>}
          </div>
        ))}
      </div>
      <p className="text-sm text-muted-foreground">
        {t('Data milik perusahaan ini. Logo dan nama aplikasi tetap mengikuti Pengaturan > Situs.')}
      </p>
      <div className="grid items-start gap-3 @sm:grid-cols-2">
        <Field data-invalid={!!errors.tagline}>
          <FieldLabel htmlFor="company-tagline">{t('Deskripsi singkat')}</FieldLabel>
          <Input
            id="company-tagline"
            maxLength={120}
            value={draft.tagline}
            aria-invalid={!!errors.tagline}
            onChange={(e) => onChange({ ...draft, tagline: e.target.value })}
          />
          {errors.tagline && <FieldError>{errors.tagline[0]}</FieldError>}
        </Field>
        <Field data-invalid={!!errors.contact_email}>
          <FieldLabel htmlFor="company-email">{t('Email kontak')}</FieldLabel>
          <Input
            id="company-email"
            type="email"
            value={draft.email}
            aria-invalid={!!errors.contact_email}
            onChange={(e) => onChange({ ...draft, email: e.target.value })}
          />
          {errors.contact_email && <FieldError>{errors.contact_email[0]}</FieldError>}
        </Field>
      </div>
    </>
  );
}
