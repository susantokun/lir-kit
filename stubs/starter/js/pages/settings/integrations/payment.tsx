import { t } from '@/lir-kit/adapters';
import { PaymentCard } from '@/lir-kit/integrations-panel';
import SettingsPage from '@/layouts/settings-page';

/** Terima pembayaran online lewat Midtrans atau Xendit. Token dan kunci disimpan terenkripsi di server. */
export default function PaymentIntegration() {
  return (
    <SettingsPage title={t('Pembayaran')} description={t('Terima pembayaran online lewat Midtrans atau Xendit.')}>
      <div className="max-w-3xl">
        <PaymentCard />
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
PaymentIntegration.layout = [] as never[];
