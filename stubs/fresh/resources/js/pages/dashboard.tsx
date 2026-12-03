import { usePage } from '@inertiajs/react';
import { t } from '@/lir-kit/adapters';
import AppLayout from '@/layouts/app-layout';

export default function Dashboard() {
  const { auth } = usePage<{ auth: { user: { name: string } | null } }>().props;

  return (
    <AppLayout title={t('Dashboard')}>
      <p className="text-muted-foreground">
        {t('Selamat datang')}, {auth.user?.name}.
      </p>
    </AppLayout>
  );
}

// Halaman ini membawa layoutnya sendiri.
Dashboard.layout = [] as never[];
