import type { CSSProperties } from 'react';
import { cn } from '@/lib/utils';
import { t } from '../adapters';
import { FONTS } from '../design';
import { themeShades } from '../theme-color';

/**
 * Panel terminal untuk latar "Hujan kode" (`binary`): kolom kode yang jatuh dan jendela terminal yang mengetik. Hanya
 * transform dan opacity yang bergerak (kecuali ketikan pendek), dan semuanya diam bagi yang memilih gerakan dikurangi.
 */
const MOTION = `
@keyframes lir-code-fall {
  from { transform: translate3d(0, -100%, 0); }
  to { transform: translate3d(0, 100cqh, 0); }
}
@keyframes lir-term-type { from { width: 0; } }
@keyframes lir-term-show { from { opacity: 0; } }
@keyframes lir-term-blink { 50% { opacity: 0; } }
@keyframes lir-term-scan {
  from { transform: translate3d(0, -100%, 0); }
  to { transform: translate3d(0, 100cqh, 0); }
}
.lir-code-column { transform: translate3d(0, calc(var(--lir-rest) * 1cqh), 0); animation: lir-code-fall linear infinite; }
.lir-term-type { animation: lir-term-type backwards; }
.lir-term-show { animation: lir-term-show 1ms backwards; }
.lir-term-blink { animation: lir-term-blink 1.1s steps(1) infinite; }
.lir-term-scan { animation: lir-term-scan 7s linear infinite; }
html[data-lir-motion=reduce] :is(.lir-code-column, .lir-term-type, .lir-term-show, .lir-term-blink) { animation: none; }
html[data-lir-motion=reduce] .lir-term-scan { display: none; }
@media (prefers-reduced-motion: reduce) {
  .lir-code-column, .lir-term-type, .lir-term-show, .lir-term-blink { animation: none; }
  .lir-term-scan { display: none; }
}
`;

/** Gaya gerak layar kerja di panel; dipasang sekali di <head>. */
export function TerminalMotion() {
  return (
    <style href="lir-kit-auth-terminal" precedence="default">
      {MOTION}
    </style>
  );
}

/** Angka acak yang selalu sama untuk masukan yang sama (0 sampai 1), jadi hujannya tidak berubah tiap render. */
const noise = (seed: number) => {
  const value = Math.sin(seed * 127.1 + 311.7) * 43758.5453;

  return value - Math.floor(value);
};

const COLUMNS = Array.from({ length: 56 }, (_, i) => {
  const seconds = 7 + noise(i) * 10;

  return {
    text: Array.from({ length: 10 + Math.floor(noise(i + 100) * 14) }, (__, j) => (noise(i * 31 + j) > 0.5 ? '1' : '0')),
    seconds,
    delay: -noise(i + 200) * seconds,
    size: [12, 14, 17][Math.floor(noise(i + 300) * 3)],
    opacity: 0.25 + noise(i + 400) * 0.55,
    rest: Math.round(noise(i + 500) * 90 - 10),
  };
});

/** Hujan kode biner dengan warna teks: tiap kolom punya kecepatan, ukuran, dan ujung menyala sendiri. */
export function CodeRain({ className }: { className?: string }) {
  return (
    <>
      <TerminalMotion />
      <div
        aria-hidden
        className={cn('pointer-events-none absolute inset-0 overflow-hidden select-none [container-type:size]', className)}
        style={{ fontFamily: FONTS.mono.family }}
      >
        {COLUMNS.map((column, i) => (
          <span
            key={i}
            className="lir-code-column absolute top-0 flex flex-col items-center leading-[1.25] [mask-image:linear-gradient(to_bottom,transparent,black_85%)]"
            style={{
              left: `calc(${i} * max(26px, 100cqw / ${COLUMNS.length}) + 6px)`,
              fontSize: column.size,
              opacity: column.opacity,
              animationDuration: `${column.seconds}s`,
              animationDelay: `${column.delay}s`,
              ['--lir-rest' as string]: column.rest,
            }}
          >
            {column.text.map((digit, j) => (
              <span
                key={j}
                style={
                  j === column.text.length - 1
                    ? { color: 'color-mix(in oklab, currentColor 35%, white)', textShadow: '0 0 10px currentColor, 0 0 3px currentColor' }
                    : undefined
                }
              >
                {digit}
              </span>
            ))}
          </span>
        ))}
      </div>
    </>
  );
}

/** Garis pindai layar tabung dan satu sapuan cahaya, di atas hujan kode dan di bawah teks. */
export function Scanlines() {
  return (
    <div aria-hidden className="pointer-events-none absolute inset-0 overflow-hidden [container-type:size]">
      <div className="absolute inset-0 bg-[repeating-linear-gradient(to_bottom,transparent_0_2px,rgb(0_0_0/0.28)_2px_4px)]" />
      <div className="lir-term-scan absolute inset-x-0 top-0 h-40 bg-gradient-to-b from-transparent via-current to-transparent opacity-[0.08]" />
    </div>
  );
}

