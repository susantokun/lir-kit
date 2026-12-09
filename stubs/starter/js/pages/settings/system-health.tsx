import { t } from '@/lir-kit/adapters';
import { SystemHealthCard } from '@/lir-kit/system-health-card';
import SettingsPage from '@/layouts/settings-page';

/** Apakah server siap. Koneksi ke layanan lain punya halaman sendiri di Pengaturan > Integrasi. */
export default function SystemHealth() {
  return (
    <SettingsPage
      title={t('Kesiapan Sistem')}
      description={t('Apakah server aplikasi ini siap dipakai.')}
    >
      <SystemHealthCard collapsible={false} />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
SystemHealth.layout = [] as never[];
