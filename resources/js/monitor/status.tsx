import { CircleCheckIcon, CircleSlashIcon, CircleXIcon, RotateCwIcon } from 'lucide-react';
import { Badge } from '../ui/badge';
import { Spinner } from '../ui/spinner';
import { cn } from '@/lib/utils';
import { t } from '../adapters';
import { TONES, type Tone } from '../tones';
import type { RunStatus } from './format';

const STATUS: Record<RunStatus, { tone: Tone; label: () => string }> = {
  running: { tone: 'primary', label: () => t('Berjalan') },
  done: { tone: 'success', label: () => t('Selesai') },
  failed: { tone: 'danger', label: () => t('Gagal') },
  released: { tone: 'warning', label: () => t('Diulang') },
  skipped: { tone: 'neutral', label: () => t('Dilewati') },
};

export const statusLabel = (status: RunStatus) => STATUS[status]?.label() ?? status;

/** Ikon bulat status satu run; yang sedang berjalan berputar. */
export function StatusIcon({ status, className }: { status: RunStatus; className?: string }) {
  const box = cn('flex size-8 shrink-0 items-center justify-center rounded-full', TONES[STATUS[status]?.tone ?? 'neutral'], className);

  if (status === 'running') {
    return (
      <span className={box}>
        <Spinner className="size-4" />
      </span>
    );
  }

  const Icon = { done: CircleCheckIcon, failed: CircleXIcon, released: RotateCwIcon, skipped: CircleSlashIcon }[status] ?? CircleCheckIcon;

  return (
    <span className={box}>
      <Icon className="size-4" />
    </span>
  );
}

export function StatusBadge({ status }: { status: RunStatus }) {
  return (
    <Badge variant="outline" className={TONES[STATUS[status]?.tone ?? 'neutral']}>
      {statusLabel(status)}
    </Badge>
  );
}

/** Titik hidup: berdenyut selama layanannya hidup. */
export function LiveDot({ tone }: { tone: 'ok' | 'warn' | 'fail' | 'idle' }) {
  const color = { ok: 'bg-emerald-500', warn: 'bg-amber-500', fail: 'bg-destructive', idle: 'bg-sky-500' }[tone];

  return (
    <span className="relative flex size-3 shrink-0">
      {tone !== 'fail' && <span className={cn('absolute inset-0 rounded-full opacity-60 motion-safe:animate-ping', color)} />}
      <span className={cn('relative inline-flex size-3 rounded-full ring-2 ring-background', color)} />
    </span>
  );
}
