# RoyalPanel Frontend Audit — Round 2 (post-FRONTEND_IMPLEMENTATION_PLAN) — Findings, Suggestions, Atomic Plan

> **Execution contract for the Mini model**
> 1. App root = `c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026` (all paths below are relative to it). Run all shell commands from this folder in PowerShell.
> 2. One file per subsection. Never mix edits for two files.
> 3. Files use **CRLF** line endings. Every *Search Block* below is a **single line** (or states otherwise) so it matches regardless of line endings. Match the text exactly, ignoring leading whitespace; keep the file's existing indentation.
> 4. If a Search Block is not found exactly once (or the stated count), STOP and report; do not guess.
> 5. After each Step run the Verification command. Do not start the next Step if it fails.
> 6. Do NOT edit: `assets/js/panel/perfect/main.js`, `assets/js/panel/perfect/script.js`, `assets/js/panel/<other-theme>/*` (legacy, not loaded by Perfect templates).

## 0. What was verified (baseline, before any change)

| Check | Command | Result |
|---|---|---|
| JS syntax, 8 Perfect page scripts + `functioning.js` | `node --check <file>` | all pass |
| Existing frontend contract test | `php tests/frontend/frontend_contract_test.php` | 50 passed, 0 failed |
| Round-1 fixes (CSRF in forms, mojibake in fixed templates, etc.) | same test | confirmed still in place |
| Browser/E2E (Playwright) | not run (needs live DB + server) | **not verified** — Steps below add static contract checks only |

Round 1 issues (F-01…F-08) are NOT repeated here. Findings below are new.

---

## 1. Findings (bugs, logic errors, risks)

| ID | Sev | File(s) | Defect and impact |
|---|---|---|---|
| **R2-01** | High | `public/assets/js/functioning.js` (stale copy of `assets/js/functioning.js`) | `dev_router.php:65-69` serves `public/` **before** root `assets/`. The `public` copy is 95,416 B vs 95,929 B. It lacks (a) `data-rate-precision` handling in `priceFormat()` (always prints up to 9 decimals, trailing zeros trimmed) and (b) the `data-minimum-dripfeed-interval` check (hard-codes `< 1`). Users on the public copy see wrong price precision and can submit drip-feed intervals the server rejects. |
| **R2-02** | High | `core/temp/client/Perfect/footer.twig` (lines ~243-262) | When `decoration['check_actives'] == 1` the page loads `public/snow/application.v21.26.12.js` — **file does not exist** (`public/` contains only `assets/`) → 404 on every page, then inline `new window.NewYearEvent(...)` throws `ReferenceError` inside `DOMContentLoaded`. The same block also loads third-party `https://cdn.rentalpanel.com/ny2893848_3.js` (unpinned remote script executed on every client page, no SRI). |
| **R2-03** | Medium | `assets/js/panel/perfect/orders-page.js` (`submitAction`, line 117) | Click handler sets `cancelBtn.disabled = true` / `refillBtn.disabled = true` **before** calling `submitAction`. If the user presses **No** in the confirm dialog, `submitAction` does `if (!confirmed) return;` — the button stays disabled forever until page reload. |
| **R2-04** | Medium | `assets/js/panel/perfect/neworder-page.js` (`loadFavoriteServices`, line ~801) | Does not abort the in-flight `services_list` request nor bump `state.serviceSequence`. A slow response from the previous category then overwrites the favorites list (`state.services`, `serviceSelect`). Also the aborted request's `finally` skips `setBusy(false)` (sequence mismatch) → category/service dropdown toggles can stay `disabled`. |
| **R2-05** | Medium | `neworder-page.js` (platform filter buttons, line ~1182-1186) | When a platform filter matches no category, only the title text changes to "No categories available for this filter". `categorySelect`, `serviceSelect`, `state.service` and the form fields still hold the **previous** category's service, so the user can still place an order that visibly contradicts the filter. |
| **R2-06** | Medium | `neworder-page.js` (`renderFields`, line 511) | `<input type="number" min=M step=S>`: browsers validate `(value − M) % S == 0`; the server and `validateFields` require `value % S == 0` (`core/lib/neworder_page.php:187,297`). When `M % S != 0` (e.g. min 10, step 25) native `form.checkValidity()` (line 1087) rejects valid quantities such as 25 and accepts invalid ones such as 35 (JS then rejects). Confusing, unfixable by the user. |
| **R2-07** | Medium | `neworder-page.js` (`validateFields` line 97, `renderFields` line 691) | Ignores the server setting `minimum_dripfeed_interval` (exposed as `data-minimum-dripfeed-interval` on `#neworder-page`, `neworder.twig:35`). Interval input is `min="1"` and JS check is `< 1`; the server rejects smaller-than-setting values after a full page POST. |
| **R2-08** | Medium | `footer.twig:302,338`, `orders.twig:465`, `services.twig:267` | Stale cache-bust query strings (`neworder-page.js?v=20260630-2`, `orders-page.js?v=1`, `services-page.js?v=20260711-1`, `functioning.js?v=20260713-1`) while the files changed afterwards (`neworder-page.js` modified 2026-11-09). Returning visitors keep running old JS against the new server contract. |
| **R2-09** | Medium | `assets/js/panel/perfect/tickets-page.js` (submit handler line 104; no `pageshow`) | (a) Submit handler tests `subject.value === orderSubjectId` **without** the `orderSubjectId !== "0"` guard that `toggleOrderFields()` uses. If the placeholder option has value `"0"` and no order subject exists, choosing the placeholder runs order-ID validation and blocks the form with "Enter at least one Order ID." (b) After submit the button is disabled and never re-enabled when the user returns via Back (bfcache) — neworder handles this, tickets does not. |
| **R2-10** | Low-Med | `assets/js/panel/perfect/services-page.js` (details click handler, lines 220-279) | No request ordering token: clicking service A then B quickly can render A's description (slower response) in B's modal, and A's `finally` hides B's loading indicator. |
| **R2-11** | Medium | `core/module/client/ajax_data.php:441,475` | (a) `toggle_favorite` returns `$e->getMessage()` (raw PDO/SQL text) to the browser on DB error — information disclosure. (b) `client_side_error` is CSRF-exempt and un-throttled; any logged-in user can flood the log file. |
| **R2-12** | Low | `core/temp/client/Perfect/404.twig`, `signup.twig`, `affiliates.twig` | Still contain triple-encoded UTF-8 mojibake: 404 `<title>` ("Error 404 â€” Brutalist Dark" — also leftover theme name), footer bullets, signup password placeholders (`placeholder="Ã¢â‚¬Â¢…"` renders garbage instead of ••••••••, lines 318, 331), 1 occurrence in `affiliates.twig:173`. |
| **R2-13** | Low | `api.twig:638`, `neworder.twig:524`, `signup.twig:349`, `viewticket.twig:63,95`, `blog.twig:174,375` | `target="_blank"` links without `rel="noopener noreferrer"`; two `<img>` without `alt`. |
| **R2-14** | Low | `neworder-page.js` service search (lines 929-1024) | Results list never closes on outside click; ArrowDown only focuses the first item (no Up/Down traversal) → incomplete listbox keyboard pattern despite `role="listbox"`. |

