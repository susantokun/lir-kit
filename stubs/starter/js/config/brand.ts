import { HistoryIcon, ScaleIcon, ShieldCheckIcon } from 'lucide-react';
import type { AuthBrand } from '@/lir-kit/layouts/auth-split-layout';
import { t } from '@/lir-kit/adapters';

/** Nama aplikasi. Sidebar dan halaman masuk memakai nama dari Pengaturan > Situs bila ada. */
export const APP_NAME = 'LIR-KIT';

/** Satu baris di bawah nama di sidebar, sampai ada deskripsi singkat di Pengaturan > Situs. */
export const APP_SUBTITLE = t('Starter kit');

/**
 * Panel kiri halaman masuk, sampai teksnya disimpan di Pengaturan > Desain (kolom yang dikosongkan di sana memakai
 * yang di sini). Nama dan logo mengalah pada yang disimpan di Pengaturan > Situs.
 */
export const authBrand: AuthBrand = {
  name: APP_NAME,
  headline: t('Mulai proyek Laravel dengan tampilan yang sudah jadi.'),
  tagline: t('Masuk, menu, dan pengaturan siap pakai.'),
  points: [
    { icon: ShieldCheckIcon, text: t('Masuk dengan kata sandi atau kode email') },
    { icon: ScaleIcon, text: t('Menu sidebar yang bisa diatur per pengguna') },
    { icon: HistoryIcon, text: t('Tampilan terang dan gelap, nyaman di ponsel') },
  ],
  footer: t('Ubah teks ini di Pengaturan > Desain.'),
};
