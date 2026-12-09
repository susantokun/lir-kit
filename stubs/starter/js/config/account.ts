/**
 * Tujuan form halaman akun (Profil dan Keamanan). Nilai di bawah adalah rute bawaan Fortify;
 * `php artisan lir-kit:install --starter` menulis ulang bila aplikasi memakai rute starter kit React Laravel.
 */
export const ACCOUNT: {
  /** Nama dan email. */
  profile: { method: 'put' | 'patch'; url: string };
  password: { method: 'put' | 'patch'; url: string };
  /** Rute Anda untuk foto profil (POST untuk unggah, DELETE untuk hapus); null menyembunyikan kartu foto. */
  avatar: string | null;
} = {
  profile: { method: 'put', url: '/user/profile-information' },
  password: { method: 'put', url: '/user/password' },
  avatar: '/profile/avatar',
};
