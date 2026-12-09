import { t } from '../adapters';

const ACTIONS: Record<string, () => string> = {
  masuk_otp: () => t('Masuk dengan kode email'),
  masuk_sso: () => t('Masuk dengan SSO'),
  ubah_sso: () => t('Ubah pengaturan SSO'),
  ubah_keamanan_sesi: () => t('Ubah keamanan sesi'),
  ubah_peringatan_masuk: () => t('Ubah peringatan masuk'),
  tambah_pengguna: () => t('Tambah pengguna'),
  ubah_pengguna: () => t('Ubah pengguna'),
  hapus_pengguna: () => t('Hapus pengguna'),
  undang_ulang_pengguna: () => t('Kirim ulang undangan'),
  kirim_tautan_kata_sandi: () => t('Kirim email reset kata sandi'),
  kirim_verifikasi_email: () => t('Kirim ulang email verifikasi'),
  tambah_peran: () => t('Tambah peran'),
  ubah_peran: () => t('Ubah peran'),
  hapus_peran: () => t('Hapus peran'),
  ubah_menu: () => t('Ubah menu'),
  reset_menu: () => t('Kembalikan menu ke bawaan'),
  ubah_metode_masuk: () => t('Ubah metode masuk'),
  ubah_pengaturan_email: () => t('Ubah pengaturan email'),
  ubah_template_email_kode: () => t('Ubah template email kode masuk'),
  reset_template_email_kode: () => t('Kembalikan template email kode masuk'),
  ubah_situs: () => t('Ubah pengaturan situs'),
  ubah_desain: () => t('Ubah desain'),
  ubah_halaman_masuk: () => t('Ubah isi halaman masuk'),
  aktivasi_license: () => t('Aktivasi license'),
  unggah_file_license: () => t('Unggah file license'),
  ekspor_audit: () => t('Ekspor log audit'),
  verifikasi_integritas: () => t('Verifikasi integritas log audit'),
  integritas_rusak: () => t('Integritas log audit bermasalah'),
  buat_token_api: () => t('Buat token API'),
  lihat_token_api: () => t('Lihat token API'),
  ubah_token_api: () => t('Ubah token API'),
  buat_ulang_token_api: () => t('Buat ulang token API'),
  cabut_token_api: () => t('Cabut token API'),
  tambah_webhook: () => t('Tambah webhook'),
  ubah_webhook: () => t('Ubah webhook'),
  hapus_webhook: () => t('Hapus webhook'),
  lihat_rahasia_webhook: () => t('Lihat rahasia webhook'),
  buat_ulang_rahasia_webhook: () => t('Buat ulang rahasia webhook'),
  ulang_job_gagal: () => t('Ulangi job gagal'),
  hapus_job_gagal: () => t('Hapus job gagal'),
  jalankan_jadwal: () => t('Jalankan tugas terjadwal'),
  nonaktifkan_jadwal: () => t('Nonaktifkan tugas terjadwal'),
  aktifkan_jadwal: () => t('Aktifkan tugas terjadwal'),
  ubah_integrasi: () => t('Ubah pengaturan integrasi'),
  minta_ganti_email: () => t('Minta ganti email'),
  batalkan_ganti_email: () => t('Batalkan ganti email'),
  ganti_email: () => t('Ganti email'),
  ubah_foto_pengguna: () => t('Ubah foto pengguna'),
  hapus_foto_pengguna: () => t('Hapus foto pengguna'),
  reset_kata_sandi_pengguna: () => t('Atur ulang kata sandi pengguna'),
  keluarkan_pengguna: () => t('Keluarkan pengguna dari perusahaan'),
  undang_anggota_perusahaan: () => t('Undang anggota perusahaan'),
  tambah_perusahaan: () => t('Tambah perusahaan'),
  ubah_perusahaan: () => t('Ubah perusahaan'),
  hapus_perusahaan: () => t('Hapus perusahaan'),
  ubah_identitas_perusahaan: () => t('Ubah identitas perusahaan'),
  ubah_anggota_perusahaan: () => t('Ubah anggota perusahaan'),
  hapus_anggota_perusahaan: () => t('Hapus anggota perusahaan'),
  batalkan_undangan_perusahaan: () => t('Batalkan undangan perusahaan'),
  terima_undangan_perusahaan: () => t('Terima undangan perusahaan'),
  ubah_langganan_perusahaan: () => t('Ubah langganan perusahaan'),
  ajukan_perpanjangan: () => t('Ajukan perpanjangan langganan'),
  uji_integrasi: () => t('Uji integrasi'),
};

const ENTITIES: Record<string, () => string> = {
  sesi: () => t('Sesi masuk'),
  user: () => t('Pengguna'),
  role: () => t('Peran'),
  menu: () => t('Menu'),
  login_method: () => t('Metode masuk'),
  email: () => t('Email'),
  site: () => t('Situs'),
  design: () => t('Desain'),
  license: () => t('License'),
  audit_log: () => t('Log audit'),
  queue: () => t('Antrean'),
  integrasi: () => t('Integrasi'),
  perusahaan: () => t('Perusahaan'),
  sistem: () => t('Sistem'),
};

const human = (code: string) => {
  const text = code.replace(/_/g, ' ');

  return text.charAt(0).toUpperCase() + text.slice(1);
};

/** Nama aksi audit yang mudah dibaca. Aksi milik aplikasi sendiri memakai kodenya yang dirapikan. */
export const actionLabel = (code: string): string =>
  ACTIONS[code]?.() ?? human(code);

export const entityLabel = (code: string): string =>
  ENTITIES[code]?.() ?? human(code);

export const outcomeLabel = (outcome: string): string =>
  ({ berhasil: t('Berhasil'), gagal: t('Gagal'), ditolak: t('Ditolak') })[
    outcome
  ] ?? outcome;

export const severityLabel = (level: string): string =>
  ({ kritis: t('Kritis'), peringatan: t('Peringatan'), info: t('Info') })[
    level
  ] ?? level;

export const OUTCOME_STYLE: Record<string, string> = {
  berhasil:
    'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
  gagal:
    'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400',
  ditolak: 'border-destructive/30 bg-destructive/10 text-destructive',
};
