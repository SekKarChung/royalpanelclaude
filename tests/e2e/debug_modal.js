const { chromium } = require('@playwright/test');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();

  page.on('console', msg => console.log('BROWSER LOG:', msg.text()));
  page.on('pageerror', err => console.log('BROWSER ERROR:', err.message));
  page.on('request', request => console.log('REQ:', request.url()));
  page.on('response', response => console.log('RES:', response.status(), response.url()));

  console.log('Logging in...');
  await page.goto('http://127.0.0.1:8080/admin/login');
  await page.fill('input[name="username"]', 'admin');
  await page.fill('input[name="password"]', 'admin123');
  await page.click('button[type="submit"]');
  await page.waitForTimeout(3000);

  console.log('Navigating to services...');
  await page.goto('http://127.0.0.1:8080/admin/services');
  await page.waitForTimeout(3000);

  const addCategoryBtn = page.locator('button:has-text("Add Category"), a:has-text("Add Category"), button:has-text("Create Category")').first();
  console.log('Button visible:', await addCategoryBtn.isVisible());
  console.log('Button HTML:', await addCategoryBtn.evaluate(el => el.outerHTML));

  console.log('Clicking button via DOM evaluate...');
  await addCategoryBtn.evaluate(el => el.click());
  await page.waitForTimeout(4000);

  console.log('Evaluating modal state after normal click...');
  const modalsInfo = await page.evaluate(() => {
    const modals = Array.from(document.querySelectorAll('#modalDiv'));
    return modals.map((m, idx) => ({
      index: idx,
      id: m.id,
      className: m.className,
      style: m.getAttribute('style'),
      display: window.getComputedStyle(m).display,
      visibility: window.getComputedStyle(m).visibility,
      opacity: window.getComputedStyle(m).opacity,
      boundingBox: m.getBoundingClientRect(),
      modalContentHtml: document.getElementById('modalContent') ? document.getElementById('modalContent').innerHTML : 'no-content-div'
    }));
  });
  console.log('Modals Info:', JSON.stringify(modalsInfo, null, 2));

  console.log('Modals Info:', JSON.stringify(modalsInfo, null, 2));

  await browser.close();
})();
