import { t } from '@/lir-kit/adapters';
import { DocsPanel } from '@/lir-kit/docs-panel';
import SettingsPage from '@/layouts/settings-page';

/** Panduan pengguna dan riwayat perubahan, untuk dibuka klien langsung dari aplikasi. */
export default function Docs() {
  return (
    <SettingsPage title={t('Dokumentasi')} description={t('Panduan pemakaian dan riwayat perubahan aplikasi.')}>
      <DocsPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Docs.layout = [] as never[];
