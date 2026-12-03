import { Link, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lir-kit/adapters';
import { AuthSplitLayout, ENTER, enter } from '@/lir-kit/layouts/auth-split-layout';
import { authBrand } from '@/config/brand';

const FIELDS = [
  { name: 'name', label: 'Nama', type: 'text', autoComplete: 'name' },
  { name: 'email', label: 'Email', type: 'email', autoComplete: 'email' },
  { name: 'password', label: 'Kata sandi', type: 'password', autoComplete: 'new-password' },
  { name: 'password_confirmation', label: 'Ulangi kata sandi', type: 'password', autoComplete: 'new-password' },
] as const;

/** Create an account (Fortify: POST /register). */
export default function Register() {
  const form = useForm({ name: '', email: '', password: '', password_confirmation: '' });

  return (
    <AuthSplitLayout brand={authBrand} title={t('Daftar')}>
      <div className={`flex flex-col gap-2 ${ENTER}`} style={enter(60)}>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t('Buat akun')}</h1>
        <p className="text-sm text-muted-foreground">{t('Isi data di bawah untuk membuat akun.')}</p>
      </div>

      <form
        noValidate
        className={ENTER}
        style={enter(160)}
        onSubmit={(e) => {
          e.preventDefault();
          form.post('/register', { onError: () => form.reset('password', 'password_confirmation') });
        }}
      >
        <FieldGroup>
          {FIELDS.map((field, i) => (
            <Field key={field.name} data-invalid={!!form.errors[field.name]}>
              <FieldLabel htmlFor={field.name}>{t(field.label)}</FieldLabel>
              <Input
                id={field.name}
                type={field.type}
                autoFocus={i === 0}
                autoComplete={field.autoComplete}
                aria-invalid={!!form.errors[field.name]}
                value={form.data[field.name]}
                onChange={(e) => form.setData(field.name, e.target.value)}
              />
              {form.errors[field.name] && <FieldError>{form.errors[field.name]}</FieldError>}
            </Field>
          ))}
          <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
            {form.processing && <Spinner data-icon="inline-start" />}
            {t('Daftar')}
          </Button>
        </FieldGroup>
      </form>

      <p className={`border-t pt-5 text-center text-xs text-muted-foreground ${ENTER}`} style={enter(260)}>
        {t('Sudah punya akun?')}{' '}
        <Link href="/login" className="font-medium text-foreground underline underline-offset-4">
          {t('Masuk')}
        </Link>
      </p>
    </AuthSplitLayout>
  );
}

// Halaman ini membawa layoutnya sendiri.
Register.layout = [] as never[];
