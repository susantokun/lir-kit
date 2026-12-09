import { authBrand } from '@/config/brand';
import { t } from '@/lir-kit/adapters';
import { DesignSettingsCard } from '@/lir-kit/design-settings-card';
import SettingsPage from '@/layouts/settings-page';

/** Tampilan aplikasi untuk semua orang (bagikan LirKit::site() sebagai prop `site`, yang membawa desainnya). */
export default function Design() {
  return (
    <SettingsPage
      title={t('Desain')}
      description={t('Atur warna, huruf, dan tata letak.')}
    >
      <DesignSettingsCard authBrand={authBrand} />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Design.layout = [] as never[];
