import { api } from './adapters';

export type Preferences = {
  appearance: 'light' | 'dark' | 'system' | null;
  sidebar_open: boolean | null;
};

/* Set by the page frames: only a signed-in person has somewhere to keep a choice. */
let signedIn = false;

export function setSignedIn(value: boolean): void {
  signedIn = value;
}

/** Keeps a choice on the person's account. The browser already shows it, so a failure is left alone. */
export function rememberPreference(
  choice: Partial<{ appearance: string; sidebar_open: boolean }>,
): void {
  if (signedIn) {
    void api('/preferences', { method: 'PUT', body: choice }).catch(() => undefined);
  }
}
