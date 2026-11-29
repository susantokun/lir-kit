/**
 * The main color: the presets (the same names as ThemeColor.php) and the shades a color gets in light and dark mode.
 * design.ts puts them on the page.
 */
export type Shade = { color: string; foreground: string };

const WHITE = '#ffffff';
const INK = '#0a0a0a';

/** Light mode: a deep shade with white text. Dark mode: a bright shade with dark text. */
export const THEME_PRESETS: Record<
  string,
  { label: string; light: Shade; dark: Shade }
> = {
  blue: preset('Biru', '#1d4ed8', '#60a5fa'),
  green: preset('Hijau', '#15803d', '#4ade80'),
  teal: preset('Toska', '#0f766e', '#2dd4bf'),
  violet: preset('Ungu', '#6d28d9', '#a78bfa'),
  rose: preset('Merah muda', '#be123c', '#fb7185'),
  red: preset('Merah', '#b91c1c', '#f87171'),
  orange: preset('Jingga', '#c2410c', '#fb923c'),
};

function preset(label: string, light: string, dark: string) {
  return {
    label,
    light: { color: light, foreground: WHITE },
    dark: { color: dark, foreground: INK },
  };
}

export const HEX_COLOR = /^#[0-9a-f]{6}$/i;

const channels = (hex: string) =>
  [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));

/** Relative luminance as WCAG defines it, 0 (black) to 1 (white). */
function luminance(hex: string): number {
  const [r, g, b] = channels(hex).map((c) => {
    const v = c / 255;

    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
  });

  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** White or near-black, whichever reads better on this color. */
function readableOn(hex: string): string {
  const l = luminance(hex);

  return 1.05 / (l + 0.05) >= (l + 0.05) / 0.053 ? WHITE : INK;
}

const lighten = (hex: string, amount: number) =>
  `#${channels(hex)
    .map((c) =>
      Math.round(c + (255 - c) * amount)
        .toString(16)
        .padStart(2, '0'),
    )
    .join('')}`;

/** The two shades for a preset name or a "#rrggbb"; null for anything else (nothing is overridden then). */
export function themeShades(
  value: string | null | undefined,
): { light: Shade; dark: Shade } | null {
  if (!value) {
    return null;
  }

  if (THEME_PRESETS[value]) {
    return THEME_PRESETS[value];
  }

  if (!HEX_COLOR.test(value)) {
    return null;
  }

  // A very dark color would vanish on the dark background, so it is brightened there.
  const dark = luminance(value) < 0.18 ? lighten(value, 0.45) : value;

  return {
    light: { color: value, foreground: readableOn(value) },
    dark: { color: dark, foreground: readableOn(dark) },
  };
}
