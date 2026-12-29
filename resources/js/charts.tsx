import { Fragment, useEffect, useId, useLayoutEffect, useRef, useState, type PointerEvent, type ReactNode } from 'react';
import { useTween } from './use-tween';

/**
 * Grafik dengan SVG biasa dan warna tema, jadi dasbor tidak butuh pustaka grafik.
 */

/** Warna grafik tema (--chart-1 ... --chart-5); ubah di app.css dan semua grafik mengikuti. */
export const CHART_COLORS = ['var(--chart-1)', 'var(--chart-2)', 'var(--chart-3)', 'var(--chart-4)', 'var(--chart-5)'];

export type Series = { name: string; color: string };

export function Legend({ items }: { items: { label: string; color: string; value?: ReactNode }[] }) {
  return (
    <ul className="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
      {items.map((item) => (
        <li key={item.label} className="flex items-center gap-2">
          <span className="size-2.5 rounded-full" style={{ background: item.color }} />
          <span className="text-muted-foreground">{item.label}</span>
          {item.value !== undefined && <span className="font-medium tabular-nums">{item.value}</span>}
        </li>
      ))}
    </ul>
  );
}

/**
 * Indeks titik di bawah kursor (juga sentuhan). `edges` = titik di tepi kiri dan kanan (grafik garis); selain itu titik di
 * tengah tiap kolom (grafik batang). Null saat kursor keluar.
 */
function useHover(count: number, edges: boolean) {
  const [active, setActive] = useState<number | null>(null);

  const move = (event: PointerEvent<HTMLDivElement>) => {
    const box = event.currentTarget.getBoundingClientRect();
    const ratio = Math.min(Math.max((event.clientX - box.left) / box.width, 0), 0.9999);
    setActive(edges ? Math.round(ratio * Math.max(count - 1, 0)) : Math.floor(ratio * count));
  };

  return { active, handlers: { onPointerMove: move, onPointerDown: move, onPointerLeave: () => setActive(null) } };
}

/**
 * Kotak keterangan di atas grafik: label titik dan nilai tiap seri. Lebarnya selebar isinya (teks tidak pernah
 * terlipat), dan geserannya ikut posisi titik: rata kiri di tepi kiri, rata kanan di tepi kanan, jadi tidak keluar grafik.
 */
function ChartTooltip({ left, label, rows }: { left: number; label: string; rows: { name: string; color: string; value: string }[] }) {
  const position = Math.min(100, Math.max(0, left));

  return (
    <div
      className="pointer-events-none absolute top-0 z-10 w-max min-w-36 rounded-lg border bg-popover/95 px-3 py-2 text-xs whitespace-nowrap shadow-lg backdrop-blur"
      style={{ left: `${position}%`, transform: `translateX(-${position}%)` }}
    >
      <p className="mb-1.5 font-medium">{label}</p>
      <div className="grid grid-cols-[auto_auto] items-center gap-x-4 gap-y-1">
        {rows.map((row) => (
          <Fragment key={row.name}>
            <span className="flex items-center gap-1.5 text-muted-foreground">
              <span className="size-2 shrink-0 rounded-full" style={{ background: row.color }} />
              {row.name}
            </span>
            <span className="text-right font-semibold tabular-nums">{row.value}</span>
          </Fragment>
        ))}
      </div>
    </div>
  );
}

/** Jarak minimal antarlabel sumbu (px). */
const LABEL_GAP = 6;

/**
 * Label di bawah grafik, tepat di bawah datanya. Bila tidak muat, hanya setiap label ke-n yang tampil: jaraknya dihitung
 * dari lebar grafik dan label terlebar, dan dihitung ulang saat ukurannya berubah atau hurufnya selesai dimuat.
 * `edges` sama dengan di useHover: titik pertama dan terakhir di tepi, dan labelnya rata ke tepi agar tidak keluar grafik.
 */
