import { Head, usePage } from '@inertiajs/react';
import { CircleCheckIcon, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { MENU_ICONS } from '../menu-icons';
import { BrandMark } from '../shell/brand-mark';
import { LanguageSwitch } from '../shell/language';
import { SwitchConfirm } from '../shell/switch-confirm';
import { useDesign } from '../design';
import '../form.css';
import { AuthDecoration } from './auth-decoration';

/** Entrance animation for each block of an auth page; give blocks a growing delay with enter(). */
export const enter = (delay: number) => ({ animationDelay: `${delay}ms` });
export const ENTER =
  'motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-bottom-3 motion-safe:duration-700 motion-safe:fill-mode-backwards';

/**
 * What the branded left panel says: a headline, a tagline, a few selling points, and a closing line. The name and logo
 * of Pengaturan > Situs (the shared prop `site`) are shown in place of `name` and `logo`, with its "Deskripsi singkat"
 * under the name. The words saved under Pengaturan > Desain (`site.auth`) are shown in place of `headline`,
 * `tagline`, `points`, and `footer`; these stand in for whatever was left empty there.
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
 * The sign-in frame: a branded panel beside the form (hidden on small screens, where the brand sits above the form),
 * or the form alone in the middle, as chosen in Pengaturan > Desain. Every auth page of the starter uses it, so the
 * whole flow looks the same.
 */
export function AuthSplitLayout({
  brand,
  title,
  children,
}: {
  brand: AuthBrand;
  /** The browser tab title. */
  title: string;
  children: ReactNode;
}) {
  // The design chosen in Pengaturan > Desain (part of the shared prop `site`).
  const design = useDesign();
  const centered = design.auth_layout === 'centered';
  const reversed = design.auth_layout === 'split-right';
  const background = design.auth_background ?? 'dots';
  // The identity saved in Pengaturan > Situs comes first, like the sidebar; the brand's own values stand in for what is missing.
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
  // The name with the short description under it, as at the top of the sidebar.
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
        <Head title={title} />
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
      <Head title={title} />
      <div className="grid min-h-screen lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
        <aside
          className={`relative hidden overflow-hidden bg-primary p-12 text-primary-foreground lg:flex lg:flex-col lg:justify-between ${reversed ? 'lg:order-last' : ''}`}
        >
          <AuthDecoration variant={background} />

          <div className="relative">{identity('size-9', true)}</div>

          <div className="relative flex max-w-lg flex-col gap-8">
            <div className={`flex flex-col gap-3 ${ENTER}`} style={enter(120)}>
              <h2 className="text-4xl leading-tight font-semibold">
                {headline}
              </h2>
              {tagline && (
                <p className="text-base text-primary-foreground/75">
                  {tagline}
                </p>
              )}
            </div>
            {points.length > 0 && (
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
          <LanguageSwitch className="absolute top-3 right-3" />
          <SwitchConfirm />
          <div className="flex w-full max-w-md flex-col gap-7 rounded-2xl border bg-card p-7 shadow-sm sm:p-9 lg:max-w-sm lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none">
            <div className="lg:hidden">{identity('size-9')}</div>
            {children}
          </div>
        </main>
      </div>
    </>
  );
}
