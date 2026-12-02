import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

function collectBladeFiles(dir: string): string[] {
    const out: string[] = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            out.push(...collectBladeFiles(full));
        } else if (entry.name.endsWith('.blade.php')) {
            out.push(full);
        }
    }
    return out;
}

test('All Blade views are free of legacy branding, AI UI, eval, and missing CSRF on POST forms', () => {
    const viewsDir = path.resolve(process.cwd(), 'resources/views');
    const files = collectBladeFiles(viewsDir);
    expect(files.length).toBeGreaterThanOrEqual(15);

    for (const file of files) {
        const content = fs.readFileSync(file, 'utf8');
        expect(content).not.toMatch(/iRestora|Door\s*Soft|Uninstall_License|eval\(|ai-forecast|ai-purchase|ai-widgets/i);
        if (/method=["']POST["']/i.test(content)) {
            expect(content).toContain('@csrf');
        }
    }
});
