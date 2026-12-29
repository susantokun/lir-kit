/**
 * Memasang desain dari Pengaturan > Desain ke halaman, mengikuti prop Inertia `site.design` (bagian dari
 * LirKit::site()). Pengaturan kosong membiarkan tampilan halaman apa adanya. Nilai yang diterima sama dengan
 * DesignSettings.php.
 *
 * Warna, font, ukuran teks, dan sudut berupa override CSS; bentuk sidebar, lebar konten, dan tata letak halaman
 * masuk dibaca bingkai halaman lewat useDesign().
 */
import { usePage } from '@inertiajs/react';
import { useLayoutEffect, useSyncExternalStore } from 'react';
import { pickAppearance } from './hooks/use-appearance';
import { forgetSidebarChoice } from './hooks/use-sidebar-choice';
import { applyReducedMotion, installMotion, pickReducedMotion, storedReducedMotion } from './motion';
import { setSignedIn, type Preferences } from './preferences';
import { readableAgainst, themeShades, type Shade } from './theme-color';

export type Design = {
  color?: string | null;
  font?: string | null;
  font_size?: string | null;
  radius?: string | null;
  appearance?: string | null;
  sidebar_style?: string | null;
  sidebar_variant?: string | null;
  content_width?: string | null;
  background?: string | null;
  card_style?: string | null;
  auth_layout?: string | null;
  auth_background?: string | null;
};

const SYSTEM_FONTS =
  'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

/** Pilihan font. Yang punya `google` dimuat dari Google Fonts, dan hanya bila dipilih. */
export const FONTS: Record<
  string,
  { label: string; family: string; google?: string }
> = {
  system: { label: 'Sistem', family: SYSTEM_FONTS },
  inter: { label: 'Inter', family: `"Inter", ${SYSTEM_FONTS}`, google: 'Inter' },
  jakarta: {
    label: 'Plus Jakarta Sans',
    family: `"Plus Jakarta Sans", ${SYSTEM_FONTS}`,
    google: 'Plus+Jakarta+Sans',
  },
  poppins: {
    label: 'Poppins',
    family: `"Poppins", ${SYSTEM_FONTS}`,
    google: 'Poppins',
  },
  nunito: {
    label: 'Nunito',
    family: `"Nunito", ${SYSTEM_FONTS}`,
    google: 'Nunito',
  },
  manrope: {
    label: 'Manrope',
    family: `"Manrope", ${SYSTEM_FONTS}`,
    google: 'Manrope',
  },
  outfit: {
    label: 'Outfit',
    family: `"Outfit", ${SYSTEM_FONTS}`,
    google: 'Outfit',
  },
  space: {
    label: 'Space Grotesk',
    family: `"Space Grotesk", ${SYSTEM_FONTS}`,
    google: 'Space+Grotesk',
  },
  bricolage: {
    label: 'Bricolage Grotesque',
    family: `"Bricolage Grotesque", ${SYSTEM_FONTS}`,
    google: 'Bricolage+Grotesque',
  },
  sora: {
    label: 'Sora',
    family: `"Sora", ${SYSTEM_FONTS}`,
    google: 'Sora',
  },
  lora: {
    label: 'Lora',
    family: '"Lora", ui-serif, Georgia, Cambria, "Times New Roman", serif',
    google: 'Lora',
  },
  mono: {
    label: 'JetBrains Mono',
    family: '"JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
    google: 'JetBrains+Mono',
  },
};

export const FONT_SIZES: Record<string, string> = {
  small: '93.75%',
  normal: '100%',
  large: '106.25%',
};

export const RADII: Record<string, string> = {
  none: '0rem',
  small: '0.375rem',
  medium: '0.625rem',
  large: '1rem',
};

const NEUTRAL: { light: Shade; dark: Shade } = {
  light: { color: '#262626', foreground: '#fafafa' },
  dark: { color: '#e5e5e5', foreground: '#171717' },
};

