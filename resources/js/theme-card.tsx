import { CheckIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { FONTS, RADII } from './design';
import type { DESIGN_THEMES } from './design-options';
import { themeShades } from './theme-color';

type Theme = (typeof DESIGN_THEMES)[number];

const NEUTRAL = '#262626';

/** The sidebar of the small picture: its background and the color of its lines. */
function sidebarLook(style: string | undefined, accent: string) {
  switch (style) {
    case 'dark':
      return { background: '#111317', line: 'rgb(255 255 255 / 0.28)', active: accent };
    case 'brand':
      return { background: accent, line: 'rgb(255 255 255 / 0.45)', active: '#ffffff' };
    case 'tinted':
      return { background: `color-mix(in srgb, ${accent} 11%, #ffffff)`, line: 'rgb(0 0 0 / 0.14)', active: accent };
    default:
      return { background: '#f7f7f8', line: 'rgb(0 0 0 / 0.13)', active: accent };
  }
}

/** A small drawing of the application as the theme would make it look. Always light, like the theme's own colors. */
function Preview({ values }: { values: Theme['values'] }) {
  const accent = themeShades(values.color)?.light.color ?? NEUTRAL;
  const side = sidebarLook(values.sidebar_style, accent);
  const radius = `calc(${RADII[values.radius ?? 'medium'] ?? RADII.medium} * 0.6)`;
  const floating = values.sidebar_variant === 'floating';
  const inset = values.sidebar_variant === 'inset';
  const boxed = values.content_width === 'boxed';

  return (
    <span
      aria-hidden
      className="flex h-28 w-full gap-1 overflow-hidden border border-black/10"
      style={{ borderRadius: radius, background: inset ? side.background : '#ffffff', padding: floating || inset ? 5 : 0 }}
    >
      <span
        className="flex w-[30%] shrink-0 flex-col gap-1.5 p-2"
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
        className="flex min-w-0 flex-1 flex-col gap-1.5 bg-white p-2"
        style={{
          borderRadius: inset ? radius : 0,
          paddingInline: boxed ? '8%' : undefined,
        }}
      >
        <span className="flex items-center justify-between">
          <span className="h-2 w-2/5 rounded-full bg-neutral-800" />
          <span className="h-3 w-7" style={{ background: accent, borderRadius: radius }} />
        </span>
        <span className="grid grid-cols-3 gap-1">
          {[0, 1, 2].map((i) => (
            <span key={i} className="flex h-7 flex-col justify-end gap-1 border border-black/10 p-1" style={{ borderRadius: radius }}>
              <span className="h-1 w-3/5 rounded-full bg-black/15" />
              <span className="h-1.5 w-4/5 rounded-full" style={{ background: i === 0 ? accent : 'rgb(0 0 0 / 0.55)' }} />
            </span>
          ))}
        </span>
        <span className="flex flex-1 items-end gap-1 border border-black/10 p-1.5" style={{ borderRadius: radius }}>
          {[45, 70, 55, 90, 65, 80].map((height, i) => (
            <span
              key={i}
              className="flex-1"
              style={{ height: `${height}%`, background: accent, opacity: i % 2 ? 1 : 0.35, borderRadius: `calc(${radius} * 0.4)` }}
            />
          ))}
        </span>
      </span>
    </span>
  );
}

/** One ready-made theme to pick: its picture, name, what it is like, its colors and its font. */
export function ThemeCard({ theme, active, onPick }: { theme: Theme; active: boolean; onPick: () => void }) {
  return (
    <button
      type="button"
      aria-pressed={active}
      onClick={onPick}
      className={cn(
        'group relative flex flex-col gap-3 rounded-xl border bg-card p-2.5 text-left transition hover:-translate-y-0.5 hover:border-primary/50 hover:shadow-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transform-none',
        active && 'border-primary ring-2 ring-primary',
      )}
    >
      <Preview values={theme.values} />
      {active && (
        <span className="absolute top-1 right-1 flex size-6 items-center justify-center rounded-full bg-primary text-primary-foreground shadow">
          <CheckIcon className="size-4" />
          <span className="sr-only">{t('Dipakai')}</span>
        </span>
      )}
      <span className="flex flex-1 flex-col gap-1 px-1 pb-1">
        <span className="flex items-center justify-between gap-2">
          <span className="font-semibold">{theme.name}</span>
          <span className="flex -space-x-1.5">
            {theme.swatch.map((color) => (
              <span key={color} className="size-4 rounded-full border-2 border-card" style={{ backgroundColor: color }} />
            ))}
          </span>
        </span>
        <span className="flex-1 text-xs text-muted-foreground">{theme.description}</span>
        <span className="mt-1 w-fit rounded-md bg-muted px-1.5 py-0.5 text-[0.7rem] text-muted-foreground">
          {t(FONTS[theme.values.font ?? 'system']?.label ?? 'Sistem')}
        </span>
      </span>
    </button>
  );
}
