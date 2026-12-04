import { t } from '@/lir-kit/adapters';
import { SystemHealthCard } from '@/lir-kit/system-health-card';
import SettingsPage from '@/layouts/settings-page';

/** What the app connects to and whether the server is ready. Add your own integration cards below the readiness one. */
export default function Integrations() {
  return (
    <SettingsPage
      title={t('Integrasi')}
      description={t('Layanan yang dipakai aplikasi dan kesiapan servernya.')}
    >
      <SystemHealthCard />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Integrations.layout = [] as never[];
