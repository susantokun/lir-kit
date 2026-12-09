import { useId, useState } from 'react';
import { t } from '../adapters';
import { pageLocale } from '../time-ago';

export type HourPoint = { hour: string; done: number; failed: number };

const WIDTH = 720;
const HEIGHT = 190;
const PAD = 8;

/** Garis halus lewat semua titik (Catmull-Rom ke kurva Bezier). */
function smooth(points: [number, number][]): string {
  return points.reduce((path, [x, y], i) => {
    if (i === 0) {
      return `M${x},${y}`;
    }

    const [x0, y0] = points[i - 2] ?? points[i - 1];
    const [x1, y1] = points[i - 1];
    const [x3, y3] = points[i + 1] ?? [x, y];

    return `${path} C${x1 + (x - x0) / 6},${y1 + (y - y0) / 6} ${x - (x3 - x1) / 6},${y - (y3 - y1) / 6} ${x},${y}`;
  }, '');
}

/**
 * Aktivitas job 24 jam terakhir: area job selesai dan batang job gagal per jam. Arahkan kursor ke satu jam untuk
 * melihat angkanya.
 */
export function ActivityChart({ points }: { points: HourPoint[] }) {
  const id = useId();
  const [active, setActive] = useState<number | null>(null);
  const top = Math.max(4, ...points.map((p) => Math.max(p.done, p.failed)));
  const step = points.length > 1 ? (WIDTH - PAD * 2) / (points.length - 1) : 0;
  const x = (i: number) => PAD + i * step;
  const y = (value: number) => HEIGHT - PAD - (value / top) * (HEIGHT - PAD * 2);
  const line = smooth(points.map((p, i) => [x(i), y(p.done)]));
  const area = `${line} L${x(points.length - 1)},${HEIGHT - PAD} L${x(0)},${HEIGHT - PAD} Z`;
  const hourLabel = (value: string) => new Date(value).toLocaleTimeString(pageLocale(), { hour: '2-digit', minute: '2-digit' });
  const shown = active === null ? null : points[active];
  const last = points.length - 1;

  return (
    <div className="flex flex-col gap-2">
      <div className="relative h-48" onMouseLeave={() => setActive(null)}>
        <svg viewBox={`0 0 ${WIDTH} ${HEIGHT}`} preserveAspectRatio="none" className="absolute inset-0 size-full overflow-visible" role="img" aria-label={t('Aktivitas job 24 jam terakhir')}>
          <defs>
            <linearGradient id={`${id}-done`} x1="0" x2="0" y1="0" y2="1" className="text-emerald-500">
              <stop offset="0%" stopColor="currentColor" stopOpacity={0.35} />
              <stop offset="100%" stopColor="currentColor" stopOpacity={0} />
            </linearGradient>
          </defs>
          {[0.25, 0.5, 0.75, 1].map((p) => (
            <line key={p} x1={0} x2={WIDTH} y1={y(top * p)} y2={y(top * p)} stroke="currentColor" strokeOpacity={0.08} strokeDasharray="3 5" vectorEffect="non-scaling-stroke" />
          ))}
          {points.map((p, i) =>
            p.failed > 0 ? (
              <rect key={p.hour} x={x(i) - 5} y={y(p.failed)} width={10} height={HEIGHT - PAD - y(p.failed)} rx={3} className="fill-destructive/70" />
            ) : null,
          )}
          <path d={area} fill={`url(#${id}-done)`} className="motion-safe:animate-in motion-safe:fade-in motion-safe:duration-700" />
          <path d={line} fill="none" stroke="currentColor" strokeWidth={2.5} strokeLinecap="round" vectorEffect="non-scaling-stroke" className="text-emerald-500" />
          {shown !== null && active !== null && (
            <line x1={x(active)} x2={x(active)} y1={PAD} y2={HEIGHT - PAD} stroke="currentColor" strokeOpacity={0.25} vectorEffect="non-scaling-stroke" />
          )}
        </svg>
        {/* Titik "sekarang" yang berdenyut di ujung garis. */}
        {points.length > 0 && (
          <span className="pointer-events-none absolute size-3 -translate-x-1/2 -translate-y-1/2" style={{ left: `${(x(last) / WIDTH) * 100}%`, top: `${(y(points[last].done) / HEIGHT) * 100}%` }}>
            <span className="absolute inset-0 rounded-full bg-emerald-500/60 motion-safe:animate-ping" />
            <span className="absolute inset-0.5 rounded-full bg-emerald-500 ring-2 ring-background" />
          </span>
        )}
        {active !== null && shown && (
          <span className="pointer-events-none absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-emerald-500 ring-2 ring-background" style={{ left: `${(x(active) / WIDTH) * 100}%`, top: `${(y(shown.done) / HEIGHT) * 100}%` }} />
        )}
        {/* Kolom tak terlihat per jam untuk kursor. */}
        <div className="absolute inset-0 grid" style={{ gridTemplateColumns: `repeat(${points.length}, minmax(0, 1fr))` }}>
          {points.map((p, i) => (
            <div key={p.hour} onMouseEnter={() => setActive(i)} />
          ))}
        </div>
        {active !== null && shown && (
          <div
            className="pointer-events-none absolute top-0 z-10 min-w-36 -translate-x-1/2 rounded-lg border bg-popover/95 px-3 py-2 text-xs shadow-lg backdrop-blur"
            style={{ left: `clamp(4.5rem, ${(x(active) / WIDTH) * 100}%, calc(100% - 4.5rem))` }}
          >
            <p className="mb-1 font-medium">{hourLabel(shown.hour)}</p>
            <p className="flex items-center justify-between gap-3">
              <span className="flex items-center gap-1.5 text-muted-foreground"><span className="size-2 rounded-full bg-emerald-500" />{t('Selesai')}</span>
              <span className="font-semibold tabular-nums">{shown.done.toLocaleString(pageLocale())}</span>
            </p>
            <p className="flex items-center justify-between gap-3">
              <span className="flex items-center gap-1.5 text-muted-foreground"><span className="size-2 rounded-full bg-destructive" />{t('Gagal')}</span>
              <span className="font-semibold tabular-nums">{shown.failed.toLocaleString(pageLocale())}</span>
            </p>
          </div>
        )}
      </div>
      <div className="grid text-[10px] text-muted-foreground" style={{ gridTemplateColumns: `repeat(${points.length}, minmax(0, 1fr))` }}>
        {points.map((p, i) => (
          <span key={p.hour} className="text-center">
            {i % 4 === 0 || i === last ? hourLabel(p.hour) : ''}
          </span>
        ))}
      </div>
    </div>
  );
}
