import { useEffect, useState } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { ApiError, api, notify, t } from './adapters';
import { FormCard } from './layouts/form-card';

type Payload = { enabled: boolean; username: string | null };

/** The signed-in person's username, for the Profil page. Renders nothing while usernames are off. */
export function UsernameCard() {
  const [enabled, setEnabled] = useState(false);
  const [username, setUsername] = useState('');
  const [error, setError] = useState<string>();
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    api<Payload>('/username')
      .then((data) => {
        setEnabled(data.enabled);
        setUsername(data.username ?? '');
      })
      .catch(() => setEnabled(false));
  }, []);

  if (!enabled) {
    return null;
  }

  const save = async () => {
    setSaving(true);
    setError(undefined);

    try {
      const data = await api<Payload>('/username', { method: 'PUT', body: { username } });
      setUsername(data.username ?? '');
      notify(t('Username disimpan.'));
    } catch (e) {
      const err = e as ApiError;
      setError(err.errors?.username?.[0]);

      if (!err.errors) {
        notify(err.message, true);
      }
    } finally {
      setSaving(false);
    }
  };

  return (
    <FormCard
      title={t('Username')}
      description={t('Bisa dipakai untuk masuk, selain email.')}
      busy={saving}
      onSubmit={save}
    >
      <Field data-invalid={!!error}>
        <FieldLabel htmlFor="p-username">{t('Username')}</FieldLabel>
        <Input
          id="p-username"
          autoComplete="username"
          spellCheck={false}
          maxLength={40}
          value={username}
          aria-invalid={!!error}
          onChange={(e) => setUsername(e.target.value.toLowerCase())}
        />
        <FieldDescription>
          {t('3-40 karakter: huruf kecil, angka, titik, strip, atau garis bawah.')}
        </FieldDescription>
        {error && <FieldError>{error}</FieldError>}
      </Field>
    </FormCard>
  );
}
