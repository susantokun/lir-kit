import { usePage } from '@inertiajs/react';
import { CircleCheckIcon, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { t } from './adapters';
import type { AuthPageForm } from './auth-page-fields';
import { useDesign } from './design';
import { AuthDecoration } from './layouts/auth-decoration';
import { AuthScreen, authScreenPanel, hasAuthScreen } from './layouts/auth-editor';
import type { AuthBrand } from './layouts/auth-split-layout';
import { MENU_ICONS } from './menu-icons';
import { PreviewCard } from './preview';
import { BrandMark } from './shell/brand-mark';

/** Form halaman masuk, digambar sebagai blok. */
function FormSketch({ className }: { className?: string }) {
  return (
    <div aria-hidden className={cn('flex w-full flex-col gap-2.5', className)}>
      <div className="h-2.5 w-2/5 rounded-full bg-foreground/70" />
      <div className="mb-1 h-1.5 w-3/5 rounded-full bg-muted-foreground/40" />
      <div className="h-6 rounded-md border bg-background" />
      <div className="h-6 rounded-md border bg-background" />
      <div data-slot="button" className="h-6 rounded-md bg-primary" />
    </div>
  );
}

/**
 * Halaman masuk versi kecil, seperti digambar AuthSplitLayout dengan pilihan ini: tata letak, latar, identitas dari
 * Pengaturan > Situs, dan teks yang sedang diketik. Kolom kosong menampilkan milik `brand` bila diberikan.
 */
export function AuthPagePreview({
  form,
  brand,
  layout,
  background,
}: {
  form: AuthPageForm;
  brand?: AuthBrand;
  layout: string | null;
  background: string | null;
}) {
  const { site } = usePage<{
    site?: { name?: string | null; tagline?: string | null; logo?: string | null };
  }>().props;
  const name = site?.name || brand?.name || t('Aplikasi');
  const logo = site?.logo || brand?.logo;
  const description = site?.tagline || null;
  const centered = layout === 'centered';
  const variant = background ?? 'dots';
  const screen = hasAuthScreen(variant);
  const { color } = useDesign();
  const unknown = <span className="italic opacity-70">{t('Teks bawaan aplikasi')}</span>;

  const headline = form.headline.trim() || brand?.headline || unknown;
  const tagline = form.tagline.trim() || brand?.tagline;
  const footer = form.footer.trim() || brand?.footer;
  const typed = form.points.filter((point) => point.text.trim() !== '');
  const points: { icon: LucideIcon; text: string }[] = typed.length
    ? typed.map(({ icon, text }) => ({ icon: (icon && MENU_ICONS[icon]) || CircleCheckIcon, text }))
    : (brand?.points ?? []);

  const identity = (inverted: boolean) => (
    <div className="flex items-center gap-2">
      <BrandMark src={logo} className={cn('size-6 rounded-md', inverted && 'bg-primary-foreground text-primary')} />
      <div className="grid min-w-0 leading-tight">
        <span className="truncate text-xs font-semibold">{name}</span>
        {description && (
          <span className={cn('truncate text-[0.6rem]', inverted ? 'text-primary-foreground/70' : 'text-muted-foreground')}>
            {description}
          </span>
        )}
      </div>
    </div>
  );

  return (
    <PreviewCard
      title={t('Tampilan halaman masuk')}
      description={t('Berubah selagi Anda memilih dan mengetik, sebelum disimpan.')}
    >
      <div className="overflow-hidden rounded-xl border bg-background shadow-sm">
        {centered ? (
          <div className="relative flex min-h-80 flex-col items-center justify-center gap-3 overflow-hidden bg-muted/40 p-6">
            <AuthDecoration variant={variant} onPage />
            <div className="relative">{identity(false)}</div>
            <div className="relative w-3/5 rounded-xl border bg-card p-4 shadow-md">
              <FormSketch />
            </div>
            {tagline && <p className="relative max-w-[60%] text-center text-[0.65rem] text-muted-foreground">{tagline}</p>}
          </div>
        ) : (
          <div className="grid min-h-80 grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
            <div
              className={cn(
                'relative flex flex-col justify-between gap-4 overflow-hidden bg-primary p-5 text-primary-foreground',
                layout === 'split-right' && 'order-last',
              )}
              style={authScreenPanel(variant, color)}
            >
              <AuthDecoration variant={variant} />
              <div className="relative">{identity(true)}</div>
              <div className="relative flex flex-col gap-3">
                <div className="flex flex-col gap-1">
                  <p className="text-base leading-snug font-semibold">{headline}</p>
                  {tagline && <p className="text-[0.65rem] text-primary-foreground/75">{tagline}</p>}
                </div>
                {screen && <AuthScreen compact background={variant} name={name} points={points.map(({ text }) => text)} />}
                {!screen && points.length > 0 && (
                  <ul className="flex flex-col gap-1.5">
                    {points.map(({ icon: Icon, text }, index) => (
                      <li key={index} className="flex items-center gap-1.5 text-[0.65rem]">
                        <span className="flex size-4 shrink-0 items-center justify-center rounded bg-primary-foreground/15 ring-1 ring-primary-foreground/20">
                          <Icon className="size-2.5" />
                        </span>
                        <span className="leading-snug">{text}</span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
              <p className="relative text-[0.6rem] text-primary-foreground/60">{footer}</p>
            </div>
            <div className="flex items-center justify-center p-6">
              <FormSketch className="max-w-40" />
            </div>
          </div>
        )}
      </div>
      <p className="text-xs text-muted-foreground">
        {t('Berlaku di semua halaman masuk: masuk, lupa dan atur ulang kata sandi, konfirmasi kata sandi, verifikasi dua langkah, dan verifikasi email. Di layar kecil hanya nama dan deskripsi singkat yang tampil.')}
      </p>
    </PreviewCard>
  );
}
