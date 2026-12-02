import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import * as bootstrap from 'bootstrap';
import jQuery from 'jquery';
import { applyTheme, initThemeFromStorage, isValidThemeId } from './design-system/theme-switcher';
import type { ThemeMode } from './design-system/tokens.generated';
import { initPurchaseItems } from './purchase-items';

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
    initPurchaseItems();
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

    const sidebar = document.getElementById('zolo-sidebar');
    const collapseBtn = document.getElementById('zolo-sidebar-collapse');
    if (sidebar && collapseBtn) {
        const savedCollapse = typeof localStorage !== 'undefined' && localStorage.getItem('zolo_sidebar_collapsed') === 'true';
        sidebar.setAttribute('data-collapsed', savedCollapse ? 'true' : 'false');
        collapseBtn.addEventListener('click', () => {
            const next = sidebar.getAttribute('data-collapsed') !== 'true';
            sidebar.setAttribute('data-collapsed', next ? 'true' : 'false');
            if (typeof localStorage !== 'undefined') {
                localStorage.setItem('zolo_sidebar_collapsed', next ? 'true' : 'false');
            }
        });
    }

    document.querySelectorAll<HTMLButtonElement>('.z-nav-group-toggle').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const group = toggle.closest('.z-nav-group');
            const submenuId = toggle.getAttribute('aria-controls');
            const submenu = submenuId ? document.getElementById(submenuId) : null;
            if (!group || !submenu) return;
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            const next = !expanded;
            toggle.setAttribute('aria-expanded', next ? 'true' : 'false');
            group.setAttribute('data-expanded', next ? 'true' : 'false');
            submenu.hidden = !next;
            const plus = toggle.querySelector('.z-nav-plus');
            if (plus) plus.textContent = next ? '−' : '+';
        });
    });

    const sidebarSearch = document.getElementById('zolo-sidebar-search') as HTMLInputElement | null;
    sidebarSearch?.addEventListener('input', () => {
        const term = sidebarSearch.value.trim().toLowerCase();
        document.querySelectorAll<HTMLElement>('.z-nav-section').forEach((section) => {
            let sectionVisible = 0;
            section.querySelectorAll<HTMLElement>('.z-nav-group').forEach((group) => {
                let childMatches = 0;
                group.querySelectorAll<HTMLElement>('.z-nav-sublink').forEach((link) => {
                    const label = link.dataset.navLabel ?? '';
                    const match = !term || label.includes(term);
                    link.hidden = !match;
                    if (match) childMatches++;
                });
                const toggle = group.querySelector<HTMLButtonElement>('.z-nav-group-toggle');
                const parentLabel = toggle?.dataset.navLabel ?? '';
                const showGroup = !term || childMatches > 0 || parentLabel.includes(term);
                group.hidden = !showGroup;
                const submenuId = toggle?.getAttribute('aria-controls');
                const submenu = submenuId ? document.getElementById(submenuId) : null;
                if (submenu && term && childMatches > 0) {
                    submenu.hidden = false;
                    toggle?.setAttribute('aria-expanded', 'true');
                }
                if (showGroup) sectionVisible++;
            });
            section.querySelectorAll<HTMLElement>(':scope > .d-flex > a.z-nav-link').forEach((link) => {
                const match = !term || (link.dataset.navLabel ?? '').includes(term);
                link.hidden = !match;
                if (match) sectionVisible++;
            });
            section.hidden = sectionVisible === 0;
        });
    });
});
