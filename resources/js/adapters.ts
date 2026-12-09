/**
 * Satu-satunya tempat berkas React kit menyentuh aplikasi Anda. Ubah berkas ini untuk memasang fungsi terjemahan,
 * toast, dan klien HTTP sendiri; berkas lain di resources/js/lir-kit tidak perlu diubah.
 */
import { translate } from './i18n';
import { showToast } from './toast';

/** Path dasar rute pengaturan kit (config 'lir-kit.routes.api_prefix'). */
export const KIT_API = '/lir-kit';

/**
 * Teks ditulis dalam Bahasa Indonesia dan mengikuti bahasa di i18n.ts; ganti dengan i18n sendiri bila ada.
 * Placeholder berbentuk {name}.
 */
export function t(
  text: string,
  vars?: Record<string, string | number | null | undefined>,
): string {
  const translated = translate(text);

  if (!vars) {
    return translated;
  }

  return translated.replace(/\{(\w+)\}/g, (_, name: string) =>
    vars[name] === undefined || vars[name] === null ? '' : String(vars[name]),
  );
}

/** Menampilkan toast milik kit. Ganti dengan milik Anda bila ada, mis. toast.error / toast.success dari sonner. */
export function notify(message: string, isError = false): void {
  showToast(message, {
    isError,
    title: isError ? t('Gagal') : t('Berhasil'),
    closeLabel: t('Tutup'),
  });
}

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors?: Record<string, string[]>,
  ) {
    super(message);
  }
}

function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

  return match ? decodeURIComponent(match[1]) : '';
}

/** Memanggil rute pengaturan kit (JSON masuk, JSON keluar). Melempar ApiError berisi pesan dari server. */
export async function api<T = unknown>(
  url: string,
  options: { method?: string; body?: unknown } = {},
): Promise<T> {
  const response = await fetch(`${KIT_API}${url}`, {
    method: options.method ?? (options.body ? 'POST' : 'GET'),
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-XSRF-TOKEN': xsrfToken(),
      ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    },
    body: options.body ? JSON.stringify(options.body) : undefined,
  });
  const data = (await response.json().catch(() => ({}))) as {
    message?: string;
    errors?: Record<string, string[]>;
  };

  if (!response.ok) {
    throw new ApiError(
      data.message || `HTTP ${response.status}`,
      response.status,
      data.errors,
    );
  }

  return data as T;
}
