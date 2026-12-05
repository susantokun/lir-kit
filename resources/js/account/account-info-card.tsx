import { useForm } from '@inertiajs/react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { AccountFields, type useAccountFields } from '../account-fields';
import { t } from '../adapters';
import { FormCard, FormGrid } from '../layouts/form-card';
import type { ShellUser } from '../shell/user-menu';
import { SavedNote, type Endpoint } from './saved-note';

/**
 * Name and email (sent to your own route, Fortify's by default), plus the username and phone number when those are
 * switched on (saved by the kit first), behind one button. `fields` comes from useAccountFields() in the page, so
 * other cards can show the same values.
 */
export function AccountInfoCard({
  user,
  fields,
  endpoint = { method: 'put', url: '/user/profile-information' },
}: {
  user: ShellUser | null;
  fields: ReturnType<typeof useAccountFields>;
  endpoint?: Endpoint;
}) {
  const form = useForm({ name: user?.name ?? '', email: user?.email ?? '' });

  /** The username and phone number go to the kit first; your own form follows when they are accepted. */
  const save = async () => {
    if (await fields.save()) {
      // Fortify validates into a named bag; an app's own controller (default bag) works with it too.
      form[endpoint.method](endpoint.url, { errorBag: 'updateProfileInformation', preserveScroll: true });
    }
  };

  return (
    <FormCard
      title={t('Informasi akun')}
      description={t('Nama dan email dipakai di notifikasi dan jejak aktivitas.')}
      busy={form.processing || fields.saving}
      onSubmit={save}
      extraActions={form.recentlySuccessful && <SavedNote />}
    >
      <FormGrid>
        <Field data-invalid={!!form.errors.name}>
          <FieldLabel htmlFor="p-name">{t('Nama')}</FieldLabel>
          <Input
            id="p-name"
            aria-required
            value={form.data.name}
            aria-invalid={!!form.errors.name}
            onChange={(e) => form.setData('name', e.target.value)}
          />
          {form.errors.name && <FieldError>{form.errors.name}</FieldError>}
        </Field>
        <Field data-invalid={!!form.errors.email}>
          <FieldLabel htmlFor="p-email">{t('Email')}</FieldLabel>
          <Input
            id="p-email"
            aria-required
            type="email"
            value={form.data.email}
            aria-invalid={!!form.errors.email}
            onChange={(e) => form.setData('email', e.target.value)}
          />
          {form.errors.email && <FieldError>{form.errors.email}</FieldError>}
        </Field>
        <AccountFields fields={fields} />
      </FormGrid>
    </FormCard>
  );
}
