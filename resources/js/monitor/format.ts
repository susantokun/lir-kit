import { t } from '../adapters';
import { pageLocale } from '../time-ago';

export type RunStatus = 'running' | 'done' | 'failed' | 'released' | 'skipped';

/** Durasi singkat: "120 ms", "1,4 dtk", "2 mnt 5 dtk". */
export function duration(ms: number | null | undefined): string {
  if (ms === null || ms === undefined) {
    return '—';
  }

  if (ms < 1000) {
    return t('{n} ms', { n: Math.round(ms) });
  }

  if (ms < 60_000) {
    return t('{n} dtk', { n: (ms / 1000).toLocaleString(pageLocale(), { maximumFractionDigits: 1 }) });
  }

  const minutes = Math.floor(ms / 60_000);

  if (minutes >= 60) {
    return t('{h} j {m} mnt', { h: Math.floor(minutes / 60), m: minutes % 60 });
  }

  return t('{m} mnt {s} dtk', { m: minutes, s: Math.round((ms % 60_000) / 1000) });
}

/** Nama class job dipecah: nama pendek dan namespace-nya. */
export function splitName(name: string): { base: string; space: string } {
  const parts = name.split('\\');
  const base = parts.pop() ?? name;

  return { base, space: parts.join('\\') };
}

/** Hitung mundur ke jalan berikutnya: "04:12", "2 j 05 mnt", atau "3 hari lagi". */
export function countdown(target: string | null, now: number): string {
  if (!target) {
    return '—';
  }

  const seconds = Math.max(0, Math.round((new Date(target).getTime() - now) / 1000));

  if (seconds === 0) {
    return t('sekarang');
  }

  if (seconds >= 86_400) {
    return t('{n} hari lagi', { n: Math.round(seconds / 86_400) });
  }

  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  const pad = (value: number) => String(value).padStart(2, '0');

  return hours > 0 ? t('{h} j {m} mnt', { h: hours, m: pad(minutes) }) : `${pad(minutes)}:${pad(seconds % 60)}`;
}

/** Ekspresi cron yang umum dalam kalimat; selain itu ekspresinya apa adanya. */
export function describeCron(expression: string): string {
  const parts = expression.trim().split(/\s+/);

  if (parts.length !== 5) {
    return expression;
  }

  const [minute, hour, day, month, weekday] = parts;
  const number = /^\d+$/;
  const step = /^\*\/(\d+)$/;
  const time = () => `${hour.padStart(2, '0')}:${minute.padStart(2, '0')}`;
  const restFree = day === '*' && month === '*' && weekday === '*';

  if (expression === '* * * * *') {
    return t('Setiap menit');
  }

  if (step.test(minute) && hour === '*' && restFree) {
    return t('Setiap {n} menit', { n: minute.match(step)?.[1] });
  }

  if (number.test(minute) && hour === '*' && restFree) {
    return minute === '0' ? t('Setiap jam') : t('Setiap jam, menit ke-{m}', { m: minute });
  }

  if (number.test(minute) && step.test(hour) && restFree) {
    return t('Setiap {n} jam', { n: hour.match(step)?.[1] });
  }

  if (number.test(minute) && number.test(hour)) {
    if (restFree) {
      return t('Setiap hari pukul {time}', { time: time() });
    }

    if (day === '*' && month === '*' && number.test(weekday)) {
      // 7 Januari 2024 jatuh pada hari Minggu (0).
      const name = new Date(2024, 0, 7 + (Number(weekday) % 7)).toLocaleDateString(pageLocale(), { weekday: 'long' });

      return t('Setiap {day} pukul {time}', { day: name, time: time() });
    }

    if (number.test(day) && month === '*' && weekday === '*') {
      return t('Setiap tanggal {d} pukul {time}', { d: day, time: time() });
    }
  }

  return expression;
}
