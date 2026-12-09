import { TriangleAlertIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** Prop `license` yang dibagikan aplikasi (LirKit::license()). */
export type SharedLicense = {
  status: string;
  read_only: boolean;
  message: string | null;
  expires_at: string | null;
  days_left: number | null;
};

/**
 * Strip di atas halaman bila lisensi perlu perhatian (hampir habis, masa tenggang, atau aplikasi hanya-baca).
 * Tidak tampil selama lisensi baik atau penegakan dimatikan.
 */
export function LicenseBanner({
  license,
  action,
}: {
  license?: SharedLicense | null;
  /** Tindakan yang perlu dilakukan, mis. tombol, di ujung strip. */
  action?: ReactNode;
}) {
  if (!license?.message) {
    return null;
  }

  return (
    <div
      role={license.read_only ? 'alert' : 'status'}
      className={`flex flex-wrap items-center gap-3 rounded-xl border p-3 text-sm ${license.read_only ? 'border-destructive/40 bg-destructive/10 text-destructive' : 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-300'}`}
    >
      <TriangleAlertIcon className="size-4 shrink-0" />
      <span className="min-w-0 flex-1 basis-60">{license.message}</span>
      {action}
    </div>
  );
}
