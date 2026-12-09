import { t } from '@/lir-kit/adapters';
import { AppearanceCard } from '@/lir-kit/shell/appearance-card';
import { LanguageCard } from '@/lir-kit/shell/language';
import SettingsPage from '@/layouts/settings-page';

/** Tema (disimpan di browser ini) dan bahasa (disimpan di akun; tampil bila `lirLocale` dibagikan). */
export default function Appearance() {
  return (
    <SettingsPage
      title={t('Tampilan')}
      description={t('Pilih tema dan bahasa aplikasi.')}
    >
      <div className="flex flex-col gap-6 lg:w-2/3 2xl:w-1/2">
        <AppearanceCard />
        <LanguageCard />
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Appearance.layout = [] as never[];
