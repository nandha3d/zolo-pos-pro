import { expect, test, type Locator, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';

async function login(page: Page, email = 'admin@zolo.test'): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email or Username').fill(email);
    await page.locator('#password').fill('ZoloPass123!');
    await page.getByTestId('login-submit').click();
    await expect(page).toHaveURL(/\/dashboard$/);
}

async function openMenu(nav: Locator, group: string, link: string): Promise<void> {
    const toggle = nav.getByRole('button', { name: group, exact: true });
    if (await toggle.getAttribute('aria-expanded') !== 'true') {
        await toggle.click();
    }
    await nav.getByRole('link', { name: link, exact: true }).click();
}

test('procurement menu workflow creates and edits suppliers then records a purchase', async ({ page }, testInfo) => {
    await login(page);
    const nav = page.getByRole('navigation', { name: 'Main Navigation', exact: true });
    await openMenu(nav, 'Suppliers', 'Supplier Directory');
    await page.getByRole('link', { name: 'Add supplier' }).click();

    const supplier = `Supplier ${randomUUID().slice(0, 8)}`;
    await page.locator('#name').fill(supplier);
    await page.getByLabel('Contact person').fill('Purchasing Desk');
    await page.getByLabel('Phone').fill('5550100');
    await page.getByRole('button', { name: 'Save supplier' }).click();
    await expect(page.getByText('Supplier created.')).toBeVisible();
    await page.getByRole('link', { name: `Edit ${supplier}` }).click();
    await page.getByLabel('Phone').fill('5550101');
    await page.getByRole('button', { name: 'Save supplier' }).click();
    await expect(page.getByRole('row').filter({ hasText: supplier }).getByRole('cell', { name: '5550101' })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('suppliers-desktop.png') });

    await openMenu(nav, 'Purchase', 'Purchase Orders');
    await page.getByRole('link', { name: 'Record purchase' }).click();
    await page.locator('#supplier_id').selectOption({ label: supplier });
    await page.getByLabel('Date', { exact: true }).fill('2026-12-02');
    await page.getByLabel(/Ingredient/).selectOption('1');
    await page.getByLabel(/Quantity/).fill('2.25');
    await page.getByLabel(/Unit price/).fill('4.12');
    await page.getByRole('button', { name: 'Add ingredient' }).click();
    await page.getByLabel(/Ingredient/).last().selectOption('2');
    await page.getByLabel(/Quantity/).last().fill('1');
    await page.getByLabel(/Unit price/).last().fill('0.43');
    await page.getByLabel('Amount paid').fill('1');
    await page.getByRole('button', { name: 'Save purchase' }).click();
    await expect(page.getByText('Purchase recorded.')).toBeVisible();
    await expect(page.getByText('8.70', { exact: true })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Burger Patty' })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('purchase-desktop.png') });

    await openMenu(nav, 'Reports', 'Report Explorer');
    await page.locator('#report_key').selectOption('detailed-purchase');
    await page.getByRole('button', { name: 'Open report' }).click();
    await page.getByLabel('Start date').fill('2026-12-02');
    await page.getByLabel('End date').fill('2026-12-02');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page.getByRole('cell', { name: supplier })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('purchase-report-desktop.png') });
});

for (const size of [{ width: 390, height: 844 }, { width: 768, height: 1024 }]) {
    test(`procurement navigation and report render at ${size.width}px`, async ({ page }, testInfo) => {
        await page.setViewportSize(size);
        await login(page);
        await page.getByRole('button', { name: 'Toggle Menu' }).click();
        await openMenu(page.getByRole('navigation', { name: 'Mobile Navigation' }), 'Purchase', 'Purchase Orders');
        await expect(page.getByRole('heading', { name: 'Purchases' })).toBeVisible();
        await page.screenshot({ path: testInfo.outputPath('purchases.png') });
        await page.goto('/reports/detailed-purchase?start_date=2026-12-01&end_date=2026-12-01');
        await expect(page.getByRole('cell', { name: 'Fresh Foods Supply' })).toBeVisible();
        await page.screenshot({ path: testInfo.outputPath('purchase-report.png') });
    });
}

test('restricted role cannot see or open procurement and report pages', async ({ page }) => {
    await login(page, 'cashier@zolo.test');
    const nav = page.getByRole('navigation', { name: 'Main Navigation', exact: true });
    await expect(nav.getByRole('link', { name: 'Purchase Orders', exact: true, includeHidden: true })).toHaveCount(0);
    await expect(nav.getByRole('link', { name: 'Supplier Directory', exact: true, includeHidden: true })).toHaveCount(0);
    for (const url of ['/suppliers', '/suppliers/create', '/suppliers/1', '/suppliers/1/edit', '/purchases', '/purchases/create', '/purchases/1', '/reports/detailed-purchase']) {
        expect((await page.goto(url))?.status(), url).toBe(403);
    }
});

test('all recovered catalog, inventory, finance, workspace, and station routes render without errors', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (err) => errors.push(err.message));

    await login(page);
    const urls = [
        '/catalog',
        '/catalog/categories',
        '/catalog/ingredients',
        '/catalog/units',
        '/catalog/modifiers',
        '/catalog/pre-made-foods',
        '/promotions',
        '/inventory',
        '/inventory/adjustments',
        '/inventory/wastes',
        '/inventory/transfers',
        '/inventory/productions',
        '/customers',
        '/finance/customer-dues',
        '/finance/supplier-payments',
        '/expenses',
        '/finance/currencies',
        '/outlets',
        '/tables',
        '/users',
        '/roles',
        '/attendance',
        '/register',
        '/reservations',
        '/settings',
        '/subscription',
        '/devices',
        '/kitchen',
        '/bar',
        '/waiter',
        '/online-order',
    ];

    for (const url of urls) {
        const res = await page.goto(url);
        expect(res?.status(), url).toBe(200);
    }

    expect(errors).toEqual([]);
});