function AxisLabels({ labels, edges = false }: { labels: string[]; edges?: boolean }) {
  const axis = useRef<HTMLDivElement>(null);
  const widest = useRef<HTMLSpanElement>(null);
  const [step, setStep] = useState(1);
  const count = labels.length;
  const atEdges = edges && count > 1;
  // Label tepi rata ke dalam, jadi memakan satu setengah lebar label sampai label berikutnya.
  const share = atEdges ? 2 / 3 : 1;

  useLayoutEffect(() => {
    if (!axis.current || !widest.current) {
      return;
    }

    const box = axis.current;
    const label = widest.current;
    const measure = () => {
      const column = box.clientWidth / (atEdges ? count - 1 : count);

      if (column > 0) {
        setStep(Math.min(count, Math.max(1, Math.ceil((label.offsetWidth + LABEL_GAP) / (column * share)))));
      }
    };

    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(box);
    observer.observe(label);

    return () => observer.disconnect();
  }, [count, atEdges, share]);

  const last = count - 1;
  const shown = (i: number) =>
    atEdges
      ? i === 0 || (i === last && last >= step) || (i % step === 0 && last - i >= step)
      : i % step === Math.floor(step / 2) && (step === count || last - i >= Math.floor(step / 2));
  const columns = atEdges ? `minmax(0, 1fr) repeat(${count - 2}, minmax(0, 2fr)) minmax(0, 1fr)` : `repeat(${count}, minmax(0, 1fr))`;

  return (
    <div ref={axis} className="relative grid text-[10px] text-muted-foreground" style={{ gridTemplateColumns: count === 2 && atEdges ? 'repeat(2, minmax(0, 1fr))' : columns }}>
      {/* Semua label bertumpuk tanpa terlihat: lebarnya sama dengan kata terlebar. */}
      <span ref={widest} aria-hidden className="pointer-events-none invisible absolute grid w-min">
        {labels.map((label, i) => (
          <span key={i} className="col-start-1 row-start-1">
            {label}
          </span>
        ))}
      </span>
      {labels.map((label, i) => {
        const first = atEdges && i === 0;
        const end = atEdges && i === last;

        return (
          <span key={i} className={`flex ${first ? 'justify-start text-left' : end ? 'justify-end text-right' : 'justify-center text-center'}`}>
            {shown(i) && (
              // Kolom tepi setengah lebar kolom lain, jadi persentasenya dua kali.
              <span className="shrink-0" style={{ width: `${step * share * (first || end ? 2 : 1) * 100}%` }}>
                {label}
              </span>
            )}
          </span>
        );
      })}
    </div>
  );
}

/** Angka bawaan di tooltip: pemisah ribuan sesuai bahasa halaman. */
const plain = (value: number) => value.toLocaleString(typeof document === 'undefined' ? undefined : document.documentElement.lang || undefined);

/**
 * Batang vertikal berkelompok dengan grid tipis. Label di bawah batang berupa HTML biasa agar teks tetap tajam.
 * Arahkan kursor (atau sentuh) untuk melihat nilai tiap seri; `format` mengubah tampilan angkanya (mis. rupiah).
 */
