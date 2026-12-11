import { Link, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, HomeIcon, RefreshCwIcon, SearchIcon } from 'lucide-react';
import { t } from '../adapters';
import { useDesign } from '../design';
import { BrandMark } from '../shell/brand-mark';
import { Button } from '../ui/button';
import { AuthDecoration } from './auth-decoration';
import { ENTER, enter } from './auth-split-layout';
import { SiteHead } from './site-head';

type Copy = { title: string; text: string; retry?: string };

/** Judul, penjelasan, dan (bila perlu) label tombol coba lagi untuk tiap status. */
export function errorCopy(status: number): Copy {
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
    case 419:
      return {
        title: t('Sesi berakhir'),
        text: t('Halaman terlalu lama dibiarkan terbuka. Muat ulang, lalu coba lagi.'),
        retry: t('Muat ulang'),
      };
    case 429:
      return {
        title: t('Terlalu banyak permintaan'),
        text: t('Anda mengirim terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar, lalu coba lagi.'),
        retry: t('Coba lagi'),
      };
    case 503:
      return {
        title: t('Sedang dalam perawatan'),
        text: t('Layanan sedang diperbarui dan akan segera kembali. Silakan coba beberapa saat lagi.'),
        retry: t('Coba lagi'),
      };
    default:
      return {
        title: t('Terjadi kesalahan'),
        text: t('Ada masalah di server. Coba lagi, dan hubungi admin bila terus berulang.'),
        retry: t('Coba lagi'),
      };
  }
}

/** Tombol Kembali, lalu Ke beranda atau Coba lagi/Muat ulang sesuai status. */
function ErrorActions({ status, home, className = '' }: { status: number; home: string; className?: string }) {
  const { retry } = errorCopy(status);
  const back = () => (window.history.length > 1 ? window.history.back() : window.location.assign(home));

  return (
    <div className={`flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row ${className}`}>
      <Button variant="outline" onClick={back}>
        <ArrowLeftIcon />
        {t('Kembali')}
      </Button>
      {retry ? (
        <Button onClick={() => window.location.reload()}>
          <RefreshCwIcon />
          {retry}
        </Button>
      ) : (
        <Button render={<Link href={home} />}>
          <HomeIcon />
          {t('Ke beranda')}
        </Button>
      )}
    </div>
  );
}

/** Angka status besar berwarna tema. */
function StatusNumber({ status, className }: { status: number; className: string }) {
  return (
    <span
      aria-hidden
      className={`block bg-linear-to-b from-primary to-primary/40 bg-clip-text leading-none font-bold tracking-tighter text-transparent tabular-nums ${ENTER} ${className}`}
      style={enter(80)}
    >
      {status}
    </span>
  );
}

/** Isi kartu halaman tamu: angka status, judul, penjelasan, dan tombol. */
function ErrorCard({ status, home, className }: { status: number; home: string; className: string }) {
  const { title, text } = errorCopy(status);

  return (
    <div className={`flex w-full max-w-lg flex-col items-center gap-6 text-center ${className}`}>
      <StatusNumber status={status} className="text-8xl sm:text-9xl" />

      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(160)}>
        <h1 className="text-xl font-semibold tracking-tight text-balance sm:text-2xl">{title}</h1>
        <p className="text-balance text-muted-foreground">{text}</p>
      </div>

      <ErrorActions status={status} home={home} className={ENTER} />
    </div>
  );
}

/**
 * Halaman error untuk tamu (403, 404, 419, 429, 500, 503), berdiri sendiri: nama dan logo dari Pengaturan > Situs,
 * latar dari Pengaturan > Desain. Bagi yang sudah masuk, halaman starter `errors/error` memakai `ErrorPanel` di dalam
 * layout aplikasi.
 */
export function ErrorPage({ status, home = '/' }: { status: number; home?: string }) {
  const design = useDesign();
  const { site } = usePage<{ site?: { name?: string | null; logo?: string | null } }>().props;

  return (
    <>
      <SiteHead title={errorCopy(status).title} />
      <main className="relative flex min-h-screen flex-col items-center justify-center gap-10 overflow-hidden bg-muted/40 p-6 py-16">
        <AuthDecoration variant={design.auth_background ?? 'dots'} onPage />

        {(site?.name || site?.logo) && (
          <Link href={home} className={`relative flex items-center gap-3 ${ENTER}`}>
            <BrandMark src={site?.logo} className="size-9" />
            {site?.name && <span className="text-lg font-semibold">{site.name}</span>}
          </Link>
        )}

        <ErrorCard status={status} home={home} className="relative rounded-2xl border bg-card px-6 py-8 shadow-lg sm:p-12" />
      </main>
    </>
  );
}

/** Membuka pencarian halaman milik header aplikasi (SearchDialog mendengarkan Ctrl/Cmd+K). */
const openSearch = () => window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, metaKey: true }));

/**
 * Isi halaman error di dalam layout aplikasi (sidebar dan header tetap), untuk yang sudah masuk: menyatu dengan area
 * konten, dengan alamat yang dibuka (404) dan jalan pintas ke pencarian halaman.
 */
export function ErrorPanel({ status, home = '/' }: { status: number; home?: string }) {
  const { url } = usePage();
  const { title, text } = errorCopy(status);
  const path = url.split(/[?#]/)[0];

  return (
    <div className="relative isolate flex min-h-[calc(100svh-9rem)] flex-col items-center justify-center overflow-hidden px-4 py-12 text-center">
      {/* Cahaya warna tema yang memudar sebelum tepi area konten, jadi tidak pernah terpotong menjadi kotak. */}
      <div
        aria-hidden
        className="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(closest-side_at_50%_42%,color-mix(in_oklab,var(--color-primary)_16%,transparent),transparent)]"
      />

      <div className="flex w-full max-w-xl flex-col items-center gap-6">
        <StatusNumber status={status} className="text-8xl sm:text-[10rem]" />

        <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(160)}>
          <h1 className="text-2xl font-semibold tracking-tight text-balance sm:text-3xl">{title}</h1>
          <p className="text-balance text-muted-foreground">{text}</p>
        </div>

        {status === 404 && path && (
          <code
            className={`max-w-full truncate rounded-md border bg-muted/60 px-2.5 py-1 font-mono text-xs text-muted-foreground ${ENTER}`}
            style={enter(200)}
            title={path}
          >
            {path}
          </code>
        )}

        <div className={`flex w-full flex-col items-center gap-4 ${ENTER}`} style={enter(240)}>
          <ErrorActions status={status} home={home} />
          <button
            type="button"
            onClick={openSearch}
            className="inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-foreground"
          >
            <SearchIcon className="size-4" />
            {t('Cari halaman')}
            <kbd className="hidden rounded border bg-muted px-1.5 py-0.5 font-mono text-[10px] font-medium sm:inline">Ctrl K</kbd>
          </button>
        </div>
      </div>
    </div>
  );
}
