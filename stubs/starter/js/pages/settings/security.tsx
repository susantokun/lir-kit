import { usePage } from '@inertiajs/react';
import { PasswordCard } from '@/lir-kit/account/password-card';
import { TwoFactorCard, type TwoFactor } from '@/lir-kit/account/two-factor-card';
import { t } from '@/lir-kit/adapters';
import { OwnLoginHistory } from '@/lir-kit/login-history';
import { ACCOUNT } from '@/config/account';
import SettingsPage from '@/layouts/settings-page';

/** Mengganti kata sandi (endpoint-nya di config/account.ts) dan mengelola verifikasi dua langkah. */
export default function Security() {
  const { twoFactor } = usePage<{ twoFactor?: TwoFactor }>().props;

  return (
    <SettingsPage
      title={t('Keamanan')}
      description={t('Kata sandi dan verifikasi dua langkah.')}
    >
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <PasswordCard endpoint={ACCOUNT.password} />
        <TwoFactorCard twoFactor={twoFactor ?? { enabled: false, pending: false }} />
      </div>
      <OwnLoginHistory />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Security.layout = [] as never[];
