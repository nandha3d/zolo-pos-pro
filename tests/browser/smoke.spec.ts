import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

test('Vite production manifest contains all required B02 entrypoints', () => {
    const manifestPath = path.resolve(process.cwd(), 'public/build/manifest.json');
    expect(fs.existsSync(manifestPath)).toBe(true);

    const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8')) as Record<string, { file: string }>;
    const required = [
        'resources/css/app.css',
        'resources/css/pos.css',
        'resources/js/app.ts',
        'resources/js/pos.ts',
        'resources/js/kitchen.ts',
        'resources/js/bar.ts',
        'resources/js/waiter.ts',
        'resources/js/customer-display.ts',
        'resources/js/online-order.ts',
        'resources/js/admin.ts',
        'resources/js/table-designer.ts',
        'resources/js/platform.ts',
        'resources/js/saas-ui.ts',
    ];

    for (const entry of required) {
        expect(manifest[entry]).toBeDefined();
        const builtAsset = path.resolve(process.cwd(), 'public/build', manifest[entry].file);
        expect(fs.existsSync(builtAsset)).toBe(true);
    }
});
