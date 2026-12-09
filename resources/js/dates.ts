import { enUS, id } from 'react-day-picker/locale';
import { translate } from './i18n';

/** yyyy-mm-dd dalam waktu lokal (yang diharapkan API), tanpa geser zona waktu. */
export const toIso = (d: Date) =>
  `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

export const fromIso = (s: string) => {
  const [y, m, d] = s.split('-').map(Number);

  return new Date(y, m - 1, d);
};

/** Kalender memakai bahasa yang sama dengan teks kit. */
export const calendarLocale = () => (translate('Hari ini') === 'Hari ini' ? id : enUS);

export const formatDate = (iso: string, month: 'short' | 'long' = 'long') =>
  fromIso(iso).toLocaleDateString(calendarLocale().code, { day: 'numeric', month, year: 'numeric' });
