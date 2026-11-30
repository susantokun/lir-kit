import { router, useForm, usePage } from '@inertiajs/react';
import { CheckIcon } from 'lucide-react';
import { useState } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { notify, t } from '@/lir-kit/adapters';
import { ImagePicker } from '@/lir-kit/image-picker';
import { FormCard, FormGrid } from '@/lir-kit/layouts/form-card';
import { UserAvatar, type ShellUser } from '@/lir-kit/shell/user-menu';
import { UsernameCard } from '@/lir-kit/username-card';
import { ACCOUNT } from '@/config/account';
import SettingsPage from '@/layouts/settings-page';

/**
 * The person's photo (POST and DELETE on ACCOUNT.avatar, a route of your app: store the file, share its URL as
 * `auth.user.avatar`; hidden when it is null), name and email. The endpoints are in config/account.ts.
 */
export default function Profile() {
  const { auth } = usePage<{ auth: { user: ShellUser | null } }>().props;
  const [busy, setBusy] = useState(false);
  /** The photo being sent: shown as the preview while it uploads. */
  const [pending, setPending] = useState<File | null>(null);
  const [progress, setProgress] = useState<number | null>(null);
  const form = useForm({
    name: auth.user?.name ?? '',
    email: auth.user?.email ?? '',
  });

  const uploadAvatar = (file: File | null) => {
    if (!file || !ACCOUNT.avatar) {
      return;
    }

    router.post(
      ACCOUNT.avatar,
      { avatar: file },
      {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => {
          setBusy(true);
          setPending(file);
        },
        onProgress: (event) => setProgress(event?.percentage ?? null),
        onFinish: () => {
          setBusy(false);
          setPending(null);
          setProgress(null);
        },
        onSuccess: () => notify(t('Foto profil diperbarui.')),
        onError: (errors) => notify(Object.values(errors).join(' '), true),
      },
    );
  };

  const removeAvatar = () =>
    router.delete(ACCOUNT.avatar ?? '', {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: () => notify(t('Foto profil dihapus.')),
    });

  return (
    <SettingsPage
      title={t('Profil')}
      description={t('Data akun Anda.')}
    >
      <div className={`grid items-start gap-6 ${ACCOUNT.avatar ? 'lg:grid-cols-2' : 'lg:max-w-2xl'}`}>
      {ACCOUNT.avatar && (
        <Card>
          <CardHeader>
            <CardTitle>{t('Foto profil')}</CardTitle>
            <CardDescription>
              {t('Tampil di menu akun. Tanpa foto, inisial nama Anda yang dipakai.')}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <ImagePicker
              shape="round"
              current={auth.user?.avatar}
              onFile={uploadAvatar}
              onRemove={auth.user?.avatar ? removeAvatar : undefined}
              file={pending}
              busy={busy}
              progress={progress}
              maxKb={2048}
              fallback={<UserAvatar user={auth.user} className="size-full" />}
            />
          </CardContent>
        </Card>
      )}
      <FormCard
        title={t('Informasi akun')}
        description={t('Nama dan email dipakai di notifikasi dan jejak aktivitas.')}
        busy={form.processing}
        onSubmit={() => form[ACCOUNT.profile.method](ACCOUNT.profile.url, { preserveScroll: true })}
        extraActions={
          form.recentlySuccessful && (
            <span className="flex items-center gap-1 text-sm text-emerald-600 dark:text-emerald-400">
              <CheckIcon className="size-4" />
              {t('Tersimpan')}
            </span>
          )
        }
      >
        <FormGrid>
          <Field data-invalid={!!form.errors.name}>
            <FieldLabel htmlFor="p-name">{t('Nama')}</FieldLabel>
            <Input
              id="p-name"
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
              type="email"
              value={form.data.email}
              aria-invalid={!!form.errors.email}
              onChange={(e) => form.setData('email', e.target.value)}
            />
            {form.errors.email && <FieldError>{form.errors.email}</FieldError>}
          </Field>
        </FormGrid>
      </FormCard>
      <UsernameCard />
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Profile.layout = [] as never[];
