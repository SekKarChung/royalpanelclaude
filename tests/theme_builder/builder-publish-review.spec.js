import { test, expect } from "@playwright/test";

// Comprehensive audit Step 28: Go-live review and verified publish batch.
// All publish/status/compare routes are mocked so race and failure UX can be
// exercised without touching the server. One real fixture publish path is
// covered by the @integration spec (Step 24) against the fixture database.

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE");

const BASE = "/admin/appearance/themes/Perfect";
const DASHBOARD_URL = BASE + "/builder?page=dashboard&debug=1";

async function openBuilder(page, url) {
  await page.goto(url || DASHBOARD_URL);
  await expect(page.locator("#canvasLoader")).toBeHidden();
  const checklist = page.locator("#bldChecklist");
  const minimized = await checklist.evaluate((el) =>
    el.classList.contains("is-minimized"),
  );
  if (!minimized) {
    await page.locator("#bldChecklistToggle").click();
  }
}

// Per-slug simulated server state. Everything the publish batch verifies
// (status before/after, checksum equality, publish result) is computed from
// this object so a failing verification chain surfaces in the UI.
async function installFixtures(page, options) {
  options = options || {};
  const state = {
    order: [],
    publishes: [],
    saves: 0,
    settingsPublishes: [],
    settings: {
      checksum: options.brandChecksum || null,
      status: options.brandChecksum ? "draft" : null,
    },
    pages: {},
  };
  Object.keys(options.pages || {}).forEach((slug) => {
    state.pages[slug] = Object.assign(
      {
        draftExists: true,
        draftChecksum: "checksum-" + slug + "-1",
        publishedChecksum: options.pages[slug].publishedChecksum || null,
        failPublishCode: null,
      },
      options.pages[slug],
    );
  });

  await page.route("**/builder/pages-status**", async (route) => {
    const pages = {};
    Object.keys(state.pages).forEach((slug) => {
      const entry = state.pages[slug];
      const pending =
        entry.draftExists &&
        entry.draftChecksum !== entry.publishedChecksum;
      pages[slug] = {
        published: Boolean(entry.publishedChecksum),
        draft: entry.draftExists,
        has_draft: entry.draftExists,
        has_published: Boolean(entry.publishedChecksum),
        draft_checksum: entry.draftExists ? entry.draftChecksum : null,
        published_checksum: entry.publishedChecksum,
        has_unpublished_changes: pending,
      };
    });
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, pages }),
    });
  });

  await page.route(/\/builder\/status\?page=/, async (route) => {
    const slug = new URL(route.request().url()).searchParams.get("page");
    const entry = state.pages[slug] || {
      draftExists: false,
      draftChecksum: null,
      publishedChecksum: null,
    };
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        draft: {
          exists: entry.draftExists,
          checksum: entry.draftExists ? entry.draftChecksum : null,
          updated_at: "2026-01-01 00:00:00",
        },
        published: {
          exists: Boolean(entry.publishedChecksum),
          checksum: entry.publishedChecksum,
          version: entry.publishedChecksum ? 1 : null,
          published_at: null,
        },
      }),
    });
  });

  await page.route(/\/builder\/publish\?page=/, async (route) => {
    const slug = new URL(route.request().url()).searchParams.get("page");
    const body = JSON.parse(route.request().postData() || "{}");
    state.publishes.push({ slug, expected: body.expected_checksum });
    const entry = state.pages[slug];
    if (entry && entry.failPublishCode) {
      await route.fulfill({
        status: 409,
        contentType: "application/json",
        body: JSON.stringify({
          success: false,
          code: entry.failPublishCode,
          message: "The saved draft changed before publish.",
        }),
      });
      return;
    }
    if (entry) {
      entry.publishedChecksum = entry.draftChecksum;
    }
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        message: "Published successfully",
        page: slug,
        version: 2,
        checksum: entry ? entry.draftChecksum : body.expected_checksum,
      }),
    });
  });

  await page.route(/\/builder\/compare-pages\?page=/, async (route) => {
    const slug = new URL(route.request().url()).searchParams.get("page");
    const entry = state.pages[slug];
    state.order.push("compare");
    const body = {
      success: true,
      live: {
        has_layout: true,
        html: "<p>live fixture</p>",
        css: "",
        assets: [],
        body_class: "bld-preview-auth",
      },
      draft: {
        has_layout: true,
        html: "<p>draft fixture</p>",
        css: "",
        assets: [],
        body_class: "bld-preview-auth",
      },
    };
    if (entry && entry.draftExists) {
      body.draft_checksum = entry.draftChecksum;
    }
    if (options.brandChecksum) {
      body.brand_draft_checksum = state.settings.checksum;
    }
    body.style_revision = options.comparedStyleRevision;
    body.can_publish = options.canPublish;
    state.comparedChecksum = body.draft_checksum || null;
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify(body),
    });
  });

  await page.route("**/builder/theme-settings-load**", async (route) => {
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        color_vars: {},
        branding: { logo: "", favicon: "" },
        source: "theme-settings",
        style_revision: options.styleRevision,
        checksum: state.settings.checksum,
        status: state.settings.status,
        updated_at: null,
      }),
    });
  });

  await page.route("**/builder/theme-settings-publish**", async (route) => {
    const body = JSON.parse(route.request().postData() || "{}");
    state.settingsPublishes.push(body.expected_checksum);
    if (options.brandFail) {
      await route.fulfill({
        status: 409,
        contentType: "application/json",
        body: JSON.stringify({
          success: false,
          code: "DRAFT_CONFLICT",
          message: "Brand changed.",
        }),
      });
      return;
    }
    state.settings.status = "published";
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({ success: true, checksum: body.expected_checksum }),
    });
  });

  await page.route(/\/builder\/save\?page=/, async (route) => {
    const slug = new URL(route.request().url()).searchParams.get("page");
    state.saves += 1;
    state.order.push("save");
    const entry = state.pages[slug];
    if (entry) {
      entry.draftExists = true;
      entry.draftChecksum = "checksum-" + slug + "-saved";
    }
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        message: "Draft saved",
        page: slug,
        checksum: entry ? entry.draftChecksum : "checksum-saved",
        component_count: 1,
        warnings: [],
      }),
    });
  });

  // The base preview never carries a saved layout in these tests.
  await page.route(/\/builder\/load\?page=/, async (route) => {
    const slug = new URL(route.request().url()).searchParams.get("page");
    const entry = state.pages[slug];
    const status =
      entry && entry.publishedChecksum && !entry.draftExists
        ? "published"
        : null;
    await route.fulfill({
      status: 200,
      contentType: "application/json",
      body: JSON.stringify({
        success: true,
        data: { layout: null, status, checksum: null },
      }),
    });
  });

  return state;
}

