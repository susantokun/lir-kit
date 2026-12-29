import type { CSSProperties } from 'react';
import { CODE_TILE, motif } from '../design';
import { CodeRain, Scanlines } from './auth-terminal';

const BASE = 'pointer-events-none absolute';

/**
 * Gerakan latar ikut dalam komponen (bukan CSS starter), jadi update kit langsung membawanya. React memasang gaya ini
 * sekali di <head> walau komponennya tampil berkali-kali. Hanya transform dan opacity yang bergerak, jadi ringan.
 */
const MOTION = `
@keyframes lir-auth-drift-a {
  0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
  33% { transform: translate3d(-28%, 18%, 0) scale(1.15); }
  66% { transform: translate3d(12%, 34%, 0) scale(0.92); }
}
@keyframes lir-auth-drift-b {
  0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
  50% { transform: translate3d(38%, -26%, 0) scale(1.2); }
}
@keyframes lir-auth-drift-c {
  0%, 100% { transform: translate3d(0, 0, 0) scale(0.9); opacity: 0.55; }
  25% { transform: translate3d(45%, -30%, 0) scale(1.1); opacity: 1; }
  50% { transform: translate3d(80%, 20%, 0) scale(1); opacity: 0.75; }
  75% { transform: translate3d(15%, 45%, 0) scale(1.15); opacity: 1; }
}
@keyframes lir-auth-pan {
  to { transform: translate3d(var(--lir-auth-cell), var(--lir-auth-cell), 0); }
}
@keyframes lir-auth-spin {
  to { transform: rotate(1turn); }
}
.lir-auth-a { animation: lir-auth-drift-a 18s ease-in-out infinite; }
.lir-auth-b { animation: lir-auth-drift-b 24s ease-in-out infinite; }
.lir-auth-c { animation: lir-auth-drift-c 28s ease-in-out infinite; }
.lir-auth-pan { animation: lir-auth-pan 6s linear infinite; }
.lir-auth-spin { animation: lir-auth-spin 48s linear infinite; }
html[data-lir-motion=reduce] :is(.lir-auth-a, .lir-auth-b, .lir-auth-c, .lir-auth-pan, .lir-auth-spin) { animation: none; }
@media (prefers-reduced-motion: reduce) {
  .lir-auth-a, .lir-auth-b, .lir-auth-c, .lir-auth-pan, .lir-auth-spin { animation: none; }
}
`;

/** Pola yang bergeser tepat satu sel per putaran, jadi tampak mengalir tanpa lompatan. */
function Pattern({ image, cell, seconds, mask = false }: { image: string; cell: number; seconds: number; mask?: boolean }) {
  const size = `${cell}px ${cell}px`;
  // Gambar SVG tidak mengenal currentColor, jadi dipakai sebagai mask di atas warna teks.
  const fill: CSSProperties = mask
    ? { backgroundColor: 'currentColor', maskImage: image, maskSize: size }
    : { backgroundImage: image, backgroundSize: size };

  return (
    <div
      className={`lir-auth-pan ${BASE}`}
      style={{
        inset: -cell,
        ...fill,
        animationDuration: `${seconds}s`,
        ['--lir-auth-cell' as string]: `${cell}px`,
      }}
    />
  );
}

/**
 * Latar halaman masuk: titik dengan cahaya lembut (bawaan), grid, cahaya besar ("aurora"), hujan kode ("binary"),
 * simbol kode ("code"), bidang biru bergradasi ("abap"), atau tanpa latar. Polanya mengalir pelan dan cahayanya
 * melayang; semua diam bagi yang memilih gerakan dikurangi.
 * Di panel bermerek digambar dengan warna teks panel; `onPage` untuk halaman polos di balik form tengah, digambar
 * dengan warna utama.
 */
