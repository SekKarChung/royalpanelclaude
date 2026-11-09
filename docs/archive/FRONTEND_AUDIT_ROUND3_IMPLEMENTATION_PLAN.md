# RoyalPanel Frontend Audit — Round 3: Findings, Suggestions and Atomic Implementation Plan

> **Execution contract for the Mini model**
> 1. App root = `C:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`. Run every command from this folder (Git Bash or PowerShell). All paths below are relative to it.
> 2. One file per spec entry. Never mix edits for two files in one spec entry.
> 3. Every edit is a **single-line substring find/replace** run through `tools/r3_patch.cjs` (created in Step 0). The helper aborts the whole spec (writes nothing) unless every `find` matches exactly `count` times. If it aborts: STOP and report; do not guess.
> 4. After each Step run its **Verification** commands. Do not start the next Step if one fails.
> 5. Do NOT edit anything under `assets/js/builder/`, `assets/js/panel/<other-theme>/`, `vendors/`, `core/lib/twig/`.
> 6. No change in this plan touches `assets/js/**`, so `public/assets/js/**` parity is unaffected. If you ever do edit an `assets/js` file, copy it byte-identically to `public/assets/js/` too.
> 7. Do not commit. Leave the work in the working tree.

## 0. What was verified (and what was not)

Rounds 1 and 2 are already applied (checked: `php tests/frontend/frontend_contract_test.php` → 50 passed; `node tests/frontend/round2_contract_test.js` → 14 passed; `assets/js` vs `public/assets/js` hashes identical). Findings below are **new**.

How this audit was done:

| Method | Result |
|---|---|
| Dev server `APP_ENV=development php -S 127.0.0.1:8005 dev_router.php` (only port 8005 is on the `ALLOWED_HOSTS` dev list in `int/config.php:34`) | Guest pages `/ /login /signup /terms /faq /blog /api /services` return 200; `/nonexistent` 404; authenticated pages 302 to `/` (not logged in) |
| Crawled every `src`/`href` on guest pages | Found the 404/500 URLs in R3-04, R3-09, R3-10, R3-17 |
| Rendered-HTML `<div>` balance, duplicate ids | No duplicate ids. Div balance: `/` 216/217, `/login` 41/42, `/signup` 82/83, `/terms` 66/68, `/faq` 66/68, `/api` 110/111, `/services` 6203/6204 (open/close) |
| ESLint `no-undef`/`no-redeclare` etc. over client + admin JS | Only dead legacy code (R3-12); `OrdersPage`, `WaveSurfer`, `showToast`, `startPollingForRow`, `DebugLogger` are false positives (defined globally / guarded) |
| Static controller-vs-template CSRF contract comparison for admin pages | R3-01, R3-02 |

**Not verified (no logged-in session was used):** authenticated client pages (`/neworder /orders /addfunds /tickets /account` …) and admin pages were reviewed statically only. Step 11 adds a logged-in smoke check to run once a test account exists.

---

## 1. Findings (new bugs, logic errors, risks)

