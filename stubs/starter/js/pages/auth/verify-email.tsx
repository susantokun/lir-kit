import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { LogOutIcon, MailCheckIcon, MailIcon, MailWarningIcon, PencilIcon } from 'lucide-react';
import { Button } from '@/lir-kit/ui/button';
import { Field, FieldError, FieldLabel } from '@/lir-kit/ui/field';
import { Input } from '@/lir-kit/ui/input';
import { Spinner } from '@/lir-kit/ui/spinner';
import { ApiError, api, notify, t } from '@/lir-kit/adapters';
import {
  AuthSplitLayout,
  ENTER,
  enter,
} from '@/lir-kit/layouts/auth-split-layout';
import { authBrand } from '@/config/brand';

/** Penggantian email yang menunggu (GET /lir-kit/email-change), terbuka walau email belum terverifikasi. */
type EmailChange = {
  enabled: boolean;
  pending: { email: string; expires_at: string } | null;
};

/**
 * Ditampilkan ke orang yang masuk tapi emailnya belum terverifikasi (Fortify: POST /email/verification-notification).
 * Alamat yang salah ketik bisa diganti di sini: tautan konfirmasi dikirim ke alamat baru, dan setelah dibuka alamat itu
 * langsung terverifikasi.
 */
export default function VerifyEmail() {
  const form = useForm({});
  const { status, auth } = usePage<{
    status?: string | null;
    auth?: { user?: { email?: string } | null };
  }>().props;
  const [change, setChange] = useState<EmailChange | null>(null);
  const [editing, setEditing] = useState(false);
  const [email, setEmail] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    // Ganti email mati atau rutenya tidak ada: pilihan ini tidak ditampilkan.
    api<EmailChange>('/email-change').then(setChange).catch(() => setChange(null));
  }, []);

  const act = async (method: 'POST' | 'DELETE', url: string, done: string, body?: object) => {
    setBusy(true);
    setError(null);

    try {
      setChange(await api<EmailChange>(url, { method, body }));
      setEditing(false);
      notify(done);
    } catch (e) {
      const err = e as ApiError;
      setError(err.errors?.email?.[0] ?? err.message);
    } finally {
      setBusy(false);
    }
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    void act('POST', '/email-change', t('Tautan konfirmasi dikirim ke {email}.', { email: email.trim() }), { email: email.trim() });
  };

  const pending = change?.pending ?? null;

  return (
    <AuthSplitLayout brand={authBrand} title={t('Verifikasi email')}>
      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(60)}>
        <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
          <MailIcon className="size-5" />
        </span>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {t('Verifikasi email Anda')}
        </h1>
        <p className="text-sm text-muted-foreground">
          {t(
            'Akun hanya dapat dipakai setelah email diverifikasi. Kami sudah mengirim tautan verifikasi ke email Anda; buka tautan itu untuk melanjutkan.',
          )}
        </p>
      </div>

      {status === 'verification-link-sent' && (
        <div
          role="status"
          className="flex items-start gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-800 dark:text-emerald-300"
        >
          <MailCheckIcon className="mt-0.5 size-4 shrink-0" />
          {t('Tautan verifikasi baru sudah dikirim.')}
        </div>
      )}

      {status === 'verification-link-invalid' && (
        <div
          role="alert"
          className="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-300"
        >
          <MailWarningIcon className="mt-0.5 size-4 shrink-0" />
          {t('Tautan verifikasi sudah kedaluwarsa atau tidak valid. Kirim ulang tautan di bawah.')}
        </div>
      )}

      {auth?.user?.email && (
        <div
          className={`flex items-center gap-2 rounded-lg border bg-muted/30 p-3 text-sm ${ENTER}`}
          style={enter(160)}
        >
          <MailIcon className="size-4 shrink-0 text-muted-foreground" />
          <span className="min-w-0 flex-1 break-all">{auth.user.email}</span>
          {change?.enabled && !pending && !editing && (
            <Button
              type="button"
              variant="link"
              size="sm"
              className="h-auto shrink-0 p-0"
              onClick={() => {
                setEmail('');
                setError(null);
                setEditing(true);
              }}
            >
              <PencilIcon data-icon="inline-start" />
              {t('Salah alamat? Ganti email')}
            </Button>
          )}
        </div>
      )}

      {editing && (
        <form noValidate onSubmit={submit} className="flex flex-col gap-3 rounded-lg border p-3">
          <Field data-invalid={!!error}>
            <FieldLabel htmlFor="new-email">{t('Email yang benar')}</FieldLabel>
            <Input
              id="new-email"
              type="email"
              autoFocus
              value={email}
              aria-invalid={!!error}
              disabled={busy}
              onChange={(e) => setEmail(e.target.value)}
            />
            {error && <FieldError>{error}</FieldError>}
          </Field>
          <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" disabled={busy} onClick={() => setEditing(false)}>
              {t('Batal')}
            </Button>
            <Button type="submit" disabled={busy || email.trim() === ''}>
              {busy && <Spinner data-icon="inline-start" />}
              {t('Kirim tautan konfirmasi')}
            </Button>
          </div>
        </form>
      )}

      {pending && (
        <div role="status" className="flex flex-col gap-3 rounded-lg border border-primary/30 bg-primary/5 p-3 text-sm">
          <p>
            {t('Buka tautan yang kami kirim ke {email}. Setelah dibuka, email akun diganti ke alamat itu dan langsung terverifikasi.', {
              email: pending.email,
            })}
          </p>
          {error && (
            <p role="alert" className="text-destructive">
              {error}
            </p>
          )}
          <div className="flex flex-wrap gap-2">
            <Button
              type="button"
              size="sm"
              variant="outline"
              disabled={busy}
              onClick={() => void act('POST', '/email-change/resend', t('Tautan dikirim ulang.'))}
            >
              {t('Kirim ulang tautan')}
            </Button>
            <Button
              type="button"
              size="sm"
              variant="ghost"
              disabled={busy}
              onClick={() => void act('DELETE', '/email-change', t('Penggantian email dibatalkan.'))}
            >
              {t('Batalkan penggantian')}
            </Button>
          </div>
        </div>
      )}

      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(220)}>
        <Button
          size="lg"
          className="w-full"
          disabled={form.processing}
          onClick={() => form.post('/email/verification-notification')}
        >
          {form.processing && <Spinner data-icon="inline-start" />}
          {t('Kirim ulang email verifikasi')}
        </Button>
        <Button
          variant="ghost"
          className="w-full"
          onClick={() => router.post('/logout')}
        >
          <LogOutIcon data-icon="inline-start" />
          {t('Keluar')}
        </Button>
      </div>
    </AuthSplitLayout>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
VerifyEmail.layout = [] as never[];
