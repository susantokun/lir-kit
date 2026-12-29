import { ArrowLeftIcon, CheckIcon, PlayIcon, SaveIcon, SearchIcon, XIcon } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { t } from '../adapters';
import { FONTS } from '../design';
import { themeShades } from '../theme-color';
import { AuthTerminal, host, KEYSTROKE, TerminalMotion, terminalPanel } from './auth-terminal';

/**
 * Panel halaman masuk yang berisi layar kerja: terminal (`binary`), editor kode (`code`), dan editor ABAP bergaya SAP
 * Signature (`abap`). Poin unggulan dari Pengaturan > Desain menjadi isi layarnya. Gerakannya milik auth-terminal.tsx,
 * jadi ikut diam bagi yang memilih gerakan dikurangi.
 */
const SCREENS = ['binary', 'code', 'abap'];

export const hasAuthScreen = (background: string) => SCREENS.includes(background);

/** Warna panel di belakang layar kerja, sama di mode terang dan gelap. Latar lain: undefined. */
export function authScreenPanel(background: string, color: string | null | undefined): CSSProperties | undefined {
  const shades = themeShades(color);

  switch (background) {
    case 'code': {
      const bright = shades?.dark.color ?? '#e5e5e5';

      return {
        ['--primary' as string]: `color-mix(in oklab, ${bright} 6%, #14161c)`,
        ['--primary-foreground' as string]: '#e6e9ef',
        ['--lir-bright' as string]: bright,
      };
    }
    case 'abap':
      return {
        ['--primary' as string]: shades?.light.color ?? '#262626',
        ['--primary-foreground' as string]: shades?.light.foreground ?? '#fafafa',
      };
    default:
      return terminalPanel(background, color);
  }
}

type ScreenProps = { name: string; points: string[]; compact?: boolean };

/** Layar kerja untuk latar ini. `compact` untuk gambar kecil di Pengaturan > Desain. */
export function AuthScreen({ background, ...props }: ScreenProps & { background: string }) {
  switch (background) {
    case 'code':
      return <CodeEditor {...props} />;
    case 'abap':
      return <AbapEditor {...props} />;
    default:
      return <AuthTerminal {...props} />;
  }
}

/** Milidetik antarbaris yang muncul. */
const LINE_PAUSE = 130;

/** Satu baris editor: nomor di tepi kiri, isinya boleh turun baris. */
function Line({ number, gutter, delay, children }: { number: number; gutter: string; delay: number; children?: ReactNode }) {
  return (
    <div className="flex">
      <span aria-hidden className={cn('w-[5ch] shrink-0 pr-[1.5ch] text-right select-none', gutter)}>
        {number}
      </span>
      <div className="lir-term-show min-w-0 flex-1 pr-[1ch] pl-[1ch]" style={{ animationDelay: `${delay}ms` }}>
        {children ?? '\u00a0'}
      </div>
    </div>
  );
}

/** Teks yang diketik huruf demi huruf, diakhiri kursor. `length` = jumlah hurufnya. */
function Typed({ length, delay, children }: { length: number; delay: number; children: ReactNode }) {
  return (
    <span className="flex items-center">
      <span
        className="lir-term-type inline-block overflow-hidden whitespace-pre"
        style={{
          width: `${length}ch`,
          animationDuration: `${length * KEYSTROKE}ms`,
          animationDelay: `${delay}ms`,
          animationTimingFunction: `steps(${length})`,
        }}
      >
        {children}
      </span>
      <span className="lir-term-blink inline-block h-[1.15em] w-[2px] shrink-0 bg-current" />
    </span>
  );
}

/** Warna sintaks di latar gelap, semuanya di atas 4,5:1. */
const DARK_SYNTAX = {
  keyword: 'text-[#c586c0]',
  name: 'text-[#9cdcfe]',
  call: 'text-[#dcdcaa]',
  string: 'text-[#ce9178]',
  comment: 'text-[#7fb069] italic',
};

