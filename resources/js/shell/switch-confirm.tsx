import { useEffect, useState } from 'react';
import { t } from '../adapters';
import { NoticeDialog } from './notice-dialog';

/** Perubahan yang ditanyakan dulu, seperti tema atau bahasa lain. */
export type SwitchRequest = {
  title: string;
  description: string;
  run: () => void | Promise<unknown>;
};

const SWITCH_EVENT = 'lir-kit:confirm-switch';

/**
 * Bertanya sebelum mengubah. SwitchConfirm (dipasang sekali di bingkai halaman) menampilkan pertanyaannya, jadi
 * tetap jalan dari menu yang menutup saat diklik. Bingkai tanpa itu langsung mengubah.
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
