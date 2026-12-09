import { t } from '@/lir-kit/adapters';
import { QueueMonitor } from '@/lir-kit/queue-monitor';
import SettingsPage from '@/layouts/settings-page';

/** Pantauan antrean, job, dan tugas terjadwal, diperbarui langsung. */
export default function QueueMonitorPage() {
  return (
    <SettingsPage
      title={t('Antrean & Jadwal')}
      description={t('Worker, antrean, riwayat job, job gagal, dan tugas terjadwal, diperbarui langsung.')}
    >
      <QueueMonitor />
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
QueueMonitorPage.layout = [] as never[];
