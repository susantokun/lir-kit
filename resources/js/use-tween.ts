import { useEffect, useRef, useState } from 'react';
import { reducedMotion as reduced } from './motion';

/**
 * Nilai yang bergerak halus ke targetnya (ease-out) setiap targetnya berganti, mis. saat rentang tanggal dasbor diubah:
 * batang tumbuh dan angka menghitung dari yang tampil sekarang, bukan dari nol. Saat gerakan dikurangi (perangkat atau
 * pilihan "Kurangi animasi", lihat motion.ts) mulai dari nilai akhir dan perubahan berikutnya hanya bergerak singkat.
 */
export function useTween(target: number[], duration = 700, initial: 'zero' | 'target' = 'zero'): number[] {
  const [shown, setShown] = useState<number[]>(() => (reduced() || initial === 'target' ? target : target.map(() => 0)));
  const current = useRef<number[]>(shown);
  const signature = target.join(',');

  useEffect(() => {
    const length = reduced() ? Math.min(duration, 250) : duration;
    const begin = target.map((_, i) => current.current[i] ?? 0);
    const start = performance.now();
    let frame = 0;
    const step = (now: number) => {
      const progress = Math.min(1, (now - start) / length);
      const eased = 1 - (1 - progress) ** 3;
      const next = target.map((value, i) => begin[i] + (value - begin[i]) * eased);
      current.current = next;
      setShown(next);

      if (progress < 1) {
        frame = requestAnimationFrame(step);
      }
    };
    frame = requestAnimationFrame(step);

    return () => cancelAnimationFrame(frame);
    // Hanya isi targetnya yang menentukan; larik baru dengan isi sama tidak mengulang gerakan.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [signature, duration]);

  return shown.length === target.length ? shown : target.map((value, i) => shown[i] ?? value);
}
