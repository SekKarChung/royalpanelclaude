# Perfect theme builder · owner workflow implementation plan

Target `/admin/appearance/themes/Perfect/builder`. Execute the numbered steps in order in the current checkout. The audience is a panel owner who can describe a task such as “add a banner” but may not know what an inspector, draft checksum, or component is.

## Design recommendation

| Moment | What the owner sees today | Proposed interaction | Acceptance condition |
| --- | --- | --- | --- |
| Starting on Home | Free-text task search already previews one named action. The placeholder disappears when the owner types. | Keep three clickable examples under the field. Choosing one fills the field and focuses the suggested action. Enter then opens the existing tool. | A first-time owner can find the logo settings without typing or scanning the whole launchpad. |
| Returning to unfinished work | Page rows collapse local edits and saved drafts into “Not live yet”. A panel with many pages requires scanning each group. | Use a native “Private changes only” checkbox alongside page search. Give local edits, saved drafts, and clean pages distinct labels. | Searching “ord” with the filter checked finds matching private order pages. Clearing the checkbox immediately restores other search matches. |
| Selecting the edit target | The outline already has “My additions only”. Both lists occupy the Pages drawer. | Place the new filter and its empty state directly with the page list. Keep the outline and its checkbox below. | Filtering pages leaves the current canvas, section selection, and outline intact. |
| Reviewing a publish | The modal lists every frozen item and describes its scope. A shared footer can look like another individual page in a long list. | Put a count by reach directly above the list. Count pages separately from site style, header, and footer. Keep the individual descriptions and confirmation below. | The owner can identify a change affecting multiple pages before confirming. |

![Home search concept showing three examples and a single suggested action](images/01-home-task-search.png)

![Pages drawer concept showing a private-change filter above the separate page outline](images/02-private-page-finder.png)

The images illustrate two interaction states. The code blocks below specify exact copy, selectors and sizing. In particular, the existing drawer width and dashboard preview come from the running builder. Use the existing chrome theme tokens in both light and dark modes. The example with two private pages illustrates a possible editing session.

## Execution contract

- Start from the checkout containing `bldHomeSearchMatch`, `updateStudioMatch()`, and `bldOnlyAdditions`. These features were delivered in the previous iteration. Each **Find** block below matches once in its named source. Use literal multiline replacement with line endings normalized during matching. If the match count differs, inspect that file's diff before editing.
- Limit the new UI to the guided Perfect workspace, identified by `$guidedWorkspace` in PHP and the filter element in JavaScript. Use the existing save, page-switch, preview and publish controls, including their disabled checks. Keep all new UI state in the current document.
- The runtime sources and the browser specs are the only handwritten edits. Generate the deployment assets with the existing build command in Step 7. No API, database, migration, new package, external font or customer-facing theme change is required.
- Desktop editing starts at 640 CSS pixels. At 639 px and below the current product offers draft review on the device. Keep that responsive boundary.

## Step 1 · Place the controls beside the lists they affect

**File** `core/temp/admin/appearance/themes-builder.php`

**Imports and types** No imports. `$guidedWorkspace` is a PHP boolean established before the shell markup. The example buttons live inside an existing HTML search form. `bldPageList` and `bldSimpleOutline` are different containers.

**Current state** The home form has a submit button and live hint. The page-search empty message currently appears below the outline.

### 1.1 · Keep the live hint directly after the task examples.

**Find**

```php
        <p class="bld-home__search-hint" id="bldHomeSearchHint" aria-live="polite"></p>
```

**Replace with**

```php
<?php if ($guidedWorkspace): ?>
        <div class="bld-task-examples" role="group" aria-label="Example tasks">
          <button type="button" class="tb-btn" data-task-example="change my logo">Change my logo</button>
          <button type="button" class="tb-btn" data-task-example="add a banner">Add a banner</button>
          <button type="button" class="tb-btn" data-task-example="preview on phone">Preview on phone</button>
        </div>
<?php endif; ?>
        <p class="bld-home__search-hint" id="bldHomeSearchHint" aria-live="polite"></p>
```

### 1.2 · Insert the filter after the page-name input and before its results.

**Find**

```php
        <nav id="bldPageList" class="panel-scroll bld-page-list" aria-label="Choose a website page"></nav>
```

**Replace with**

