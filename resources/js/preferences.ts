import { api } from './adapters';

export type Preferences = {
  appearance: 'light' | 'dark' | 'system' | null;
  sidebar_open: boolean | null;
  /** Null: ikut perangkat. */
  reduce_motion?: boolean | null;
  /** Susunan kartu per halaman (lihat dashboard-grid.tsx). PHP mengirim [] bila kosong. */
  layouts?: Record<string, LayoutItem[]> | LayoutItem[][];
};

/** Satu kartu di susunan halaman: urutannya dari letaknya di larik. */
export type LayoutItem = { id: string; size?: string; hidden?: boolean };

/* Diatur oleh bingkai halaman: hanya orang yang masuk yang punya tempat menyimpan pilihan. */
let signedIn = false;

export function setSignedIn(value: boolean): void {
  signedIn = value;
}

/** Menyimpan pilihan di akun. Browser sudah menampilkannya, jadi kegagalan dibiarkan. */
export function rememberPreference(
  choice: Partial<{
    appearance: string;
    sidebar_open: boolean;
    reduce_motion: boolean;
    /** Null mengembalikan halaman itu ke susunan bawaannya. */
    layout: { key: string; items: LayoutItem[] | null };
  }>,
): void {
  if (signedIn) {
    void api('/preferences', { method: 'PUT', body: choice }).catch(() => undefined);
  }
}
