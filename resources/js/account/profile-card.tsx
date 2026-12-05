import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { notify, t } from '../adapters';
import { ImagePicker } from '../image-picker';
import { ImageZoom } from '../image-zoom';
import { UserAvatar, type ShellUser } from '../shell/user-menu';

/**
 * Who is signed in: photo, name, username and email. `avatarUrl` is your own route for the photo (POST with an
 * "avatar" file to upload, DELETE to remove; share the picture's URL as auth.user.avatar). Without it the card shows
 * the initials and no upload buttons.
 */
export function ProfileCard({
  user,
  username,
  avatarUrl = null,
}: {
  user: ShellUser | null;
  username?: string | null;
  avatarUrl?: string | null;
}) {
  const [busy, setBusy] = useState(false);
  /** The photo being sent: shown as the preview while it uploads. */
  const [pending, setPending] = useState<File | null>(null);
  const [progress, setProgress] = useState<number | null>(null);

  const upload = (file: File | null) => {
    if (!file || !avatarUrl) {
      return;
    }

    router.post(
      avatarUrl,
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

  const remove = () =>
    router.delete(avatarUrl ?? '', {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: () => notify(t('Foto profil dihapus.')),
    });

  return (
    // As tall as what it holds: beside a long form it would otherwise be mostly empty space.
    <Card className="h-fit">
      <CardContent className="flex flex-col items-center gap-3 text-center">
        {avatarUrl ? (
          <ImagePicker
            stacked
            shape="round"
            current={user?.avatar}
            onFile={upload}
            onRemove={user?.avatar ? remove : undefined}
            file={pending}
            busy={busy}
            progress={progress}
            maxKb={2048}
            fallback={<UserAvatar user={user} className="size-full text-2xl" />}
          />
        ) : (
          <ImageZoom src={user?.avatar} alt={user?.name} className="size-28 rounded-full">
            <UserAvatar user={user} className="size-28 text-2xl" />
          </ImageZoom>
        )}
        <div className="flex w-full min-w-0 flex-col gap-0.5 border-t pt-3">
          <span className="truncate text-lg font-semibold">{user?.name}</span>
          {username && <span className="truncate text-sm text-muted-foreground">@{username}</span>}
          <span className="truncate text-sm text-muted-foreground">{user?.email}</span>
        </div>
      </CardContent>
    </Card>
  );
}
