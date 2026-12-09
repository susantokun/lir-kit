import { useForm } from '@inertiajs/react';
import {
  CircleXIcon,
  KeyRoundIcon,
  MailCheckIcon,
  MailIcon,
  ShieldCheckIcon,
  type LucideIcon,
} from 'lucide-react';
import { Button } from '@/lir-kit/ui/button';
import { Spinner } from '@/lir-kit/ui/spinner';
import { t } from '@/lir-kit/adapters';
import {
  AuthSplitLayout,
  ENTER,
  enter,
} from '@/lir-kit/layouts/auth-split-layout';
import { authBrand } from '@/config/brand';

type State = 'verify' | 'revert' | 'changed' | 'reverted' | 'taken' | 'invalid';

/** Halaman tautan ganti email dari kit (GET/POST /email-change/{token}): konfirmasi email baru atau batalkan dari email lama. */
export default function EmailChange({
  state,
  action,
  newEmail,
  oldEmail,
  contact,
  home,
  resetPassword,
}: {
  state: State;
  action: string;
  newEmail: string | null;
  oldEmail: string | null;
  contact: string | null;
  home: string;
  resetPassword: string | null;
}) {
  const form = useForm({});
  const asking = state === 'verify' || state === 'revert';

  const content: Record<State, { icon: LucideIcon; tone: string; title: string; text: string }> = {
    verify: {
      icon: MailIcon,
      tone: 'bg-primary/10 text-primary',
      title: t('Konfirmasi email baru'),
      text: t('Tekan tombol di bawah untuk memastikan email ini milik Anda. Setelah itu email inilah yang dipakai untuk masuk.'),
    },
    revert: {
      icon: CircleXIcon,
      tone: 'bg-destructive/10 text-destructive',
      title: t('Batalkan penggantian email?'),
      text: t('Email akun dikembalikan ke alamat ini, dan semua yang sedang masuk ke akun ini dikeluarkan. Lakukan bila bukan Anda yang mengganti email.'),
    },
    changed: {
      icon: MailCheckIcon,
      tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
      title: t('Email berhasil diganti'),
      text: t('Mulai sekarang masuk dengan {email}.', { email: newEmail ?? '' }),
    },
    reverted: {
      icon: ShieldCheckIcon,
      tone: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
      title: t('Penggantian dibatalkan'),
      text: t('Email akun kembali ke {email} dan semua sesi diakhiri. Segera ganti kata sandi agar orang lain tidak bisa masuk lagi.', {
        email: oldEmail ?? '',
      }),
    },
    taken: {
      icon: CircleXIcon,
      tone: 'bg-destructive/10 text-destructive',
      title: t('Email sudah dipakai'),
      text: t('Alamat itu sudah dipakai akun lain, jadi email akun tidak diubah. Hubungi admin bila butuh bantuan.'),
    },
    invalid: {
      icon: CircleXIcon,
      tone: 'bg-destructive/10 text-destructive',
      title: t('Tautan tidak berlaku'),
      text: t('Tautan ini sudah dipakai, kedaluwarsa, atau dibatalkan.'),
    },
  };
  const { icon: Icon, tone, title, text } = content[state];

  const rows =
    state === 'verify'
      ? [
          [t('Email sekarang'), oldEmail],
          [t('Email baru'), newEmail],
        ]
      : [
          [t('Diganti menjadi'), newEmail],
          [t('Dikembalikan ke'), oldEmail],
        ];

  return (
    <AuthSplitLayout brand={authBrand} title={t('Ganti email')}>
      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(60)}>
        <span className={`flex size-11 items-center justify-center rounded-xl ${tone}`}>
          <Icon className="size-5" />
        </span>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{title}</h1>
        <p className="text-sm text-muted-foreground">{text}</p>
      </div>

      {asking && (
        <dl className={`divide-y rounded-lg border bg-muted/30 text-sm ${ENTER}`} style={enter(160)}>
          {rows.map(([label, value]) => (
            <div key={label} className="flex items-center justify-between gap-4 p-3">
              <dt className="text-muted-foreground">{label}</dt>
              <dd className="min-w-0 text-right font-medium break-all">{value}</dd>
            </div>
          ))}
        </dl>
      )}

      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(220)}>
        {asking ? (
          <Button
            size="lg"
            className="w-full"
            variant={state === 'revert' ? 'destructive' : 'default'}
            disabled={form.processing}
            onClick={() => form.post(action)}
          >
            {form.processing && <Spinner data-icon="inline-start" />}
            {state === 'verify' ? t('Konfirmasi email ini') : t('Bukan saya, batalkan penggantian')}
          </Button>
        ) : state === 'reverted' && resetPassword ? (
          <Button size="lg" className="w-full" render={<a href={resetPassword} />}>
            <KeyRoundIcon data-icon="inline-start" />
            {t('Atur ulang kata sandi')}
          </Button>
        ) : (
          <Button size="lg" className="w-full" render={<a href={home} />}>
            {t('Ke beranda')}
          </Button>
        )}
      </div>

      {contact && (
        <p className="text-center text-xs text-muted-foreground">
          {t('Butuh bantuan?')}{' '}
          <a href={`mailto:${contact}`} className="underline underline-offset-4 hover:text-foreground">
            {contact}
          </a>
        </p>
      )}
    </AuthSplitLayout>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
EmailChange.layout = [] as never[];
