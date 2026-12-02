import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const tokensPath = path.join(root, 'resources/design-system/tokens.json');
const themesPath = path.join(root, 'resources/design-system/themes.json');
const cssOutPath = path.join(root, 'resources/css/theme.generated.css');
const tsOutPath = path.join(root, 'resources/js/design-system/tokens.generated.ts');

const tokens = JSON.parse(fs.readFileSync(tokensPath, 'utf8'));
const { themes } = JSON.parse(fs.readFileSync(themesPath, 'utf8'));

const POS_LAYOUTS = [
    { id: 'stitch-3col', name: 'Stitch 3-Column (Orders | Cart | Catalog)' },
    { id: 'classic-2col', name: 'Classic 2-Column (Cart Left | Catalog Right)' },
    { id: 'catalog-first', name: 'Catalog First (Catalog Left | Cart Right)' },
    { id: 'compact-touch', name: 'Compact Touch (1024x600 Large Tiles)' },
    { id: 'wide-4col', name: 'Ultrawide 4-Column (Orders | Cart | Catalog | Quick Keys)' },
    { id: 'bottom-dock', name: 'Tablet Portrait (Catalog Top | Cart Bottom Dock)' },
    { id: 'mobile-tabbed', name: 'Mobile Tabbed (Single-Pane Switcher)' },
    { id: 'kiosk-grid', name: 'Quick-Serve Kiosk (Large Grid + Cart Drawer)' },
    { id: 'supermarket-scan', name: 'Supermarket Scan (Full-Width Barcode Table)' },
    { id: 'split-rail', name: 'Split Rail (Category Rail | Catalog | Cart)' },
];

function flattenVars(obj, prefix = 'z') {
    const lines = [];
    for (const [key, value] of Object.entries(obj)) {
        if (['version', 'brand', 'defaultTheme', 'defaultMode'].includes(key)) continue;
        if (value && typeof value === 'object') {
            lines.push(...flattenVars(value, `${prefix}-${key}`));
        } else {
            lines.push(`  --${prefix}-${key}: ${value};`);
        }
    }
    return lines;
}

function formatModeBlock(selector, modeTokens) {
    const vars = Object.entries(modeTokens).map(([k, v]) => `  --z-color-${k}: ${v};`);
    return `${selector} {\n${vars.join('\n')}\n}`;
}

const cssLines = [
    '/* AUTO-GENERATED FROM resources/design-system/tokens.json & themes.json — DO NOT EDIT MANUALLY */',
    ':root {',
    ...flattenVars(tokens),
    '  --bs-primary: var(--z-color-primary);',
    '  --bs-secondary: var(--z-color-secondary);',
    '  --bs-success: var(--z-color-success);',
    '  --bs-warning: var(--z-color-warning);',
    '  --bs-danger: var(--z-color-danger);',
    '  --bs-info: var(--z-color-info);',
    '  --bs-body-bg: var(--z-color-canvas);',
    '  --bs-body-color: var(--z-color-text-default);',
    '  --bs-border-color: var(--z-color-border-default);',
    '  --bs-link-color: var(--z-color-text-link);',
    '}',
    '',
];

for (const theme of themes) {
    cssLines.push(formatModeBlock(`[data-theme="${theme.id}"][data-mode="light"]`, theme.light));
    cssLines.push(formatModeBlock(`[data-theme="${theme.id}"][data-mode="dark"]`, theme.dark));
}

cssLines.push(
    '',
    '@media (prefers-reduced-motion: reduce) {',
    '  :root {',
    '    --z-motion-fast: 0ms;',
    '    --z-motion-normal: 0ms;',
    '  }',
    '}',
    '',
);

const tsLines = [
    '// AUTO-GENERATED FROM resources/design-system/tokens.json & themes.json — DO NOT EDIT MANUALLY',
    `export const DESIGN_TOKENS = ${JSON.stringify(tokens, null, 2)} as const;`,
    '',
    `export const THEME_CATALOG = ${JSON.stringify(
        themes.map((t) => ({ id: t.id, name: t.name })),
        null,
        2,
    )} as const;`,
    '',
    `export const POS_LAYOUTS = ${JSON.stringify(POS_LAYOUTS, null, 2)} as const;`,
    '',
    'export type ThemeId = (typeof THEME_CATALOG)[number][\'id\'];',
    'export type ThemeMode = \'light\' | \'dark\';',
    'export type PosLayoutId = (typeof POS_LAYOUTS)[number][\'id\'];',
    '',
    'export function readCssToken(name: string): string {',
    '    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();',
    '}',
    '',
];

fs.mkdirSync(path.dirname(cssOutPath), { recursive: true });
fs.mkdirSync(path.dirname(tsOutPath), { recursive: true });
fs.writeFileSync(cssOutPath, cssLines.join('\n'), 'utf8');
fs.writeFileSync(tsOutPath, tsLines.join('\n'), 'utf8');
console.log(`Generated ${themes.length} light/dark themes and ${POS_LAYOUTS.length} POS layouts.`);
