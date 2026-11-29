import { t } from '@/lir-kit/adapters';
import { DesignSettingsCard } from '@/lir-kit/design-settings-card';
import SettingsPage from '@/layouts/settings-page';

/** How the app looks for everyone (share LirKit::site() as the prop `site`, which carries the design). */
export default function Design() {
  return (
    <SettingsPage
      title={t('Desain')}
      description={t('Atur tampilan aplikasi untuk semua pengguna.')}
    >
      <DesignSettingsCard />
    </SettingsPage>
  );
}
