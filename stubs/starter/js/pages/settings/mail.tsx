import { usePage } from '@inertiajs/react';
import { t } from '@/lir-kit/adapters';
import { LoginCodeEmailCard } from '@/lir-kit/login-code-email-card';
import { MailSettingsCard } from '@/lir-kit/mail-settings-card';
import SettingsPage from '@/layouts/settings-page';

/**
 * The sender email (SMTP) and the wording of the sign-in code email. A company other than the default one keeps its own
 * server here; the sign-in code email belongs to the whole application, so only the superadmin sees it.
 */
export default function Mail() {
  const { tenancy } = usePage<{ tenancy?: { platform?: boolean } | null }>().props;
  const platform = tenancy?.platform !== false;

  return (
    <SettingsPage
      title={t('Email')}
      description={platform ? t('Server pengirim, alamat pengirim, dan isi email kode masuk.') : t('Server dan alamat pengirim milik perusahaan ini.')}
    >
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <MailSettingsCard />
        {platform && <LoginCodeEmailCard />}
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Mail.layout = [] as never[];