/** Warna sidebar sendiri, untuk mode terang dan gelap. */
function sidebarRules(style: string, color: Design['color']): string {
  const shades = themeShades(color);
  const { light, dark } = shades ?? NEUTRAL;
  const vars = (list: Record<string, string>) =>
    Object.entries(list)
      .map(([name, value]) => `--${name}:${value};`)
      .join('');
  // Teks redup di dalam sidebar harus mengikuti sidebar, bukan halaman.
  const muted =
    'html [data-sidebar="sidebar"]{--muted-foreground:color-mix(in oklab,var(--sidebar-foreground) 74%,transparent);}';

  if (style === 'plain') {
    const plain = {
      sidebar: 'var(--background)',
      'sidebar-foreground': 'var(--foreground)',
      'sidebar-accent': 'var(--muted)',
      'sidebar-accent-foreground': 'var(--foreground)',
      'sidebar-border': 'var(--border)',
    };

    return `html:root,html.dark{${vars(plain)}}`;
  }

  if (style === 'tinted') {
    const tinted = (base: string, selection?: string) =>
      vars({
        sidebar: `color-mix(in oklab,${base} 7%,var(--background))`,
        'sidebar-foreground': 'var(--foreground)',
        'sidebar-accent': selection ?? `color-mix(in oklab,${base} 16%,var(--background))`,
        'sidebar-accent-foreground': 'var(--foreground)',
        'sidebar-border': `color-mix(in oklab,${base} 18%,var(--background))`,
      });
    const base = (shade: Shade) => (shades ? shade.color : '#737373');

    const selection = shades?.selection;

    return (
      `html:root{${tinted(shades?.tint ?? base(light), selection)}}` +
      `html.dark{${tinted(base(dark), selection && `color-mix(in oklab,${selection} 26%,var(--background))`)}}`
    );
  }

  // Sorotan menu di sidebar gelap dibuat lebih terang; di sidebar warna penuh lebih pekat, agar teks putih tetap kontras.
  const solid = (
    background: string,
    foreground: string,
    highlight: Shade,
    hover = `color-mix(in oklab,${foreground} 14%,${background})`,
  ) =>
    vars({
      sidebar: background,
      'sidebar-foreground': foreground,
      'sidebar-accent': hover,
      'sidebar-accent-foreground': foreground,
      'sidebar-border': `color-mix(in oklab,${foreground} 16%,${background})`,
      'sidebar-primary': highlight.color,
      'sidebar-primary-foreground': highlight.foreground,
      'sidebar-ring': highlight.color,
    }) +
    // Tanda merek dan pil hitungan memakai --primary: harus menonjol di latar ini.
    `}html [data-sidebar="sidebar"]{--primary:${highlight.color};--primary-foreground:${highlight.foreground};`;
  const block = (selector: string, rules: string) => {
    const [root, inside] = rules.split('}html [data-sidebar="sidebar"]{');

    return `${selector}{${root}}${selector} [data-sidebar="sidebar"]{${inside}}`;
  };

  if (style === 'dark') {
    const bright = shades ? dark : { color: '#fafafa', foreground: '#171717' };

    return (
      block('html:root', solid('#111317', '#f4f4f5', bright)) +
      block('html.dark', solid('#0d0f12', '#f4f4f5', bright)) +
      muted
    );
  }

  // brand: sidebar memakai warna utama, pekat di kedua mode agar menu tetap terbaca.
  const deep = light;
  const highlight = shades?.highlight ?? { color: deep.foreground, foreground: deep.color };

  return (
    block('html:root', solid(deep.color, deep.foreground, highlight, `color-mix(in oklab,#000000 22%,${deep.color})`)) +
    block(
      'html.dark',
      solid(
        `color-mix(in oklab,${deep.color} 70%,#000000)`,
        deep.foreground,
        highlight,
        `color-mix(in oklab,#000000 22%,color-mix(in oklab,${deep.color} 70%,#000000))`,
      ),
    ) +
    // Halaman yang sedang dibuka ditandai garis warna sorotan, sama dengan gambar mini di kartu tema.
    `html [data-sidebar="sidebar"] a[data-active]:is([data-slot="sidebar-menu-button"],[data-slot="sidebar-menu-sub-button"]){box-shadow:inset 3px 0 0 var(--sidebar-primary);}` +
    // Warna utama yang agak terang membuat teks redup kurang kontras: di sini pudarnya dikurangi, termasuk label grup menu.
    muted.replace('74%', '86%') +
    'html [data-sidebar="sidebar"] [data-slot="sidebar-group-label"]{color:var(--muted-foreground);}'
  );
}

