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

describe('UI Governance & CI Enforcement Scripts', () => {
    it('passes on the repository', () => {
        expect(runUiLint()).toEqual([]);
        expect(runThemeCheck()).toEqual([]);
        expect(runComponentCheck()).toEqual([]);
        expect(runParityCheck()).toEqual([]);
    });

    it('rejects intentionally violating Blade, TS, and CSS fixtures', () => {
        const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'zolo-ui-lint-'));
        try {
            fs.mkdirSync(path.join(tmp, 'resources/views/bad'), { recursive: true });
            fs.mkdirSync(path.join(tmp, 'resources/js/bad'), { recursive: true });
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
                path.join(tmp, 'resources/design-system/tokens.json'),
                JSON.stringify({ color: { primary: '#6d3be0' } }),
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/css/theme.generated.css'),
                ':root { --z-color-primary: #6d3be0; }',
            );
            fs.writeFileSync(
                path.join(tmp, 'resources/css/bad.css'),
                '.raw { color: #ff0000; }',
            );

            const uiViolations = runUiLint(tmp);
            expect(uiViolations.some((v: { rule: string }) => v.rule === 'UI002')).toBe(true);
            expect(uiViolations.some((v: { rule: string }) => v.rule === 'UI003')).toBe(true);

            const themeViolations = runThemeCheck(tmp);
            expect(themeViolations.some((v: { rule: string }) => v.rule === 'UI001')).toBe(true);
        } finally {
            fs.rmSync(tmp, { recursive: true, force: true });
        }
    });
});
