import { usePage } from '@inertiajs/react';
import { t } from '@/lir-kit/adapters';
import { LoginCodeEmailCard } from '@/lir-kit/login-code-email-card';
import { MailSettingsCard } from '@/lir-kit/mail-settings-card';
import SettingsPage from '@/layouts/settings-page';

/**
 * Email pengirim (SMTP) dan teks email kode masuk. Perusahaan selain default menyimpan servernya sendiri di sini;
 * email kode masuk milik seluruh aplikasi, jadi hanya superadmin yang melihatnya.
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