### Suggestions (not in the atomic steps below — separate tickets)

1. **Single source of truth for assets.** `public/assets/` is a generated copy (`copy_theme_assets.php`). Add `npm run sync:assets` (Step 7) and a CI check that fails when `assets/js/**` and `public/assets/js/**` differ (the new contract test in Step 9 does this for the scripts touched here).
2. **Hash-based cache busting.** Replace hand-edited `?v=` with `?v={{ asset_version }}` computed from `filemtime()` in the PHP controller; removes R2-08 permanently.
3. **i18n of JS strings.** `orders-page.js`, `services-page.js`, `neworder-page.js`, `tickets-page.js` hard-code English (`'Yes'`, `'No'`, `'Error'`, `"Link is required."`, `"Unable to load services…"`) although templates use `lang[...]`. Pass strings via `data-*` attributes as `orders.twig` already does for cancel/refill.
4. **Self-host Swiper** for `/massorder` (`footer.twig:269` loads `https://unpkg.com/swiper@8/...` unpinned to a patch version, no SRI). A local copy exists at `assets/js/aqua/swiper.min.js`; confirm version before switching.
5. **Server-side caching** for `services_list` / `service_search`: both call `neworderFetchVisibleServices()` (full catalogue) per request. Cache per client-id for 60 s in APCu/session.
6. **Ticket attachments:** add client-side size/type check (`file.size`, `file.type`) and de-duplicate by `name+size+lastModified` in `tickets-page.js` (`initAttachments`); icon is always `ri-file-image-line`.
7. **Orders page:** bulk copy actions exist only for the table view; card view has no checkboxes. The `?scroll=` restore code in `orders-page.js:195-204` is dead (nothing emits `scroll=`) — remove or implement.
8. **Delete or archive** unloaded legacy files `assets/js/panel/perfect/main.js`, `script.js` (contain Turkish mojibake, not referenced by any Perfect template or PHP module).
9. `json_encode|raw` inside `<script>` (`header.twig:238,677,678`, `neworder.twig:7`) is safe today only because PHP escapes `/`; harden with `json_encode(constant('JSON_HEX_TAG') b-or constant('JSON_HEX_AMP'))`.

---

## 2. Implementation plan

### Step 1 — Sync stale public script (R2-01)

#### File: `public/assets/js/functioning.js`
**Current State:** Older copy (95,416 B) of `assets/js/functioning.js` (95,929 B). Missing rate-precision and minimum-interval logic.
**Context Injection:** No imports. Plain browser script. Source of truth: `assets/js/functioning.js`.

**Action:** Overwrite the file with the byte-exact content of `assets/js/functioning.js`.