async function openReview(page) {
  await page.locator("#tbPublish").click();
  await expect(page.locator("#bldGoLiveModal")).toHaveAttribute(
    "aria-hidden",
    "false",
  );
}

function toastWithText(page, text) {
  return page.locator("#toastWrap").getByText(text, { exact: false });
}

// Records every toast message that appears, so assertions do not depend on
// when the (auto-dismissing) toast is sampled.
async function installToastRecorder(page) {
  await page.evaluate(() => {
    window.__toasts = [];
    const wrap = document.getElementById("toastWrap");
    if (!wrap) return;
    const record = () => {
      wrap.querySelectorAll(".bld-toast span").forEach((el) => {
        const text = el.textContent || "";
        if (text && window.__toasts.indexOf(text) === -1) {
          window.__toasts.push(text);
        }
      });
    };
    new MutationObserver(record).observe(wrap, {
      childList: true,
      subtree: true,
    });
    record();
  });
}

async function recordedToasts(page) {
  return page.evaluate(() => (window.__toasts || []).join(" | "));
}

test.describe.serial("Go-live review and publish batch (audit Step 28)", () => {
  test.use({ viewport: { width: 1440, height: 900 } });

  test("an idle page offers no pending item and sends no publish", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: {
        services: {
          draftExists: true,
          draftChecksum: "same",
          publishedChecksum: "same",
        },
      },
    });
    await openBuilder(page);
    await openReview(page);

    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("No changes to publish");
    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled();
    await expect(page.locator("#bldGoLiveList")).toBeVisible();
    await expect(page.locator("#bldGoLiveList")).toContainText("No unpublished items");
    await expect(page.locator("#bldGoLiveList li")).toHaveCount(0);

    // Even a forced activation must not send a publish request.
    await page.evaluate(() => {
      document.getElementById("bldGoLiveConfirm").click();
    });
    await page.waitForTimeout(800);
    expect(state.publishes).toHaveLength(0);
    expect(state.settingsPublishes).toHaveLength(0);
  });

  test("current edits save before compare and the checksums agree", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: { dashboard: { publishedChecksum: "checksum-dashboard-old" } },
    });
    await openBuilder(page);
    const frame = page.frameLocator("iframe.gjs-frame");

    // A real edit through the inspector makes the page dirty.
    await frame.locator('[data-bld-node="dashboard.profile-title"]').click();
    const field = page.locator(
      "#friendlyInspector textarea[data-fi-action='content']",
    );
    await field.fill((await field.inputValue()) + " ReviewCheck");
    await page.waitForTimeout(400);

    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });

    // The review saved the page first, then compared the saved checksum.
    expect(state.saves).toBeGreaterThanOrEqual(1);
    const saveIndex = state.order.indexOf("save");
    const compareIndex = state.order.indexOf("compare");
    expect(saveIndex).toBeGreaterThanOrEqual(0);
    expect(compareIndex).toBeGreaterThan(saveIndex);
    expect(state.comparedChecksum).toBe("checksum-dashboard-saved");

    // Everything publishes against the reviewed checksum.
    await page.locator("#bldGoLiveConfirm").click();
    await expect.poll(() => state.publishes.length).toBe(1);
    expect(state.publishes[0].slug).toBe("dashboard");
    expect(state.publishes[0].expected).toBe("checksum-dashboard-saved");

    // Verified success clears the pending counter and completes the
    // checklist - durable proof that the batch finished, independent of
    // any transient toast timing.
    await expect(page.locator("#tbPublishCount")).toBeHidden({
      timeout: 15000,
    });
    await expect(page.locator("#chkStep5")).toBeChecked({
      timeout: 15000,
    });
  });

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

  test("selecting a single page leaves other pages and style private", async ({ page }) => {
    const state = await installFixtures(page, {
      pages: { dashboard: { publishedChecksum: "old" }, services: { publishedChecksum: "older" } },
      brandChecksum: "brand-1",
    });
    await openBuilder(page);
    await openReview(page);
    const compare = page.waitForRequest(req => req.url().includes("/compare-pages?") && req.url().includes("style=live"));
    await page.getByRole("button", { name: "This page only" }).click();
    await compare;
    const confirm = page.locator("#bldGoLiveConfirm");
    const dashboard = page.locator('#bldGoLiveList input[value="dashboard"]');
    await expect(page.locator("#bldGoLiveList input:checked")).toHaveCount(1);
    await dashboard.uncheck();
    await expect(confirm).toBeDisabled();
    await dashboard.check();
    await expect(confirm).toHaveText("Publish 1 item");
    await confirm.click();
    await expect.poll(() => state.publishes.map(entry => entry.slug)).toEqual(["dashboard"]);
    await expect(page.locator("body")).not.toHaveClass(/builder-is-busy/);
    expect(state.publishes).toHaveLength(1);
    expect(state.settingsPublishes).toHaveLength(0);
    if (await page.locator("#bldFirstLiveClose").isVisible()) await page.locator("#bldFirstLiveClose").click();
    await openReview(page);
    await expect(page.locator("#bldGoLiveList input:checked")).toHaveCount(2);
  });

  test("editing after review open never publishes an outdated manifest", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: { dashboard: { publishedChecksum: "checksum-dashboard-old" } },
    });
    await openBuilder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });

    // Any edit invalidates the frozen manifest immediately.
    await page.evaluate(() => {
      const wrapper = window._builder.DomComponents.getWrapper();
      const section = wrapper.find('[data-bld-key="account-dashboard"]')[0];
      section.components().add({ tagName: "span", content: "review-edit" });
    });

    await page.evaluate(() => {
      document.getElementById("bldGoLiveConfirm").click();
    });
    await page.waitForTimeout(900);

    // No publish happened; the user is told the saved changes are live.
    expect(state.publishes).toHaveLength(0);
    await expect(
      toastWithText(page, "Your saved changes are already live"),
    ).toBeVisible();
  });

  test("double-clicking confirm publishes exactly one request per item", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: {
        dashboard: { publishedChecksum: "checksum-dashboard-old" },
        services: {
          draftChecksum: "checksum-services-1",
          publishedChecksum: "checksum-services-old",
        },
      },
    });
    await openBuilder(page);
    await installToastRecorder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });

    // Two rapid activations: the batch promise must be reused.
    await page.evaluate(() => {
      const button = document.getElementById("bldGoLiveConfirm");
      button.click();
      button.click();
    });

    // Durable completion proof (toast timing is intentionally not asserted):
    // the pending badge clears only after every item verified, and the
    // checklist completes exactly once.
    await expect(page.locator("#tbPublishCount")).toBeHidden({
      timeout: 20000,
    });
    await expect(page.locator("#chkStep5")).toBeChecked({ timeout: 20000 });
    const bySlug = {};
    state.publishes.forEach((entry) => {
      bySlug[entry.slug] = (bySlug[entry.slug] || 0) + 1;
    });
    expect(bySlug.dashboard).toBe(1);
    expect(bySlug.services).toBe(1);
  });

  test("a vanished draft fails safely and claims no success", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: {
        dashboard: { publishedChecksum: "checksum-dashboard-old" },
        services: {
          draftChecksum: "checksum-services-1",
          publishedChecksum: "checksum-services-old",
        },
      },
    });
    await openBuilder(page);
    await installToastRecorder(page);

    // Freeze the review while the services draft still exists, then make it
    // vanish before Confirm runs.
    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });
    state.pages.services.draftExists = false;
    state.pages.services.draftChecksum = null;

    await page.locator("#bldGoLiveConfirm").click();

    await expect
      .poll(() => recordedToasts(page))
      .toContain("did not go live");
    expect(await recordedToasts(page)).toContain("Services");
    // The missing draft was never published and no success was claimed.
    expect(state.publishes.map((entry) => entry.slug)).toEqual(["dashboard"]);
    expect(await recordedToasts(page)).not.toContain("Everything is live");
  });

  test("a middle failure keeps earlier success and reports the exact summary", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: {
        dashboard: { publishedChecksum: "checksum-dashboard-old" },
        services: {
          draftChecksum: "checksum-services-1",
          publishedChecksum: "checksum-services-old",
          failPublishCode: "DRAFT_CHANGED",
        },
        faq: {
          draftChecksum: "checksum-faq-1",
          publishedChecksum: "checksum-faq-old",
        },
      },
    });
    await openBuilder(page);
    await installToastRecorder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });

    await page.locator("#bldGoLiveConfirm").click();

    await expect
      .poll(() => recordedToasts(page))
      .toContain("These did not go live: Services.");
    expect(await recordedToasts(page)).toContain("Everything else is live.");

    // Every item was attempted exactly once, in manifest order; the later
    // item still published after the middle failure.
    expect(state.publishes.map((entry) => entry.slug)).toEqual([
      "dashboard",
      "services",
      "faq",
    ]);
    // The failed item stays pending: its badge is still counted.
    await expect(page.locator("#tbPublishCount")).toHaveText("1", {
      timeout: 15000,
    });
    // Partial failure must not complete the checklist.
    await expect(page.locator("#chkStep5")).not.toBeChecked();
  });

  test("an unsaved brand candidate publishes with its expected checksum", async ({
    page,
  }) => {
    const state = await installFixtures(page, { brandChecksum: "brand-draft-1" });
    await openBuilder(page);
    await installToastRecorder(page);

    // The existing brand draft surfaces as a pending item.
    await expect(page.locator("#tbPublishCount")).toHaveText("1", {
      timeout: 15000,
    });

    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });
    await expect(page.locator("#bldGoLiveList")).toContainText("Site style");
    await expect(page.locator("#bldGoLiveList")).toContainText("Across your website");
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("Publish 1 item");

    await page.locator("#bldGoLiveConfirm").click();
    await expect.poll(() => state.settingsPublishes.length).toBe(1);
    expect(state.settingsPublishes[0]).toBe("brand-draft-1");
    expect(state.publishes).toHaveLength(0);
    await expect
      .poll(() => recordedToasts(page))
      .toContain("Brand colours");
    await expect(page.locator("#tbPublishCount")).toBeHidden({
      timeout: 15000,
    });
  });

  test("a logo-only change invalidates review even when the palette is unchanged", async ({ page }) => {
    const state = await installFixtures(page, {
      brandChecksum: "same-colours", styleRevision: "reviewed", comparedStyleRevision: "changed",
    });
    await openBuilder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveCompareRetry")).toBeVisible();
    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled();
    expect(state.settingsPublishes).toHaveLength(0);
  });

  test("a designer can compare a draft without being offered a publish action", async ({ page }) => {
    await installFixtures(page, { brandChecksum: "brand-draft", canPublish: false });
    await openBuilder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveCompareHint")).toContainText("Ask the site owner");
    await expect(page.locator("#bldGoLiveDraftLabel")).toContainText("Signed-in");
    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled();
  });

  test("a failed brand publish reports honestly and keeps the badge", async ({
    page,
  }) => {
    await installFixtures(page, {
      brandChecksum: "brand-draft-2",
      brandFail: true,
    });
    await openBuilder(page);
    await installToastRecorder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });

    await page.locator("#bldGoLiveConfirm").click();
    await expect
      .poll(() => recordedToasts(page))
      .toContain("did not go live");
    await expect(page.locator("#tbPublishCount")).toHaveText("1");
    await expect(page.locator("#chkStep5")).not.toBeChecked();
  });

  test("a failed compare disables confirm and offers retry", async ({
    page,
  }) => {
    await installFixtures(page, {
      pages: { dashboard: { publishedChecksum: "checksum-dashboard-old" } },
    });
    await page.route(/\/builder\/compare-pages\?page=/, (route) =>
      route.fulfill({
        status: 500,
        contentType: "application/json",
        body: JSON.stringify({ success: false, message: "fixture failure" }),
      }),
    );
    await openBuilder(page);
    await openReview(page);

    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled({
      timeout: 15000,
    });
    await expect(page.locator("#bldGoLiveCompareHint")).toContainText(
      "could not be loaded",
    );
    const retry = page.getByRole("button", { name: "Refresh review" });
    await expect(retry).toBeVisible();
    // Let the fixture serve a valid comparison on the next request.
    await page.route(/\/builder\/compare-pages\?page=/, route => route.fulfill({
      json: { success: true, live: { html: "Live" }, draft: { html: "Draft" },
        draft_checksum: "checksum-dashboard-1" },
    }));
    await retry.click();
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled();
  });

  test("a changed comparison stays blocked until refreshed", async ({ page }) => {
    const state = await installFixtures(page, { pages: { dashboard: { publishedChecksum: "previous" } } });
    await openBuilder(page);
    await page.route(/\/builder\/compare-pages\?page=/, route => route.fulfill({
      json: { success: true, live: {}, draft: {}, draft_checksum: "concurrent-edit" },
    }));
    await openReview(page);
    await expect(page.locator("#bldGoLiveCompareRetry")).toBeVisible();
    await expect(page.locator("#bldGoLiveConfirm")).toBeDisabled();
    expect(state.publishes).toHaveLength(0);
  });

  test("a changed draft on another reviewed page is never submitted", async ({ page }) => {
    const state = await installFixtures(page, { pages: {
      dashboard: { publishedChecksum: "previous" }, services: { publishedChecksum: "previous" },
    } });
    await openBuilder(page);
    await openReview(page);
    const confirm = page.locator("#bldGoLiveConfirm");
    await expect(confirm).toBeEnabled();
    state.pages.services.draftChecksum = "concurrent-services-edit";
    await confirm.click();
    await expect(page.locator("#toastWrap")).toContainText("did not go live");
    expect(state.publishes.map(entry => entry.slug)).toEqual(["dashboard"]);
  });

  test("mutation controls stay locked for the whole batch", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: {
        dashboard: { publishedChecksum: "checksum-dashboard-old" },
        services: {
          draftChecksum: "checksum-services-1",
          publishedChecksum: "checksum-services-old",
        },
      },
    });

    // Slow every publish so the busy window is observable.
    await page.route(/\/builder\/publish\?page=/, async (route) => {
      const slug = new URL(route.request().url()).searchParams.get("page");
      const body = JSON.parse(route.request().postData() || "{}");
      state.publishes.push({ slug, expected: body.expected_checksum });
      const entry = state.pages[slug];
      entry.publishedChecksum = entry.draftChecksum;
      await new Promise((resolve) => setTimeout(resolve, 900));
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify({
          success: true,
          page: slug,
          version: 2,
          checksum: entry.draftChecksum,
        }),
      });
    });

    await openBuilder(page);
    await installToastRecorder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });

    await page.locator("#bldGoLiveConfirm").click();

    // While the batch runs, the page selector, Save and Go live stay locked
    // (including between jobs and during the final status refresh).
    await expect(page.locator("#tbSave")).toBeDisabled({ timeout: 8000 });
    await expect(page.locator("#tbPublish")).toBeDisabled();
    await expect(page.locator("#tbPageSelect")).toBeDisabled();

    await expect
      .poll(() => recordedToasts(page))
      .toContain("Everything is live");
    await expect(page.locator("#tbSave")).toBeEnabled({ timeout: 15000 });
    await expect(page.locator("#tbPublish")).toBeEnabled();
    await expect(page.locator("#tbPageSelect")).toBeEnabled();
  });

  test("first ever publish guides the steps and celebrates afterwards", async ({
    page,
  }) => {
    const state = await installFixtures(page, {
      pages: { dashboard: { publishedChecksum: "checksum-dashboard-old" } },
    });
    await openBuilder(page);
    // Forget the stored flag so this run is the administrator's first
    // publish; the storage state normally pre-sets it.
    await page.evaluate(() => {
      try {
        window.localStorage.removeItem("royalpanel.builder.firstpublish.done");
      } catch (error) {}
    });

    await openReview(page);
    await expect(page.locator("#bldGoLiveConfirm")).toBeEnabled({
      timeout: 15000,
    });
    // Guided mode uses the frozen item list and comparison as its guide.
    await expect(page.locator("#bldGoLiveFirst")).toBeHidden();
    await expect(page.locator("#bldGoLiveTitle")).toHaveText("Review your changes");
    await expect(page.locator("#bldGoLiveList")).toContainText("Items included in this publish");
    await expect(page.locator("#bldGoLiveConfirm")).toHaveText("Publish 1 item");

    await page.locator("#bldGoLiveConfirm").click();
    await expect.poll(() => state.publishes.length).toBe(1);

    // The celebration offers the site link actions once the batch verifies.
    await expect(page.locator("#bldFirstLiveModal")).toHaveAttribute(
      "aria-hidden",
      "false",
      { timeout: 15000 },
    );
    await expect(page.locator("#bldFirstLiveView")).toBeVisible();
    await expect(page.locator("#bldFirstLiveCopy")).toBeVisible();
    await page.locator("#bldFirstLiveClose").click();
    await expect(page.locator("#bldFirstLiveModal")).toHaveAttribute(
      "aria-hidden",
      "true",
    );

    // The guide never returns for later publishes.
    await openReview(page);
    await expect(page.locator("#bldGoLiveFirst")).toBeHidden();
  });
  test("review labels shared and site-wide scope from frozen pending items", async ({ page }) => {
    await installFixtures(page, {
      pages: {
        header: { publishedChecksum: "header-old" },
        dashboard: { publishedChecksum: "dashboard-old" }
      }
    });
    await openBuilder(page);
    await openReview(page);
    await expect(page.locator("#bldGoLiveList")).toContainText("Shared header");
    await expect(page.locator("#bldGoLiveList")).toContainText("Page layout:");
    await expect(page.locator("#bldGoLiveList input[type='checkbox']:checked")).toHaveCount(2);
    await expect(page.locator("#bldGoLiveList")).toContainText("Items publish one at a time");
    await page.locator("#bldGoLiveCancel").click();
  });
});