```php
<?php if ($guidedWorkspace): ?>
        <label class="bld-private-filter">
          <input type="checkbox" id="bldPrivatePagesOnly" aria-controls="bldPageList">
          Private changes only
        </label>
<?php endif; ?>
        <nav id="bldPageList" class="panel-scroll bld-page-list" aria-label="Choose a website page"></nav>
        <p id="bldPageSearchEmpty" class="bld-page-empty" role="status" hidden>No pages match your search.</p>
```

### 1.3 · Remove the previous empty-message location. Match both lines so the newly inserted copy stays in place.

**Find**

```php
        <p id="bldPageSearchEmpty" class="bld-page-empty" role="status" hidden>No pages match your search.</p>
        <p class="bld-page-note">Edits stay private until you publish.</p>
```

**Replace with**

```php
        <p class="bld-page-note">Edits stay private until you publish.</p>
```

- **Verification** Run `php -l core/temp/admin/appearance/themes-builder.php`. Run `rg -c 'id="bldPageSearchEmpty"' core/temp/admin/appearance/themes-builder.php` and expect `1`.

## Step 2 · Connect the examples, filter and publish summary

**File** `assets/js/builder/editor-app.js`

**Imports and types** No imports. This file is an IIFE. `on(el, event, fn)` ignores null elements. `$$` returns an array. `studioSearch` and `studioMatch` are DOM elements. `pageStates[slug]?.dirty` represents local work. `_serverDraftPages` maps a slug to the server’s unpublished-change decision. A missing key means there is no confirmed per-page result. `frozenManifest.items` is an array of reviewed objects with `kind`, `slug` and `label`.

**Current state** Task matching, list rendering, keyboard focus restoration, grouped navigation, page status updates and publish confirmation already exist. Make these local replacements inside their existing closures.

### 2.1 · On example selection, fill the native search input, compute its match and focus the submit button. An example selection itself performs zero theme writes.

**Find**

```javascript
  on(studioSearch, "input", updateStudioMatch);
```

**Replace with**

```javascript
  on(studioSearch, "input", updateStudioMatch);
  $$("#bldHomeSearchForm [data-task-example]").forEach(function (button) {
    on(button, "click", function () {
      studioSearch.value = button.dataset.taskExample;
      if (updateStudioMatch()) studioMatch.focus();
      else studioSearch.focus();
    });
  });
```

### 2.2 · Read the existing page facts without creating page state. Inside setupRedesignFeatures add the scoped UI references.

**Find**

```javascript
    var pageNavigatorSignature = "";
```

**Replace with**

```javascript
    var privatePages = document.getElementById("bldPrivatePagesOnly");
    var pageEmpty = document.getElementById("bldPageSearchEmpty");
    var pageNavigatorSignature = "";

    function pageListState(slug) {
      if (pageStates[slug] && pageStates[slug].dirty) return "unsaved";
      if (_serverDraftPages[slug]) return "draft";
      if (Object.prototype.hasOwnProperty.call(_serverDraftPages, slug)) return "clean";
      return "unknown";
    }
```

### 2.3 · Include the filter and the derived state in the render signature. A change from unknown to clean must invalidate the list even if the option text stays the same.

**Find**

```javascript
      var signature = [query, activePage, pagePicker.disabled].concat(
        Array.prototype.map.call(pagePicker.options, function (option) {
          return [option.value, option.textContent, Boolean(_serverDraftPages[option.value]),
            Boolean(pageStates[option.value] && pageStates[option.value].dirty)].join(":");
        })).join("|");
```

**Replace with**

```javascript
      var onlyPrivate = Boolean(privatePages && privatePages.checked);
      var signature = [query, onlyPrivate, activePage, pagePicker.disabled].concat(
        Array.prototype.map.call(pagePicker.options, function (option) {
          return [option.value, option.textContent, pageListState(option.value)].join(":");
        })).join("|");
```

### 2.4 · Intersect the text filter and private-state filter before adding a page to its existing group.

**Find**

```javascript
        if (query && label.toLowerCase().indexOf(query) === -1) return;
```

**Replace with**

```javascript
        if (query && label.toLowerCase().indexOf(query) === -1) return;
        var state = pageListState(option.value);
        if (onlyPrivate && state !== "draft" && state !== "unsaved") return;
```

### 2.5 · Carry that state into each rendered row.

**Find**

```javascript
        groups[index].pages.push({ slug: option.value, label: label });
```

**Replace with**

```javascript
        groups[index].pages.push({ slug: option.value, label: label, state: state });
```

### 2.6 · Give guided rows explicit text. Unknown means the list has no confirmed status for that page, including during initial load. Local dirty state takes priority over an older saved draft.