/** Jendela editor kode: tab berkas, baris bernomor, dan bilah status. Poin unggulan menjadi isi sebuah daftar. */
function CodeEditor({ name, points, compact = false }: ScreenProps) {
  const start = compact ? 200 : 700;
  let number = 0;
  const line = () => {
    const current = number++;

    return { number: current + 1, gutter: 'text-primary-foreground/35', delay: start + current * LINE_PAUSE };
  };
  const syntax = DARK_SYNTAX;
  const bar = compact ? 'px-2 py-0.5' : 'px-3 py-1';

  return (
    <div
      className={cn(
        'overflow-hidden rounded-lg border border-primary-foreground/15 bg-[color-mix(in_oklab,var(--primary)_92%,black)] shadow-2xl shadow-black/50',
        compact ? 'text-[0.55rem] leading-relaxed' : 'text-[0.8125rem] leading-relaxed',
      )}
      style={{ fontFamily: FONTS.mono.family }}
    >
      <TerminalMotion />
      <div aria-hidden className="flex items-stretch bg-primary-foreground/[0.07]">
        <span className={cn('flex items-center', compact ? 'gap-1 px-2' : 'gap-1.5 px-3.5')}>
          {['#ff5f57', '#febc2e', '#28c840'].map((color) => (
            <span key={color} className={cn('rounded-full', compact ? 'size-1' : 'size-2.5')} style={{ backgroundColor: color }} />
          ))}
        </span>
        <span className={cn('flex items-center gap-[1ch] border-t-2 border-(--lir-bright) bg-[color-mix(in_oklab,var(--primary)_92%,black)]', compact ? 'px-2 py-0.5' : 'px-3.5 py-1.5')}>
          <span className="font-bold text-(--lir-bright)">TS</span>
          welcome.ts
          <XIcon className="size-[1em] opacity-50" />
        </span>
        <span className={cn('flex items-center opacity-45', compact ? 'px-2' : 'px-3.5')}>login.tsx</span>
      </div>

      <div className={compact ? 'py-1' : 'py-3'}>
        <div aria-hidden>
          <Line {...line()}>
            <span className={cn('break-all', syntax.comment)}>{`// ${host(name)}/welcome.ts`}</span>
          </Line>
          <Line {...line()}>
            <span className={syntax.keyword}>import</span> {'{ '}
            <span className={syntax.name}>login</span>
            {' } '}
            <span className={syntax.keyword}>from</span> <span className={syntax.string}>'@/auth'</span>;
          </Line>
          <Line {...line()} />
        </div>
        {points.length > 0 && (
          <>
            <div aria-hidden>
              <Line {...line()}>
                <span className={syntax.keyword}>const</span> <span className={syntax.name}>features</span> = [
              </Line>
            </div>
            <ul>
              {points.map((text, i) => (
                <li key={i}>
                  <Line {...line()}>
                    <span className={cn('block pl-[2ch]', syntax.string)}>
                      <span aria-hidden>'</span>
                      {text}
                      <span aria-hidden>
                        '<span className="text-primary-foreground">,</span>
                      </span>
                    </span>
                  </Line>
                </li>
              ))}
            </ul>
            <div aria-hidden>
              <Line {...line()}>];</Line>
              <Line {...line()} />
            </div>
          </>
        )}
        <div aria-hidden>
          <Line {...line()}>
            <Typed length={'await login(guest);'.length} delay={start + number * LINE_PAUSE + 200}>
              <span className={syntax.keyword}>await</span> <span className={syntax.call}>login</span>(<span className={syntax.name}>guest</span>);
            </Typed>
          </Line>
        </div>
      </div>

      <div aria-hidden className={cn('flex items-center gap-[2ch] bg-(--lir-bright) text-[0.92em] text-[#0a0a0a]', bar)}>
        <span>main</span>
        <span className="truncate">{t('Menunggu identitas Anda')}</span>
        <span className="ml-auto shrink-0">UTF-8</span>
        {!compact && <span className="shrink-0">TypeScript</span>}
      </div>
    </div>
  );
}

/** Warna sintaks bawaan editor ABAP di SAP GUI: kata kunci biru, teks hijau, komentar abu-abu miring. */
const ABAP_SYNTAX = {
  keyword: 'text-[#0000ff]',
  string: 'text-[#2f7a08]',
  comment: 'text-[#6b6b6b] italic',
};

/** Nama program pelanggan yang sah: diawali Z, tanpa tanda hubung, paling panjang 30 huruf. */
const program = (name: string) => `z_${host(name).replace(/-/g, '_')}`.slice(0, 30).replace(/_$/, '');

