import { t } from './adapters';

const STEPS: [Intl.RelativeTimeFormatUnit, number][] = [
  ['day', 86400],
  ['hour', 3600],
  ['minute', 60],
];

/** "baru saja", "5 menit yang lalu", in the page's language. */
export function timeAgo(value: string | null | undefined): string {
  if (!value) {
    return '—';
  }

  const seconds = Math.round((Date.now() - new Date(value).getTime()) / 1000);

  if (seconds < 60) {
    return t('baru saja');
  }

  const [unit, size] = STEPS.find(([, step]) => seconds >= step) ?? STEPS[2];

  return new Intl.RelativeTimeFormat(pageLocale(), { numeric: 'always' }).format(
    -Math.floor(seconds / size),
    unit,
  );
}

/** The language the page declares, for dates. */
export const pageLocale = (): string =>
  (typeof document === 'undefined' ? '' : document.documentElement.lang) || 'id';
