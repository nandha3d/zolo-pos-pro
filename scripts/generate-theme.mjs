import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const tokensPath = path.join(root, 'resources/design-system/tokens.json');
const cssOutPath = path.join(root, 'resources/css/theme.generated.css');
const tsOutPath = path.join(root, 'resources/js/design-system/tokens.generated.ts');

const tokens = JSON.parse(fs.readFileSync(tokensPath, 'utf8'));

function flattenVars(obj, prefix = 'z') {
    const lines = [];
    for (const [key, value] of Object.entries(obj)) {
        if (key === 'version' || key === 'brand') continue;
        if (value && typeof value === 'object') {
            lines.push(...flattenVars(value, `${prefix}-${key}`));
        } else {
            lines.push(`  --${prefix}-${key}: ${value};`);
        }
    }
    return lines;
}

const cssLines = [
    '/* AUTO-GENERATED FROM resources/design-system/tokens.json — DO NOT EDIT MANUALLY */',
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
    '@media (prefers-reduced-motion: reduce) {',
    '  :root {',
    '    --z-motion-fast: 0ms;',
    '    --z-motion-normal: 0ms;',
    '  }',
    '}',
    '',
];

const tsLines = [
    '// AUTO-GENERATED FROM resources/design-system/tokens.json — DO NOT EDIT MANUALLY',
    `export const DESIGN_TOKENS = ${JSON.stringify(tokens, null, 2)} as const;`,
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
console.log('Generated theme.generated.css and tokens.generated.ts');
