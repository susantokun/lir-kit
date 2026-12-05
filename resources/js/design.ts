/**
 * Puts the design chosen in Pengaturan > Desain on the page. It follows the Inertia prop `site.design` (part of
 * LirKit::site()). Every setting that is empty leaves the page's own look alone. The accepted values are the same
 * as in DesignSettings.php.
 *
 * Colors, font, text size and corners are CSS overrides; the sidebar shape, content width and sign-in layout are
 * read by the page frames through useDesign().
 */
import { usePage } from '@inertiajs/react';
import { useLayoutEffect, useSyncExternalStore } from 'react';
import { pickAppearance } from './hooks/use-appearance';
import { forgetSidebarChoice } from './hooks/use-sidebar-choice';
import { setSignedIn, type Preferences } from './preferences';
import { themeShades, type Shade } from './theme-color';

export type Design = {
  color?: string | null;
  font?: string | null;
  font_size?: string | null;
  radius?: string | null;
  appearance?: string | null;
  sidebar_style?: string | null;
  sidebar_variant?: string | null;
  content_width?: string | null;
  auth_layout?: string | null;
  auth_background?: string | null;
};

const SYSTEM_FONTS =
  'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

/** Font choices. Those with `google` are loaded from Google Fonts, and only when chosen. */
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

/** The sidebar's own colors, for light and dark mode. */
function sidebarRules(style: string, color: Design['color']): string {
  const shades = themeShades(color);
  const { light, dark } = shades ?? NEUTRAL;
  const vars = (list: Record<string, string>) =>
    Object.entries(list)
      .map(([name, value]) => `--${name}:${value};`)
      .join('');
  // Text greyed out inside the sidebar must follow the sidebar, not the page.
  const muted =
    'html [data-sidebar="sidebar"]{--muted-foreground:color-mix(in oklab,var(--sidebar-foreground) 68%,transparent);}';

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
    const tinted = (base: string) =>
      vars({
        sidebar: `color-mix(in oklab,${base} 7%,var(--background))`,
        'sidebar-foreground': 'var(--foreground)',
        'sidebar-accent': `color-mix(in oklab,${base} 16%,var(--background))`,
        'sidebar-accent-foreground': 'var(--foreground)',
        'sidebar-border': `color-mix(in oklab,${base} 18%,var(--background))`,
      });
    const base = (shade: Shade) => (shades ? shade.color : '#737373');

    return `html:root{${tinted(base(light))}}html.dark{${tinted(base(dark))}}`;
  }

  const solid = (
    background: string,
    foreground: string,
    highlight: Shade,
  ) =>
    vars({
      sidebar: background,
      'sidebar-foreground': foreground,
      'sidebar-accent': `color-mix(in oklab,${foreground} 14%,${background})`,
      'sidebar-accent-foreground': foreground,
      'sidebar-border': `color-mix(in oklab,${foreground} 16%,${background})`,
      'sidebar-primary': highlight.color,
      'sidebar-primary-foreground': highlight.foreground,
      'sidebar-ring': highlight.color,
    }) +
    // The brand mark and the count pills use --primary: it has to stand out on this background.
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

  // brand: the sidebar takes the main color itself, deep in both modes so the menu stays readable.
  const deep = light;
  const highlight = { color: deep.foreground, foreground: deep.color };

  return (
    block('html:root', solid(deep.color, deep.foreground, highlight)) +
    block(
      'html.dark',
      solid(
        `color-mix(in oklab,${deep.color} 70%,#000000)`,
        deep.foreground,
        highlight,
      ),
    ) +
    muted
  );
}

/** The CSS for a design; empty when nothing is set. */
export function designCss(design: Design): string {
  let css = '';
  const shades = themeShades(design.color);

  if (shades) {
    const rules = ({ color, foreground }: Shade) =>
      ['primary', 'sidebar-primary']
        .map((name) => `--${name}:${color};--${name}-foreground:${foreground};`)
        .join('') + `--ring:${color};--sidebar-ring:${color};`;
    // "html:root" outranks the application's ":root" and ".dark", wherever its stylesheet is loaded.
    css += `html:root{${rules(shades.light)}}html.dark{${rules(shades.dark)}}`;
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

/** The mode for people who have not picked one themselves (their pick, kept in the browser, always wins). */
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
    // Storage is blocked: nobody has a pick of their own then.
  }

  // Without a default (now or just before) the page's own handling of dark mode is left alone.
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

/* A design being tried out on the settings page, shown instead of the saved one until it is cleared. */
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

/* Whether the account's theme has been applied since signing in. */
let followed = false;

/**
 * For the page frames: applies the design and returns it. An app that does not share `site.design` keeps its pages
 * untouched.
 */
export function useDesign(): Design {
  const site = usePage<{ site?: { design?: Design; preferences?: Preferences | null } }>().props.site;
  const shared = site?.design;
  const preferences = site?.preferences;

  // The theme kept on the account wins once per visit; after that the choices made here are the newest.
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