| ID | Sev | File(s) | Defect and impact (evidence) |
|---|---|---|---|
| **R3-01** | **High** | `core/temp/admin/appearance/files.php` vs `core/module/admin/appearance.php:5507-5535, 5594-5618` | Admin **Files page is 100% broken**. Controller calls `validateFilesCsrf()` (needs `$_POST["_csrf"]` equal to `$_SESSION["files_csrf_token"]`) for both upload and delete. The template's upload `<form>` (line 19) has **no** `_csrf` field, and Delete is a **GET link** (`<a href=".../files/delete/ID">`, line 55). Every upload and delete ends in "Invalid security token". `copyToClipboard('<?php echo $file['link']; ?>')` (line 54) also breaks if the link contains a quote. |
| **R3-02** | **High** | `core/module/admin/ajax_handlers/new_news.php:79`, `edit_news.php:98`, `core/temp/admin/appearance/news.php:71-90`, controller `appearance.php:5183-5195, 5260, 5363, 5467` | Admin **News create / edit / delete all fail**. Controller `validateNewsCsrf()` requires `$_POST["_csrf"]` = `$_SESSION["news_csrf_token"]`. The two modal forms contain no `_csrf`, and the delete button does `$.ajax({type:"GET"})` (never carries a token and the controller reads `$_POST`). `grep -rn newsCsrfToken core/temp` returns nothing. |
| **R3-03** | **High** | `PRODUCTION_DEPLOYMENT.md:18`, uploads in `core/module/admin/settings.php:206,2084`, `appearance.php:1062,1206,5301,5405,5556` | `PRODUCTION_DEPLOYMENT.md` mandates web root = `public/`, but admin uploads (logo/favicon `images/…`, blog `images/blog/…`, news `images/news/…`, Files page `img/files/…`) are written **outside `public/`** and referenced by URL path `/images/…`, `/img/files/…`. In production those URLs return 404 (`public/` contains only `assets/` and `index.php`). Observed locally: 3 blog images 404 (`images/blog/*.jpg` do not exist on disk). |
| **R3-04** | Medium | `core/temp/client/Perfect/footer.twig` (lines ~159-168) | Footer "Track Order" → `/track` and "Bulk Orders" → `/bulk` return **404** on every page (no route exists). Crawled: `404 /track`, `404 /bulk`. |
| **R3-05** | Medium | `footer.twig` (37 segments), `terms.twig` (2 segments) | Arabic text is **double-encoded mojibake** (`Ø¬Ù…ÙŠØ¹ Ø§Ù„Ø®Ø¯Ù…Ø§Øª` instead of `جميع الخدمات`). Arabic visitors see garbage in footer and terms. Dry-run repair script converts all 39 segments to valid UTF-8 (verified, Step 3). |
| **R3-06** | Medium | `core/temp/client/Perfect/mass-order-formatter.twig` lines 31-33 | Stepper links `href="#mof-input"`, `#mof-apply`, `#mof-review` resolve against `<base href="{{ site['url'] }}/">` (`header.twig:8`) → clicking navigates to the **site root** (`http://host/#mof-input`), leaving the page. `api.twig:729` works around the same issue with JS; this page has no handler. |
| **R3-07** | Medium | `core/temp/client/Perfect/services.twig:154-214` | `/services` HTML is **4,209,608 bytes** for 3,495 rows; **2,144,726 bytes (51%) are indentation whitespace** between tags (gzip transfer = 152 KB, but parse/DOM cost is paid on the full 4.2 MB, and dev server and non-gzip proxies send all of it). |
| **R3-08** | Low-Med | `core/lib/services_page.php:226` + `services.twig:161` | `data-search` contains invalid numeric character references such as `&#xDC16;` (lone surrogates). Twig 2.5's `e('html_attr')` mis-encodes 4-byte UTF-8 (the mathematical bold letters many providers put in service names). Browsers turn them into U+FFFD, so searching `followers` cannot match names written in such letters. |
| **R3-09** | Medium | `core/module/client/google.php:223`, `login.twig:108` | Login page shows "Sign in with Google" (`google == 2`), but `GET /google` answers **HTTP 500 with a `Location: https://accounts.google.com/...` header** (observed with `curl -D -`). Browsers do not follow redirects on a 5xx status, so Google sign-in is dead. Root cause not located (no entry in `logs/php_errors.log`). Step 10 contains the exact diagnostic procedure. |
| **R3-10** | Low | `footer.twig:245` | When `decoration['check_actives'] == 1` the page loads `public/snow/application.v21.26.12.js`. That file **does not exist anywhere in the repo** (`find . -name 'application.v21*'` → empty), so the decoration feature can never work and always produces a 404 plus a console error. |
| **R3-11** | Low | `header.twig` (`initializeGuestActionButtons`, `handleDropdownClick`) | (a) Guest mobile buttons: `button.innerHTML = ... + config.name` and `setAttribute('href', config.url)` insert admin-configured menu text as HTML and accept `javascript:` URLs. (b) `handleDropdownClick` calls `preventDefault()`+`stopPropagation()` for **every** `.dropdown-toggle` on the page, then `toggle.closest('.dropdown').querySelector(...)` throws `TypeError` when a toggle sits outside a `.dropdown`, and silently kills that toggle's own behaviour. |
| **R3-12** | Low | `assets/js/functioning.js` (≈ lines 800-1180, 1370-1380, 1640-1650, 1825-1860, 2607-2650) | ~1,000 lines of legacy "old neworder" code reference globals that **no template or script defines** (`serviceArray`, `generalList`, `favoriServiceList`, `paymentMethods`), plus `changeLang()` (never called; posts without `csrf_token`; `location.href = ""` resolves against `<base>` and goes to the site root). Dead code that will throw if ever wired up. |
| **R3-13** | Low | `footer.twig:268-291` | `/massorder` loads `https://unpkg.com/swiper@8/swiper-bundle.min.js` (unpinned patch, no SRI) to run `new Swiper('.nwo-categories')`, but **no template contains `.nwo-categories`** (0 matches in `neworder.twig`, `massorder.twig`, `assets/Perfect`). Pure third-party risk and weight. |
| **R3-14** | Low | `core/temp/admin/settings/general.php:410,415,420`, `core/temp/admin/login.php:7` | `notifications_message`, `notifications_url`, `notifications_url_text` are echoed raw inside `value="…"`; `<title><?= $settings["site_name"] ?></title>` raw. A quote in the setting breaks the form and is stored XSS (admin-authored). |
| **R3-15** | Low | `core/temp/admin/manager.php:93,234-235` | Legacy "Glycon Manager" forms: `/admin/manager/login` form has no `csrf_token`; `/admin/manager/update` has `<input name="_csrf" value="123">` (hard-coded dummy). `core/module/admin/manager.php` has no `login`/`update` route (only `guard`, `proxy`, `fresh`, …), so these are dead UI with a fake token. |
| **R3-16** | Low | `core/temp/client/Perfect/blog.twig:175,376` | Blog card/featured `<img>` have no `onerror` fallback; a missing image (R3-03) shows a broken-image icon and layout jump. |
| **R3-17** | Low | `core/temp/admin/settings/modules.php:30,96`, `assets/js/admin/script.js:1515-1521` | Module enable/disable is a **GET navigation** (`window.location.href = href`) with no CSRF token → any page can toggle modules by loading `/admin/settings/modules/disable/ID` in an `<img>`. Needs a coordinated backend change; tracked as suggestion S-04, not an atomic step. |
| **R3-18** | Low | `core/temp/client/Perfect/footer.twig`, `terms.twig`, `faq.twig`, `header.twig` | Rendered `<div>` imbalance (see §0 table). Browsers tolerate it, but it can swallow builder sections. Needs a localisation tool (Step 9) because the raw-template counts are polluted by `{% if %}` branches. |

### Suggestions (improvements, not in the atomic steps)

