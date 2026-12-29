import { CheckIcon } from 'lucide-react';
import type { MouseEvent } from 'react';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { FONTS, motif, RADII } from './design';
import type { DESIGN_THEMES } from './design-options';
import { themeShades } from './theme-color';

type Theme = (typeof DESIGN_THEMES)[number];

const NEUTRAL = '#262626';

/** Warna dasar gambar mini untuk tema yang mode awalnya gelap. */
const NIGHT = { surface: '#0b0c10', card: '#16181d', line: 'rgb(255 255 255 / 0.14)', text: 'rgb(255 255 255 / 0.8)' };

/** Sidebar gambar mini: latar dan warna garisnya. */
function sidebarLook(style: string | undefined, accent: string, dark = false, highlight = '#ffffff', selection = accent) {
  if (dark && (style === 'plain' || style === 'tinted' || style === undefined)) {
    return { background: style === 'tinted' ? `color-mix(in srgb, ${accent} 12%, ${NIGHT.surface})` : NIGHT.surface, line: NIGHT.line, active: accent };
  }

  switch (style) {
    case 'dark':
      return { background: '#111317', line: 'rgb(255 255 255 / 0.28)', active: accent };
    case 'brand':
      return { background: accent, line: 'rgb(255 255 255 / 0.45)', active: highlight };
    case 'tinted':
      return { background: `color-mix(in srgb, ${accent} 11%, #ffffff)`, line: 'rgb(0 0 0 / 0.14)', active: selection };
    default:
      return { background: '#f7f7f8', line: 'rgb(0 0 0 / 0.13)', active: accent };
  }
}

/** Latar isi gambar mini, mengikuti pengaturan latar isi (lihat design.ts). */
function surfaceLook(background: string | undefined, accent: string, glow: string, bright: string, dark = false): React.CSSProperties {
  const tint = `color-mix(in srgb, ${accent} ${dark ? 6 : 5}%, ${dark ? NIGHT.surface : '#ffffff'})`;
  const faint = (amount: number, color = accent) => `color-mix(in srgb, ${color} ${amount}%, transparent)`;

  switch (background) {
    case 'tinted':
      return { background: tint };
    case 'kawung':
    case 'geometric':
      // Motif yang sama dengan aplikasi, diperkecil; garisnya dipertebal agar tetap terlihat di ukuran ini.
      return {
        background: tint,
        backgroundImage: motif(background, accent, 0.4),
        backgroundSize: background === 'kawung' ? '20px 20px' : '24px 24px',
      };
    case 'code':
      return { background: tint, backgroundImage: motif(background, accent, 0.4), backgroundSize: '56px 56px' };
    case 'window':
      return { background: `color-mix(in srgb, ${accent} 12%, ${dark ? NIGHT.surface : '#ffffff'})` };
    case 'binary':
      return { background: tint, backgroundImage: motif(background, accent, 0.5), backgroundSize: '48px 64px' };
    case 'gradient':
      return {
        background: tint,
        backgroundImage: `radial-gradient(circle at 100% 0%, ${faint(40, bright)}, transparent 60%), radial-gradient(circle at 0% 10%, ${faint(22, glow)}, transparent 55%)`,
      };
    case 'dots':
      return { background: tint, backgroundImage: `radial-gradient(${faint(35)} 1px, transparent 1.4px)`, backgroundSize: '7px 7px' };
    case 'grid':
      return {
        background: tint,
        backgroundImage: `linear-gradient(${faint(14)} 1px, transparent 1px), linear-gradient(90deg, ${faint(14)} 1px, transparent 1px)`,
        backgroundSize: '10px 10px',
      };
    default:
      return { background: dark ? NIGHT.surface : '#ffffff' };
  }
}

