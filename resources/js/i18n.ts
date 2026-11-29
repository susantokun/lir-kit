/**
 * Which language the kit's texts are shown in. It follows the Inertia prop `lirLocale` (share
 * `LirKit::locale()` from your middleware); an app that does not share it stays in Indonesian.
 *
 * Texts are read while modules load, so a change of language (the switch, or signing in as someone who chose
 * another one) reloads the page instead of re-rendering it.
 */
import { router } from '@inertiajs/react';
import en from './lang.en.json';

export type KitLocale = {
  current: string;
  available: { code: string; label: string }[];
};

/** Translations by language, keyed by the Indonesian text. Add yours here or with addTranslations(). */
const dictionaries: Record<string, Record<string, string>> = { en };

let loaded: { locale: string | null } | null = null;

/** "en_US" and "en-GB" both use the "en" translations. */
const language = (locale: string) => locale.toLowerCase().split(/[-_]/)[0];

/** The first page Inertia was handed, read from the HTML (Inertia 3 uses a script tag, Inertia 2 an attribute). */
function firstPageLocale(): string | null {
  const script = document.querySelector(
    'script[data-page][type="application/json"]',
  );
  const raw = script
    ? script.textContent
    : document.querySelector('div[data-page]')?.getAttribute('data-page');

  try {
    const page = JSON.parse(raw ?? '') as {
      props?: { lirLocale?: KitLocale };
    };

    return page.props?.lirLocale?.current ?? null;
  } catch {
    return null;
  }
}

function currentLocale(): string | null {
  if (loaded === null) {
    if (typeof document === 'undefined') {
      return null;
    }

    loaded = { locale: firstPageLocale() };

    if (loaded.locale !== null) {
      router.on('navigate', (event) => {
        const next = (event.detail.page.props as { lirLocale?: KitLocale })
          .lirLocale?.current;

        if (next && next !== loaded?.locale) {
          window.location.reload();
        }
      });
    }
  }

  return loaded.locale;
}

/** The text in the current language, or the Indonesian source when there is no translation. */
export function translate(text: string): string {
  const locale = currentLocale();

  return (locale && dictionaries[language(locale)]?.[text]) || text;
}

/** Adds or overrides translations, e.g. your app's own texts or another language. Call before the app renders. */
export function addTranslations(
  locale: string,
  translations: Record<string, string>,
): void {
  const key = language(locale);
  dictionaries[key] = { ...dictionaries[key], ...translations };
}