/** Warna grafik pendamping, urut dari yang paling sering dipakai, lalu cadangan bila rona di atas terlalu dekat. */
const CHART_PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#06b6d4'];
const CHART_SPARE = ['#f97316', '#ec4899', '#14b8a6', '#6366f1', '#84cc16', '#a855f7'];

/** Rona warna "#rrggbb" dalam derajat (0-360). */
function hue(hex: string): number {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
  const max = Math.max(r, g, b);
  const delta = max - Math.min(r, g, b);

  if (delta === 0) {
    return 0;
  }

  const h = max === r ? ((g - b) / delta) % 6 : max === g ? (b - r) / delta + 2 : (r - g) / delta + 4;

  return (h * 60 + 360) % 360;
}

/** Merah dan hijau: pasangan yang tertukar bagi orang buta warna merah-hijau, jadi tidak dipakai berdampingan. */
const isRed = (h: number) => h < 20 || h >= 335;
const isGreen = (h: number) => h >= 75 && h <= 165;

/**
 * Lima warna grafik untuk satu mode: seri utama memakai warna utama, lalu warna pendamping tema (bila cukup berbeda),
 * lalu CHART_PALETTE dan cadangannya. Tiap warna berjarak rona minimal 35 derajat dari yang sudah dipilih (cadangan:
 * 25 dari warna utama), merah tidak dipasangkan dengan hijau, dan semua seri pendamping diatur terangnya sampai
 * kontrasnya 3:1 dengan kartu di mode itu (WCAG 1.4.11), jadi garis tipis pun tidak nyaru.
 */
export function chartPalette(primary: string, accent?: string, surface = '#ffffff'): string[] {
  const distance = (a: number, b: number) => Math.min(Math.abs(a - b), 360 - Math.abs(a - b));
  const base = hue(primary);
  const clash = (color: string) => {
    const h = hue(color);

    return (isRed(base) && isGreen(h)) || (isGreen(base) && isRed(h));
  };
  const chosen = [primary];
  const fits = (color: string, gap: number) => !clash(color) && chosen.every((other) => distance(hue(other), hue(color)) >= gap);

  if (accent && fits(accent, 60)) {
    chosen.push(accent);
  }

  for (const color of CHART_PALETTE) {
    if (chosen.length < 5 && fits(color, 35)) {
      chosen.push(color);
    }
  }

  for (const color of [...CHART_SPARE, ...CHART_PALETTE]) {
    if (chosen.length < 5 && !chosen.includes(color) && !clash(color) && distance(hue(color), base) >= 25 && fits(color, 18)) {
      chosen.push(color);
    }
  }

  // Sedikit di atas 3:1: kartu kaca dan latar yang diwarnai membuat latar sebenarnya tidak persis putih atau hitam.
  return [primary, ...chosen.slice(1).map((color) => readableAgainst(color, surface, 3.3))];
}

/** Petak hujan kode: lebar dan tinggi (px) agar sambungannya rapat saat berulang. */
const BINARY_TILE = { width: 96, height: 128 };

/** Kolom angka biner yang ekornya memudar ke atas, seperti layar terminal. Tiap kolom: posisi x, baris awal, angkanya. */
const BINARY_COLUMNS: [number, number, string][] = [
  [4, 0, '10110'],
  [28, 3, '0100'],
  [52, 1, '110101'],
  [76, 5, '0011'],
];

function binaryTile(color: string, opacity: number): string {
  const rows = BINARY_TILE.height / 16;
  const digits = BINARY_COLUMNS.flatMap(([x, start, text]) =>
    [...text].map((digit, i) => {
      const fade = (opacity * (i + 1)) / text.length;

      return `<text x='${x}' y='${((start + i) % rows) * 16 + 12}' fill-opacity='${fade.toFixed(3)}'>${digit}</text>`;
    }),
  ).join('');

  return `<svg xmlns='http://www.w3.org/2000/svg' width='${BINARY_TILE.width}' height='${BINARY_TILE.height}'><g fill='${color}' font-family='Consolas,Menlo,monospace' font-size='12'>${digits}</g></svg>`;
}

/** Sisi petak simbol kode (px). */
export const CODE_TILE = 128;

/** Simbol yang akrab bagi programmer, tersebar di satu petak: posisi x, garis dasar y, ukuran, simbolnya. */
const CODE_SYMBOLS: [number, number, number, string][] = [
  [8, 24, 17, '{ }'],
  [70, 18, 12, '=>'],
  [96, 46, 15, '</>'],
  [40, 56, 12, '();'],
  [6, 84, 13, '//'],
  [66, 88, 17, '[ ]'],
  [28, 116, 12, '&&'],
  [98, 118, 13, '!='],
];