**Find**

```javascript
          var pending = Boolean(_serverDraftPages[page.slug] || (pageStates[page.slug] && pageStates[page.slug].dirty));
          status.textContent = pending ? "Not live yet" : "Live";
          status.className = pending ? "is-pending" : "";
```

**Replace with**

```javascript
          var pending = page.state === "draft" || page.state === "unsaved";
          if (privatePages) {
            var labels = { unsaved: "Unsaved edits", draft: "Saved privately",
              clean: "No private edits", unknown: "Status unconfirmed" };
            status.textContent = labels[page.state];
            status.dataset.editState = page.state;
          } else {
            status.textContent = pending ? "Not live yet" : "Live";
          }
          status.className = pending ? "is-pending" : "";
```

### 2.7 · Explain which filter to change. Use 'shown' so unavailable server data cannot imply the entire site is live.

**Find**

```javascript
      document.getElementById("bldPageSearchEmpty").hidden = matches > 0;
```

**Replace with**

```javascript
      pageEmpty.textContent = onlyPrivate
        ? (query ? "No private pages match this search. Clear the search or turn off the filter."
          : "No pages with private changes are shown. Turn off the filter to see all pages.")
        : "No pages match your search.";
      pageEmpty.hidden = matches > 0;
```

### 2.8 · Refresh on checkbox changes, existing UI status notifications and the existing option observer. Leave select change dispatch and focus restoration in place.

**Find**

```javascript
      on(pageSearch, "input", renderPageNavigator);
```

**Replace with**

```javascript
      on(pageSearch, "input", renderPageNavigator);
      var shell = document.getElementById("builderShell");
      on(privatePages, "change", renderPageNavigator);
      if (privatePages) on(shell, "builder:ui-state", schedulePageNavigator);
      editor.on("destroy", function () {
        if (privatePages) {
          privatePages.removeEventListener("change", renderPageNavigator);
          shell.removeEventListener("builder:ui-state", schedulePageNavigator);
        }
      });
```

### 2.9 · Inside renderGuidedPublishList, insert a scope summary between the heading and the ordered-by-manifest item rows. Keep 'No unpublished items', per-item descriptions, partial failure messaging, confirm labels, checksum guards and manifest order.

**Find**

```javascript
    host.appendChild(heading);
    if (items.length) {
      var list = document.createElement("ul");
```

**Replace with**

```javascript
    host.appendChild(heading);
    if (items.length) {
      var shared = items.filter(function (item) {
        return item.kind === "brand" || item.slug === "header" || item.slug === "footer";
      }).length;
      var pages = items.length - shared;
      var parts = [];
      if (pages) parts.push(pages + (pages === 1 ? " page change" : " page changes"));
      if (shared) parts.push(shared + (shared === 1 ? " shared change" : " shared changes"));
      var reach = document.createElement("p");
      reach.className = "bld-publish-reach";
      reach.textContent = parts.join(" and ") + ".";
      host.appendChild(reach);
      var list = document.createElement("ul");
```

- **Verification** Run `node --check assets/js/builder/editor-app.js` and `npm run lint:builder`. Trace the `(dirty, serverPending)` cases `(true,true) → unsaved`, `(true,false) → unsaved`, `(false,true) → draft`, `(false,false) → clean` when the key exists, and `(false,missing) → unknown`. The page filter only admits the first three rows in this sequence.

## Step 3 · Make task choices and draft states readable at drawer width

**File** `assets/css/admin/builder.css`

**Imports and types** No imports. The builder stylesheet defines `--bld-panel`, `--bld-line`, `--bld-fg`, `--bld-fg-soft`, `--bld-accent`, `--bld-dirty` and `--bld-radius`. Both chrome modes set their own token values. `.bld-guided` is on the shell.

**Current state** Home search uses a one-column grid. Existing row styles use a small dot for every pending state and prevent status text from shrinking.

### 3.1 · Extend the existing search rule. Use the checkbox label as the entire hit target. Allow names and badges to wrap independently inside narrow page rows.

**Find**

```css
.bld-home__search { display: grid; gap: 6px; }
```

**Replace with**

