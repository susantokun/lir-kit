/**
 * Bahasa teks kit. Mengikuti prop Inertia `lirLocale` (bagikan `LirKit::locale()` dari middleware); aplikasi yang
 * tidak membagikannya tetap Bahasa Indonesia.
 *
 * Teks dibaca saat modul dimuat, jadi pergantian bahasa (lewat tombol, atau masuk sebagai orang dengan bahasa lain)
 * memuat ulang halaman, bukan render ulang.
 */
import { router } from '@inertiajs/react';
import en from './lang.en.json';

export type KitLocale = {
  current: string;
  available: { code: string; label: string }[];
};

/** Terjemahan per bahasa, dengan kunci teks Indonesia. Tambahkan di sini atau lewat addTranslations(). */
const dictionaries: Record<string, Record<string, string>> = { en };

let loaded: { locale: string | null } | null = null;

/** "en_US" dan "en-GB" sama-sama memakai terjemahan "en". */
const language = (locale: string) => locale.toLowerCase().split(/[-_]/)[0];

/** Halaman pertama yang diberikan Inertia, dibaca dari HTML (Inertia 3 memakai tag script, Inertia 2 atribut). */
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

/** Teks dalam bahasa aktif, atau sumber Indonesia bila tidak ada terjemahan. */
export function translate(text: string): string {
  const locale = currentLocale();

  return (locale && dictionaries[language(locale)]?.[text]) || text;
}

/** Menambah atau mengganti terjemahan, mis. teks aplikasi atau bahasa lain. Panggil sebelum aplikasi dirender. */
export function addTranslations(
  locale: string,
  translations: Record<string, string>,
): void {
  const key = language(locale);
  dictionaries[key] = { ...dictionaries[key], ...translations };
}
