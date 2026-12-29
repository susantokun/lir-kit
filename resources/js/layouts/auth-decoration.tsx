import { BINARY_TILE, motif } from '../design';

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
@keyframes lir-auth-fall {
  to { transform: translate3d(0, var(--lir-auth-cell), 0); }
}
@keyframes lir-auth-spin {
  to { transform: rotate(1turn); }
}
.lir-auth-a { animation: lir-auth-drift-a 18s ease-in-out infinite; }
.lir-auth-b { animation: lir-auth-drift-b 24s ease-in-out infinite; }
.lir-auth-c { animation: lir-auth-drift-c 28s ease-in-out infinite; }
.lir-auth-pan { animation: lir-auth-pan 6s linear infinite; }
.lir-auth-fall { animation: lir-auth-fall 8s linear infinite; }
.lir-auth-spin { animation: lir-auth-spin 48s linear infinite; }
html[data-lir-motion=reduce] :is(.lir-auth-a, .lir-auth-b, .lir-auth-c, .lir-auth-pan, .lir-auth-fall, .lir-auth-spin) { animation: none; }
@media (prefers-reduced-motion: reduce) {
  .lir-auth-a, .lir-auth-b, .lir-auth-c, .lir-auth-pan, .lir-auth-fall, .lir-auth-spin { animation: none; }
}
`;

/** Pola yang bergeser tepat satu sel per putaran, jadi tampak mengalir tanpa lompatan. */
function Pattern({ image, cell, seconds }: { image: string; cell: number; seconds: number }) {
  return (
    <div
      className={`lir-auth-pan ${BASE}`}
      style={{
        inset: -cell,
        backgroundImage: image,
        backgroundSize: `${cell}px ${cell}px`,
        animationDuration: `${seconds}s`,
        ['--lir-auth-cell' as string]: `${cell}px`,
      }}
    />
  );
}

/** Satu lapis hujan kode biner yang jatuh tepat satu petak per putaran. Warnanya warna teks, lewat mask. */
function Rain({ scale, seconds, offset, className }: { scale: number; seconds: number; offset: number; className: string }) {
  const width = BINARY_TILE.width * scale;
  const height = BINARY_TILE.height * scale;

  return (
    <div
      className={`lir-auth-fall ${BASE} inset-x-0 bottom-0 bg-current ${className}`}
      style={{
        top: -height,
        maskImage: motif('binary', '#000000', 1),
        maskSize: `${width}px ${height}px`,
        maskPosition: `${offset}px 0`,
        animationDuration: `${seconds}s`,
        ['--lir-auth-cell' as string]: `${height}px`,
      }}
    />
  );
}

/**
 * Latar halaman masuk: titik dengan cahaya lembut (bawaan), grid, cahaya besar ("aurora"), hujan kode ("binary"), atau tanpa latar. Polanya
 * mengalir pelan dan cahayanya melayang; semua diam bagi yang memilih gerakan dikurangi.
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
        <div aria-hidden className={`lir-auth-a ${BASE} -top-32 -right-24 size-[30rem] rounded-full blur-3xl ${glow}`} />
        <div aria-hidden className={`${BASE} inset-0 overflow-hidden ${ink}`}>
          <Rain scale={1} seconds={9} offset={0} className="opacity-15" />
          <Rain scale={1.5} seconds={7} offset={37} className="opacity-25" />
        </div>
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
