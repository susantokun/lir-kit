import { t } from '@/lir-kit/adapters';
import { ApiTokensCard, WebhooksCard } from '@/lir-kit/api-panel';
import SettingsPage from '@/layouts/settings-page';

/**
 * Tokens for applications that call this one, and the webhooks this one calls. Each card shows only while its part is
 * switched on (LIR_API, LIR_WEBHOOKS).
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
