import type { ReactNode } from 'react';
import { PageActionsSlot } from '@/lir-kit/layouts/page-actions';
import { PageHeader } from '@/lir-kit/layouts/page-header';
import AppLayout from '@/layouts/app-layout';

/**
 * Halaman dari folder menu (Akses, Pengaturan, Akun): bingkai aplikasi, header halaman (judul, satu baris bantuan,
 * dan tombol utama di kanan: lihat PageActions), dan lebar penuh untuk isi.
 */
export default function SettingsPage({
  title,
  description,
  children,
}: {
  title: string;
  description?: string;
  children: ReactNode;
}) {
  return (
    <AppLayout title={title}>
      <PageHeader
        title={title}
        description={description}
        actions={<PageActionsSlot />}
      />
      {children}
    </AppLayout>
  );
}