| ID | Suggestion |
|---|---|
| S-01 | **Paginate/virtualise `/services`.** After R3-07 the page is still 3,495 DOM rows. Render only the first N rows per category server-side and fetch the rest from the existing `services_list` endpoint on demand, or use `IntersectionObserver` + `<template>` chunks. Needs a design pass in `services-page.js` (`row.hidden` filtering at lines 40-65 depends on all rows being in the DOM). |
| S-02 | **One upload location.** Store uploads under `public/uploads/` (or serve a signed route) and keep a migration that rewrites stored URLs; removes the web-server alias requirement from R3-03. |
| S-03 | **Contract test for admin AJAX modals.** Add a PHP test that loads every `core/module/admin/ajax_handlers/*.php`, extracts the `<form action=…>` target, finds the controller that handles it and asserts the CSRF field name appears in the handler HTML. This class of bug (R3-01/02) is invisible to the existing suites because they never submit admin forms. |
| S-04 | Convert module enable/disable and `/cur?cur=` (currency switch) to POST+CSRF; keep GET as read-only. |
| S-05 | Load `neworder-page.js` only on `/neworder` (it is included on every page by `footer.twig:302`, 45 KB) and `functioning.js` (96 KB) split by page. |
| S-06 | CSP currently allows `'unsafe-inline'` for scripts plus `img-src *`; moving inline handlers (`onclick=`, `onerror=`) to nonce-based scripts is the long-term fix. |
| S-07 | Delete unreferenced legacy files: `core/temp/client/Perfect/js/header-app.js`, `assets/js/panel/perfect/main.js`, `assets/js/panel/perfect/script.js`, Glycon `manager.php` login/update forms. |
| S-08 | `account.php` still lets `change_lang` store an unvalidated `$_POST["lang"]` in session and DB; whitelist against available language codes. |
| S-09 | Add a logged-in Playwright smoke test (`/neworder`, `/orders`, `/addfunds`, `/tickets`, `/account`, `/admin/appearance/files`, `/admin/appearance/news`) that fails on any console error or non-2xx sub-request. |

---

## 2. Implementation plan

### Step 0 — Patch helper and baseline

#### File: `tools/r3_patch.cjs` (NEW)
**Context injection:** Node 22, CommonJS, only `fs` and `path`. Each spec file is a CommonJS module exporting an array of `{file, find, replace, count}`. `find` must be a single-line substring. `count` defaults to 1.

**Action:** create the file with exactly this content.

```js
'use strict';
const fs = require('fs');
const path = require('path');

const specPath = process.argv[2];
const dry = process.argv.includes('--dry');
if (!specPath) {
  console.error('usage: node tools/r3_patch.cjs <spec.cjs> [--dry]');
  process.exit(2);
}
const specs = require(path.resolve(specPath));
const buffers = new Map();
let failed = false;

for (const s of specs) {
  if (!buffers.has(s.file)) {
    if (!fs.existsSync(s.file)) {
      console.error('FAIL missing file: ' + s.file);
      failed = true;
      continue;
    }
    buffers.set(s.file, fs.readFileSync(s.file, 'utf8'));
  }
  let text = buffers.get(s.file);
  const eol = text.includes('\r\n') ? '\r\n' : '\n';
  const expected = s.count || 1;
  const found = text.split(s.find).length - 1;
  if (found !== expected) {
    console.error('FAIL ' + s.file + ': expected ' + expected + ' match(es) of ' +
      JSON.stringify(s.find.slice(0, 80)) + ', found ' + found);
    failed = true;
    continue;
  }
  text = text.split(s.find).join(s.replace.replace(/\r?\n/g, eol));
  buffers.set(s.file, text);
  console.log('OK   ' + s.file + ' :: ' + JSON.stringify(s.find.slice(0, 60)));
}

if (failed) {
  console.error('ABORTED: nothing was written.');
  process.exit(1);
}
if (!dry) {
  for (const [file, text] of buffers) fs.writeFileSync(file, text);
  console.log('WROTE ' + buffers.size + ' file(s).');
} else {
  console.log('DRY RUN: nothing written.');
}
```

Also create the folder `tools/r3/` (all spec files below go there).

**Baseline commands (record the results, they must stay green after every step):**
```bash
php tests/frontend/frontend_contract_test.php
node tests/frontend/round2_contract_test.js
php tests/theme_builder/template_contract_test.php
php tests/services/services_page_test.php
```

**Verification:** `node tools/r3_patch.cjs` prints the `usage:` line and exits with code 2; the four baseline commands end with PASS/0 failed (write the counts down).

---

### Step 1 — Admin Files page: add CSRF to upload and make Delete a POST (R3-01)

#### File: `core/temp/admin/appearance/files.php`
**Context injection:** PHP template included by `core/module/admin/appearance.php` after `$_SESSION["files_csrf_token"]` is created (controller line 5511). Controller reads `$_POST["_csrf"]`. Delete route is `admin/appearance/files/delete/<id>` and only needs the `_csrf` POST field (no HTTP-method check). Use `$_SESSION['files_csrf_token']` directly (do not rely on `$filesCsrfToken` scope).

**Action:** create `tools/r3/step01.cjs`:

```js
const TOKEN = `<?php echo htmlspecialchars((string)($_SESSION['files_csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>`;
module.exports = [
  {
    file: 'core/temp/admin/appearance/files.php',
    find: `<form action="<?php echo site_url('admin/appearance/files'); ?>" method="post" enctype="multipart/form-data">`,
    replace: `<form action="<?php echo site_url('admin/appearance/files'); ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="${TOKEN}">`,
  },
  {
    file: 'core/temp/admin/appearance/files.php',
    find: `<a href="<?php echo site_url('admin/appearance/files/delete/'.$file['id']); ?>" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this file?');">Delete</a>`,
    replace: `<form method="post" action="<?php echo site_url('admin/appearance/files/delete/' . (int)$file['id']); ?>" style="display:inline" onsubmit="return confirm('Are you sure you want to delete this file?');">
                      <input type="hidden" name="_csrf" value="${TOKEN}">
                      <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                    </form>`,
  },
  {
    file: 'core/temp/admin/appearance/files.php',
    find: `onclick="copyToClipboard('<?php echo $file['link']; ?>', this)"`,
    replace: `onclick="copyToClipboard(<?php echo htmlspecialchars(json_encode((string)$file['link']), ENT_QUOTES, 'UTF-8'); ?>, this)"`,
  },
];
```

Run: `node tools/r3_patch.cjs tools/r3/step01.cjs --dry` then `node tools/r3_patch.cjs tools/r3/step01.cjs`.

**Verification:**
```bash
php -l core/temp/admin/appearance/files.php
grep -c 'name="_csrf"' core/temp/admin/appearance/files.php        # must print 2 (upload) + N (one per file row); at least 2
grep -c 'files/delete/.*class="btn btn-danger btn-xs" onclick' core/temp/admin/appearance/files.php   # must print 0
```

---

### Step 2 — Admin News: add `_csrf` to both modals and POST the delete (R3-02)

#### File: `core/module/admin/ajax_handlers/new_news.php`
**Context injection:** the modal HTML is one PHP single-quoted string built with `'...' . expr . '...'` concatenation. Line 79 is `<form class="form" action="' . site_url("admin/appearance/news/new") . '" method="post" enctype="multipart/form-data" data-xhr="true">`. The token lives in `$_SESSION["news_csrf_token"]` (created when `/admin/appearance/news` loads).

#### File: `core/module/admin/ajax_handlers/edit_news.php`
Same structure at line 98 (`.../news/edit/" . $id`). Same replacement.

#### File: `core/temp/admin/appearance/news.php`
**Context injection:** PHP template with an inline jQuery `$.ajax` (lines 83-92) doing `type: "GET"`, `contentType: false`, `processData: false`. Change to a form-encoded POST that carries `_csrf`.

**Action:** create `tools/r3/step02.cjs`:

```js
const HIDDEN = `
<input type="hidden" name="_csrf" value="' . htmlspecialchars((string)($_SESSION["news_csrf_token"] ?? ""), ENT_QUOTES, "UTF-8") . '">`;
const FORM_TAIL = `method="post" enctype="multipart/form-data" data-xhr="true">`;
module.exports = [
  { file: 'core/module/admin/ajax_handlers/new_news.php',  find: FORM_TAIL, replace: FORM_TAIL + HIDDEN },
  { file: 'core/module/admin/ajax_handlers/edit_news.php', find: FORM_TAIL, replace: FORM_TAIL + HIDDEN },
  { file: 'core/temp/admin/appearance/news.php', find: `type: "GET",`,
    replace: `type: "POST",
          data: { _csrf: <?php echo json_encode((string)($_SESSION["news_csrf_token"] ?? "")); ?> },` },
  { file: 'core/temp/admin/appearance/news.php', find: `contentType: false,`,
    replace: `contentType: "application/x-www-form-urlencoded; charset=UTF-8",` },
  { file: 'core/temp/admin/appearance/news.php', find: `processData: false`, replace: `processData: true` },
];
```

Run dry, then real.

**Verification:**
```bash
php -l core/module/admin/ajax_handlers/new_news.php
php -l core/module/admin/ajax_handlers/edit_news.php
php -l core/temp/admin/appearance/news.php
grep -c '_csrf' core/module/admin/ajax_handlers/new_news.php core/module/admin/ajax_handlers/edit_news.php   # each >= 1
grep -n 'type: "GET"' core/temp/admin/appearance/news.php                                                      # no output
```

---

### Step 3 — Footer and Terms: dead links, mojibake, dead snow script (R3-04, R3-05, R3-10)

#### File: `tools/fix_mojibake.php` (NEW)
**Context injection:** PHP 8.3 CLI with `mbstring`. Repairs text that was UTF-8 → read as Windows-1252 → saved as UTF-8 again. Dry-run by default.

**Action:** create with exactly:

```php
<?php
// Usage: php tools/fix_mojibake.php <file> [--write]
$file = $argv[1] ?? null;
$write = in_array('--write', $argv, true);
if (!$file || !is_file($file)) {
    fwrite(STDERR, "usage: php tools/fix_mojibake.php <file> [--write]\n");
    exit(2);
}
$src = file_get_contents($file);
$pattern = '/(?:[\x{00C2}-\x{00F4}][\x{0080}-\x{00BF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}-\x{203A}\x{20AC}\x{2122}]+)+/u';
$fixed = 0;
$skipped = 0;
$out = preg_replace_callback($pattern, function ($m) use (&$fixed, &$skipped) {
    $bytes = mb_convert_encoding($m[0], 'Windows-1252', 'UTF-8');
    if ($bytes !== false && $bytes !== '' && $bytes !== $m[0] && mb_check_encoding($bytes, 'UTF-8')) {
        $fixed++;
        return $bytes;
    }
    $skipped++;
    return $m[0];
}, $src);
echo basename($file) . ": fixed=$fixed skipped=$skipped\n";
if ($write && $fixed > 0) {
    file_put_contents($file, $out);
    echo "written\n";
}
```

**Run (dry first, then write; expected numbers are from the dry-run done during this audit):**
```bash
php tools/fix_mojibake.php core/temp/client/Perfect/footer.twig          # expect: fixed=37 skipped=0
php tools/fix_mojibake.php core/temp/client/Perfect/terms.twig           # expect: fixed=2 skipped=0
php tools/fix_mojibake.php core/temp/client/Perfect/footer.twig --write
php tools/fix_mojibake.php core/temp/client/Perfect/terms.twig --write
```
If a dry-run number differs from the expected, STOP and report.

#### File: `core/temp/client/Perfect/footer.twig` — remove the two dead links
**Action:** create `tools/r3/step03_links.cjs` and run `node tools/r3/step03_links.cjs`:

```js
const fs = require('fs');
const f = 'core/temp/client/Perfect/footer.twig';
const t = fs.readFileSync(f, 'utf8');
const re = /[ \t]*<li>\s*<a href="\{\{ site\['url'\] \}\}\/(?:track|bulk)"[\s\S]*?<\/li>[ \t]*\r?\n?/g;
const n = (t.match(re) || []).length;
if (n !== 2) { console.error('expected 2 matches, found ' + n); process.exit(1); }
fs.writeFileSync(f, t.replace(re, ''));
console.log('removed 2 dead footer links');
```

#### File: `core/temp/client/Perfect/footer.twig` — remove the missing snow script tag
**Action:** create `tools/r3/step03_snow.cjs`, then `node tools/r3_patch.cjs tools/r3/step03_snow.cjs`:

```js
module.exports = [
  {
    file: 'core/temp/client/Perfect/footer.twig',
    find: `<script src="public/snow/application.v21.26.12.js"></script>`,
    replace: ``,
  },
];
```
(The inline `NewYearEvent` code is already guarded by Round 2; the decoration stays inert instead of 404-ing. See S-07/R3-10 for supplying the real library.)

**Verification:**
```bash
grep -c '/track"\|/bulk"' core/temp/client/Perfect/footer.twig                          # 0
grep -c 'public/snow' core/temp/client/Perfect/footer.twig                              # 0
grep -cP '[ØÙ][\x{0080}-\x{00BF}]' core/temp/client/Perfect/footer.twig core/temp/client/Perfect/terms.twig   # 0 for both (if grep -P is unsupported: php tools/fix_mojibake.php <file> must print fixed=0)
php tests/theme_builder/template_contract_test.php                                      # still 0 failed
php tests/frontend/frontend_contract_test.php                                           # still 50 passed
```

---

### Step 4 — Mass Order Formatter: in-page anchors broken by `<base href>` (R3-06)

#### File: `core/temp/client/Perfect/mass-order-formatter.twig`
**Context injection:** the file ends with `{% include 'footer.twig' %}` (exactly once). Anchors `a.mof-stepper-item` point at ids `mof-input`, `mof-apply`, `mof-review` which exist on `<section id=…>` elements. `header.twig:8` sets `<base href="{{ site['url'] }}/">`.

**Action:** create `tools/r3/step04.cjs`:

```js
module.exports = [
  {
    file: 'core/temp/client/Perfect/mass-order-formatter.twig',
    find: `{% include 'footer.twig' %}`,
    replace: `<script>
(function () {
  // <base href> makes plain "#id" links navigate to the site root; scroll in place instead.
  document.querySelectorAll('a.mof-stepper-item[href^="#"]').forEach(function (link) {
    link.addEventListener('click', function (event) {
      var hash = link.getAttribute('href');
      var target = document.getElementById(hash.slice(1));
      if (!target) { return; }
      event.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', window.location.pathname + window.location.search + hash);
      }
    });
  });
})();
</script>
{% include 'footer.twig' %}`,
  },
];
```

**Verification:** `node tools/r3_patch.cjs tools/r3/step04.cjs`; `grep -c 'a.mof-stepper-item\[href' core/temp/client/Perfect/mass-order-formatter.twig` → 1; `php tests/theme_builder/template_contract_test.php` → 0 failed.

---

### Step 5 — Header: harden guest buttons and dropdown handler (R3-11)

#### File: `core/temp/client/Perfect/header.twig`
**Context injection:** each of the three `find` strings occurs exactly once (verified with `grep -c`). `config` is `{icon_class, name, url}` from `guestLoginMenu`/`guestSignupMenu` JSON.

**Action:** create `tools/r3/step05.cjs`:

```js
module.exports = [
  {
    file: 'core/temp/client/Perfect/header.twig',
    find: `button.setAttribute('href', config.url);`,
    replace: `button.setAttribute('href', /^\\s*(javascript|data|vbscript):/i.test(String(config.url || '')) ? '#' : String(config.url || '#'));`,
  },
  {
    file: 'core/temp/client/Perfect/header.twig',
    find: `button.innerHTML = (config.icon_class ? '<i class="' + config.icon_class + '" style="margin-right:6px;"></i>' : '') + config.name;`,
    replace: `button.textContent = '';
        if (config.icon_class) {
          const guestIcon = document.createElement('i');
          guestIcon.className = String(config.icon_class);
          guestIcon.style.marginRight = '6px';
          button.appendChild(guestIcon);
        }
        button.appendChild(document.createTextNode(String(config.name || '')));`,
  },
  {
    file: 'core/temp/client/Perfect/header.twig',
    find: `if (!toggle || toggle.matches('[data-order-dropdown-toggle]')) return;`,
    replace: `if (!toggle || toggle.matches('[data-order-dropdown-toggle]') || !toggle.closest('.dropdown')) return;`,
  },
];
```

**Verification:**
```bash
node tools/r3_patch.cjs tools/r3/step05.cjs
grep -c "button.innerHTML = (config.icon_class" core/temp/client/Perfect/header.twig   # 0
php tests/theme_builder/template_contract_test.php                                     # 0 failed
php tests/theme_builder/preview_contract_test.php                                      # all pass (renders every page)
```

---

### Step 6 — Services page: trim 2 MB of whitespace (R3-07) and fix `data-search` (R3-08)

#### File: `core/temp/client/Perfect/services.twig`
**Context injection:** Twig **2.5.0** (`core/lib/twig/twig/lib/Twig/Environment.php:19`). `{% apply %}` does NOT exist in 2.5; use `{% spaceless %}…{% endspaceless %}`. File uses LF endings. Row loop is `{% for service in category['services'] %}` (line 155, count 1) ending before `</tbody>` (count 1, line 214).

#### File: `core/lib/services_page.php`
**Context injection:** `declare(strict_types=1)`; helper naming style `servicesPageXxx`. Line 226 builds `search_text`; `$serviceId . " " . $row["category_name"] . " " . $name,` occurs once. `ext-intl` is NOT installed in CLI here, so the helper must work with and without `Normalizer`.

**Action:** create `tools/r3/step06.cjs`:

```js
module.exports = [
  {
    file: 'core/temp/client/Perfect/services.twig',
    find: `{% for service in category['services'] %}`,
    replace: `{% spaceless %}{% for service in category['services'] %}`,
  },
  {
    file: 'core/temp/client/Perfect/services.twig',
    find: `</tbody>`,
    replace: `{% endspaceless %}</tbody>`,
  },
  {
    file: 'core/lib/services_page.php',
    find: `function servicesPageFormatRate(float $rate): string`,
    replace: `function servicesPageSearchFold(string $text): string
{
    if (class_exists('Normalizer')) {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_KC);
        if (is_string($normalized)) {
            $text = $normalized;
        }
    }
    // Twig 2.5 html_attr turns 4-byte characters into invalid &#xDC..; references: drop them.
    return (string) preg_replace('/[\\x{10000}-\\x{10FFFF}]/u', '', $text);
}

function servicesPageFormatRate(float $rate): string`,
  },
  {
    file: 'core/lib/services_page.php',
    find: `$serviceId . " " . $row["category_name"] . " " . $name,`,
    replace: `servicesPageSearchFold($serviceId . " " . $row["category_name"] . " " . $name),`,
  },
];
```

**Verification:**
```bash
node tools/r3_patch.cjs tools/r3/step06.cjs
php -l core/lib/services_page.php
php tests/services/services_page_test.php && php tests/services/services_contract_test.php     # both PASS
curl -s -o /tmp/svc.html -w "%{size_download}\n" http://127.0.0.1:8005/services              # must be < 2,300,000 (was 4,209,608)
grep -c '&#xDC' /tmp/svc.html                                                                # must print 0
```
(Server start command if needed: `APP_ENV=development php -S 127.0.0.1:8005 dev_router.php`.) Visual check: open `/services`, confirm the ID/name/price/button columns look unchanged and search for `followers` still filters rows. If inline spacing between adjacent inline elements looks wrong, revert only the two `services.twig` entries and report.

---

### Step 7 — Blog image fallback (R3-16)

#### File: `core/temp/client/Perfect/blog.twig`
**Context injection:** two `<img>` tags (lines ~175 and ~376) with `src="{{ post['blog_image'] }}"` and `src="{{ featured['blog_image'] }}"`, each exactly once.

**Action:** create `tools/r3/step07.cjs`:

```js
const FALLBACK = ` onerror="this.onerror=null;this.style.visibility='hidden';"`;
module.exports = [
  { file: 'core/temp/client/Perfect/blog.twig', find: `src="{{ post['blog_image'] }}"`,     replace: `src="{{ post['blog_image'] }}"` + FALLBACK },
  { file: 'core/temp/client/Perfect/blog.twig', find: `src="{{ featured['blog_image'] }}"`, replace: `src="{{ featured['blog_image'] }}"` + FALLBACK },
];
```

**Verification:** `node tools/r3_patch.cjs tools/r3/step07.cjs`; `grep -c 'onerror=' core/temp/client/Perfect/blog.twig` → at least 2; `php tests/theme_builder/template_contract_test.php` → 0 failed.

---

### Step 8 — Admin escaping (R3-14)

#### File: `core/temp/admin/settings/general.php` and `core/temp/admin/login.php`
**Context injection:** each `find` occurs once (verified).

**Action:** create `tools/r3/step08.cjs`:

```js
const esc = (expr) => `htmlspecialchars((string)${expr}, ENT_QUOTES, 'UTF-8')`;
module.exports = [
  { file: 'core/temp/admin/settings/general.php', find: `value="<?=$settings["notifications_message"]?>"`,  replace: `value="<?=${esc('$settings["notifications_message"]')}?>"` },
  { file: 'core/temp/admin/settings/general.php', find: `value="<?=$settings["notifications_url"]?>"`,      replace: `value="<?=${esc('$settings["notifications_url"]')}?>"` },
  { file: 'core/temp/admin/settings/general.php', find: `value="<?=$settings["notifications_url_text"]?>"`, replace: `value="<?=${esc('$settings["notifications_url_text"]')}?>"` },
  { file: 'core/temp/admin/login.php', find: `<title><?= $settings["site_name"] ?></title>`, replace: `<title><?= ${esc('$settings["site_name"]')} ?></title>` },
];
```

**Verification:** `node tools/r3_patch.cjs tools/r3/step08.cjs`; `php -l core/temp/admin/settings/general.php`; `php -l core/temp/admin/login.php`; `grep -c 'htmlspecialchars((string)$settings\["notifications' core/temp/admin/settings/general.php` → 3.

---

### Step 9 — Production deployment docs for uploads (R3-03) and div-balance tool (R3-18)

#### File: `PRODUCTION_DEPLOYMENT.md`
**Action (manual insert, doc only):** immediately **before** the line that starts `3. Create a server-owned environment file outside the repository and configure` (occurs once) insert the following block, including a blank line before and after it:

~~~markdown
2a. Admin uploads are written outside `public/` (`images/` for logo, favicon, blog and news
   images; `img/files/` for the admin Files page). Expose exactly these two directories
   through the web server and make sure PHP never executes there:

   Apache (inside the VirtualHost):

   ```apache
   Alias /images/ "/var/www/RoyalPanel/images/"
   Alias /img/files/ "/var/www/RoyalPanel/img/files/"
   <Directory "/var/www/RoyalPanel/images">
       Require all granted
       Options -Indexes -ExecCGI
       php_admin_flag engine off
   </Directory>
   <Directory "/var/www/RoyalPanel/img/files">
       Require all granted
       Options -Indexes -ExecCGI
       php_admin_flag engine off
   </Directory>
   ```

   Nginx:

   ```nginx
   location ^~ /images/    { alias /var/www/RoyalPanel/images/;    location ~ \.php$ { return 403; } }
   location ^~ /img/files/ { alias /var/www/RoyalPanel/img/files/; location ~ \.php$ { return 403; } }
   ```

   Without this, every uploaded logo, blog image, news image and Files-page image returns 404.
~~~

#### File: `tools/div_balance.cjs` (NEW, diagnostic only)
```js
'use strict';
const http = require('http');
const base = process.argv[2] || 'http://127.0.0.1:8005';
const pages = (process.argv[3] || ',login,signup,terms,faq,blog,api,services').split(',');
const get = (u) => new Promise((res) => http.get(u, (r) => { let b = ''; r.on('data', (c) => (b += c)); r.on('end', () => res({ code: r.statusCode, body: b })); }).on('error', () => res({ code: 0, body: '' })));
(async () => {
  for (const p of pages) {
    const { code, body } = await get(base + '/' + p);
    const open = (body.match(/<div[\s>]/g) || []).length;
    const close = (body.match(/<\/div>/g) || []).length;
    let depth = 0, firstNeg = -1;
    const re = /<div[\s>]|<\/div>/g; let m;
    while ((m = re.exec(body))) {
      depth += m[0] === '</div>' ? -1 : 1;
      if (depth < 0 && firstNeg < 0) firstNeg = body.slice(0, m.index).split('\n').length;
    }
    console.log('/' + p, 'http=' + code, 'open=' + open, 'close=' + close, 'delta=' + (open - close), firstNeg > 0 ? 'first-negative-line=' + firstNeg : '');
  }
})();
```
**How to use for R3-18:** run `node tools/div_balance.cjs`. For each page with `delta < 0`, open the rendered page (`curl http://127.0.0.1:8005/<page> > out.html`), go to `first-negative-line`, find the matching extra `</div>` and delete **that one** `</div>` in the template that emitted it (footer-owned imbalance = `footer.twig`; page-specific = `terms.twig` / `faq.twig`). Re-run until every guest page has `delta = 0`. Do not delete `</div>` tags inside `{% if user['auth'] %}` blocks without re-running the authenticated render in Step 11.

**Verification:** `grep -c 'Alias /images/' PRODUCTION_DEPLOYMENT.md` → 1; `node tools/div_balance.cjs` runs and prints one line per page.

---

### Step 10 — Google sign-in 500 (R3-09): diagnose, then fix (requires a decision with evidence)

#### File: `core/module/client/google.php` (temporary diagnostic, then revert)
**Action:**
1. Add as the very first line after `<?php`: `register_shutdown_function(function () { error_log('GOOGLE-DEBUG ' . json_encode(['last' => error_get_last(), 'status' => http_response_code()])); });`
2. `curl -s -o /dev/null -D - http://127.0.0.1:8005/google | head -3`
3. `tail -n 5 logs/php_errors.log` and read the `GOOGLE-DEBUG` line.
4. Remove the temporary line.

**Decision table:**
- `last` shows an uncaught `Error`/`TypeError` in `core/google/src/...` → fix that call (most likely PHP 8.3 incompatibility in the bundled `Google_Client`); re-run Step 10.2 until the status is 302.
- `last` is null and status is 500 → something earlier set the status; `grep -n "http_response_code(500)" -r index.php int core/lib | head` and make `google.php` call `http_response_code(302);` immediately before `header('location:'.$client->createAuthUrl());` (line ~223).

**Verification:** `curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8005/google` prints `302`. Report the root cause you found.

---

### Step 11 — Regression test file and full verification

#### File: `tests/frontend/round3_contract_test.js` (NEW)
**Context injection:** Node CommonJS, `fs` only; mirrors the style of `tests/frontend/round2_contract_test.js` (PASS/FAIL lines, non-zero exit on failure).

```js
'use strict';
const fs = require('fs');
let pass = 0, fail = 0;
const t = (name, ok) => { if (ok) { pass++; console.log('PASS: ' + name); } else { fail++; console.log('FAIL: ' + name); } };
const r = (f) => fs.readFileSync(f, 'utf8');

const files = r('core/temp/admin/appearance/files.php');
t('admin files: upload+delete carry _csrf', (files.match(/name="_csrf"/g) || []).length >= 2);
t('admin files: delete is not a GET link', !/<a[^>]*files\/delete\//.test(files));
t('new_news modal carries _csrf', /name="_csrf"/.test(r('core/module/admin/ajax_handlers/new_news.php')));
t('edit_news modal carries _csrf', /name="_csrf"/.test(r('core/module/admin/ajax_handlers/edit_news.php')));
const news = r('core/temp/admin/appearance/news.php');
t('news delete is POST with _csrf', /type: "POST"/.test(news) && /_csrf:/.test(news) && !/type: "GET"/.test(news));

const footer = r('core/temp/client/Perfect/footer.twig');
t('footer: no /track or /bulk links', !/\/(track|bulk)"/.test(footer));
t('footer: no mojibake', !/[\u00D8\u00D9][\u0080-\u00BF\u0152-\u2122]/.test(footer));
t('footer: no missing snow script', !footer.includes('public/snow/'));
t('terms: no mojibake', !/[\u00D8\u00D9][\u0080-\u00BF\u0152-\u2122]/.test(r('core/temp/client/Perfect/terms.twig')));
t('mass-order-formatter: stepper anchors handled', r('core/temp/client/Perfect/mass-order-formatter.twig').includes("a.mof-stepper-item[href^=\"#\"]"));

const header = r('core/temp/client/Perfect/header.twig');
t('header: guest buttons not built with innerHTML', !header.includes('button.innerHTML = (config.icon_class'));
t('header: dropdown handler guards missing .dropdown', header.includes("!toggle.closest('.dropdown')"));

t('services.twig uses spaceless around rows', /\{% spaceless %\}\{% for service in category/.test(r('core/temp/client/Perfect/services.twig')) && r('core/temp/client/Perfect/services.twig').includes('{% endspaceless %}</tbody>'));
t('services_page.php folds search text', r('core/lib/services_page.php').includes('servicesPageSearchFold('));
t('blog.twig images have onerror fallback', (r('core/temp/client/Perfect/blog.twig').match(/onerror=/g) || []).length >= 2);
t('admin general.php escapes notification fields', !/value="<\?=\$settings\["notifications_message"\]\?>"/.test(r('core/temp/admin/settings/general.php')));
t('admin login.php escapes title', /<title><\?= htmlspecialchars/.test(r('core/temp/admin/login.php')));
t('deployment doc maps upload dirs', r('PRODUCTION_DEPLOYMENT.md').includes('Alias /images/'));

console.log('round3_contract_test: ' + pass + ' passed' + (fail ? ', ' + fail + ' FAILED' : ''));
process.exit(fail ? 1 : 0);
```

#### File: `package.json`
**Context injection:** the `"test:frontend"` script is exactly `"test:frontend": "php tests/frontend/frontend_contract_test.php",` (line 55).
**Action:** create `tools/r3/step11.cjs` and run it through the helper:

```js
module.exports = [
  {
    file: 'package.json',
    find: `"test:frontend": "php tests/frontend/frontend_contract_test.php",`,
    replace: `"test:frontend": "php tests/frontend/frontend_contract_test.php && node tests/frontend/round2_contract_test.js && node tests/frontend/round3_contract_test.js",`,
  },
];
```

**Final verification (all must pass):**
```bash
node tests/frontend/round3_contract_test.js                 # all PASS (18 assertions), exit 0
npm run test:frontend                                       # round 1 (50) + round 2 (14) + round 3
npm run test:services:php
npm run test:builder:php
php tests/theme_builder/preview_contract_test.php           # renders every page, auth + guest
node tools/div_balance.cjs                                  # report; target delta=0 on all guest pages
for p in "" login signup terms faq blog api services; do printf "/%s " "$p"; curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8005/$p; done   # all 200
```

**Logged-in smoke check (do once a test account exists; use the `tests/neworder/neworder.spec.js` login helper or sign up a throw-away local account on `127.0.0.1:8005`):** visit `/neworder /orders /addfunds /tickets /account /massorder /mass-order-formatter`, confirm no console errors and that the mass-order-formatter stepper links scroll in place. As admin: upload and delete a file at `/admin/appearance/files`; create, edit and delete a news item at `/admin/appearance/news`; each must report success.

---

## 3. Rollback

Every step edits only the files named in it. To undo a step: `git checkout -- <file>` for modified tracked files (note the working tree already contains uncommitted work from earlier rounds, so prefer undoing by re-running the spec with `find`/`replace` swapped, or restoring from your own copy), and delete the new files (`tools/r3/*`, `tools/r3_patch.cjs`, `tools/fix_mojibake.php`, `tools/div_balance.cjs`, `tests/frontend/round3_contract_test.js`).

## 4. Order of importance if time is short

Steps 1 and 2 (admin Files/News totally broken), Step 9 doc + R3-03 decision (production images 404), Step 3 (footer dead links and Arabic garbage), Step 10 (Google sign-in), then Steps 4-8.