export function AuthDecoration({
  variant,
  onPage = false,
}: {
  variant: string;
  onPage?: boolean;
}) {
  if (variant === 'plain') {
    return null;
  }

  const ink = onPage ? 'text-primary' : '';
  const glow = onPage ? 'bg-primary/20' : 'bg-white/15';
  const strong = onPage ? 'bg-primary/30' : 'bg-white/30';
  const shade = onPage ? 'bg-primary/15' : 'bg-black/20';
  const motion = (
    <style href="lir-kit-auth-motion" precedence="default">
      {MOTION}
    </style>
  );

  if (variant === 'grid') {
    return (
      <>
        {motion}
        <div aria-hidden className={`lir-auth-a ${BASE} -top-32 -right-24 size-[30rem] rounded-full blur-3xl ${glow}`} />
        <div aria-hidden className={`lir-auth-b ${BASE} -bottom-40 -left-24 size-[28rem] rounded-full blur-3xl ${shade}`} />
        <div
          aria-hidden
          className={`${BASE} inset-0 overflow-hidden [mask-image:radial-gradient(ellipse_at_center,black_30%,transparent_80%)] opacity-15 ${ink}`}
        >
          <Pattern
            cell={44}
            image="linear-gradient(currentColor 1px, transparent 1px), linear-gradient(90deg, currentColor 1px, transparent 1px)"
            seconds={9}
          />
        </div>
      </>
    );
  }

  if (variant === 'binary') {
    return (
      <>
        {motion}
        <div aria-hidden className={`${BASE} inset-0 overflow-hidden ${ink}`}>
          <div className={`lir-auth-a ${BASE} -top-32 -right-24 size-[30rem] rounded-full bg-current opacity-15 blur-3xl`} />
          <div className={`lir-auth-b ${BASE} -bottom-48 -left-32 size-[28rem] rounded-full bg-current opacity-10 blur-3xl`} />
          <CodeRain className={onPage ? 'opacity-60' : 'opacity-80'} />
          {/* Panel gelap: teks di kiri tetap terbaca di atas hujan, lalu garis pindai layar tabung. */}
          {!onPage && <div className={`${BASE} inset-0 bg-gradient-to-r from-primary via-primary/70 to-transparent`} />}
          {!onPage && <Scanlines />}
        </div>
      </>
    );
  }

  if (variant === 'code') {
    return (
      <>
        {motion}
        <div aria-hidden className={`${BASE} inset-0 overflow-hidden ${onPage ? ink : 'text-(--lir-bright)'}`}>
          <div className={`lir-auth-a ${BASE} -top-32 -right-24 size-[32rem] rounded-full bg-current opacity-20 blur-3xl`} />
          <div className={`lir-auth-b ${BASE} -bottom-48 -left-32 size-[30rem] rounded-full bg-[#c586c0] opacity-15 blur-3xl`} />
          <div className={`${BASE} inset-0 ${onPage ? 'opacity-15' : 'opacity-[0.13]'}`}>
            <Pattern cell={CODE_TILE} image={motif('code', '#000000', 1)} seconds={26} mask />
          </div>
        </div>
      </>
    );
  }

  if (variant === 'abap') {
    return (
      <>
        {motion}
        <div
          aria-hidden
          className={`${BASE} inset-0 ${
            onPage
              ? 'bg-[linear-gradient(to_bottom,color-mix(in_oklab,var(--primary)_22%,transparent),transparent_60%)]'
              : 'bg-[linear-gradient(to_bottom,color-mix(in_oklab,var(--primary)_84%,white),var(--primary)_40%,color-mix(in_oklab,var(--primary)_62%,black))]'
          }`}
        />
        <div aria-hidden className={`${BASE} inset-0 overflow-hidden`}>
          <div className={`lir-auth-a ${BASE} -top-32 -right-24 size-[32rem] rounded-full blur-3xl ${onPage ? glow : 'bg-[#9cc8ee]/35'}`} />
          <div className={`lir-auth-b ${BASE} -bottom-48 -left-32 size-[30rem] rounded-full blur-3xl ${onPage ? 'bg-[#f0ab00]/20' : 'bg-[#9cc8ee]/20'}`} />
        </div>
        {!onPage && <div aria-hidden className={`${BASE} inset-x-0 top-0 h-1 bg-[#f0ab00]`} />}
      </>
    );
  }

  if (variant === 'aurora') {
    return (
      <>
        {motion}
        <div aria-hidden className={`${BASE} inset-0 flex items-center justify-center overflow-hidden ${ink}`}>
          <div className="lir-auth-spin size-[48rem] shrink-0 rounded-full bg-[conic-gradient(from_0deg,currentColor,transparent_28%,currentColor_52%,transparent_78%,currentColor)] opacity-15 blur-3xl" />
        </div>
        <div aria-hidden className={`lir-auth-a ${BASE} -top-40 -right-24 size-[34rem] rounded-full blur-3xl ${strong}`} />
        <div aria-hidden className={`lir-auth-b ${BASE} -bottom-40 -left-32 size-[36rem] rounded-full blur-3xl ${shade}`} />
        <div aria-hidden className={`lir-auth-c ${BASE} top-1/3 left-1/4 size-72 rounded-full blur-3xl ${glow}`} />
      </>
    );
  }

  return (
    <>
      {motion}
      <div aria-hidden className={`${BASE} inset-0 overflow-hidden opacity-15 ${ink}`}>
        <Pattern cell={22} image="radial-gradient(currentColor 1px, transparent 1px)" seconds={5} />
      </div>
      <div aria-hidden className={`lir-auth-a ${BASE} -top-24 -right-16 size-96 rounded-full blur-3xl ${glow}`} />
      <div aria-hidden className={`lir-auth-b ${BASE} -bottom-32 -left-20 size-[28rem] rounded-full blur-3xl ${shade}`} />
      <div aria-hidden className={`lir-auth-c ${BASE} top-1/4 left-1/3 size-64 rounded-full blur-3xl ${glow}`} />
    </>
  );
}