/** Kartu gambar mini sesuai gaya kartu. */
function cardLook(style: string | undefined, accent: string, dark = false): React.CSSProperties {
  if (dark) {
    return style === 'glass'
      ? { background: 'rgb(255 255 255 / 0.07)', border: '1px solid rgb(255 255 255 / 0.14)', backdropFilter: 'blur(4px)' }
      : { background: NIGHT.card, border: '1px solid rgb(255 255 255 / 0.08)' };
  }

  switch (style) {
    case 'elevated':
      return { background: '#ffffff', boxShadow: `0 4px 10px -4px color-mix(in srgb, ${accent} 35%, rgb(0 0 0 / 0.25))`, border: '1px solid rgb(0 0 0 / 0.04)' };
    case 'glass':
      return { background: 'rgb(255 255 255 / 0.6)', border: '1px solid rgb(255 255 255 / 0.8)', backdropFilter: 'blur(4px)' };
    case 'titled':
      return {
        background: `linear-gradient(color-mix(in srgb, ${accent} 26%, #ffffff) 0 5px, #ffffff 5px)`,
        border: `1px solid color-mix(in srgb, ${accent} 40%, #ffffff)`,
      };
    default:
      return { background: '#ffffff', border: `1px solid color-mix(in srgb, ${accent} 14%, rgb(0 0 0 / 0.12))` };
  }
}

/** Gambar kecil aplikasi dengan tema ini, dalam mode awalnya (terang, atau gelap bila tema itu bermode awal gelap). */
function Preview({ values }: { values: Theme['values'] }) {
  const shades = themeShades(values.color);
  const dark = values.appearance === 'dark';
  const accent = (dark ? shades?.dark.color : shades?.light.color) ?? NEUTRAL;
  const tint = (!dark && shades?.tint) || accent;
  const button = shades?.button ? `linear-gradient(${shades.button.join(', ')})` : accent;
  const surface = surfaceLook(values.background, tint, shades?.accent ?? accent, shades?.dark.color ?? accent, dark);
  const card = cardLook(values.card_style, tint, dark);
  const side = sidebarLook(values.sidebar_style, values.sidebar_style === 'brand' ? (shades?.light.color ?? accent) : values.sidebar_style === 'tinted' ? tint : accent, dark, shades?.highlight?.color, shades?.selection);
  const ink = dark ? NIGHT.text : 'rgb(0 0 0 / 0.55)';
  const radius = `calc(${RADII[values.radius ?? 'medium'] ?? RADII.medium} * 0.6)`;
  const floating = values.sidebar_variant === 'floating';
  const inset = values.sidebar_variant === 'inset';
  const boxed = values.content_width === 'boxed';

  return (
    <span
      aria-hidden
      className="relative flex h-24 w-full gap-1 overflow-hidden border border-black/10"
      style={{ borderRadius: radius, background: inset ? side.background : surface.background, padding: floating || inset ? 5 : 0 }}
    >
      <span
        className="flex w-[30%] shrink-0 flex-col gap-1 p-1.5"
        style={{
          background: inset ? 'transparent' : side.background,
          borderRadius: floating ? radius : 0,
        }}
      >
        <span className="size-3" style={{ background: side.active, borderRadius: radius }} />
        <span className="h-2 w-full" style={{ background: side.active, borderRadius: radius, opacity: 0.85 }} />
        <span className="h-1.5 w-4/5 rounded-full" style={{ background: side.line }} />
        <span className="h-1.5 w-3/5 rounded-full" style={{ background: side.line }} />
        <span className="h-1.5 w-4/5 rounded-full" style={{ background: side.line }} />
      </span>
      <span
        className="flex min-w-0 flex-1 flex-col gap-1 p-1.5"
        style={{
          ...surface,
          borderRadius: inset ? radius : 0,
          paddingInline: boxed ? '8%' : undefined,
        }}
      >
        <span className="flex items-center justify-between">
          <span className="h-2 w-2/5 rounded-full" style={{ background: dark ? NIGHT.text : '#262626' }} />
          <span className="h-3 w-7" style={{ background: button, borderRadius: radius, border: shades?.button && '1px solid rgb(0 0 0 / 0.35)' }} />
        </span>
        <span className="grid grid-cols-3 gap-1">
          {[0, 1, 2].map((i) => (
            <span key={i} className="flex h-6 flex-col justify-end gap-1 p-1" style={{ ...card, borderRadius: radius }}>
              <span className="h-1 w-3/5 rounded-full" style={{ background: dark ? NIGHT.line : 'rgb(0 0 0 / 0.15)' }} />
              <span className="h-1.5 w-4/5 rounded-full" style={{ background: i === 0 ? accent : ink }} />
            </span>
          ))}
        </span>
        <span className="flex flex-1 items-end gap-1 p-1.5" style={{ ...card, borderRadius: radius }}>
          {[45, 70, 55, 90, 65, 80].map((height, i) => (
            <span
              key={i}
              className="flex-1"
              style={{ height: `${height}%`, background: accent, opacity: i % 2 ? 1 : 0.35, borderRadius: `calc(${radius} * 0.4)` }}
            />
          ))}
        </span>
      </span>
      {/* Kilau yang menyapu gambar saat kartu disorot. */}
      <span data-lir-shine="" className="pointer-events-none absolute inset-y-0 -left-1/2 w-1/3 -skew-x-12 bg-gradient-to-r from-transparent via-white/40 to-transparent opacity-0 transition-[translate,opacity] duration-700 ease-out group-hover:translate-x-[450%] group-hover:opacity-100" />
    </span>
  );
}

