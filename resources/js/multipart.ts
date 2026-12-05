import { ApiError, KIT_API } from './adapters';

const xsrf = () => {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

  return match ? decodeURIComponent(match[1]) : '';
};

/** The settings routes of the kit take JSON; pictures need multipart, so those post a form. */
export async function postForm<T>(path: string, form: FormData): Promise<T> {
  const response = await fetch(`${KIT_API}${path}`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
    body: form,
  });
  const data = (await response.json().catch(() => ({}))) as {
    message?: string;
    errors?: Record<string, string[]>;
  };

  if (!response.ok) {
    throw new ApiError(data.message ?? `HTTP ${response.status}`, response.status, data.errors);
  }

  return data as T;
}
