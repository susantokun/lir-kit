import { router } from '@inertiajs/react';
import {
  LetterTextIcon,
  LogInIcon,
  PaletteIcon,
  PanelLeftIcon,
  RotateCcwIcon,
  SparklesIcon,
  TypeIcon,
  Undo2Icon,
  type LucideIcon,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Badge } from './ui/badge';
import { Button } from './ui/button';
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
} from './ui/field';
import { Skeleton } from './ui/skeleton';
import { Spinner } from './ui/spinner';
import { ApiError, api, notify, t } from './adapters';
import {
  AuthPageFields,
  EMPTY_AUTH_PAGE,
  authPageFormOf,
  type AuthPage,
  type AuthPageForm,
} from './auth-page-fields';
import { AuthPagePreview } from './auth-page-preview';
import { CollapsibleCard } from './collapsible-card';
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
import { ThemeCard } from './theme-card';
import { ThemeColorPicker } from './theme-color-picker';
import type { AuthBrand } from './layouts/auth-split-layout';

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

type Section = {
  id: string;
  icon: LucideIcon;
  title: string;
  description: string;
  fields: [Exclude<DesignKey, 'color'>, string, string?][];
};

const SECTIONS: Section[] = [
  {
    id: 'type',
    icon: TypeIcon,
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
    id: 'layout',
    icon: PanelLeftIcon,
    title: t('Tata letak aplikasi'),
    description: t('Menu samping dan lebar isi halaman.'),
    fields: [
      ['sidebar_style', t('Warna menu samping')],
      ['sidebar_variant', t('Bentuk menu samping')],
      ['content_width', t('Lebar isi')],
    ],
  },
];

/** The frame of the sign-in pages: the application's alone, so a company does without it. */
const AUTH_SECTION: Section = {
  id: 'auth',
  icon: LogInIcon,
  title: t('Halaman masuk'),
  description: t('Tata letak dan latar semua halaman masuk.'),
  fields: [
    ['auth_layout', t('Tata letak')],
    ['auth_background', t('Latar')],
  ],
};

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
 * Pengaturan > Desain: how the application, or one company, looks. Talks to /lir-kit/design, and for the words of the
 * sign-in pages to /lir-kit/auth-page (application or MAIN only). A choice is shown right away and kept once saved;
 * leaving the page without saving puts the saved look back. Pass `authBrand` (config/brand.ts in the starter) to show
 * the sign-in pages' own words where nothing is typed.
 */
