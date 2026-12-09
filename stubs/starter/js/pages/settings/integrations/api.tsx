import { t } from '@/lir-kit/adapters';
import { ApiTokensCard, WebhooksCard } from '@/lir-kit/api-panel';
import SettingsPage from '@/layouts/settings-page';

/**
 * Token untuk aplikasi yang memanggil aplikasi ini, dan webhook yang dipanggil aplikasi ini. Tiap kartu hanya tampil
 * bagi yang berhak di perusahaan aktif (hak "lir-kit.api" dan "lir-kit.webhooks").
 */
export default function Api() {
  return (
    <SettingsPage title={t('API & Webhook')} description={t('Sambungan dengan aplikasi lain.')}>
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <ApiTokensCard />
        <WebhooksCard />
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Api.layout = [] as never[];
