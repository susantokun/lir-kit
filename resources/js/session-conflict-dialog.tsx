import {
  ClockIcon,
  MapPinIcon,
  MonitorSmartphoneIcon,
  NetworkIcon,
  type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { t } from './adapters';
import { NoticeDialog } from './shell/notice-dialog';
import { timeAgo } from './time-ago';

/** Jawaban LoginHooks::sessionConflict() Anda tentang sesi lain yang masih aktif. */
export type SessionConflict = {
  ip: string | null;
  device: string;
  location?: string | null;
  last_activity: string | null;
};

function Row({
  icon: Icon,
  label,
  value,
}: {
  icon: LucideIcon;
  label: string;
  value: string;
}) {
  return (
    <div className="flex items-center gap-3 border-b py-3 last:border-b-0">
      <Icon className="size-4 shrink-0 text-muted-foreground" />
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="ml-auto text-right font-medium break-all">{value}</dd>
    </div>
  );
}

/** Menanyakan apakah mengambil alih akun yang sedang masuk di tempat lain (mengakhiri sesi lain itu). */
export function SessionConflictDialog({
  conflict,
  busy,
  onCancel,
  onContinue,
}: {
  conflict: SessionConflict | null;
  busy: boolean;
  onCancel: () => void;
  onContinue: () => void;
}) {
  // Dipertahankan selama dialog menutup, agar barisnya tidak hilang di tengah animasi.
  const [shown, setShown] = useState(conflict);

  if (conflict !== null && conflict !== shown) {
    setShown(conflict);
  }

  return (
    <NoticeDialog
      open={conflict !== null}
      tone="warning"
      title={t('Akun ini sedang masuk di perangkat lain')}
      description={t(
        'Satu akun hanya boleh aktif di satu perangkat. Ini sesi yang sedang berjalan:',
      )}
      note={t(
        'Jika Anda melanjutkan, sesi di perangkat itu langsung berakhir dan Anda masuk di sini.',
      )}
      confirmLabel={t('Lanjutkan dan akhiri sesi lain')}
      busy={busy}
      onConfirm={onContinue}
      onCancel={onCancel}
    >
      {shown && (
        <dl className="rounded-xl border bg-muted/30 px-4 text-sm">
          <Row icon={MonitorSmartphoneIcon} label={t('Perangkat')} value={shown.device} />
          {shown.location && (
            <Row icon={MapPinIcon} label={t('Lokasi')} value={shown.location} />
          )}
          {shown.ip && <Row icon={NetworkIcon} label={t('Alamat IP')} value={shown.ip} />}
          <Row icon={ClockIcon} label={t('Terakhir aktif')} value={timeAgo(shown.last_activity)} />
        </dl>
      )}
    </NoticeDialog>
  );
}
