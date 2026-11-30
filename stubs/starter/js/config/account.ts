/**
 * Where the account pages (Profil and Keamanan) send their forms. The values below are Fortify's own routes;
 * `php artisan lir-kit:install --starter` rewrites them when your app has the Laravel React starter kit's routes.
 */
export const ACCOUNT: {
  /** Name and email. */
  profile: { method: 'put' | 'patch'; url: string };
  password: { method: 'put' | 'patch'; url: string };
  /** Your own route for the profile photo (POST to upload, DELETE to remove); null hides the photo card. */
  avatar: string | null;
} = {
  profile: { method: 'put', url: '/user/profile-information' },
  password: { method: 'put', url: '/user/password' },
  avatar: '/profile/avatar',
};
