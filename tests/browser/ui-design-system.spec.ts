import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const viewports = [
    { name: 'desktop', width: 1440, height: 900 },
    { name: 'tablet', width: 768, height: 1024 },
    { name: 'pos', width: 1024, height: 600 },
    { name: 'mobile', width: 390, height: 844 },
];

for (const vp of viewports) {
    test(`Design system tokens and 44px touch targets hold at ${vp.name} (${vp.width}x${vp.height})`, async ({ page }) => {
        const manifestPath = path.resolve(process.cwd(), 'public/build/manifest.json');
        const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8')) as Record<string, { file: string }>;
        const posCss = fs.readFileSync(path.resolve(process.cwd(), 'public/build', manifest['resources/css/pos.css'].file), 'utf8');

        const consoleErrors: string[] = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error') consoleErrors.push(msg.text());
        });

        await page.setViewportSize({ width: vp.width, height: vp.height });
        await page.setContent(`
            <!DOCTYPE html>
            <html lang="en">
            <head><style>${posCss}</style></head>
            <body>
                <header class="pos-header-bar z-sidebar p-2">
                    <span>Zolo-POS- Pro</span>
                    <button class="btn z-btn z-btn--primary" id="test-primary-btn">Pay &amp; Print</button>
                </header>
                <main class="p-3">
                    <div class="z-metric-card">
                        <div class="z-metric-card__label">Today Sales</div>
                        <div class="z-metric-card__value">1,250.00</div>
                    </div>
                </main>
            </body>
            </html>
        `);

        const primaryToken = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--z-color-primary').trim(),
        );
        expect(primaryToken).toBe('#6d3be0');

        const btnBox = await page.locator('#test-primary-btn').boundingBox();
        expect(btnBox).not.toBeNull();
        expect(btnBox!.height).toBeGreaterThanOrEqual(44);

        const hasHorizontalOverflow = await page.evaluate(
            () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
        );
        expect(hasHorizontalOverflow).toBe(false);
        expect(consoleErrors).toEqual([]);

        const baselineDir = path.resolve(process.cwd(), 'docs/ui/visual-baselines');
        fs.mkdirSync(baselineDir, { recursive: true });
        await page.screenshot({ path: path.join(baselineDir, `pos-shell-${vp.name}.png`), fullPage: true });
    });
}