export function BarChart({ labels, series, values, height = 200, format = plain }: { labels: string[]; series: Series[]; values: number[][]; height?: number; format?: (value: number) => string }) {
  const { active, handlers } = useHover(labels.length, false);
  const max = Math.max(1, ...values.flat());
  const top = Math.ceil(max / 2) * 2 || 2;
  // Batang tumbuh dari nol saat tampil, dan bergerak ke tinggi barunya saat data berganti (mis. rentang tanggal diubah).
  const flat = useTween(labels.flatMap((_, i) => series.map((__, j) => values[j]?.[i] ?? 0)));
  const width = labels.length * 40;
  const barWidth = Math.min(14, 30 / series.length);

  return (
    <div className="flex w-full flex-col gap-2">
      <div className="relative" style={{ height }}>
        <svg
          viewBox={`0 0 ${width} ${height}`}
          preserveAspectRatio="none"
          className="absolute inset-0 size-full overflow-visible"
          role="img"
          aria-label={series.map((s) => s.name).join(', ')}
        >
          {[0, 0.5, 1].map((p) => (
            <line
              key={p}
              x1={0}
              x2={width}
              y1={height - p * (height - 4) - 2}
              y2={height - p * (height - 4) - 2}
              stroke="currentColor"
              strokeOpacity={0.12}
              strokeDasharray={p === 0 ? '0' : '3 4'}
              vectorEffect="non-scaling-stroke"
            />
          ))}
          {labels.map((label, i) =>
            series.map((s, j) => {
              const value = values[j]?.[i] ?? 0;
              const h = ((flat[i * series.length + j] ?? 0) / top) * (height - 8);
              const x = i * 40 + 20 - (series.length * barWidth) / 2 + j * barWidth;

              return (
                <rect
                  key={`${label}-${s.name}`}
                  x={x}
                  y={height - 2 - h}
                  width={barWidth - 2}
                  height={Math.max(h, value > 0 ? 2 : 0)}
                  rx={2}
                  fill={s.color}
                  className="transition-opacity"
                  opacity={active === null || active === i ? 1 : 0.45}
                />
              );
            }),
          )}
        </svg>
        <span className="absolute -top-1 left-0 text-[10px] text-muted-foreground">{top}</span>
        {active !== null && <span className="pointer-events-none absolute inset-y-0 rounded-md bg-foreground/5" style={{ left: `${(active / labels.length) * 100}%`, width: `${100 / labels.length}%` }} />}
        <div className="absolute inset-0 cursor-crosshair touch-pan-y" {...handlers} />
        {active !== null && (
          <ChartTooltip
            left={((active + 0.5) / labels.length) * 100}
            label={labels[active] ?? ''}
            rows={series.map((s, j) => ({ name: s.name, color: s.color, value: format(values[j]?.[active] ?? 0) }))}
          />
        )}
      </div>
      <AxisLabels labels={labels} />
      <Legend items={series.map((s) => ({ label: s.name, color: s.color }))} />
    </div>
  );
}

/** Grafik cincin dengan total di tengah. */
export function DonutChart({ slices, center, caption, size = 168 }: { slices: { label: string; value: number; color: string }[]; center?: ReactNode; caption?: string; size?: number }) {
  const realTotal = slices.reduce((sum, s) => sum + s.value, 0);
  // Irisan bergerak ke ukuran barunya; total di tengah menghitung ke angka barunya.
  const moving = useTween(slices.map((s) => s.value));
  const total = moving.reduce((sum, value) => sum + value, 0);
  const radius = 42;
  const circumference = 2 * Math.PI * radius;
  let offset = 0;

  return (
    <div className="relative mx-auto" style={{ width: size, height: size }}>
      <svg viewBox="0 0 100 100" className="size-full -rotate-90" role="img" aria-label={slices.map((s) => `${s.label} ${s.value}`).join(', ')}>
        <circle cx={50} cy={50} r={radius} fill="none" stroke="currentColor" strokeOpacity={0.1} strokeWidth={12} />
        {total > 0 &&
          slices
            .map((s, i) => ({ ...s, value: moving[i] ?? 0 }))
            .filter((s) => s.value > 0.001)
            .map((s) => {
              const length = (s.value / total) * circumference;
              const node = (
                <circle
                  key={s.label}
                  cx={50}
                  cy={50}
                  r={radius}
                  fill="none"
                  stroke={s.color}
                  strokeWidth={12}
                  strokeDasharray={`${Math.max(length - 1.5, 0.5)} ${circumference}`}
                  strokeDashoffset={-offset}
                />
              );
              offset += length;

              return node;
            })}
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-3xl font-semibold tabular-nums">{center ?? Math.round(total === realTotal ? realTotal : total)}</span>
        {caption && <span className="text-xs text-muted-foreground">{caption}</span>}
      </div>
    </div>
  );
}

