import { expect, test } from '@playwright/test';

const baseUrl = process.env.E2E_BASE_URL ?? '';

test.describe('Zolo POS Pro Live Browser E2E', () => {
    test.skip(!baseUrl, 'Requires E2E_BASE_URL pointing to a running Laravel + MySQL instance.');

    test('admin logs in, navigates operational screens, and creates a POS sale', async ({ page }) => {
        const consoleErrors: string[] = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                consoleErrors.push(msg.text());
            }
        });

        await page.goto(`${baseUrl}/login`);
        await expect(page.getByTestId('login-submit')).toBeVisible();

        // Bad password displays visible error without authenticating
        await page.fill('#email_address', 'admin@zolo.test');
        await page.fill('#password', 'WrongPass123!');
        await page.click('[data-testid="login-submit"]');
        await expect(page.getByTestId('login-error')).toBeVisible();

        // Valid login redirects to dashboard with real metrics
        await page.fill('#email_address', 'admin@zolo.test');
        await page.fill('#password', 'ZoloPass123!');
        await page.click('[data-testid="login-submit"]');
        await expect(page).toHaveURL(/\/dashboard$/);
        await expect(page.locator('#dashboard-total-sales')).toBeVisible();

        // Navigate to Sales & Settings & Kitchen
        await page.goto(`${baseUrl}/sales`);
        await expect(page.locator('#sales-list-table')).toBeVisible();

        await page.goto(`${baseUrl}/settings`);
        await expect(page.locator('#site_name')).toBeVisible();

        await page.goto(`${baseUrl}/kitchen`);
        await expect(page.locator('#kitchen-orders-grid')).toBeVisible();

        // Navigate to POS, add item from live catalog, finalize sale
        await page.goto(`${baseUrl}/pos`);
        const firstMenuBtn = page.locator('.pos-menu-item-btn').first();
        await expect(firstMenuBtn).toBeVisible({ timeout: 10000 });
        await firstMenuBtn.click();
        await expect(page.locator('#pos-cart-total')).not.toHaveText('0.00');

        await page.click('#pos-pay-btn');
        await expect(page.locator('#pos-order-feedback')).toContainText(/Sale finalized:|Queued offline/, {
            timeout: 10000,
        });

        // Sign out returns to login and blocks dashboard
        await page.goto(`${baseUrl}/dashboard`);
        await page.click('[data-testid="logout-btn"]');
        await expect(page).toHaveURL(/\/login$/);
        await page.goto(`${baseUrl}/dashboard`);
        await expect(page).toHaveURL(/\/login$/);

        // Public merchant SaaS signup view renders real plans
        await page.goto(`${baseUrl}/signup`);
        await expect(page.getByTestId('merchant-signup-submit')).toBeVisible();
        await expect(page.locator('#saas_plan_id option')).not.toHaveCount(0);

        // Platform Control Plane stays isolated from tenant routes and renders its own login UI
        await page.goto(`${baseUrl}/platform`);
        await expect(page).toHaveURL(/\/platform\/login$/);
        await expect(page.getByTestId('platform-login-submit')).toBeVisible();

        expect(consoleErrors).toEqual([]);
    });
});
