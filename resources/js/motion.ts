import { useCallback, useEffect, useState } from 'react';
import { rememberPreference } from './preferences';

const KEY = 'lir-reduce-motion';

/** Memberi tahu semua kontrol di halaman bahwa pilihan animasi berubah. */
const CHANGED = 'lir-kit:motion';

/** Gerakan penuh: berlaku bila perangkat tidak meminta gerakan dikurangi dan orangnya tidak memilih "Kurangi animasi". */
const FULL = 'html:not([data-lir-motion=reduce])';

/** Gerakan dikurangi: pilihan "Kurangi animasi", atau pengaturan perangkat (lihat media query di bawah). */
const REDUCED = 'html[data-lir-motion=reduce]';

/**
 * Aturan saat gerakan dikurangi: tanpa geser, membesar, berputar, atau menggambar, tetapi tetap memudar lembut dan
 * singkat, jadi perpindahan halaman dan dialog tidak terasa kaku.
 */
function reducedRules(root: string): string {
  return `${root} [data-lir-stagger]>*,${root} [data-lir-draw]{animation:lir-fade .3s ease-out backwards}
${root} *,${root} *::before,${root} *::after{--tw-enter-translate-x:0!important;--tw-enter-translate-y:0!important;--tw-enter-scale:1!important;--tw-enter-rotate:0!important;--tw-enter-blur:0!important;--tw-exit-translate-x:0!important;--tw-exit-translate-y:0!important;--tw-exit-scale:1!important;--tw-exit-rotate:0!important;--tw-exit-blur:0!important;scroll-behavior:auto!important}
${root} [data-lir-lift],${root} [data-lir-lift] *{translate:none!important;scale:none!important;rotate:none!important}
${root} [data-lir-shine]{display:none}`;
}

/**
 * Animasi kit untuk seluruh aplikasi. Gerakan penuh:
 * - isi halaman (`[data-lir-stagger]`) naik sedikit berurutan per blok;
 * - kartu mendapat bayangan tipis berwarna saat disorot (lewat `--tw-shadow` di layer components, jadi garis tepi, bayangan gaya kartu,
 *   dan kelas Tailwind kartu itu sendiri tetap berlaku);
 * - garis grafik (`[data-lir-draw]`, dengan pathLength="1") tergambar saat pertama tampil.
 * Gerakan dikurangi (pilihan "Kurangi animasi" atau perangkat) tidak mematikan semuanya: geser, membesar, dan berputar
 * dihapus (`[data-lir-lift]` untuk efek angkat saat disorot, `[data-lir-shine]` untuk kilau), sisanya memudar singkat.
 */
const MOTION_CSS = `@keyframes lir-rise{from{opacity:0;translate:0 8px}}
@keyframes lir-fade{from{opacity:0}}
@keyframes lir-draw{from{stroke-dashoffset:1}}
@layer components{[data-slot=card]{transition:box-shadow .3s ease,border-color .3s ease,translate .3s ease}[data-slot=card]:hover{--tw-shadow:0 6px 18px -12px color-mix(in oklab,var(--primary) 40%,transparent)}}
@media (prefers-reduced-motion:no-preference){
${FULL} [data-lir-stagger]>*{animation:lir-rise .45s cubic-bezier(.2,.75,.25,1) backwards}
${[2, 3, 4, 5, 6, 7, 8].map((n) => `${FULL} [data-lir-stagger]>:nth-child(${n}){animation-delay:${(n - 1) * 45}ms}`).join('\n')}
${FULL} [data-lir-stagger]>:nth-child(n+9){animation-delay:360ms}
${FULL} [data-lir-draw]{stroke-dasharray:1;animation:lir-draw 1.2s cubic-bezier(.45,0,.2,1) backwards}
}
${reducedRules(REDUCED)}
@media (prefers-reduced-motion:reduce){
${reducedRules('html')}
}`;

/** Gaya animasi kit, dipasang sekali per halaman. */
export function installMotion(): void {
  if (typeof document === 'undefined' || document.getElementById('lir-motion')) {
    return;
  }

  const style = document.createElement('style');
  style.id = 'lir-motion';
  style.textContent = MOTION_CSS;
  document.head.appendChild(style);
}

/** Apakah gerakan harus dikurangi (tetap boleh memudar): diminta perangkat (prefers-reduced-motion) atau dipilih orangnya di aplikasi. */
export function reducedMotion(): boolean {
  if (typeof window === 'undefined') {
    return false;
  }

  return document.documentElement.dataset.lirMotion === 'reduce' || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/** Pilihan "Kurangi animasi" yang tersimpan di browser ini. */
export function storedReducedMotion(): boolean {
  try {
    return localStorage.getItem(KEY) === '1';
  } catch {
    return false;
  }
}

/** Menerapkan pilihan ke <html> tanpa menyimpannya. */
export function applyReducedMotion(reduce: boolean): void {
  if (reduce) {
    document.documentElement.dataset.lirMotion = 'reduce';
  } else {
    delete document.documentElement.dataset.lirMotion;
  }
}

/** Menyimpan pilihan di browser ini, menerapkannya, dan memberi tahu semua kontrol. */
export function pickReducedMotion(reduce: boolean): void {
  try {
    if (reduce) {
      localStorage.setItem(KEY, '1');
    } else {
      localStorage.removeItem(KEY);
    }
  } catch {
    // Storage diblokir: berlaku untuk halaman ini saja.
  }

  applyReducedMotion(reduce);
  window.dispatchEvent(new CustomEvent<boolean>(CHANGED, { detail: reduce }));
}

/** Pilihan "Kurangi animasi": disimpan di browser ini dan di akun, lalu diterapkan ke <html>. */
export function useReducedMotion() {
  const [reduce, setReduce] = useState(false);

  // Dibaca setelah mount agar hydration sama dengan render server.
  useEffect(() => setReduce(storedReducedMotion()), []);

  useEffect(() => {
    const follow = (event: Event) => setReduce((event as CustomEvent<boolean>).detail);
    window.addEventListener(CHANGED, follow);

    return () => window.removeEventListener(CHANGED, follow);
  }, []);

  const update = useCallback((next: boolean) => {
    pickReducedMotion(next);
    rememberPreference({ reduce_motion: next });
  }, []);

  return { reduce, update };
}
