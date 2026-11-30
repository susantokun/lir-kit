import { t } from '@/lir-kit/adapters';
import { LoginMethodCard } from '@/lir-kit/login-method-card';
import SettingsPage from '@/layouts/settings-page';

/** How people sign in: password, emailed code, or both, the rules for the code, and single sign-on. */
export default function LoginMethod() {
  return (
    <SettingsPage
      title={t('Metode Masuk')}
      description={t('Pilih cara pengguna masuk dan atur aturan kode sekali pakai.')}
    >
      <div className="lg:w-2/3 2xl:w-1/2">
        <LoginMethodCard />
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
LoginMethod.layout = [] as never[];
