import { test, expect, request as playwrightRequest } from "@playwright/test";
import { execFileSync } from "node:child_process";

// Comprehensive audit Step 24: real HTTP behavior against the dedicated
// fixture application/database. Every test is tagged @integration and only
// runs when THEME_BUILDER_MUTATION_TESTS=1 with the fixture helper verifying
// the dedicated *_builder_test database. Never points at the user's app DB.
//
// Fixture state comes from tests/theme_builder/fixture_database.php --seed:
//   theme "FixtureTest", custom pages alpha/beta, mock SMM rows, and layout
//   rows whose markers prove which draft/live document was served.
//
// The suites are executed from the repository root (npm scripts and the
// release runner both use it), so relative fixture paths are resolved there.
const repoRoot = process.cwd();

const storageState = process.env.THEME_BUILDER_STORAGE_STATE || "";
const mutation = process.env.THEME_BUILDER_MUTATION_TESTS === "1";
const releaseRequired = process.env.THEME_BUILDER_RELEASE_REQUIRED === "1";

if (!mutation && releaseRequired) {
  throw new Error(
    "THEME_BUILDER_MUTATION_TESTS=1 is required for release-mode integration runs.",
  );
}
test.skip(!storageState, "Set THEME_BUILDER_STORAGE_STATE to the fixture app");
test.skip(!mutation, "Set THEME_BUILDER_MUTATION_TESTS=1 with the fixture app");

const THEME = "FixtureTest";
const BASE = "/admin/appearance/themes/" + THEME;
const NO_CHECKSUM = "0".repeat(64);

function fixtureCli(args) {
  return execFileSync(
    "php",
    ["tests/theme_builder/fixture_database.php", ...args],
    { cwd: repoRoot, encoding: "utf8" },
  );
}

async function api() {
  return playwrightRequest.newContext({
    baseURL:
      process.env.THEME_BUILDER_BASE_URL || "http://127.0.0.1:8080",
    storageState,
  });
}

async function csrfToken(ctx) {
  const response = await ctx.get(BASE + "/builder/csrf");
  expect(response.status()).toBe(200);
  const body = await response.json();
  expect(body.success).toBe(true);
  return body.token;
}

async function pageStatus(ctx, slug) {
  const response = await ctx.get(BASE + "/builder/status?page=" + slug);
  expect(response.status()).toBe(200);
  return response.json();
}

async function pagesStatus(ctx) {
  const response = await ctx.get(BASE + "/builder/pages-status");
  expect(response.status()).toBe(200);
  return response.json();
}

test.beforeAll(() => {
  const output = fixtureCli(["--verify"]);
  expect(output).toContain("--verify: ok");
});

