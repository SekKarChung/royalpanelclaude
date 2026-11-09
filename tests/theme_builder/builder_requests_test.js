// Comprehensive audit Step 26: behavioral execution of the real
// requestBuilderJson function extracted from the canonical editor source.
// The test parses editor-app.js with espree, slices the actual function
// declarations and evaluates them in a VM sandbox with mocked transport.
// It never asserts on source text.

import { readFileSync } from "node:fs";
import { runInNewContext } from "node:vm";
import { strict as assert } from "node:assert";
import * as espreeNamespace from "espree";

const espree = espreeNamespace.parse ? espreeNamespace : espreeNamespace.default;

const source = readFileSync("assets/js/builder/editor-app.js", "utf8");
const ast = espree.parse(source, {
  ecmaVersion: "latest",
  range: true,
  sourceType: "script",
});

function collectFunctionDeclarations(node, found) {
  if (!node || typeof node !== "object") return found;
  if (node.type === "FunctionDeclaration" && node.id && node.id.name) {
    if (!found[node.id.name]) {
      found[node.id.name] = source.slice(node.range[0], node.range[1]);
    }
  }
  for (const key of Object.keys(node)) {
    if (key === "parent") continue;
    const child = node[key];
    if (Array.isArray(child)) {
      child.forEach((entry) => collectFunctionDeclarations(entry, found));
    } else if (child && typeof child === "object" && child.type) {
      collectFunctionDeclarations(child, found);
    }
  }
  return found;
}

const functions = collectFunctionDeclarations(ast, {});
assert.ok(
  functions.requestBuilderJson,
  "requestBuilderJson must exist in the canonical editor source",
);
const functionsSource =
  (functions.cloneOptionsBody || "") + "\n" + functions.requestBuilderJson;

const SITE = "http://builder.test/admin/appearance/themes/Perfect/builder";

function jsonResponse(status, payload, options = {}) {
  return {
    status,
    ok: status >= 200 && status < 300,
    redirected: options.redirected === true,
    headers: {
      get(name) {
        if (String(name).toLowerCase() === "content-type") {
          return options.contentType || "application/json; charset=utf-8";
        }
        return null;
      },
    },
    json: async () => payload,
  };
}

function createHarness({ fetchImpl, refreshImpl }) {
  const sandbox = {
    fetch: (...args) => fetchImpl(...args),
    refreshCsrfToken: (...args) => refreshImpl(...args),
    CSRF: "csrf-old",
    csrfRefreshPromise: null,
    Headers,
    FormData,
    URL,
    File: globalThis.File,
    Promise,
    JSON,
    Object,
    String,
    Number,
    Boolean,
    Error,
    console,
    window: { location: { href: SITE } },
  };
  sandbox.globalThis = sandbox;
  runInNewContext(functionsSource, sandbox);
  return sandbox;
}

const csrfBody = { success: false, code: "CSRF_INVALID", message: "Invalid CSRF token." };

// ── 1. Bounded retry: two original requests, one refresh, token replaced ──
{
  const requests = [];
  let refreshCalls = 0;
  const signal = new AbortController().signal;
  const harness = createHarness({
    fetchImpl: async (url, options) => {
      requests.push({ url: String(url), options });
      return jsonResponse(403, csrfBody);
    },
    refreshImpl: async () => {
      refreshCalls++;
      harness.CSRF = "csrf-new";
      return true;
    },
  });

  await assert.rejects(
    () =>
      harness.requestBuilderJson(SITE + "/save?page=dashboard", {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": "csrf-old" },
        credentials: "same-origin",
        signal: signal,
        body: JSON.stringify({ _csrf: "csrf-old", data: 1 }),
      }),
    (error) => error && error.code === "CSRF_INVALID",
    "perpetual CSRF failure rejects with CSRF_INVALID",
  );

  assert.equal(requests.length, 2, "exactly two original requests");
  assert.equal(refreshCalls, 1, "exactly one refresh");
  const retryOptions = requests[1].options;
  assert.equal(
    retryOptions.headers.get("X-CSRF-Token"),
    "csrf-new",
    "retry carries the refreshed header token",
  );
  assert.equal(retryOptions.signal, signal, "retry preserves the AbortSignal");
  assert.equal(retryOptions.credentials, "same-origin", "credentials preserved");
  assert.equal(retryOptions.method, "POST", "method preserved");
  assert.ok(
    String(retryOptions.body).indexOf('"_csrf":"csrf-new"') !== -1,
    "JSON body _csrf replaced on retry",
  );
  assert.equal(harness.csrfRefreshPromise, null, "refresh promise cleared after use");
}

