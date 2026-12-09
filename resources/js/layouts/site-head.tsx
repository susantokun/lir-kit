import { Head, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

type Site = { name?: string | null; tagline?: string | null; logo?: string | null; favicon?: string | null };

/** URL penuh, karena og:image dan canonical tidak menerima alamat relatif. */
const absolute = (url: string) => (typeof window === 'undefined' ? url : new URL(url, window.location.origin).href);

/**
 * Favicon dari Pengaturan > Situs (atau milik perusahaan aktif). Ikon awal halaman diingat, agar kembali ke sana
 * setelah meninggalkan perusahaan yang punya ikon sendiri.
 */
function useFavicon(favicon: string | null) {
  useEffect(() => {
    const found = document.querySelector<HTMLLinkElement>('link[rel~="icon"]');

    if (!favicon) {
      if (found?.dataset.original !== undefined) {
        found.href = found.dataset.original;
      }

      return;
    }

    const link = found ?? document.head.appendChild(Object.assign(document.createElement('link'), { rel: 'icon' }));
    link.dataset.original ??= link.getAttribute('href') ?? '';
    link.href = favicon;
    link.removeAttribute('type');
  }, [favicon]);
}

/**
 * Isi <head> tiap halaman: judul, deskripsi, robots, canonical, Open Graph, dan favicon, dari Pengaturan > Situs
 * (prop bersama `site`). Halaman di balik login tidak diindeks mesin pencari; beri `indexable` untuk halaman publik
 * seperti halaman masuk.
 */
export function SiteHead({
  title,
  description,
  indexable = false,
}: {
  title: string;
  /** Pengganti deskripsi situs untuk halaman ini. */
  description?: string | null;
  indexable?: boolean;
}) {
  const { props, url } = usePage<{ site?: Site; name?: string }>();
  const site = props.site;
  const name = site?.name || props.name || '';
  const text = description || site?.tagline || name;
  const path = url.split(/[?#]/)[0];
  const canonical = typeof window === 'undefined' ? null : absolute(path);
  const heading = title && name ? `${title} - ${name}` : title || name;

  useFavicon(site?.favicon ?? null);

  return (
    <Head title={title}>
      {text && <meta head-key="description" name="description" content={text} />}
      <meta head-key="robots" name="robots" content={indexable ? 'index, follow' : 'noindex, nofollow'} />
      {canonical && <link head-key="canonical" rel="canonical" href={canonical} />}
      <meta head-key="og:type" property="og:type" content="website" />
      {name && <meta head-key="og:site_name" property="og:site_name" content={name} />}
      <meta head-key="og:title" property="og:title" content={heading} />
      {text && <meta head-key="og:description" property="og:description" content={text} />}
      {canonical && <meta head-key="og:url" property="og:url" content={canonical} />}
      {site?.logo && <meta head-key="og:image" property="og:image" content={absolute(site.logo)} />}
      <meta head-key="twitter:card" name="twitter:card" content="summary" />
    </Head>
  );
}
