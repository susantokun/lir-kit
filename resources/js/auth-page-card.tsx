import { CircleCheckIcon, PlusIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from './ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from './ui/card';
import { Field, FieldError, FieldGroup, FieldLabel } from './ui/field';
import { Input } from './ui/input';
import { Skeleton } from './ui/skeleton';
import { Spinner } from './ui/spinner';
import { Textarea } from './ui/textarea';
import { ApiError, api, notify, t } from './adapters';
import { IconPicker } from './icon-picker';

type Point = { icon: string | null; text: string };

/** What GET /lir-kit/auth-page answers: null and no points where the page keeps its own words. */
export type AuthPage = {
  headline: string | null;
  tagline: string | null;
  points: Point[];
  footer: string | null;
};

type Form = { headline: string; tagline: string; points: Point[]; footer: string };

const MAX_POINTS = 5;

const formOf = (page: AuthPage): Form => ({
  headline: page.headline ?? '',
  tagline: page.tagline ?? '',
  points: page.points,
  footer: page.footer ?? '',
});

/**
 * Pengaturan > Desain: the words of the sign-in pages' branded panel (headline, the line under it, the points and the
 * closing line). Talks to /lir-kit/auth-page; renders nothing where that is not open to this person. A field left
 * empty keeps the page's own words (config/brand.ts in the starter).
 */
export function AuthPageCard() {
  const [form, setForm] = useState<Form | null>(null);
  const [saved, setSaved] = useState<Form | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);
  const [missing, setMissing] = useState(false);

  const load = (page: AuthPage) => {
    setForm(formOf(page));
    setSaved(formOf(page));
  };

  useEffect(() => {
    api<AuthPage>('/auth-page')
      .then(load)
      .catch((e: ApiError) => {
        if (e.status === 403 || e.status === 404) {
          setMissing(true);
        } else {
          notify(e.message, true);
        }
      });
  }, []);

  if (missing) {
    return null;
  }

  if (form === null || saved === null) {
    return <Skeleton className="h-64 w-full" />;
  }

  const error = (key: string) => errors[key]?.[0];
  const dirty = JSON.stringify(form) !== JSON.stringify(saved);
  const setPoint = (index: number, point: Point) =>
    setForm({ ...form, points: form.points.map((p, i) => (i === index ? point : p)) });

  const save = async () => {
    setSaving(true);
    setErrors({});

    try {
      load(await api<AuthPage>('/auth-page', { method: 'PUT', body: form }));
      notify(t('Isi halaman masuk disimpan.'));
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

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Isi halaman masuk')}</CardTitle>
        <CardDescription>
          {t('Tulisan di panel samping halaman masuk. Yang dikosongkan memakai teks bawaan aplikasi.')}
        </CardDescription>
      </CardHeader>
      <CardContent>
        <FieldGroup>
          <Field data-invalid={!!error('headline')}>
            <FieldLabel htmlFor="auth-headline">{t('Judul')}</FieldLabel>
            <Textarea
              id="auth-headline"
              rows={2}
              maxLength={120}
              value={form.headline}
              aria-invalid={!!error('headline')}
              onChange={(e) => setForm({ ...form, headline: e.target.value })}
            />
            {error('headline') && <FieldError>{error('headline')}</FieldError>}
          </Field>
          <Field data-invalid={!!error('tagline')}>
            <FieldLabel htmlFor="auth-tagline">{t('Kalimat di bawah judul')}</FieldLabel>
            <Input
              id="auth-tagline"
              maxLength={200}
              value={form.tagline}
              aria-invalid={!!error('tagline')}
              onChange={(e) => setForm({ ...form, tagline: e.target.value })}
            />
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
                    onClick={() => setForm({ ...form, points: form.points.filter((_, i) => i !== index) })}
                  >
                    <Trash2Icon />
                  </Button>
                </div>
              ))}
              {form.points.some((_, index) => error(`points.${index}.text`)) && (
                <FieldError>{t('Isi teks setiap poin, atau hapus poin yang kosong.')}</FieldError>
              )}
              {form.points.length === 0 && (
                <p className="text-sm text-muted-foreground">{t('Belum ada poin: halaman memakai poin bawaan.')}</p>
              )}
              {form.points.length < MAX_POINTS && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="w-fit"
                  onClick={() => setForm({ ...form, points: [...form.points, { icon: null, text: '' }] })}
                >
                  <PlusIcon data-icon="inline-start" />
                  {t('Tambah poin')}
                </Button>
              )}
            </div>
          </Field>

          <Field data-invalid={!!error('footer')}>
            <FieldLabel htmlFor="auth-footer">{t('Catatan bawah')}</FieldLabel>
            <Input
              id="auth-footer"
              maxLength={160}
              value={form.footer}
              aria-invalid={!!error('footer')}
              onChange={(e) => setForm({ ...form, footer: e.target.value })}
            />
            {error('footer') && <FieldError>{error('footer')}</FieldError>}
          </Field>

          <div className="flex flex-wrap gap-2">
            <Button onClick={() => void save()} disabled={saving || !dirty}>
              {saving && <Spinner data-icon="inline-start" />}
              {t('Simpan isi halaman masuk')}
            </Button>
            {dirty && (
              <Button type="button" variant="outline" disabled={saving} onClick={() => setForm(saved)}>
                {t('Batal')}
              </Button>
            )}
          </div>
        </FieldGroup>
      </CardContent>
    </Card>
  );
}
