import { ErrorPage } from '@/lir-kit/layouts/error-page';

/** Halaman 403, 404, 429, dan 503 untuk halaman web (`config('lir-kit.error_page')`). */
export default function ErrorScreen({ status }: { status: number }) {
  return <ErrorPage status={status} />;
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
ErrorScreen.layout = [] as never[];