/**
 * Warna panel bermerek untuk latar "Hujan kode": layar hitam dengan teks warna utama yang cerah, di mode terang dan
 * gelap. Isi panel memakai --primary dan --primary-foreground, jadi cukup keduanya yang diganti. Latar lain: undefined.
 */
export function terminalPanel(background: string, color: string | null | undefined): CSSProperties | undefined {
  if (background !== 'binary') {
    return undefined;
  }

  const bright = themeShades(color)?.dark.color ?? '#e5e5e5';

  return {
    ['--primary' as string]: `color-mix(in oklab, ${bright} 5%, #030504)`,
    ['--primary-foreground' as string]: bright,
  };
}

/** Nama aplikasi sebagai nama mesin, mis. "Toko Maju" menjadi "toko-maju". */
export const host = (name: string) =>
  name
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '') || 'app';

/** Milidetik per huruf yang diketik. */
export const KEYSTROKE = 65;

/**
 * Jendela terminal yang mengetik perintah lalu menampilkan poin unggulan panel sebagai keluarannya. `compact` untuk
 * gambar kecil di Pengaturan > Desain.
 */
export function AuthTerminal({ name, points, compact = false }: { name: string; points: string[]; compact?: boolean }) {
  let clock = compact ? 200 : 700;

  /** Waktu mulai baris berikutnya. */
  const at = (duration: number) => {
    const start = clock;
    clock += duration;

    return start;
  };

  const command = (text: string) => {
    const shown = at(120);
    const typing = text.length * KEYSTROKE;
    const start = at(typing + 260);

    return (
      <p className="lir-term-show flex" style={{ animationDelay: `${shown}ms` }}>
        <span className="mr-[1ch] shrink-0 opacity-60">$</span>
        <span
          className="lir-term-type inline-block overflow-hidden font-semibold whitespace-nowrap"
          style={{
            width: `${text.length}ch`,
            animationDuration: `${typing}ms`,
            animationDelay: `${start}ms`,
            animationTimingFunction: `steps(${text.length})`,
          }}
        >
          {text}
        </span>
      </p>
    );
  };

  return (
    <div
      className={cn(
        'overflow-hidden rounded-lg border border-primary-foreground/30 bg-primary/85 shadow-[0_0_40px_-12px_var(--primary-foreground)] backdrop-blur-[2px]',
        compact ? 'text-[0.55rem] leading-relaxed' : 'text-[0.8125rem] leading-relaxed',
      )}
      style={{ fontFamily: FONTS.mono.family }}
    >
      <TerminalMotion />
      <div aria-hidden className={cn('flex items-center border-b border-primary-foreground/20 bg-primary-foreground/10', compact ? 'gap-1 px-2 py-1' : 'gap-1.5 px-3.5 py-2')}>
        {[0.9, 0.5, 0.25].map((opacity) => (
          <span key={opacity} className={cn('rounded-full bg-primary-foreground', compact ? 'size-1' : 'size-2.5')} style={{ opacity }} />
        ))}
        <span className="ml-2 truncate opacity-70">{`${t('tamu')}@${host(name)}: ~`}</span>
      </div>
      <div className={cn('flex flex-col', compact ? 'gap-0.5 p-2' : 'gap-1 p-4')}>
        <div aria-hidden>
          {command('whoami')}
          <p className="lir-term-show opacity-75" style={{ animationDelay: `${at(350)}ms` }}>
            {t('tamu')}
          </p>
        </div>
        {points.length > 0 && (
          <>
            <div aria-hidden>{command('cat README.md')}</div>
            <ul>
              {points.map((text, i) => (
                <li key={i} className="lir-term-show flex gap-[1ch]" style={{ animationDelay: `${at(170)}ms` }}>
                  <span aria-hidden className="shrink-0 whitespace-pre">
                    [<span className="font-bold">ok</span>]
                  </span>
                  <span className="opacity-85">{text}</span>
                </li>
              ))}
            </ul>
          </>
        )}
        <div aria-hidden>
          {command('login')}
          <p className="lir-term-show flex items-center" style={{ animationDelay: `${at(0)}ms` }}>
            <span className="opacity-75">{t('Menunggu identitas Anda')}</span>
            <span className="lir-term-blink ml-[0.5ch] inline-block h-[1.1em] w-[1ch] bg-current" />
          </p>
        </div>
      </div>
    </div>
  );
}

/** Siku di keempat sudut bingkai form, seperti bidikan. Induknya harus `relative`. */
export function CornerMarks({ className }: { className?: string }) {
  return (
    <>
      {['-top-px -left-px border-t-2 border-l-2', '-top-px -right-px border-t-2 border-r-2', '-bottom-px -left-px border-b-2 border-l-2', '-right-px -bottom-px border-r-2 border-b-2'].map((corner) => (
        <span key={corner} aria-hidden className={cn('pointer-events-none absolute size-5 border-primary', corner, className)} />
      ))}
    </>
  );
}
