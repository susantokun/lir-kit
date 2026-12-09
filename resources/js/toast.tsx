import { CheckIcon, TriangleAlertIcon, XIcon } from 'lucide-react';
import { useEffect, useRef, useSyncExternalStore } from 'react';
import { createRoot } from 'react-dom/client';
import { Button } from './ui/button';

type Toast = {
  id: number;
  message: string;
  title?: string;
  isError: boolean;
};

const MAX_VISIBLE = 3;

let toasts: Toast[] = [];
let lastId = 0;
let mounted = false;
const listeners = new Set<() => void>();

function publish(next: Toast[]): void {
  toasts = next;
  listeners.forEach((listener) => listener());
}

function dismiss(id: number): void {
  publish(toasts.filter((toast) => toast.id !== id));
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);

  return () => listeners.delete(listener);
}

function ToastCard({ toast, closeLabel }: { toast: Toast; closeLabel: string }) {
  const bar = useRef<HTMLSpanElement>(null);
  const timer = useRef<Animation | null>(null);
  const { id, isError, title, message } = toast;

  // Bilah yang menyusut adalah pewaktunya, jadi menjeda satu menjeda yang lain. Galat tampil lebih lama.
  useEffect(() => {
    const animation = bar.current?.animate(
      [{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }],
      { duration: isError ? 8000 : 4000, fill: 'forwards' },
    );

    if (animation) {
      animation.onfinish = () => dismiss(id);
      timer.current = animation;
    }

    return () => animation?.cancel();
  }, [id, isError]);

  const pause = () => timer.current?.pause();
  const resume = () => timer.current?.play();
  const Icon = isError ? TriangleAlertIcon : CheckIcon;

  return (
    <div
      role={isError ? 'alert' : 'status'}
      data-slot="toast"
      onMouseEnter={pause}
      onMouseLeave={resume}
      onFocus={pause}
      onBlur={resume}
      className="pointer-events-auto relative flex items-start gap-3 overflow-hidden rounded-lg border bg-popover p-3.5 pr-11 text-popover-foreground shadow-lg motion-safe:animate-in motion-safe:duration-300 motion-safe:fade-in motion-safe:slide-in-from-right-8"
    >
      <span
        aria-hidden
        className={`flex size-8 shrink-0 items-center justify-center rounded-full ${isError ? 'bg-destructive/10 text-destructive' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'}`}
      >
        <Icon className="size-4" strokeWidth={2.5} />
      </span>
      <div className="min-w-0 flex-1 self-center text-sm leading-snug">
        {title && <p className="font-semibold">{title}</p>}
        <p className={`break-words ${title ? 'text-muted-foreground' : 'font-medium'}`}>
          {message}
        </p>
      </div>
      <Button
        type="button"
        variant="ghost"
        size="icon"
        aria-label={closeLabel}
        className="absolute top-2 right-2 size-7 text-muted-foreground"
        onClick={() => dismiss(id)}
      >
        <XIcon />
      </Button>
      <span
        ref={bar}
        aria-hidden
        className={`absolute inset-x-0 bottom-0 h-0.5 origin-left ${isError ? 'bg-destructive/60' : 'bg-emerald-500/60'}`}
      />
    </div>
  );
}

function ToastList({ closeLabel }: { closeLabel: string }) {
  const shown = useSyncExternalStore(subscribe, () => toasts);

  return (
    // Di bawah bilah atas, jauh dari bilah simpan di bawah form panjang.
    <div className="pointer-events-none fixed inset-x-4 top-16 z-100 flex flex-col gap-3 sm:left-auto sm:w-96">
      {shown.map((toast) => (
        <ToastCard key={toast.id} toast={toast} closeLabel={closeLabel} />
      ))}
    </div>
  );
}

/**
 * Pesan kecil di sudut yang hilang sendiri (galat lebih lama, dan menunggu selama ditunjuk). Terpasang sendiri saat
 * pertama dipakai, jadi tidak perlu ditaruh di layout dan tetap ada antarhalaman. Dipakai notify() bawaan di adapters.ts.
 */
export function showToast(
  message: string,
  {
    isError = false,
    title,
    closeLabel = 'Tutup',
  }: { isError?: boolean; title?: string; closeLabel?: string } = {},
): void {
  if (!mounted) {
    mounted = true;
    const host = document.body.appendChild(document.createElement('div'));
    createRoot(host).render(<ToastList closeLabel={closeLabel} />);
  }

  const id = ++lastId;
  // Pesan yang sama menggantikan yang sedang tampil, tidak menumpuk.
  const others = toasts.filter((toast) => toast.message !== message);
  publish([...others, { id, message, title, isError }].slice(-MAX_VISIBLE));
}