// ── 2. Query token replacement + caller immutability ──
{
  const requests = [];
  const harness = createHarness({
    fetchImpl: async (url, options) => {
      requests.push({ url: String(url), options });
      return jsonResponse(403, csrfBody);
    },
    refreshImpl: async () => {
      harness.CSRF = "csrf-query-new";
      return true;
    },
  });
  const originalOptions = {
    method: "GET",
    headers: { "X-CSRF-Token": "csrf-old" },
    credentials: "same-origin",
  };
  const originalHeadersSnapshot = JSON.stringify(originalOptions.headers);
  const originalUrl = SITE + "/load?page=dashboard&_csrf=csrf-old";

  await assert.rejects(() =>
    harness.requestBuilderJson(originalUrl, originalOptions),
  );

  assert.equal(requests.length, 2, "query retry happens once");
  const retried = new URL(requests[1].url);
  assert.equal(retried.searchParams.get("_csrf"), "csrf-query-new");
  assert.equal(retried.searchParams.get("page"), "dashboard");
  assert.equal(
    requests[0].url,
    originalUrl,
    "original request URL unchanged before retry",
  );
  assert.equal(
    JSON.stringify(originalOptions.headers),
    originalHeadersSnapshot,
    "caller headers object never mutated",
  );
  assert.equal(typeof originalOptions.headers.get, "undefined");
}

// ── 3. Concurrent CSRF failures share one refresh, each retries once ──
{
  let fetchCalls = 0;
  let refreshCalls = 0;
  let releaseRefresh;
  const refreshGate = new Promise((resolve) => {
    releaseRefresh = resolve;
  });
  const harness = createHarness({
    fetchImpl: async () => {
      fetchCalls++;
      return jsonResponse(403, csrfBody);
    },
    refreshImpl: () => {
      refreshCalls++;
      return refreshGate.then(() => true);
    },
  });

  const first = harness.requestBuilderJson(SITE + "/save?page=dashboard", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: "{}",
  });
  const second = harness.requestBuilderJson(SITE + "/save?page=services", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: "{}",
  });
  // Give both first attempts time to observe the shared refresh.
  await new Promise((resolve) => setTimeout(resolve, 20));
  releaseRefresh(true);
  const results = await Promise.allSettled([first, second]);

  assert.equal(refreshCalls, 1, "one shared refresh for concurrent failures");
  assert.equal(fetchCalls, 4, "two requests x (original + one retry)");
  results.forEach((result, index) => {
    assert.equal(result.status, "rejected", "request " + index + " rejects");
    assert.equal(result.reason.code, "CSRF_INVALID");
  });
}

// ── 4. Refresh failure throws without a retry ──
{
  let fetchCalls = 0;
  let refreshCalls = 0;
  const harness = createHarness({
    fetchImpl: async () => {
      fetchCalls++;
      return jsonResponse(403, csrfBody);
    },
    refreshImpl: async () => {
      refreshCalls++;
      return false;
    },
  });
  await assert.rejects(
    () =>
      harness.requestBuilderJson(SITE + "/save?page=dashboard", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: "{}",
      }),
    (error) => error && error.code === "CSRF_INVALID",
    "failed refresh surfaces CSRF_INVALID",
  );
  assert.equal(fetchCalls, 1, "no retry when refresh fails");
  assert.equal(refreshCalls, 1, "refresh attempted once");
}

// ── 5. Non-JSON auth redirect vs plain non-JSON ──
{
  const harness = createHarness({
    fetchImpl: async () =>
      jsonResponse(200, null, {
        redirected: true,
        contentType: "text/html; charset=utf-8",
      }),
    refreshImpl: async () => true,
  });
  await assert.rejects(
    () => harness.requestBuilderJson(SITE + "/load?page=dashboard", {}),
    (error) => error && error.code === "AUTH_EXPIRED",
    "redirected non-JSON is an actionable session error",
  );

  const harness2 = createHarness({
    fetchImpl: async () =>
      jsonResponse(200, null, {
        redirected: false,
        contentType: "text/plain",
      }),
    refreshImpl: async () => true,
  });
  await assert.rejects(
    () => harness2.requestBuilderJson(SITE + "/load?page=dashboard", {}),
    (error) => error && error.code === "RESPONSE_NOT_JSON",
    "plain non-JSON carries RESPONSE_NOT_JSON",
  );
}

