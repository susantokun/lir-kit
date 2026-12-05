import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeftIcon, EyeIcon, EyeOffIcon, LockKeyholeIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
  Field,
  FieldError,
  FieldGroup,
  FieldLabel,
} from '@/components/ui/field';
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupInput,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lir-kit/adapters';
import {
  AuthSplitLayout,
  ENTER,
  enter,
} from '@/lir-kit/layouts/auth-split-layout';
import { authBrand } from '@/config/brand';

/** Asked again before a sensitive page opens (Fortify: POST /user/confirm-password). */
export default function ConfirmPassword() {
  const form = useForm({ password: '' });
  const [reveal, setReveal] = useState(false);

  // The reset page is for guests only, so someone who forgot the password has to sign out first.
  const forgot = () =>
    router.post('/logout', {}, { onFinish: () => router.visit('/forgot-password') });

  return (
    <AuthSplitLayout brand={authBrand} title={t('Konfirmasi kata sandi')}>
      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(60)}>
        <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
          <LockKeyholeIcon className="size-5" />
        </span>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {t('Konfirmasi kata sandi')}
        </h1>
        <p className="text-sm text-muted-foreground">
          {t('Halaman ini dilindungi. Masukkan kata sandi Anda untuk melanjutkan.')}
        </p>
      </div>

      <form
        noValidate
        className={ENTER}
        style={enter(160)}
        onSubmit={(e) => {
          e.preventDefault();
          form.post('/user/confirm-password', { onError: () => form.reset() });
        }}
      >
        <FieldGroup>
          <Field data-invalid={!!form.errors.password}>
            <FieldLabel htmlFor="password">{t('Kata sandi')}</FieldLabel>
            <InputGroup>
              <InputGroupInput
                id="password"
                aria-required
                type={reveal ? 'text' : 'password'}
                autoFocus
                autoComplete="current-password"
                aria-invalid={!!form.errors.password}
                value={form.data.password}
                onChange={(e) => form.setData('password', e.target.value)}
              />
              <InputGroupAddon align="inline-end">
                <InputGroupButton
                  aria-label={
                    reveal
                      ? t('Sembunyikan kata sandi')
                      : t('Tampilkan kata sandi')
                  }
                  onClick={() => setReveal((v) => !v)}
                >
                  {reveal ? <EyeOffIcon /> : <EyeIcon />}
                </InputGroupButton>
              </InputGroupAddon>
            </InputGroup>
            {form.errors.password && (
              <FieldError>{form.errors.password}</FieldError>
            )}
          </Field>
          <Button
            type="submit"
            size="lg"
            className="w-full"
            disabled={form.processing}
          >
            {form.processing && <Spinner data-icon="inline-start" />}
            {t('Konfirmasi')}
          </Button>
          <Button
            variant="outline"
            size="lg"
            className="w-full"
            nativeButton={false}
            render={<Link href="/dashboard" />}
          >
            <ArrowLeftIcon data-icon="inline-start" />
            {t('Kembali ke dashboard')}
          </Button>
        </FieldGroup>
      </form>

      <p className={`border-t pt-5 text-center ${ENTER}`} style={enter(260)}>
        <Button type="button" variant="link" onClick={forgot}>
          {t('Lupa kata sandi? Keluar lalu atur ulang')}
        </Button>
      </p>
    </AuthSplitLayout>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
ConfirmPassword.layout = [] as never[];
