import { SubscriptionPanel } from '@/lir-kit/tenants/subscription-panel';
import { t } from '@/lir-kit/adapters';
import SettingsPage from '@/layouts/settings-page';

/** Langganan: masa aktif perusahaan yang sedang dipakai dan pengajuan perpanjangannya. */
export default function Subscription() {
  return (
    <SettingsPage title={t('Langganan')} description={t('Masa aktif perusahaan ini dan pengajuan perpanjangan ke penerbit.')}>
      <SubscriptionPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Subscription.layout = [] as never[];
