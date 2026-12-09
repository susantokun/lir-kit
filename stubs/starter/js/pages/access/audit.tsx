import { AuditPanel } from '@/lir-kit/access/audit-panel';
import { t } from '@/lir-kit/adapters';
import SettingsPage from '@/layouts/settings-page';

/** Log Audit: jejak anti-ubah siapa melakukan apa. Butuh ability di config 'lir-kit.audit_ability'. */
export default function Audit() {
  return (
    <SettingsPage
      title={t('Log Audit')}
      description={t(
        'Siapa melakukan apa, kapan, dari mana, dan apa yang berubah. Catatan bersifat tambah-saja dan tidak dapat diubah.',
      )}
    >
      <AuditPanel />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Audit.layout = [] as never[];