const escapeXml = (text: string) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

function codeTile(color: string, opacity: number): string {
  const symbols = CODE_SYMBOLS.map(
    ([x, y, size, text]) => `<text x='${x}' y='${y}' font-size='${size}'>${escapeXml(text)}</text>`,
  ).join('');

  return `<svg xmlns='http://www.w3.org/2000/svg' width='${CODE_TILE}' height='${CODE_TILE}'><g fill='${color}' fill-opacity='${opacity}' font-family='Consolas,Menlo,monospace'>${symbols}</g></svg>`;
}

/** Motif SVG berulang dengan warna garisnya, sebagai url() untuk background-image. */
export function motif(name: string, color: string, opacity: number): string {
  if (name === 'binary' || name === 'code') {
    const tile = name === 'binary' ? binaryTile : codeTile;

    return `url("data:image/svg+xml,${encodeURIComponent(tile(color, opacity))}")`;
  }

  const stroke = `fill='none' stroke='${color}' stroke-opacity='${opacity}' stroke-width='1.2'`;
  const svg =
    name === 'kawung'
      ? // Batik kawung: empat buah aren mengelilingi satu titik.
        `<svg xmlns='http://www.w3.org/2000/svg' width='44' height='44'><g ${stroke}><ellipse cx='22' cy='10' rx='6.5' ry='10'/><ellipse cx='22' cy='34' rx='6.5' ry='10'/><ellipse cx='10' cy='22' rx='10' ry='6.5'/><ellipse cx='34' cy='22' rx='10' ry='6.5'/></g><circle cx='22' cy='22' r='1.8' fill='${color}' fill-opacity='${opacity}'/></svg>`
      : // Bintang segi delapan dari dua persegi, dengan garis penghubung antarpetak.
        `<svg xmlns='http://www.w3.org/2000/svg' width='56' height='56'><g ${stroke}><rect x='17' y='17' width='22' height='22'/><rect x='17' y='17' width='22' height='22' transform='rotate(45 28 28)'/><path d='M0 0L9 9M56 0L47 9M0 56L9 47M56 56L47 47'/></g></svg>`;

  return `url("data:image/svg+xml,${encodeURIComponent(svg)}")`;
}

const mix = (color: string, amount: number, base: string) =>
  `color-mix(in oklab,${color} ${amount}%,${base})`;

/**
 * Latar isi yang ikut warna utama: latar, warna redup, dan garis diwarnai tipis (seperti tema berbayar), kartu tetap
 * paling terang agar isinya terbaca. Selain "plain" dan "tinted", latar isi diberi gradasi atau motif tipis.
 */