**Replacement Command (PowerShell):**
```powershell
Copy-Item -LiteralPath "assets/js/functioning.js" -Destination "public/assets/js/functioning.js" -Force
```

**Verification:**
- `(Get-FileHash assets/js/functioning.js).Hash -eq (Get-FileHash public/assets/js/functioning.js).Hash` prints `True`.
- `node --check public/assets/js/functioning.js` exits 0.

---

### Step 2 — Orders page: re-enable button when confirm is declined (R2-03)

#### File: `assets/js/panel/perfect/orders-page.js`
**Current State:** `submitAction(action, button)` (line 95) returns silently on `!confirmed`; the click handler (lines 327-342) already set `button.disabled = true`.
**Context Injection:** Inside the second IIFE ("DOM initialization"). `button` is the clicked `HTMLButtonElement`. `OrdersPage`, `config`, `Swal` already in scope. No new imports.

**Action — Search & Replace (1 occurrence, line 117):**

Search Block:
```js
    if (!confirmed) return;
```
Replacement Code:
```js
    if (!confirmed) {
      button.disabled = false;
      return;
    }
```

**Verification:**
- `node --check assets/js/panel/perfect/orders-page.js` exits 0.
- `node tests/orders/orders_page_js_test.js` exits 0.
- `Select-String -Path assets/js/panel/perfect/orders-page.js -Pattern 'button.disabled = false;'` returns 1 match.

#### File: `public/assets/js/panel/perfect/orders-page.js`
**Action:** `Copy-Item -LiteralPath "assets/js/panel/perfect/orders-page.js" -Destination "public/assets/js/panel/perfect/orders-page.js" -Force`
**Verification:** `(Get-FileHash assets/js/panel/perfect/orders-page.js).Hash -eq (Get-FileHash public/assets/js/panel/perfect/orders-page.js).Hash` → `True`.

---

### Step 3 — New Order page fixes (R2-04, R2-05, R2-06, R2-07, R2-14)

#### File: `assets/js/panel/perfect/neworder-page.js`
**Current State:** 1,220-line UMD module; `init()` builds `state` (line 166), `validateFields(service, values, options)` (line 45), `renderFields` (line 484), favorites loader (line 801), platform filter handler (line 1147).
**Context Injection (already in scope, add nothing):** `state` {`serviceController`, `serviceSequence`, `service`, `services`, `termsRequired`}, `form`, `fields`, `serviceSelect`, `categorySelect`, `submitButton`, helpers `setBusy(busy)`, `syncServiceDropdown()`, `updateServiceTitle()`, `element(tag, attrs, text)`. `validateFields`' third parameter is `config`.
Apply edits **3a → 3h in order**, one Search/Replace each.

**3a — Add minimum interval to state (R2-07).** Search (1 occurrence):
```js
      termsRequired: page.dataset.termsRequired === "1",
```
Replace:
```js
      termsRequired: page.dataset.termsRequired === "1",
      minimumInterval: Math.max(
        1,
        parseInt(page.dataset.minimumDripfeedInterval || "1", 10) || 1
      ),
```

**3b — Validate interval against setting (R2-07).** Search (1 occurrence):
```js
      } else if (!Number.isInteger(interval) || interval < 1) {
```
Replace:
```js
      } else if (
        !Number.isInteger(interval) ||
        interval < Math.max(1, Number(config.minimumInterval) || 1)
      ) {
```
Search (1 occurrence):
```js
        add("interval", "Drip-feed interval must be at least 1 minute.");
```
Replace:
```js
        add(
          "interval",
          `Drip-feed interval must be at least ${Math.max(1, Number(config.minimumInterval) || 1)} minute(s).`
        );
```

**3c — Pass setting at submit (R2-07).** Search (1 occurrence):
```js
          termsRequired: state.termsRequired,
```
Replace:
```js
          termsRequired: state.termsRequired,
          minimumInterval: state.minimumInterval,
```

**3d — Native min attribute on interval input (R2-07).** Search (1 occurrence):
```js
        dripOptions.append(fieldGroup("How many minutes interval? (60*24 = 1440 for daily shipping)", intervalInput));
```
Replace:
```js
        intervalInput.min = String(state.minimumInterval);
        dripOptions.append(fieldGroup("How many minutes interval? (60*24 = 1440 for daily shipping)", intervalInput));
```

**3e — Remove native step conflict (R2-06).** Search (1 occurrence, line 511):
```js
          step: service.qty_increment > 0 ? service.qty_increment : 1,
```
Replace:
```js
          step: 1,
```
(The multiple-of-step rule stays enforced by `validateFields` lines 68-73, which already prints "Quantity must be a multiple of S; the first valid quantity is N." — matches server rule `quantity % step`.)

**3f — Favorites race (R2-04).** Search (1 occurrence):
```js
      const favDetails = window.favoriteServiceDetails || [];
```
Replace:
```js
      state.serviceController?.abort();
      state.serviceSequence += 1;
      setBusy(false);
      const favDetails = window.favoriteServiceDetails || [];
```

