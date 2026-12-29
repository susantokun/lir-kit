import { usePage } from '@inertiajs/react';
import { CircleCheckIcon, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { MENU_ICONS } from '../menu-icons';
import { BrandMark } from '../shell/brand-mark';
import { LanguageSwitch } from '../shell/language';
import { SwitchConfirm } from '../shell/switch-confirm';
import { useDesign } from '../design';
import '../form.css';
import { AuthDecoration } from './auth-decoration';
import { AuthFormBar, authScreenPanel, AuthScreen, hasAuthScreen } from './auth-editor';
import { CornerMarks } from './auth-terminal';
import { SiteHead } from './site-head';

/** Animasi masuk untuk tiap blok halaman auth; beri jeda bertambah lewat enter(). */
export const enter = (delay: number) => ({ animationDelay: `${delay}ms` });
export const ENTER =
  'motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-bottom-3 motion-safe:duration-700 motion-safe:fill-mode-backwards';

/**
 * Isi panel kiri bermerek: judul, tagline, beberapa poin unggulan, dan baris penutup. Nama dan logo dari
 * Pengaturan > Situs (prop bersama `site`) menggantikan `name` dan `logo`, dengan "Deskripsi singkat" di bawah nama.
 * Teks dari Pengaturan > Desain (`site.auth`) menggantikan `headline`, `tagline`, `points`, dan `footer`; nilai ini
 * hanya pengganti untuk yang dikosongkan di sana.
 */
export type AuthBrand = {
  name: string;
  logo?: string | null;
  headline: string;
  tagline?: string;
  points?: { icon: LucideIcon; text: string }[];
  footer?: string;
};

/**
 * Bingkai halaman masuk: panel bermerek di samping form (tersembunyi di layar kecil, merek pindah ke atas form),
 * atau form sendirian di tengah, sesuai Pengaturan > Desain. Semua halaman auth starter memakainya.
 */
export function AuthSplitLayout({
  brand,
  title,
  indexable = false,
  children,
}: {
  brand: AuthBrand;
  /** Judul tab browser. */
  title: string;
  /** Boleh diindeks mesin pencari, mis. halaman masuk; halaman auth lain tidak. */
  indexable?: boolean;
  children: ReactNode;
}) {
  // Desain dari Pengaturan > Desain (bagian dari prop bersama `site`).
  const design = useDesign();
  const centered = design.auth_layout === 'centered';
  const reversed = design.auth_layout === 'split-right';
  const background = design.auth_background ?? 'dots';
  // Latar "Hujan kode", "Editor kode", dan "Editor ABAP": panel berisi layar kerja yang menampilkan poin unggulan.
  const screen = hasAuthScreen(background);
  const terminal = background === 'binary';
  // Identitas dari Pengaturan > Situs didahulukan, seperti sidebar; nilai brand mengisi yang kosong.
  const { site } = usePage<{
    site?: {
      name?: string | null;
      tagline?: string | null;
      logo?: string | null;
      auth?: {
        headline?: string | null;
        tagline?: string | null;
        points?: { icon: string | null; text: string }[];
        footer?: string | null;
      };
    };
  }>().props;
  const name = site?.name || brand.name;
  const logo = site?.logo || brand.logo;
  const description = site?.tagline || null;
  const saved = site?.auth;
  const headline = saved?.headline || brand.headline;
  const tagline = saved?.tagline || brand.tagline;
  const footer = saved?.footer || brand.footer;
  const points = saved?.points?.length
    ? saved.points.map(({ icon, text }) => ({ icon: (icon && MENU_ICONS[icon]) || CircleCheckIcon, text }))
    : (brand.points ?? []);
  // Nama dengan deskripsi singkat di bawahnya, seperti di atas sidebar.
  const identity = (mark: string, inverted = false) => (
    <div className={`flex items-center gap-3 ${ENTER}`}>
      <BrandMark src={logo} className={inverted ? `${mark} bg-primary-foreground text-primary` : mark} />
      <div className="flex min-w-0 flex-col">
        <span className="text-lg leading-tight font-semibold">{name}</span>
        {description && (
          <span className={`text-sm leading-snug ${inverted ? 'text-primary-foreground/70' : 'text-muted-foreground'}`}>
            {description}
          </span>
        )}
      </div>
    </div>
  );

  if (centered) {
    return (
      <>
        <SiteHead title={title} description={description || tagline} indexable={indexable} />
        <main className="relative flex min-h-screen flex-col items-center justify-center gap-6 overflow-hidden bg-muted/40 p-4 py-16 sm:p-10 sm:py-16">
          <AuthDecoration variant={background} onPage />
          <LanguageSwitch className="absolute top-3 right-3" />
          <SwitchConfirm />
          <div className="relative">{identity('size-9')}</div>
          <div className="relative flex w-full max-w-md flex-col gap-7 rounded-2xl border bg-card p-7 shadow-lg sm:p-9">
            {children}
          </div>
          {tagline && (
            <p className="relative max-w-md text-center text-sm text-muted-foreground">
              {tagline}
            </p>
          )}
        </main>
      </>
    );
  }

  return (
    <>
      <SiteHead title={title} description={description || tagline} indexable={indexable} />
      <div className="grid min-h-screen lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
        <aside
          className={cn(
            'relative hidden overflow-hidden bg-primary p-12 text-primary-foreground lg:flex lg:flex-col lg:justify-between',
            reversed && 'lg:order-last',
            screen && 'gap-8',
            terminal && 'border-primary-foreground/25 lg:border-r',
            terminal && reversed && 'lg:border-r-0 lg:border-l',
          )}
          style={authScreenPanel(background, design.color)}
        >
          <AuthDecoration variant={background} />

          <div className="relative">{identity('size-9', true)}</div>

          <div className="relative flex max-w-lg flex-col gap-8">
            <div className={`flex flex-col gap-3 ${ENTER}`} style={enter(120)}>
              <h2 className={cn('text-4xl leading-tight font-semibold', terminal && '[text-shadow:0_0_24px_color-mix(in_oklab,currentColor_55%,transparent)]')}>
                {headline}
              </h2>
              {tagline && (
                <p className="text-base text-primary-foreground/75">
                  {tagline}
                </p>
              )}
            </div>
            {screen && (
              <div className={ENTER} style={enter(280)}>
                <AuthScreen background={background} name={name} points={points.map(({ text }) => text)} />
              </div>
            )}
            {!screen && points.length > 0 && (
              <ul className="flex flex-col gap-4">
                {points.map(({ icon: Icon, text }, i) => (
                  <li
                    key={text}
                    className={`flex items-center gap-3 text-sm ${ENTER}`}
                    style={enter(280 + i * 120)}
                  >
                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary-foreground/15 ring-1 ring-primary-foreground/20">
                      <Icon className="size-4" />
                    </span>
                    {text}
                  </li>
                ))}
              </ul>
            )}
          </div>

          <p
            className={`relative text-xs text-primary-foreground/60 ${ENTER}`}
            style={enter(700)}
          >
            {footer}
          </p>
        </aside>

        <main className="relative flex items-center justify-center bg-muted/40 p-4 py-16 sm:p-10 sm:py-16 lg:bg-background">
          {/* Di layar kecil panelnya tersembunyi, jadi latarnya pindah ke belakang form. */}
          {screen && (
            <div aria-hidden className="absolute inset-0 overflow-hidden lg:hidden">
              <AuthDecoration variant={background} onPage />
            </div>
          )}
          <LanguageSwitch className="absolute top-3 right-3" />
          <SwitchConfirm />
          <div
            className={cn(
              'relative flex w-full max-w-md flex-col gap-7 rounded-2xl border bg-card p-7 shadow-sm sm:p-9',
              terminal && 'rounded-none lg:bg-card/60 lg:shadow-[0_0_60px_-30px_var(--primary)]',
              screen && !terminal && 'overflow-hidden rounded-lg shadow-lg',
              !screen && 'lg:max-w-sm lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none',
            )}
          >
            {terminal && <CornerMarks />}
            {screen && !terminal && (
              <div className="-mx-7 -mt-7 sm:-mx-9 sm:-mt-9">
                <AuthFormBar background={background} title={title} />
              </div>
            )}
            <div className="lg:hidden">{identity('size-9')}</div>
            {children}
          </div>
        </main>
      </div>
    </>
  );
}
