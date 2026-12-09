import { PipetteIcon } from 'lucide-react';
import { useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover';
import { t } from './adapters';
import { HEX_COLOR } from './theme-color';

type Hsv = { h: number; s: number; v: number };

const clamp = (value: number, max: number) => Math.min(max, Math.max(0, value));

function toHex({ h, s, v }: Hsv): string {
  const channel = (n: number) => {
    const k = (n + h / 60) % 6;

    return Math.round(255 * v * (1 - s * Math.max(0, Math.min(k, 4 - k, 1))))
      .toString(16)
      .padStart(2, '0');
  };

  return `#${channel(5)}${channel(3)}${channel(1)}`;
}

function toHsv(hex: string): Hsv {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
  const max = Math.max(r, g, b);
  const delta = max - Math.min(r, g, b);
  let h = 0;

  if (delta) {
    h = max === r ? (g - b) / delta : max === g ? (b - r) / delta + 2 : (r - g) / delta + 4;
  }

  return { h: (h * 60 + 360) % 360, s: max ? delta / max : 0, v: max };
}

/** Posisi penunjuk pada elemen, 0 sampai 1 di tiap arah; null kecuali tombolnya ditekan. */
function position(event: PointerEvent<HTMLElement>) {
  if (event.type === 'pointerdown') {
    event.currentTarget.setPointerCapture(event.pointerId);
  } else if (!event.currentTarget.hasPointerCapture(event.pointerId)) {
    return null;
  }

  const box = event.currentTarget.getBoundingClientRect();

  return { x: clamp((event.clientX - box.left) / box.width, 1), y: clamp((event.clientY - box.top) / box.height, 1) };
}

const ARROWS: Record<string, [number, number]> = {
  ArrowLeft: [-1, 0],
  ArrowRight: [1, 0],
  ArrowUp: [0, 1],
  ArrowDown: [0, -1],
};

const THUMB =
  'pointer-events-none absolute size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow ring-1 ring-black/30';

/**
 * Kotak yang membuka pemilih warna: bidang untuk kepekatan dan terang, dan strip untuk hue. Keduanya juga bisa
 * digeser dengan tombol panah. `value` berupa "#rrggbb" atau kosong; `onChange` selalu memberi "#rrggbb".
 */
export function ColorPicker({ value, onChange }: { value: string; onChange: (hex: string) => void }) {
  const [hsv, setHsv] = useState<Hsv>(() => toHsv('#1d4ed8'));
  const chosen = HEX_COLOR.test(value) ? value.toLowerCase() : null;
  // Hue disimpan di sini: hitam dan abu-abu tidak punya hue yang bisa dibaca dari kodenya.
  const current = chosen && chosen !== toHex(hsv) ? toHsv(chosen) : hsv;

  const pick = (next: Partial<Hsv>) => {
    const color = { ...current, ...next };
    setHsv(color);
    onChange(toHex(color));
  };

  const onArea = (event: PointerEvent<HTMLElement>) => {
    const at = position(event);

    if (at) pick({ s: at.x, v: 1 - at.y });
  };

  const onHue = (event: PointerEvent<HTMLElement>) => {
    const at = position(event);

    if (at) pick({ h: at.x * 359 });
  };

  const onKeys = (event: KeyboardEvent, move: (x: number, y: number) => Partial<Hsv>) => {
    const arrow = ARROWS[event.key];

    if (arrow) {
      event.preventDefault();
      pick(move(...arrow));
    }
  };

  return (
    <Popover>
      <PopoverTrigger
        render={
          <button
            type="button"
            aria-label={t('Pilih warna')}
            title={t('Pilih warna')}
            className="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-md border outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
            style={{ backgroundColor: chosen ?? undefined }}
          />
        }
      >
        {!chosen && <PipetteIcon className="size-4 text-muted-foreground" />}
      </PopoverTrigger>
      <PopoverContent align="start" className="w-64 gap-3 p-3">
        <div
          role="slider"
          tabIndex={0}
          aria-label={t('Kepekatan dan kecerahan')}
          aria-valuenow={Math.round(current.s * 100)}
          aria-valuetext={chosen ?? ''}
          className="relative h-36 cursor-crosshair touch-none rounded-md outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
          style={{
            background: `linear-gradient(to top, #000, transparent), linear-gradient(to right, #fff, hsl(${current.h} 100% 50%))`,
          }}
          onPointerDown={onArea}
          onPointerMove={onArea}
          onKeyDown={(e) => onKeys(e, (x, y) => ({ s: clamp(current.s + x * 0.02, 1), v: clamp(current.v + y * 0.02, 1) }))}
        >
          <span
            className={THUMB}
            style={{ left: `${current.s * 100}%`, top: `${(1 - current.v) * 100}%`, backgroundColor: toHex(current) }}
          />
        </div>
        <div
          role="slider"
          tabIndex={0}
          aria-label={t('Rona warna')}
          aria-valuemin={0}
          aria-valuemax={359}
          aria-valuenow={Math.round(current.h)}
          className="relative h-3 cursor-pointer touch-none rounded-full outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
          style={{ background: 'linear-gradient(to right, #f00, #ff0, #0f0, #0ff, #00f, #f0f, #f00)' }}
          onPointerDown={onHue}
          onPointerMove={onHue}
          onKeyDown={(e) => onKeys(e, (x, y) => ({ h: clamp(current.h + (x + y) * 3, 359) }))}
        >
          <span
            className={`${THUMB} top-1/2`}
            style={{ left: `${(current.h / 359) * 100}%`, backgroundColor: `hsl(${current.h} 100% 50%)` }}
          />
        </div>
      </PopoverContent>
    </Popover>
  );
}