/** Satu tema siap pakai untuk dipilih: gambar, nama, kesannya, warna, dan fontnya. */
export function ThemeCard({
  theme,
  active,
  onPick,
  index = 0,
}: {
  theme: Theme;
  active: boolean;
  /** Dipanggil dengan event klik, mis. untuk animasi yang berawal dari titik klik (lihat theme-transition.ts). */
  onPick: (event: MouseEvent<HTMLButtonElement>) => void;
  /** Urutan kartu: kartu masuk berurutan saat daftar tampil. */
  index?: number;
}) {
  return (
    <button
      type="button"
      aria-pressed={active}
      onClick={onPick}
      title={theme.description}
      data-lir-lift=""
      style={{ animationDelay: `${index * 35}ms` }}
      className={cn(
        'group relative isolate flex min-w-0 flex-col gap-2 rounded-xl border bg-card p-2 text-left transition duration-300 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none animate-in fade-in slide-in-from-bottom-1 fill-mode-backwards duration-400',
        active && 'border-primary shadow-[0_0_0_3px_color-mix(in_oklab,var(--primary)_14%,transparent)] ring-2 ring-primary',
      )}
    >
      <Preview values={theme.values} />
      {active && (
        <span className="absolute top-1 right-1 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow animate-in fade-in spin-in-90 zoom-in-50 duration-300">
          <CheckIcon className="size-3.5" />
          <span className="sr-only">{t('Dipakai')}</span>
        </span>
      )}
      <span className="flex min-w-0 flex-1 flex-col gap-1 px-1 pb-0.5">
        <span className="truncate font-semibold">{theme.name}</span>
        <span className="line-clamp-2 text-xs text-muted-foreground">{theme.description}</span>
        <span className="mt-auto flex items-center justify-between gap-1.5 pt-0.5">
          <span className="min-w-0 truncate rounded-md bg-muted px-1.5 py-0.5 text-[0.7rem] text-muted-foreground">
            {t(FONTS[theme.values.font ?? 'system']?.label ?? 'Sistem')}
          </span>
          <span className="flex shrink-0 -space-x-1.5">
            {theme.swatch.map((color) => (
              <span key={color} className="size-4 rounded-full border-2 border-card ring-1 ring-foreground/15" style={{ backgroundColor: color }} />
            ))}
          </span>
        </span>
      </span>
    </button>
  );
}
