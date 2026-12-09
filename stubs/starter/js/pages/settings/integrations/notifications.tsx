import { t } from '@/lir-kit/adapters';
import { NotificationChannelsPanel } from '@/lir-kit/integrations-panel';
import SettingsPage from '@/layouts/settings-page';

/** Kanal pengirim notifikasi aplikasi (WhatsApp, Telegram, dan kanal lain) dalam satu halaman, tiap kanal bisa dilipat. Token disimpan terenkripsi di server. */
export default function NotificationChannels() {
  return (
    <SettingsPage title={t('Notifikasi')} description={t('Kanal yang dipakai aplikasi untuk mengirim notifikasi otomatis, mis. WhatsApp dan Telegram.')}>
      <NotificationChannelsPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
NotificationChannels.layout = [] as never[];
