import { useEffect, useState } from 'react';
import { t } from '../adapters';
import { NoticeDialog } from './notice-dialog';

/** A change the person is asked about first, such as another theme or language. */
export type SwitchRequest = {
  title: string;
  description: string;
  run: () => void | Promise<unknown>;
};

const SWITCH_EVENT = 'lir-kit:confirm-switch';

/**
 * Asks before making the change. SwitchConfirm (mounted once in the page frame) shows the question, so it also works
 * from a menu that closes when clicked. A frame without it makes the change right away.
 */
export function askToSwitch(request: SwitchRequest): void {
  const event = new CustomEvent<SwitchRequest>(SWITCH_EVENT, {
    detail: request,
    cancelable: true,
  });

  if (window.dispatchEvent(event)) {
    void request.run();
  }
}

export function SwitchConfirm() {
  const [request, setRequest] = useState<SwitchRequest | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const show = (event: Event) => {
      if (!event.defaultPrevented) {
        event.preventDefault();
        setRequest((event as CustomEvent<SwitchRequest>).detail);
      }
    };
    window.addEventListener(SWITCH_EVENT, show);

    return () => window.removeEventListener(SWITCH_EVENT, show);
  }, []);

  const confirm = async () => {
    setBusy(true);

    try {
      await request?.run();
    } finally {
      setBusy(false);
      setRequest(null);
    }
  };

  return (
    <NoticeDialog
      open={request !== null}
      title={request?.title ?? ''}
      description={request?.description}
      confirmLabel={t('Ya, ganti')}
      busy={busy}
      onConfirm={() => void confirm()}
      onCancel={() => setRequest(null)}
      dismissible
    />
  );
}
