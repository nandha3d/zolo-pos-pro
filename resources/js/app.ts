import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import * as bootstrap from 'bootstrap';
import jQuery from 'jquery';
import { applyTheme, initThemeFromStorage, isValidThemeId } from './design-system/theme-switcher';
import type { ThemeMode } from './design-system/tokens.generated';

declare global {
    interface Window {
        $: typeof jQuery;
        jQuery: typeof jQuery;
        bootstrap: typeof bootstrap;
    }
}

window.$ = window.jQuery = jQuery;
window.bootstrap = bootstrap;

document.addEventListener('DOMContentLoaded', () => {
    const current = initThemeFromStorage();

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        new bootstrap.Tooltip(el);
    });

    const themeSelect = document.getElementById('zolo-theme-select') as HTMLSelectElement | null;
    const modeToggle = document.getElementById('zolo-mode-toggle') as HTMLButtonElement | null;

    if (themeSelect) {
        themeSelect.value = current.themeId;
        themeSelect.addEventListener('change', () => {
            const nextTheme = themeSelect.value;
            if (isValidThemeId(nextTheme)) {
                const mode = (document.documentElement.getAttribute('data-mode') === 'dark' ? 'dark' : 'light') as ThemeMode;
                applyTheme(nextTheme, mode);
            }
        });
    }

    modeToggle?.addEventListener('click', () => {
        const curTheme = document.documentElement.getAttribute('data-theme') ?? 'stitch-ember';
        const curMode = document.documentElement.getAttribute('data-mode') === 'dark' ? 'dark' : 'light';
        const nextMode: ThemeMode = curMode === 'dark' ? 'light' : 'dark';
        if (isValidThemeId(curTheme)) {
            applyTheme(curTheme, nextMode);
        }
    });
});