**3g — Platform filter with no matching category (R2-05).** Search (1 occurrence):
```js
          if (title) title.textContent = "No categories available for this filter";
```
Replace:
```js
          if (title) title.textContent = "No categories available for this filter";
          state.serviceController?.abort();
          state.detailController?.abort();
          state.serviceSequence += 1;
          state.detailSequence += 1;
          state.service = null;
          fields.replaceChildren();
          serviceSelect.replaceChildren();
          serviceSelect.disabled = true;
          submitButton?.setAttribute("disabled", "");
          syncServiceDropdown();
          setBusy(false);
```
Then, for the *found* branch re-enable the button: Search (1 occurrence):
```js
          updateCategoryTitle();
          categorySelect.dispatchEvent(new Event("change", { bubbles: true }));
```
This is two lines; if not matched as one block, instead Search the single line (it appears 1 time inside the `if (found) {` block — verify with `Select-String -Pattern 'categorySelect.dispatchEvent\(new Event\("change", \{ bubbles: true \}\)\);'`, expect 3 matches in file; edit only the one whose previous line is `updateCategoryTitle();` at ~line 1180). Insert before it the line:
```js
          submitButton?.removeAttribute("disabled");
```
(`loadServices` also removes `disabled` after a successful load; this line only makes the intent explicit — skip 3g-found if the multi-line target is ambiguous; it is optional.)

**3h — Close search results on outside click (R2-14).** Search (1 occurrence):
```js
    // Event bindings
```
Replace:
```js
    document.addEventListener("click", function (event) {
      const results = document.getElementById("serviceSearchResults");
      const input = document.getElementById("serviceSearchInput");
      if (!results || !input || results.hidden) return;
      if (event.target === input || results.contains(event.target)) return;
      results.hidden = true;
      input.setAttribute("aria-expanded", "false");
    });

    // Event bindings
```

**Verification:**
- `node --check assets/js/panel/perfect/neworder-page.js` exits 0.
- `node tests/neworder/neworder_page_js_test.js` exits 0. If it fails on an assertion about `step`, open the failing assertion and update **only** that expected string to `step: 1` (do not change other assertions).
- `Select-String -Path assets/js/panel/perfect/neworder-page.js -Pattern 'minimumInterval'` returns ≥ 6 matches.
- `Select-String -Path core/temp/client/Perfect/neworder.twig -Pattern 'data-minimum-dripfeed-interval'` returns 1 match (attribute exists; if 0 matches STOP and report).

#### File: `public/assets/js/panel/perfect/neworder-page.js`
**Action:** `Copy-Item -LiteralPath "assets/js/panel/perfect/neworder-page.js" -Destination "public/assets/js/panel/perfect/neworder-page.js" -Force`
**Verification:** hashes of both files equal (`Get-FileHash`).

---

### Step 4 — Services page details modal race (R2-10)

#### File: `assets/js/panel/perfect/services-page.js`
**Current State:** IIFE; `root` click handler (line 154) is `async`; modal fetch at lines 251-279 has one `try/catch/finally`.
**Context Injection:** `modal`, `modalLoading`, `modalError`, `modalDescription`, `root`, `window.jQuery` already defined. No imports.

**4a.** Search (1 occurrence, line 67):
```js
  let searchFrame = 0;
```
Replace:
```js
  let searchFrame = 0;
  let detailSequence = 0;
```

**4b.** Search (1 occurrence, line 249):
```js
    window.jQuery(modal).modal("show");
```
Replace:
```js
    window.jQuery(modal).modal("show");
    const detailRun = ++detailSequence;
```

**4c.** Search (1 occurrence, line 267):
```js
      const payload = await response.json();
```
Replace:
```js
      const payload = await response.json();
      if (detailRun !== detailSequence) return;
```

**4d.** Search (1 occurrence, line 275):
```js
        "Unable to load service details. Please try again.";
```
Replace:
```js
        "Unable to load service details. Please try again.";
      if (detailRun !== detailSequence) modalError.hidden = true;
```
(Line 276 `modalError.hidden = false;` follows and would re-show it; therefore ALSO do 4e.)

**4e.** Search (1 occurrence, line 276):
```js
      modalError.hidden = false;
```
Count check first: `Select-String -Pattern 'modalError.hidden = false;'` returns 2 matches (lines 244 and 276). Edit only the one at line ~276 (inside `catch`, 6-space indent, directly after the `"Unable to load…"` line). Replacement:
```js
      modalError.hidden = detailRun !== detailSequence;
```
(and delete the extra line added in 4d — i.e. final catch body must be: `modalError.textContent = "Unable to load service details. Please try again."; modalError.hidden = detailRun !== detailSequence;`).

**4f.** Search (1 occurrence, line 277):
```js
    } finally {
```
Replace:
```js
    } finally {
      if (detailRun !== detailSequence) return;
```

