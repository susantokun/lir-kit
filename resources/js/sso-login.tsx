import { router, usePage } from '@inertiajs/react';
import { KeyRoundIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from './ui/button';
import { t } from './adapters';
import {
  SessionConflictDialog,
  type SessionConflict,
} from './session-conflict-dialog';

/** Bagian SSO dari props LirKit::loginProps(). */
export type SsoProps = {
  /** `only`: SSO satu-satunya jalan masuk, jadi halaman tidak menampilkan yang lain. */
  ssoLogin: { label: string; url: string; only?: boolean } | null;
  ssoConflict: SessionConflict | null;
};

/**
 * Tombol "masuk dengan SSO" di halaman login; tidak tampil selama SSO mati. Tombolnya tautan biasa karena browser
 * sendiri yang harus pergi ke penyedia. Setelah kembali, bertanya dulu sebelum mengakhiri sesi orang itu di tempat
 * lain. Bila SSO satu-satunya jalan masuk, ini tombol utama dan menampilkan alasan gagal masuk (halaman tidak punya
 * form lain untuk menampilkannya).
 */
export function SsoLogin({ ssoLogin, ssoConflict }: SsoProps) {
  const [leaving, setLeaving] = useState(false);
  const [busy, setBusy] = useState(false);
  const failed = usePage<{ errors?: Record<string, string> }>().props.errors?.email;

  if (!ssoLogin) {
    return null;
  }

  return (
    <>
      <div className="flex flex-col gap-3">
        {ssoLogin.only ? (
          failed && (
            <p role="alert" className="text-sm text-destructive">
              {failed}
            </p>
          )
        ) : (
          <div className="flex items-center gap-3 text-xs text-muted-foreground">
            <span className="h-px flex-1 bg-border" />
            {t('atau')}
            <span className="h-px flex-1 bg-border" />
          </div>
        )}
        <Button
          variant={ssoLogin.only ? 'default' : 'outline'}
          size="lg"
          className="w-full"
          nativeButton={false}
          render={<a href={ssoLogin.url} onClick={() => setLeaving(true)} />}
        >
          <KeyRoundIcon data-icon="inline-start" />
          {leaving
            ? t('Mengalihkan…')
            : t('Masuk dengan {name}', { name: ssoLogin.label })}
        </Button>
      </div>
      <SessionConflictDialog
        conflict={ssoConflict}
        busy={busy}
        onCancel={() => router.post('/login/sso/cancel')}
        onContinue={() =>
          router.post(
            '/login/sso/continue',
            {},
            {
              onStart: () => setBusy(true),
              onFinish: () => setBusy(false),
            },
          )
        }
      />
    </>
  );
}
