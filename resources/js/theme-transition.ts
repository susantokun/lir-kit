import { flushSync } from 'react-dom';
import { reducedMotion } from './motion';

type ViewTransitionDocument = Document & {
  startViewTransition?: (update: () => void) => { ready: Promise<void> };
};

/* Titik terakhir yang diklik atau disentuh di halaman, untuk perubahan yang lewat dialog konfirmasi dulu. */
let lastPointer: { x: number; y: number } | null = null;

if (typeof window !== 'undefined') {
  window.addEventListener('pointerdown', (event) => (lastPointer = { x: event.clientX, y: event.clientY }), { capture: true, passive: true });
}

/** Titik terakhir yang diklik, atau tengah layar. */
export function pointerOrigin(): { x: number; y: number } {
  return lastPointer ?? { x: window.innerWidth / 2, y: window.innerHeight / 2 };
}

/** Titik asal lingkaran: posisi klik, atau tengah tombol bila dipilih lewat papan ketik (posisi klik 0,0). */
export function originOf(event: { clientX: number; clientY: number; currentTarget: Element }): { x: number; y: number } {
  if (event.clientX !== 0 || event.clientY !== 0) {
    return { x: event.clientX, y: event.clientY };
  }

  const box = event.currentTarget.getBoundingClientRect();

  return { x: box.left + box.width / 2, y: box.top + box.height / 2 };
}

/**
 * Mengganti tema dengan lingkaran warna baru yang melebar dari titik asal sampai menutup layar (View Transitions API).
 * Bila gerakan dikurangi (perangkat atau pilihan di aplikasi), warna lama memudar singkat ke yang baru tanpa lingkaran.
 * Peramban tanpa dukungan langsung berganti.
 */
export function revealTheme(origin: { x: number; y: number }, update: () => void): void {
  const doc = document as ViewTransitionDocument;

  // Tab yang tidak terlihat melewatkan transisinya: terapkan langsung.
  if (!doc.startViewTransition || document.visibilityState !== 'visible') {
    update();

    return;
  }

  // Gambar lama tetap utuh di bawah; tanpa ini keduanya dicampur (plus-lighter) dan layar berkedip terang.
  if (!document.getElementById('lir-theme-transition')) {
    const style = document.createElement('style');
    style.id = 'lir-theme-transition';
    style.textContent =
      '::view-transition-old(root),::view-transition-new(root){animation:none;mix-blend-mode:normal}::view-transition-new(root){z-index:1}';
    document.head.appendChild(style);
  }

  const reduce = reducedMotion();
  const radius = Math.hypot(Math.max(origin.x, window.innerWidth - origin.x), Math.max(origin.y, window.innerHeight - origin.y));
  const transition = doc.startViewTransition(() => flushSync(update));

  transition.ready
    .then(() => {
      document.documentElement.animate(
        reduce
          ? { opacity: [0, 1] }
          : { clipPath: [`circle(0px at ${origin.x}px ${origin.y}px)`, `circle(${radius}px at ${origin.x}px ${origin.y}px)`] },
        {
          duration: reduce ? 280 : 650,
          easing: reduce ? 'ease-out' : 'cubic-bezier(0.65, 0, 0.35, 1)',
          pseudoElement: '::view-transition-new(root)',
        },
      );
    })
    .catch(() => undefined);
}
