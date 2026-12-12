import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';

// Lonceng notifikasi playground mendengar Reverb lewat window.Echo (lihat echo.ts).
import './echo';

// Halaman milik playground, ditambah halaman starter (stubs/starter/js/pages): berkas yang sama dengan yang diterbitkan proyek.
const playgroundPages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx', {
    eager: true,
});
const starterPages = import.meta.glob<{ default: ComponentType }>('../../../stubs/starter/js/pages/**/*.tsx', {
    eager: true,
});
const pages: Record<string, { default: ComponentType }> = {
    ...playgroundPages,
    ...Object.fromEntries(
        Object.entries(starterPages).map(([path, page]) => [path.replace('../../../stubs/starter/js/pages/', './pages/'), page]),
    ),
};

void createInertiaApp({
    title: (title, page) => {
        const name = (page?.props.site as { name?: string } | undefined)?.name ?? 'LIR-KIT';

        return title ? `${title} - ${name}` : name;
    },
    resolve: (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Halaman playground tidak ada: ${name}`);
        }

        return page;
    },
});
