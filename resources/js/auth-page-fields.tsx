import { CircleCheckIcon, PlusIcon, Trash2Icon } from 'lucide-react';
import { Button } from './ui/button';
import { Field, FieldDescription, FieldError, FieldLabel } from './ui/field';
import { Input } from './ui/input';
import { Textarea } from './ui/textarea';
import { t } from './adapters';
import { IconPicker } from './icon-picker';
import type { AuthBrand } from './layouts/auth-split-layout';

export type AuthPagePoint = { icon: string | null; text: string };

/** What GET /lir-kit/auth-page answers: null and no points where the pages keep their own words. */
export type AuthPage = {
  headline: string | null;
  tagline: string | null;
  points: AuthPagePoint[];
  footer: string | null;
};

/** The same words as they are typed, '' meaning "keep the page's own". */
export type AuthPageForm = { headline: string; tagline: string; points: AuthPagePoint[]; footer: string };

export const AUTH_PAGE_MAX_POINTS = 5;

export const EMPTY_AUTH_PAGE: AuthPageForm = { headline: '', tagline: '', points: [], footer: '' };

export const authPageFormOf = (page: AuthPage): AuthPageForm => ({
  headline: page.headline ?? '',
  tagline: page.tagline ?? '',
  points: page.points,
  footer: page.footer ?? '',
});

/**
 * The words of the branded panel of the sign-in pages, for the design page to hold and save. `brand` (the starter's
 * config/brand.ts) shows what an empty field falls back to; without it the fields are simply empty.
 */
export function AuthPageFields({
  form,
  onChange,
  errors,
  brand,
  centered,
}: {
  form: AuthPageForm;
  onChange: (form: AuthPageForm) => void;
  errors: Record<string, string[]>;
  brand?: AuthBrand;
  /** The form alone in the middle: the pages show only the line under the headline. */
  centered: boolean;
}) {
  const error = (key: string) => errors[key]?.[0];
  const setPoint = (index: number, point: AuthPagePoint) =>
    onChange({ ...form, points: form.points.map((p, i) => (i === index ? point : p)) });
  const hiddenWhenCentered = centered ? t('Tidak tampil pada tata letak Di tengah.') : null;

  return (
    <>
      <Field data-invalid={!!error('headline')}>
        <FieldLabel htmlFor="auth-headline">{t('Judul')}</FieldLabel>
        <Textarea
          id="auth-headline"
          rows={2}
          maxLength={120}
          className="min-h-0"
          placeholder={brand?.headline}
          value={form.headline}
          aria-invalid={!!error('headline')}
          onChange={(e) => onChange({ ...form, headline: e.target.value })}
        />
        {hiddenWhenCentered && <FieldDescription>{hiddenWhenCentered}</FieldDescription>}
        {error('headline') && <FieldError>{error('headline')}</FieldError>}
      </Field>
      <Field data-invalid={!!error('tagline')}>
        <FieldLabel htmlFor="auth-tagline">{t('Kalimat di bawah judul')}</FieldLabel>
        <Input
          id="auth-tagline"
          maxLength={200}
          placeholder={brand?.tagline}
          value={form.tagline}
          aria-invalid={!!error('tagline')}
          onChange={(e) => onChange({ ...form, tagline: e.target.value })}
        />
        {centered && <FieldDescription>{t('Pada tata letak Di tengah, tampil di bawah formulir.')}</FieldDescription>}
        {error('tagline') && <FieldError>{error('tagline')}</FieldError>}
      </Field>

      <Field>
        <FieldLabel>{t('Poin keunggulan')}</FieldLabel>
        <div className="flex flex-col gap-2">
          {form.points.map((point, index) => (
            <div key={index} className="flex items-center gap-2">
              <IconPicker
                value={point.icon}
                fallback={CircleCheckIcon}
                onChange={(icon) => setPoint(index, { ...point, icon })}
              />
              <Input
                aria-label={t('Poin {n}', { n: index + 1 })}
                maxLength={80}
                value={point.text}
                aria-invalid={!!error(`points.${index}.text`)}
                onChange={(e) => setPoint(index, { ...point, text: e.target.value })}
              />
              <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={t('Hapus poin')}
                onClick={() => onChange({ ...form, points: form.points.filter((_, i) => i !== index) })}
              >
                <Trash2Icon />
              </Button>
            </div>
          ))}
          {form.points.some((_, index) => error(`points.${index}.text`)) && (
            <FieldError>{t('Isi teks setiap poin, atau hapus poin yang kosong.')}</FieldError>
          )}
          {error('points') && <FieldError>{error('points')}</FieldError>}
          {form.points.length < AUTH_PAGE_MAX_POINTS && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              className="w-fit"
              onClick={() => onChange({ ...form, points: [...form.points, { icon: null, text: '' }] })}
            >
              <PlusIcon data-icon="inline-start" />
              {t('Tambah poin')}
            </Button>
          )}
        </div>
        <FieldDescription>
          {form.points.length === 0
            ? t('Belum ada poin: halaman memakai poin bawaan.')
            : t('Sampai {n} poin.', { n: AUTH_PAGE_MAX_POINTS })}
          {hiddenWhenCentered && ` ${hiddenWhenCentered}`}
        </FieldDescription>
      </Field>

      <Field data-invalid={!!error('footer')}>
        <FieldLabel htmlFor="auth-footer">{t('Catatan bawah')}</FieldLabel>
        <Input
          id="auth-footer"
          maxLength={160}
          placeholder={brand?.footer}
          value={form.footer}
          aria-invalid={!!error('footer')}
          onChange={(e) => onChange({ ...form, footer: e.target.value })}
        />
        {hiddenWhenCentered && <FieldDescription>{hiddenWhenCentered}</FieldDescription>}
        {error('footer') && <FieldError>{error('footer')}</FieldError>}
      </Field>
    </>
  );
}
