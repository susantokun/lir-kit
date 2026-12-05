import { useEffect, useState } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { DatePicker } from './date-picker';
import { toIso } from './dates';
import { ApiError, api, notify, t } from './adapters';
import { HelpLabel } from './help-label';
import { SearchSelect } from './search-select';

type Payload = {
  enabled: boolean;
  username: string | null;
  phone_enabled?: boolean;
  phone?: string | null;
  /** Only the fields the application keeps; null while it keeps none. */
  profile?: Partial<Record<ProfileKey, string | null>> | null;
};

const PROFILE_KEYS = ['birthday', 'gender', 'biodata'] as const;

type ProfileKey = (typeof PROFILE_KEYS)[number];

type Values = { username: string; phone: string } & Record<ProfileKey, string>;

const valuesOf = (data: Payload | null): Values => ({
  username: data?.username ?? '',
  phone: data?.phone ?? '',
  birthday: data?.profile?.birthday ?? '',
  gender: data?.profile?.gender ?? '',
  biodata: data?.profile?.biodata ?? '',
});

const keeps = (data: Payload | null, key: ProfileKey) => !!data?.profile && key in data.profile;

/**
 * The signed-in person's username, phone number, birth date, gender and biography, for a profile form that has its own save button: show
 * <AccountFields /> among your fields, and call save() before sending your form (false means it was refused, and the
 * field says why). A field stays away while its part is switched off.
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
      ...Object.fromEntries(
        PROFILE_KEYS.filter((key) => keeps(loaded, key) && values[key] !== before[key]).map((key) => [key, values[key].trim() || null]),
      ),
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
    keeps: (key: ProfileKey) => keeps(loaded, key),
    /** What is saved now. */
    username: loaded?.username ?? null,
    values,
    setValues,
    errors,
    saving,
    save,
  };
}

/** The fields themselves, as items of your form's two-column grid. */
export function AccountFields({ fields }: { fields: ReturnType<typeof useAccountFields> }) {
  const { values, setValues, errors } = fields;

  return (
    <>
      {fields.usernameEnabled && (
        <Field data-invalid={!!errors.username}>
          <HelpLabel htmlFor="p-username" help={t('3-40 karakter: huruf kecil, angka, titik, strip, atau garis bawah.')}>{t('Username')}</HelpLabel>
          <Input
            id="p-username"
            aria-required
            autoComplete="username"
            spellCheck={false}
            maxLength={40}
            value={values.username}
            aria-invalid={!!errors.username}
            onChange={(e) => setValues({ ...values, username: e.target.value.toLowerCase() })}
          />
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
      {PROFILE_KEYS.some(fields.keeps) && (
        <div className="mt-2 flex flex-col gap-0.5 border-t pt-4 sm:col-span-2">
          <span className="text-sm font-medium">{t('Data diri')}</span>
          <span className="text-sm text-muted-foreground">{t('Tidak wajib diisi.')}</span>
        </div>
      )}
      {fields.keeps('birthday') && (
        <Field data-invalid={!!errors.birthday}>
          <FieldLabel htmlFor="p-birthday">{t('Tanggal Lahir')}</FieldLabel>
          <DatePicker
            id="p-birthday"
            value={values.birthday}
            max={toIso(new Date())}
            invalid={!!errors.birthday}
            onChange={(birthday) => setValues({ ...values, birthday })}
          />
          {errors.birthday && <FieldError>{errors.birthday[0]}</FieldError>}
        </Field>
      )}
      {fields.keeps('gender') && (
        <Field data-invalid={!!errors.gender}>
          <FieldLabel htmlFor="p-gender">{t('Jenis Kelamin')}</FieldLabel>
          <SearchSelect
            id="p-gender"
            value={values.gender}
            options={[
              { value: '', label: t('Tidak diisi') },
              { value: 'male', label: t('Laki-laki') },
              { value: 'female', label: t('Perempuan') },
            ]}
            onChange={(gender) => setValues({ ...values, gender })}
          />
          {errors.gender && <FieldError>{errors.gender[0]}</FieldError>}
        </Field>
      )}
      {fields.keeps('biodata') && (
        <Field className="sm:col-span-2" data-invalid={!!errors.biodata}>
          <FieldLabel htmlFor="p-biodata">{t('Biodata')}</FieldLabel>
          <Textarea
            id="p-biodata"
            rows={3}
            maxLength={2000}
            value={values.biodata}
            aria-invalid={!!errors.biodata}
            onChange={(e) => setValues({ ...values, biodata: e.target.value })}
          />
          {errors.biodata && <FieldError>{errors.biodata[0]}</FieldError>}
        </Field>
      )}
    </>
  );
}
