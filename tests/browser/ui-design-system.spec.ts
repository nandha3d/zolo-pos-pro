import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { POS_LAYOUTS, THEME_CATALOG } from '../../resources/js/design-system/tokens.generated';

const viewports = [
    { name: 'wide', width: 1920, height: 1080, layout: 'wide-4col' },
    { name: 'desktop', width: 1440, height: 900, layout: 'stitch-3col' },
    { name: 'pos', width: 1024, height: 600, layout: 'compact-touch' },
    { name: 'tablet', width: 768, height: 1024, layout: 'bottom-dock' },
    { name: 'mobile', width: 390, height: 844, layout: 'mobile-tabbed' },
];

for (const vp of viewports) {
    test(`Stitch Ember tokens, 10 layouts, and 44px touch targets hold at ${vp.name} (${vp.width}x${vp.height})`, async ({ page }) => {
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
            <html lang="en" data-theme="stitch-ember" data-mode="light">
            <head><style>${posCss}</style></head>
            <body>
                <header class="pos-header-bar z-sidebar p-2">
                    <span>Zolo-POS- Pro</span>
                    <button class="btn z-btn z-btn--primary" id="test-primary-btn">Place Order</button>
                </header>
                <main class="pos-workspace p-3" id="pos-app-root" data-pos-layout="${vp.layout}">
                    <div class="pos-pane pos-pane--orders z-metric-card">
                        <div class="z-metric-card__label">Running Orders</div>
                        <div class="z-metric-card__value">#1042</div>
                    </div>
                    <div class="pos-pane pos-pane--cart z-metric-card">
                        <div class="z-metric-card__label">Total Payable</div>
                        <div class="z-metric-card__value">$34.40</div>
                    </div>
                    <div class="pos-pane pos-pane--catalog z-metric-card">
                        <div class="z-metric-card__label">Catalog</div>
                        <div class="z-metric-card__value">Crispy Zinger</div>
                    </div>
                    <div class="pos-pane pos-pane--quickkeys z-metric-card">
                        <div class="z-metric-card__label">Quick Keys</div>
                        <div class="z-metric-card__value">Exact Cash</div>
                    </div>
                </main>
            </body>
            </html>
        `);

        const lightPrimary = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--z-color-primary').trim(),
        );
        expect(lightPrimary.toUpperCase()).toBe('#9B2F00');

        await page.evaluate(() => document.documentElement.setAttribute('data-mode', 'dark'));
        const darkPrimary = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--z-color-primary').trim(),
        );
        expect(darkPrimary.toUpperCase()).toBe('#FFB59D');
        await page.evaluate(() => document.documentElement.setAttribute('data-mode', 'light'));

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

test('All 20 themes (light & dark) and 10 POS layouts resolve cleanly in Chromium', async ({ page }) => {
    const manifestPath = path.resolve(process.cwd(), 'public/build/manifest.json');
    const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8')) as Record<string, { file: string }>;
    const posCss = fs.readFileSync(path.resolve(process.cwd(), 'public/build', manifest['resources/css/pos.css'].file), 'utf8');

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.setContent(`
        <!DOCTYPE html>
        <html lang="en" data-theme="stitch-ember" data-mode="light">
        <head><style>${posCss}</style></head>
        <body>
            <main class="pos-workspace p-3" id="pos-app-root" data-pos-layout="stitch-3col">
                <div class="pos-pane pos-pane--orders">Orders</div>
                <div class="pos-pane pos-pane--cart">Cart</div>
                <div class="pos-pane pos-pane--catalog">Catalog</div>
                <div class="pos-pane pos-pane--quickkeys">Quick Keys</div>
            </main>
        </body>
        </html>
    `);

    for (const t of THEME_CATALOG) {
        const pair = await page.evaluate((id) => {
            document.documentElement.setAttribute('data-theme', id);
            document.documentElement.setAttribute('data-mode', 'light');
            const light = getComputedStyle(document.documentElement).getPropertyValue('--z-color-primary').trim();
            document.documentElement.setAttribute('data-mode', 'dark');
            const dark = getComputedStyle(document.documentElement).getPropertyValue('--z-color-primary').trim();
            return { light, dark };
        }, t.id);
        expect(pair.light).toMatch(/^#[0-9A-F]{6}$/i);
        expect(pair.dark).toMatch(/^#[0-9A-F]{6}$/i);
        expect(pair.light.toLowerCase()).not.toBe(pair.dark.toLowerCase());
    }

    for (const l of POS_LAYOUTS) {
        await page.evaluate((id) => {
            document.getElementById('pos-app-root')?.setAttribute('data-pos-layout', id);
        }, l.id);
        const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth > document.documentElement.clientWidth,
        );
        expect(overflow).toBe(false);

        const quickKeysDisplay = await page.evaluate(() => {
            const el = document.querySelector('.pos-pane--quickkeys');
            return el ? getComputedStyle(el).display : 'none';
        });
        if (l.id === 'wide-4col' || l.id === 'supermarket-scan') {
            expect(quickKeysDisplay).toBe('flex');
        } else {
            expect(quickKeysDisplay).toBe('none');
        }
    }
});
