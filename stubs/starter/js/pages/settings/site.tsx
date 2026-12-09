import { t } from '@/lir-kit/adapters';
import { SiteSettingsCard } from '@/lir-kit/site-settings-card';
import SettingsPage from '@/layouts/settings-page';

/** Identitas situs: nama, satu baris deskripsi, email kontak, logo, dan favicon (bagikan LirKit::site() sebagai prop `site`). */
export default function Site() {
  return (
    <SettingsPage
      title={t('Situs')}
      description={t('Identitas situs: nama, logo, kontak, dan favicon aplikasi.')}
    >
      <SiteSettingsCard />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Site.layout = [] as never[];