function backgroundRules(name: string, color: Design['color']): string {
  if (name === 'plain') {
    return '';
  }

  const shades = themeShades(color);
  const light = shades?.tint ?? shades?.light.color ?? '#737373';
  const dark = shades?.dark.color ?? '#a3a3a3';
  const accent = shades?.accent ?? light;
  const vars = (list: Record<string, string>) =>
    Object.entries(list)
      .map(([key, value]) => `--${key}:${value};`)
      .join('');

  let css =
    `html:root{${vars({
      background: mix(light, 4, '#ffffff'),
      muted: mix(light, 7, '#f5f5f5'),
      accent: mix(light, 10, '#f5f5f5'),
      border: mix(light, 14, '#e5e5e5'),
      input: mix(light, 18, '#e5e5e5'),
      // Teks redup sedikit lebih pekat: latar yang diwarnai menurunkan kontrasnya di bawah 4,5:1.
      'muted-foreground': mix(light, 10, '#5c5c63'),
    })}}` +
    `html.dark{${vars({
      background: mix(dark, 6, '#09090b'),
      card: mix(dark, 7, '#131316'),
      popover: mix(dark, 7, '#131316'),
      muted: mix(dark, 10, '#18181b'),
      accent: mix(dark, 14, '#1c1c20'),
      border: mix(dark, 18, '#27272a'),
      input: mix(dark, 22, '#27272a'),
      'muted-foreground': mix(dark, 10, '#a1a1aa'),
    })}}`;

  // Pola berulang di area isi, dengan gradasi warna milik tiap mode.
  const layer = (image: (shade: string) => string, size: string) => {
    const rule = (shade: string) => `background-image:${image(shade)};background-size:${size};`;

    return `html:root [data-slot="sidebar-inset"]{${rule(light)}}html.dark [data-slot="sidebar-inset"]{${rule(dark)}}`;
  };

  switch (name) {
    case 'gradient': {
      // Gradasi memakai gradasi cerah (milik mode gelap) di kedua mode: warna pekat yang ditipiskan tampak abu-abu.
      const glows = (strong: number, soft: number) =>
        `radial-gradient(60rem 28rem at 100% -8%,${mix(dark, strong, 'transparent')},transparent 70%),radial-gradient(48rem 26rem at -6% 0%,${mix(accent, soft, 'transparent')},transparent 70%),radial-gradient(40rem 30rem at 50% 115%,${mix(dark, soft / 2, 'transparent')},transparent 70%)`;

      css +=
        `html:root [data-slot="sidebar-inset"]{background-image:${glows(42, 28)};}` +
        `html.dark [data-slot="sidebar-inset"]{background-image:${glows(20, 14)};}`;
      break;
    }
    case 'dots':
      css += layer((shade) => `radial-gradient(${mix(shade, 26, 'transparent')} 1px,transparent 1.6px)`, '18px 18px');
      break;
    case 'grid':
      css += layer(
        (shade) =>
          `linear-gradient(${mix(shade, 9, 'transparent')} 1px,transparent 1px),linear-gradient(90deg,${mix(shade, 9, 'transparent')} 1px,transparent 1px)`,
        '28px 28px',
      );
      break;
    case 'kawung':
    case 'geometric':
      css +=
        `html:root [data-slot="sidebar-inset"]{background-image:${motif(name, light, 0.13)};}` +
        `html.dark [data-slot="sidebar-inset"]{background-image:${motif(name, dark, 0.16)};}`;
      break;
    case 'code':
      css +=
        `html:root [data-slot="sidebar-inset"]{background-image:${motif(name, light, 0.1)};}` +
        `html.dark [data-slot="sidebar-inset"]{background-image:${motif(name, dark, 0.09)};}`;
      break;
    case 'window': {
      // Jendela aplikasi desktop klasik: latar dan garis lebih pekat, bilah atas bergradasi seperti toolbar.
      const toolbar = (root: string, top: string, bottom: string) =>
        `${root} [data-slot="sidebar-inset"]>header{background-image:linear-gradient(${top},${bottom});}`;

      css +=
        `html:root{${vars({
          background: mix(light, 10, '#ffffff'),
          card: mix(light, 3, '#ffffff'),
          muted: mix(light, 13, '#f7f7f7'),
          accent: mix(light, 17, '#f7f7f7'),
          border: mix(light, 34, '#e3e6ea'),
          input: mix(light, 40, '#d3d6da'),
          'muted-foreground': mix(light, 12, '#4a4e56'),
        })}}` +
        `html.dark{${vars({
          background: mix(dark, 10, '#0b0d12'),
          card: mix(dark, 11, '#15181f'),
          popover: mix(dark, 11, '#15181f'),
          muted: mix(dark, 15, '#1a1d24'),
          accent: mix(dark, 19, '#1a1d24'),
          border: mix(dark, 26, '#23262d'),
          input: mix(dark, 32, '#23262d'),
          'muted-foreground': mix(dark, 12, '#adb2bd'),
        })}}` +
        toolbar('html:root', mix(light, 5, '#ffffff'), mix(light, 20, '#ffffff')) +
        toolbar('html.dark', mix(dark, 18, '#15181f'), mix(dark, 9, '#15181f'));
      break;
    }
    case 'binary':
      css +=
        `html:root [data-slot="sidebar-inset"]{background-image:${motif(name, light, 0.1)};}` +
        `html.dark [data-slot="sidebar-inset"]{background-image:${motif(name, dark, 0.12)};}`;
      break;
  }

  return css;
}

