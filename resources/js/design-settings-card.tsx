import { router } from '@inertiajs/react';
import { RotateCcwIcon, SparklesIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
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
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
} from '@/components/ui/field';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { ApiError, api, notify, t } from './adapters';
import { previewDesign, type Design } from './design';
import {
  CHOICES,
  DESIGN_KEYS,
  DESIGN_THEMES,
  DesignChoices,
  type DesignForm,
  type DesignKey,
} from './design-options';
import { SaveBar } from './save-bar';
import { ThemeColorPicker } from './theme-color-picker';

type Payload = {
  /** What is in use. */
  design: Design;
  /** What was chosen on this page; null = follow the installation. */
  chosen: Design;
  /** What applies where nothing is chosen. */
  installed: Design;
  /** The company whose design this is; null for the application's. */
  company: string | null;
};

const SECTIONS: {
  title: string;
  description: string;
  fields: [Exclude<DesignKey, 'color'>, string, string?][];
}[] = [
  {
    title: t('Huruf dan bentuk'),
    description: t('Jenis huruf, ukuran teks, dan lengkung sudut tombol serta kartu.'),
    fields: [
      ['font', t('Jenis huruf'), t('Selain Sistem, huruf dimuat dari Google Fonts oleh peramban setiap pengunjung.')],
      ['font_size', t('Ukuran teks')],
      ['radius', t('Lengkung sudut')],
      ['appearance', t('Mode awal'), t('Berlaku bagi yang belum memilih sendiri terang atau gelap.')],
    ],
  },
  {
    title: t('Tata letak aplikasi'),
    description: t('Menu samping dan lebar isi halaman.'),
    fields: [
      ['sidebar_style', t('Warna menu samping')],
      ['sidebar_variant', t('Bentuk menu samping')],
      ['content_width', t('Lebar isi')],
    ],
  },
  {
    title: t('Halaman masuk'),
    description: t('Tidak terlihat dari halaman ini. Simpan, lalu keluar atau buka jendela privat untuk melihatnya.'),
    fields: [
      ['auth_layout', t('Tata letak')],
      ['auth_background', t('Latar')],
    ],
  },
];

const formOf = (design: Partial<Record<DesignKey, string | null>>): DesignForm =>
  Object.fromEntries(
    DESIGN_KEYS.map((key) => [key, design[key] ?? '']),
  ) as DesignForm;

/** What the pages would show with these choices. */
function resolve(form: DesignForm, installed: Design): Design {
  const design = Object.fromEntries(
    DESIGN_KEYS.map((key) => [key, form[key] || installed[key] || null]),
  ) as Design;

  return design.color === 'default' ? { ...design, color: null } : design;
}

/**
 * Pengaturan > Desain: how the application, or one company, looks. Talks to /lir-kit/design. A choice is shown right
 * away and kept once saved; leaving the page without saving puts the saved look back.
 */
