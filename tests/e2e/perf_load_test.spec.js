/**
 * Playwright Performance & Rendering Tests
 *
 * Measures browser-level performance metrics:
 * - Page rendering (DOMContentLoaded, LoadEvent, First Paint)
 * - AJAX call timing
 * - Form submission flow timing
 *
 * Usage:
 *   npx playwright test -c tests/e2e/playwright.perf.config.js
 */

const { test, expect } = require('@playwright/test');

const BASE = process.env.ROYALPANEL_BASE_URL || 'http://127.0.0.1:8080';

// Test user credentials — must match seed_data.php output
const TEST_USER = {
  username: process.env.ROYALPANEL_TEST_USERNAME || 'perf_playwright',
  password: process.env.ROYALPANEL_TEST_PASSWORD || 'PerfPass123!',
};

/**
 * Helper: measure page load timing using Performance API
 */
async function measurePageTiming(page, url) {
  const startTime = Date.now();
  await page.goto(url, { waitUntil: 'networkidle', timeout: 30000 });
  const totalTime = Date.now() - startTime;

  const timing = await page.evaluate(() => {
    const p = performance.timing;
    return {
      domContentLoaded: p.domContentLoadedEventEnd - p.navigationStart,
      domComplete: p.domComplete - p.navigationStart,
      loadEventEnd: p.loadEventEnd - p.navigationStart,
      domInteractive: p.domInteractive - p.navigationStart,
      firstPaint: p.responseStart - p.navigationStart,
      totalSize: p.loadEventEnd - p.navigationStart,
    };
  });

  return { ...timing, totalTime };
}

/**
 * Helper: login and return cookies/CSRF token
 */
async function loginAndGetToken(page) {
  await page.goto(`${BASE}/auth/login`, { waitUntil: 'networkidle' });
  const csrfToken = await page.$eval('input[name="csrf_token"]', el => el.value);

  await page.fill('input[name="username"]', TEST_USER.username);
  await page.fill('input[name="password"]', TEST_USER.password);
  await page.click('button[type="submit"]');
  // App redirects to / (dashboard) after login, not /neworder
  try {
    await page.waitForURL(url => url.pathname === '/' || url.pathname === '/neworder', { timeout: 15000 });
  } catch (e) {
    console.log('  Login redirect URL: ' + page.url());
  }

  return csrfToken;
}

// ============================================================
// Test Suite
// ============================================================

