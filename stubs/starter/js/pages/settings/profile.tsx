import { usePage } from '@inertiajs/react';
import { useAccountFields } from '@/lir-kit/account-fields';
import { AccountInfoCard } from '@/lir-kit/account/account-info-card';
import { ProfileCard } from '@/lir-kit/account/profile-card';
import { t } from '@/lir-kit/adapters';
import type { ShellUser } from '@/lir-kit/shell/user-menu';
import { ACCOUNT } from '@/config/account';
import SettingsPage from '@/layouts/settings-page';

/**
 * Foto orangnya (POST dan DELETE ke ACCOUNT.avatar, rute milik aplikasi: simpan berkasnya, bagikan URL-nya sebagai
 * `auth.user.avatar`; tersembunyi bila null) dan detail akun. Endpoint-nya ada di config/account.ts.
 */
export default function Profile() {
  const { auth } = usePage<{ auth: { user: ShellUser | null } }>().props;
  const fields = useAccountFields();

  return (
    <SettingsPage
      title={t('Profil')}
      description={t('Data akun Anda.')}
    >
      <div className="grid gap-6 xl:grid-cols-3">
        <ProfileCard user={auth.user} username={fields.username} avatarUrl={ACCOUNT.avatar} />
        <div className="*:h-full xl:col-span-2">
          <AccountInfoCard user={auth.user} fields={fields} endpoint={ACCOUNT.profile} />
        </div>
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Profile.layout = [] as never[];
