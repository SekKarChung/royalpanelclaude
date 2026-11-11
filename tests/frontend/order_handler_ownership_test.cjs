const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '../..');
const asset = file => path.join(root, file);

(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    for (const modern of [false, true]) {
      const page = await browser.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.route('https://royalpanel.test/', route => route.fulfill({
        status: 200,
        contentType: 'text/html',
        body: `<div ${modern ? 'id="neworder-page"' : ''}>
        <form id="orderForm"><select id="neworder_category"><option value="1">Instagram</option></select>
        <select id="neworder_services"><option value="1">Service</option></select></form>
        <button type="button" class="services-list-filter" data-category="Instagram">Instagram</button>
        <input id="serv-inp"><table class="app-mtable"><tbody><tr><td>Keep visible</td></tr></tbody></table>
        <div id="category-drop"></div><div id="orders-drop"></div></div>`
      }));
      await page.goto('https://royalpanel.test/');
      await page.addScriptTag({ path: asset('assets/third-party/admin/jquery.min.js') });
      if (modern) await page.evaluate(() => { window.NewOrderPage = {}; });
      await page.addScriptTag({ path: asset('assets/js/functioning.js') });
      await page.addScriptTag({ path: asset('core/temp/client/Perfect/js/footer-app.js') });
      await page.waitForTimeout(100);
      const handlers = await page.evaluate(() => {
        const events = window.jQuery._data(document, 'events') || {};
        return (events.click || []).filter(event => event.selector === '.services-list-filter').length;
      });
      assert.equal(handlers, modern ? 0 : 1, `category filter handlers with modern=${modern}`);
      await page.evaluate(() => { window.filterCalls = 0; window.applyFilter = () => { window.filterCalls++; }; });
      await page.locator('.services-list-filter').click();
      assert.equal(await page.evaluate(() => window.filterCalls), modern ? 0 : 1);
      await page.locator('#serv-inp').fill('no match');
      assert.equal(await page.locator('.app-mtable tr').isVisible(), true, 'legacy order code must not filter services rows');
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('Order handler ownership tests passed');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
