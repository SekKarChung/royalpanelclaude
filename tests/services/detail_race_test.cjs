'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('@playwright/test');
(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage();
    await page.setContent(`<main id="services-page">
      <input id="serv-inp"><button id="category-trigger"><span class="category-current"></span></button>
      <div id="category-menu"><input class="category-search"></div>
      <span id="services-visible-count"></span><div id="services-empty-state"></div><div id="services-copy-status"></div>
      <button class="details-button" data-service-id="1" data-service-name="One">One</button>
      <button class="details-button" data-service-id="2" data-service-name="Two">Two</button>
      <div id="services-details-modal"><span id="services-details-title"></span><span id="services-details-loading"></span><span id="services-details-error" hidden></span><span id="services-details-description"></span><a id="services-order-link"></a></div>
    </main>`);
    await page.evaluate(() => {
      window.jQuery = () => ({ modal() {} });
      window.jQuery.fn = { modal() {} };
      window.pendingRequests = [];
      window.fetch = () => new Promise((resolve, reject) => window.pendingRequests.push({resolve, reject}));
    });
    await page.addScriptTag({path: path.resolve('assets/js/panel/perfect/services-page.js')});
    await page.locator('[data-service-id="1"]').click();
    await page.locator('[data-service-id="2"]').click();
    await page.evaluate(() => window.pendingRequests[1].reject(new Error('new request failed')));
    await page.waitForFunction(() => !document.getElementById('services-details-error').hidden);
    await page.evaluate(() => window.pendingRequests[0].reject(new Error('old request failed')));
    await page.waitForTimeout(50);
    assert.equal(await page.locator('#services-details-error').isVisible(), true, 'Stale error must not hide the current error');
    assert.equal(await page.locator('#services-details-loading').isHidden(), true, 'Current request must stop loading');
    console.log('Services detail requests preserve the latest error');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
