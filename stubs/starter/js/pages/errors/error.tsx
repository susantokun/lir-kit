import { usePage } from '@inertiajs/react';
import { ErrorPage, ErrorPanel, errorCopy } from '@/lir-kit/layouts/error-page';
import AppLayout from '@/layouts/app-layout';

/**
 * Halaman 403, 404, 419, 429, 500, dan 503 (`config('lir-kit.error_page')`): di dalam layout aplikasi bagi yang sudah
 * masuk, berdiri sendiri bagi tamu.
 */
export default function ErrorScreen({ status }: { status: number }) {
  const signedIn = !!usePage<{ auth?: { user?: unknown } }>().props.auth?.user;

  if (!signedIn) {
    return <ErrorPage status={status} />;
  }

  return (
    <AppLayout title={errorCopy(status).title}>
      <ErrorPanel status={status} />
    </AppLayout>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
ErrorScreen.layout = [] as never[];