**Verification:**
- `node --check assets/js/panel/perfect/services-page.js` exits 0.
- `Select-String -Path assets/js/panel/perfect/services-page.js -Pattern 'detailRun'` returns 5 matches.

#### File: `public/assets/js/panel/perfect/services-page.js`
**Action:** `Copy-Item -LiteralPath "assets/js/panel/perfect/services-page.js" -Destination "public/assets/js/panel/perfect/services-page.js" -Force`
**Verification:** hashes equal.

---

### Step 5 — Tickets page (R2-09)

#### File: `assets/js/panel/perfect/tickets-page.js`
**Current State:** `initTicketForm()` lines 42-126; `orderSubjectId` const at line 54; submit handler at line 103.
**Context Injection:** `form`, `subject`, `orderIds`, `submitButton`, `orderSubjectId` (string, `"0"` means "no order subject"), `sanitizeOrderIds`, `validateOrderIds`.

**5a.** Search (1 occurrence, line 104):
```js
      if (subject.value === orderSubjectId) {
```
Replace:
```js
      if (orderSubjectId !== "0" && subject.value === orderSubjectId) {
```

**5b.** Search (1 occurrence, line 83):
```js
    subject.addEventListener("change", toggleOrderFields);
```
Replace:
```js
    subject.addEventListener("change", toggleOrderFields);
    window.addEventListener("pageshow", function (event) {
      if (event.persisted && submitButton) {
        submitButton.disabled = false;
        submitButton.removeAttribute("aria-busy");
      }
    });
```

**Verification:**
- `node --check assets/js/panel/perfect/tickets-page.js` exits 0.
- `node tests/tickets/tickets_page_js_test.js` exits 0.

#### File: `public/assets/js/panel/perfect/tickets-page.js`
**Action:** `Copy-Item -LiteralPath "assets/js/panel/perfect/tickets-page.js" -Destination "public/assets/js/panel/perfect/tickets-page.js" -Force` (if the destination does not exist, create it with the same command; `Test-Path public/assets/js/panel/perfect/` must be `True`).
**Verification:** hashes equal.

---

### Step 6 — Footer: guard missing snow script (R2-02) and cache-bust (R2-08)

#### File: `core/temp/client/Perfect/footer.twig`
**Current State:** Block `{% if decoration['check_actives'] == 1 %}` (~line 241) loads a non-existent `public/snow/application.v21.26.12.js` and a remote script, then runs inline `new window.NewYearEvent(...)`. Lines 302 and 338 carry stale `?v=` values.
**Context Injection:** Twig 3 template; variables `decoration`, `active_menu`, `site`, `user`. Do not touch any other line. Do NOT delete the remote `<script src="https://cdn.rentalpanel.com/...">` automatically — see Decision note.

**6a — Guard inline initializer (single line, 1 occurrence, line 248):**
Search:
```js
var newYearEvent = new window.NewYearEvent({
```
Replace:
```js
if (typeof window.NewYearEvent !== 'function') { return; }
var newYearEvent = new window.NewYearEvent({
```
(`return` is valid: this line is inside the `document.addEventListener('DOMContentLoaded', function() {` callback two lines above.)

**6b — Cache-bust neworder script (1 occurrence):**
Search: `assets/js/panel/perfect/neworder-page.js?v=20260630-2`
Replace: `assets/js/panel/perfect/neworder-page.js?v=20261109-1`

**6c — Cache-bust functioning.js (1 occurrence):**
Search: `assets/js/functioning.js?v=20260713-1`
Replace: `assets/js/functioning.js?v=20261109-1`

> **Decision note (report to user, do not decide):** the missing `public/snow/application.v21.26.12.js` and the remote `cdn.rentalpanel.com` script belong to the vendor "New Year" decoration feature. Either restore the vendor file under `public/snow/` or disable the feature (`decoration['check_actives']`) in admin settings. 6a only prevents the JS error.

**Verification:**
- `Select-String -Path core/temp/client/Perfect/footer.twig -Pattern "typeof window.NewYearEvent"` returns 1 match.
- `Select-String -Path core/temp/client/Perfect/footer.twig -Pattern '20261109-1'` returns 2 matches.
- `php tests/frontend/frontend_contract_test.php` → `Summary: 50 passed, 0 failed`.
- `php -r "require 'vendor/autoload.php';" ` is NOT required; instead lint Twig by `php tests/theme_builder/template_contract_test.php` exits 0.

#### File: `core/temp/client/Perfect/orders.twig`
**Action (1 occurrence, line 465):** Search `orders-page.js?v=1` → Replace `orders-page.js?v=20261109-1`.
**Verification:** `Select-String -Path core/temp/client/Perfect/orders.twig -Pattern 'orders-page.js\?v=20261109-1'` returns 1 match.

#### File: `core/temp/client/Perfect/services.twig`
**Action (1 occurrence, line 267):** Search `services-page.js?v=20260711-1` → Replace `services-page.js?v=20261109-1`.
**Verification:** `Select-String -Path core/temp/client/Perfect/services.twig -Pattern 'services-page.js\?v=20261109-1'` returns 1 match.