/** Kartu bergaris tegas, berbayang lembut, kaca buram yang memperlihatkan latar di belakangnya, atau berbilah judul. */
function cardRules(style: string): string {
  // Bayangan sorot dari motion.ts (`--tw-shadow`) ditambahkan di ujung, bukan menggantikan bayangan gaya kartu.
  const card = (root: string, rules: string) => `${root} [data-slot="card"]{${rules.replace(/;$/, ',var(--tw-shadow,0 0 #0000);')}}`;

  switch (style) {
    case 'bordered':
      return card('html', 'box-shadow:0 0 0 1px var(--border);');
    case 'elevated':
      return (
        card('html:root', 'box-shadow:0 0 0 1px color-mix(in oklab,var(--foreground) 5%,transparent),0 1px 2px rgb(0 0 0/0.04),0 12px 32px -14px color-mix(in oklab,var(--primary) 28%,rgb(0 0 0/0.2));') +
        card('html.dark', 'box-shadow:0 0 0 1px rgb(255 255 255/0.07),0 16px 36px -14px rgb(0 0 0/0.7);')
      );
    case 'glass':
      return (
        card('html:root', 'background:color-mix(in oklab,var(--card) 74%,transparent);backdrop-filter:blur(14px) saturate(1.4);box-shadow:0 0 0 1px rgb(255 255 255/0.6),0 10px 30px -14px color-mix(in oklab,var(--primary) 30%,rgb(0 0 0/0.2));') +
        card('html.dark', 'background:color-mix(in oklab,var(--card) 70%,transparent);backdrop-filter:blur(14px) saturate(1.3);box-shadow:0 0 0 1px rgb(255 255 255/0.08),0 16px 36px -14px rgb(0 0 0/0.7);')
      );
    case 'titled': {
      // Judul kartu menjadi bilah bergradasi selebar kartu, seperti kotak grup di aplikasi desktop.
      const header = '[data-slot="card-header"]:first-child';
      const strip = (from: number, to: number) =>
        `linear-gradient(${mix('var(--lir-strip,var(--primary))', from, 'var(--card)')},${mix('var(--lir-strip,var(--primary))', to, 'var(--card)')})`;

      return (
        card('html', 'box-shadow:0 0 0 1px var(--border);') +
        `html [data-slot="card"]:has(>${header}){padding-top:0;}` +
        `html [data-slot="card"]>${header}{padding-block:0.625rem;border-radius:0;border-bottom:1px solid var(--border);background-image:${strip(14, 24)};}` +
        `html.dark [data-slot="card"]>${header}{background-image:${strip(20, 12)};}`
      );
    }
    default:
      return '';
  }
}

/** Tombol utama dengan gradasinya sendiri, untuk preset yang warna tombolnya berbeda dari warna utama. */
function buttonRules([top, bottom]: [string, string]): string {
  const button = 'html [data-slot="button"].bg-primary';

  return (
    `${button}{background:linear-gradient(${top},${bottom});background-clip:border-box;color:#1a1a1a;border-color:color-mix(in oklab,${bottom} 45%,#4a4a4a);}` +
    `${button}:hover{background:linear-gradient(${bottom},color-mix(in oklab,${bottom} 88%,#b45309));}`
  );
}

/** CSS untuk sebuah desain; kosong bila tidak ada yang diatur. */
export function designCss(design: Design): string {
  let css = '';
  const shades = themeShades(design.color);

  if (shades) {
    const rules = ({ color, foreground }: Shade, surface: string) =>
      ['primary', 'sidebar-primary']
        .map((name) => `--${name}:${color};--${name}-foreground:${foreground};`)
        .join('') +
      `--ring:${color};--sidebar-ring:${color};` +
      chartPalette(color, shades.accent, surface)
        .map((value, i) => `--chart-${i + 1}:${value};`)
        .join('');
    // "html:root" mengalahkan ":root" dan ".dark" milik aplikasi, di mana pun stylesheet-nya dimuat.
    css += `html:root{${rules(shades.light, '#ffffff')}}html.dark{${rules(shades.dark, '#131316')}}`;

    if (shades.tint) {
      css += `html:root{--lir-strip:${shades.tint};}html.dark{--lir-strip:${shades.dark.color};}`;
    }

    if (shades.button) {
      css += buttonRules(shades.button);
    }
  }

  const radius = design.radius ? RADII[design.radius] : undefined;

  if (radius !== undefined) {
    css += `html:root{--radius:${radius};}`;
  }

  const font = design.font ? FONTS[design.font] : undefined;

  if (font) {
    css += `html:root{--font-sans:${font.family};--font-heading:${font.family};}html:root,html:root body,html:root .font-heading{font-family:${font.family};}`;
  }

  const size = design.font_size ? FONT_SIZES[design.font_size] : undefined;

  if (size) {
    css += `html{font-size:${size};}`;
  }

  if (design.sidebar_style) {
    css += sidebarRules(design.sidebar_style, design.color);
  }

  if (design.background) {
    css += backgroundRules(design.background, design.color);
  }

  if (design.card_style) {
    css += cardRules(design.card_style);
  }

  return css;
}

