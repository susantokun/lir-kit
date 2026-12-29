/**
 * Warna utama: preset (nama sama dengan ThemeColor.php) dan gradasi warna di mode terang dan gelap. design.ts
 * memasangnya ke halaman.
 */
export type Shade = { color: string; foreground: string };

/**
 * Warna khusus sebuah preset, di luar warna utamanya. `tint`: pewarna latar terang; `button`: gradasi tombol utama
 * (atas, bawah) dengan teks gelap; `selection`: menu yang dipilih di sidebar berwarna lembut.
 */
type Extras = { tint?: string; button?: [string, string]; selection?: string };

type Shades = { light: Shade; dark: Shade; accent: string; highlight?: Shade } & Extras;

const WHITE = '#ffffff';
const INK = '#0a0a0a';

/**
 * Mode terang: gradasi pekat dengan teks putih. Mode gelap: gradasi cerah dengan teks gelap. `accent` adalah warna
 * pendamping untuk gradasi latar dan hiasan. Semua lolos kontras WCAG AA (4,5:1) dengan teksnya.
 */
export const THEME_PRESETS: Record<
  string,
  { label: string; accent: string } & Shades
> = {
  blue: preset('Biru', '#1d4ed8', '#60a5fa', '#0ea5e9'),
  green: preset('Hijau', '#15803d', '#4ade80', '#0d9488'),
  teal: preset('Toska', '#0f766e', '#2dd4bf', '#0284c7'),
  violet: preset('Ungu', '#6d28d9', '#a78bfa', '#db2777'),
  rose: preset('Merah muda', '#be123c', '#fb7185', '#f97316'),
  red: preset('Merah', '#b91c1c', '#f87171', '#f59e0b'),
  orange: preset('Jingga', '#c2410c', '#fb923c', '#e11d48'),
  slate: preset('Batu', '#334155', '#94a3b8', '#0ea5e9'),
  lime: preset('Limau', '#3f6212', '#a3e635', '#22d3ee'),
  health: preset('Kesehatan', '#0e7490', '#67e8f9', '#16a34a'),
  finance: preset('Keuangan', '#065f46', '#34d399', '#ca8a04'),
  education: preset('Pendidikan', '#1e40af', '#93c5fd', '#f59e0b', '#fcd34d'),
  construction: preset('Konstruksi', '#1c1917', '#fbbf24', '#f59e0b', '#fbbf24'),
  culinary: preset('Kuliner', '#b42318', '#f87171', '#d97706', '#fed7aa'),
  logistics: preset('Logistik', '#c2410c', '#fb923c', '#0284c7'),
  creative: preset('Kreatif', '#a21caf', '#f0abfc', '#f59e0b'),
  batik: preset('Batik', '#7c3a12', '#e0a96d', '#b7791f'),
  ocean: preset('Samudra', '#0c4a6e', '#38bdf8', '#0d9488'),
  sunset: preset('Senja', '#be185d', '#f472b6', '#f97316'),
  gold: preset('Emas', '#8a5a00', '#fbbf24', '#78350f'),
  royal: preset('Keraton', '#1e2b58', '#a5b4fc', '#c9a227', '#e3c25a'),
  galaxy: preset('Galaksi', '#4f46e5', '#a5b4fc', '#06b6d4'),
  hacker: preset('Hacker', '#14532d', '#39ff6a', '#06b6d4'),
  programmer: preset('Programmer', '#005fb8', '#4fc1ff', '#c586c0'),
  sap: preset('SAP Signature', '#3759a7', '#9db8ea', '#f0ab00', '#fcdd82', {
    tint: '#2d73a5',
    button: ['#fff5c4', '#ffe88f'],
    selection: '#fcdd82',
  }),
};

/** `highlight`: warna sorotan di sidebar berwarna penuh (mis. emas di atas merah), bawaannya warna teks sidebar itu. */
function preset(label: string, light: string, dark: string, accent: string, highlight?: string, extras: Extras = {}) {
  return {
    label,
    light: { color: light, foreground: WHITE },
    dark: { color: dark, foreground: INK },
    accent,
    ...(highlight ? { highlight: { color: highlight, foreground: INK } } : {}),
    ...extras,
  };
}

export const HEX_COLOR = /^#[0-9a-f]{6}$/i;

const channels = (hex: string) =>
  [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));

/** Luminans relatif menurut WCAG, 0 (hitam) sampai 1 (putih). */
export function luminance(hex: string): number {
  const [r, g, b] = channels(hex).map((c) => {
    const v = c / 255;

    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
  });

  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** Rasio kontras WCAG dua warna "#rrggbb", 1 sampai 21. */
export function contrast(a: string, b: string): number {
  const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);

  return (high + 0.05) / (low + 0.05);
}

/** Campuran dua warna "#rrggbb": `amount` 0 = warna pertama, 1 = warna kedua. */
export function mixHex(a: string, b: string, amount: number): string {
  const [x, y] = [channels(a), channels(b)];

  return `#${x.map((c, i) => Math.round(c + (y[i] - c) * amount).toString(16).padStart(2, '0')).join('')}`;
}

/**
 * Warna yang sama, digelapkan (di latar terang) atau dicerahkan (di latar gelap) sedikit demi sedikit sampai kontrasnya
 * dengan latar itu mencapai `min`; ronanya tetap.
 */
export function readableAgainst(hex: string, surface: string, min = 3): string {
  const toward = luminance(surface) > 0.4 ? '#000000' : '#ffffff';

  for (let amount = 0; amount <= 0.7; amount += 0.05) {
    const color = mixHex(hex, toward, amount);

    if (contrast(color, surface) >= min) {
      return color;
    }
  }

  return mixHex(hex, toward, 0.7);
}

/** Putih atau hampir hitam, mana yang lebih terbaca di warna ini. */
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

/** Dua gradasi dan warna pendamping (warna sendiri: warna itu juga) untuk nama preset atau "#rrggbb"; null untuk lainnya (tidak ada yang di-override). */
export function themeShades(
  value: string | null | undefined,
): Shades | null {
  if (!value) {
    return null;
  }

  if (THEME_PRESETS[value]) {
    return THEME_PRESETS[value];
  }

  if (!HEX_COLOR.test(value)) {
    return null;
  }

  // Warna yang sangat gelap akan hilang di latar gelap, jadi dicerahkan di sana.
  const dark = luminance(value) < 0.18 ? lighten(value, 0.45) : value;

  return {
    light: { color: value, foreground: readableOn(value) },
    dark: { color: dark, foreground: readableOn(dark) },
    accent: value,
  };
}