/** Satu batang berlabel per baris, diskalakan ke nilai terbesar. */
export function HorizontalBars({ rows, color = CHART_COLORS[0] }: { rows: { label: string; value: number; shown?: ReactNode; hint?: ReactNode; color?: string }[]; color?: string }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  // Mulai dari nol agar batang melebar saat tampil; perubahan berikutnya dihaluskan transisi CSS.
  const [ready, setReady] = useState(false);

  useEffect(() => {
    const frame = requestAnimationFrame(() => setReady(true));

    return () => cancelAnimationFrame(frame);
  }, []);

  return (
    <ul className="flex flex-col gap-3">
      {rows.map((row) => (
        <li key={row.label} className="flex flex-col gap-1.5">
          <div className="flex items-baseline justify-between gap-3 text-sm">
            <span className="truncate">{row.label}</span>
            <span className="flex items-center gap-2">
              {row.hint}
              <span className="font-medium tabular-nums">{row.shown ?? row.value}</span>
            </span>
          </div>
          <div className="h-2 overflow-hidden rounded-full bg-muted">
            <div className="h-full rounded-full transition-[width] duration-700 ease-out motion-reduce:transition-none" style={{ width: ready ? `${(row.value / max) * 100}%` : '0%', background: row.color ?? color }} />
          </div>
        </li>
      ))}
    </ul>
  );
}

/**
 * Grafik garis dengan area berwarna di bawahnya (satu atau beberapa seri), untuk tren. Garis bergerak ke bentuk barunya
 * saat data berganti. Label di bawah berupa HTML biasa; titik terakhir diberi penanda.
 */
export function AreaChart({ labels, series, values, height = 200, format = plain }: { labels: string[]; series: Series[]; values: number[][]; height?: number; format?: (value: number) => string }) {
  const { active, handlers } = useHover(labels.length, true);
  const id = useId().replace(/:/g, '');
  const top = Math.max(1, ...values.flat()) * 1.1;
  const flat = useTween(series.flatMap((_, j) => labels.map((__, i) => values[j]?.[i] ?? 0)));
  const width = Math.max(labels.length - 1, 1) * 40;
  const x = (i: number) => (labels.length === 1 ? width / 2 : i * 40);
  const y = (value: number) => height - 4 - (value / top) * (height - 12);

  /** Kurva halus lewat titik-titiknya (Catmull-Rom ke Bezier). */
  const line = (points: [number, number][]) =>
    points.reduce((path, [px, py], i, all) => {
      if (i === 0) {
        return `M${px},${py}`;
      }

      const [x0, y0] = all[i - 2] ?? all[i - 1];
      const [x1, y1] = all[i - 1];
      const [x3, y3] = all[i + 1] ?? [px, py];

      return `${path} C${x1 + (px - x0) / 6},${y1 + (py - y0) / 6} ${px - (x3 - x1) / 6},${py - (y3 - y1) / 6} ${px},${py}`;
    }, '');

  return (
    <div className="flex w-full flex-col gap-2">
      <div className="relative" style={{ height }}>
        <svg viewBox={`0 0 ${width} ${height}`} preserveAspectRatio="none" className="absolute inset-0 size-full overflow-visible" role="img" aria-label={series.map((s) => s.name).join(', ')}>
          <defs>
            {series.map((s, j) => (
              <linearGradient key={s.name} id={`${id}-${j}`} x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stopColor={s.color} stopOpacity={0.35} />
                <stop offset="100%" stopColor={s.color} stopOpacity={0} />
              </linearGradient>
            ))}
          </defs>
          {[0, 0.5, 1].map((p) => (
            <line key={p} x1={0} x2={width} y1={height - 4 - p * (height - 12)} y2={height - 4 - p * (height - 12)} stroke="currentColor" strokeOpacity={0.12} strokeDasharray={p === 0 ? '0' : '3 4'} vectorEffect="non-scaling-stroke" />
          ))}
          {series.map((s, j) => {
            const points = labels.map((_, i) => [x(i), y(flat[j * labels.length + i] ?? 0)] as [number, number]);
            const path = line(points);

            return (
              <g key={s.name}>
                {j === 0 && points.length > 1 && <path d={`${path} L${points[points.length - 1][0]},${height - 4} L${points[0][0]},${height - 4} Z`} fill={`url(#${id}-${j})`} />}
                <path d={path} pathLength={1} data-lir-draw="" fill="none" stroke={s.color} strokeWidth={2.5} strokeLinecap="round" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
              </g>
            );
          })}
        </svg>
        <span className="absolute -top-1 left-0 text-[10px] text-muted-foreground">{Math.round(top)}</span>
        {active !== null && (
          <>
            <span className="pointer-events-none absolute inset-y-0 border-l border-dashed border-foreground/25" style={{ left: `${(x(active) / width) * 100}%` }} />
            {series.map((s, j) => (
              <span
                key={s.name}
                className="pointer-events-none absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-background"
                style={{ background: s.color, left: `${(x(active) / width) * 100}%`, top: `${(y(values[j]?.[active] ?? 0) / height) * 100}%` }}
              />
            ))}
          </>
        )}
        <div className="absolute inset-0 cursor-crosshair touch-pan-y" {...handlers} />
        {active !== null && (
          <ChartTooltip
            left={(x(active) / width) * 100}
            label={labels[active] ?? ''}
            rows={series.map((s, j) => ({ name: s.name, color: s.color, value: format(values[j]?.[active] ?? 0) }))}
          />
        )}
      </div>
      <AxisLabels labels={labels} edges />
      <Legend items={series.map((s) => ({ label: s.name, color: s.color }))} />
    </div>
  );
}

