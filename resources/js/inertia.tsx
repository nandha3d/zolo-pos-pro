import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';
import { initThemeFromStorage } from '@/design-system/theme-switcher';

initThemeFromStorage();

const pages = import.meta.glob<{ default: ComponentType<Record<string, unknown>> }>('./Pages/**/*.tsx');

void createInertiaApp({
    resolve: async (name) => {
        const loader = pages[`./Pages/${name}.tsx`];
        if (!loader) {
            throw new Error(`Inertia page not found: ./Pages/${name}.tsx`);
        }

        const mod = await loader();

        return mod.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
