import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { TooltipProvider } from '@/components/ui/tooltip';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
// Each page is loaded when it is first opened.
const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

void createInertiaApp({
  title: (title) => (title ? `${title} - ${appName}` : appName),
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
