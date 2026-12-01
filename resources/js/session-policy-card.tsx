import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { ApiError, api, notify, t } from './adapters';
import { NoticeDialog } from './shell/notice-dialog';

type Policy = { single_session: boolean };

/**
 * Pengaturan > Metode Masuk: whether an account may be signed in at only one place. Asks before saving. Renders
 * nothing when that part of the kit is off.
 */
export function SessionPolicyCard() {
  const [policy, setPolicy] = useState<Policy | null>(null);
  const [asking, setAsking] = useState<boolean | null>(null);
  const [saving, setSaving] = useState(false);
  // Known to be off from the shared prop `features`: no request that could only answer 404.
  const off = usePage<{ features?: Record<string, boolean> }>().props.features?.sessions === false;
  const [missing, setMissing] = useState(off);

  useEffect(() => {
    if (off) {
      return;
    }

    api<Policy>('/session-policy')
      .then(setPolicy)
      .catch((e: ApiError) => {
        if (e.status === 404) {
          setMissing(true);
        } else {
          notify(e.message, true);
        }
      });
  }, [off]);

  if (missing) {
    return null;
  }

  const save = async () => {
    setSaving(true);

    try {
      setPolicy(
        await api<Policy>('/session-policy', {
          method: 'PUT',
          body: { single_session: asking },
        }),
      );
      notify(t('Keamanan sesi disimpan.'));
    } catch (e) {
      notify((e as ApiError).message, true);
    } finally {
      setSaving(false);
      setAsking(null);
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Keamanan sesi')}</CardTitle>
        <CardDescription>{t('Berapa perangkat yang boleh memakai satu akun bersamaan.')}</CardDescription>
      </CardHeader>
      <CardContent>
        {policy === null ? (
          <Skeleton className="h-20 w-full" />
        ) : (
          <Field orientation="horizontal" className="items-start">
            <Switch
              id="single-session"
              checked={policy.single_session}
              disabled={saving}
              onCheckedChange={(on: boolean) => setAsking(on)}
            />
            <div className="flex flex-col gap-1">
              <FieldLabel htmlFor="single-session">
                {t('Satu sesi aktif per akun')}
                {saving && <Spinner />}
              </FieldLabel>
              <FieldDescription>
                {t(
                  'Saat akun yang sedang masuk dipakai login lagi, pengguna diminta konfirmasi. Jika dilanjutkan, sesi lama otomatis berakhir. Pengguna di beberapa perusahaan mengikuti aturan yang paling ketat.',
                )}
              </FieldDescription>
            </div>
          </Field>
        )}
      </CardContent>
      <NoticeDialog
        open={asking !== null}
        tone={asking ? 'info' : 'warning'}
        title={asking ? t('Aktifkan satu sesi per akun?') : t('Izinkan banyak sesi per akun?')}
        description={
          asking
            ? t('Berlaku mulai login berikutnya: masuk di perangkat baru akan mengakhiri sesi yang lama.')
            : t('Satu akun bisa dipakai di beberapa perangkat sekaligus.')
        }
        confirmLabel={t('Ya, simpan')}
        busy={saving}
        onConfirm={() => void save()}
        onCancel={() => setAsking(null)}
        dismissible
      />
    </Card>
  );
}
