const { test, expect } = require('@playwright/test');

const BASE = process.env.ROYALPANEL_BASE_URL || 'http://127.0.0.1:8080';

test.describe('RoyalPanel Admin Panel E2E Tests', () => {

  test.beforeEach(async ({ page }) => {
    // Log browser messages and errors
    page.on('console', msg => console.log('BROWSER LOG:', msg.text()));
    page.on('pageerror', err => console.log('BROWSER ERROR:', err.message));
    page.on('requestfailed', request => console.log('REQ FAIL:', request.url(), request.failure()?.errorText));
    page.on('response', response => {
      if (response.status() >= 400) {
        console.log('REQ ERR:', response.status(), response.url());
      }
    });

    // Perform admin login before each test
    await page.goto(`${BASE}/admin/login`);
    await page.waitForLoadState('networkidle');

    // Fill credentials
    await page.fill('input[name="username"]', 'admin');
    await page.fill('input[name="password"]', 'admin123');

    // Submit
    await page.click('button[type="submit"]');
    await page.waitForTimeout(3000);

    // Check if we logged in successfully
    const currentUrl = page.url();
    expect(currentUrl).toContain('/admin');
  });

  test('A1 - Dashboard Navigation & Theme Toggle', async ({ page }) => {
    await page.goto(`${BASE}/admin`);
    await page.waitForTimeout(2000);

    // Verify main navigation links exist in the header specifically
    const usersLink = page.locator('#navResponsive a[href*="admin/clients"]').first();
    const ordersLink = page.locator('#navResponsive a[href*="admin/orders"]').first();
    const servicesLink = page.locator('#navResponsive a[href*="admin/services"]').first();
    const settingsLink = page.locator('#navResponsive a[href*="admin/settings"]').first();

    await expect(usersLink).toBeVisible();
    await expect(ordersLink).toBeVisible();
    await expect(servicesLink).toBeVisible();
    await expect(settingsLink).toBeVisible();

    // Toggle dark mode / light mode
    const themeToggle = page.locator('.nav-dark-mode a').first();
    if (await themeToggle.isVisible()) {
      await themeToggle.click({ force: true });
      await page.waitForTimeout(2000);
      console.log('  Theme toggled successfully');
    }
  });

  test('A2 - Client Management (Users)', async ({ page }) => {
    await page.goto(`${BASE}/admin/clients`);
    await page.waitForTimeout(2500);

    // Verify table loads
    const clientTable = page.locator('table.order-table');
    await expect(clientTable).toBeVisible();

    // Try searching for admin
    await page.fill('input[placeholder="Search user..."]', 'admin');
    await page.click('.clients-search__btn', { force: true });
    await page.waitForTimeout(2000);

    // Verify table has rows after search
    const rowCount = await page.locator('table.order-table tbody tr').count();
    console.log(`  Found ${rowCount} users matching 'admin'`);
    expect(rowCount).toBeGreaterThan(0);

    // Click on Edit User dropdown for the first user
    const actionButton = page.locator('table.order-table tbody tr:first-child .dropdown-toggle').first();
    await actionButton.click({ force: true });
    await page.waitForTimeout(1000);

    const editUserOption = page.locator('a:has-text("Edit User")').first();
    await editUserOption.click({ force: true });
    await page.waitForTimeout(2500);

    // Verify Modal has opened with User details
    const modalDiv = page.locator('#modalDiv:visible').first();
    await expect(modalDiv).toBeVisible();
    const usernameInput = modalDiv.locator('input[name="username"], input[name="edit_username"]').first();
    if (await usernameInput.count() > 0) {
      const val = await usernameInput.inputValue();
      console.log(`  Editing user: ${val}`);
      expect(val).toBeTruthy();
    }

    // Close modal
    const closeBtn = modalDiv.locator('button:has-text("Close"), button[data-dismiss="modal"]').first();
    await closeBtn.click({ force: true });
    await page.waitForTimeout(1000);
  });

  test('A3 - Category and Service Management', async ({ page }) => {
    await page.goto(`${BASE}/admin/services`);
    await page.waitForTimeout(3000);

    // Verify Services page structure
    const addCategoryBtn = page.locator('button:has-text("Add Category"), a:has-text("Add Category"), button:has-text("Create Category")').first();
    const addServiceBtn = page.locator('button:has-text("Add Service"), a:has-text("Add Service")').first();

    // Check if at least one is visible or try searching for standard elements
    console.log(`  Add Category Btn visible: ${await addCategoryBtn.isVisible()}`);
    console.log(`  Add Service Btn visible: ${await addServiceBtn.isVisible()}`);

    // Let's click Add Category to check the form modal
    if (await addCategoryBtn.isVisible()) {
      console.log('  Button outerHTML:', await addCategoryBtn.evaluate(el => el.outerHTML));
      await addCategoryBtn.evaluate(el => el.click());
      console.log('  Clicked button via DOM evaluate');

      // Wait for modal to become visible or log its state
      await page.waitForTimeout(5000);
      const modal = page.locator('#modalDiv').first();
      const modalInfo = await modal.evaluate(el => ({
        className: el.className,
        style: el.getAttribute('style'),
        display: window.getComputedStyle(el).display,
        innerHTML: el.innerHTML.slice(0, 200)
      }));
      console.log('  Modal state after click:', JSON.stringify(modalInfo, null, 2));

      await expect(modal).toBeVisible({ timeout: 10000 });

      const categoryNameInput = modal.locator('input[name="name"], input[name="category_name"]').first();
      await expect(categoryNameInput).toBeVisible();

      // Close modal
      await modal.locator('button[data-dismiss="modal"]').first().evaluate(el => el.click());
      await page.waitForTimeout(1000);
    }
  });

  test('A4 - Orders & Subscriptions Verification', async ({ page }) => {
    await page.goto(`${BASE}/admin/orders`);
    await page.waitForTimeout(2500);

    const title = await page.title();
    console.log(`  Orders Page Title: ${title}`);
    expect(title).toContain('Orders');

    const orderTable = page.locator('table.order-table');
    await expect(orderTable).toBeVisible();

    // Check Subscriptions page
    await page.goto(`${BASE}/admin/subscriptions`);
    await page.waitForTimeout(2000);
    console.log(`  Subscriptions Page Title: ${await page.title()}`);
  });

  test('A5 - Support Tickets & Settings Navigation', async ({ page }) => {
    // Tickets
    await page.goto(`${BASE}/admin/tickets`);
    await page.waitForTimeout(2000);
    expect(await page.title()).toContain('Support');

    // Settings
    await page.goto(`${BASE}/admin/settings`);
    await page.waitForTimeout(2000);
    expect(await page.title()).toContain('Settings');

    // Verify Settings sub-navigation (e.g. general, providers, payments)
    const settingsSubNav = page.locator('.settings-menu, .nav-tabs, .list-group');
    if (await settingsSubNav.count() > 0) {
      console.log('  Settings sub-navigation is visible');
    }
  });
});
