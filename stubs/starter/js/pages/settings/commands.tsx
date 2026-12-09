import { t } from '@/lir-kit/adapters';
import { CommandsPanel } from '@/lir-kit/commands-panel';
import SettingsPage from '@/layouts/settings-page';

/** Daftar perintah artisan beserta penjelasannya. Khusus superadmin (atau peran yang diberi hak itu oleh superadmin). */
export default function Commands() {
  return (
    <SettingsPage title={t('Perintah Artisan')} description={t('Perintah terminal yang tersedia, kapan dipakai, dan contohnya.')}>
      <CommandsPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Commands.layout = [] as never[];
