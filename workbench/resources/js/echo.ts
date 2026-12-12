import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Playground: `window.Echo` yang didengar lonceng notifikasi kit (Laravel Reverb). Nilainya diberikan vite.config.ts
 * (playground tidak memakai berkas .env frontend), dan bisa ditimpa dari lingkungan sebelum `pnpm dev`.
 * Kosong = realtime mati di browser, lonceng memakai polling seperti proyek yang tidak menyalakannya.
 */
const reverb = import.meta.env.VITE_REVERB_APP_KEY
    ? {
          key: import.meta.env.VITE_REVERB_APP_KEY,
          host: import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
          port: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
          tls: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
      }
    : null;

if (reverb !== null) {
    (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
    (window as unknown as { Echo: unknown }).Echo = new Echo({
        broadcaster: 'reverb',
        key: reverb.key,
        wsHost: reverb.host,
        wsPort: reverb.port,
        wssPort: reverb.port,
        forceTLS: reverb.tls,
        enabledTransports: ['ws', 'wss'],
    });
}