```css
.bld-home__search { display: grid; gap: 6px; }
.bld-guided .bld-home__search {
  padding: clamp(12px, 2vw, 22px);
  border: 1px solid var(--bld-line);
  border-radius: var(--bld-radius);
  background: var(--bld-panel);
}
.bld-guided .bld-home__search-label { color: var(--bld-fg); font-size: 15px; }
.bld-guided .bld-home__match { border-color: var(--bld-accent); }
.bld-guided .bld-task-examples { display: flex; flex-wrap: wrap; gap: 6px; }
.bld-guided .bld-task-examples .tb-btn { min-height: 44px; white-space: normal; }
.bld-guided .bld-private-filter {
  display: flex;
  align-items: center;
  flex-shrink: 0;
  gap: 8px;
  min-height: 44px;
  padding: 0 16px;
  color: var(--bld-fg);
  cursor: pointer;
}
.bld-guided .bld-private-filter input { margin: 0; accent-color: var(--bld-accent); }
.bld-guided .bld-task-examples button:focus-visible,
.bld-guided .bld-private-filter input:focus-visible {
  outline: 2px solid var(--bld-accent);
  outline-offset: 2px;
}
.bld-guided #bldPageList .bld-page-item { min-height: 44px; }
.bld-guided #bldPageList .bld-page-item > span { min-width: 0; overflow-wrap: anywhere; }
.bld-guided .bld-page-item small[data-edit-state] {
  flex: 0 1 auto;
  max-width: 50%;
  white-space: normal;
  text-align: end;
}
.bld-guided .bld-page-item small.is-pending {
  padding: 3px 6px;
  border: 1px solid var(--bld-line);
  border-radius: 8px;
}
.bld-guided .bld-page-item small[data-edit-state="unsaved"] { border-color: var(--bld-dirty); }
.bld-guided .bld-page-item small[data-edit-state="draft"]::before { background: var(--bld-accent); }
.bld-guided #bldGoLiveList .bld-publish-reach { color: var(--bld-fg); font-weight: 600; }
```

- **Verification** Run `rg -n 'bld-task-examples|bld-private-filter|bld-publish-reach' assets/css/admin/builder.css`. After Step 7, inspect the label, focus outline and badges at 640 and 1440 px in dark and light chrome.

## Step 4 · Prove that choosing an example is reversible

**File** `tests/theme_builder/builder-beginner-workspace.spec.js`

**Imports and types** Existing Playwright `test`, `expect`, fixture `page`, `HOME`, `open(page, HOME)` and `mockSaves(page)` in this file. `mockSaves` returns an array of intercepted page saves.

**Current state** The existing Home test already covers typed queries, an unknown phrase and Enter. Add a separate test for pointer and keyboard example selection.

### 4.1 · Insert the example test immediately before the typed-query test.

**Find**

```javascript
  test("Home add button search opens Add instead of Site style", async ({ page }) => {
```

**Replace with**

```javascript
  test("owner workflow examples preview a task before opening it", async ({ page }) => {
    const saves = await mockSaves(page);
    await open(page, HOME);
    const form = page.locator("#bldHomeSearchForm");
    const input = form.locator("#bldHomeSearch");
    const match = form.locator("#bldHomeSearchMatch");
    await form.getByRole("button", { name: "Change my logo", exact: true }).click();
    await expect(input).toHaveValue("change my logo");
    await expect(match).toHaveText("Open site colours, fonts and logo");
    await expect(match).toBeFocused();
    await expect(page.locator("#bldStudioHome")).toBeVisible();

    await form.getByRole("button", { name: "Add a banner", exact: true }).focus();
    await page.keyboard.press("Space");
    await expect(input).toHaveValue("add a banner");
    await expect(match).toHaveText("Browse sections to add");
    await expect(match).toBeFocused();
    expect(saves).toHaveLength(0);
    await page.keyboard.press("Enter");
    await expect(page.locator("#bldContentLibrary")).toBeVisible();
    await expect(page.locator("#bldStudioHome")).toBeHidden();
  });

  test("Home add button search opens Add instead of Site style", async ({ page }) => {
```

- **Verification** Run `node --check tests/theme_builder/builder-beginner-workspace.spec.js`. The browser run in Step 7 must report the new example test as passed.

## Step 5 · Exercise combined page filters and a real local edit

**File** `tests/theme_builder/builder-navigation.spec.js`

**Imports and types** Existing Playwright `test`, `expect`, `page`, `BASE` and `test.beforeEach`. The test fixture already has a signed-in owner and a dashboard with `dashboard.profile-title`. Use the actual field and a mocked status response.

**Current state** The current suite covers name search, shared-page navigation, the empty inspector and responsive panels.

### 5.1 · Insert before the existing navigation test. Override the page-status endpoint before reloading so the two requests from separate navigations cannot compete.