#### File: `core/temp/client/Perfect/tickets.twig`
**Action:** Find the `<script ... tickets-page.js ...>` tag: `Select-String -Path core/temp/client/Perfect/tickets.twig -Pattern 'tickets-page.js'`. If its `src` has no `?v=`, append `?v=20261109-1` to the URL; if it has one, replace the value with `20261109-1`.
**Verification:** same `Select-String` shows `tickets-page.js?v=20261109-1`.

---

### Step 7 — Asset sync script (Suggestion 1)

#### File: `package.json`
**Current State:** `"scripts"` object contains `"test:frontend": "php tests/frontend/frontend_contract_test.php",` (single line).
**Context Injection:** JSON, keep trailing commas valid.

**Action — Search (1 occurrence):**
```json
    "test:frontend": "php tests/frontend/frontend_contract_test.php",
```
**Replacement:**
```json
    "test:frontend": "php tests/frontend/frontend_contract_test.php",
    "test:frontend:round2": "node tests/frontend/round2_contract_test.js",
    "sync:assets": "php copy_theme_assets.php",
```
**Verification:** `node -e "JSON.parse(require('fs').readFileSync('package.json','utf8'));console.log('ok')"` prints `ok`.

---

### Step 8 — Backend endpoints used by the frontend (R2-11)

#### File: `core/module/client/ajax_data.php`
**Current State:** `client_side_error` branch at line 441; `toggle_favorite` catch at line 474-476.
**Context Injection:** helper `neworderJson(array $data, int $status = 200)` terminates the request; `$_SESSION` available; `Logger::jsError(string, array)`.

**8a — Throttle (1 occurrence):**
Search:
```php
if ($action === "client_side_error") {
```
Replace:
```php
if ($action === "client_side_error") {
    $errorWindowStart = (int) ($_SESSION["client_error_window"] ?? 0);
    if (time() - $errorWindowStart > 60) {
        $_SESSION["client_error_window"] = time();
        $_SESSION["client_error_count"] = 0;
    }
    $_SESSION["client_error_count"] = (int) ($_SESSION["client_error_count"] ?? 0) + 1;
    if ($_SESSION["client_error_count"] > 5) {
        neworderJson(["ok" => true, "throttled" => true]);
    }
```

**8b — Stop leaking DB error text (1 occurrence):**
Search:
```php
        neworderJson(["ok" => false, "error" => "db_error", "message" => $e->getMessage()], 500);
```
Replace:
```php
        error_log("toggle_favorite failed: " . $e->getMessage());
        neworderJson(["ok" => false, "error" => "db_error"], 500);
```

**Verification:**
- `php -l core/module/client/ajax_data.php` prints `No syntax errors detected`.
- `Select-String -Path core/module/client/ajax_data.php -Pattern 'getMessage\(\)'` — the `toggle_favorite` branch must no longer pass it to `neworderJson` (other matches acceptable).
- `php tests/neworder/neworder_contract_test.php` exits 0.

---

### Step 9 — Templates: mojibake, 404 title, link attributes (R2-12, R2-13)

#### File: `tools/fix_mojibake.cjs` (NEW — create, tools folder is at the repository root: `c:/Users/karch/Downloads/RoyalPanel_1462026/tools`; if running from app root use `../tools/fix_mojibake.cjs`)
**Context Injection:** Node.js ≥ 18 (`TextDecoder` global). Repairs text that was UTF-8 → cp1252 → UTF-8 encoded (possibly several times). Leaves any run it cannot decode strictly untouched.

**Full file content:**
```js
const fs = require("fs");
const CP = {0x20AC:0x80,0x201A:0x82,0x0192:0x83,0x201E:0x84,0x2026:0x85,0x2020:0x86,0x2021:0x87,0x02C6:0x88,0x2030:0x89,0x0160:0x8A,0x2039:0x8B,0x0152:0x8C,0x017D:0x8E,0x2018:0x91,0x2019:0x92,0x201C:0x93,0x201D:0x94,0x2022:0x95,0x2013:0x96,0x2014:0x97,0x02DC:0x98,0x2122:0x99,0x0161:0x9A,0x203A:0x9B,0x0153:0x9C,0x017E:0x9E,0x0178:0x9F};
const CLS = "\\u0080-\\u00FF\\u0152\\u0153\\u0160\\u0161\\u0178\\u017D\\u017E\\u0192\\u02C6\\u02DC\\u2013\\u2014\\u2018-\\u201E\\u2020-\\u2022\\u2026\\u2030\\u2039\\u203A\\u20AC\\u2122";
const RUN = new RegExp("[" + CLS + "]{2,}", "g");
function undo(run) {
  const bytes = [];
  for (const ch of run) {
    const c = ch.codePointAt(0);
    if (c <= 0xFF) bytes.push(c);
    else if (CP[c] !== undefined) bytes.push(CP[c]);
    else return run;
  }
  try {
    return new TextDecoder("utf-8", { fatal: true }).decode(Uint8Array.from(bytes));
  } catch (e) {
    return run;
  }
}
function fix(text) {
  let prev;
  let cur = text;
  do { prev = cur; cur = cur.replace(RUN, undo); } while (cur !== prev);
  return cur;
}
let changed = 0;
for (const file of process.argv.slice(2)) {
  const before = fs.readFileSync(file, "utf8");
  const after = fix(before);
  if (after !== before) { fs.writeFileSync(file, after, "utf8"); changed++; console.log("fixed " + file); }
}
console.log("files changed: " + changed);
```
**Verification:** `node --check ../tools/fix_mojibake.cjs` exits 0.

