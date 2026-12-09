import { usePage } from '@inertiajs/react';
import {
  ArrowDownIcon,
  ArrowUpIcon,
  CheckIcon,
  EyeIcon,
  EyeOffIcon,
  GripVerticalIcon,
  LayoutGridIcon,
  RotateCcwIcon,
  RulerIcon,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState, type DragEvent, type ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import { reducedMotion } from './motion';
import { rememberPreference, type LayoutItem, type Preferences } from './preferences';
import { Button } from './ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from './ui/dropdown-menu';

/** Lebar kartu: seperempat, sepertiga, setengah, dua pertiga, atau penuh (sama dengan UserPreferences::LAYOUT_SIZES). */
export type GridSize = 'xs' | 'sm' | 'md' | 'lg' | 'full';

/** Satu kartu yang bisa diatur letaknya. `id` tetap selamanya: susunan tersimpan mengenalinya dari sini. */
export type GridCard = {
  id: string;
  /** Nama kartu di mode atur dan di daftar kartu tersembunyi. */
  title: string;
  /** Lebar bawaan; bawaannya setengah. */
  size?: GridSize;
  /** Lebar yang boleh dipilih orangnya; bawaannya semua. */
  sizes?: GridSize[];
  content: ReactNode;
};

const SIZES: GridSize[] = ['xs', 'sm', 'md', 'lg', 'full'];

const SIZE_LABELS: Record<GridSize, string> = {
  xs: 'Seperempat',
  sm: 'Sepertiga',
  md: 'Setengah',
  lg: 'Dua pertiga',
  full: 'Penuh',
};

/**
 * Kolom mengikuti lebar area isi (container query), bukan lebar layar: sidebar terbuka atau tertutup tetap rapi.
 * Sempit: semua penuh; sedang: dua kolom; lebar: sesuai ukurannya.
 */
const SPANS: Record<GridSize, string> = {
  xs: 'col-span-12 @xl:col-span-6 @5xl:col-span-3',
  sm: 'col-span-12 @3xl:col-span-6 @5xl:col-span-4',
  md: 'col-span-12 @3xl:col-span-6',
  lg: 'col-span-12 @5xl:col-span-8',
  full: 'col-span-12',
};

type Placed = { id: string; size: GridSize; hidden: boolean };

const storageKey = (key: string) => `lir-layout:${key}`;

/** Nama view-transition yang sah untuk id kartu. */
const transitionName = (key: string, id: string) => `lir-card-${key}-${id}`.replace(/[^A-Za-z0-9_-]/g, '_');

/**
 * Susunan tersimpan digabung dengan kartu yang ada sekarang: kartu yang sudah tidak ada dilepas, kartu baru masuk tepat
 * sesudah kartu yang mendahuluinya di susunan bawaan.
 */
function resolve(cards: GridCard[], saved: LayoutItem[] | null): Placed[] {
  const known = new Map(cards.map((card) => [card.id, card]));
  const allowed = (card: GridCard, size: unknown): GridSize | null =>
    SIZES.includes(size as GridSize) && (card.sizes ?? SIZES).includes(size as GridSize) ? (size as GridSize) : null;
  const placed: Placed[] = [];

  for (const item of saved ?? []) {
    const card = known.get(item.id);

    if (card && !placed.some((p) => p.id === item.id)) {
      placed.push({ id: card.id, size: allowed(card, item.size) ?? card.size ?? 'md', hidden: item.hidden === true });
    }
  }

  cards.forEach((card, index) => {
    if (placed.some((p) => p.id === card.id)) {
      return;
    }

    const before = cards
      .slice(0, index)
      .reverse()
      .find((other) => placed.some((p) => p.id === other.id));
    const at = before ? placed.findIndex((p) => p.id === before.id) + 1 : 0;
    placed.splice(at, 0, { id: card.id, size: card.size ?? 'md', hidden: false });
  });

  return placed;
}

function readStored(key: string): LayoutItem[] | null {
  try {
    const value = JSON.parse(localStorage.getItem(storageKey(key)) ?? 'null') as unknown;

    return Array.isArray(value) ? (value as LayoutItem[]) : null;
  } catch {
    return null;
  }
}

/** Menjalankan perubahan susunan dengan kartu yang meluncur ke tempat barunya (View Transitions), bila boleh bergerak. */
function animate(update: () => void): void {
  const doc = document as Document & { startViewTransition?: (callback: () => void) => unknown };

  // Tab yang tidak terlihat melewatkan transisinya, dan perubahannya bisa ikut terlewat: terapkan langsung.
  if (!doc.startViewTransition || reducedMotion() || document.visibilityState !== 'visible') {
    update();

    return;
  }

  try {
    doc.startViewTransition(() => flushSync(update));
  } catch {
    update();
  }
}

/**
 * Kisi kartu yang susunannya bisa diatur tiap orang: urutan (seret, atau tombol naik/turun di HP dan papan ketik),
 * lebar, dan kartu yang disembunyikan. Susunan disimpan di browser dan di akun (`PUT /lir-kit/preferences`, kunci
 * `layoutKey`), jadi ikut ke perangkat lain. Kartu milik aplikasi; kit hanya menatanya.
 *
 * Tanpa `editing`, tombol "Atur tata letak" tampil di atas kisi. Dengan `editing` dan `onEditingChange`, tombolnya
 * bisa ditaruh sendiri, mis. di PageHeader (lihat ArrangeLayoutButton).
 */
export function DashboardGrid({
  layoutKey,
  cards,
  editing: controlled,
  onEditingChange,
  className,
}: {
  /** Nama susunan, unik per halaman: huruf kecil, angka, titik, garis bawah, atau tanda hubung. */
  layoutKey: string;
  cards: GridCard[];
  editing?: boolean;
  onEditingChange?: (editing: boolean) => void;
  className?: string;
}) {
  const fromAccount = usePage<{ site?: { preferences?: Preferences | null } }>().props.site?.preferences?.layouts;
  const accountLayout = fromAccount && !Array.isArray(fromAccount) ? (fromAccount[layoutKey] ?? null) : null;
  const [saved, setSaved] = useState<LayoutItem[] | null>(accountLayout);
  const [ownEditing, setOwnEditing] = useState(false);
  const editing = controlled ?? ownEditing;
  const setEditing = (value: boolean) => (onEditingChange ? onEditingChange(value) : setOwnEditing(value));
  const [dragging, setDragging] = useState<string | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // Tanpa susunan di akun, pakai yang tersimpan di browser ini (dibaca setelah mount agar hydration sama).
  useEffect(() => {
    if (accountLayout === null) {
      setSaved(readStored(layoutKey));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [layoutKey]);

  const placed = useMemo(() => resolve(cards, saved), [cards, saved]);
  const byId = useMemo(() => new Map(cards.map((card) => [card.id, card])), [cards]);

  const persist = useCallback(
    (next: Placed[] | null) => {
      const items = next?.map(({ id, size, hidden }) => (hidden ? { id, size, hidden } : { id, size })) ?? null;
      setSaved(items);

      try {
        if (items) {
          localStorage.setItem(storageKey(layoutKey), JSON.stringify(items));
        } else {
          localStorage.removeItem(storageKey(layoutKey));
        }
      } catch {
        // Storage diblokir: tetap tersimpan di akun.
      }

      // Menyeret memicu banyak perubahan berturut-turut; akun cukup menerima yang terakhir.
      if (timer.current) {
        clearTimeout(timer.current);
      }

      timer.current = setTimeout(() => rememberPreference({ layout: { key: layoutKey, items } }), 500);
    },
    [layoutKey],
  );

  useEffect(() => () => {
    if (timer.current) {
      clearTimeout(timer.current);
    }
  }, []);

  const change = (update: (list: Placed[]) => Placed[], smooth = true) => {
    const run = () => persist(update(placed.map((item) => ({ ...item }))));

    if (smooth) {
      animate(run);
    } else {
      run();
    }
  };

  const visible = placed.filter((item) => !item.hidden);
  const hidden = placed.filter((item) => item.hidden);

  /** Memindah kartu ke sebelum atau sesudah kartu tampil di sebelahnya (kartu tersembunyi dilewati). */
  const step = (id: string, direction: -1 | 1) =>
    change((list) => {
      const shown = list.filter((item) => !item.hidden);
      const position = shown.findIndex((item) => item.id === id);
      const neighbour = shown[position + direction];

      if (!neighbour) {
        return list;
      }

      const from = list.findIndex((item) => item.id === id);
      const [moved] = list.splice(from, 1);
      const to = list.findIndex((item) => item.id === neighbour.id);
      list.splice(direction === 1 ? to + 1 : to, 0, moved);

      return list;
    });

  const moveOnto = (id: string, target: string) =>
    change((list) => {
      const from = list.findIndex((item) => item.id === id);
      const to = list.findIndex((item) => item.id === target);

      if (from < 0 || to < 0 || from === to) {
        return list;
      }

      const [moved] = list.splice(from, 1);
      list.splice(to, 0, moved);

      return list;
    }, false);

  const onDragOver = (event: DragEvent<HTMLDivElement>, target: string) => {
    if (dragging === null) {
      return;
    }

    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';

    if (dragging !== target) {
      moveOnto(dragging, target);
    }
  };

  return (
    <div className={cn('flex flex-col gap-3', className)}>
      {(controlled === undefined || editing) && (
        <div
          className={cn(
            'flex flex-wrap items-center justify-end gap-2',
            editing && 'rounded-xl border border-dashed border-primary/40 bg-primary/5 p-2 pl-3',
          )}
        >
          {editing ? (
            <>
              <p className="mr-auto min-w-0 flex-1 basis-60 text-sm text-muted-foreground">
                {t('Seret kartu atau pakai tombol panah untuk memindahkan. Susunan tersimpan otomatis.')}
              </p>
              <Button variant="ghost" size="sm" onClick={() => animate(() => persist(null))}>
                <RotateCcwIcon />
                {t('Kembalikan bawaan')}
              </Button>
              <Button size="sm" onClick={() => setEditing(false)}>
                <CheckIcon />
                {t('Selesai')}
              </Button>
            </>
          ) : (
            <ArrangeLayoutButton editing={false} onEditingChange={setEditing} />
          )}
        </div>
      )}

      <div className="@container">
        <div className="grid grid-cols-12 gap-4" data-lir-stagger="">
          {visible.map((item, index) => {
            const card = byId.get(item.id)!;

            return (
              <div
                key={item.id}
                className={cn(
                  'relative grid min-w-0',
                  SPANS[item.size],
                  editing && 'flex cursor-grab flex-col gap-2 active:cursor-grabbing',
                  dragging === item.id && 'opacity-40',
                )}
                style={editing ? { viewTransitionName: transitionName(layoutKey, item.id) } : undefined}
                draggable={editing}
                onDragStart={(event) => {
                  event.dataTransfer.effectAllowed = 'move';
                  event.dataTransfer.setData('text/plain', item.id);
                  setDragging(item.id);
                }}
                onDragEnd={() => setDragging(null)}
                onDragOver={(event) => onDragOver(event, item.id)}
                onDrop={(event) => event.preventDefault()}
              >
                {editing && (
                  <EditBar
                    card={card}
                    size={item.size}
                    first={index === 0}
                    last={index === visible.length - 1}
                    onStep={(direction) => step(item.id, direction)}
                    onSize={(size) => change((list) => list.map((p) => (p.id === item.id ? { ...p, size } : p)))}
                    onHide={() => change((list) => list.map((p) => (p.id === item.id ? { ...p, hidden: true } : p)))}
                  />
                )}
                <div
                  className={cn(
                    'grid min-w-0 *:min-w-0',
                    editing && 'pointer-events-none flex-1 rounded-xl opacity-75 outline-2 outline-offset-2 outline-primary/40 outline-dashed select-none',
                  )}
                  aria-hidden={editing || undefined}
                >
                  {card.content}
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {editing && hidden.length > 0 && (
        <div className="flex flex-wrap items-center gap-2 rounded-xl border border-dashed p-3">
          <span className="text-sm text-muted-foreground">{t('Kartu tersembunyi:')}</span>
          {hidden.map((item) => (
            <Button
              key={item.id}
              variant="outline"
              size="sm"
              onClick={() => change((list) => list.map((p) => (p.id === item.id ? { ...p, hidden: false } : p)))}
            >
              <EyeIcon />
              {byId.get(item.id)?.title}
            </Button>
          ))}
        </div>
      )}
    </div>
  );
}

/** Tombol ikon masuk dan keluar mode atur, untuk ditaruh di luar kisi (mis. `actions` PageHeader). */
export function ArrangeLayoutButton({ editing, onEditingChange }: { editing: boolean; onEditingChange: (editing: boolean) => void }) {
  const label = editing ? t('Selesai mengatur tata letak') : t('Atur tata letak');

  return (
    <Button
      type="button"
      variant={editing ? 'default' : 'outline'}
      size="icon"
      className="shrink-0"
      aria-pressed={editing}
      aria-label={label}
      title={label}
      onClick={() => onEditingChange(!editing)}
    >
      {editing ? <CheckIcon /> : <LayoutGridIcon />}
    </Button>
  );
}

/** Bilah di atas kartu saat mode atur (tidak menutupi isinya): pegangan seret, nama, pindah, lebar, dan sembunyikan. */
function EditBar({
  card,
  size,
  first,
  last,
  onStep,
  onSize,
  onHide,
}: {
  card: GridCard;
  size: GridSize;
  first: boolean;
  last: boolean;
  onStep: (direction: -1 | 1) => void;
  onSize: (size: GridSize) => void;
  onHide: () => void;
}) {
  const sizes = card.sizes ?? SIZES;

  return (
    <div className="flex min-w-0 items-center gap-0.5 rounded-lg border bg-popover p-1 pl-1.5 text-popover-foreground shadow-sm">
      <GripVerticalIcon className="size-4 shrink-0 text-muted-foreground" aria-hidden />
      <span className="min-w-0 flex-1 truncate text-sm font-medium" title={card.title}>
        {card.title}
      </span>
      <Button variant="ghost" size="icon-sm" disabled={first} onClick={() => onStep(-1)} aria-label={t('Pindah ke depan: {name}', { name: card.title })} title={t('Pindah ke depan')}>
        <ArrowUpIcon />
      </Button>
      <Button variant="ghost" size="icon-sm" disabled={last} onClick={() => onStep(1)} aria-label={t('Pindah ke belakang: {name}', { name: card.title })} title={t('Pindah ke belakang')}>
        <ArrowDownIcon />
      </Button>
      {sizes.length > 1 && (
        <DropdownMenu>
          <DropdownMenuTrigger
            render={<Button variant="ghost" size="icon-sm" aria-label={t('Lebar kartu: {name}', { name: card.title })} title={t('Lebar kartu')} />}
          >
            <RulerIcon />
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" className="min-w-40">
            <DropdownMenuGroup>
              <DropdownMenuLabel>{t('Lebar kartu')}</DropdownMenuLabel>
              <DropdownMenuRadioGroup value={size} onValueChange={(value) => onSize(value as GridSize)}>
                {sizes.map((option) => (
                  <DropdownMenuRadioItem key={option} value={option}>
                    {t(SIZE_LABELS[option])}
                  </DropdownMenuRadioItem>
                ))}
              </DropdownMenuRadioGroup>
            </DropdownMenuGroup>
          </DropdownMenuContent>
        </DropdownMenu>
      )}
      <Button variant="ghost" size="icon-sm" onClick={onHide} aria-label={t('Sembunyikan: {name}', { name: card.title })} title={t('Sembunyikan')}>
        <EyeOffIcon />
      </Button>
    </div>
  );
}
