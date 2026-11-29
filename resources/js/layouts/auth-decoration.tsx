const BASE = 'pointer-events-none absolute';

/**
 * The background of the sign-in pages: dots with soft glows (the default), a grid, larger glows ("aurora"), or
 * nothing. On the branded panel it draws in the panel's text color; `onPage` is for the plain page behind a
 * centered form, where it draws in the main color.
 */
export function AuthDecoration({
  variant,
  onPage = false,
}: {
  variant: string;
  onPage?: boolean;
}) {
  if (variant === 'plain') {
    return null;
  }

  const ink = onPage ? 'text-primary' : '';
  const glow = onPage ? 'bg-primary/20' : 'bg-white/15';
  const shade = onPage ? 'bg-primary/15' : 'bg-black/20';

  if (variant === 'grid') {
    return (
      <div
        aria-hidden
        className={`${BASE} inset-0 [background-image:linear-gradient(currentColor_1px,transparent_1px),linear-gradient(90deg,currentColor_1px,transparent_1px)] [background-size:44px_44px] [mask-image:radial-gradient(ellipse_at_center,black_30%,transparent_80%)] opacity-15 ${ink}`}
      />
    );
  }

  if (variant === 'aurora') {
    return (
      <>
        <div
          aria-hidden
          className={`animate-float-slow ${BASE} -top-40 -right-24 size-[34rem] rounded-full blur-3xl ${onPage ? 'bg-primary/30' : 'bg-white/30'}`}
        />
        <div
          aria-hidden
          className={`animate-float-slower ${BASE} -bottom-40 -left-32 size-[36rem] rounded-full blur-3xl ${shade}`}
        />
        <div
          aria-hidden
          className={`animate-float-slower ${BASE} top-1/3 left-1/4 size-72 rounded-full blur-3xl ${glow}`}
        />
      </>
    );
  }

  return (
    <>
      <div
        aria-hidden
        className={`${BASE} inset-0 [background-image:radial-gradient(currentColor_1px,transparent_1px)] [background-size:22px_22px] opacity-15 ${ink}`}
      />
      <div
        aria-hidden
        className={`animate-float-slow ${BASE} -top-24 -right-16 size-96 rounded-full blur-3xl ${glow}`}
      />
      <div
        aria-hidden
        className={`animate-float-slower ${BASE} -bottom-32 -left-20 size-[28rem] rounded-full blur-3xl ${shade}`}
      />
    </>
  );
}
