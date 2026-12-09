import { useEffect, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

const SLOT_ID = 'lir-kit-page-actions';

/** Tempat di header halaman untuk tombol PageActions (SettingsLayout merendernya di samping judul). */
export function PageActionsSlot() {
  return (
    <div
      id={SLOT_ID}
      className="flex flex-wrap items-center gap-2 empty:hidden"
    />
  );
}

/**
 * Menaruh tombol di header halaman, di samping judul, dari mana pun di dalam halaman. Bila layout di sekitarnya
 * tidak punya slot (layout sendiri), tombol tetap di tempat ditulis.
 */
export function PageActions({ children }: { children: ReactNode }) {
  const [slot, setSlot] = useState<HTMLElement | null>(null);

  useEffect(() => {
    setSlot(document.getElementById(SLOT_ID));
  }, []);

  return slot ? (
    createPortal(children, slot)
  ) : (
    <div className="flex justify-end">{children}</div>
  );
}