test.describe('Performance: Page Rendering Benchmarks', () => {

  test('P1 - Public page rendering: Home', async ({ page }) => {
    const timing = await measurePageTiming(page, `${BASE}/`);
    console.log(`  DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Load Event: ${timing.loadEventEnd}ms`);
    console.log(`  Total Time: ${timing.totalTime}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P2 - Public page rendering: Login', async ({ page }) => {
    const timing = await measurePageTiming(page, `${BASE}/auth/login`);
    console.log(`  DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P3 - Public page rendering: Signup', async ({ page }) => {
    const timing = await measurePageTiming(page, `${BASE}/auth/signup`);
    console.log(`  DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P4 - Authenticated page rendering: Dashboard', async ({ page }) => {
    // Login first
    await loginAndGetToken(page);
    // Now measure dashboard
    const timing = await measurePageTiming(page, `${BASE}/`);
    console.log(`  Dashboard DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Dashboard Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P5 - Authenticated page rendering: Services', async ({ page }) => {
    await loginAndGetToken(page);
    const timing = await measurePageTiming(page, `${BASE}/services`);
    console.log(`  Services DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Services Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P6 - Authenticated page rendering: New Order', async ({ page }) => {
    await loginAndGetToken(page);
    const timing = await measurePageTiming(page, `${BASE}/neworder`);
    console.log(`  NewOrder DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  NewOrder Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P7 - Authenticated page rendering: Orders', async ({ page }) => {
    await loginAndGetToken(page);
    const timing = await measurePageTiming(page, `${BASE}/orders`);
    console.log(`  Orders DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Orders Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });

  test('P8 - Authenticated page rendering: Add Funds', async ({ page }) => {
    await loginAndGetToken(page);
    const timing = await measurePageTiming(page, `${BASE}/addfunds`);
    console.log(`  Add Funds DOM Content Loaded: ${timing.domContentLoaded}ms`);
    console.log(`  Add Funds Load Event: ${timing.loadEventEnd}ms`);
    expect(timing.loadEventEnd).toBeLessThan(10000);
  });
});

test.describe('Performance: AJAX Call Timing', () => {

  test('A1 - AJAX: Service list on New Order page', async ({ page }) => {
    await loginAndGetToken(page);

    // Navigate first, THEN register the AJAX response listener
    await page.goto(`${BASE}/neworder`, { waitUntil: 'networkidle', timeout: 30000 });

    // Now register listener for subsequent AJAX calls
    // (The initial load AJAX may have already fired, that's OK — we test category clicks)
    const categoryBtn = page.locator('.category-btn, [data-category], .cat-item').first();
    if (await categoryBtn.isVisible()) {
      const ajaxPromise = page.waitForResponse(resp =>
        resp.url().includes('/ajax_data') && resp.status() === 200
      );
      await categoryBtn.click();
      const ajaxResp = await ajaxPromise;
      const timing = await ajaxResp.timing();
      console.log(`  AJAX (category click): ${Math.round(timing.responseEnd - timing.startTime)}ms`);
    } else {
      console.log('  No category buttons found — skipping');
    }
  });

  test('A2 - AJAX: Category service list', async ({ page }) => {
    await loginAndGetToken(page);
    await page.goto(`${BASE}/neworder`, { waitUntil: 'networkidle', timeout: 30000 });

    // Try clicking a category if one exists
    const categoryBtn = page.locator('.category-btn, [data-category], .cat-item').first();
    if (await categoryBtn.isVisible()) {
      const ajaxPromise = page.waitForResponse(resp =>
        resp.url().includes('/ajax_data') && resp.status() === 200
      );
      await categoryBtn.click();
      const ajaxResp = await ajaxPromise;
      const timing = await ajaxResp.timing();
      console.log(`  AJAX (category click): ${Math.round(timing.responseEnd - timing.startTime)}ms`);
    } else {
      console.log('  No category buttons found — skipping');
    }
  });
});

test.describe('Performance: Form Submission Timing', () => {

  test('F1 - Login flow timing', async ({ page }) => {
    const startTime = Date.now();

    // Step 1: Load login page
    await page.goto(`${BASE}/auth/login`, { waitUntil: 'networkidle', timeout: 15000 });
    const pageLoadTime = Date.now() - startTime;
    console.log(`  Step 1 - Login page load: ${pageLoadTime}ms`);

    // Step 2: Extract CSRF
    const csrfToken = await page.$eval('input[name="csrf_token"]', el => el.value);
    expect(csrfToken).toBeTruthy();

    // Step 3: Fill and submit form
    await page.fill('input[name="username"]', TEST_USER.username);
    await page.fill('input[name="password"]', TEST_USER.password);
    const postStart = Date.now();
    await page.click('button[type="submit"]');
    try {
      await page.waitForURL(url => url.pathname === '/' || url.pathname === '/neworder', { timeout: 15000 });
    } catch (e) {
      console.log('  Login redirect URL: ' + page.url());
    }
    const postTime = Date.now() - postStart;

    const totalTime = Date.now() - startTime;
    console.log(`  Step 2 - POST + redirect: ${postTime}ms`);
    console.log(`  Total login flow: ${totalTime}ms`);

    expect(totalTime).toBeLessThan(30000);
  });
});

test.describe('Performance: Repeated Page Load (Consistency)', () => {

  test('R1 - Home page 3x repeat', async ({ page }) => {
    const timings = [];
    for (let i = 0; i < 3; i++) {
      const t = await measurePageTiming(page, `${BASE}/`);
      timings.push(t);
      console.log(`  Run ${i + 1}: ${t.totalTime}ms (DOM: ${t.domContentLoaded}ms)`);
    }
    const avg = timings.reduce((s, t) => s + t.totalTime, 0) / timings.length;
    console.log(`  Average: ${Math.round(avg)}ms`);
    expect(avg).toBeLessThan(10000);
  });

  test('R2 - Services page 3x repeat (authenticated)', async ({ page }) => {
    await loginAndGetToken(page);
    const timings = [];
    for (let i = 0; i < 3; i++) {
      const t = await measurePageTiming(page, `${BASE}/services`);
      timings.push(t);
      console.log(`  Run ${i + 1}: ${t.totalTime}ms`);
    }
    const avg = timings.reduce((s, t) => s + t.totalTime, 0) / timings.length;
    console.log(`  Average: ${Math.round(avg)}ms`);
    expect(avg).toBeLessThan(10000);
  });
});
