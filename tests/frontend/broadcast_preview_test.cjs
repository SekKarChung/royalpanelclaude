const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '../..');
const asset = (...parts) => path.join(root, ...parts);

(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    for (const [formId, purify] of [['createBroadcastForm', true], ['editBroadcastForm', true], ['createBroadcastForm', false]]) {
      const page = await browser.newPage();
      await page.setContent(`<form id="${formId}" class="form-premium-layout">
        <input name="title" value="Hello"><input name="expiry_date"><input id="action-text-input" value="Open">
        <select id="icon-select"><option value="info">Info</option></select>
        <select id="priority-select"><option value="normal">Normal</option><option value="urgent">Urgent</option></select>
        <select id="position-select"><option value="center">Center</option></select>
        <select id="backdrop-select"><option value="dimmed">Dimmed</option></select>
        <textarea id="summernote"></textarea></form><input id="isAllPage" type="checkbox"><div id="allPages"></div>
        <div id="preview-title-text"></div><i id="preview-icon-graphic"></i><button id="preview-confirm-btn-el"></button>
        <button id="preview-cancel-btn-el"></button><div id="preview-popup"></div><div class="preview-corner-accent"></div>
        <div id="viewport-backdrop"></div><div id="preview-desc-body"></div>`);
      await page.addScriptTag({ path: asset('assets/third-party/admin/jquery.min.js') });
      if (purify) await page.addScriptTag({ path: asset('assets/third-party/admin/purify.min.js') });
      await page.addScriptTag({ path: asset('assets/js/admin/broadcast-form.js') });
      await page.fill('#summernote', '<p><strong>Safe text</strong></p><img src=x onerror="window.attacked=1"><script>window.attacked=1</script>');
      await page.waitForFunction(() => document.querySelector('#preview-desc-body').textContent.includes('Safe text'));
      assert.equal(await page.locator('#preview-title-text').textContent(), 'Hello');
      await page.selectOption('#priority-select', 'urgent');
      assert.equal(await page.locator('#preview-cancel-btn-el').isVisible(), false);
      assert.equal(await page.evaluate(() => window.attacked), undefined);
      assert.equal(await page.locator('#preview-desc-body script, #preview-desc-body [onerror]').count(), 0);
      assert.equal(await page.locator('#preview-desc-body strong').count(), purify ? 1 : 0);
      await page.close();
    }
    console.log('Broadcast preview tests passed');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
