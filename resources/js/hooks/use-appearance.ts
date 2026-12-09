import { useCallback, useEffect, useState } from 'react';
import { rememberPreference } from '../preferences';
import { pointerOrigin, revealTheme } from '../theme-transition';

export type Appearance = 'light' | 'dark' | 'system';

const KEY = 'appearance';

/** Memberi tahu semua kontrol di halaman bahwa tema berubah, agar semuanya sama. */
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

    // Tanpa pilihan sendiri, orang mendapat default dari Pengaturan > Desain (lihat design.ts).
    const value =
        localStorage.getItem(KEY) ?? document.documentElement.dataset.lirAppearance;

    return value === 'dark' || value === 'system' ? value : 'light';
}

/** Menampilkan tema di browser ini dan memberi tahu semua kontrol. */
export function pickAppearance(mode: Appearance): void {
    localStorage.setItem(KEY, mode);
    apply(mode);
    window.dispatchEvent(new CustomEvent<Appearance>(CHANGED, { detail: mode }));
}

/** Tema terang, gelap, atau ikut sistem, disimpan di localStorage dan di akun, lalu diterapkan ke <html>. */
export function useAppearance() {
    const [appearance, setAppearance] = useState<Appearance>('light');

    // Baca pilihan tersimpan setelah mount: render server tidak punya localStorage, dan ini menjaga hydration tetap sama.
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
        // Terang/gelap baru menyebar dalam lingkaran dari tombol yang terakhir diklik.
        revealTheme(pointerOrigin(), () => pickAppearance(mode));
        rememberPreference({ appearance: mode });
    }, []);

    return { appearance, update };
}