function element<K extends 'style' | 'link'>(
  tag: K,
  id: string,
  wanted: boolean,
): HTMLElementTagNameMap[K] | null {
  const existing = document.getElementById(id) as HTMLElementTagNameMap[K] | null;

  if (!wanted) {
    existing?.remove();

    return null;
  }

  return (
    existing ??
    document.head.appendChild(Object.assign(document.createElement(tag), { id }))
  );
}

/** Mode untuk orang yang belum memilih sendiri (pilihannya, disimpan di browser, selalu menang). */
function applyDefaultAppearance(mode: string | null | undefined): void {
  const root = document.documentElement;
  const had = root.dataset.lirAppearance;

  if (mode) {
    root.dataset.lirAppearance = mode;
  } else {
    delete root.dataset.lirAppearance;
  }

  let picked: string | null = null;

  try {
    picked = localStorage.getItem('appearance');
  } catch {
    // Storage diblokir: tidak ada pilihan sendiri.
  }

  // Tanpa default (sekarang atau sebelumnya) penanganan mode gelap milik halaman dibiarkan.
  if (picked === null && (mode || had)) {
    root.classList.toggle(
      'dark',
      mode === 'dark' ||
        (mode === 'system' &&
          window.matchMedia('(prefers-color-scheme: dark)').matches),
    );
  }
}

export function applyDesign(design: Design): void {
  const css = designCss(design);
  const style = element('style', 'lir-design', css !== '');

  if (style) {
    style.textContent = css;
  }

  const google = design.font ? FONTS[design.font]?.google : undefined;
  const link = element('link', 'lir-design-font', google !== undefined);

  if (link) {
    const href = `https://fonts.googleapis.com/css2?family=${google}:wght@400;500;600;700&display=swap`;
    link.rel = 'stylesheet';

    if (link.getAttribute('href') !== href) {
      link.href = href;
    }
  }

  applyDefaultAppearance(design.appearance);
}

/* Desain yang sedang dicoba di halaman pengaturan, ditampilkan menggantikan yang tersimpan sampai dibersihkan. */
let preview: Design | null = null;
const listeners = new Set<() => void>();

export function previewDesign(design: Design | null): void {
  preview = design;
  listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);

  return () => listeners.delete(listener);
}

/* Apakah tema akun sudah diterapkan sejak masuk. */
let followed = false;

/**
 * Untuk bingkai halaman: menerapkan desain lalu mengembalikannya. Aplikasi yang tidak membagikan `site.design`
 * halamannya tidak diubah.
 */
export function useDesign(): Design {
  const site = usePage<{ site?: { design?: Design; preferences?: Preferences | null } }>().props.site;
  const shared = site?.design;
  const preferences = site?.preferences;

  // Animasi kit dan pilihan "Kurangi animasi" di browser ini, sebelum halaman pertama tergambar.
  useLayoutEffect(() => {
    installMotion();
    applyReducedMotion(storedReducedMotion());
  }, []);

  // Tema di akun menang sekali per kunjungan; sesudahnya pilihan di sini yang terbaru.
  useLayoutEffect(() => {
    setSignedIn(!!preferences);

    if (!preferences) {
      if (followed) {
        forgetSidebarChoice();
      }

      followed = false;
    } else if (!followed) {
      followed = true;

      if (preferences.appearance) {
        pickAppearance(preferences.appearance);
      }

      if (typeof preferences.reduce_motion === 'boolean') {
        pickReducedMotion(preferences.reduce_motion);
      }
    }
  }, [preferences]);

  const tried = useSyncExternalStore(
    subscribe,
    () => preview,
    () => null,
  );
  const design = tried ?? shared;
  const key = design ? JSON.stringify(design) : '';

  useLayoutEffect(() => {
    if (key !== '') {
      applyDesign(JSON.parse(key) as Design);
    }
  }, [key]);

  return design ?? {};
}
