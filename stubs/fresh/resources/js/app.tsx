import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { TooltipProvider } from '@/lir-kit/ui/tooltip';

const appName = import.meta.env.VITE_APP_NAME || 'LIR-KIT';
// Tiap halaman dimuat saat pertama dibuka.
const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

void createInertiaApp({
  // Tab memakai nama dari Pengaturan > Situs: milik perusahaan selama perusahaan itu dibuka.
  title: (title, page) => {
    const name = (page?.props.site as { name?: string } | undefined)?.name ?? appName;

    return title ? `${title} - ${name}` : name;
  },
  resolve: async (name) => {
    const page = pages[`./pages/${name}.tsx`];

    if (!page) {
      throw new Error(`Halaman tidak ada: ${name}`);
    }

    return (await page()).default;
  },
  setup({ el, App, props }) {
    createRoot(el).render(
      <TooltipProvider>
        <App {...props} />
      </TooltipProvider>,
    );
  },
});
