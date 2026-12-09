import { RolesPanel } from '@/lir-kit/access/roles-panel';
import { t } from '@/lir-kit/adapters';
import SettingsPage from '@/layouts/settings-page';

/** Peran: yang boleh dilakukan tiap peran. Daftar haknya dari config 'lir-kit.permissions'. */
export default function Roles() {
  return (
    <SettingsPage
      title={t('Peran & Hak Akses')}
      description={t('Kumpulan hak akses yang bisa diberikan kepada pengguna.')}
    >
      <RolesPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Roles.layout = [] as never[];