// ── 6. 401 and payload AUTH_EXPIRED short-circuit before CSRF logic ──
{
  let refreshCalls = 0;
  const harness = createHarness({
    fetchImpl: async () => jsonResponse(401, { message: "expired" }),
    refreshImpl: async () => {
      refreshCalls++;
      return true;
    },
  });
  await assert.rejects(
    () => harness.requestBuilderJson(SITE + "/load?page=dashboard", {}),
    (error) => error && error.code === "AUTH_EXPIRED",
  );
  assert.equal(refreshCalls, 0, "no CSRF refresh for expired sessions");

  const harness2 = createHarness({
    fetchImpl: async () =>
      jsonResponse(200, { code: "AUTH_EXPIRED", message: "session" }),
    refreshImpl: async () => {
      refreshCalls++;
      return true;
    },
  });
  await assert.rejects(
    () => harness2.requestBuilderJson(SITE + "/load?page=dashboard", {}),
    (error) => error && error.code === "AUTH_EXPIRED",
  );
  assert.equal(refreshCalls, 0, "payload AUTH_EXPIRED never refreshes CSRF");
}

// ── 7. Network rejection propagates, no refresh ──
{
  let refreshCalls = 0;
  const harness = createHarness({
    fetchImpl: async () => {
      throw new Error("network down");
    },
    refreshImpl: async () => {
      refreshCalls++;
      return true;
    },
  });
  await assert.rejects(
    () => harness.requestBuilderJson(SITE + "/load?page=dashboard", {}),
    /network down/,
  );
  assert.equal(refreshCalls, 0, "network failure never refreshes CSRF");
}

// ── 8. FormData file preserved and cloned for the retry ──
{
  const requests = [];
  let refreshCalls = 0;
  const harness = createHarness({
    fetchImpl: async (url, options) => {
      requests.push({ url: String(url), options });
      return jsonResponse(403, csrfBody);
    },
    refreshImpl: async () => {
      refreshCalls++;
      harness.CSRF = "csrf-form-new";
      return true;
    },
  });

  const formData = new FormData();
  formData.append("_csrf", "csrf-old");
  formData.append("title", "My picture");
  const file = new File(["fake-bytes"], "photo.png", { type: "image/png" });
  formData.append("image", file, "photo.png");

  await assert.rejects(() =>
    harness.requestBuilderJson(SITE + "/upload-image", {
      method: "POST",
      headers: { "X-CSRF-Token": "csrf-old" },
      body: formData,
    }),
  );

  assert.equal(refreshCalls, 1, "form retry refreshed once");
  assert.equal(requests.length, 2, "form retried once");
  const retryBody = requests[1].options.body;
  assert.ok(retryBody instanceof FormData, "retry body is FormData");
  assert.notEqual(retryBody, formData, "retry body is a clone");
  assert.equal(retryBody.get("_csrf"), "csrf-form-new");
  assert.equal(retryBody.get("title"), "My picture");
  const retryFile = retryBody.get("image");
  assert.ok(retryFile instanceof File, "file entry preserved as a File");
  assert.equal(retryFile.name, "photo.png");
  assert.equal(retryFile.size, file.size);
  // Caller's FormData is untouched.
  assert.equal(formData.get("_csrf"), "csrf-old");
  assert.equal(formData.getAll("image").length, 1);
}

// ── 9. Aborted signals are preserved and surface as rejections ──
{
  const controller = new AbortController();
  controller.abort();
  const harness = createHarness({
    fetchImpl: async (url, options) => {
      if (options && options.signal && options.signal.aborted) {
        const abortError = new Error("The operation was aborted.");
        abortError.name = "AbortError";
        throw abortError;
      }
      return jsonResponse(200, { success: true });
    },
    refreshImpl: async () => true,
  });
  await assert.rejects(
    () =>
      harness.requestBuilderJson(SITE + "/load?page=dashboard", {
        signal: controller.signal,
      }),
    (error) => error && error.name === "AbortError",
    "aborted signal remains aborted through the helper",
  );
}

console.log("builder_requests_test: PASS");