**Find**

```javascript
test("page navigator groups and searches pages, then opens shared audience controls", async ({ page }) => {
```

**Replace with**

```javascript
test("owner workflow filters private pages and leaves the outline on the active page", async ({ page }) => {
  await page.route("**/builder/pages-status**", route => route.fulfill({
    json: { success: true, pages: {
      dashboard: { published: true, draft: true, has_unpublished_changes: false },
      orders: { published: true, draft: true, has_unpublished_changes: true }
    } }
  }));
  await page.goto(BASE);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  await page.locator('[data-rail-tab="pages"]').click();
  const list = page.locator("#bldPageList");
  const filter = page.getByLabel("Private changes only", { exact: true });
  const search = page.locator("#bldPageSearch");
  await expect(list.locator('[data-page="orders"] small')).toHaveText("Saved privately");
  await expect(list.locator('[data-page="dashboard"] small')).toHaveText("No private edits");
  await filter.check();
  await expect(list.locator("[data-page]")).toHaveCount(1);
  await search.fill("dashboard");
  await expect(list.locator("[data-page]")).toHaveCount(0);
  await expect(page.locator("#bldPageSearchEmpty")).toContainText("Clear the search");
  await expect(page.locator("#bldOutlinePage")).toContainText("Dashboard");
  await expect(page.locator("#bldOnlyAdditions")).not.toBeChecked();
  await filter.uncheck();
  await expect(list.locator('[data-page="dashboard"]')).toHaveAttribute("aria-current", "page");
  await search.fill("");
  await page.frameLocator("iframe.gjs-frame").locator('[data-bld-node="dashboard.profile-title"]').click();
  const field = page.locator('#friendlyInspector textarea[data-fi-action="content"]');
  await field.fill((await field.inputValue()) + " local edit");
  await field.blur();
  await expect(list.locator('[data-page="dashboard"] small')).toHaveText("Unsaved edits");
});

test("page navigator groups and searches pages, then opens shared audience controls", async ({ page }) => {
```

- **Verification** Run `node --check tests/theme_builder/builder-navigation.spec.js`. The Step 7 browser run must exercise the page-state labels, the dirty-state transition and the intersection of the search and checkbox.

## Step 6 · Verify shared reach before confirmation

**File** `tests/theme_builder/builder-publish-review.spec.js`

**Imports and types** Existing Playwright `test`, `expect`, `installFixtures(page, options)`, `openBuilder(page)`, and `openReview(page)`. `state.publishes` records intercepted page-publish requests. Each mock page entry has a draft checksum by default.

**Current state** This suite already exercises frozen checksums, retry, partial success, single-item and empty manifests. Add a reach assertion on a mixed manifest without sending a publish.

### 6.1 · Insert before the version-race test.

**Find**

```javascript
  test("editing after review open never publishes an outdated manifest", async ({
```

**Replace with**

```javascript
  test("owner workflow review distinguishes individual and shared changes", async ({ page }) => {
    const state = await installFixtures(page, {
      pages: {
        dashboard: { publishedChecksum: "dashboard-before" },
        footer: { publishedChecksum: "footer-before" }
      }
    });
    await openBuilder(page);
    await openReview(page);
    const list = page.locator("#bldGoLiveList");
    await expect(list.locator(".bld-publish-reach")).toHaveText("1 page change and 1 shared change.");
    await expect(list.locator("li")).toHaveCount(2);
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("Publish 2 items");
    expect(state.publishes).toHaveLength(0);
  });

  test("editing after review open never publishes an outdated manifest", async ({
```

- **Verification** Run `node --check tests/theme_builder/builder-publish-review.spec.js`. On an empty manifest the existing test must still find zero list items and the existing empty heading.

## Step 7 · Build deployment assets and run acceptance

**File** `build_builder_assets.cjs`

**Imports and types** The existing Node CommonJS build script uses `node:fs`, `node:path`, and `terser.minify`. `FILES` contains the canonical JavaScript source paths. `COPY_ASSETS` includes the builder stylesheet.

**Current state** This script already generates minified JavaScript and the public copies for both document roots. Run the script as shipped. A handwritten edit to a generated file would be overwritten on the next build.

**Action** From the repository root run these commands in order. Stop on the first nonzero exit. Use Node 22+, project-installed npm dependencies, and PHP 8.2+.

```powershell
npm.cmd run build:builder
node build_builder_assets.cjs --check
npm.cmd run test:builder:js
npm.cmd run test:builder:php
```

