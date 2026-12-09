import { TenantsPanel } from '@/lir-kit/tenants/tenants-panel';
import { t } from '@/lir-kit/adapters';
import SettingsPage from '@/layouts/settings-page';

/** Perusahaan: perusahaan tempat Anda bergabung dan anggotanya (config 'lir-kit.tenants'). */
export default function Companies() {
  return (
    <SettingsPage title={t('Perusahaan')} description={t('Perusahaan yang Anda ikuti beserta anggotanya.')}>
      <TenantsPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Companies.layout = [] as never[];
