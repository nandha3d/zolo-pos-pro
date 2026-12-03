import { describe, expect, it } from 'vitest';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
// @ts-expect-error ESM script without .d.ts
import { runUiLint } from '../../scripts/lint-ui.mjs';
// @ts-expect-error ESM script without .d.ts
import { runThemeCheck } from '../../scripts/check-theme.mjs';
// @ts-expect-error ESM script without .d.ts
import { runComponentCheck } from '../../scripts/check-components.mjs';
// @ts-expect-error ESM script without .d.ts
import { runParityCheck } from '../../scripts/check-parity.mjs';
import { THEME_CATALOG, POS_LAYOUTS } from '../../resources/js/design-system/tokens.generated';

describe('UI Governance, 20 Themes & 10 POS Layouts', () => {
    it('passes all governance checks on the repository', () => {
        expect(runUiLint()).toEqual([]);
        expect(runThemeCheck()).toEqual([]);
        expect(runComponentCheck()).toEqual([]);
        expect(runParityCheck()).toEqual([]);
    });

    it('exposes exactly 20 light/dark themes and 10 responsive POS layouts', () => {
        expect(THEME_CATALOG).toHaveLength(20);
        expect(POS_LAYOUTS).toHaveLength(10);

        const generatedCss = fs.readFileSync(path.resolve(process.cwd(), 'resources/css/theme.generated.css'), 'utf8');
        for (const t of THEME_CATALOG) {
            expect(generatedCss).toContain(`[data-theme="${t.id}"][data-mode="light"]`);
            expect(generatedCss).toContain(`[data-theme="${t.id}"][data-mode="dark"]`);
        }

        const posCss = fs.readFileSync(path.resolve(process.cwd(), 'resources/css/pos.css'), 'utf8');
        for (const l of POS_LAYOUTS) {
            expect(posCss).toContain(`[data-pos-layout="${l.id}"]`);
        }

        const layoutCss = fs.readFileSync(path.resolve(process.cwd(), 'resources/css/design-system/layouts.css'), 'utf8');
        expect(layoutCss).not.toMatch(/border-(inline-start|left):\s*[2-9]px/);
        for (const tpl of ['button', 'action-button', 'icon-button', 'link-button', 'danger-button', 'toggle-button', 'button-group']) {
            expect(fs.existsSync(path.resolve(process.cwd(), `resources/views/components/ui/${tpl}.blade.php`))).toBe(true);
        }
    });

    it('rejects intentionally violating Blade, TS, and CSS fixtures', () => {
        const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'zolo-ui-lint-'));
        try {
            fs.mkdirSync(path.join(tmp, 'resources/views/bad'), { recursive: true });
            fs.mkdirSync(path.join(tmp, 'resources/js/bad'), { recursive: true });
            fs.mkdirSync(path.join(tmp, 'resources/js/Pages/Bad'), { recursive: true });
            fs.mkdirSync(path.join(tmp, 'resources/css'), { recursive: true });
            fs.mkdirSync(path.join(tmp, 'resources/design-system'), { recursive: true });

            fs.writeFileSync(
                path.join(tmp, 'resources/views/bad/page.blade.php'),
                '<button style="color:red">Raw</button>',
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/js/bad/mod.ts'),
                "import Swal from 'sweetalert2'; document.body.innerHTML = 'x';",
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/js/Pages/Bad/Broken.tsx'),
                'export default function Broken() { return <button style={{ color: "red" }} className="border-l-2 bg-[#ff0000]">X</button>; }',
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/design-system/tokens.json'),
                JSON.stringify({ color: { primary: '#9B2F00' } }),
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/css/theme.generated.css'),
                ':root { --z-color-primary: #9B2F00; }',
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/css/bad.css'),
                '.raw { color: #ff0000; border-left: 4px solid var(--z-border-default); }',
            );

            const uiViolations = runUiLint(tmp);
            expect(uiViolations.some((v: { rule: string; file: string }) => v.rule === 'UI002' && v.file.endsWith('.blade.php'))).toBe(true);
            expect(uiViolations.some((v: { rule: string; file: string }) => v.rule === 'UI002' && v.file.endsWith('.tsx'))).toBe(true);
            expect(uiViolations.some((v: { rule: string; file: string }) => v.rule === 'UI009' && v.file.endsWith('.tsx'))).toBe(true);
            expect(uiViolations.some((v: { rule: string; file: string }) => v.rule === 'UI001' && v.file.endsWith('.tsx'))).toBe(true);
            expect(uiViolations.some((v: { rule: string }) => v.rule === 'UI003')).toBe(true);

            const themeViolations = runThemeCheck(tmp);
            expect(themeViolations.some((v: { rule: string }) => v.rule === 'UI001')).toBe(true);
            expect(themeViolations.some((v: { rule: string }) => v.rule === 'UI009')).toBe(true);
        } finally {
            fs.rmSync(tmp, { recursive: true, force: true });
        }
    });
});
