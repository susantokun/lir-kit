import { router, useForm, usePage } from '@inertiajs/react';
import { CheckIcon } from 'lucide-react';
import { useState } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { AccountFields, useAccountFields } from '@/lir-kit/account-fields';
import { notify, t } from '@/lir-kit/adapters';
import { ImagePicker } from '@/lir-kit/image-picker';
import { FormCard, FormGrid } from '@/lir-kit/layouts/form-card';
import { UserAvatar, type ShellUser } from '@/lir-kit/shell/user-menu';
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
  const extras = useAccountFields();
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

  /** The username and phone number go to the kit first; your own form follows when they are accepted. */
  const save = async () => {
    if (await extras.save()) {
      form[ACCOUNT.profile.method](ACCOUNT.profile.url, { preserveScroll: true });
    }
  };

  return (
    <SettingsPage
      title={t('Profil')}
      description={t('Data akun Anda.')}
    >
      <div className="grid items-start gap-6 xl:grid-cols-3">
      <Card>
        <CardContent className="flex flex-col items-center gap-4 text-center">
          {ACCOUNT.avatar ? (
            <ImagePicker
              stacked
              shape="round"
              current={auth.user?.avatar}
              onFile={uploadAvatar}
              onRemove={auth.user?.avatar ? removeAvatar : undefined}
              file={pending}
              busy={busy}
              progress={progress}
              maxKb={2048}
              fallback={<UserAvatar user={auth.user} className="size-full text-2xl" />}
            />
          ) : (
            <UserAvatar user={auth.user} className="size-28 text-2xl" />
          )}
          <div className="flex w-full min-w-0 flex-col gap-0.5 border-t pt-4">
            <span className="truncate text-lg font-semibold">{auth.user?.name}</span>
            {extras.username && (
              <span className="truncate text-sm text-muted-foreground">@{extras.username}</span>
            )}
            <span className="truncate text-sm text-muted-foreground">{auth.user?.email}</span>
          </div>
        </CardContent>
      </Card>
      <div className="xl:col-span-2">
      <FormCard
        title={t('Informasi akun')}
        description={t('Nama dan email dipakai di notifikasi dan jejak aktivitas.')}
        busy={form.processing || extras.saving}
        onSubmit={save}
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
          <AccountFields fields={extras} />
        </FormGrid>
      </FormCard>
      </div>
      </div>
    </SettingsPage>
  );
}

// Halaman ini membawa layoutnya sendiri; layout bawaan di app.tsx tidak membungkusnya lagi.
Profile.layout = [] as never[];
