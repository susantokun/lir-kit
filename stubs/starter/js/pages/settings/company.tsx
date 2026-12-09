import { usePage } from '@inertiajs/react';
import { CompanyPanel } from '@/lir-kit/tenants/company-panel';
import { t } from '@/lir-kit/adapters';
import SettingsPage from '@/layouts/settings-page';

/** Satu perusahaan (/settings/companies/{slug}): nama, anggota, undangan, dan langganannya. */
export default function CompanyDetail() {
  const slug = usePage().url.split('?')[0].split('/').filter(Boolean).pop() ?? '';

  return (
    <SettingsPage title={t('Perusahaan')} description={t('Nama, anggota, dan undangan perusahaan ini.')}>
      <CompanyPanel key={slug} slug={slug} />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
CompanyDetail.layout = [] as never[];