export function DesignSettingsCard({ authBrand }: { authBrand?: AuthBrand } = {}) {
  const [saved, setSaved] = useState<Payload | null>(null);
  const [form, setForm] = useState<DesignForm>(() => formOf({}));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);
  // The words of the sign-in pages; null while loading or where they are not open to this person.
  const [authSaved, setAuthSaved] = useState<AuthPageForm | null>(null);
  const [authForm, setAuthForm] = useState<AuthPageForm>(EMPTY_AUTH_PAGE);
  // The sections that are unfolded: the ready-made themes, the quickest start; the rest wait folded below.
  const [opened, setOpened] = useState<string[]>(['themes']);

  const load = (payload: Payload) => {
    setSaved(payload);
    setForm(formOf(payload.chosen));
  };

  const loadAuth = (page: AuthPage) => {
    setAuthSaved(authPageFormOf(page));
    setAuthForm(authPageFormOf(page));
  };

  useEffect(() => {
    api<Payload>('/design')
      .then((payload) => {
        load(payload);

        // A company has no sign-in pages of its own.
        if (!payload.company) {
          api<AuthPage>('/auth-page')
            .then(loadAuth)
            .catch((e: ApiError) => {
              if (e.status !== 403 && e.status !== 404) {
                notify(e.message, true);
              }
            });
        }
      })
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
  const designDirty = DESIGN_KEYS.some((key) => form[key] !== (saved.chosen[key] ?? ''));
  const authDirty = authSaved !== null && JSON.stringify(authForm) !== JSON.stringify(authSaved);
  const dirty = designDirty || authDirty;
  const error = (key: DesignKey) => errors[key]?.[0];
  const shown = resolve(form, saved.installed);
  // A company has no sign-in pages of its own: the server keeps neither of these, so a theme does without them there.
  const themeValues = (values: Partial<DesignForm>) =>
    Object.entries(values).filter(([key]) => !saved.company || !key.startsWith('auth_'));

  // Back to what is saved, e.g. after trying other themes; the buttons beside it go back to the installation's look.
  const reset = () => {
    setForm(formOf(saved.chosen));
    setAuthForm(authSaved ?? EMPTY_AUTH_PAGE);
    setErrors({});
    previewDesign(null);
  };

  // The look and the words are kept apart on the server; one button saves whichever of them changed.
  const save = async () => {
    setSaving(true);
    setErrors({});
    let failed: Record<string, string[]> = {};
    let designSaved = false;

    const attempt = async (request: () => Promise<void>) => {
      try {
        await request();

        return true;
      } catch (e) {
        const err = e as ApiError;
        failed = { ...failed, ...(err.errors ?? {}) };

        if (!err.errors) {
          notify(err.message, true);
        }

        return false;
      }
    };

    if (designDirty) {
      designSaved = await attempt(async () => load(await api<Payload>('/design', { method: 'PUT', body: form })));
    }

    const authDone = !authDirty || (await attempt(async () => loadAuth(await api<AuthPage>('/auth-page', { method: 'PUT', body: authForm }))));

    setErrors(failed);
    setSaving(false);
    const failing = sectionsOf(Object.keys(failed));
    setOpened((open) => [...new Set([...open, ...failing])]);

    if ((designSaved || !designDirty) && authDone) {
      notify(t('Desain disimpan.'));
    }

    if (designSaved || (authDirty && authDone)) {
      // The preview stays until the pages have the saved design, so nothing flickers in between.
      router.reload({ only: ['site'], onFinish: () => designSaved && previewDesign(null) });
    }
  };

  const TEXT_KEYS = ['headline', 'tagline', 'points', 'footer'];
  // Which section a field belongs to, for the errors the server answers.
  function sectionsOf(keys: string[]): string[] {
    return keys.map((key) => {
      if (key === 'color') {
        return 'color';
      }

      if (TEXT_KEYS.includes(key.split('.')[0])) {
        return 'text';
      }

      return [...SECTIONS, AUTH_SECTION].find(({ fields }) => fields.some(([field]) => field === key))?.id ?? '';
    });
  }

  const changed = (keys: DesignKey[]) => keys.some((key) => form[key] !== (saved.chosen[key] ?? ''));

  /** A folding card with a mark for what is not saved yet or needs fixing. */
  const panel = (
    id: string,
    Icon: LucideIcon,
    title: string,
    description: string,
    unsaved: boolean,
    children: ReactNode,
  ) => {
    const failing = sectionsOf(Object.keys(errors)).includes(id);

    return (
      <CollapsibleCard
        key={id}
        icon={<Icon className="size-4 text-muted-foreground" />}
        title={title}
        description={description}
        badge={
          failing ? (
            <Badge variant="destructive">{t('Perlu diperbaiki')}</Badge>
          ) : unsaved ? (
            <Badge variant="secondary">{t('Belum disimpan')}</Badge>
          ) : undefined
        }
        open={opened.includes(id)}
        onOpenChange={(open) => setOpened((list) => (open ? [...list, id] : list.filter((item) => item !== id)))}
      >
        {children}
      </CollapsibleCard>
    );
  };

  const section = ({ id, icon, title, description, fields }: Section) =>
    panel(
      id,
      icon,
      title,
      description,
      changed(fields.map(([key]) => key)),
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
      </FieldGroup>,
    );

  const colorCard = panel(
    'color',
    PaletteIcon,
    t('Warna'),
    saved.company
      ? t('Dipakai untuk tombol, sorotan menu, dan email undangan {company}.', { company: saved.company })
      : t('Dipakai untuk tombol, sorotan menu, halaman masuk, dan email.'),
    changed(['color']),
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
    </Field>,
  );

  const authPreview = (
    <AuthPagePreview
      form={authForm}
      brand={authBrand}
      layout={shown.auth_layout ?? null}
      background={shown.auth_background ?? null}
    />
  );

  return (
    <div className="@container flex w-full flex-col gap-3">
      {panel(
        'themes',
        SparklesIcon,
        t('Tema siap pakai'),
        t('Satu klik mengisi semua pengaturan di bawah; masing-masing tetap bisa diubah.'),
        false,
        <div className="grid gap-3 @md:grid-cols-2 @4xl:grid-cols-4">
          {DESIGN_THEMES.map((theme) => (
            <ThemeCard
              key={theme.name}
              theme={theme}
              active={themeValues(theme.values).every(([key, value]) => form[key as DesignKey] === value)}
              onPick={() => change({ ...form, ...Object.fromEntries(themeValues(theme.values)) } as DesignForm)}
            />
          ))}
        </div>,
      )}

      {saved.company ? (
        // Two columns when there is room; the width of this card decides, not the screen's.
        <div className="grid items-start gap-3 @5xl:grid-cols-2">
          <div className="flex min-w-0 flex-col gap-3">
            {colorCard}
            {section(SECTIONS[0])}
          </div>
          <div className="flex min-w-0 flex-col gap-3">{section(SECTIONS[1])}</div>
        </div>
      ) : (
        // The settings in one column, in the order they are met; beside them the sign-in page, which every one of
        // them changes, stays in view while the page scrolls.
        <div className="grid items-start gap-3 @5xl:grid-cols-[minmax(0,1fr)_minmax(0,0.8fr)]">
          <div className="flex min-w-0 flex-col gap-3">
            {colorCard}
            {section(SECTIONS[0])}
            {section(SECTIONS[1])}
            {section(AUTH_SECTION)}
            {/* In one column the preview sits by the sign-in settings instead. */}
            <div className="@5xl:hidden">{authPreview}</div>
            {panel(
              'text',
              LetterTextIcon,
              t('Tulisan halaman masuk'),
              t('Panel samping halaman masuk. Yang dikosongkan memakai teks bawaan aplikasi.'),
              authDirty,
              authSaved === null ? (
                <Skeleton className="h-64 w-full" />
              ) : (
                <FieldGroup>
                  <AuthPageFields
                    form={authForm}
                    onChange={setAuthForm}
                    errors={errors}
                    brand={authBrand}
                    centered={shown.auth_layout === 'centered'}
                  />
                </FieldGroup>
              ),
            )}
          </div>
          <div className="hidden min-w-0 @5xl:sticky @5xl:top-20 @5xl:block">{authPreview}</div>
        </div>
      )}

      <SaveBar dirty={dirty} preview>
        <Button type="button" variant="outline" disabled={saving || !dirty} onClick={reset}>
          <Undo2Icon data-icon="inline-start" />
          <span className="sr-only @md:not-sr-only">{t('Reset')}</span>
        </Button>
        <Button
          type="button"
          variant="outline"
          disabled={
            saving || (DESIGN_KEYS.every((key) => form[key] === '') && JSON.stringify(authForm) === JSON.stringify(EMPTY_AUTH_PAGE))
          }
          onClick={() => {
            change(formOf({}));
            setAuthForm(EMPTY_AUTH_PAGE);
          }}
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
