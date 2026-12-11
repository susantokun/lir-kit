import { Link, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, HomeIcon, RefreshCwIcon } from 'lucide-react';
import { t } from '../adapters';
import { useDesign } from '../design';
import { BrandMark } from '../shell/brand-mark';
import { Button } from '../ui/button';
import { AuthDecoration } from './auth-decoration';
import { ENTER, enter } from './auth-split-layout';
import { SiteHead } from './site-head';

type Copy = { title: string; text: string; retry?: boolean };

function copyFor(status: number): Copy {
  switch (status) {
    case 403:
      return {
        title: t('Akses ditolak'),
        text: t('Anda tidak punya izin untuk membuka halaman ini. Hubungi admin bila Anda merasa seharusnya bisa.'),
      };
    case 404:
      return {
        title: t('Halaman tidak ditemukan'),
        text: t('Alamat yang Anda buka tidak ada atau sudah dipindahkan. Periksa lagi alamatnya, atau kembali ke beranda.'),
      };
    case 429:
      return {
        title: t('Terlalu banyak permintaan'),
        text: t('Anda mengirim terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar, lalu coba lagi.'),
        retry: true,
      };
    case 503:
      return {
        title: t('Sedang dalam perawatan'),
        text: t('Layanan sedang diperbarui dan akan segera kembali. Silakan coba beberapa saat lagi.'),
        retry: true,
      };
    default:
      return { title: t('Terjadi kesalahan'), text: t('Permintaan tidak dapat diproses.'), retry: true };
  }
}

/**
 * Halaman error bermerek (403, 404, 429, 503): nama dan logo dari Pengaturan > Situs, latar dari Pengaturan > Desain.
 * Dipakai halaman starter `errors/error`; kit merendernya lewat `config('lir-kit.error_page')`.
 */
export function ErrorPage({ status, home = '/' }: { status: number; home?: string }) {
  const design = useDesign();
  const { site } = usePage<{ site?: { name?: string | null; logo?: string | null } }>().props;
  const { title, text, retry } = copyFor(status);
  const back = () => (window.history.length > 1 ? window.history.back() : window.location.assign(home));

  return (
    <>
      <SiteHead title={title} />
      <main className="relative flex min-h-screen flex-col items-center justify-center gap-10 overflow-hidden bg-muted/40 p-6 py-16">
        <AuthDecoration variant={design.auth_background ?? 'dots'} onPage />

        {(site?.name || site?.logo) && (
          <Link href={home} className={`relative flex items-center gap-3 ${ENTER}`}>
            <BrandMark src={site?.logo} className="size-9" />
            {site?.name && <span className="text-lg font-semibold">{site.name}</span>}
          </Link>
        )}

        <div className="relative flex w-full max-w-lg flex-col items-center gap-6 rounded-2xl border bg-card px-6 py-8 text-center shadow-lg sm:p-12">
          <span
            aria-hidden
            className={`block bg-linear-to-b from-primary to-primary/40 bg-clip-text text-8xl leading-none font-bold tracking-tighter text-transparent tabular-nums sm:text-9xl ${ENTER}`}
            style={enter(80)}
          >
            {status}
          </span>

          <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(160)}>
            <h1 className="text-xl font-semibold tracking-tight text-balance sm:text-2xl">{title}</h1>
            <p className="text-balance text-muted-foreground">{text}</p>
          </div>

          <div className={`flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row ${ENTER}`} style={enter(240)}>
            <Button variant="outline" onClick={back}>
              <ArrowLeftIcon />
              {t('Kembali')}
            </Button>
            {retry ? (
              <Button onClick={() => window.location.reload()}>
                <RefreshCwIcon />
                {t('Coba lagi')}
              </Button>
            ) : (
              <Button render={<Link href={home} />}>
                <HomeIcon />
                {t('Ke beranda')}
              </Button>
            )}
          </div>
        </div>
      </main>
    </>
  );
}
