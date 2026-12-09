import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from './ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from './ui/card';
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from './ui/field';
import { Input } from './ui/input';
import { Skeleton } from './ui/skeleton';
import { Spinner } from './ui/spinner';
import { Switch } from './ui/switch';
import { ApiError, api, notify, t } from './adapters';

type Settings = { enabled: boolean; days: number; new_device: boolean };

/**
 * Pengaturan > Metode Masuk: email peringatan ke pemilik akun saat akunnya dipakai masuk lagi setelah lama tidak dipakai,
 * atau dari perangkat baru (GET/PUT /lir-kit/login-notice). Tidak menampilkan apa pun bila bagian sesi mati.
 */
export function LoginNoticeCard() {
  const [saved, setSaved] = useState<Settings | null>(null);
  const [form, setForm] = useState<Settings | null>(null);
  const [days, setDays] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const off = usePage<{ features?: Record<string, boolean> }>().props.features?.sessions === false;
  const [missing, setMissing] = useState(off);

  const load = (settings: Settings) => {
    setSaved(settings);
    setForm(settings);
    setDays(String(settings.days));
  };

  useEffect(() => {
    if (off) {
      return;
    }

    api<Settings>('/login-notice')
      .then(load)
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

  const dirty =
    form !== null &&
    saved !== null &&
    (form.enabled !== saved.enabled || form.new_device !== saved.new_device || days !== String(saved.days));

  const save = async () => {
    if (form === null) {
      return;
    }

    setSaving(true);
    setError(null);

    try {
      load(await api<Settings>('/login-notice', { method: 'PUT', body: { ...form, days: Number(days) } }));
      notify(t('Peringatan masuk disimpan.'));
    } catch (e) {
      const err = e as ApiError;
      setError(err.errors?.days?.[0] ?? null);
      notify(err.message, true);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('Peringatan masuk')}</CardTitle>
        <CardDescription>
          {t('Email ke pemilik akun saat akunnya dipakai masuk dalam keadaan yang tidak biasa, agar ia tahu bila bukan dirinya.')}
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-5">
        {form === null ? (
          <Skeleton className="h-20 w-full" />
        ) : (
          <>
            <Field orientation="horizontal" className="items-start">
              <Switch
                id="login-notice"
                checked={form.enabled}
                disabled={saving}
                onCheckedChange={(on: boolean) => setForm({ ...form, enabled: on })}
              />
              <FieldContent>
                <FieldLabel htmlFor="login-notice">{t('Kirim email peringatan masuk')}</FieldLabel>
                <FieldDescription>
                  {t('Masuk pertama kali tidak diperingatkan. Bila email gagal terkirim, orangnya tetap bisa masuk.')}
                </FieldDescription>
              </FieldContent>
            </Field>

            {form.enabled && (
              <>
                <Field data-invalid={!!error}>
                  <FieldLabel htmlFor="login-notice-days">{t('Saat masuk lagi setelah tidak dipakai selama')}</FieldLabel>
                  <div className="flex items-center gap-2">
                    <Input
                      id="login-notice-days"
                      type="number"
                      min={1}
                      max={365}
                      className="w-24"
                      value={days}
                      disabled={saving}
                      aria-invalid={!!error}
                      onChange={(e) => setDays(e.target.value)}
                    />
                    <span className="text-sm text-muted-foreground">{t('hari')}</span>
                  </div>
                  {error && <FieldError>{error}</FieldError>}
                </Field>
                <Field orientation="horizontal" className="items-start">
                  <Switch
                    id="login-notice-device"
                    checked={form.new_device}
                    disabled={saving}
                    onCheckedChange={(on: boolean) => setForm({ ...form, new_device: on })}
                  />
                  <FieldContent>
                    <FieldLabel htmlFor="login-notice-device">{t('Juga saat masuk dari perangkat baru')}</FieldLabel>
                    <FieldDescription>
                      {t('Jenis perangkat yang belum pernah dipakai akun itu. Notifikasi lonceng tetap muncul walau ini dimatikan.')}
                    </FieldDescription>
                  </FieldContent>
                </Field>
              </>
            )}
          </>
        )}
      </CardContent>
      {form !== null && (
        <CardFooter className="justify-end">
          <Button disabled={!dirty || saving} onClick={() => void save()}>
            {saving && <Spinner data-icon="inline-start" />}
            {t('Simpan')}
          </Button>
        </CardFooter>
      )}
    </Card>
  );
}