#### Files: `core/temp/client/Perfect/404.twig`, `signup.twig`, `affiliates.twig` (apply script, then one manual edit)
**Action (PowerShell, from app root):**
```powershell
node ../tools/fix_mojibake.cjs core/temp/client/Perfect/404.twig core/temp/client/Perfect/signup.twig core/temp/client/Perfect/affiliates.twig
git diff --stat -- core/temp/client/Perfect/404.twig core/temp/client/Perfect/signup.twig core/temp/client/Perfect/affiliates.twig
```
Review `git diff` of the three files: every changed line must only differ in the previously garbled characters (bullets `•`, em dash `—`, `×`, etc.). If any hunk changes ASCII or Twig syntax, run `git checkout -- <file>` for that file and STOP.

**404.twig manual edit** — Search (1 occurrence, line 5, after the script ran it reads `Error 404 — Brutalist Dark`):
```html
  <title>Error 404 — Brutalist Dark</title>
```
Replace:
```html
  <title>Error 404 - Page Not Found</title>
```
**Verification:**
- `Select-String -Path core/temp/client/Perfect/404.twig,core/temp/client/Perfect/signup.twig,core/temp/client/Perfect/affiliates.twig -Pattern 'Ã|â€'` returns 0 matches.
- `Select-String -Path core/temp/client/Perfect/signup.twig -Pattern 'placeholder="••••••••"'` returns 2 matches.
- `php tests/frontend/frontend_contract_test.php` → `0 failed`.

#### File: `core/temp/client/Perfect/api.twig`
Search (1 occurrence, line 638): `class="api-button" target="_blank">`
Replace: `class="api-button" target="_blank" rel="noopener noreferrer">`
**Verification:** `Select-String -Path core/temp/client/Perfect/api.twig -Pattern 'api-button" target="_blank" rel="noopener noreferrer"'` → 1.

#### File: `core/temp/client/Perfect/signup.twig`
Search (1 occurrence, line 349): `class="link-primary" target="_blank" style=`
Replace: `class="link-primary" target="_blank" rel="noopener noreferrer" style=`
**Verification:** `Select-String -Path core/temp/client/Perfect/signup.twig -Pattern 'link-primary" target="_blank" rel="noopener noreferrer"'` → 1.

#### File: `core/temp/client/Perfect/viewticket.twig`
Search (2 occurrences, lines 63 and 95; replace all): `target="_blank" class="attachment-link"`
Replace: `target="_blank" rel="noopener noreferrer" class="attachment-link"`
**Verification:** `Select-String -Path core/temp/client/Perfect/viewticket.twig -Pattern 'rel="noopener noreferrer" class="attachment-link"'` → 2.

#### File: `core/temp/client/Perfect/neworder.twig`
Run `Get-Content core/temp/client/Perfect/neworder.twig | Select -Skip 519 -First 10`. The line 524 is the attribute line `target="_blank"` of an `<a>`. If no `rel=` appears in the same tag, replace that single line's text `target="_blank"` with `target="_blank" rel="noopener noreferrer"`.
**Verification:** `Select-String -Path core/temp/client/Perfect/neworder.twig -Pattern 'rel="noopener noreferrer"'` count increased by 1 versus before the edit.

#### File: `core/temp/client/Perfect/blog.twig`
Run `Get-Content core/temp/client/Perfect/blog.twig | Select -Skip 172 -First 3` and `... -Skip 373 -First 3`. For each `<img` at lines 174 and 375 that lacks `alt=`, insert `alt=""` immediately after `<img` (decorative thumbnails) — or `alt="{{ post['blog_title'] }}"` if the surrounding loop variable is `post` and the title is used in the adjacent heading.
**Verification:** `Select-String -Path core/temp/client/Perfect/blog.twig -Pattern '<img(?![^>]*alt=)'` returns 0 matches.

---

### Step 10 — New contract test locking these fixes

#### File: `tests/frontend/round2_contract_test.js` (NEW)
**Context Injection:** Node.js CommonJS, built-ins `fs`, `path`, `assert` only. Run from app root.

