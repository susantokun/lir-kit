import { t } from '@/lir-kit/adapters';
import { LoginMethodCard } from '@/lir-kit/login-method-card';
import { SessionPolicyCard } from '@/lir-kit/session-policy-card';
import { SsoSettingsCard } from '@/lir-kit/sso-settings-card';
import SettingsPage from '@/layouts/settings-page';

/** How people sign in: password, emailed code, or both, the rules for the code, and single sign-on. */
export default function LoginMethod() {
  return (
    <SettingsPage
      title={t('Metode Masuk')}
      description={t('Pilih cara pengguna masuk dan atur aturan kode sekali pakai.')}
    >
      {/* Berdampingan bila cukup lebar; lebar area isi yang menentukan, bukan lebar layar. */}
      <div className="@container w-full">
        <div className="grid items-start gap-6 @4xl:grid-cols-2">
          <div className="flex flex-col gap-6">
            <LoginMethodCard />
            <SessionPolicyCard />
          </div>
          <SsoSettingsCard />
        </div>
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
LoginMethod.layout = [] as never[];
