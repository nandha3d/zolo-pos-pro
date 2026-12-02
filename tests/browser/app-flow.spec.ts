import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

function assertPostedSale(saleId: unknown): void {
    expect(Number.isSafeInteger(saleId)).toBe(true);
    const dir = mkdtempSync(join(tmpdir(), 'zolo-mysql-'));
    const cnfPath = join(dir, 'client.cnf');
    const pw = process.env.DB_PASSWORD ?? '';
    writeFileSync(
        cnfPath,
        `[client]\nhost=${process.env.DB_HOST ?? '127.0.0.1'}\nport=${process.env.DB_PORT ?? '3306'}\nuser=${process.env.DB_USERNAME ?? 'root'}\n${pw !== '' ? `password=${pw}\n` : ''}`,
        { mode: 0o600 },
    );
    try {
        const result = execFileSync('mysql', [
            `--defaults-extra-file=${cnfPath}`,
            '--protocol=tcp',
            '-D', process.env.DB_DATABASE ?? 'zolo_pos_laravel_test',
            '--batch', '--skip-column-names',
            '-e', `SELECT
              (SELECT COUNT(*) FROM tbl_sales WHERE id=${saleId} AND company_id=1 AND outlet_id=1),
              (SELECT COUNT(*) FROM tbl_sale_payments WHERE sale_id=${saleId} AND outlet_id=1),
              (SELECT COUNT(*) FROM tbl_sale_consumptions_of_menus WHERE sales_id=${saleId} AND outlet_id=1);`,
        ], { encoding: 'utf8' });
        const [sales, payments, stockMovements] = result.trim().split(/\s+/).map(Number);
        expect(sales).toBe(1);
        expect(payments).toBe(1);
        expect(stockMovements).toBeGreaterThan(0);
    } finally {
        rmSync(dir, { recursive: true, force: true });
    }
}

test.describe('Zolo POS Pro Live Browser E2E', () => {
    test('admin logs in, navigates operational screens, and creates a POS sale', async ({ page }) => {
        const consoleErrors: string[] = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                consoleErrors.push(msg.text());
            }
        });

        await page.goto('/login');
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
        await expect(page.getByTestId('dashboard-total-sales')).toBeVisible();

        // Navigate to Sales & Settings & Kitchen
        await page.goto('/sales');
        await expect(page.locator('#sales-list-table')).toBeVisible();

        await page.goto('/settings');
        await expect(page.locator('#site_name')).toBeVisible();

        await page.goto('/kitchen');
        await expect(page.locator('#kitchen-orders-grid')).toBeVisible();

        // Navigate to POS, add item from live catalog, finalize sale
        await page.goto('/pos');
        const firstMenuBtn = page.getByRole('button', { name: /Classic Burger/ });
        await expect(firstMenuBtn).toBeVisible({ timeout: 10000 });
        await firstMenuBtn.click();
        await expect(page.locator('#pos-cart-total')).not.toHaveText('0.00');

        const finalize = page.waitForResponse((response) => response.url().endsWith('/api/v1/pos/sales') && response.request().method() === 'POST');
        await page.click('#pos-pay-btn');
        const sale = await finalize;
        expect(sale.status()).toBe(201);
        assertPostedSale((await sale.json()).data.sale_id);
        await expect(page.locator('#pos-order-feedback')).toContainText('Sale finalized:', {
            timeout: 10000,
        });

        // Sign out returns to login and blocks dashboard
        await page.goto('/dashboard');
        await page.click('[data-testid="logout-btn"]');
        await expect(page).toHaveURL(/\/login$/);
        await page.goto('/dashboard');
        await expect(page).toHaveURL(/\/login$/);

        // Public merchant SaaS signup view renders real plans
        await page.goto('/signup');
        await expect(page.getByTestId('merchant-signup-submit')).toBeVisible();
        await expect(page.locator('#saas_plan_id option')).not.toHaveCount(0);

        // Platform Control Plane stays isolated from tenant routes and renders its own login UI
        await page.goto('/platform');
        await expect(page).toHaveURL(/\/platform\/login$/);
        await expect(page.getByTestId('platform-login-submit')).toBeVisible();

        expect(consoleErrors).toEqual([]);
    });

    test('offline checkout survives reload and reconnect commits the sale once', async ({ page, context }) => {
        await page.goto('/login');
        await page.fill('#email_address', 'admin@zolo.test');
        await page.fill('#password', 'ZoloPass123!');
        await page.getByTestId('login-submit').click();
        await expect(page).toHaveURL(/\/dashboard$/);
        await page.goto('/pos');
        await page.getByRole('button', { name: /Classic Burger/ }).click();
        await context.setOffline(true);
        await page.click('#pos-pay-btn');
        await expect(page.locator('#pos-order-feedback')).toContainText('Queued offline for sync.');
        await expect(page.locator('#pos-sync-badge')).toHaveAttribute('data-pending-count', '1');

        await context.setOffline(false);
        await page.reload();
        await expect(page.locator('#pos-sync-badge')).toHaveAttribute('data-pending-count', '1');
        await page.locator('#pos-sync-badge').click();
        const endpoint = '/api/v1/pos/sync/offline-batch';
        const sync = page.waitForResponse((response) => response.url().endsWith(endpoint));
        await page.getByRole('button', { name: 'Sync Now' }).click();
        const response = await sync;
        expect(response.status()).toBe(200);
        const [operation] = (await response.json()).results;
        expect(operation.status).toBe('synced');
        const saleId = operation.result.sale_id;
        assertPostedSale(saleId);
        await expect(page.locator('#pos-sync-badge')).toHaveAttribute('data-pending-count', '0');

        const request = response.request();
        const duplicate = await page.request.post(endpoint, {
            data: request.postDataJSON(),
            headers: await request.allHeaders(),
        });
        const [replayed] = (await duplicate.json()).results;
        expect(replayed.status).toBe('replayed');
        expect(replayed.result.sale_id).toBe(saleId);
        assertPostedSale(saleId);
    });
});