**Full file content:**
```js
const fs = require("fs");
const path = require("path");
const assert = require("assert");

const root = path.resolve(__dirname, "..", "..");
const read = (p) => fs.readFileSync(path.join(root, p), "utf8");
let passed = 0;
function check(name, fn) {
  try { fn(); passed++; console.log("PASS: " + name); }
  catch (e) { console.error("FAIL: " + name + " -> " + e.message); process.exitCode = 1; }
}

const mirrored = [
  "js/functioning.js",
  "js/panel/perfect/orders-page.js",
  "js/panel/perfect/neworder-page.js",
  "js/panel/perfect/services-page.js",
  "js/panel/perfect/tickets-page.js",
];
mirrored.forEach((rel) =>
  check("assets/" + rel + " is byte-identical to public/assets/" + rel, () => {
    assert.strictEqual(read("assets/" + rel), read("public/assets/" + rel));
  })
);

check("orders-page re-enables button when confirm is declined", () => {
  assert.ok(/if \(!confirmed\) \{\s*button\.disabled = false;\s*return;\s*\}/.test(read("assets/js/panel/perfect/orders-page.js")));
});
check("neworder-page honours minimum drip-feed interval", () => {
  const s = read("assets/js/panel/perfect/neworder-page.js");
  assert.ok(s.includes("minimumDripfeedInterval"));
  assert.ok(s.includes("config.minimumInterval"));
  assert.ok(s.includes("minimumInterval: state.minimumInterval"));
});
check("neworder-page quantity input has no native step conflict", () => {
  assert.ok(!s_has("step: service.qty_increment > 0 ? service.qty_increment : 1,"));
  function s_has(t) { return read("assets/js/panel/perfect/neworder-page.js").includes(t); }
});
check("neworder-page favorites loader aborts pending service request", () => {
  const s = read("assets/js/panel/perfect/neworder-page.js");
  const i = s.indexOf("function loadFavoriteServices()");
  assert.ok(i > 0);
  assert.ok(s.slice(i, i + 400).includes("state.serviceController?.abort();"));
});
check("services-page guards stale details responses", () => {
  assert.ok(read("assets/js/panel/perfect/services-page.js").includes("detailRun !== detailSequence"));
});
check("tickets-page guards the '0' order subject and resets on bfcache", () => {
  const s = read("assets/js/panel/perfect/tickets-page.js");
  assert.ok(s.includes('orderSubjectId !== "0" && subject.value === orderSubjectId'));
  assert.ok(s.includes("pageshow"));
});
check("footer.twig guards NewYearEvent and has fresh cache-bust values", () => {
  const s = read("core/temp/client/Perfect/footer.twig");
  assert.ok(s.includes("typeof window.NewYearEvent !== 'function'"));
  assert.ok(!s.includes("neworder-page.js?v=20260630-2"));
  assert.ok(!s.includes("functioning.js?v=20260713-1"));
});
check("ajax_data.php does not leak exception text and throttles client errors", () => {
  const s = read("core/module/client/ajax_data.php");
  assert.ok(!s.includes('"message" => $e->getMessage()'));
  assert.ok(s.includes("client_error_count"));
});
check("fixed templates contain no mojibake", () => {
  ["404.twig", "signup.twig", "affiliates.twig"].forEach((f) => {
    assert.ok(!/Ã|â€/.test(read("core/temp/client/Perfect/" + f)), f);
  });
});

console.log("round2_contract_test: " + passed + " passed");
```
**Verification:** `node tests/frontend/round2_contract_test.js` prints only `PASS:` lines and `round2_contract_test: 14 passed` (5 mirror checks + 9 below = 14), exit code 0.

---

### Step 11 — Final regression run

Run, in order, from the app root; every command must exit 0:
```powershell
node --check assets/js/panel/perfect/orders-page.js
node --check assets/js/panel/perfect/neworder-page.js
node --check assets/js/panel/perfect/services-page.js
node --check assets/js/panel/perfect/tickets-page.js
node --check assets/js/functioning.js
npm run test:orders
npm run test:neworder
npm run test:tickets
npm run test:services:js
npm run test:frontend
npm run test:frontend:round2
php -l core/module/client/ajax_data.php
```
**Manual browser checks (cannot be automated here):**
1. `/orders` → click **Cancel** → press **No** → button is clickable again; press **Yes** → button replaced by "Cancel Requested".
2. `/neworder` → choose a platform filter with no categories → form fields clear, **Place Order** disabled, submit shows "Select a service.".
3. `/neworder` → open Favorites while a category is still loading → list shows favorites only; category dropdown remains clickable.
4. Service with min 10 / step 25 → entering 25 is accepted by the browser; 35 shows "Quantity must be a multiple of 25…".
5. Admin setting `minimum_dripfeed_interval = 5` → interval 3 shows "…at least 5 minute(s)." before submit.
6. `/services` → click Details on two services quickly → modal shows only the second service's description.
7. `/tickets` → submit, press Browser Back → **Submit** button enabled.
8. Hard-reload any page: DevTools Network shows `functioning.js?v=20261109-1` and no 404 for `snow/application...js` when decorations are enabled and the vendor file is restored (or no request when the feature is disabled).
