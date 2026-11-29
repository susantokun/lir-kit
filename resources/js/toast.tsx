import { CircleAlertIcon, CircleCheckIcon, XIcon } from 'lucide-react';
import { useSyncExternalStore } from 'react';
import { createRoot } from 'react-dom/client';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

type Toast = { id: number; message: string; isError: boolean };

const MAX_VISIBLE = 3;

let toasts: Toast[] = [];
let lastId = 0;
let mounted = false;
const timers = new Map<number, number>();
const listeners = new Set<() => void>();

function publish(next: Toast[]): void {
  toasts = next;
  listeners.forEach((listener) => listener());
}

function dismiss(id: number): void {
  window.clearTimeout(timers.get(id));
  timers.delete(id);
  publish(toasts.filter((toast) => toast.id !== id));
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);

  return () => listeners.delete(listener);
}

function ToastList({ closeLabel }: { closeLabel: string }) {
  const shown = useSyncExternalStore(subscribe, () => toasts);

  return (
    <div className="pointer-events-none fixed inset-x-4 bottom-4 z-100 flex flex-col gap-2 sm:left-auto sm:w-96">
      {shown.map((toast) => (
        <Alert
          key={toast.id}
          role={toast.isError ? 'alert' : 'status'}
          variant={toast.isError ? 'destructive' : 'default'}
          className="pointer-events-auto pr-10 shadow-lg motion-safe:animate-in motion-safe:duration-200 motion-safe:fade-in motion-safe:slide-in-from-bottom-2"
        >
          {toast.isError ? <CircleAlertIcon /> : <CircleCheckIcon />}
          <AlertDescription className="break-words">
            {toast.message}
          </AlertDescription>
          <Button
            type="button"
            variant="ghost"
            size="icon"
            aria-label={closeLabel}
            className="absolute top-1 right-1 size-7 text-muted-foreground"
            onClick={() => dismiss(toast.id)}
          >
            <XIcon />
          </Button>
        </Alert>
      ))}
    </div>
  );
}

/**
 * A small message in the corner that goes away by itself (errors stay longer). It mounts itself on first use, so no
 * layout has to place it and it survives page visits. Used by the default notify() in adapters.ts.
 */
export function showToast(
  message: string,
  {
    isError = false,
    closeLabel = 'Tutup',
  }: { isError?: boolean; closeLabel?: string } = {},
): void {
  if (!mounted) {
    mounted = true;
    const host = document.body.appendChild(document.createElement('div'));
    createRoot(host).render(<ToastList closeLabel={closeLabel} />);
  }

  const id = ++lastId;
  // The same message again replaces the one on screen instead of piling up.
  const others = toasts.filter((toast) => toast.message !== message);
  publish([...others, { id, message, isError }].slice(-MAX_VISIBLE));
  timers.set(id, window.setTimeout(() => dismiss(id), isError ? 8000 : 4000));
}
