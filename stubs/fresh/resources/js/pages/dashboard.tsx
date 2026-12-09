import { usePage } from '@inertiajs/react';
import { t } from '@/lir-kit/adapters';
import { RecentActivityWidget, UsersSummary } from '@/lir-kit/dashboard-widgets';
import { PageHeader } from '@/lir-kit/layouts/page-header';
import { SystemStatusWidget } from '@/lir-kit/system-status-widget';
import AppLayout from '@/layouts/app-layout';

/**
 * Beranda bawaan: sapaan, jumlah pengguna, status sistem, dan aktivitas terbaru. Semua dari data nyata aplikasi ini, dan
 * tiap kartu hilang sendiri bagi yang tidak berhak melihatnya. Ganti dengan isi beranda aplikasi Anda.
 */
export default function Dashboard() {
  const { auth } = usePage<{ auth: { user: { name: string } | null } }>().props;

  return (
    <AppLayout title={t('Dashboard')}>
      <PageHeader title={t('Dashboard')} description={`${t('Selamat datang')}, ${auth.user?.name ?? ''}.`} />
      <UsersSummary />
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <RecentActivityWidget />
        <SystemStatusWidget />
      </div>
    </AppLayout>
  );
}

// Halaman ini membawa layoutnya sendiri.
Dashboard.layout = [] as never[];
