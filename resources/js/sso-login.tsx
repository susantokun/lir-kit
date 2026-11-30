import { router } from '@inertiajs/react';
import { KeyRoundIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { t } from './adapters';
import {
  SessionConflictDialog,
  type SessionConflict,
} from './session-conflict-dialog';

/** The SSO part of the props from LirKit::loginProps(). */
export type SsoProps = {
  ssoLogin: { label: string; url: string } | null;
  ssoConflict: SessionConflict | null;
};

/**
 * The "sign in with SSO" button of the login page; renders nothing while SSO is off. The button is a plain link,
 * because the browser itself has to travel to the provider. After coming back, it asks before ending a session the
 * person still has elsewhere.
 */
export function SsoLogin({ ssoLogin, ssoConflict }: SsoProps) {
  const [leaving, setLeaving] = useState(false);
  const [busy, setBusy] = useState(false);

  if (!ssoLogin) {
    return null;
  }

  return (
    <>
      <div className="flex flex-col gap-3">
        <div className="flex items-center gap-3 text-xs text-muted-foreground">
          <span className="h-px flex-1 bg-border" />
          {t('atau')}
          <span className="h-px flex-1 bg-border" />
        </div>
        <Button
          variant="outline"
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
