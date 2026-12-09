import { Field, FieldDescription, FieldError, FieldLabel } from '../ui/field';
import { Input } from '../ui/input';
import { t } from '../adapters';

/** Slug dari nama menurut server; ditambah angka bila slug sudah dipakai. */
const slugOf = (name: string) =>
  name
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');

/** Nama dan slug perusahaan yang akan dibuat, sama di mana pun perusahaan bisa ditambah. */
export function NewCompanyFields({
  name,
  slug,
  errors,
  onName,
  onSlug,
}: {
  name: string;
  slug: string;
  errors: Record<string, string[]>;
  onName: (name: string) => void;
  onSlug: (slug: string) => void;
}) {
  return (
    <>
      <Field data-invalid={!!errors.name}>
        <FieldLabel htmlFor="new-company-name">{t('Nama perusahaan')}</FieldLabel>
        <Input id="new-company-name" aria-required autoComplete="off" value={name} aria-invalid={!!errors.name} onChange={(e) => onName(e.target.value)} />
        {errors.name && <FieldError>{errors.name[0]}</FieldError>}
      </Field>
      <Field data-invalid={!!errors.slug}>
        <FieldLabel htmlFor="new-company-slug">{t('Slug URL')}</FieldLabel>
        <Input
          id="new-company-slug"
          autoComplete="off"
          value={slug}
          maxLength={100}
          placeholder={slugOf(name)}
          aria-invalid={!!errors.slug}
          onChange={(e) => onSlug(e.target.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-/, ''))}
          onBlur={() => onSlug(slug.replace(/-$/, ''))}
        />
        <FieldDescription>
          {t('Dipakai di tautan: /{slug}/… Kosongkan untuk mengikuti nama.', {
            slug: slug.replace(/-$/, '') || slugOf(name) || 'nama-perusahaan',
          })}
        </FieldDescription>
        {errors.slug && <FieldError>{errors.slug[0]}</FieldError>}
      </Field>
    </>
  );
}
