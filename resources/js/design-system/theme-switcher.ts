import { THEME_CATALOG, type ThemeId, type ThemeMode } from './tokens.generated';

const THEME_KEY = 'zolo_ui_theme';
const MODE_KEY = 'zolo_ui_mode';

export function isValidThemeId(id: string): id is ThemeId {
    return THEME_CATALOG.some((t) => t.id === id);
}

export function applyTheme(themeId: ThemeId, mode: ThemeMode): void {
    document.documentElement.setAttribute('data-theme', themeId);
    document.documentElement.setAttribute('data-mode', mode);
    if (typeof localStorage !== 'undefined') {
        localStorage.setItem(THEME_KEY, themeId);
        localStorage.setItem(MODE_KEY, mode);
    }
}

export function initThemeFromStorage(): { themeId: ThemeId; mode: ThemeMode } {
    const savedTheme = typeof localStorage !== 'undefined' ? localStorage.getItem(THEME_KEY) : null;
    const savedMode = typeof localStorage !== 'undefined' ? localStorage.getItem(MODE_KEY) : null;
    const themeId: ThemeId = savedTheme && isValidThemeId(savedTheme) ? savedTheme : 'stitch-ember';
    const mode: ThemeMode = savedMode === 'dark' ? 'dark' : 'light';
    applyTheme(themeId, mode);
    return { themeId, mode };
}