/** Tanda petik di dalam teks ABAP ditulis dua kali. */
const literal = (text: string) => text.replace(/'/g, "''");

/**
 * Jendela SAP GUI bertema SAP Signature: bilah judul biru, toolbar dengan kolom perintah, editor ABAP, dan bilah status.
 * Warna jendelanya tetap terang di kedua mode, seperti aslinya.
 */
function AbapEditor({ name, points, compact = false }: ScreenProps) {
  const start = compact ? 200 : 700;
  const report = program(name);
  let number = 0;
  const line = () => {
    const current = number++;

    return { number: current + 1, gutter: 'bg-[#f2ecd9] text-[#2c7070]', delay: start + current * LINE_PAUSE };
  };
  const syntax = ABAP_SYNTAX;
  const submit = 'SUBMIT z_login AND RETURN.';
  const icon = compact ? 'size-2' : 'size-3.5';
  const bar = compact ? 'gap-1 px-1.5 py-0.5' : 'gap-2 px-2.5 py-1.5';

  return (
    <div
      className={cn(
        'overflow-hidden rounded-md border border-[#1c397a] bg-[#eaf1f6] text-[#1a1a1a] shadow-2xl shadow-black/40',
        compact ? 'text-[0.55rem] leading-relaxed' : 'text-[0.8125rem] leading-relaxed',
      )}
      style={{ fontFamily: FONTS.system.family }}
    >
      <TerminalMotion />
      <div aria-hidden>
        <div className={cn('flex items-center bg-gradient-to-b from-[#4469be] to-[#1c397a] text-white', bar)}>
          <span className="truncate">{t('Editor ABAP: program {name}', { name: report.toUpperCase() })}</span>
          <XIcon className={cn('ml-auto shrink-0', icon)} />
        </div>
        <div className={cn('flex items-center border-b border-[#93b2d0] bg-gradient-to-b from-[#f4f8fb] to-[#c1d7ea] text-[#253d70]', bar)}>
          <span className="flex shrink-0 items-center justify-center rounded-full bg-[#3f9c35] p-[0.15em] text-white">
            <CheckIcon className={compact ? 'size-1.5' : 'size-3'} strokeWidth={3} />
          </span>
          <span className="w-[9em] rounded-[2px] border border-[#9fa2a2] bg-white px-[0.5em] text-[#1a1a1a]" style={{ fontFamily: FONTS.mono.family }}>
            /nSE38
          </span>
          <SaveIcon className={icon} />
          <ArrowLeftIcon className={cn('text-[#3f9c35]', icon)} />
          <SearchIcon className={icon} />
          <span className="ml-auto flex shrink-0 items-center gap-[0.4em] rounded-[2px] border border-[#8a8579] bg-gradient-to-b from-[#fff5c4] to-[#ffe88f] px-[0.7em] text-[#1a1a1a]">
            <PlayIcon className={cn('fill-current', compact ? 'size-1.5' : 'size-2.5')} />
            F8
          </span>
        </div>
      </div>

      <div
        className={cn('bg-white bg-[linear-gradient(to_right,#f2ecd9_5ch,transparent_5ch)]', compact ? 'py-1' : 'py-2')}
        style={{ fontFamily: FONTS.mono.family }}
      >
        <div aria-hidden>
          <Line {...line()}>
            <span className={syntax.keyword}>REPORT</span> <span className="break-all">{report}</span>.
          </Line>
          <Line {...line()} />
        </div>
        {points.length > 0 && (
          <>
            <div aria-hidden>
              <Line {...line()}>
                <span className={syntax.comment}>* {t('Keunggulan aplikasi')}</span>
              </Line>
              <Line {...line()}>
                <span className={syntax.keyword}>WRITE</span>:
              </Line>
            </div>
            <ul>
              {points.map((text, i) => (
                <li key={i}>
                  <Line {...line()}>
                    <span className="block pl-[4ch] -indent-[2ch]">
                      <span aria-hidden>/ </span>
                      <span className={syntax.string}>
                        <span aria-hidden>'</span>
                        {literal(text)}
                        <span aria-hidden>'</span>
                      </span>
                      <span aria-hidden>{i === points.length - 1 ? '.' : ','}</span>
                    </span>
                  </Line>
                </li>
              ))}
            </ul>
            <div aria-hidden>
              <Line {...line()} />
            </div>
          </>
        )}
        <div aria-hidden className="bg-[linear-gradient(to_right,transparent_5ch,#d9e5f2_5ch)]">
          <Line {...line()}>
            <Typed length={submit.length} delay={start + number * LINE_PAUSE + 200}>
              <span className={syntax.keyword}>SUBMIT</span> z_login <span className={syntax.keyword}>AND RETURN</span>.
            </Typed>
          </Line>
        </div>
      </div>

      <div aria-hidden className={cn('flex items-center border-t border-[#93b2d0] bg-gradient-to-b from-[#deebf4] to-[#c1d7ea]', bar)}>
        <span className="flex shrink-0 items-center justify-center rounded-[2px] bg-[#3f9c35] p-[0.1em] text-white">
          <CheckIcon className={compact ? 'size-1.5' : 'size-3'} strokeWidth={3} />
        </span>
        <span className="truncate">{t('Menunggu identitas Anda')}</span>
        <span className="ml-auto shrink-0 border-l border-[#93b2d0] pl-[0.8em]">SE38</span>
        <span className="shrink-0 border-l border-[#93b2d0] pl-[0.8em]">INS</span>
      </div>
    </div>
  );
}

/**
 * Bilah di atas bingkai form yang serasi dengan layar kerjanya: tab berkas untuk editor kode, bilah judul jendela untuk
 * editor ABAP. Terminal memakai CornerMarks.
 */
export function AuthFormBar({ background, title }: { background: string; title: string }) {
  if (background === 'code') {
    return (
      <div aria-hidden className="flex items-stretch border-b bg-muted text-xs text-muted-foreground" style={{ fontFamily: FONTS.mono.family }}>
        <span className="flex items-center gap-2 border-t-2 border-r border-t-primary bg-card px-4 py-2 text-foreground">
          <span className="font-bold text-primary">TSX</span>
          login.tsx
        </span>
      </div>
    );
  }

  if (background === 'abap') {
    return (
      <div
        aria-hidden
        className="flex items-center bg-[linear-gradient(to_bottom,color-mix(in_oklab,var(--primary)_86%,white),color-mix(in_oklab,var(--primary)_78%,black))] px-4 py-2 text-sm text-primary-foreground"
      >
        <span className="truncate">{title}</span>
      </div>
    );
  }

  return null;
}