For authenticated browser and database tests use the project's disposable fixture. The runner creates a unique database, installs a fixture user, starts a local server, supplies Playwright storage state and removes the fixture database at the end. Supply the local test database environment variables `DB_HOST`, `DB_USER`, and `DB_PASS` in the parent process. Use a test database account with permission to create disposable databases. The runner also uses the local MySQL command-line client and installed Playwright Chromium.

```powershell
python tests/theme_builder/run_release_fixture.py --grep "owner workflow"
```

Expect three executed browser cases and zero skipped cases in the fixture browser log. To run all existing builder browser regressions as a release gate, use the same command without `--grep`. In particular, keep the save-failure, first-publish, shared-audience, classic workspace and page-switch race cases active. Use the runner's `builder-results.json` to distinguish a passing run from missing credentials or skipped tests.

**Hands-on acceptance on a disposable panel**

| View and input | Action | Expected visible result |
| --- | --- | --- |
| Home, 1440 × 900, keyboard | Tab to “Preview on phone”, press Space, then Enter. | Space fills the search and focuses “Open phone preview”. Enter opens the existing phone preview workflow. |
| Home, 640 × 844, dark and light chrome | Select each example. Tab through the controls. | The buttons wrap, each name is readable, a focus outline is visible, and the page has no horizontal scrollbar. |
| Pages drawer, current dashboard | Apply both filters. Search for a nonexistent page. Clear each filter separately. | The message appears next to the page list. The selected canvas page and outline stay on Dashboard. |
| Dirty page with an older saved draft | Edit a heading. Inspect its row, then save privately and wait for completion. | “Unsaved edits” changes to “Saved privately” if the saved layout differs from published. The page remains discoverable under private changes. |
| Status request fails on initial load | Intercept the first pages-status request with HTTP 500. Open Pages. | Pages with no known state show “Status unconfirmed”. Clear filters to navigate. A locally dirty page still shows “Unsaved edits”. |
| Header plus site style awaiting review | Open Review & publish. Dismiss with Escape before confirming. | The reach line reads “2 shared changes.” Each item still describes its own reach. Dismissing the modal performs zero publishes. |
| Designer-only account | Open Home and Pages, then view the normal publishing controls. | Example buttons only offer logo, banner, or preview tasks. Existing role and busy restrictions control publishing. |
| Classic designer or classic workspace | Open the builder with `?designer=classic` and separately with `?workspace=classic`. | Existing navigator interactions work. The new private filter and example group are absent. |
| Phone, 390 × 844 | Open the builder route. | “Review on this device” is available in the existing small-screen gate. |

- **Verification** Record the asset check, JavaScript and PHP suite exit codes, the executed browser case count and any manual rows actually observed. Mark unexecuted rows as pending. A passing build alone does not exercise focus, page-state transitions or publishing.

## Visual source

The two PNGs above are design concepts produced with the built-in ImageGen tool. They are documentation assets. The final generation prompts were:

1. Design a polished high-fidelity desktop UI concept image cropped to the main Home search area of a dark navy SMM panel theme builder. Straight-on flat screen capture, wide landscape, charcoal background and cool grey cards, warm amber accent, readable Inter typography. Heading 'Website designer', lead 'Pick one task.' Visually dominant label 'Search for what you want to do', filled search field displaying 'change my logo', one warm outlined action 'Open site colours, fonts and logo'. Below it three quiet compact suggestion buttons 'Change my logo', 'Add a banner', 'Preview on phone'. Below a partial existing status row with 'Saved privately' and 'View my website'. Simple real web form, generous spacing, no invented analytics, poster text, branding or decorative art.
2. Design a polished high-fidelity desktop UI concept image of the Pages drawer in a dark navy SMM panel theme builder, flat direct screen capture. Wide landscape with legible left drawer occupying 45 percent; remainder a dimmed dashboard canvas with sample balance and order form. Drawer top 'Choose a page', search field 'Find a page…', checked checkbox 'Private changes only'. A 'Member pages' group with two separate button rows: 'Dashboard' with amber text pill 'Unsaved edits', 'Orders' with cyan pill 'Saved privately'. Below stacked separate area 'On this page · Dashboard' with unchecked checkbox 'My additions only' and 'Welcome banner'. Charcoal navy, rounded borders, readable Inter, restrained warm amber accent, accessible contrast. No browser chrome, decorative graphics or marketing text.

