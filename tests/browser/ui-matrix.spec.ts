import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

async function loginAdmin(page: import('@playwright/test').Page): Promise<void> {
    await page.goto('/login');
    await page.fill('#email_address', 'admin@zolo.test');
    await page.fill('#password', 'ZoloPass123!');
    await page.getByTestId('login-submit').click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

test.describe('Developer 2 Device, Theme, RTL & WCAG 2.2 AA Matrix', () => {
    test('login screen passes axe WCAG critical/serious checks in light and dark modes', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto('/login');
        await expect(page.getByTestId('login-submit')).toBeVisible();

        const lightScan = await new AxeBuilder({ page }).disableRules(['region']).analyze();
        const seriousOrCritical = lightScan.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
        expect(seriousOrCritical).toEqual([]);

        await page.evaluate(() => {
            document.documentElement.setAttribute('data-theme', 'royal-indigo');
            document.documentElement.setAttribute('data-mode', 'dark');
        });
        await page.waitForTimeout(350);
        const darkScan = await new AxeBuilder({ page }).disableRules(['region']).analyze();
        const darkViolations = darkScan.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
        expect(darkViolations).toEqual([]);
    });

    test('migrated Inertia pages pass desktop, tablet, mobile viewports and axe accessibility checks', async ({ page }) => {
        await loginAdmin(page);

        const routes = ['/', '/dashboard', '/sales', '/suppliers', '/reports', '/settings', '/pos'];
        const viewports = [
            { name: 'desktop', width: 1440, height: 900 },
            { name: 'tablet', width: 768, height: 1024 },
            { name: 'mobile', width: 390, height: 844 },
        ];

        for (const route of routes) {
            for (const vp of viewports) {
                await page.setViewportSize({ width: vp.width, height: vp.height });
                await page.goto(route, { waitUntil: 'domcontentloaded' });
                await expect(page.locator('#app')).toBeVisible();

                const hasHorizontalOverflow = await page.evaluate(
                    () => document.documentElement.scrollWidth > window.innerWidth + 2,
                );
                expect(hasHorizontalOverflow, `${route} at ${vp.name} (${vp.width}px) overflows horizontally`).toBe(false);

                if (vp.name === 'desktop') {
                    const axeResult = await new AxeBuilder({ page }).disableRules(['region']).analyze();
                    const fatal = axeResult.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
                    expect(fatal, `${route} desktop axe violations`).toEqual([]);
                }
            }
        }
    });

    test('POS operational controls enforce >= 44px touch target on mobile and RTL direction renders cleanly', async ({ page }) => {
        await loginAdmin(page);

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/pos');
        await page.getByRole('button', { name: /Cart/i }).click();
        const payBtnBox = await page.locator('#pos-pay-btn').boundingBox();
        expect(payBtnBox).not.toBeNull();
        expect(payBtnBox!.height).toBeGreaterThanOrEqual(44);

        await page.evaluate(() => {
            document.documentElement.setAttribute('dir', 'rtl');
            document.documentElement.setAttribute('data-theme', 'ocean-teal');
            document.documentElement.setAttribute('data-mode', 'light');
        });
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        const rtlOverflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
        expect(rtlOverflow).toBe(false);

        const rtlAxe = await new AxeBuilder({ page }).disableRules(['region']).analyze();
        const rtlFatal = rtlAxe.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
        expect(rtlFatal).toEqual([]);
    });

    test('POS desktop header stays single-line compact across 3-col and 4-col layouts', async ({ page }) => {
        await loginAdmin(page);
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/pos');
        await expect(page.locator('#pos-layout-select')).toBeVisible();

        for (const layout of ['stitch-3col', 'wide-4col']) {
            await page.selectOption('#pos-layout-select', layout);
            const headerBox = await page.locator('header').boundingBox();
            expect(headerBox).not.toBeNull();
            expect(headerBox!.height).toBeLessThanOrEqual(48);
        }

        // Catalog cards wrap without horizontal overflow inside #pos-menu-grid
        const catalogGridOverflow = await page.evaluate(() => {
            const el = document.getElementById('pos-menu-grid');
            return el ? el.scrollWidth > el.clientWidth + 2 : false;
        });
        expect(catalogGridOverflow).toBe(false);

        // Place Order -> creates visible Running Order in #pos-running-orders-list and loads back on click
        await page.getByRole('button', { name: /Classic Burger/ }).click();
        await page.click('#pos-place-kot-btn');
        await expect(page.locator('#pos-order-feedback')).toContainText('Placed in Running Orders:', {
            timeout: 10000,
        });
        const runningOrderCard = page.locator('#pos-running-orders-list button').first();
        await expect(runningOrderCard).toBeVisible();
        await runningOrderCard.click();
        await expect(page.locator('#pos-cart-items')).toContainText('Classic Burger');

        // Customization modal toggles List 2/3-col mode, dark/light color shades, shadows, 2-col cart, and hides Waiter cleanly
        await page.click('#pos-customize-btn');
        await page.selectOption('#cust_view_mode', 'list');
        await page.selectOption('#cust_list_cols', '3');
        await page.getByRole('group', { name: 'Menu Box Color Shade' }).getByRole('button', { name: 'dark' }).click();
        await page.getByRole('group', { name: 'Section Header Color Shade' }).getByRole('button', { name: 'dark' }).click();
        await page.click('#cust_item_shadow');
        await page.click('#cust_shadow_cart');
        await page.click('#cust_cart_cols');
        await page.click('#cust_waiter');
        await page.getByRole('button', { name: 'Done' }).click();
        await expect(page.locator('#pos-waiter-select')).toHaveCount(0);
        await expect(page.locator('#pos-list-cols-header')).toHaveValue('3');

        const posAxeDarkShade = await new AxeBuilder({ page }).disableRules(['region']).analyze();
        expect(posAxeDarkShade.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious')).toEqual([]);
    });
});