export function DesignSettingsCard() {
  const [saved, setSaved] = useState<Payload | null>(null);
  const [form, setForm] = useState<DesignForm>(() => formOf({}));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  const load = (payload: Payload) => {
    setSaved(payload);
    setForm(formOf(payload.chosen));
  };

  useEffect(() => {
    api<Payload>('/design')
      .then(load)
      .catch((e: ApiError) => notify(e.message, true));

    return () => previewDesign(null);
  }, []);

  if (saved === null) {
    return <Skeleton className="h-96 w-full" />;
  }

  const change = (next: DesignForm) => {
    setForm(next);
    previewDesign(resolve(next, saved.installed));
  };
  const set = (key: DesignKey, value: string) => change({ ...form, [key]: value });
  const dirty = DESIGN_KEYS.some((key) => form[key] !== (saved.chosen[key] ?? ''));
  const error = (key: DesignKey) => errors[key]?.[0];

  const save = async () => {
    setSaving(true);
    setErrors({});

    try {
      load(await api<Payload>('/design', { method: 'PUT', body: form }));
      notify(t('Desain disimpan.'));
      // The preview stays until the pages have the saved design, so nothing flickers in between.
      router.reload({ only: ['site'], onFinish: () => previewDesign(null) });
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

  const section = ({ title, description, fields }: (typeof SECTIONS)[number]) => (
    <Card key={title}>
      <CardHeader>
        <CardTitle>{title}</CardTitle>
        <CardDescription>{description}</CardDescription>
      </CardHeader>
      <CardContent>
        <FieldGroup>
          {fields.map(([key, label, hint]) => (
            <Field key={key} data-invalid={!!error(key)}>
              <FieldLabel>{label}</FieldLabel>
              <DesignChoices
                label={label}
                options={CHOICES[key]}
                value={form[key]}
                installed={saved.installed[key] ?? null}
                onChange={(value) => set(key, value)}
              />
              {hint && <FieldDescription>{hint}</FieldDescription>}
              {error(key) && <FieldError>{error(key)}</FieldError>}
            </Field>
          ))}
        </FieldGroup>
      </CardContent>
    </Card>
  );

  return (
    <div className="@container flex w-full flex-col gap-6">
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <SparklesIcon className="size-4 text-primary" />
            {t('Tema siap pakai')}
          </CardTitle>
          <CardDescription>
            {t('Satu klik mengisi semua pengaturan di bawah; masing-masing tetap bisa diubah.')}
          </CardDescription>
        </CardHeader>
        {/* Cards share each row evenly, so a last row never leaves a hole. */}
        <CardContent className="flex flex-wrap gap-3">
          {DESIGN_THEMES.map((theme) => {
            const active = Object.entries(theme.values).every(
              ([key, value]) => form[key as DesignKey] === value,
            );

            return (
              <button
                key={theme.name}
                type="button"
                aria-pressed={active}
                onClick={() => change({ ...form, ...theme.values } as DesignForm)}
                className={`flex min-w-40 flex-1 basis-44 flex-col gap-2 rounded-lg border p-3 text-left transition hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transform-none ${active ? 'border-primary ring-1 ring-primary' : ''}`}
              >
                <span aria-hidden className="flex gap-1">
                  {theme.swatch.map((color) => (
                    <span
                      key={color}
                      className="size-5 rounded-full border"
                      style={{ backgroundColor: color }}
                    />
                  ))}
                </span>
                <span className="font-medium">{theme.name}</span>
                <span className="text-xs text-muted-foreground">
                  {theme.description}
                </span>
              </button>
            );
          })}
        </CardContent>
      </Card>

      {/* Two columns when there is room; the width of this card decides, not the screen's. */}
      <div className="grid items-start gap-6 @5xl:grid-cols-2">
        <div className="flex min-w-0 flex-col gap-6">
          <Card>
            <CardHeader>
              <CardTitle>{t('Warna')}</CardTitle>
              <CardDescription>
                {saved.company
                  ? t('Dipakai untuk tombol, sorotan menu, dan email undangan {company}.', { company: saved.company })
                  : t('Dipakai untuk tombol, sorotan menu, halaman masuk, dan email.')}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <Field data-invalid={!!error('color')}>
                <FieldLabel>{t('Warna utama')}</FieldLabel>
                <ThemeColorPicker
                  // A theme changes the color from outside, so the typed code starts afresh.
                  key={form.color}
                  value={form.color}
                  installed={saved.installed.color ?? null}
                  invalid={!!error('color')}
                  onChange={(value) => set('color', value)}
                />
                {error('color') && <FieldError>{error('color')}</FieldError>}
              </Field>
            </CardContent>
          </Card>
          {section(SECTIONS[0])}
        </div>
        <div className="flex min-w-0 flex-col gap-6">
          {/* The sign-in pages belong to the application: the company is not known there yet. */}
          {SECTIONS.slice(1, saved.company ? 2 : 3).map(section)}
        </div>
      </div>

      <SaveBar dirty={dirty} preview>
        <Button
          type="button"
          variant="outline"
          disabled={saving || DESIGN_KEYS.every((key) => form[key] === '')}
          onClick={() => change(formOf({}))}
        >
          <RotateCcwIcon data-icon="inline-start" />
          {/* The icon alone on narrow screens, so the bar stays short. */}
          <span className="sr-only @md:not-sr-only">
            {t('Kembalikan semua ke bawaan')}
          </span>
        </Button>
        <Button onClick={() => void save()} disabled={saving || !dirty}>
          {saving && <Spinner data-icon="inline-start" />}
          {t('Simpan desain')}
        </Button>
      </SaveBar>
    </div>
  );
}
