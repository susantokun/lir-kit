import { useForm } from '@inertiajs/react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { t } from '../adapters';
import { FormCard, FormGrid } from '../layouts/form-card';
import { SavedNote, type Endpoint } from './saved-note';

/** Changing your own password; sent to your app's route (Fortify's by default). */
export function PasswordCard({
  endpoint = { method: 'put', url: '/user/password' },
}: {
  endpoint?: Endpoint;
}) {
  const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
  });

  return (
    <FormCard
      title={t('Ganti kata sandi')}
      description={t('Gunakan kata sandi yang panjang dan tidak dipakai di layanan lain.')}
      busy={form.processing}
      submitLabel={t('Simpan kata sandi')}
      onSubmit={() =>
        form[endpoint.method](endpoint.url, {
          errorBag: 'updatePassword',
          preserveScroll: true,
          onSuccess: () => form.reset(),
        })
      }
      extraActions={form.recentlySuccessful && <SavedNote />}
    >
      <Field data-invalid={!!form.errors.current_password}>
        <FieldLabel htmlFor="s-current">{t('Kata sandi saat ini')}</FieldLabel>
        <Input
          id="s-current"
          aria-required
          type="password"
          autoComplete="current-password"
          value={form.data.current_password}
          aria-invalid={!!form.errors.current_password}
          onChange={(e) => form.setData('current_password', e.target.value)}
        />
        {form.errors.current_password && (
          <FieldError>{form.errors.current_password}</FieldError>
        )}
      </Field>
      <FormGrid>
        <Field data-invalid={!!form.errors.password}>
          <FieldLabel htmlFor="s-new">{t('Kata sandi baru')}</FieldLabel>
          <Input
            id="s-new"
            aria-required
            type="password"
            autoComplete="new-password"
            value={form.data.password}
            aria-invalid={!!form.errors.password}
            onChange={(e) => form.setData('password', e.target.value)}
          />
          {form.errors.password && <FieldError>{form.errors.password}</FieldError>}
        </Field>
        <Field>
          <FieldLabel htmlFor="s-confirm">{t('Ulangi kata sandi baru')}</FieldLabel>
          <Input
            id="s-confirm"
            aria-required
            type="password"
            autoComplete="new-password"
            value={form.data.password_confirmation}
            onChange={(e) => form.setData('password_confirmation', e.target.value)}
          />
        </Field>
      </FormGrid>
    </FormCard>
  );
}