/**
 * Kotak intensitas (mis. jam sibuk per hari). Warna makin pekat makin besar nilainya; kotak muncul berurutan.
 */
export function Heatmap({ rows, columns, values, color = CHART_COLORS[0], format }: { rows: string[]; columns: string[]; values: number[][]; color?: string; format?: (value: number) => string }) {
  const max = Math.max(1, ...values.flat());

  return (
    <div className="flex flex-col gap-1">
      {rows.map((row, r) => (
        <div key={row} className="flex items-center gap-1">
          <span className="w-8 shrink-0 text-[10px] text-muted-foreground">{row}</span>
          <div className="grid flex-1 gap-1" style={{ gridTemplateColumns: `repeat(${columns.length}, minmax(0, 1fr))` }}>
            {columns.map((column, c) => {
              const value = values[r]?.[c] ?? 0;

              return (
                <span
                  key={column}
                  title={`${row} ${column}: ${format ? format(value) : value}`}
                  data-lir-lift=""
                  className="aspect-square min-h-3 rounded-[3px] transition-transform duration-200 hover:scale-110 animate-in fade-in zoom-in-50 fill-mode-backwards"
                  style={{ background: `color-mix(in oklab, ${color} ${Math.round((value / max) * 100)}%, var(--muted))`, animationDelay: `${(r * columns.length + c) * 6}ms` }}
                />
              );
            })}
          </div>
        </div>
      ))}
      <div className="grid pl-9 text-[10px] text-muted-foreground" style={{ gridTemplateColumns: `repeat(${columns.length}, minmax(0, 1fr))` }}>
        {columns.map((column, c) => (
          <span key={column} className="text-center">{c % 3 === 0 ? column : ''}</span>
        ))}
      </div>
    </div>
  );
}

/**
 * Cincin kemajuan 0 sampai 100 (mis. pencapaian target) dengan angka di tengah; busurnya bergerak ke nilai barunya.
 */
export function RingGauge({ value, color = CHART_COLORS[1], size = 132, caption }: { value: number; color?: string; size?: number; caption?: ReactNode }) {
  const [shown] = useTween([Math.max(0, Math.min(100, value))], 900);
  const radius = 42;
  const circumference = 2 * Math.PI * radius;

  return (
    <div className="relative mx-auto" style={{ width: size, height: size }}>
      <svg viewBox="0 0 100 100" className="size-full -rotate-90" role="img" aria-label={`${Math.round(value)}%`}>
        <circle cx={50} cy={50} r={radius} fill="none" stroke="currentColor" strokeOpacity={0.1} strokeWidth={10} />
        <circle cx={50} cy={50} r={radius} fill="none" stroke={color} strokeWidth={10} strokeLinecap="round" strokeDasharray={`${(shown / 100) * circumference} ${circumference}`} />
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-2xl font-semibold tabular-nums">{Math.round(shown)}%</span>
        {caption && <span className="text-[10px] text-muted-foreground">{caption}</span>}
      </div>
    </div>
  );
}
