import { useForm } from '@inertiajs/react';
import { MailCheckIcon, MailWarningIcon } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '../ui/alert';
import { Button } from '../ui/button';
import { Field, FieldError, FieldLabel } from '../ui/field';
import { Input } from '../ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '../ui/input-group';
import { AccountFields, type useAccountFields } from '../account-fields';
import { ApiError, api, notify, t } from '../adapters';
import { FormCard, FormGrid } from '../layouts/form-card';
import { NoticeDialog } from '../shell/notice-dialog';
import type { ShellUser } from '../shell/user-menu';
import { pageLocale } from '../time-ago';
import { SavedNote, type Endpoint } from './saved-note';
import { VerifiedBadge } from './verified-badge';

/** Penggantian email yang menunggu (GET /lir-kit/email-change). */
type EmailChange = {
  enabled: boolean;
  pending: { email: string; expires_at: string } | null;
};

/**
 * Nama dan email (dikirim ke rute Anda, bawaannya milik Fortify), ditambah username dan nomor telepon bila dinyalakan
 * (disimpan kit lebih dulu), dengan satu tombol. `fields` berasal dari useAccountFields() di halaman, agar kartu lain
 * bisa memakai nilai yang sama.
 *
 * Email baru tidak langsung dipakai: kit mengirim tautan konfirmasi ke email baru, dan sampai tautan itu dibuka email akun
 * tetap yang lama. Setelah diganti, email lama diberi tahu dan bisa membatalkannya (config 'lir-kit.email_change_confirmation').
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
  const current = user?.email ?? '';
  const form = useForm({ name: user?.name ?? '', email: current });
  const [change, setChange] = useState<EmailChange | null>(null);
  const [asking, setAsking] = useState(false);
  const [sending, setSending] = useState(false);

  const load = useCallback(async () => {
    try {
      setChange(await api<EmailChange>('/email-change'));
    } catch {
      // Kit lama atau rute tidak ada: email dikirim langsung seperti biasa.
      setChange({ enabled: false, pending: null });
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const emailChanged = form.data.email.trim().toLowerCase() !== current.toLowerCase();
  const confirmed = !!change?.enabled;

  /** Fortify memvalidasi ke bag bernama; controller milik aplikasi (bag default) juga bisa. */
  const submit = (keepEmail: boolean) => {
    if (keepEmail) {
      form.transform((data) => ({ ...data, email: current }));
    }

    form[endpoint.method](endpoint.url, {
      errorBag: 'updateProfileInformation',
      preserveScroll: true,
      onFinish: () => form.transform((data) => data),
    });
  };

  /** Username dan nomor telepon dikirim ke kit dulu; form Anda menyusul bila keduanya diterima. */
  const save = async () => {
    if (confirmed && emailChanged) {
      setAsking(true);

      return;
    }

    if (await fields.save()) {
      submit(false);
    }
  };

  /** Setelah dikonfirmasi: minta penggantian email, lalu simpan sisanya dengan email lama. */
  const requestChange = async () => {
    setSending(true);
    form.clearErrors('email');

    try {
      if (!(await fields.save())) {
        return;
      }

      setChange(await api<EmailChange>('/email-change', { method: 'POST', body: { email: form.data.email.trim() } }));
      notify(t('Tautan konfirmasi dikirim ke {email}.', { email: form.data.email.trim() }));
      form.setData('email', current);
      submit(true);
    } catch (e) {
      const err = e as ApiError;
      form.setError('email', err.errors?.email?.[0] ?? err.message);
    } finally {
      setSending(false);
      setAsking(false);
    }
  };

  const act = async (method: 'POST' | 'DELETE', url: string, done: string) => {
    setSending(true);

    try {
      setChange(await api<EmailChange>(url, { method }));
      notify(done);
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSending(false);
    }
  };

  const pending = change?.pending;

  return (
    <FormCard
      title={t('Informasi akun')}
      description={t('Nama dan email dipakai di notifikasi dan jejak aktivitas.')}
      busy={form.processing || fields.saving || sending}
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
          <InputGroup>
            <InputGroupInput
              id="p-email"
              aria-required
              type="email"
              value={form.data.email}
              aria-invalid={!!form.errors.email}
              onChange={(e) => form.setData('email', e.target.value)}
            />
            {!!user?.email_verified_at && !emailChanged && (
              <InputGroupAddon align="inline-end">
                <VerifiedBadge />
              </InputGroupAddon>
            )}
          </InputGroup>
          {form.errors.email && <FieldError>{form.errors.email}</FieldError>}
        </Field>
        <AccountFields fields={fields} />
      </FormGrid>

      {pending && (
        <Alert variant="info">
          <MailCheckIcon />
          <AlertTitle>{t('Menunggu konfirmasi {email}', { email: pending.email })}</AlertTitle>
          <AlertDescription className="flex flex-col gap-2">
            <span>
              {t('Buka tautan yang kami kirim ke {baru} untuk mengganti email. Sampai itu email akun tetap {lama}. Tautan berlaku sampai {waktu}.', {
                baru: pending.email,
                lama: current,
                waktu: new Date(pending.expires_at).toLocaleString(pageLocale(), { dateStyle: 'medium', timeStyle: 'short' }),
              })}
            </span>
            <span className="flex flex-wrap gap-2">
              <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={sending}
                onClick={() => act('POST', '/email-change/resend', t('Tautan dikirim ulang.'))}
              >
                {t('Kirim ulang tautan')}
              </Button>
              <Button
                type="button"
                size="sm"
                variant="ghost"
                disabled={sending}
                onClick={() => act('DELETE', '/email-change', t('Penggantian email dibatalkan.'))}
              >
                {t('Batalkan penggantian')}
              </Button>
            </span>
          </AlertDescription>
        </Alert>
      )}

      <NoticeDialog
        open={asking}
        icon={MailWarningIcon}
        title={t('Ganti email ke {email}?', { email: form.data.email.trim() })}
        description={t(
          'Kami akan mengirim tautan konfirmasi ke {baru}. Email akun baru diganti setelah tautan itu dibuka; sampai itu tetap {lama}.',
          { lama: current, baru: form.data.email.trim() },
        )}
        note={t('Setelah diganti, {lama} menerima pemberitahuan dan bisa membatalkannya bila bukan Anda yang mengganti.', { lama: current })}
        confirmLabel={t('Kirim tautan konfirmasi')}
        busy={sending}
        onConfirm={requestChange}
        onCancel={() => setAsking(false)}
        dismissible
      />
    </FormCard>
  );
}
