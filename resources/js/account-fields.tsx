import { useEffect, useState } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { ApiError, api, notify, t } from './adapters';

type Payload = {
  enabled: boolean;
  username: string | null;
  phone_enabled?: boolean;
  phone?: string | null;
};

type Values = { username: string; phone: string };

const valuesOf = (data: Payload | null): Values => ({
  username: data?.username ?? '',
  phone: data?.phone ?? '',
});

/**
 * The signed-in person's username and phone number, for a profile form that has its own save button: show
 * <AccountFields /> among your fields, and call save() before sending your form (false means it was refused, and the
 * field says why). Both fields stay away while that part is switched off.
 */
export function useAccountFields() {
  const [loaded, setLoaded] = useState<Payload | null>(null);
  const [values, setValues] = useState<Values>(valuesOf(null));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  const load = (data: Payload) => {
    setLoaded(data);
    setValues(valuesOf(data));
  };

  useEffect(() => {
    api<Payload>('/username')
      .then(load)
      .catch(() => setLoaded(null));
  }, []);

  const save = async (): Promise<boolean> => {
    const before = valuesOf(loaded);
    const body = {
      ...(loaded?.enabled && values.username !== before.username
        ? { username: values.username }
        : {}),
      ...(loaded?.phone_enabled && values.phone !== before.phone
        ? { phone: values.phone.trim() || null }
        : {}),
    };

    setErrors({});

    if (Object.keys(body).length === 0) {
      return true;
    }

    setSaving(true);

    try {
      load(await api<Payload>('/username', { method: 'PUT', body }));

      return true;
    } catch (e) {
      const err = e as ApiError;
      setErrors(err.errors ?? {});

      if (!err.errors) {
        notify(err.message, true);
      }

      return false;
    } finally {
      setSaving(false);
    }
  };

  return {
    usernameEnabled: !!loaded?.enabled,
    phoneEnabled: !!loaded?.phone_enabled,
    /** What is saved now. */
    username: loaded?.username ?? null,
    values,
    setValues,
    errors,
    saving,
    save,
  };
}

/** The fields themselves, as two items of your form's grid. */
export function AccountFields({ fields }: { fields: ReturnType<typeof useAccountFields> }) {
  const { values, setValues, errors } = fields;

  return (
    <>
      {fields.usernameEnabled && (
        <Field data-invalid={!!errors.username}>
          <FieldLabel htmlFor="p-username">{t('Username')}</FieldLabel>
          <Input
            id="p-username"
            autoComplete="username"
            spellCheck={false}
            maxLength={40}
            value={values.username}
            aria-invalid={!!errors.username}
            onChange={(e) => setValues({ ...values, username: e.target.value.toLowerCase() })}
          />
          <FieldDescription>
            {t('3-40 karakter: huruf kecil, angka, titik, strip, atau garis bawah.')}
          </FieldDescription>
          {errors.username && <FieldError>{errors.username[0]}</FieldError>}
        </Field>
      )}
      {fields.phoneEnabled && (
        <Field data-invalid={!!errors.phone}>
          <FieldLabel htmlFor="p-phone">{t('Nomor telepon')}</FieldLabel>
          <Input
            id="p-phone"
            type="tel"
            inputMode="tel"
            autoComplete="tel"
            maxLength={30}
            placeholder="0812 3456 7890"
            value={values.phone}
            aria-invalid={!!errors.phone}
            onChange={(e) => setValues({ ...values, phone: e.target.value })}
          />
          {errors.phone && <FieldError>{errors.phone[0]}</FieldError>}
        </Field>
      )}
    </>
  );
}
