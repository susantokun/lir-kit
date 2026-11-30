import { useCallback, useEffect, useState } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

const KEY = 'appearance';

/** Tells every control on the page that the theme changed, so they all show the same one. */
const CHANGED = 'lir-kit:appearance';

const prefersDark = (): boolean =>
    window.matchMedia('(prefers-color-scheme: dark)').matches;

function apply(mode: Appearance): void {
    document.documentElement.classList.toggle(
        'dark',
        mode === 'dark' || (mode === 'system' && prefersDark()),
    );
}

function stored(): Appearance {
    if (typeof localStorage === 'undefined') {
        return 'light';
    }

    // Without a pick of their own, people get the default set in Pengaturan > Desain (see design.ts).
    const value =
        localStorage.getItem(KEY) ?? document.documentElement.dataset.lirAppearance;

    return value === 'dark' || value === 'system' ? value : 'light';
}

/** Light, dark or follow-the-system theme, persisted in localStorage and applied to <html>. */
export function useAppearance() {
    const [appearance, setAppearance] = useState<Appearance>('light');

    // Read the saved choice after mount: the server render has no localStorage, and this keeps hydration identical.
    useEffect(() => setAppearance(stored()), []);

    useEffect(() => {
        const follow = (event: Event) =>
            setAppearance((event as CustomEvent<Appearance>).detail);
        window.addEventListener(CHANGED, follow);

        return () => window.removeEventListener(CHANGED, follow);
    }, []);

    useEffect(() => {
        if (appearance !== 'system') return;

        const query = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = () => apply('system');
        query.addEventListener('change', onChange);

        return () => query.removeEventListener('change', onChange);
    }, [appearance]);

    const update = useCallback((mode: Appearance) => {
        localStorage.setItem(KEY, mode);
        setAppearance(mode);
        apply(mode);
        window.dispatchEvent(new CustomEvent<Appearance>(CHANGED, { detail: mode }));
    }, []);

    return { appearance, update };
}
