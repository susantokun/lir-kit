import { t } from '@/lir-kit/adapters';
import { LicensePanel } from '@/lir-kit/license-panel';
import SettingsPage from '@/layouts/settings-page';

/**
 * Lisensi aplikasi: aktivasi dengan kunci, berkas .lic offline, dan pemeriksaan ke portal.
 * Atur LIR_LICENSE_SERVER_URL dan LIR_LICENSE_PUBLIC_KEY (config lir-kit.license) untuk menyalakannya.
 */
export default function License() {
  return (
    <SettingsPage
      title={t('License')}
      description={t(
        'Status license aplikasi ini. Dengan pembatasan menyala, tanpa license yang berlaku aplikasi hanya bisa dibaca dan tidak bisa mengubah data.',
      )}
    >
      <LicensePanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
License.layout = [] as never[];
