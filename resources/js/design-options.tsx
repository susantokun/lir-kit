/**
 * What the design page offers: ready-made themes, the choices of every setting with a small drawing of each, and
 * the control that shows them. The values match DesignSettings.php.
 */
import { CheckIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { t } from './adapters';
import { FONTS, type Design } from './design';

export type DesignKey = keyof Design;

/** What the form holds: every setting, '' meaning "follow the installation". */
export type DesignForm = Record<DesignKey, string>;

export const DESIGN_KEYS: DesignKey[] = [
  'color',
  'font',
  'font_size',
  'radius',
  'appearance',
  'sidebar_style',
  'sidebar_variant',
  'content_width',
  'auth_layout',
  'auth_background',
];

/** Ready-made looks. Picking one fills in every setting; each can still be changed afterwards. */
export const DESIGN_THEMES: {
  name: string;
  description: string;
  swatch: string[];
  values: Partial<DesignForm>;
}[] = [
  {
    name: t('Korporat'),
    description: t('Tegas dan rapi untuk aplikasi kantor.'),
    swatch: ['#1d4ed8', '#111317', '#ffffff'],
    values: {
      color: 'blue',
      font: 'inter',
      font_size: 'normal',
      radius: 'small',
      sidebar_style: 'dark',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      auth_layout: 'split',
      auth_background: 'grid',
    },
  },
  {
    name: t('Modern'),
    description: t('Sudut lembut dengan panel yang mengambang.'),
    swatch: ['#6d28d9', '#f1ecfb', '#ffffff'],
    values: {
      color: 'violet',
      font: 'jakarta',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'tinted',
      sidebar_variant: 'inset',
      content_width: 'full',
      auth_layout: 'centered',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Segar'),
    description: t('Ringan dan ramah, nyaman dipakai lama.'),
    swatch: ['#0f766e', '#e6f2f1', '#ffffff'],
    values: {
      color: 'teal',
      font: 'nunito',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'tinted',
      sidebar_variant: 'floating',
      content_width: 'full',
      auth_layout: 'split-right',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Elegan'),
    description: t('Netral dan tenang, isi yang menonjol.'),
    swatch: ['#262626', '#f5f5f5', '#ffffff'],
    values: {
      color: 'default',
      font: 'inter',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'plain',
      sidebar_variant: 'inset',
      content_width: 'full',
      auth_layout: 'centered',
      auth_background: 'grid',
    },
  },
  {
    name: t('Berani'),
    description: t('Warna merek yang penuh di menu samping.'),
    swatch: ['#c2410c', '#9a3412', '#ffffff'],
    values: {
      color: 'orange',
      font: 'poppins',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'brand',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      auth_layout: 'split',
      auth_background: 'dots',
    },
  },
  {
    name: t('Hutan'),
    description: t('Hijau teduh dengan menu gelap yang mengambang.'),
    swatch: ['#15803d', '#111317', '#ffffff'],
    values: {
      color: 'green',
      font: 'jakarta',
      font_size: 'normal',
      radius: 'medium',
      sidebar_style: 'dark',
      sidebar_variant: 'floating',
      content_width: 'full',
      auth_layout: 'split-right',
      auth_background: 'dots',
    },
  },
  {
    name: t('Manis'),
    description: t('Hangat dan bulat, cocok untuk layanan pelanggan.'),
    swatch: ['#be123c', '#fbeef1', '#ffffff'],
    values: {
      color: 'rose',
      font: 'nunito',
      font_size: 'normal',
      radius: 'large',
      sidebar_style: 'tinted',
      sidebar_variant: 'inset',
      content_width: 'full',
      auth_layout: 'centered',
      auth_background: 'aurora',
    },
  },
  {
    name: t('Minimal'),
    description: t('Polos dan siku, tanpa hiasan.'),
    swatch: ['#262626', '#d4d4d4', '#ffffff'],
    values: {
      color: 'default',
      font: 'system',
      font_size: 'normal',
      radius: 'none',
      sidebar_style: 'plain',
      sidebar_variant: 'sidebar',
      content_width: 'full',
      auth_layout: 'centered',
      auth_background: 'plain',
    },
  },
];

/** A tiny picture of a page: boxes drawn as [left, top, width, height] percentages with a class. */
function Sketch({ boxes }: { boxes: [number, number, number, number, string][] }) {
  return (
    <span
      aria-hidden
      className="relative block h-14 w-full overflow-hidden rounded-md border bg-background"
    >
      {boxes.map(([left, top, width, height, className], i) => (
        <span
          key={i}
          className={`absolute ${className}`}
          style={{
            left: `${left}%`,
            top: `${top}%`,
            width: `${width}%`,
            height: `${height}%`,
          }}
        />
      ))}
    </span>
  );
}

const LINE = 'rounded-sm bg-muted-foreground/25';

const sidebar = (className: string): ReactNode => (
  <Sketch
    boxes={[
      [0, 0, 30, 100, className],
      [38, 18, 50, 12, LINE],
      [38, 42, 54, 40, LINE],
    ]}
  />
);

const signIn = (panel: number | null): ReactNode => (
  <Sketch
    boxes={
      panel === null
        ? [
            [30, 14, 40, 72, 'rounded-sm border bg-card shadow-sm'],
            [37, 32, 26, 9, LINE],
            [37, 56, 26, 12, 'rounded-sm bg-primary'],
          ]
        : [
            [panel, 0, 50, 100, 'bg-primary'],
            [panel === 0 ? 62 : 12, 32, 26, 9, LINE],
            [panel === 0 ? 62 : 12, 56, 26, 12, 'rounded-sm bg-primary'],
          ]
    }
  />
);

const pattern = (className: string): ReactNode => (
  <span
    aria-hidden
    className={`relative block h-14 w-full overflow-hidden rounded-md bg-primary text-primary-foreground ${className}`}
  />
);

export type Choice = {
  value: string;
  label: string;
  /** A drawing above the label. */
  art?: ReactNode;
  /** CSS for the label, e.g. to show a font in itself. */
  style?: React.CSSProperties;
};

export const CHOICES: Record<Exclude<DesignKey, 'color'>, Choice[]> = {
  font: Object.entries(FONTS).map(([value, { label, family }]) => ({
    value,
    label: t(label),
    style: { fontFamily: family },
  })),
  font_size: [
    { value: 'small', label: t('Kecil') },
    { value: 'normal', label: t('Sedang') },
    { value: 'large', label: t('Besar') },
  ],
  radius: [
    ['none', t('Siku'), 'rounded-none'],
    ['small', t('Sedikit'), 'rounded-sm'],
    ['medium', t('Sedang'), 'rounded-lg'],
    ['large', t('Bulat'), 'rounded-2xl'],
  ].map(([value, label, corner]) => ({
    value,
    label,
    art: (
      <span aria-hidden className="flex h-10 items-center">
        <span
          className={`block h-8 w-full border-2 border-primary/60 bg-primary/10 ${corner}`}
          // The drawings keep their own corners whatever radius is being tried out.
          style={{ borderRadius: { 'rounded-none': 0, 'rounded-sm': 4, 'rounded-lg': 10, 'rounded-2xl': 16 }[corner] }}
        />
      </span>
    ),
  })),
  appearance: [
    { value: 'light', label: t('Terang') },
    { value: 'dark', label: t('Gelap') },
    { value: 'system', label: t('Sistem') },
  ],
  sidebar_style: [
    { value: 'plain', label: t('Polos'), art: sidebar('border-r bg-background') },
    { value: 'tinted', label: t('Berwarna lembut'), art: sidebar('bg-primary/15') },
    { value: 'dark', label: t('Gelap'), art: sidebar('bg-neutral-900') },
    { value: 'brand', label: t('Warna penuh'), art: sidebar('bg-primary') },
  ],
  sidebar_variant: [
    { value: 'sidebar', label: t('Menempel'), art: sidebar('border-r bg-muted') },
    {
      value: 'floating',
      label: t('Mengambang'),
      art: (
        <Sketch
          boxes={[
            [4, 10, 28, 80, 'rounded-sm border bg-muted shadow-sm'],
            [40, 18, 50, 12, LINE],
            [40, 42, 54, 40, LINE],
          ]}
        />
      ),
    },
    {
      value: 'inset',
      label: t('Menyisip'),
      art: (
        <Sketch
          boxes={[
            [0, 0, 100, 100, 'bg-muted'],
            [32, 10, 64, 80, 'rounded-sm border bg-background shadow-sm'],
            [40, 26, 46, 12, LINE],
            [6, 18, 20, 9, LINE],
          ]}
        />
      ),
    },
  ],
  content_width: [
    {
      value: 'full',
      label: t('Penuh'),
      art: <Sketch boxes={[[6, 18, 88, 16, LINE], [6, 44, 88, 40, LINE]]} />,
    },
    {
      value: 'boxed',
      label: t('Di tengah'),
      art: <Sketch boxes={[[22, 18, 56, 16, LINE], [22, 44, 56, 40, LINE]]} />,
    },
  ],
  auth_layout: [
    { value: 'split', label: t('Panel di kiri'), art: signIn(0) },
    { value: 'split-right', label: t('Panel di kanan'), art: signIn(50) },
    { value: 'centered', label: t('Di tengah'), art: signIn(null) },
  ],
  auth_background: [
    {
      value: 'dots',
      label: t('Titik'),
      art: pattern('[background-image:radial-gradient(currentColor_1px,transparent_1.5px)] [background-size:10px_10px]'),
    },
    {
      value: 'grid',
      label: t('Kotak'),
      art: pattern('[background-image:linear-gradient(color-mix(in_oklab,currentColor_30%,transparent)_1px,transparent_1px),linear-gradient(90deg,color-mix(in_oklab,currentColor_30%,transparent)_1px,transparent_1px)] [background-size:14px_14px]'),
    },
    {
      value: 'aurora',
      label: t('Aurora'),
      art: pattern('[background-image:radial-gradient(circle_at_80%_10%,rgb(255_255_255/0.55),transparent_55%),radial-gradient(circle_at_10%_100%,rgb(0_0_0/0.35),transparent_60%)]'),
    },
    { value: 'plain', label: t('Polos'), art: pattern('') },
  ],
};

/**
 * One setting as a row of choices. The first one follows the installation and names what that currently is.
 */
export function DesignChoices({
  label,
  options,
  value,
  installed,
  onChange,
}: {
  label: string;
  options: Choice[];
  value: string;
  installed: string | null;
  onChange: (value: string) => void;
}) {
  const installedLabel = options.find((o) => o.value === installed)?.label;
  const all: Choice[] = [
    {
      value: '',
      label: installedLabel
        ? t('Bawaan ({name})', { name: installedLabel })
        : t('Bawaan'),
      art: options.some((o) => o.art) ? (
        (options.find((o) => o.value === installed)?.art ?? (
          <span
            aria-hidden
            className="block h-14 w-full rounded-md border border-dashed"
          />
        ))
      ) : undefined,
    },
    ...options,
  ];

  // Rows come out even whatever the number of choices: 4 in a row, 6 as two rows of 3, and so on.
  const columns =
    all.length === 4
      ? 'grid-cols-2 @md:grid-cols-4'
      : all.length === 5
        ? 'grid-cols-2 @sm:grid-cols-3 @lg:grid-cols-5'
        : 'grid-cols-2 @sm:grid-cols-3';

  return (
    <div className="@container w-full">
      <div role="radiogroup" aria-label={label} className={`grid gap-2 ${columns}`}>
        {all.map((option) => {
        const active = value === option.value;

        return (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={active}
            onClick={() => onChange(option.value)}
            className={`flex flex-col justify-between gap-2 rounded-lg border p-2 text-left text-sm transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${active ? 'border-primary ring-1 ring-primary' : ''}`}
          >
            {option.art}
            <span className="flex items-center gap-1.5">
              <span className="min-w-0 leading-tight" style={option.style}>
                {option.label}
              </span>
              {active && <CheckIcon className="ml-auto size-4 shrink-0 text-primary" />}
            </span>
          </button>
        );
        })}
      </div>
    </div>
  );
}