test.describe.serial("Fixture endpoint integration (audit Step 24)", () => {
  test("@integration preview resolves every registry page and the alias", async () => {
    const ctx = await api();
    try {
      const status = await pagesStatus(ctx);
      const slugs = Object.keys(status.pages || {});
      expect(slugs.length).toBeGreaterThanOrEqual(28);

      // The alias is absent from the registry but still resolves.
      expect(slugs).not.toContain("account");

      for (const slug of slugs) {
        const response = await ctx.get(BASE + "/builder/preview?page=" + slug);
        expect(response.status(), "preview " + slug).toBe(200);
        const body = await response.json();
        expect(body.success, "preview " + slug).toBe(true);
        expect(
          String(body.html || "").trim().length,
          "fragment " + slug,
        ).toBeGreaterThan(0);
        expect(body.html, "registered wrapper " + slug).toContain(
          "data-bld-key=",
        );
      }

      const alias = await ctx.get(BASE + "/builder/preview?page=account");
      expect(alias.status()).toBe(200);
      const aliasBody = await alias.json();
      expect(aliasBody.html).toContain('data-bld-key="account-dashboard"');
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration header/footer render for both audiences with custom pages", async () => {
    const ctx = await api();
    try {
      for (const audience of ["auth", "guest"]) {
        const header = await ctx.get(
          BASE + "/builder/preview?page=header&audience=" + audience,
        );
        expect(header.status()).toBe(200);
        const headerBody = await header.json();
        expect(headerBody.success).toBe(true);
        expect(headerBody.previewMode).toBe(audience);
        expect(headerBody.html).toContain('data-bld-key="header-main"');
        expect(headerBody.html).toContain(
          audience === "guest" ? 'data-bld-node="header.login-button"' : 'data-bld-node="header.auth-nav-links"',
        );

        const footer = await ctx.get(
          BASE + "/builder/preview?page=footer&audience=" + audience,
        );
        expect(footer.status()).toBe(200);
        const footerBody = await footer.json();
        expect(footerBody.success).toBe(true);
        expect(footerBody.previewMode).toBe(audience);
        expect(footerBody.html).toContain('data-bld-key="footer-main"');
        const expectedNode = audience === "guest" ? "footer.description" : "footer.mobile-nav";
        const absentNode = audience === "guest" ? "footer.mobile-nav" : "footer.description";
        expect(footerBody.html).toContain('data-bld-node="' + expectedNode + '"');
        expect(footerBody.html).not.toContain('data-bld-node="' + absentNode + '"');
      }

      const alpha = await ctx.get(BASE + "/builder/preview?page=alpha");
      expect(alpha.status()).toBe(200);
      expect((await alpha.json()).html).toContain("Fixture Alpha");

      const beta = await ctx.get(BASE + "/builder/preview?page=beta");
      expect(beta.status()).toBe(200);
      expect((await beta.json()).html).toContain("Fixture Beta");
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration identical draft/live checksums report no pending work", async () => {
    const ctx = await api();
    try {
      const status = await pagesStatus(ctx);
      const blogpost = status.pages.blogpost;
      expect(blogpost.has_unpublished_changes).toBe(false);
      expect(blogpost.draft_checksum).toBe(blogpost.published_checksum);
      expect(blogpost.draft_checksum).toBeTruthy();

      const pageState = await pageStatus(ctx, "blogpost");
      expect(pageState.draft.exists).toBe(true);
      expect(pageState.published.exists).toBe(true);
      expect(pageState.draft.checksum).toBe(pageState.published.checksum);
      expect(pageState.draft.checksum).toBe(blogpost.draft_checksum);

      const load = await ctx.get(BASE + "/builder/load?page=blogpost");
      expect(load.status()).toBe(200);
      const loadBody = await load.json();
      expect(loadBody.success).toBe(true);
      expect(loadBody.data.checksum).toBe(pageState.draft.checksum);
      expect(loadBody.data.layout).toBeTruthy();

      const settings = await ctx.get(BASE + "/builder/theme-settings-load");
      expect(settings.status()).toBe(200);
      const settingsBody = await settings.json();
      expect(settingsBody.success).toBe(true);
      expect(settingsBody.color_vars["--smm-primary"]).toBeTruthy();
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration differing draft/live report pending with exact checksums", async () => {
    const ctx = await api();
    try {
      const status = await pagesStatus(ctx);
      const services = status.pages.services;
      expect(services.has_unpublished_changes).toBe(true);
      expect(services.draft_checksum).not.toBe(services.published_checksum);

      const pageState = await pageStatus(ctx, "services");
      expect(pageState.draft.exists).toBe(true);
      expect(pageState.published.exists).toBe(true);
      expect(pageState.draft.checksum).toBe(services.draft_checksum);
      expect(pageState.published.checksum).toBe(services.published_checksum);
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration stale page and brand saves are rejected without writes", async () => {
    const ctx = await api();
    try {
      const token = await csrfToken(ctx);
      const before = await pageStatus(ctx, "blogpost");
      const load = await ctx.get(BASE + "/builder/load?page=blogpost");
      const layout = (await load.json()).data.layout;

      const staleSave = await ctx.post(BASE + "/builder/save?page=blogpost", {
        headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
        data: Object.assign({}, layout, { expected_checksum: NO_CHECKSUM }),
      });
      expect(staleSave.status()).toBe(409);
      const staleBody = await staleSave.json();
      expect(staleBody.code).toBe("DRAFT_CHANGED");
      expect(staleBody.current_checksum).toBe(before.draft.checksum);

      const missingChecksum = await ctx.post(
        BASE + "/builder/save?page=blogpost",
        {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: Object.assign({}, layout),
        },
      );
      expect(missingChecksum.status()).toBe(409);
      expect((await missingChecksum.json()).code).toBe(
        "DRAFT_CHECKSUM_REQUIRED",
      );

      const settingsBefore = await ctx.get(
        BASE + "/builder/theme-settings-load",
      );
      const settingsChecksum = (await settingsBefore.json()).checksum;

      const staleBrand = await ctx.post(
        BASE + "/builder/theme-settings-save",
        {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: {
            color_vars: { "--smm-primary": "#123456" },
            expected_checksum: NO_CHECKSUM,
          },
        },
      );
      expect(staleBrand.status()).toBe(409);
      expect((await staleBrand.json()).code).toBe("DRAFT_CONFLICT");

      const missingBrandChecksum = await ctx.post(
        BASE + "/builder/theme-settings-save",
        {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: { color_vars: { "--smm-primary": "#123456" } },
        },
      );
      expect(missingBrandChecksum.status()).toBe(400);
      expect((await missingBrandChecksum.json()).code).toBe(
        "EXPECTED_CHECKSUM_REQUIRED",
      );

      // Rows are unchanged after all stale attempts.
      const after = await pageStatus(ctx, "blogpost");
      expect(after.draft.checksum).toBe(before.draft.checksum);
      const settingsAfter = await ctx.get(
        BASE + "/builder/theme-settings-load",
      );
      expect((await settingsAfter.json()).checksum).toBe(settingsChecksum);
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration every mutation endpoint rejects GET with no side effects", async () => {
    const ctx = await api();
    try {
      const before = await pageStatus(ctx, "blogpost");
      const urls = [
        "/builder/save?page=blogpost",
        "/builder/publish?page=blogpost",
        "/builder/revert?page=blogpost",
        "/builder/restore-version?page=blogpost&version=1",
        "/builder/theme-settings-save",
        "/builder/theme-settings-publish",
        "/builder/theme-settings-revert",
        "/builder/preview-link?page=blogpost",
        "/builder/upload-image?page=blogpost",
      ];
      for (const url of urls) {
        const response = await ctx.get(BASE + url);
        expect(response.status(), url).toBe(405);
        const body = await response.json();
        expect(body.success, url).not.toBe(true);
        expect(body.code, url).toBe("METHOD_NOT_ALLOWED");
      }

      const after = await pageStatus(ctx, "blogpost");
      expect(after.draft.exists).toBe(before.draft.exists);
      expect(after.draft.checksum).toBe(before.draft.checksum);
      expect(after.published.checksum).toBe(before.published.checksum);
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration publishing a fixture draft persists checksum and history", async () => {
    const ctx = await api();
    try {
      const token = await csrfToken(ctx);
      let before = await pageStatus(ctx, "faq");
      expect(before.draft.exists).toBe(true);

      // Publish a new draft even if this suite ran earlier against the fixture.
      const loaded = await ctx.get(BASE + "/builder/load?page=faq");
      const layout = (await loaded.json()).data.layout;
      layout.sections["page-main"].after[0].content += " publish " + Date.now();
      const saved = await ctx.post(BASE + "/builder/save?page=faq", {
        headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
        data: Object.assign({}, layout, { expected_checksum: before.draft.checksum }),
      });
      expect(saved.status()).toBe(200);
      before = await pageStatus(ctx, "faq");

      const historyBefore = await ctx.get(
        BASE + "/builder/history?page=faq",
      );
      const historyCountBefore = (await historyBefore.json()).items.length;

      const publish = await ctx.post(BASE + "/builder/publish?page=faq", {
        headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
        data: { expected_checksum: before.draft.checksum },
      });
      expect(publish.status()).toBe(200);
      const publishBody = await publish.json();
      expect(publishBody.success).toBe(true);
      expect(publishBody.checksum).toBe(before.draft.checksum);

      // Real status endpoint confirms the persisted published row.
      const after = await pageStatus(ctx, "faq");
      expect(after.published.exists).toBe(true);
      expect(after.published.checksum).toBe(before.draft.checksum);
      expect(after.published.version).toBeGreaterThanOrEqual(1);

      const historyAfter = await ctx.get(BASE + "/builder/history?page=faq");
      const historyItems = (await historyAfter.json()).items;
      expect(historyItems.length).toBe(historyCountBefore + 1);
      expect(historyItems[0].checksum).toBe(before.draft.checksum);
      expect(historyItems[0].version).toBe(after.published.version);

      // A stale publish attempt is rejected. A leftover published row from
      // an earlier run can carry the same deterministic checksum as the
      // freshly seeded draft, in which case "stale" would equal the current
      // draft and publish successfully - fall back to an impossible
      // checksum so the rejection check stays truthful on every run.
      const staleChecksum =
        before.published.checksum &&
        before.published.checksum !== before.draft.checksum
          ? before.published.checksum
          : NO_CHECKSUM;
      const stalePublish = await ctx.post(
        BASE + "/builder/publish?page=faq",
        {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: { expected_checksum: staleChecksum },
        },
      );
      expect([404, 409]).toContain(stalePublish.status());
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration publish errors keep their HTTP status and code contract", async () => {
    const ctx = await api();
    try {
      const status = await pageStatus(ctx, "faq");
      const checksum = status.draft.checksum;

      // Missing CSRF must be a 403 JSON error, not a 200 without a code.
      const noCsrf = await ctx.post(BASE + "/builder/publish?page=faq", {
        headers: { "Content-Type": "application/json" },
        data: { expected_checksum: checksum },
      });
      expect(noCsrf.status()).toBe(403);
      expect((await noCsrf.json()).code).toBe("CSRF_INVALID");

      const token = await csrfToken(ctx);

      // Malformed checksum must be a 400, never a 500.
      const badChecksum = await ctx.post(
        BASE + "/builder/publish?page=faq",
        {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: { expected_checksum: "not-a-checksum" },
        },
      );
      expect(badChecksum.status()).toBe(400);
      expect((await badChecksum.json()).code).toBe("INVALID_CHECKSUM");

      // Non-string checksum (JSON array) must be a 400, not an uncaught
      // TypeError rendered as an empty 500 body.
      const arrayChecksum = await ctx.post(
        BASE + "/builder/publish?page=faq",
        {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: { expected_checksum: ["x"] },
        },
      );
      expect(arrayChecksum.status()).toBe(400);
      expect((await arrayChecksum.json()).code).toBe("INVALID_CHECKSUM");

      // Publishing the unchanged draft twice must not create history rows.
      const first = await ctx.post(BASE + "/builder/publish?page=faq", {
        headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
        data: { expected_checksum: checksum },
      });
      expect(first.status()).toBe(200);
      const historyAfterFirst = await ctx.get(BASE + "/builder/history?page=faq");
      const countAfterFirst = (await historyAfterFirst.json()).items.length;

      const second = await ctx.post(BASE + "/builder/publish?page=faq", {
        headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
        data: { expected_checksum: checksum },
      });
      expect(second.status()).toBe(200);
      const secondBody = await second.json();
      expect(secondBody.success).toBe(true);
      expect(secondBody.unchanged).toBe(true);

      const historyAfterSecond = await ctx.get(
        BASE + "/builder/history?page=faq",
      );
      expect((await historyAfterSecond.json()).items.length).toBe(
        countAfterFirst,
      );
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration concurrent brand saves: one wins, one conflicts", async () => {
    const first = await api();
    const second = await api();
    try {
      const firstToken = await csrfToken(first);
      const secondToken = await csrfToken(second);
      const settings = await first.get(BASE + "/builder/theme-settings-load");
      const expected = (await settings.json()).checksum;
      expect(expected).toBeTruthy();

      const submit = (ctx, token, color) =>
        ctx.post(BASE + "/builder/theme-settings-save", {
          headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
          data: {
            color_vars: { "--smm-primary": color },
            expected_checksum: expected,
          },
        });
      const [one, two] = await Promise.all([
        submit(first, firstToken, "#aa1122"),
        submit(second, secondToken, "#22aa11"),
      ]);
      const statuses = [one.status(), two.status()].sort();
      expect(statuses).toEqual([200, 409]);

      const winnerBody = (await (one.status() === 200
        ? one
        : two
      ).json());
      expect(winnerBody.success).toBe(true);
      expect(winnerBody.checksum).not.toBe(expected);
    } finally {
      await first.dispose();
      await second.dispose();
    }
  });

  test("@integration a broken fixture draft fails publish without touching history", async () => {
    const ctx = await api();
    try {
      // The fixture CLI corrupts the FixtureTest/beta draft JSON; publish
      // must fail through render/validation and leave history unchanged.
      const incident = fixtureCli(["--corrupt-draft", "beta"]);
      const checksumMatch = incident.match(/checksum=([a-f0-9]{64})/);
      expect(checksumMatch, incident).not.toBeNull();
      const brokenChecksum = checksumMatch[1];

      const token = await csrfToken(ctx);
      const publishedBefore = await pageStatus(ctx, "beta");
      const historyBefore = await ctx.get(BASE + "/builder/history?page=beta");
      const historyCountBefore = (await historyBefore.json()).items.length;

      const publish = await ctx.post(BASE + "/builder/publish?page=beta", {
        headers: { "X-CSRF-Token": token, "Content-Type": "application/json" },
        data: { expected_checksum: brokenChecksum },
      });
      expect(publish.status()).toBe(422);
      const publishBody = await publish.json();
      expect(publishBody.success).toBe(false);
      expect(["LAYOUT_INVALID", "RENDER_FAILED"]).toContain(publishBody.code);

      const publishedAfter = await pageStatus(ctx, "beta");
      expect(publishedAfter.published.checksum).toBe(
        publishedBefore.published.checksum,
      );
      const historyAfter = await ctx.get(BASE + "/builder/history?page=beta");
      expect((await historyAfter.json()).items.length).toBe(historyCountBefore);
    } finally {
      await ctx.dispose();
    }
  });

  test("@integration restore an earlier logo and favicon without changing live branding", async () => {
    fixtureCli(["--seed"]);
    const ctx = await api();
    try {
      const headers = { "X-CSRF-Token": await csrfToken(ctx) };
      const load = async () => (await ctx.get(BASE + "/builder/theme-settings-load")).json();
      const save = async (action, draft, extra = {}) => {
        const result = await ctx.post(BASE + "/builder/theme-settings-" + action, {
          headers, data: {
            expected_checksum: draft.checksum, expected_style_revision: draft.style_revision, ...extra,
          },
        });
        expect(result.status()).toBe(200);
        return result.json();
      };
      const before = await load();
      const initial = await save("publish", before);
      const image = {
        name: "small.png", mimeType: "image/png",
        buffer: Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==", "base64"),
      };
      const upload = await ctx.post(BASE + "/builder/save-branding", {
        headers, multipart: { mode: "draft", logo: image, favicon: image, expected_style_revision: initial.style_revision },
      });
      expect(upload.status()).toBe(200);
      const changed = await load();
      await save("publish", changed);
      const published = await load();
      expect(published.branding).toEqual(changed.branding_draft);
      await save("save", published, { restore_style_version: initial.version });
      const restored = await load();
      expect(restored.branding_draft).toEqual(before.branding);
      expect(restored.branding).toEqual(published.branding);
      expect(restored.has_unpublished_changes).toBe(true);
      const stale = await ctx.post(BASE + "/builder/theme-settings-save", {
        headers, data: { restore_style_version: initial.version, expected_checksum: published.checksum,
          expected_style_revision: published.style_revision },
      });
      expect(stale.status()).toBe(409);
      await save("publish", restored);
      expect((await load()).branding).toEqual(before.branding);
    } finally {
      await ctx.dispose();
      fixtureCli(["--seed"]);
    }
  });

  test("@integration a first site style draft can be discarded and saved again", async () => {
    fixtureCli(["--seed"]);
    const ctx = await api();
    try {
      const token = await csrfToken(ctx);
      const headers = { "X-CSRF-Token": token };
      const image = {
          name: "logo.png", mimeType: "image/png",
          buffer: Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==", "base64"),
      };
      const upload = await ctx.post(BASE + "/builder/save-branding", {
        headers, multipart: { mode: "draft", logo: image },
      });
      expect(upload.status()).toBe(200);
      const first = await upload.json();
      const logo = first.branding_draft.logo;
      expect(logo).toMatch(/^uploads\/builder\/logo-/);
      for (const audience of ["guest", "auth"]) {
        const comparison = await ctx.get(BASE + "/builder/compare-pages?page=header&audience=" + audience, { headers });
        expect(comparison.status()).toBe(200);
        const panes = await comparison.json();
        expect(panes.draft.html).toContain(logo);
        expect(panes.live.html).not.toContain(logo);
        const withoutStyle = await ctx.get(BASE + "/builder/compare-pages?page=header&style=live&audience=" + audience, { headers });
        expect(withoutStyle.status()).toBe(200);
        expect((await withoutStyle.json()).draft.html).not.toContain(logo);
      }
      const phone = await ctx.post(BASE + "/builder/preview-link?page=header", {
        headers, data: { page: "header", audience: "guest" },
      });
      expect(phone.status()).toBe(200);
      const snapshot = await ctx.get((await phone.json()).url);
      expect(await snapshot.text()).toContain(logo);
      // A second editor updates only the favicon. Colours still have the same
      // checksum, but the reviewed site style must no longer be publishable.
      const update = await ctx.post(BASE + "/builder/save-branding", {
        headers, multipart: { mode: "draft", favicon: image, expected_style_revision: first.style_revision },
      });
      expect(update.status()).toBe(200);
      const second = await update.json();
      expect(second.draft_checksum).toBe(first.draft_checksum);
      expect(second.style_revision).toMatch(/^[a-f0-9]{64}$/);
      expect(second.style_revision).not.toBe(first.style_revision);
      const stale = { expected_checksum: first.draft_checksum, expected_style_revision: first.style_revision };
      for (const action of ["publish", "revert", "save"]) {
        const conflict = await ctx.post(BASE + "/builder/theme-settings-" + action, {
          headers, data: { ...stale, color_vars: { "--smm-primary": "#654321" } },
        });
        expect(conflict.status(), action).toBe(409);
      }
      const staleImage = await ctx.post(BASE + "/builder/save-branding", {
        headers, multipart: { mode: "draft", logo: image, expected_style_revision: first.style_revision },
      });
      expect(staleImage.status()).toBe(409);
      const latest = await ctx.get(BASE + "/builder/theme-settings-load");
      expect((await latest.json()).style_revision).toBe(second.style_revision);
      const reverted = await ctx.post(BASE + "/builder/theme-settings-revert", {
        headers, data: { expected_checksum: second.draft_checksum, expected_style_revision: second.style_revision },
      });
      expect(reverted.status()).toBe(200);
      expect((await reverted.json()).data.branding).toHaveProperty("logo");
      const settings = await ctx.get(BASE + "/builder/theme-settings-load");
      expect((await settings.json()).status).toBeNull();
      const saved = await ctx.post(BASE + "/builder/theme-settings-save", {
        headers, data: { expected_checksum: null, color_vars: { "--smm-primary": "#123456" } },
      });
      expect(saved.status()).toBe(200);
      expect((await saved.json()).has_unpublished_changes).toBe(true);
    } finally {
      await ctx.dispose();
      fixtureCli(["--seed"]);
    }
  });
});


