(function () {
  "use strict";

  // -- Bootstrap config (from server-rendered JSON) -----
  var bootstrap = JSON.parse(
    document.getElementById("themeBuilderBootstrap").textContent,
  );
  var SITE_URL = bootstrap.siteUrl;
  var CSRF = bootstrap.csrf;
  var CSRF_REFRESH_URL = bootstrap.csrfRefreshUrl;
  var THEME_NAME = bootstrap.themeName;
  var THEME_ASSET_BASE = bootstrap.themeAssetBase;
  var BUILDER_PAGES = bootstrap.builderPages;
  var BUILDER_SECTIONS = bootstrap.builderSections;
  var BUILDER_SCHEMA_VERSION = bootstrap.builderSchemaVersion;
  var BUILDER_MODE = bootstrap.builderMode;
  var BUILDER_BLOCK_POLICIES = bootstrap.builderBlockPolicies;
  var BUILDER_BASE_NODES = bootstrap.builderBaseNodes;
  var PREVIEW_SNAPSHOT_READY = bootstrap.previewSnapshotReady !== false;
  // True only after migration 20261110_brand_image_drafts; otherwise logo and
  // favicon stay live changes, exactly as before.
  var BRAND_IMAGE_DRAFTS = bootstrap.brandImageDrafts === true;
  var PREVIEW_SNAPSHOT_REASON =
    bootstrap.previewSnapshotUnavailableReason ||
    "Phone preview is unavailable right now.";
  var BaseNodeUtils = window.ThemeBuilderBaseNodeUtils;
  var EditorInteractions = window.ThemeBuilderEditorInteractions;
  var SectionLibrary = window.ThemeBuilderSectionLibrary;
  var I18N = window.BuilderI18n || {
    t: function (key, fallback) {
      return fallback !== undefined ? fallback : key;
    },
  };
  if (!BaseNodeUtils) {
    throw new Error("ThemeBuilderBaseNodeUtils failed to load.");
  }
  if (!EditorInteractions) {
    throw new Error("ThemeBuilderEditorInteractions failed to load.");
  }
  if (!SectionLibrary) {
    throw new Error("ThemeBuilderSectionLibrary failed to load.");
  }
  if (!window.ThemeBuilderPageState) {
    throw new Error("ThemeBuilderPageState failed to load.");
  }
  var pageStateStore = window.ThemeBuilderPageState.createStore(normalizePageSlug);
  var pageStates = pageStateStore.states;
  var _canvasGestureActive = false;

  // Restores rebuild the whole component tree on purpose; the deletion
  // guards and dirty bookkeeping must not treat that as user intent
  // (audit Step 27: a failed switch restored the page, then the emergency
  // reload clobbered the restored unsaved edits).
  var programmaticRestoreDepth = 0;

  function hasAudienceVariants(page) {
    return page === "header" || page === "footer";
  }

  function previewAudienceForPage(page) {
    return stateFor(page).previewMode === "guest" ? "guest" : "auth";
  }

  function stateFor(pageSlug) {
    return pageStateStore.get(pageSlug);
  }

  function activeState() {
    return stateFor(activePage);
  }

  var initialPage = normalizePageSlug(bootstrap.initialPage || "dashboard");
  var activePage = normalizePageSlug(bootstrap.initialPage || "dashboard");
  var isAudienceSwitching = false;
  // Keep the phone workspace active when a device rotates into a short viewport.
  var compactViewport = window.matchMedia("(max-width: 639px), (max-width: 960px) and (max-height: 500px)");
  function phoneEditor() {
    return compactViewport.matches && document.body.classList.contains("bld-easy");
  }
  // Designer v2 "View as" (Phase 5.6): sample-data state for the preview only.
  var builderViewAs = "default";

  if (bootstrap.schemaReady !== true) {
    var schemaMessage =
      "Setup is incomplete. Ask your developer to finish the update, or contact support. " +
      "(Technical: missing " +
      (bootstrap.schemaMissing || []).join(", ") +
      " - run the latest migration SQL and reload.)";

    if (window.ThemeBuilderBoot) {
      window.ThemeBuilderBoot.fail(schemaMessage);
    }
    throw new Error(schemaMessage);
  }

  function escapeHtml(value) {
    if (value === null || value === undefined) return "";
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function joinUrl(base, path) {
    return (
      String(base || "").replace(/\/+$/, "") +
      "/" +
      String(path || "").replace(/^\/+/, "")
    );
  }

  function normalizePageSlug(page) {
    var slug = String(page || "dashboard")
      .toLowerCase()
      .replace(/[^a-z0-9_-]/g, "");
    var aliases = {
      account: "dashboard",
      "new-order": "neworder",
      new_order: "neworder",
      "mass-order": "massorder",
      mass_order: "massorder",
      child_panels: "child-panels",
      childpanels: "child-panels",
      "add-funds": "addfunds",
      add_funds: "addfunds",
      "reset-password": "resetpassword",
      reset_password: "resetpassword",
      "transfer-funds": "transferfunds",
      transfer_funds: "transferfunds",
      "view-ticket": "viewticket",
      view_ticket: "viewticket",
      "blog-post": "blogpost",
      blog_post: "blogpost",
    };
    slug = aliases[slug] || slug;
    return Object.prototype.hasOwnProperty.call(BUILDER_PAGES, slug)
      ? slug
      : "dashboard";
  }

  // The selector is user intent, not proof that a different canvas has
  // finished loading: only activePage reflects what is actually loaded.
  function currentPage() {
    return activePage;
  }

  function replaceBuilderPageInUrl(pageSlug) {
    var url = new URL(window.location.href);
    url.searchParams.set("page", normalizePageSlug(pageSlug));
    window.history.replaceState(
      { builderPage: normalizePageSlug(pageSlug) },
      "",
      url.pathname + url.search + url.hash,
    );
  }

  function getEndpoints(page) {
    var encodedTheme = encodeURIComponent(THEME_NAME);
    var encodedPage = encodeURIComponent(
      normalizePageSlug(page || currentPage()),
    );
    var base = joinUrl(
      SITE_URL,
      "admin/appearance/themes/" + encodedTheme + "/builder",
    );

    return {
      load: base + "/load?page=" + encodedPage,
      save: base + "/save?page=" + encodedPage,
      publish: base + "/publish?page=" + encodedPage,
      preview: base + "/preview?page=" + encodedPage,
      revert: base + "/revert?page=" + encodedPage,
      status: base + "/status?page=" + encodedPage,
      history: base + "/history?page=" + encodedPage,
      restoreVersion: base + "/restore-version?page=" + encodedPage,
      export: base + "/export?page=" + encodedPage,
      themeSettingsLoad: base + "/theme-settings-load",
      previewLink: base + "/preview-link",
      themeSettingsSave: base + "/theme-settings-save",
      themeSettingsPublish: base + "/theme-settings-publish",
      themeSettingsRevert: base + "/theme-settings-revert",
      blockData: base + "/block-data",
      uploadImage: base + "/upload-image",
      listUploads: base + "/list-uploads",
      versionLayout: base + "/version-layout?page=" + encodedPage,
      saveBranding: base + "/save-branding",
      pagesStatus: base + "/pages-status",
      comparePages: base + "/compare-pages?page=" + encodedPage,
      versionPreview: base + "/version-preview?page=" + encodedPage,
      activity: base + "/activity",
      team: base + "/team",
      servicesList: base + "/services-list",
      setBuilderRole: base + "/set-builder-role",
      back: joinUrl(SITE_URL, "admin/appearance/themes/" + encodedTheme),
    };
  }

  // Debug logging mode (enable with ?debug query param)
  var BLD_DEBUG = new URLSearchParams(window.location.search).has("debug");

  function bldLog(category, message, data) {
    if (!BLD_DEBUG) return;
    var prefix = "[builder:" + category + "]";
    if (data !== undefined) {
      console.log(prefix, message, data);
    } else {
      console.log(prefix, message);
    }
  }

  // Refresh CSRF token from server (call after session-expiry recovery)
  function refreshCsrfToken() {
    return fetch(CSRF_REFRESH_URL, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (res) {
        if (res && res.token) {
          CSRF = res.token;
          // Update meta tag
          var meta = document.querySelector('meta[name="csrf-token"]');
          if (meta) meta.setAttribute("content", CSRF);
          return true;
        }
        return false;
      })
      .catch(function (err) {
        console.warn(
          "[builder] CSRF token refresh failed:",
          err.message || err,
        );
        return false;
      });
  }

  // -- Picture uploads (used by the Edit panel picture picker) -----
  // Large photos are downscaled in the browser before upload so pages stay
  // fast; the original file is untouched when it is already small.
  function compressImageFile(file) {
    return new Promise(function (resolve) {
      if (
        !/^image\/(png|jpeg|webp)$/.test(String(file.type || "")) ||
        file.size < 400 * 1024
      ) {
        resolve(file);
        return;
      }
      var objectUrl = URL.createObjectURL(file);
      var image = new Image();
      image.onload = function () {
        try {
          var maxSide = 1600;
          var scale = Math.min(
            1,
            maxSide / Math.max(image.width, image.height),
          );
          var canvas = document.createElement("canvas");
          canvas.width = Math.max(1, Math.round(image.width * scale));
          canvas.height = Math.max(1, Math.round(image.height * scale));
          canvas.getContext("2d").drawImage(image, 0, 0, canvas.width, canvas.height);
          canvas.toBlob(
            function (blob) {
              URL.revokeObjectURL(objectUrl);
              if (!blob || blob.size >= file.size) {
                resolve(file);
                return;
              }
              var name =
                String(file.name || "image").replace(/\.[a-z0-9]+$/i, "") +
                ".jpg";
              try {
                resolve(new File([blob], name, { type: "image/jpeg" }));
              } catch (error) {
                blob.name = name;
                resolve(blob);
              }
            },
            "image/jpeg",
            0.85,
          );
        } catch (error) {
          URL.revokeObjectURL(objectUrl);
          resolve(file);
        }
      };
      image.onerror = function () {
        URL.revokeObjectURL(objectUrl);
        resolve(file);
      };
      image.src = objectUrl;
    });
  }

  window.builderUploadImage = function (file) {
    return compressImageFile(file).then(function (prepared) {
      var form = new FormData();
      form.append("file", prepared, prepared.name || "upload.jpg");
      // Routed through requestBuilderJson so an expired admin session or a
      // rotated CSRF token is detected and retried instead of surfacing a
      // generic "could not be uploaded" dead end.
      return requestBuilderJson(getEndpoints(activePage).uploadImage, {
        method: "POST",
        headers: { "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        body: form,
      }).then(function (payload) {
        if (!payload || !payload.url) {
          throw new Error(
            I18N.t(
              "upload.failed",
              "The picture could not be uploaded. Try again in a moment.",
            ),
          );
        }
        return payload.url;
      });
    });
  };

  window.builderListUploads = function () {
    return requestBuilderJson(getEndpoints(activePage).listUploads, {
      method: "GET",
      credentials: "same-origin",
    }).then(function (response) {
      return (response && response.items) || [];
    });
  };

  // -- Tiny DOM helpers -----
  var $ = function (s, r) {
    return (r || document).querySelector(s);
  };
  var $$ = function (s, r) {
    return Array.prototype.slice.call((r || document).querySelectorAll(s));
  };
  function on(el, ev, fn) {
    el && el.addEventListener(ev, fn, false);
  }

  // -- Toast system -----
  var toastWrap = $("#toastWrap");
  // Round E: show at most this many notices at once.
  var NOTICE_MAX_VISIBLE = 2;
  function toast(msg, kind, ttl, action) {
    kind = kind || "info";
    ttl = ttl || 3200;
    var icons = {
      success: "fa-circle-check",
      warn: "fa-triangle-exclamation",
      error: "fa-circle-xmark",
      info: "fa-circle-info",
    };
    // Round E: the same message is never shown twice at the same time.
    var existing = $$(".bld-toast", toastWrap);
    var visible = [];
    for (var n = 0; n < existing.length; n += 1) {
      if (existing[n].classList.contains("is-out")) continue;
      var existingText = existing[n].querySelector("span");
      if (existingText && existingText.textContent === String(msg)) return;
      visible.push(existing[n]);
    }
    // Round E: keep at most NOTICE_MAX_VISIBLE. Evict the oldest notice that
    // has no action button first, so an "Undo" notice is the last to go.
    while (visible.length >= NOTICE_MAX_VISIBLE) {
      var evict = null;
      for (var m = 0; m < visible.length; m += 1) {
        if (!visible[m].querySelector(".bld-toast__action")) {
          evict = visible[m];
          break;
        }
      }
      if (!evict) evict = visible[0];
      visible.splice(visible.indexOf(evict), 1);
      evict.classList.add("is-out");
      (function (node) {
        setTimeout(function () {
          node.parentNode && node.parentNode.removeChild(node);
        }, 240);
      })(evict);
    }
    var el = document.createElement("div");
    el.className = "bld-toast bld-toast--" + kind;
    el.innerHTML = '<i class="fa-solid ' + icons[kind] + '"></i><span></span>';
    var message = el.lastElementChild;
    message.textContent = msg;
    var dismissed = false;
    function dismiss() {
      if (dismissed) return;
      dismissed = true;
      el.classList.add("is-out");
      setTimeout(function () {
        el.parentNode && el.parentNode.removeChild(el);
      }, 240);
    }
    if (action && typeof action.run === "function") {
      var actionButton = document.createElement("button");
      actionButton.type = "button";
      actionButton.className = "bld-toast__action";
      actionButton.textContent = action.label || "Undo";
      on(actionButton, "click", function () {
        action.run();
        dismiss();
      });
      el.appendChild(actionButton);
    }
    toastWrap.appendChild(el);
    setTimeout(dismiss, ttl);
  }

  // -- Status indicator -----
  var statusEl = $("#tbStatus");
  var statusLabel = statusEl.querySelector(".label");
  var STATES = {
    idle: { label: "All changes saved" },
    dirty: { label: "Unsaved changes" },
    saving: { label: "Saving..." },
    saved: { label: "Draft saved" },
    publishing: { label: "Going live..." },
    published: { label: "Live now" },
    error: { label: "Save failed" },
  };
  function setStatus(state) {
    if (!STATES[state]) return;
    statusEl.dataset.state = state === "publishing" ? "saving" : state;
    statusLabel.textContent = STATES[state].label;
    notifyGuidedWorkspace();
    if (studioHomeEl && isGuidedWorkspace()) updateStudioHome();
  }

  // -- "Not live yet" counter on the Go live button -----
  var _serverDraftPages = {};
  var _brandDraftPending = false;

  function countUnpublishedChanges() {
    var counted = {};
    var total = 0;
    Object.keys(pageStates).forEach(function (slug) {
      var st = pageStates[slug];
      // Step 14: a page is "not live" only when it has unsaved edits or the
      // server reports its draft differs from published — never merely
      // because a (possibly byte-identical, retained) draft row was loaded.
      if (st.dirty || _serverDraftPages[slug]) {
        counted[slug] = true;
        total += 1;
      }
    });
    Object.keys(_serverDraftPages).forEach(function (slug) {
      if (counted[slug] || !_serverDraftPages[slug]) return;
      var st = pageStates[slug];
      // A page just published in this session is live even if the server
      // status list has not refreshed yet.
      if (st && st.loadedStatus === "published" && !st.dirty) return;
      counted[slug] = true;
      total += 1;
    });
    if (_brandDraftPending) total += 1;
    return total;
  }

  function updateGoLiveCounter() {
    var badge = document.getElementById("tbPublishCount");
    var button = document.getElementById("tbPublish");
    if (!badge || !button) return;
    var total = countUnpublishedChanges();
    badge.hidden = total === 0;
    badge.textContent = String(total);
    badge.setAttribute("aria-label", total + " not live yet");
    button.title =
      total === 0
        ? "Put your changes on the live website"
        : "Put your changes on the live website (" + total + " not live yet)";
    // Round 3 / V5: the status chip doubles as the one place simple mode
    // reports work that is saved but not live yet; clicking it opens the
    // same review as the Go live button.
    var statusEl = document.getElementById("tbStatus");
    var pendingEl = document.getElementById("tbStatusPending");
    if (statusEl) statusEl.classList.toggle("has-pending", total > 0);
    if (pendingEl) {
      pendingEl.textContent = total > 0 ? "\u00b7 " + total + " not live yet" : "";
      if (total > 0) {
        pendingEl.setAttribute("data-pending", "1");
      } else {
        pendingEl.removeAttribute("data-pending");
      }
    }
  }

  on($("#tbStatus"), "click", function () {
    if (!countUnpublishedChanges()) return;
    clickBuilderControl("tbPublish");
  });

  function setBrandDraftPending(value) {
    _brandDraftPending = value === true;
    updateGoLiveCounter();
    var discard = document.getElementById("bldColorRevert");
    if (discard) discard.hidden = !_brandDraftPending;
    var review = document.getElementById("bldReviewSiteStyle");
    if (review) review.hidden = !_brandDraftPending;
    updateStudioHome();
    notifyGuidedWorkspace();
  }

  // Designer v2 (Phase 1): an amber strip and a tab-title marker say "these
  // changes are private" whenever the active page has unpublished work.
  var designerBaseTitle = null;
  function isDesignerV2() {
    var shell = document.getElementById("builderShell");
    return !!(shell && shell.classList.contains("bld-designer-v2"));
  }
  function isGuidedWorkspace() {
    var shell = document.getElementById("builderShell");
    return !!(shell && shell.classList.contains("bld-guided"));
  }

  var guidedInitialLoadState = "loading";

  function notifyGuidedWorkspace() {
    var shell = document.getElementById("builderShell");
    if (shell) shell.dispatchEvent(new Event("builder:ui-state"));
  }

  function hasGuidedBrandCandidate() {
    return isGuidedWorkspace() && !!(brandState && brandState.localDirty);
  }

  function styleDiffersFromSaved(candidate) {
    var committed = Object.assign({}, DEFAULT_THEME_COLORS, committedThemeColorVars);
    var keys = Object.keys(Object.assign({}, committed, candidate));
    return keys.some(function (key) {
      return String(candidate[key] || "").toLowerCase() !== String(committed[key] || "").toLowerCase();
    });
  }
  function updateDesignerBanner(pageSlug) {
    if (!isDesignerV2()) return;
    if (designerBaseTitle === null) designerBaseTitle = document.title;
    var pending =
      pageSlug === activePage &&
      (stateFor(pageSlug).dirty || _serverDraftPages[pageSlug] === true);
    var banner = document.getElementById("bldDesignerBanner");
    if (banner) {
      banner.hidden = !pending;
    }
    document.title =
      (pending ? String.fromCharCode(0x270f) + " " : "") + designerBaseTitle;
    updateStudioHome();
  }

  // Designer v2 Studio Home (Phase 4.1): a goal-first screen. Each card runs an
  // existing control, so no save or publish rule changes.
  var studioHomeEl = document.getElementById("bldStudioHome");
  function updateStudioHome() {
    if (!studioHomeEl) return;
    if (isGuidedWorkspace() && window.ThemeBuilderBeginnerWorkspace) {
      var styleDirty = hasGuidedBrandCandidate();
      var ready = guidedInitialLoadState === "ready" && builderReady;
      var guidedHomeCopy = window.ThemeBuilderBeginnerWorkspace.saveCopy({
        ready: ready,
        bootFailed: guidedInitialLoadState === "error",
        dirty: hasUnsavedWork(), brandDirty: styleDirty, pendingCount: countUnpublishedChanges(),
        saveState: isPublishing ? "publishing" : statusEl.dataset.state
      });
      var guidedStatus = document.getElementById("bldHomeStatusText");
      var guidedNext = document.getElementById("bldHomeNextText");
      var guidedButton = document.getElementById("bldHomeNextBtn");
      var guidedPending = countUnpublishedChanges();
      var busy = !ready || guidedWorkspaceBusy() || brandState.busy;
      if (brandState.busy) guidedHomeCopy = ["Updating site style…", "Keep this page open."];
      var hasEdits = hasUnsavedWork();
      if (guidedStatus) {
        guidedStatus.textContent = guidedHomeCopy.join(/[.…]$/.test(guidedHomeCopy[0]) ? " " : ". ");
        guidedStatus.parentNode.dataset.state = guidedInitialLoadState === "error" || statusEl.dataset.state === "error"
          ? "error" : busy ? "busy" : hasEdits || guidedPending ? "draft" : "live";
      }
      if (guidedNext) guidedNext.textContent = !brandState.loaded && ready
        ? "Site style could not load. Open it to try again."
        : styleDirty
        ? "Save your site style before reviewing changes."
        : guidedPending > 0
        ? "Review the items that are not live yet."
        : "Select a page to edit its text, images and sections.";
      if (guidedButton) {
        var needsStyle = styleDirty || !brandState.loaded;
        guidedButton.setAttribute("data-goal", needsStyle ? "look" : guidedPending > 0 ? "publish" : "pages");
        guidedButton.textContent = needsStyle ? "Open site style" : guidedPending > 0 ? "Review changes" : "Choose a page";
        guidedButton.disabled = busy;
      }
      $$("[data-kit]", studioHomeEl).forEach(function (button) {
        button.disabled = busy || styleDirty || !brandState.loaded;
      });
      return;
    }
    var pending = countUnpublishedChanges();
    var statusWrap = document.getElementById("bldHomeStatus");
    var statusText = document.getElementById("bldHomeStatusText");
    var nextText = document.getElementById("bldHomeNextText");
    var nextBtn = document.getElementById("bldHomeNextBtn");
    var plural = pending === 1 ? "" : "s";
    if (statusWrap) statusWrap.setAttribute("data-state", pending > 0 ? "draft" : "live");
    if (statusText) {
      statusText.textContent =
        pending > 0
          ? pending + " private change" + plural + " waiting. Customers do not see " + (pending === 1 ? "it" : "them") + " yet."
          : "Everything you see is already live.";
    }
    if (nextText) {
      nextText.textContent =
        pending > 0
          ? "Review your " + pending + " private change" + plural + " and publish " + (pending === 1 ? "it" : "them") + "."
          : "Add your best-selling services to the home page.";
    }
    if (nextBtn) nextBtn.setAttribute("data-goal", pending > 0 ? "publish" : "add");
  }
  function closeStudioHome() {
    if (studioHomeEl) studioHomeEl.hidden = true;
  }
  on($("#bldHomeContinue"), "click", function () {
    closeStudioHome();
    var pageButton = $("#bldEasyPageButton");
    if (pageButton) pageButton.focus();
  });
  function handleStudioGoal(goal) {
    var controls = {
      look: "tbColorScheme",
      phone: "tbPhonePreview",
      makeover: "tbMakeoverMenu",
      history: "tbHistory",
      undo: "tbUndo",
      redo: "tbRedo",
      save: "tbSave",
      help: "tbHelp",
      pro: "tbModeToggle",
      publish: "tbPublish",
    };
    if (goal === "view") {
      window.open(SITE_URL, "_blank", "noopener");
      return;
    }
    if (brandState.busy || guidedInitialLoadState !== "ready") {
      toast(brandState.busy ? "Wait for the site style update to finish." :
        guidedInitialLoadState === "error" ? "Refresh the builder to try again." : "The editor is still loading.", "info");
      return;
    }
    if (goal === "pro" && document.body.classList.contains("bld-mode-pro")) {
      closeStudioHome();
      return;
    }
    if (goal === "look" && $("#bldColorDrawer.is-open")) {
      closeStudioHome();
      $("#bldColorDrawerClose").focus();
      return;
    }
    if (goal === "pages") {
      if (isGuidedWorkspace()) {
        openGuidedPages();
      } else {
        closeStudioHome();
        var pageSelect = document.getElementById("tbPageSelect");
        if (pageSelect) pageSelect.focus();
      }
      return;
    }
    if (goal === "add") {
      closeStudioHome();
      if (isGuidedWorkspace()) {
        var addRail = document.querySelector('#builderRail [data-rail-tab="add"]');
        if (addRail && (!addRail.classList.contains("is-active") ||
            document.body.classList.contains("left-panel-collapsed"))) addRail.click();
      } else {
        var toggle = document.getElementById("tbToggleBlocks");
        if (toggle && toggle.getAttribute("aria-pressed") !== "true") toggle.click();
      }
      return;
    }
    if (controls[goal]) {
      var target = document.getElementById(controls[goal]);
      if (!target || target.disabled) {
        var message = goal === "undo" ? "There is no edit to undo." :
          goal === "redo" ? "There is no edit to redo." : "This tool is currently unavailable.";
        toast(message, "info");
        return;
      }
      closeStudioHome();
      target.click();
    }
    bldTrack("help.opened", { goal: goal });
  }
  // Phase 4.5: plain words map to the same goals as the cards. Unknown words
  // get a hint with examples instead of a guess.
  var STUDIO_SEARCH_WORDS = [
    { goal: "look", words: ["logo", "colour", "color", "brand", "font", "button", "look", "theme", "favicon"] },
    { goal: "pages", words: ["page", "edit", "text", "headline", "heading", "title", "words"] },
    { goal: "add", words: ["announcement", "discount", "section", "service", "add", "offer", "banner"] },
    { goal: "phone", words: ["phone", "mobile", "preview", "screen"] },
    { goal: "history", words: ["history", "undo", "restore", "earlier", "version", "back"] },
    { goal: "makeover", words: ["ready-made", "ready made", "template", "starter", "layout"] },
    { goal: "publish", words: ["publish", "live", "go live", "launch"] },
    { goal: "help", words: ["help", "how", "support", "guide", "tutorial"] },
    { goal: "pro", words: ["pro", "advanced", "html", "code", "outline"] },
  ];
  function matchStudioGoal(text) {
    if (window.ThemeBuilderBeginnerWorkspace) {
      var goal = window.ThemeBuilderBeginnerWorkspace.matchGoal(text);
      if (goal || isGuidedWorkspace()) return goal;
    }
    var query = String(text || "").toLowerCase().trim();
    if (!query) return null;
    for (var i = 0; i < STUDIO_SEARCH_WORDS.length; i++) {
      var entry = STUDIO_SEARCH_WORDS[i];
      for (var j = 0; j < entry.words.length; j++) {
        if (query.indexOf(entry.words[j]) !== -1) return entry.goal;
      }
    }
    return null;
  }
  var studioSearch = document.getElementById("bldHomeSearch");
  var studioMatch = document.getElementById("bldHomeSearchMatch");
  var studioHint = document.getElementById("bldHomeSearchHint");
  var studioActionLabels = {
    look: "Open site colours, fonts and logo", pages: "Choose a page to edit",
    add: "Browse sections to add", phone: "Open phone preview",
    history: "Browse earlier versions", undo: "Undo the last edit", redo: "Redo the last edit",
    makeover: "Choose a ready-made layout", publish: "Review changes for publishing",
    save: "Save the current page privately", view: "View the live website",
    pro: "Switch editing mode", help: "Open builder help"
  };
  function updateStudioMatch() {
    var query = studioSearch.value.trim();
    var goal = matchStudioGoal(query);
    studioMatch.hidden = !goal;
    studioMatch.textContent = studioActionLabels[goal] || "";
    var hint = !query ? "" : goal ? "Suggested action: " + studioActionLabels[goal] :
      "No matching task. Try logo, add a section, or phone preview.";
    if (studioHint.textContent !== hint) studioHint.textContent = hint;
    studioHint.classList.toggle("sr-only", !!goal);
    return goal;
  }
  on(studioSearch, "input", updateStudioMatch);
  $$("#bldHomeSearchForm [data-task-example]").forEach(function (button) {
    on(button, "click", function () {
      studioSearch.value = button.dataset.taskExample;
      if (updateStudioMatch()) studioMatch.focus();
      else studioSearch.focus();
    });
  });
  on(document.getElementById("bldHomeSearchForm"), "submit", function (event) {
    event.preventDefault();
    var goal = updateStudioMatch();
    if (goal) handleStudioGoal(goal);
  });

  // Phase 4.3: a starter look is applied through the existing preset and the
  // existing "Save colours (private)" button, so it stays a private change.
  function applyStudioKit(kit) {
    var preset = document.querySelector('[data-preset="' + kit + '"]');
    var apply = document.getElementById("bldColorApply");
    if (!preset || !apply || apply.disabled || brandState.busy || !brandState.loaded) return;
    preset.click();
    apply.click();
    bldTrack("look.changed", { kit: kit });
  }
  $$("#bldStudioHome [data-kit]").forEach(function (button) {
    on(button, "click", function () {
      applyStudioKit(button.getAttribute("data-kit"));
    });
  });

  // Phase 4.2: a three-step guide, shown once per browser. The flag is a
  // per-viewer convenience only; it holds no business data.
  var WIZARD_KEY = "royalpanel.designer.setup.done";
  var wizardEl = document.getElementById("bldWizard");
  function wizardAlreadyDone() {
    try {
      return window.localStorage.getItem(WIZARD_KEY) === "1";
    } catch (error) {
      return false;
    }
  }
  function showWizardStep(step) {
    if (!wizardEl) return;
    $$("[data-wizard-step]", wizardEl).forEach(function (node) {
      node.hidden = node.getAttribute("data-wizard-step") !== String(step);
    });
  }
  function finishWizard() {
    try {
      window.localStorage.setItem(WIZARD_KEY, "1");
    } catch (error) {
      // Private windows may refuse storage; the guide simply shows again.
    }
    if (wizardEl) wizardEl.hidden = true;
  }
  if (wizardEl && !wizardAlreadyDone()) {
    wizardEl.hidden = false;
    showWizardStep(1);
  }
  $$("[data-wizard-next]", wizardEl || undefined).forEach(function (button) {
    on(button, "click", function () {
      var visible = wizardEl.querySelector("[data-wizard-step]:not([hidden])");
      var current = visible ? Number(visible.getAttribute("data-wizard-step")) : 1;
      showWizardStep(Math.min(3, current + 1));
      var title = wizardEl.querySelector("[data-wizard-step]:not([hidden]) .bld-wizard__title");
      if (title) {
        title.tabIndex = -1;
        title.focus();
      }
    });
  });
  $$("[data-wizard-finish], [data-wizard-skip]", wizardEl || undefined).forEach(function (button) {
    on(button, "click", finishWizard);
  });
  if (wizardEl) {
    $$("[data-wizard-step='3'] [data-goal='publish']", wizardEl).forEach(function (button) {
      on(button, "click", finishWizard);
    });
  }

  $$("#bldStudioHome [data-goal]").forEach(function (button) {
    on(button, "click", function () {
      handleStudioGoal(button.getAttribute("data-goal"));
    });
  });

  // Local-only usage events (Phase 0.4). Never sends data anywhere.
  function bldTrack(name, props) {
    if (window.BuilderTelemetry) window.BuilderTelemetry.track(name, props);
  }

  // Designer v2 (Phase 2.6): the same Go live control reads "Publish" in v2.
  // The v1 markup and its wording stay exactly as they are.
  function applyDesignerV2Wording() {
    if (!isDesignerV2()) return;
    var publishButton = document.getElementById("tbPublish");
    if (publishButton) {
      var label = publishButton.querySelector("span");
      if (label) label.textContent = "Publish";
      publishButton.setAttribute(
        "title",
        "Publish your private changes to the live website",
      );
    }
    // Rail labels follow the plan: Home, Pages, Add, Look, Help.
    var addTab = document.querySelector('[data-rail-tab="add"]');
    if (addTab) {
      var addLabel = addTab.querySelector("span");
      if (addLabel) addLabel.textContent = "Add";
      addTab.setAttribute("title", "Add ready-made sections and elements");
    }
    var lookTab = document.querySelector('[data-rail-tab="brand"]');
    if (lookTab) {
      var lookLabel = lookTab.querySelector("span");
      if (lookLabel) lookLabel.textContent = "Look";
      lookTab.setAttribute("title", "Colours, fonts, buttons and logo for the whole site");
    }
    // Structure (page outline) is a Pro tool: hidden in Simple mode for v2.
    var outlineTab = document.querySelector('[data-rail-tab="layers"]');
    if (outlineTab && document.body.classList.contains("bld-mode-simple")) {
      outlineTab.hidden = true;
    }
    var railHome = document.getElementById("bldRailHome");
    if (railHome) {
      on(railHome, "click", function () {
        if ($("#bldColorDrawer.is-open")) {
          if (brandState.busy) return;
          $("#bldColorDrawerClose").click();
        }
        var homeSection = document.getElementById("bldStudioHome");
        if (homeSection) {
          homeSection.hidden = false;
          updateStudioHome();
          homeSection.scrollTop = 0;
          $("#bldHomeTitle").focus({ preventScroll: true });
        }
      });
    }

    // Phase 6.2: owner-only team roles on Studio Home (designers never see the list).
    var teamSection = document.getElementById("bldHomeTeam");
    var teamList = document.getElementById("bldHomeTeamList");
    var teamStatus = document.getElementById("bldHomeTeamStatus");
    function loadTeamRoles() {
      if (!teamSection || !teamList) return;
      requestBuilderJson(getEndpoints(activePage).team, {
        method: "GET",
        credentials: "same-origin",
      }).then(function (res) {
        teamList.textContent = "";
        if (!res || res.can_manage !== true || !(res.items || []).length) {
          teamSection.hidden = true;
          return;
        }
        teamSection.hidden = false;
        res.items.forEach(function (member) {
          var row = document.createElement("li");
          var name = document.createElement("span");
          name.textContent = member.username;
          var select = document.createElement("select");
          select.setAttribute("aria-label", "Role for " + member.username);
          [["owner", "Owner (can publish)"], ["designer", "Designer (edit only)"]].forEach(function (option) {
            var item = document.createElement("option");
            item.value = option[0];
            item.textContent = option[1];
            if (option[0] === member.role) item.selected = true;
            select.appendChild(item);
          });
          var save = document.createElement("button");
          save.type = "button";
          save.className = "tb-btn";
          save.textContent = "Save role";
          on(save, "click", function () {
            save.disabled = true;
            requestBuilderJson(getEndpoints(activePage).setBuilderRole, {
              method: "POST",
              headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
              credentials: "same-origin",
              body: JSON.stringify({ client_id: member.client_id, role: select.value === "designer" ? "designer" : "" }),
            }).then(function () {
              if (teamStatus) teamStatus.textContent = member.username + " is now " + (select.value === "designer" ? "a designer." : "an owner.");
              loadTeamRoles();
            }).catch(function (error) {
              if (teamStatus) teamStatus.textContent = error.message || "The role could not be saved.";
              save.disabled = false;
            });
          });
          row.appendChild(name);
          row.appendChild(select);
          row.appendChild(save);
          teamList.appendChild(row);
        });
      }).catch(function () {
        teamSection.hidden = true;
      });
    }
    loadTeamRoles();

    // Phase 6.2/6.3: recent publishes and the designer note on Studio Home.
    var activityList = document.getElementById("bldHomeActivity");
    if (activityList && studioHomeEl) {
      requestBuilderJson(getEndpoints(activePage).activity, {
        method: "GET",
        credentials: "same-origin",
      }).then(function (res) {
        var roleNote = document.getElementById("bldHomeRoleNote");
        if (roleNote) roleNote.hidden = res.can_publish !== false;
        var items = (res && res.items) || [];
        activityList.innerHTML = "";
        if (!items.length) {
          var empty = document.createElement("li");
          empty.textContent = "No publishes yet.";
          activityList.appendChild(empty);
          return;
        }
        items.slice(0, 5).forEach(function (item) {
          var row = document.createElement("li");
          var what = item.action === "publish-colours" ? "published colours and logo" : "published " + (BUILDER_PAGES[item.page_slug] || item.page_slug || "the site");
          row.textContent = item.who + " " + what + " · " + item.created_at;
          activityList.appendChild(row);
        });
      }).catch(function () {
        activityList.textContent = "";
        var failed = document.createElement("li");
        failed.textContent = "Recent publishes could not be loaded.";
        activityList.appendChild(failed);
      });
    }

    // Phase 2.1 wording: logo and favicon are private changes in v2.
    var brandingNote = document.getElementById("bldBrandingNote");
    if (brandingNote && BRAND_IMAGE_DRAFTS) {
      brandingNote.textContent =
        "Logo and favicon are private changes. They go live when you Publish.";
    }
    var colorHint = document.getElementById("bldColorHint");
    if (colorHint && BRAND_IMAGE_DRAFTS) {
      colorHint.textContent =
        "Colours, fonts, button styles, logo and favicon stay private until you Publish.";
    }

    // Phase 6.5: text-only elements marked with data-i18n take their wording
    // from i18n-en.js; the English already on the page is the fallback.
    $$("[data-i18n]").forEach(function (node) {
      node.textContent = I18N.t(node.getAttribute("data-i18n"), node.textContent);
    });
    $$("[data-i18n-placeholder]").forEach(function (node) {
      node.setAttribute(
        "placeholder",
        I18N.t(node.getAttribute("data-i18n-placeholder"), node.getAttribute("placeholder") || ""),
      );
    });
  }
  // Phase 5.6: switching the sample customer reloads the canvas, but only when
  // nothing is unsaved, so an edit can never be lost to a view change.
  function setupViewAsSelect() {
    var viewAsSelect = document.getElementById("bldViewAs");
    if (!viewAsSelect) return;
    on(viewAsSelect, "change", function () {
      var next = viewAsSelect.value;
      if (next === builderViewAs) return;
      if (activeState().dirty || _isLoading || isSaving || isPublishing || versionPreview) {
        viewAsSelect.value = builderViewAs;
        toast("Save your edits first, then change the view.", "info", 4000);
        return;
      }
      builderViewAs = next;
      loadPageContent(activePage, true);
    });
  }
  setupViewAsSelect();
  applyDesignerV2Wording();

  function updatePageStateBadge(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug || activePage);
    updateGoLiveCounter();
    if (pageSlug !== activePage) return;
    updateDesignerBanner(activePage);
    var badge = document.getElementById("tbPageState");
    if (!badge) return;
    var state = stateFor(pageSlug);
    var value = state.dirty
      ? "unsaved"
      : _serverDraftPages[pageSlug]
        ? "draft"
        : "live";
    var labels = isGuidedWorkspace()
      ? { unsaved: "Not saved", draft: "Saved privately", live: "No private edits" }
      : { unsaved: "Unsaved", draft: "Draft", live: "Live" };
    badge.dataset.state = value;
    var label = badge.querySelector(".label");
    if (label) label.textContent = labels[value];
  }

  // -- Modal (custom confirm) -----
  var modal = $("#bldModal");
  var modalEye = $("#bldModalEye");
  var modalTitle = $("#bldModalTitle");
  var modalBody = $("#bldModalBody");
  var modalOk = $("#bldModalConfirm");
  var modalCancel = $("#bldModalCancel");
  var modalThird = $("#bldModalThird");
  var _resolve;

  // Stacked modal ownership (Step 38): the active modal is the last entry of
  // this stack that is still attached and visible - never the last one in
  // document order. Each modal remembers its opener for focus restoration.
  var modalStack = [];
  var modalOpeners = new WeakMap();

  function modalIsUsable(element) {
    return Boolean(
      element &&
        element.isConnected &&
        element.classList &&
        element.classList.contains("is-open"),
    );
  }

  function activeModalElement() {
    for (var i = modalStack.length - 1; i >= 0; i--) {
      if (modalIsUsable(modalStack[i])) return modalStack[i];
    }
    return null;
  }

  function closeBuilderModal(element) {
    if (!element) return;
    element.classList.remove("is-open");
    element.setAttribute("aria-hidden", "true");
    var stackIndex = modalStack.indexOf(element);
    if (stackIndex !== -1) modalStack.splice(stackIndex, 1);
    var opener = modalOpeners.get(element);
    modalOpeners.delete(element);
    var restored = false;
    if (
      opener &&
      typeof opener.focus === "function" &&
      opener.isConnected &&
      opener.getClientRects().length > 0
    ) {
      opener.focus();
      restored = document.activeElement === opener;
    }
    if (!restored) {
      // The opener may be hidden by a filter re-render while the modal was
      // open. Never drop keyboard focus on <body>: land on the panel that
      // owns the dialog instead.
      var fallback = document.getElementById("blocksContainer") ||
        document.getElementById("gjs-editor") ||
        document.querySelector(".builder-panel--left");
      if (fallback) {
        if (!fallback.hasAttribute("tabindex")) {
          fallback.setAttribute("tabindex", "-1");
        }
        fallback.focus();
      }
    }
    element._bldFocusReturn = null;
  }

  function openBuilderModal(element, initialFocus) {
    if (!element) return;
    modalOpeners.set(element, document.activeElement);
    var existing = modalStack.indexOf(element);
    if (existing !== -1) modalStack.splice(existing, 1);
    modalStack.push(element);
    element.classList.add("is-open");
    element.setAttribute("aria-hidden", "false");
    if (initialFocus && typeof initialFocus.focus === "function") {
      setTimeout(function () {
        // Focus only while this element is still the active modal, so a
        // nested modal that opened meanwhile keeps its own focus.
        if (activeModalElement() === element) initialFocus.focus();
      }, 0);
    }
  }

  // Focus candidates exclude disabled/hidden controls, negative tabindex,
  // inert subtrees, aria-hidden ancestors and unrendered nodes (Step 38).
  function collectModalFocusables(element) {
    var nodes = Array.prototype.slice.call(
      element.querySelectorAll(
        'a[href], button, input, textarea, select, [tabindex]',
      ),
    );
    return nodes.filter(function (node) {
      if (node.disabled) return false;
      if (node.hidden) return false;
      var tabindex = node.getAttribute("tabindex");
      if (tabindex !== null && parseInt(tabindex, 10) < 0) return false;
      if (node.closest && node.closest("[inert]")) return false;
      var cursor = node;
      while (cursor && cursor !== element) {
        if (cursor.hidden) return false;
        if (
          cursor.getAttribute &&
          cursor.getAttribute("aria-hidden") === "true"
        ) {
          return false;
        }
        cursor = cursor.parentElement;
      }
      if (
        typeof node.getClientRects === "function" &&
        node.getClientRects().length === 0
      ) {
        return false;
      }
      return true;
    });
  }

  function trapModalTab(event, element) {
    if (event.key !== "Tab" || !element) return;
    var focusable = collectModalFocusables(element);
    if (!focusable.length) {
      event.preventDefault();
      element.setAttribute("tabindex", "-1");
      element.focus();
      return;
    }
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    var active = document.activeElement;
    var inside = active && element.contains(active);
    if (!inside) {
      event.preventDefault();
      (event.shiftKey ? last : first).focus();
      return;
    }
    if (event.shiftKey && active === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && active === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function confirmDialog(opts) {
    return new Promise(function (resolve) {
      _resolve = resolve;
      modalEye.textContent = opts.eye || "Confirm";
      modalTitle.textContent = opts.title || "Are you sure?";
      modalBody.innerHTML = opts.body || "";
      modalOk.textContent = opts.okText || "Confirm";
      modalCancel.textContent = opts.cancelText || "Cancel";
      if (modalThird) {
        modalThird.textContent = opts.thirdText || "";
        modalThird.hidden = !opts.thirdText;
      }
      modalOk.classList.toggle("tb-btn--primary", opts.danger !== true);
      openBuilderModal(modal, opts.danger ? modalCancel : modalOk);
    });
  }
  function closeModal(value) {
    closeBuilderModal(modal);
    if (typeof _resolve === "function") {
      _resolve(value);
      _resolve = null;
    }
  }
  on(modalOk, "click", function () {
    closeModal(true);
  });
  on(modalCancel, "click", function () {
    closeModal(false);
  });
  on(modalThird, "click", function () {
    closeModal("third");
  });
  on(modal, "click", function (e) {
    if (e.target === modal) closeModal(false);
  });

  function completeGuideStep(stepName) {
    var item = document.querySelector(
      '[data-guide-step="' + stepName + '"]',
    );
    if (item) item.classList.add("is-complete");
  }

  function showWelcomeGuide() {
    if (isGuidedWorkspace()) return;
    var welcome = document.getElementById("bldWelcomeModal");
    var start = document.getElementById("bldWelcomeStart");
    if (!welcome || !start) return;

    openBuilderModal(welcome, start);
  }

  function rememberWelcomeGuide() {
    try {
      window.localStorage.setItem("royalpanel.builder.welcome.v1", "1");
    } catch (error) {
      // Storage is optional; the guide still works for this session.
    }
  }

  (function setupBeginnerShell() {
    var more = document.getElementById("tbMore");
    var moreToggle = document.getElementById("tbMoreToggle");
    var moreMenu = document.getElementById("tbMoreMenu");
    var blocksToggle = document.getElementById("tbToggleBlocks");
    var inspectorToggle = document.getElementById("tbToggleInspector");
    var previewToggle = document.getElementById("tbPreviewMode");
    var quickGuide = document.getElementById("bldQuickGuide");
    var quickGuideToggle = document.getElementById("bldQuickGuideToggle");
    var canvasGuide = document.getElementById("canvasGuide");
    var guideAdd = document.getElementById("canvasGuideAdd");
    var guideDismiss = document.getElementById("canvasGuideDismiss");
    var welcome = document.getElementById("bldWelcomeModal");
    var welcomeStart = document.getElementById("bldWelcomeStart");
    var helpButton = document.getElementById("tbHelp");
    var showWelcomeButton = document.getElementById("bldShowWelcome");

    // The Quick start strip is first-run onboarding. Once the welcome tour has
    // been seen the drawer gives that space back to the section library.
    try {
      if (
        quickGuide &&
        window.localStorage.getItem("royalpanel.builder.welcome.v1") === "1"
      ) {
        quickGuide.hidden = true;
      }
    } catch (error) {
      // Storage is optional; the strip simply stays visible without it.
    }

    function closeMoreMenu() {
      if (!moreMenu || !moreToggle) return;
      moreMenu.hidden = true;
      moreToggle.setAttribute("aria-expanded", "false");
    }

    on(moreToggle, "click", function (event) {
      event.stopPropagation();
      var willOpen = moreMenu.hidden;
      if (willOpen) {
        var toolbar = document.querySelector(".builder-topbar");
        if (toolbar) {
          moreMenu.style.top = toolbar.getBoundingClientRect().bottom + 4 + "px";
        }
      }
      moreMenu.hidden = !willOpen;
      moreToggle.setAttribute("aria-expanded", willOpen ? "true" : "false");
    });
    on(moreMenu, "click", function (event) {
      if (event.target.closest("button")) closeMoreMenu();
    });
    on(document, "click", function (event) {
      if (more && !more.contains(event.target)) closeMoreMenu();
    });

    function setPanelCollapsed(side, collapsed, persist) {
      var bodyClass = side + "-panel-collapsed";
      var button = side === "left" ? blocksToggle : inspectorToggle;
      document.body.classList.toggle(bodyClass, collapsed);
      if (button) {
        button.classList.toggle("is-active", !collapsed);
        button.setAttribute("aria-pressed", collapsed ? "false" : "true");
      }
      if (persist !== false) {
        try {
          window.localStorage.setItem(
            "royalpanel.builder." + side + "-collapsed",
            collapsed ? "1" : "0",
          );
        } catch (error) {
          // Storage is optional; the panel still toggles for this session.
        }
      }
      if (editor && typeof scheduleCanvasGeometryRefresh === "function") {
        scheduleCanvasGeometryRefresh();
      }
    }

    on(blocksToggle, "click", function () {
      setPanelCollapsed(
        "left",
        !document.body.classList.contains("left-panel-collapsed"),
      );
    });
    on(inspectorToggle, "click", function () {
      setPanelCollapsed(
        "right",
        !document.body.classList.contains("right-panel-collapsed"),
      );
    });

    on(document.getElementById("bldPhoneEdit"), "click", function () {
      setPanelCollapsed("left", true, false);
      setPanelCollapsed("right", !document.body.classList.contains("right-panel-collapsed"), false);
    });
    on(document.getElementById("builderRail"), "click", function (event) {
      if (!phoneEditor()) return;
      var button = event.target.closest("[data-rail-tab]");
      if (!button) return;
      if (button.dataset.railTab !== "layers") setPanelCollapsed("right", true, false);
      if (!["pages", "add"].includes(button.dataset.railTab)) setPanelCollapsed("left", true, false);
    });
    compactViewport.addEventListener("change", function () {
      if (!document.body.classList.contains("bld-easy")) return;
      setPanelCollapsed("left", true, false);
      setPanelCollapsed("right", true, false);
      if (phoneEditor() && builderReady) editor.setDevice("Mobile");
    });
    function closePhonePanels() {
      if (!phoneEditor()) return;
      setPanelCollapsed("left", true, false);
      setPanelCollapsed("right", true, false);
    }
    // The shell is initialised before GrapesJS is created.
    setTimeout(function () {
      if (!editor) return;
      editor.on("smm:page-changed", closePhonePanels);
      editor.on("component:selected smm:focus-edit-panel", function () {
        if (phoneEditor() && !_isLoading) setPanelCollapsed("left", true, false);
      });
    }, 0);
    if (window.innerWidth <= 1100) {
      setPanelCollapsed("left", true, false);
      setPanelCollapsed("right", true, false);
    } else {
      // Remember each admin's preferred panel layout between visits.
      try {
        ["left", "right"].forEach(function (side) {
          var saved = window.localStorage.getItem(
            "royalpanel.builder." + side + "-collapsed",
          );
          if (saved === "1") setPanelCollapsed(side, true, false);
          if (saved === "0") setPanelCollapsed(side, false, false);
        });
      } catch (error) {
        // Storage is optional; the default layout stays.
      }
    }

    if (window.innerWidth <= 1280) setPanelCollapsed("right", true, false);
    var previousPanelWidth = window.innerWidth;
    function adaptPanelsToWidth() {
      var width = window.innerWidth;
      [ { side: "left", boundary: 1100 }, { side: "right", boundary: 1280 } ].forEach(function (panel) {
        if (width <= panel.boundary && previousPanelWidth > panel.boundary) {
          // Keep the controls visible while someone is editing a selection.
          if (panel.side !== "right" || !editor || !editor.getSelected()) {
            setPanelCollapsed(panel.side, true, false);
          }
        } else if (width > panel.boundary && previousPanelWidth <= panel.boundary) {
          var collapsed = false;
          try { collapsed = localStorage.getItem("royalpanel.builder." + panel.side + "-collapsed") === "1"; } catch (error) {}
          setPanelCollapsed(panel.side, collapsed, false);
        }
      });
      previousPanelWidth = width;
    }
    window.addEventListener("resize", adaptPanelsToWidth);
    on(document.getElementById("bldInspectorClose"), "click", function () {
      setPanelCollapsed("right", true, false);
      if (inspectorToggle) inspectorToggle.focus();
    });

    on(previewToggle, "click", function () {
      var enabled = !document.body.classList.contains("is-preview-mode");
      document.body.classList.toggle("is-preview-mode", enabled);
      previewToggle.setAttribute("aria-pressed", enabled ? "true" : "false");
      var label = previewToggle.querySelector("span");
      var icon = previewToggle.querySelector("i");
      if (label) label.textContent = enabled ? "Back to editor" : "Preview";
      if (icon) {
        icon.className = enabled
          ? "fa-solid fa-arrow-left"
          : "fa-regular fa-eye";
      }
      scheduleCanvasGeometryRefresh();
      // Refresh canvas chrome: ghost outlines only show while editing.
      if (editorReady) injectCanvasStyles();
      if (editorReady) updateHiddenDeviceBanner();
    });

    on(quickGuideToggle, "click", function () {
      var collapsed = quickGuide.classList.toggle("is-collapsed");
      quickGuideToggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
    });

    on(guideAdd, "click", function () {
      var library = document.getElementById("bldContentLibrary");
      var navigator = document.getElementById("bldPageNavigator");
      if (library) library.hidden = false;
      if (navigator) navigator.hidden = true;
      setPanelCollapsed("left", false);
      var search = document.getElementById("blockSearch");
      if (search) search.focus();
    });
    on(guideDismiss, "click", function () {
      if (canvasGuide) canvasGuide.hidden = true;
      try {
        window.localStorage.setItem("royalpanel.builder.canvas-tip.v1", "1");
      } catch (error) {
        // Storage is optional; dismissing still works for this session.
      }
    });
    try {
      if (
        canvasGuide &&
        window.localStorage.getItem("royalpanel.builder.canvas-tip.v1") === "1"
      ) {
        canvasGuide.hidden = true;
      }
    } catch (error) {
      // Ignore storage restrictions.
    }

    on(welcomeStart, "click", function () {
      closeBuilderModal(welcome);
      rememberWelcomeGuide();
    });

    on(helpButton, "click", function () {
      openHelpDrawer();
    });
    on(showWelcomeButton, "click", function () {
      var shortcuts = document.getElementById("bldShortcutsModal");
      closeBuilderModal(shortcuts);
      closeHelpDrawer();
      showWelcomeGuide();
    });
  })();

  // -- Help drawer -----
  function openHelpDrawer() {
    var drawer = document.getElementById("bldHelpDrawer");
    if (!drawer) return;
    drawer.classList.add("is-open");
    drawer.setAttribute("aria-hidden", "false");
    var search = document.getElementById("bldHelpSearch");
    if (search) {
      setTimeout(function () {
        search.focus();
      }, 220);
    }
  }

  function closeHelpDrawer() {
    var drawer = document.getElementById("bldHelpDrawer");
    if (!drawer) return;
    drawer.classList.remove("is-open");
    drawer.setAttribute("aria-hidden", "true");
  }

  (function setupHelpDrawer() {
    var drawer = document.getElementById("bldHelpDrawer");
    if (!drawer) return;
    var close = document.getElementById("bldHelpClose");
    var search = document.getElementById("bldHelpSearch");
    var list = document.getElementById("bldHelpList");
    var empty = document.getElementById("bldHelpEmpty");
    var shortcutsButton = document.getElementById("bldHelpShortcuts");
    var welcomeButton = document.getElementById("bldHelpWelcome");

    on(close, "click", closeHelpDrawer);

    on(shortcutsButton, "click", function () {
      var shortcuts = document.getElementById("bldShortcutsModal");
      var closeButton = document.getElementById("bldShortcutsClose");
      closeHelpDrawer();
      openBuilderModal(shortcuts, closeButton);
    });

    on(welcomeButton, "click", function () {
      closeHelpDrawer();
      showWelcomeGuide();
    });

    // Round 3 / F2: bring back every dismissed tip. Only tip-related keys
    // are cleared - saved sections, panel layout and editor preferences are
    // never touched.
    on($("#bldShowTipsAgain"), "click", function () {
      var removed = 0;
      try {
        var keys = [];
        for (var i = 0; i < window.localStorage.length; i++) {
          var key = window.localStorage.key(i);
          if (!key) continue;
          if (
            key.indexOf("royalpanel.builder.nudge") === 0 ||
            key.indexOf("royalpanel.builder.tip") === 0 ||
            key === "royalpanel.builder.welcome.v1"
          ) {
            keys.push(key);
          }
        }
        keys.forEach(function (key) {
          window.localStorage.removeItem(key);
          removed += 1;
        });
      } catch (error) {
        // Storage is optional; tips simply stay dismissed.
      }
      closeHelpDrawer();
      toast(
        removed
          ? "Tips are back on. " +
              removed +
              " dismissed tip" +
              (removed === 1 ? "" : "s") +
              " will show again."
          : "Tips are back on - nothing was dismissed yet.",
        "success",
        3600,
      );
      setTimeout(showWelcomeGuide, 250);
    });

    on(document.getElementById("bldHelpTour"), "click", function () {
      closeHelpDrawer();
      setTimeout(startSpotlightTour, 120);
    });

    on(search, "input", function () {
      if (!list) return;
      var q = String(search.value || "")
        .trim()
        .toLowerCase();
      var visible = 0;
      $$(".bld-help-item", list).forEach(function (item) {
        var haystack = (
          (item.textContent || "") +
          " " +
          (item.getAttribute("data-help-keys") || "")
        ).toLowerCase();
        var match = !q || haystack.indexOf(q) !== -1;
        item.hidden = !match;
        if (match) visible += 1;
      });
      if (empty) empty.hidden = visible > 0;
      var videos = document.getElementById("bldHelpVideos");
      if (videos) videos.hidden = q.length > 0;
    });
  })();

  // -- Help videos: the player is enabled server-side once a clip exists;
  // this only catches real playback failures as a safety net. -----
  (function setupHelpVideos() {
    $$(".bld-help-video").forEach(function (card) {
      var video = card.querySelector("video");
      if (!video) return;
      on(video, "error", function () {
        var missing = card.querySelector(".bld-help-video__missing");
        video.hidden = true;
        if (missing) missing.hidden = false;
      });
    });
  })();

  (function setupEditorAppearance() {
    var biggerBtn = document.getElementById("tbBiggerText");
    var themeBtn = document.getElementById("tbThemeToggle");
    var themeIcon = document.getElementById("tbThemeToggleIcon");
    var bigOn = false;
    var savedLight = null;
    var lightOn = false;
    try {
      bigOn = window.localStorage.getItem("royalpanel.builder.bigtext") === "1";
      savedLight = window.localStorage.getItem(
        "royalpanel.builder.lightchrome",
      );
    } catch (error) {
      // Storage is optional.
    }
    // Round 3 / V4: first visit follows the operating system and falls back
    // to the light, paper-like editor; an explicit choice always wins.
    if (savedLight === "1") {
      lightOn = true;
    } else if (savedLight === "0") {
      lightOn = false;
    } else {
      lightOn = !(
        window.matchMedia &&
        window.matchMedia("(prefers-color-scheme: dark)").matches
      );
    }
    function syncThemeToggle() {
      document.body.classList.toggle("bld-chrome-light", lightOn);
      if (themeBtn) {
        themeBtn.setAttribute("aria-pressed", lightOn ? "true" : "false");
        themeBtn.title = lightOn
          ? "Switch to the dark editor"
          : "Switch to the light editor";
      }
      if (themeIcon) {
        themeIcon.className = lightOn
          ? "fa-regular fa-moon"
          : "fa-regular fa-sun";
      }
    }
    function sync() {
      document.body.classList.toggle("bld-text-large", bigOn);
      if (biggerBtn) biggerBtn.setAttribute("aria-pressed", bigOn ? "true" : "false");
      syncThemeToggle();
    }
    sync();
    // Until the administrator makes an explicit choice, follow OS changes.
    try {
      if (window.matchMedia) {
        var osQuery = window.matchMedia("(prefers-color-scheme: dark)");
        var onOsChange = function (event) {
          if (savedLight === null) {
            lightOn = !event.matches;
            syncThemeToggle();
          }
        };
        if (typeof osQuery.addEventListener === "function") {
          osQuery.addEventListener("change", onOsChange);
        } else if (typeof osQuery.addListener === "function") {
          osQuery.addListener(onOsChange);
        }
      }
    } catch (error) {
      // OS preference watching is best-effort.
    }
    on(biggerBtn, "click", function () {
      bigOn = !bigOn;
      try {
        window.localStorage.setItem("royalpanel.builder.bigtext", bigOn ? "1" : "0");
      } catch (error) {}
      sync();
      toast(
        I18N.t(
          bigOn ? "chrome.biggerOn" : "chrome.biggerOff",
          bigOn ? "Bigger editor text on." : "Bigger editor text off.",
        ),
        "info",
        1800,
      );
    });
    on(themeBtn, "click", function () {
      lightOn = !lightOn;
      savedLight = lightOn ? "1" : "0";
      try {
        window.localStorage.setItem(
          "royalpanel.builder.lightchrome",
          savedLight,
        );
      } catch (error) {}
      syncThemeToggle();
      toast(
        I18N.t(
          lightOn ? "chrome.lightOn" : "chrome.lightOff",
          lightOn ? "Light editor theme on." : "Dark editor theme on.",
        ),
        "info",
        1800,
      );
    });
  })();

  // -- Guided spotlight tour (points at the real interface) -----
  var _spotlightTimer = null;

  function stopSpotlight() {
    clearTimeout(_spotlightTimer);
    var overlay = document.getElementById("bldSpotlight");
    if (overlay) {
      overlay.hidden = true;
      overlay.setAttribute("aria-hidden", "true");
    }
  }

  function isSpotlightOpen() {
    var overlay = document.getElementById("bldSpotlight");
    return Boolean(overlay && !overlay.hidden);
  }

  function startSpotlightTour() {
    var overlay = document.getElementById("bldSpotlight");
    var hole = document.getElementById("bldSpotlightHole");
    var tip = document.getElementById("bldSpotlightTip");
    var titleEl = document.getElementById("bldSpotlightTitle");
    var textEl = document.getElementById("bldSpotlightText");
    var nextBtn = document.getElementById("bldSpotlightNext");
    var skipBtn = document.getElementById("bldSpotlightSkip");
    var backBtn = document.getElementById("bldSpotlightBack");
    if (!overlay || !hole || !tip) return;

    var steps = [
      {
        target: function () {
          return document.getElementById("tbPageSelect");
        },
        title: "Step 1 of 3 - Pick a page",
        text: "Choose which page of your website you want to work on. The dot next to the name shows whether it is already live.",
      },
      {
        target: function () {
          return document.querySelector(".canvas-frame");
        },
        title: "Step 2 of 3 - Click anything to edit",
        text: "Click any text, picture or button right on the preview. The Edit panel opens on the right with plain-language controls.",
      },
      {
        target: function () {
          return document.getElementById("tbPublish");
        },
        title: "Step 3 of 3 - Go live when ready",
        text: "This is the only button that changes your public website. You always get a review screen first.",
      },
    ];

    var index = 0;
    overlay.hidden = false;
    overlay.setAttribute("aria-hidden", "false");

    function positionStep() {
      var step = steps[index];
      var target = step.target();
      if (titleEl) titleEl.textContent = step.title;
      if (textEl) textEl.textContent = step.text;
      if (backBtn) backBtn.hidden = index === 0;
      if (nextBtn) {
        nextBtn.textContent = index === steps.length - 1 ? "Done" : "Next";
      }
      if (!target) return;
      var rect = target.getBoundingClientRect();
      var pad = 6;
      hole.style.left = rect.left - pad + "px";
      hole.style.top = rect.top - pad + "px";
      hole.style.width = rect.width + pad * 2 + "px";
      hole.style.height = rect.height + pad * 2 + "px";

      var tipWidth = 280;
      var tipLeft = Math.max(
        8,
        Math.min(
          rect.left + rect.width / 2 - tipWidth / 2,
          window.innerWidth - tipWidth - 8,
        ),
      );
      var tipTop = rect.bottom + 14;
      tip.style.width = tipWidth + "px";
      tip.style.left = Math.round(tipLeft) + "px";
      if (tipTop + 150 > window.innerHeight) {
        tipTop = Math.max(8, rect.top - 160);
      }
      tip.style.top = Math.round(tipTop) + "px";
    }

    function advance() {
      index += 1;
      if (index >= steps.length) {
        stopSpotlight();
        toast("You are ready to go. Have fun building!", "success", 3000);
        return;
      }
      positionStep();
    }

    function goBack() {
      if (index === 0) return;
      index -= 1;
      positionStep();
    }

    // Assign (not add) handlers so replaying the tour never stacks duplicates.
    if (nextBtn) nextBtn.onclick = advance;
    if (backBtn) backBtn.onclick = goBack;
    if (skipBtn) skipBtn.onclick = stopSpotlight;

    positionStep();
    if (nextBtn && typeof nextBtn.focus === "function") nextBtn.focus();
  }

  (function setupWelcomeTour() {
    var tourButton = document.getElementById("bldWelcomeTour");
    var welcome = document.getElementById("bldWelcomeModal");
    on(tourButton, "click", function () {
      closeBuilderModal(welcome);
      rememberWelcomeGuide();
      setTimeout(startSpotlightTour, 120);
    });
  })();

  // -- Initialise GrapesJS -----
  var pluginList = [];
  if (typeof window.smmBlocksPlugin === "function") {
    grapesjs.plugins.add("smmBlocksPlugin", window.smmBlocksPlugin);
    pluginList.push("smmBlocksPlugin");
  } else {
    console.warn(
      "[builder] smmBlocksPlugin not loaded - blocks panel will be empty.",
    );
  }

  var editor = grapesjs.init({
    container: "#gjs-editor",
    height: "100%",
    width: "auto",
    fromElement: false,
    // GrapesJS draws its hover/selection highlight and the padding/margin
    // "offset" boxes as rectangles in a PARENT overlay positioned with the
    // editor's internal zoom. The builder instead fits each device to the
    // viewport with a CSS transform: scale() on the iframe (see
    // updateCanvasScale) while that zoom stays 1, so every parent overlay box
    // lands at unscaled coordinates and drifts off the real element. The
    // builder renders its own correctly-scaled outlines inside the iframe
    // (.gjs-hovered / .gjs-selected) and shows spacing numerically in the Edit
    // panel, so the parent highlighter is hidden (builder.css) and the offset
    // boxes are disabled here.
    showOffsets: false,
    noticeOnUnload: false,

    // Layers panel: drag-sorting is allowed only for custom blocks — a layer
    // row renders its move handle only when the component has draggable: true,
    // which component:mount grants to custom blocks alone (see smm-blocks.js).
    layerManager: { sortable: true },

    storageManager: false,

    deviceManager: {
      devices: [
        { name: "Desktop", width: "1280px", widthMedia: "1280px" },
        { name: "Tablet", width: "768px", widthMedia: "768px" },
        { name: "Mobile", width: "375px", widthMedia: "375px" },
      ],
    },

    panels: { defaults: [] },

    canvas: {
      styles: [
        // Match header.twig. Do not load the theme-local bootstrap.css because
        // its grid, container, and modal rules are commented out.
        SITE_URL + "assets/css/bootstrap.min.css",
        SITE_URL + THEME_ASSET_BASE + "css/header.css",
        SITE_URL + "assets/css/fontawesome-all.min.css",
      ],
      customStyle: [
        "html, body { min-height: 100%; }",
        "body.bld-canvas-dragging { overflow-anchor: none; scroll-behavior: auto !important; }",
        "body.bld-canvas-dragging #bld-hover-chip { visibility: hidden !important; }",
        "body {",
        "  margin: 0;",
        "  background: var(--primary-bg, #020204);",
        "  color: var(--text-primary, #f0f0f0);",
        '  font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;',
        "}",
      ].join("\n"),
    },

    styleManager: {
      sectors: [
        {
          name: "Dimension",
          open: false,
          properties: [
            "width",
            "height",
            "max-width",
            "min-height",
            "margin",
            "padding",
          ],
        },
        {
          name: "Typography",
          open: false,
          properties: [
            "font-family",
            "font-size",
            "font-weight",
            "letter-spacing",
            "color",
            "line-height",
            "text-align",
            "text-decoration",
            "text-shadow",
          ],
        },
        {
          name: "Background",
          open: false,
          properties: [
            "background-color",
            "background-image",
            "background-repeat",
            "background-position",
            "background-size",
          ],
        },
        {
          name: "Border",
          open: false,
          properties: ["border-radius", "border", "box-shadow"],
        },
        {
          name: "Layout",
          open: false,
          properties: [
            "display",
            "flex-direction",
            "justify-content",
            "align-items",
            "flex-wrap",
            "gap",
            "overflow",
          ],
        },
      ],
    },

    // A ready-made section stamps ~130 attribute/class changes while it is
    // built (one per node, twice). The stack must hold many inserts, so keep a
    // deep history; the stamping itself is removed from the history by
    // UndoManager.skip below.
    undoManager: { maximumStackLength: 6000 },

    plugins: pluginList,
    pluginsOpts: {
      smmBlocksPlugin: {
        blockPolicies: BUILDER_BLOCK_POLICIES,
        // Registered drop slots per page (Step 8 Action C): a drop target
        // must be a data-bld-key section registered for the active page.
        sectionsByPage: BUILDER_SECTIONS,
        // Request ownership getters (Step 8 Action B / Step 14 Action C):
        // late block-data responses compare these before mutating.
        getCurrentPage: function () {
          return activePage;
        },
        getLoadGeneration: function () {
          return loadGeneration;
        },
        notify: function (message) {
          toast(message, "error", 5000);
        },
        withPreviewMutation: function (callback) {
          isHydratingPreview = true;
          try {
            callback();
          } finally {
            isHydratingPreview = false;
          }
        },
        ensureStableInstance: function (component, forceNew) {
          // Stamping the tree (data attributes + stable CSS class on every
          // node) is bookkeeping, not a user edit. Without skip() one section
          // insert would push ~130 records and fill the undo stack, making the
          // previous insert impossible to undo.
          var undoManager =
            (editor && editor.UndoManager) ||
            (component && component.em && component.em.UndoManager);
          var result;

          function stamp() {
            var attrs = component.getAttributes ? component.getAttributes() : {};
            var instance = attrs["data-bld-instance"];
            var previousInstance = instance;

            if (
              forceNew ||
              !/^bld-[a-z0-9-]{8,64}$/.test(String(instance || ""))
            ) {
              instance = (function () {
                var uuid =
                  window.crypto && typeof window.crypto.randomUUID === "function"
                    ? window.crypto.randomUUID()
                    : Date.now().toString(36) +
                      "-" +
                      Math.random().toString(36).slice(2);
                return "bld-" + uuid.toLowerCase();
              })();
            }

            component.addAttributes({
              "data-bld-origin": "custom",
              "data-bld-instance": instance,
            });

            var stableClass = "bld-i-" + instance;
            var classes = component.getClasses ? component.getClasses() : [];
            classes.forEach(function (className) {
              if (
                /^bld-i-bld-[a-z0-9-]{8,64}$/.test(String(className)) &&
                className !== stableClass &&
                typeof component.removeClass === "function"
              ) {
                component.removeClass(className);
              }
            });
            if (classes.indexOf(stableClass) === -1) {
              component.addClass(stableClass);
            }

            // Loaded components keep their design in stable class rules,
            // rather than getStyle(). Copy those rules when cloning the tree.
            if (forceNew && previousInstance && editor && editor.Css) {
              var previousClass = "bld-i-" + previousInstance;
              editor.Css.getAll().models.slice().forEach(function (rule) {
                var selectors = rule.get("selectors").models;
                if (selectors.length !== 1 || selectors[0].get("name") !== previousClass) return;
                editor.Css.setRule("." + stableClass, Object.assign({}, rule.getStyle()), {
                  state: rule.get("state") || "",
                  atRuleType: rule.get("atRuleType") || "",
                  mediaText: rule.get("mediaText") || "",
                });
              });
            }

            result = instance;
          }

          if (undoManager && typeof undoManager.skip === "function") {
            undoManager.skip(stamp);
          } else {
            stamp();
          }
          return result;
        },
        allowedProps: bootstrap.builderAllowedProps || [],
      },
    },
  });

  // Editor readiness guard
  var editorReady = false;
  var _activePreviewMode = "auth";
  // A page is only "ready" once preview, registered sections, overrides and
  // stylesheet setup have all succeeded. The hidden loader alone is not
  // readiness (Step 13).
  var builderReady = false;

  var _pendingComponents = null;
  var _pendingStyles = null;
  var _loadHandlerInstalled = false;

  function safeSetComponents(components) {
    if (!editor || !editorReady) {
      _pendingComponents = components;
      if (!_loadHandlerInstalled) {
        _loadHandlerInstalled = true;
        editor.once("load", function () {
          editorReady = true;
          if (_pendingComponents !== null) {
            try {
              editor.setComponents(_pendingComponents);
            } catch (e) {
              console.error("[builder] queued setComponents failed:", e);
            }
            _pendingComponents = null;
          }
          if (_pendingStyles !== null) {
            try {
              editor.setStyle(_pendingStyles);
            } catch (e) {
              console.error("[builder] queued setStyle failed:", e);
            }
            _pendingStyles = null;
          }
        });
      }
      return;
    }
    try {
      editor.setComponents(components);
    } catch (e) {
      console.error("[builder] setComponents failed:", e);
    }
  }

  // Live GrapesJS models must never be handed back into setComponents():
  // the editor serializes them through toJSON while the same models are
  // still attached, which overflows the stack. Every restore snapshot is
  // therefore captured as a detached deep copy (audit Step 27).
  function snapshotComponentsDeep(components) {
    try {
      return JSON.parse(JSON.stringify(components || []));
    } catch (error) {
      console.error("[builder] component snapshot failed:", error);
      return null;
    }
  }

  function snapshotStylesDeep(styles) {
    try {
      return JSON.parse(JSON.stringify(styles || []));
    } catch (error) {
      return [];
    }
  }

  function safeSetStyle(styles) {
    if (!editor || !editorReady) {
      // _pendingStyles will be drained by the load handler in safeSetComponents.
      // Do NOT install a second editor.once("load") handler here — it competes
      // with safeSetComponents' handler and one will be silently dropped by GrapesJS.
      _pendingStyles = styles;
      if (!_loadHandlerInstalled) {
        // Ensure safeSetComponents' handler is registered even when styles arrive first.
        _loadHandlerInstalled = true;
        editor.once("load", function () {
          editorReady = true;
          if (_pendingComponents !== null) {
            try {
              editor.setComponents(_pendingComponents);
            } catch (e) {
              console.error("[builder] queued setComponents failed:", e);
            }
            _pendingComponents = null;
          }
          if (_pendingStyles !== null) {
            try {
              editor.setStyle(_pendingStyles);
            } catch (e) {
              console.error("[builder] queued setStyle failed:", e);
            }
            _pendingStyles = null;
          }
        });
      }
      return;
    }
    try {
      editor.setStyle(styles);
    } catch (e) {
      console.error("[builder] setStyle failed:", e);
    }
  }

  // Expose for debugging
  window._builder = editor;

  // Deep-click targeting: when user clicks inside the canvas,
  // select the innermost GrapesJS component at the click coordinates
  editor.on("load canvas:frame:load smm:page-loaded", function () {
    var canvasDoc = editor.Canvas.getDocument();
    if (!canvasDoc) return;
    if (canvasDoc.documentElement.dataset.bldClickSelectBound === "1") return;
    canvasDoc.documentElement.dataset.bldClickSelectBound = "1";
    installInertCanvasGuards(canvasDoc);
    canvasDoc.addEventListener(
      "click",
      function (e) {
        if (document.body.classList.contains("is-preview-mode")) return;
        if (e.target.closest && e.target.closest(".bld-insert-line,.bld-hover-chip,.builder-action-overlay,.builder-drag-handle")) return;
        if (
          e.target === canvasDoc.body ||
          e.target === canvasDoc.documentElement
        )
          return;
        var el = e.target;
        // The newly mounted view can miss GrapesJS's first selection event
        // after a page switch. Resolve registered theme nodes against the
        // live model tree and their exact rendered element.
        var registeredEl = el.closest && el.closest("[data-bld-node]");
        if (registeredEl) {
          var nodeId = registeredEl.getAttribute("data-bld-node");
          var matches = editor.DomComponents.getWrapper().find("[data-bld-node]");
          for (var nodeIndex = 0; nodeIndex < matches.length; nodeIndex++) {
            var node = matches[nodeIndex];
            var nodeAttrs = node.getAttributes();
            if (nodeAttrs["data-bld-origin"] === "base" &&
                nodeAttrs["data-bld-node"] === nodeId &&
                node.getEl() === registeredEl) {
              editor.select(node);
              return;
            }
          }
        }
        // Walk up from the clicked DOM element to find the nearest GrapesJS component
        var deepest = null;
        while (el && el !== canvasDoc.body) {
          // Fallback: check if GrapesJS has a component for this element
          var gjsId = el.getAttribute && (el.getAttribute("data-gjs-id") || el.id);
          if (gjsId) {
            var byId = editor.DomComponents.getById(gjsId);
            if (byId && byId.getEl() === el) {
              deepest = byId;
              break;
            }
          }
          el = el.parentElement;
        }
        if (deepest) {
          var dAttrs = deepest.getAttributes ? deepest.getAttributes() : {};
          // Don't override selection if clicking on a registered base node (already handled)
          if (!dAttrs["data-bld-node"]) {
            editor.select(deepest);
          }
        }
      },
      true,
    );
  });

  function markCustomComponentsRecursively(component) {
    if (!component) return;
    var attrs = component.getAttributes() || {};
    if (!attrs["data-bld-origin"]) {
      component.addAttributes({ "data-bld-origin": "custom" });
    }
    var children = component.components();
    children.forEach(markCustomComponentsRecursively);
  }

  // Deep-clean components for the layout renderer (strips GrapesJS internal keys)
  var SAVED_COMPONENT_PROPS = Array.isArray(bootstrap.builderAllowedProps)
    ? bootstrap.builderAllowedProps.slice()
    : [];
  // Data-list blocks render live database rows in the builder and on the
  // storefront; their saved children are preview-only and must not be stored
  // or counted against the component budget.
  var DYNAMIC_PREVIEW_BLOCKS = Array.isArray(
    bootstrap.builderDynamicPreviewBlocks,
  )
    ? bootstrap.builderDynamicPreviewBlocks.map(String)
    : [];

  function isDynamicPreviewBlockId(value) {
    if (!value) return false;
    return DYNAMIC_PREVIEW_BLOCKS.indexOf(String(value)) !== -1;
  }

  function collectComponentProps(componentJson) {
    var props = {};
    var attrs = componentJson.attributes || {};

    SAVED_COMPONENT_PROPS.forEach(function (name) {
      var value;
      if (Object.prototype.hasOwnProperty.call(componentJson, name)) {
        value = componentJson[name];
      } else if (Object.prototype.hasOwnProperty.call(attrs, name)) {
        value = attrs[name];
      }

      if (value !== undefined && value !== null && value !== "") {
        props[name] = value;
      }
    });

    return props;
  }

  function cleanComponent(c) {
    if (!c || typeof c !== "object") {
      return null;
    }

    var attrs = Object.assign({}, c.attributes || {});
    var serializedClasses = componentClassString(c);
    if (serializedClasses) {
      attrs.class = [attrs.class || "", serializedClasses]
        .filter(Boolean)
        .join(" ")
        .trim();
    }
    var className = attrs.class || "";
    if (
      className.indexOf("empty-canvas-placeholder") !== -1 ||
      className.indexOf("builder-action-overlay") !== -1 ||
      className.indexOf("builder-drag-handle") !== -1 ||
      className.indexOf("bld-style-drip") !== -1 ||
      className.indexOf("bld-insert-line") !== -1 ||
      className.indexOf("bld-layer-drop-indicator") !== -1
    ) {
      return null;
    }

    var isSection =
      c.type === "bld-section" || attrs["data-bld-type"] === "section";

    // For non-section elements, discard them if they aren't marked as custom
    if (!isSection && attrs["data-bld-origin"] !== "custom") {
      return null;
    }

    delete attrs["data-bld-loaded"];
    delete attrs["data-bld-hydrated"];
    delete attrs["data-gjs-highlightable"];
    delete attrs["data-gjs-selectable"];
    delete attrs["data-gjs-removable"];
    delete attrs["data-gjs-draggable"];
    delete attrs["data-gjs-droppable"];
    delete attrs["data-gjs-copyable"];

    var next = {
      type: c.type || undefined,
      tagName: c.tagName || undefined,
      attributes: attrs,
      style: c.style || undefined,
      content: c.content || undefined,
      props: collectComponentProps(c),
      components: [],
    };

    Object.keys(next.props || {}).forEach(function (name) {
      delete next.attributes[name];
    });

    // GrapesJS Component.toJSON() returns `components` as a live Backbone
    // Collection, not an Array. Normalize both shapes to an Array of plain
    // JSON objects before recursing; otherwise every nested child is
    // silently dropped from the saved layout.
    var rawChildren = [];
    if (Array.isArray(c.components)) {
      rawChildren = c.components;
    } else if (
      c.components &&
      typeof c.components.map === "function"
    ) {
      rawChildren = c.components.map(function (child) {
        return child && typeof child.toJSON === "function"
          ? child.toJSON()
          : child;
      });
    }
    // Preview-only rows of a live data block are never rendered from saved
    // data (the server passes empty children), so keep the layout small.
    if (isDynamicPreviewBlockId(attrs["data-bld-block-id"] || c.type)) {
      rawChildren = [];
    }
    next.components = rawChildren.map(cleanComponent).filter(Boolean);

    Object.keys(next).forEach(function (key) {
      if (key === "props" || key === "components") {
        return;
      }
      if (
        next[key] === undefined ||
        next[key] === null ||
        (Array.isArray(next[key]) && next[key].length === 0) ||
        (typeof next[key] === "object" &&
          !Array.isArray(next[key]) &&
          Object.keys(next[key]).length === 0)
      ) {
        delete next[key];
      }
    });

    return next;
  }

  // -- Version preview (Restore points) -----
  // Shows a published restore point on the canvas WITHOUT touching the saved
  // draft. Editing and saving are paused until the user exits or restores.
  var versionPreview = null;

  function setPreviewPaused(paused) {
    ["tbSave", "tbPublish"].forEach(function (id) {
      var button = document.getElementById(id);
      if (button) button.disabled = paused;
    });
    document.body.classList.toggle("builder-version-preview", paused);
    $$(".builder-rail, .builder-panel, .builder-topbar, .canvas-frame").forEach(function (element) {
      element.inert = paused;
    });
    if (paused) document.getElementById("bldVersionPreviewExit").focus({ preventScroll: true });
  }

  function showVersionPreviewBanner(version) {
    var banner = document.getElementById("bldVersionPreviewBanner");
    var label = document.getElementById("bldVersionPreviewLabel");
    if (label) {
      label.textContent =
        I18N.t("version.previewing", "Previewing restore point") +
        " " +
        version;
    }
    if (banner) banner.hidden = false;
    setPreviewPaused(true);
  }

  function exitVersionPreview(loadDraft) {
    if (!versionPreview) return;
    if (loadDraft) {
      // Keep the preview state (and read-only lock) until the draft has
      // actually loaded, so a failed reload cannot leave the UI claiming
      // "back on your current draft" while the canvas shows the old version.
      loadPageContent(activePage, true)
        .then(function (result) {
          if (result && result.stale) return;
          versionPreview = null;
          var banner = document.getElementById("bldVersionPreviewBanner");
          if (banner) banner.hidden = true;
          setPreviewPaused(false);
          toast(
            I18N.t("version.backToDraft", "Back on your current draft."),
            "info",
            2600,
          );
        })
        .catch(function () {
          // Stay in preview mode; the load error was already surfaced by
          // loadPageContent's own error handler.
          toast(
            "Could not return to your draft. Check your connection and try again.",
            "error",
            5200,
          );
        });
      return;
    }
    versionPreview = null;
    var banner = document.getElementById("bldVersionPreviewBanner");
    if (banner) banner.hidden = true;
    setPreviewPaused(false);
  }

  // Round 3 / F1: put a saved draft layout back (used by the restore-point
  // Undo). expected_checksum uses the latest saved checksum so a concurrent
  // change still fails loudly instead of being overwritten.
  function reSaveDraftLayout(page, layout, restoredChecksum) {
    if (currentPage() !== page || guidedWorkspaceBusy() || stateFor(page).dirty ||
        stateFor(page).savedChecksum !== restoredChecksum) {
      toast("The draft changed or another page is open. Undo is no longer available.", "info");
      return;
    }
    setBuilderBusy(true);
    var body = Object.assign({}, layout || {});
    var current = stateFor(page).savedChecksum;
    if (current) body.expected_checksum = current;
    requestBuilderJson(getEndpoints(page).save, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": CSRF,
      },
      credentials: "same-origin",
      body: JSON.stringify(body),
    })
      .then(function (res) {
        if (!res || res.success !== true) {
          throw new Error(
            (res && res.message) || "Could not undo the restore.",
          );
        }
        var st = stateFor(page);
        if (res.checksum) {
          st.savedChecksum = res.checksum;
          st.loadedChecksum = res.checksum;
        }
        st.loadedStatus = "draft";
        updatePageStateBadge(page);
        toast("Undone: your previous draft is back.", "success", 2800);
        return loadPageContent(page, true);
      })
      .catch(function (error) {
        toast(
          (error && error.message) || "Could not undo the restore.",
          "error",
          5200,
        );
      }).finally(function () { setBuilderBusy(false); });
  }

  function restoreVersionToDraft(selectedVersion) {
    setBuilderBusy(true);
    var page = normalizePageSlug(currentPage());
    var restorePayload = { version: selectedVersion };
    var restoreState = stateFor(page);
    // The restore overwrites the draft; keep a copy of the draft row we
    // are about to replace so Undo can put it back.
    var draftBackup = null;
    var beforeRestore = versionPreview ? Promise.resolve() : saveDraft({ silent: true });
    return beforeRestore.then(function () {
      if (restoreState.savedChecksum) restorePayload.expected_checksum = restoreState.savedChecksum;
      return requestBuilderJson(getEndpoints(page).load, {
        method: "GET",
        headers: { "X-CSRF-Token": CSRF },
        credentials: "same-origin",
      });
    })
      .then(function (loadRes) {
        draftBackup =
          loadRes && loadRes.data && loadRes.data.layout
            ? loadRes.data.layout
            : null;
      })
      .then(function () {
        return requestBuilderJson(getEndpoints(page).restoreVersion, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify(restorePayload),
        });
      })
      .then(function (restoreRes) {
        if (!restoreRes || restoreRes.success !== true) {
          throw new Error(
            (restoreRes && restoreRes.message) ||
              "That restore point could not be restored.",
          );
        }
        versionPreview = null;
        var banner = document.getElementById("bldVersionPreviewBanner");
        if (banner) banner.hidden = true;
        setPreviewPaused(false);
        toast(
          I18N.t(
            "version.restored",
            "Restore point {version} restored to your draft. Publish it to make it public.",
            { version: selectedVersion },
          ),
          "success",
          8000,
          draftBackup
            ? {
                label: "Undo",
                run: function () {
                  reSaveDraftLayout(page, draftBackup, restoreRes.checksum);
                },
              }
            : undefined,
        );
        clearLocalCopy(page);
        return loadPageContent(page, false).then(function (result) {
          loadPageStatusDots(true).catch(function () {});
          return result;
        });
      })
      .catch(function (error) {
        handleBuilderRequestError(error);
        throw error;
      })
      .finally(function () {
        setBuilderBusy(false);
        if (versionPreview) setPreviewPaused(true);
        toggleAudienceSelect();
      });
  }

  function previewRestorePoint(versionNumber) {
    var page = normalizePageSlug(currentPage());
    // Quietly save current work first so previewing can never lose it.
    setBuilderBusy(true);
    saveDraft({ silent: true })
      .then(function () {
        return requestBuilderJson(
          getEndpoints(page).versionLayout + "&version=" + versionNumber,
          { method: "GET", credentials: "same-origin" },
        );
      })
      .then(function (response) {
        if (!response || response.success !== true || !response.layout) {
          throw new Error(
            (response && response.message) ||
              "That restore point could not be previewed.",
          );
        }
        return loadPreviewHtml(page).then(function (preview) {
          if (currentPage() !== page || activeState().dirty) throw new Error("The page changed. Open this preview again.");
          _isLoading = true;
          var savedState = { savedChecksum: activeState().savedChecksum,
            loadedStatus: activeState().loadedStatus, loadedChecksum: activeState().loadedChecksum };
          resetEditorForPageLoad();
          _activePreviewMode =
            preview.previewMode === "guest" ? "guest" : "auth";
          buildBaseSections(page, preview.html);
          applyLoadedLayoutResponse(
            {
              data: {
                layout: response.layout,
                status: savedState.loadedStatus,
                checksum: savedState.loadedChecksum,
              },
            },
            page,
          );
          Object.assign(stateFor(page), savedState);
          finishEditorPageLoad();
          stateFor(page).dirty = false;
          setStatus("idle");
          updatePageStateBadge(page);
          injectCanvasStyles();
          setTimeout(injectCanvasStyles, 350);
          versionPreview = {
            version: versionNumber,
            publishedAt: response.published_at || "",
          };
        });
      })
      .catch(function (error) {
        handleBuilderRequestError(error);
        toast(
          error && error.message
            ? error.message
            : "That restore point could not be previewed.",
          "error",
          5000,
        );
      }).finally(function () {
        _isLoading = false;
        setBuilderBusy(false);
        if (versionPreview) showVersionPreviewBanner(versionNumber);
      });
  }

  (function setupVersionPreviewBanner() {
    var exitButton = document.getElementById("bldVersionPreviewExit");
    var restoreButton = document.getElementById("bldVersionPreviewRestore");
    on(exitButton, "click", function () {
      exitVersionPreview(true);
    });
    on(restoreButton, "click", function () {
      if (!versionPreview) return;
      var chosen = versionPreview.version;
      confirmDialog({
        eye: "Restore point",
        title: "Restore this version to your draft?",
        body:
          "Version <strong>" +
          chosen +
          "</strong> will replace your current draft for this page. The live site only changes when you publish.",
        okText: "Restore to draft",
        cancelText: "Keep previewing",
      }).then(function (ok) {
        if (ok) restoreVersionToDraft(chosen).catch(function (error) {
          toast(error.message || "Could not restore this version.", "error");
        });
      });
    });
  })();

  // loadFromServer() removed - use loadPageContent() instead

  // Load rendered HTML preview from the server for the current page
  function loadPreviewHtml(pageSlug, signal, requestedAudience) {
    pageSlug = normalizePageSlug(pageSlug || currentPage());
    var url = getEndpoints(pageSlug).preview;
    if (hasAudienceVariants(pageSlug)) {
      url += "&audience=" + encodeURIComponent(
        requestedAudience || previewAudienceForPage(pageSlug),
      );
    }
    if (builderViewAs !== "default") {
      url += "&viewas=" + encodeURIComponent(builderViewAs);
    }
    bldLog("load", "Loading preview HTML for: " + pageSlug);
    return fetch(url, {
      method: "GET",
      headers: { "X-CSRF-Token": CSRF },
      credentials: "same-origin",
      signal: signal || null,
    })
      .then(function (r) {
        if (!r.ok) {
          throw new Error("Preview endpoint returned status " + r.status);
        }
        var ct = r.headers.get("content-type") || "";
        if (ct.indexOf("application/json") === -1) {
          return r.text().then(function (txt) {
            console.error(
              "[builder] Preview returned non-JSON:",
              txt.substring(0, 200),
            );
            throw new Error("Preview returned non-JSON response");
          });
        }
        return r.json();
      })
      .then(function (res) {
        if (!res || res.success === false) {
          var previewError = new Error(
            (res && res.message) || "Preview rendering failed.",
          );
          previewError.code = (res && res.code) || "PREVIEW_FAILED";
          throw previewError;
        }
        return {
          html: res.html || "",
          previewMode: res.previewMode === "guest" ? "guest" : "auth",
        };
      })
      .catch(function (error) {
        console.error("[builder] Preview fetch error:", error);
        throw error;
      });
  }

  function annotateBasePreviewNodes(pageSlug, sectionKey, sourceElement) {
    var pageNodes = BUILDER_BASE_NODES[pageSlug] || {};
    var sectionNodes = pageNodes[sectionKey] || {};

    Object.keys(sectionNodes).forEach(function (nodeId) {
      var def = sectionNodes[nodeId];
      if (!def) return;

      var matches = [];
      if (def.preview_selector === ":scope") {
        matches = [sourceElement];
      } else {
        try {
          matches = Array.prototype.slice.call(
            sourceElement.querySelectorAll(def.preview_selector),
          );
        } catch (error) {
          throw new Error(
            'Invalid base-node selector for "' +
              nodeId +
              '": ' +
              def.preview_selector,
          );
        }
      }

      if (!def.multiple && matches.length !== 1) {
        if (matches.length === 0) {
          if (BLD_DEBUG) {
            console.warn(
              "[builder:base-node] Node '" +
                nodeId +
                "' selector '" +
                def.preview_selector +
                "' matched 0 elements in section '" +
                sectionKey +
                "'. Skipping annotation.",
            );
          }
          return;
        }
        if (matches.length > 1) {
          if (BLD_DEBUG) {
            console.warn(
              "[builder:base-node] Node '" +
                nodeId +
                "' matched " +
                matches.length +
                " elements (expected 1). Using first match only.",
            );
          }
          matches = [matches[0]];
        }
      }

      if (def.multiple && matches.length === 0) {
        return;
      }

      matches.forEach(function (element) {
        var capabilities = BaseNodeUtils.definitionCapabilities(def);
        element.setAttribute("data-bld-node", nodeId);
        element.setAttribute("data-bld-node-label", def.label);
        element.setAttribute(
          "data-bld-node-multiple",
          def.multiple ? "1" : "0",
        );
        element.setAttribute(
          "data-bld-can-content",
          capabilities.content ? "1" : "0",
        );
        element.setAttribute(
          "data-bld-attributes",
          capabilities.attributes.join(","),
        );
      });
    });
  }

  function baseNodeDefinition(page, section, nodeId) {
    return (
      (BUILDER_BASE_NODES[page] &&
        BUILDER_BASE_NODES[page][section] &&
        BUILDER_BASE_NODES[page][section][nodeId]) ||
      null
    );
  }

  function baseNodeComponents(section, nodeId) {
    var wrapper = editor.DomComponents.getWrapper();
    var sectionComponent = wrapper.find(
      '[data-bld-type="section"][data-bld-key="' + section + '"]',
    )[0];
    return sectionComponent
      ? sectionComponent.find('[data-bld-node="' + nodeId + '"]')
      : [];
  }

  function readBaseNodeContent(component) {
    // Prefer live DOM textContent to capture RTE edits; fall back to stored override or model content
    var el = component.getEl ? component.getEl() : null;
    if (el) {
      return String(el.textContent || "");
    }
    var override = component.get("bldBaseContentOverride");
    if (override !== undefined) {
      return String(override);
    }
    return String(component.get("content") || "");
  }

  // Theme (base-node) text must stay plain because the server rejects HTML and
  // Twig markup in base overrides. Normalize in one place so inspector input,
  // canvas RTE edits and the save collector all agree.
  function normalizeBaseNodeText(value) {
    var text = String(value == null ? "" : value);
    text = text.replace(/[<>]/g, "").replace(/\{\{|\}\}|\{%|%\}/g, "");
    if (text.length > 2000) text = text.slice(0, 2000);
    return text;
  }

  function writeBaseNodeContent(component, value) {
    var text = normalizeBaseNodeText(value);
    _isWritingBaseContent = true;
    try {
      component.set("bldBaseContentOverride", text);
      component.components(escapeHtml(text));
    } finally {
      // Defer flag reset to next tick so component:remove handlers can see it
      setTimeout(function () {
        _isWritingBaseContent = false;
      }, 0);
    }
  }

  function syncBaseNodeContentOverride(component) {
    if (!component) return;
    var attrs = component.getAttributes ? component.getAttributes() : {};
    if (attrs["data-bld-origin"] !== "base" || !attrs["data-bld-node"]) return;
    var el = component.getEl ? component.getEl() : null;
    if (!el) return;
    var currentText = normalizeBaseNodeText(el.textContent || "");
    component.set("bldBaseContentOverride", currentText, { silent: true });
  }

  function readBaseNodeAttributes(component, names) {
    var attrs = component.getAttributes ? component.getAttributes() : {};
    var result = {};
    names.forEach(function (name) {
      result[name] = attrs[name] === undefined ? "" : String(attrs[name]);
    });
    return result;
  }

  function buildBaseSections(pageSlug, html) {
    var parser = new DOMParser();
    var doc = parser.parseFromString(html || "", "text/html");
    var registry = BUILDER_SECTIONS[pageSlug] || {
      "page-main": "Page Content",
    };
    var sections = [];

    Object.keys(registry).forEach(function (sectionKey) {
      var source = doc.body.querySelector(
        '[data-bld-key="' + sectionKey + '"]',
      );
      var sourceClone = source ? source.cloneNode(true) : null;
      if (sourceClone) {
        annotateBasePreviewNodes(pageSlug, sectionKey, sourceClone);
      }
      var sourceHtml = sourceClone
        ? sourceClone.innerHTML
        : source
          ? source.innerHTML
          : "";

      if (
        !source &&
        (sectionKey === "page-main" || Object.keys(registry).length === 1)
      ) {
        sourceHtml = doc.body.innerHTML;
      }

      sections.push({
        type: "bld-section",
        tagName: "div",
        attributes: {
          "data-bld-type": "section",
          "data-bld-key": sectionKey,
          "data-bld-label": registry[sectionKey],
        },
        droppable: true,
        components: [
          {
            tagName: "div",
            attributes: {
              "data-bld-origin": "base",
              "data-bld-base-section": sectionKey,
            },
            selectable: false,
            hoverable: false,
            removable: false,
            draggable: false,
            copyable: false,
            droppable: false,
            components: sourceHtml,
          },
        ],
      });
    });

    safeSetComponents(sections);
    var wrapper = editor.DomComponents.getWrapper();
    wrapper.find('[data-bld-origin="base"]').forEach(function (component) {
      lockBaseTree(component, pageSlug);
    });
  }

  function lockBaseTree(component, pageSlug) {
    if (!component) return;

    var attrs = component.getAttributes ? component.getAttributes() : {};
    var nodeId = attrs["data-bld-node"] || "";
    var section = currentSectionKey(component);
    var definition = nodeId
      ? baseNodeDefinition(pageSlug, section, nodeId)
      : null;
    var capabilities = BaseNodeUtils.definitionCapabilities(definition);
    var isRegisteredNode = Boolean(definition);

    component.addAttributes({ "data-bld-origin": "base" });
    component.set({
      selectable: true,
      hoverable: true,
      removable: false,
      draggable: false,
      copyable: false,
      droppable: false,
      editable: isRegisteredNode && capabilities.content,
    });

    if (isRegisteredNode) {
      component.set("bldBaseDefinition", definition);
      component.set("bldBaseInitialState", {
        styles: Object.assign({}, component.getStyle() || {}),
        content: capabilities.content ? readBaseNodeContent(component) : "",
        attributes: readBaseNodeAttributes(component, capabilities.attributes),
      });
    }

    component.components().each(function (child) {
      lockBaseTree(child, pageSlug);
    });
  }

  function normalizeLayoutForEditor(layout) {
    if (!layout || typeof layout !== "object") {
      return null;
    }

    var schema = Number(layout["bld-schema-version"] || 0);
    var mode = String(layout["bld-mode"] || "");

    var validPair =
      (schema === 3 && mode === "section-patches") ||
      (schema === 4 && mode === "section-patches-with-base-overrides") ||
      (schema === 5 && mode === "section-slots-with-base-overrides") ||
      (schema === 6 && mode === "section-slots-with-node-overrides") ||
      (schema === 7 && mode === "section-slots-with-node-overrides-v2");

    if (!validPair) {
      return null;
    }

    var normalized = JSON.parse(JSON.stringify(layout));
    normalized.sections = normalized.sections || {};

    Object.keys(normalized.sections).forEach(function (sectionKey) {
      var section = normalized.sections[sectionKey] || {};
      var legacyComponents = Array.isArray(section.components)
        ? section.components
        : [];

      var nextSection = {
        before: Array.isArray(section.before) ? section.before : [],
        after: Array.isArray(section.after)
          ? section.after
          : legacyComponents,
      };
      var preservedStyles = sanitizeSectionStyles(section.styles);
      if (Object.keys(preservedStyles).length) {
        nextSection.styles = preservedStyles;
      }
      normalized.sections[sectionKey] = nextSection;
    });

    normalized["bld-schema-version"] = BUILDER_SCHEMA_VERSION;
    normalized["bld-mode"] = BUILDER_MODE;
    normalized["base-overrides"] = normalized["base-overrides"] || {};
    normalized["gjs-styles"] = Array.isArray(normalized["gjs-styles"])
      ? normalized["gjs-styles"]
      : [];

    normalized["gjs-styles"] = normalized["gjs-styles"].map(function (rule) {
      var copy = Object.assign({}, rule || {});
      copy.selectors = Array.isArray(copy.selectors) ? copy.selectors.map(function (selector) {
        // Saved selectors are class names; GrapesJS interprets bare strings
        // as tag selectors unless the class prefix is present.
        return typeof selector === "string" &&
          /^bld-i-bld-[a-z0-9-]{8,64}$/.test(selector)
          ? { name: selector, type: 1 } : selector;
      }) : [];
      copy.style = normalizeStyleDeclarations(copy.style);
      return copy;
    });

    // Preserve color vars for potential export/legacy compatibility
    // (canvas application is handled separately by _applyCanvasColors)
    // Do NOT delete: normalized["bld-color-vars"] may be needed by export
    return normalized;
  }

  function applyLoadedLayoutResponse(response, pageSlug) {
    var data = response && response.data ? response.data : {};
    var layout = data.layout;

    var pageState = stateFor(pageSlug);
    pageState.loadedStatus = data.status || null;
    pageState.loadedChecksum = data.checksum || null;
    pageState.savedChecksum =
      data.status === "draft" ? data.checksum || null : null;
    updatePageStateBadge(pageSlug);

    if (!layout) return;

    var originalSchema = Number(layout["bld-schema-version"] || 0);
    var normalizedLayout = normalizeLayoutForEditor(layout);

    if (!normalizedLayout) {
      throw new Error("This saved layout format is not supported.");
    }

    layout = normalizedLayout;

    mergeSavedSectionPatches(layout);
    applyBaseOverrides(layout["base-overrides"] || {}, pageSlug);
    if (Array.isArray(layout["gjs-styles"])) {
      safeSetStyle(layout["gjs-styles"]);
    }
    // Section styles go LAST: safeSetStyle() replaces the global stylesheet
    // (editor.setStyle) and wipes composed component rules applied before it
    // (verified live: state survived, rendering did not).
    applySectionStyles(layout.sections || {});

    if (originalSchema < 6) {
      toast(
        "Legacy layout loaded. Press Save to migrate it to the current schema.",
        "info",
        6000,
      );
    }
  }

  function mergeSavedSectionPatches(layout) {
    var savedSections = layout && layout.sections ? layout.sections : {};
    var wrapper = editor.DomComponents.getWrapper();

    Object.keys(savedSections).forEach(function (sectionKey) {
      var section = wrapper.find('[data-bld-key="' + sectionKey + '"]')[0];
      if (!section) return;

      var saved = savedSections[sectionKey] || {};
      var before = Array.isArray(saved.before) ? saved.before : [];
      var after = Array.isArray(saved.after)
        ? saved.after
        : Array.isArray(saved.components)
          ? saved.components
          : [];

      function markCustom(componentData) {
        var copy = JSON.parse(JSON.stringify(componentData));
        copy.attributes = Object.assign({}, copy.attributes || {}, {
          "data-bld-origin": "custom",
        });
        return copy;
      }

      before
        .slice()
        .reverse()
        .forEach(function (componentData) {
          section.components().add(markCustom(componentData), { at: 0 });
        });

      after.forEach(function (componentData) {
        section.components().add(markCustom(componentData));
      });
    });
  }

  // Editor utilities for deterministic page loads
  function resetEditorForPageLoad() {
    builderReady = false;
    var undo = editor.UndoManager;
    undo.stop();
    safeSetStyle([]);
    hideBuilderErrorPanel();
    undo.clear();
  }

  // A wholesale canvas replacement (page switch, audience switch, revert)
  // leaves the previous page's model in editor.getSelected(): the model no
  // longer belongs to the rendered tree, so the Edit panel dropped to its
  // empty state while the item on screen stayed "selected" internally - and
  // clicking it again was a dead no-op because the stale reference never
  // resolves to the freshly rendered node. Re-point the selection at the
  // equivalent node in the new tree, or clear it when there is no match.
  function rebindSelectionAfterPageLoad() {
    var selected = editor.getSelected();
    if (!selected) return;
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper) return;
    var attrs = selected.getAttributes ? selected.getAttributes() : {};
    var selectors = [];
    if (attrs["data-bld-instance"]) {
      selectors.push(
        '[data-bld-instance="' + attrs["data-bld-instance"] + '"]',
      );
    }
    if (attrs["data-bld-node"]) {
      selectors.push('[data-bld-node="' + attrs["data-bld-node"] + '"]');
    }
    var target = null;
    for (var i = 0; i < selectors.length && !target; i++) {
      target = wrapper.find(selectors[i])[0] || null;
    }
    if (target) {
      if (target !== selected) editor.select(target);
      return;
    }
    // No equivalent node on the new canvas: drop the stale reference so the
    // first click on any element selects it normally.
    editor.select();
  }

  function finishEditorPageLoad() {
    var undo = editor.UndoManager;
    undo.clear();
    undo.start();
    refreshUndoRedo();
    syncLayerDragRows();
    applyLayerFriendlyNames();
    reapplyAllSectionStyles();
    installSectionInsertLines();
    installHoverChip();
    updateHiddenBlocksNote();
    updateHiddenDeviceBanner();
    builderReady = true;
    editor.trigger("smm:page-loaded");
    // Runs while _isLoading is still true, so the selection change can never
    // mark the freshly loaded page as unsaved.
    rebindSelectionAfterPageLoad();
  }

  // Re-establishes the "page is ready" chrome after a failed load that was
  // recovered from an in-memory snapshot. Mirrors the tail of
  // finishEditorPageLoad() without resetting the undo history or re-firing
  // page-loaded listeners. Without this, builderReady stays false and the
  // empty-state helper, insert lanes and device banners stay detached from
  // the (visibly restored) canvas.
  function restoreCanvasReadiness() {
    builderReady = true;
    syncLayerDragRows();
    applyLayerFriendlyNames();
    installSectionInsertLines();
    installHoverChip();
    updateHiddenBlocksNote();
    updateHiddenDeviceBanner();
    updateEmptyState();
  }

  // Load page content into the canvas: first try saved layout, then preview
  function loadPageContent(pageSlug, silent, requestedAudience) {
    pageSlug = normalizePageSlug(pageSlug || currentPage());
    var generation = ++loadGeneration;

    if (activeLoadController) {
      activeLoadController.abort();
    }
    activeLoadController = new AbortController();
    var signal = activeLoadController.signal;

    _isLoading = true;

    return Promise.all([
      loadPreviewHtml(pageSlug, signal, requestedAudience),
      requestBuilderJson(getEndpoints(pageSlug).load, {
        method: "GET",
        headers: { "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        signal: signal,
      }),
    ])
      .then(function (results) {
        if (generation !== loadGeneration) {
          return { stale: true };
        }

        var preview = results[0];
        var layoutResponse = results[1];

        if (
          !preview ||
          typeof preview.html !== "string" ||
          preview.html.trim() === ""
        ) {
          var emptyPreviewError = new Error(
            "The preview endpoint returned no editable markup.",
          );
          emptyPreviewError.code = "PREVIEW_EMPTY";
          throw emptyPreviewError;
        }

        var html = preview.html || "";

        resetEditorForPageLoad();
        _activePreviewMode = preview.previewMode === "guest" ? "guest" : "auth";
        stateFor(pageSlug).previewMode = _activePreviewMode;
        buildBaseSections(pageSlug, html);
        applyLoadedLayoutResponse(layoutResponse, pageSlug);
        finishEditorPageLoad();

        stateFor(pageSlug).dirty = false;
        stateFor(pageSlug).autoSaveDueAt = null;
        setStatus("idle");
        updatePageStateBadge(pageSlug);
        updateLastSaveTime();
        return { stale: false };
      })
      .catch(function (error) {
        if (error && error.name === "AbortError") {
          return { stale: true };
        }

        if (generation === loadGeneration) {
          handleBuilderRequestError(error);
          builderReady = false;
          if (!silent) {
            toast("Could not load page content.", "error", 5000);
          }
        }
        throw error;
      })
      .finally(function () {
        if (generation === loadGeneration) {
          _isLoading = false;
        }
      });
  }

  // Page selector change handler
  function setupPageSelector() {
    var select = $("#tbPageSelect");
    if (!select) return;
    select.value = initialPage;
    activePage = initialPage;
    replaceBuilderPageInUrl(activePage);
    on(select, "change", function () {
      var target = normalizePageSlug(select.value);
      // The selector must always show what is actually loaded (activePage),
      // not the uncommitted user intent.
      select.value = activePage;

      try {
        editor.trigger("smm:commit-inspector");
      } catch (error) {
        toast(error.message, "info", 3200);
        return;
      }

      if (target === activePage) return;
      if (isPublishing || versionPreview || isAudienceSwitching) return;

      // An unresolved IME composition must finish before the canvas changes.
      var flushResult = flushInspectorPending();
      if (flushResult && flushResult.ok === false &&
        flushResult.reason === "composing") {
        toast("Finish typing before changing pages.", "info", 3200);
        return;
      }

      if (activeState().dirty) {
        confirmDialog({
          eye: "Unsaved changes",
          title: "Switch page?",
          body:
            "You have unsaved changes on <code>" +
            escapeHtml(activePage) +
            "</code>. They will be lost if you switch now.",
          okText: "Discard & switch",
          cancelText: "Stay here",
          thirdText: "Save & switch",
          danger: true,
        }).then(function (ok) {
          if (ok === "third") {
            saveDraft({ silent: false, force: true })
              .then(function () {
                // saveDraft already clears the dirty flag only when no edit
                // landed while the request was in flight. Forcing it here
                // would silently drop those keystrokes.
                switchToPage(target);
              })
              .catch(function () {
                // Failed save keeps the previous page selected.
                select.value = activePage;
              });
            return;
          }

          if (!ok) {
            // Cancel: no mutation beyond the selector rollback above.
            return;
          }

          // Discard: remember the intent; do not clear the previous page's
          // state until the new page has successfully committed.
          switchToPage(target, { discardPrevious: true });
        });
      } else {
        switchToPage(target);
      }
    });

    if (select.options.length < Object.keys(BUILDER_PAGES).length) {
      console.error("[builder] Page selector option count mismatch", {
        rendered: select.options.length,
        expected: Object.keys(BUILDER_PAGES).length,
      });
      toast(
        "Page list did not render all builder pages. Refresh the page.",
        "error",
        6000,
      );
    }

    var pageSwitchGeneration = 0;

    function setPageSwitchBusy(busy) {
      select.disabled = busy;
      ["tbSave", "tbPublish", "tbPhonePreview"].forEach(function (id) {
        var control = document.getElementById(id);
        if (control) control.disabled = busy;
      });
    }

    // A failed switch restores the exact previously rendered canvas from the
    // captured snapshot (never a fresh server fetch) and keeps the old page
    // selected and active.
    function restoreSwitchSnapshot(snapshot) {
      var undo = editor.UndoManager;
      var wasTracking =
        typeof undo.isTracking === "function" ? undo.isTracking() : true;
      if (wasTracking) undo.stop();
      programmaticRestoreDepth += 1;
      try {
        safeSetComponents(snapshot.components);
        safeSetStyle(snapshot.styles);
      } finally {
        programmaticRestoreDepth -= 1;
        if (wasTracking) undo.start();
      }
    }

    function switchToPage(pageSlug, switchOptions) {
      pageSlug = normalizePageSlug(pageSlug);
      switchOptions = switchOptions || {};
      var requestId = ++pageSwitchGeneration;
      var previousPage = activePage;

      // Leaving a restore-point preview silently returns to the draft.
      if (versionPreview) {
        exitVersionPreview(false);
      }

      // Cancel color preview before changing pages, but keep an unsaved
      // Brand candidate (for example from the Makeover palette).
      if (
        typeof window.cancelColorPreview === "function" &&
        !brandState.localDirty
      ) {
        window.cancelColorPreview();
      }

      // Clear pending auto-save to prevent saving stale/empty content for new page
      if (_autoSaveTimer) {
        clearTimeout(_autoSaveTimer);
        _autoSaveTimer = null;
      }

      var snapshot = {
        components: snapshotComponentsDeep(editor.getComponents()),
        styles: snapshotStylesDeep(editor.getStyle()),
        audience: audienceSelect ? audienceSelect.value : "",
        previewMode: _activePreviewMode,
      };

      setPageSwitchBusy(true);
      setStatus("saving"); // show activity
      var loader = document.getElementById("canvasLoader");
      var loaderLabel = loader
        ? loader.querySelector(".bld-loader__label")
        : null;
      if (loader) loader.hidden = false;
      if (loaderLabel)
        loaderLabel.textContent =
          "Loading " + (BUILDER_PAGES[pageSlug] || pageSlug) + "\u2026";

      _isLoading = true;
      loadPageContent(pageSlug, true)
        .then(function (result) {
          if (requestId !== pageSwitchGeneration || (result && result.stale)) {
            // A newer switch (or reload) owns the canvas now; this callback
            // must commit nothing.
            return;
          }

          // Commit the destination only now, after a successful load.
          activePage = pageSlug;
          select.value = pageSlug;
          replaceBuilderPageInUrl(pageSlug);
          toggleAudienceSelect();
          updatePageStateBadge(pageSlug);
          updateLastSaveTime();
          editor.trigger("smm:page-changed", pageSlug);

          if (switchOptions.discardPrevious) {
            clearLocalCopy(previousPage);
            stateFor(previousPage).dirty = false;
          }

          // Inject styles immediately, then again after GrapesJS finishes rendering
          injectCanvasStyles();
          setTimeout(function () {
            injectCanvasStyles();
          }, 350);
          updateEmptyState();
          stateFor(pageSlug).dirty = false;
          setTimeout(updateCanvasScale, 300);
          if (typeof window.__builderApplyCanvasBranding === "function") {
            setTimeout(window.__builderApplyCanvasBranding, 420);
          }
          setTimeout(runPageNudges, 1400);
        })
        .catch(function (err) {
          if (requestId !== pageSwitchGeneration) {
            return;
          }
          console.error(
            '[builder] switchToPage failed for "' + pageSlug + '":',
            err,
          );
          // Restore the previous page completely: active page, selector,
          // URL, audience and the captured canvas snapshot.
          activePage = previousPage;
          _activePreviewMode = snapshot.previewMode;
          select.value = previousPage;
          replaceBuilderPageInUrl(previousPage);
          if (audienceSelect) {
            audienceSelect.value = snapshot.audience;
          }
          restoreSwitchSnapshot(snapshot);
          toggleAudienceSelect();
          updatePageStateBadge(previousPage);
          updateLastSaveTime();
          editor.trigger("smm:page-changed", previousPage);
          injectCanvasStyles();
          restoreCanvasReadiness();
          toast(
            "That page could not be opened. Your previous page was restored.",
            "error",
            6000,
            {
              label: "Retry",
              run: function () {
                switchToPage(pageSlug, switchOptions);
              },
            },
          );
        })
        .finally(function () {
          if (requestId !== pageSwitchGeneration) {
            return;
          }
          _isLoading = false;
          setPageSwitchBusy(false);
          setStatus(activeState().dirty ? "dirty" : "idle");
          if (loader) {
            // A transparent fading loader still intercepts canvas clicks.
            // Remove it when the page becomes ready; no stale timer can
            // hide a later page's loader during a rapid switch.
            loader.hidden = true;
            loader.style.opacity = "";
            if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
          }
        });
    }
  }

  // Shared header/footer have separate guest and signed-in branches.
  var audienceSelect = document.getElementById("tbPreviewAudience");
  function toggleAudienceSelect() {
    if (!audienceSelect) return;

    var hasVariants = hasAudienceVariants(activePage);
    audienceSelect.hidden = !hasVariants;
    audienceSelect.disabled = !hasVariants || isAudienceSwitching;
    audienceSelect.style.display = hasVariants ? "inline-block" : "none";
    if (hasVariants) {
      previousAudience = previewAudienceForPage(activePage);
      audienceSelect.value = previousAudience;
    }
  }
  toggleAudienceSelect();

  var previousAudience = audienceSelect ? audienceSelect.value : "";

  if (audienceSelect) {
    on(audienceSelect, "change", function () {
      var page = activePage;
      if (!hasAudienceVariants(page)) {
        return;
      }
      var nextAudience = audienceSelect.value;
      audienceSelect.value = previousAudience;
      if (nextAudience === previousAudience) {
        return;
      }
      if (isAudienceSwitching || _isLoading || isSaving || isPublishing || versionPreview) {
        return;
      }
      try {
        editor.trigger("smm:commit-inspector");
      } catch (error) {
        audienceSelect.value = previousAudience;
        toast(error.message, "info", 3200);
        return;
      }
      var flushResult = flushInspectorPending();
      if (flushResult && flushResult.ok === false && flushResult.reason === "composing") {
        toast("Finish typing before changing the audience preview.", "info", 3200);
        return;
      }
      if (stateFor(page).dirty) {
        confirmDialog({
          eye: "Unsaved changes",
          title: "Switch " + page + " audience?",
          body:
            "You have unsaved changes on this " + page + ". Save them before switching, or discard them.",
          okText: "Discard & switch",
          cancelText: "Stay here",
          thirdText: "Save & switch",
          danger: true,
        }).then(function (ok) {
          if (activePage !== page) return;
          if (ok === "third") {
            saveDraft({ silent: false, force: true }).then(function () {
              if (activePage !== page) return;
              if (stateFor(page).dirty) {
                toast("Your latest edits still need saving before you switch.", "info", 4000);
                return;
              }
              reloadSharedAudience(nextAudience, page);
            }).catch(function () {
              // saveDraft keeps the edits and explains the failure.
            });
            return;
          }
          if (!ok) {
            audienceSelect.value = previousAudience;
            return;
          }
          reloadSharedAudience(nextAudience, page);
        });
        return;
      }
      reloadSharedAudience(nextAudience, page);
    });
  }

  function reloadSharedAudience(nextAudience, page) {
    // Capture the previous audience and canvas so a failed guest/auth change
    // restores both the selector and the rendered branch.
    var snap = {
      audience: previousAudience,
      previewMode: _activePreviewMode,
      state: Object.assign({}, stateFor(page)),
      components: snapshotComponentsDeep(editor.getComponents()),
      styles: snapshotStylesDeep(editor.getStyle()),
    };
    isAudienceSwitching = true;
    if (_autoSaveTimer) clearTimeout(_autoSaveTimer);
    _autoSaveTimer = null;
    setBuilderBusy(true);
    loadPageContent(page, false, nextAudience)
      .then(function (result) {
        if (activePage !== page || (result && result.stale)) return;
        previousAudience = nextAudience;
        injectCanvasStyles();
        updateEmptyState();
      })
      .catch(function (error) {
        if (activePage !== page) return;
        console.error("[builder] Shared audience reload failed:", error);
        audienceSelect.value = snap.audience;
        previousAudience = snap.audience;
        _activePreviewMode = snap.previewMode;
        Object.assign(stateFor(page), snap.state);
        var undo = editor.UndoManager;
        var wasTracking =
          typeof undo.isTracking === "function" ? undo.isTracking() : true;
        if (wasTracking) undo.stop();
        programmaticRestoreDepth += 1;
        try {
          safeSetComponents(snap.components);
          safeSetStyle(snap.styles);
        } finally {
          programmaticRestoreDepth -= 1;
          if (wasTracking) undo.start();
        }
        injectCanvasStyles();
        restoreCanvasReadiness();
        toast("Could not switch the audience preview. Your previous view and edits were restored.", "error", 5000);
        if (stateFor(page).dirty) resetAutoSave();
      })
      .finally(function () {
        isAudienceSwitching = false;
        setBuilderBusy(false);
        toggleAudienceSelect();
        setStatus(activeState().dirty ? "dirty" : "idle");
      });
  }

  var DEFAULT_THEME_COLORS = Object.freeze({
    "--smm-primary": "#ffd700",
    "--smm-secondary": "#1a1a2e",
    "--smm-accent": "#10b981",
    "--smm-surface": "#0a0a0a",
    "--smm-bg": "#020204",
    "--smm-text": "#e2e8f0",
    "--smm-border": "#1e293b",
  });

  var committedThemeColorVars = Object.assign({}, DEFAULT_THEME_COLORS);
  var previewThemeColorVars = Object.assign({}, DEFAULT_THEME_COLORS);
  var colorPreviewActive = false;

  // Brand (theme settings) checksum state from Step 14: null means no draft
  // row exists yet, so the first save does not send an expectation.
  var brandState = {
    draftChecksum: null,
    styleRevision: undefined,
    busy: false,
    loaded: false,
    publishedChecksum: null,
    // An unsaved brand candidate (for example from the Makeover palette)
    // survives opening the Brand drawer; Cancel or a successful save
    // clears it (audit Step 22 Action D).
    localDirty: false,
  };

  function setBuilderColorControls(vars) {
    var normalized = Object.assign({}, DEFAULT_THEME_COLORS, vars || {});
    Object.keys(normalized).forEach(function (key) {
      var input = document.querySelector('[data-color-var="' + key + '"]');
      if (input) input.value = normalized[key];
    });
  }

  function setBrandStyleControls(vars) {
    vars = vars || {};
    var fontHost = document.getElementById("bldFontPairing");
    if (fontHost) {
      var pairing = String(vars.font_pairing || "");
      fontHost.querySelectorAll(".bld-font-card").forEach(function (card) {
        var active = card.getAttribute("data-pair") === pairing;
        card.classList.toggle("is-active", active);
        card.setAttribute("aria-pressed", String(active));
      });
    }
    var styleHost = document.getElementById("bldButtonStyle");
    if (styleHost) {
      var buttonStyle = String(vars.button_style || "");
      styleHost.querySelectorAll("button[data-style]").forEach(function (button) {
        var active = button.getAttribute("data-style") === buttonStyle;
        button.classList.toggle("is-active", active);
        button.setAttribute("aria-pressed", String(active));
      });
    }
  }

  function resetBuilderColorControlsToDefaults() {
    setBuilderColorControls(DEFAULT_THEME_COLORS);
  }

  function getBuilderColorVars() {
    var vars = {};
    document.querySelectorAll("[data-color-var]").forEach(function (input) {
      var key = input.getAttribute("data-color-var");
      var value = input.value;
      if (/^--smm-[a-z-]+$/.test(key) && /^#[0-9a-fA-F]{6}$/.test(value)) {
        vars[key] = value;
      }
    });
    // Brand extras live beside the colour inputs (font pairing / button style).
    var fontCard = document.querySelector(
      "#bldFontPairing .bld-font-card.is-active",
    );
    if (fontCard) vars.font_pairing = fontCard.getAttribute("data-pair");
    var styleButton = document.querySelector(
      "#bldButtonStyle button[data-style].is-active",
    );
    if (styleButton) {
      vars.button_style = styleButton.getAttribute("data-style");
    }
    return vars;
  }

  function buildThemeColorCss(vars) {
    var css = ":root{";
    var themeMap = {
      "--smm-primary": [
        "--highlight",
        "--accent-color",
        "--primary-color",
        "--blog-primary",
        "--orders-accent",
        "--ticket-primary",
        "--reset-primary",
        "--nh-primary",
        "--footer-primary",
        "--accent",
      ],
      "--smm-secondary": [
        "--secondary-bg",
        "--reset-secondary",
        "--ticket-secondary",
      ],
      "--smm-accent": ["--success-color", "--action-color", "--success"],
      "--smm-surface": [
        "--card-bg",
        "--component-bg",
        "--card-bg-color",
        "--surface-bg",
        "--blog-surface",
        "--orders-card-bg",
        "--reset-surface",
        "--card",
      ],
      "--smm-bg": ["--primary-bg", "--body-bg", "--blog-bg"],
      "--smm-text": [
        "--text-primary",
        "--body-color",
        "--text-color",
        "--blog-text-primary",
        "--ticket-text-primary",
        "--reset-text-primary",
        "--nh-text",
        "--fg",
      ],
      "--smm-border": [
        "--border-color",
        "--divider-color",
        "--border-light",
        "--blog-border",
        "--orders-border",
        "--orders-card-border",
        "--ticket-border",
        "--reset-border",
        "--nh-border",
        "--sidebar-border",
      ],
    };
    Object.keys(vars).forEach(function (k) {
      if (/^--smm-[a-z-]+$/.test(k) && /^#[0-9a-fA-F]{6}$/.test(vars[k])) {
        css += k + ":" + vars[k] + ";";
        if (themeMap[k]) {
          themeMap[k].forEach(function (tv) {
            css += tv + ":" + vars[k] + ";";
          });
        }
      }
    });
    css += "}";

    // Font pairing + button style mirror the server renderer
    // (renderBuilderThemeStyleExtras) so the canvas preview matches live.
    var pairingStacks = {
      modern: 'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
      elegant: 'Georgia, "Times New Roman", serif',
      friendly: '"Segoe UI", Verdana, Geneva, sans-serif',
      classic: '"Courier New", Courier, monospace',
    };
    var pairing = String(vars["font_pairing"] || "");
    if (pairingStacks[pairing]) {
      var stack = pairingStacks[pairing];
      css +=
        ":root{--font-body-family:" +
        stack +
        ";--font-heading-family:" +
        stack +
        ";}";
      css +=
        "body, p, span, a, li, td, th, label, input, select, textarea, button, .btn, [style*='font-family']{font-family:var(--font-body-family) !important;}";
      css +=
        "h1, h2, h3, h4, h5, h6{font-family:var(--font-heading-family) !important;}";
    }
    var buttonRadii = { square: "0px", rounded: "8px", pill: "999px" };
    var buttonStyle = String(vars["button_style"] || "");
    if (buttonRadii[buttonStyle]) {
      css +=
        ".btn, a.btn, button.btn, input[type='submit'], button[type='submit']{border-radius:" +
        buttonRadii[buttonStyle] +
        " !important;}";
    }
    return css;
  }

  function applyColorVarsToCanvas(vars) {
    var frame = editor.Canvas.getFrameEl();
    if (!frame || !frame.contentDocument) return;
    var doc = frame.contentDocument;
    var styleEl = doc.getElementById("smm-color-scheme-vars");
    if (!styleEl) {
      styleEl = doc.createElement("style");
      styleEl.id = "smm-color-scheme-vars";
      doc.head.appendChild(styleEl);
    }
    styleEl.textContent = buildThemeColorCss(vars);
    applyCanvasThemeSurface(doc);
  }

  function applyLoadedColorVars(vars) {
    brandState.localDirty = false;
    committedThemeColorVars = Object.assign(
      {},
      DEFAULT_THEME_COLORS,
      vars && typeof vars === "object" ? vars : {},
    );
    previewThemeColorVars = Object.assign({}, committedThemeColorVars);
    colorPreviewActive = false;
    setBuilderColorControls(committedThemeColorVars);
    setBrandStyleControls(committedThemeColorVars);
    if (refreshStyleControls) refreshStyleControls();
    applyColorVarsToCanvas(committedThemeColorVars);
  }

  function loadThemeColorSettings() {
    return requestBuilderJson(getEndpoints(currentPage()).themeSettingsLoad, {
      method: "GET",
      credentials: "same-origin",
    }).then(function (response) {
      resetBuilderColorControlsToDefaults();
      applyLoadedColorVars(response.color_vars || {});
      brandState.loaded = true;
      brandState.draftChecksum = response.status === "draft" ? response.checksum : null;
      brandState.styleRevision = response.style_revision;
      if (response.branding && window.__builderApplyBrandingState) {
        window.__builderApplyBrandingState(response.branding, response.branding_draft);
      }
      // Pending is the server's decision (draft differs from live), not the
      // mere existence of a draft row: a retained byte-identical brand draft
      // is already live. Fall back to the legacy status field for old servers.
      setBrandDraftPending(
        response.has_unpublished_changes !== undefined
          ? response.has_unpublished_changes === true
          : response.status === "draft",
      );
      return response;
    });
  }

  function saveThemeColorSettings(vars) {
    return requestBuilderJson(getEndpoints(activePage).themeSettingsSave, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": CSRF,
      },
      credentials: "same-origin",
      body: JSON.stringify({
        color_vars: vars,
        expected_checksum: brandState.draftChecksum,
        expected_style_revision: brandState.styleRevision,
      }),
    }).then(function (response) {
      // Update the expectation from every successful save response. A 409
      // rejects here without retrying with the server's checksum.
      if (response && response.draft_checksum !== undefined) {
        brandState.draftChecksum = response.draft_checksum;
      }
      brandState.styleRevision = response.style_revision;
      clearLocalCopy("@style");
      return response;
    });
  }

  // Bounded CSRF retry (Step 11): per-request retry counter plus one shared
  // refresh promise. Concurrent failures share a single refresh but each
  // request still gets its own single retry.
  var csrfRefreshPromise = null;

  function cloneOptionsBody(body) {
    if (typeof FormData === "undefined" || !(body instanceof FormData)) {
      return body;
    }
    var clone = new FormData();
    body.forEach(function (value, key) {
      if (
        typeof File !== "undefined" &&
        value instanceof File &&
        typeof clone.append === "function"
      ) {
        clone.append(key, value, value.name);
      } else {
        clone.append(key, value);
      }
    });
    return clone;
  }

  function requestBuilderJson(url, options, retryCount) {
    options = options || {};
    retryCount = typeof retryCount === "number" ? retryCount : 0;
    return fetch(url, options).then(function (response) {
      if (response.status === 401) {
        var expiredError = new Error("Admin session expired.");
        expiredError.code = "AUTH_EXPIRED";
        throw expiredError;
      }

      var contentType = (
        response.headers.get("content-type") || ""
      ).toLowerCase();

      if (contentType.indexOf("application/json") === -1) {
        var contentTypeError = new Error(
          "Builder endpoint returned " +
            (contentType || "an unknown content type") +
            " instead of JSON. Your admin session may have expired.",
        );
        contentTypeError.code = response.redirected
          ? "AUTH_EXPIRED"
          : "RESPONSE_NOT_JSON";
        if (!response.redirected && response.status >= 500) {
          contentTypeError = new Error(
            "The server hit an error (HTTP " +
              response.status +
              "). Your edits are still on this screen. Try again in a moment, and tell your developer if it keeps happening.",
          );
          contentTypeError.code = "SERVER_ERROR";
          contentTypeError.status = response.status;
        }
        throw contentTypeError;
      }

      return response.json().then(function (payload) {
        if (payload && payload.code === "AUTH_EXPIRED") {
          var authError = new Error(
            payload.message || "Admin session expired.",
          );
          authError.code = "AUTH_EXPIRED";
          throw authError;
        }

        var csrfFailure =
          response.status === 403 &&
          payload &&
          (payload.code === "CSRF_INVALID" ||
            (payload.message && payload.message.indexOf("CSRF") !== -1));

        if (csrfFailure && retryCount === 0) {
          if (csrfRefreshPromise === null) {
            csrfRefreshPromise = refreshCsrfToken().finally(function () {
              csrfRefreshPromise = null;
            });
          }
          return csrfRefreshPromise.then(function (refreshed) {
            if (!refreshed) {
              var csrfError = new Error(payload.message);
              csrfError.code = "CSRF_INVALID";
              throw csrfError;
            }

            // Clone every original option field; never mutate the caller's
            // Headers/FormData references.
            var retryOptions = Object.assign({}, options);
            var originalHeaders = options.headers || {};
            var retryHeaders = new Headers(originalHeaders);
            retryHeaders.set("X-CSRF-Token", CSRF);
            retryOptions.headers = retryHeaders;

            if (
              typeof FormData !== "undefined" &&
              options.body instanceof FormData
            ) {
              var clone = cloneOptionsBody(options.body);
              if (options.body.has("_csrf")) {
                clone.set("_csrf", CSRF);
              }
              retryOptions.body = clone;
            } else if (
              typeof options.body === "string" &&
              (String(originalHeaders["Content-Type"] || "")
                .toLowerCase()
                .indexOf("json") !== -1 ||
                String(originalHeaders["content-type"] || "")
                  .toLowerCase()
                  .indexOf("json") !== -1)
            ) {
              try {
                var parsedBody = JSON.parse(options.body);
                if (
                  parsedBody &&
                  typeof parsedBody === "object" &&
                  Object.prototype.hasOwnProperty.call(parsedBody, "_csrf")
                ) {
                  parsedBody._csrf = CSRF;
                  retryOptions.body = JSON.stringify(parsedBody);
                }
              } catch (parseError) {
                // Leave non-JSON string bodies untouched.
              }
            }

            var retryUrl = new URL(url, window.location.href);
            if (retryUrl.searchParams.has("_csrf")) {
              retryUrl.searchParams.set("_csrf", CSRF);
            }
            return requestBuilderJson(retryUrl.href, retryOptions, 1);
          });
        }

        if (!response.ok || !payload || payload.success !== true) {
          var requestError = new Error(
            payload && payload.message
              ? payload.message
              : "Builder request failed with HTTP " + response.status + ".",
          );
          requestError.code =
            payload && payload.code ? payload.code : "REQUEST_FAILED";
          requestError.details =
            payload && payload.errors ? payload.errors : [];
          requestError.status = response.status;
          throw requestError;
        }

        return payload;
      });
    });
  }

  var BUILDER_CONFLICT_CODES = {
    DRAFT_CHANGED: true,
    DRAFT_CONFLICT: true,
    DRAFT_CHECKSUM_REQUIRED: true,
    DRAFT_CHECKSUM_MISMATCH: true,
    CHECKSUM_MISMATCH: true,
    PREVIEW_CHANGED: true,
  };

  function isBuilderConflictError(error) {
    if (!error) return false;
    if (error.code && BUILDER_CONFLICT_CODES[String(error.code)] === true) {
      return true;
    }
    return String(error.message || "").indexOf("checksum") !== -1;
  }

  function handleBuilderRequestError(error) {
    bldTrack("error.shown", {
      code: String((error && error.code) || "UNKNOWN").slice(0, 40),
    });
    setStatus("error");
    hideBuilderErrorPanel();
    // Callers higher up the stack may add their own toast; remember that this
    // error already produced friendly feedback so it is only shown once.
    if (error && typeof error === "object") {
      try {
        error.__builderHandled = true;
      } catch (flagError) {
        // Frozen error objects are fine - the duplicate guard simply misses.
      }
    }

    if (error && error.code === "AUTH_EXPIRED") {
      var btnSave = document.getElementById("tbSave");
      var btnPub = document.getElementById("tbPublish");
      if (btnSave) btnSave.disabled = true;
      if (btnPub) btnPub.disabled = true;
      toast(
        "Your session expired, so we could not save. Click Refresh to keep working - your changes are still on this screen.",
        "error",
        12000,
        {
          label: "Refresh",
          run: function () {
            window.location.reload();
          },
        },
      );
      return;
    }

    var detailText = formatValidationErrors(error && error.details);
    var message = friendlyBuilderErrorMessage(error);
    var isConflict = isBuilderConflictError(error);

    showBuilderErrorPanel(message, detailText);
    if (isConflict) {
      toast(message, "error", 12000, {
        label: "Reload latest",
        run: function () {
          window.location.reload();
        },
      });
      return;
    }
    toast(
      detailText ? message + " Open Details for the exact cause." : message,
      "error",
      8000,
    );
  }

  // Rewrite technical failure modes as: what happened, why, what to do.
  function friendlyBuilderErrorMessage(error) {
    var raw = error && error.message ? String(error.message) : "";
    var code = error && error.code ? String(error.code) : "";

    if (
      code === "CSRF_INVALID" ||
      raw.indexOf("CSRF") !== -1 ||
      raw.indexOf("session token") !== -1
    ) {
      return "Your session expired while you were editing. Click Refresh to keep working - your changes are safe on this screen.";
    }
    if (raw.indexOf("migration") !== -1 || raw.indexOf("schema") !== -1) {
      return "Setup is incomplete on this site, so saving is paused. Ask your developer to finish the update, or contact support. Your changes stay on this screen for now.";
    }
    if (
      raw.indexOf("Unknown content type") !== -1 ||
      raw.indexOf("not JSON") !== -1
    ) {
      return "The server did not answer properly. This usually means the admin session expired - click Refresh and try again.";
    }
    if (raw.indexOf("nested inside a theme element") !== -1) {
      return "One of your elements ended up inside a built-in theme part, which cannot be saved. Drag it back into the section, then save again.";
    }
    if (isBuilderConflictError(error)) {
      return "This page was changed somewhere else since you opened it. Reload the page to see the newest version, then redo your change.";
    }
    // Designer v2 (Phase 1): plain sentences for codes the server returns.
    var plainByCode = {
      NO_DRAFT: "There are no private changes to publish on this page.",
      LAYOUT_INVALID:
        "Some of your changes cannot go live as they are. Open Details to see which one.",
      RENDER_FAILED:
        "One section cannot be shown yet. Open Details to see which one, then change it.",
      PUBLISH_LOCKED:
        "Someone is publishing this page right now. Wait a moment, then try again.",
      PREVIEW_SNAPSHOTS_UNAVAILABLE:
        "Phone preview is not set up on this site yet. Ask your developer to finish the update.",
      SERVER_ERROR: raw,
      ROLE_CANNOT_PUBLISH:
        "Your account can edit and save privately, but only the site owner can publish.",
      ROLES_UNAVAILABLE: "Team roles need the latest database update. Ask your developer to finish the update.",
    };
    if (code && plainByCode[code]) {
      return plainByCode[code];
    }
    if (raw === "") {
      return "Something went wrong while saving. Wait a moment and try again - your changes are still on this screen.";
    }
    return raw;
  }

  function componentClassString(componentJson) {
    if (!Array.isArray(componentJson.classes)) return "";
    return componentJson.classes
      .map(function (item) {
        return typeof item === "string" ? item : item.name || "";
      })
      .filter(Boolean)
      .join(" ");
  }

  function normalizeSavedComponent(componentJson) {
    var normalized = cleanComponent(componentJson);
    if (!normalized) return null;

    normalized.attributes = Object.assign({}, normalized.attributes || {});
    normalized.attributes["data-bld-origin"] = "custom";
    return normalized;
  }

  // -- Section background & layout styles (persisted per section) -----
  // Stored on the section component as "bldSectionStyles" and saved into
  // sections.<key>.styles; the PHP renderer emits the same declarations on
  // the live site (renderBuilderSectionCss).
  var SECTION_STYLE_DEFAULTS = {
    bgType: "color",
    bgColor: "",
    bgImage: "",
    bgSize: "cover",
    bgRepeat: false,
    bgFocusX: 50,
    bgFocusY: 50,
    overlayColor: "#000000",
    overlayOpacity: 0,
    parallax: false,
    fullWidth: false,
    fullScreen: false,
    padTop: 0,
    padBottom: 0,
  };

  function sanitizeSectionStyles(raw) {
    var out = {};
    if (!raw || typeof raw !== "object" || Array.isArray(raw)) return out;

    if (raw.bgType === "color" || raw.bgType === "image") {
      out.bgType = raw.bgType;
    }
    ["bgColor", "overlayColor"].forEach(function (key) {
      if (
        typeof raw[key] === "string" &&
        /^#[0-9a-fA-F]{6}$/.test(raw[key])
      ) {
        out[key] = raw[key].toLowerCase();
      }
    });
    if (typeof raw.bgImage === "string") {
      var url = raw.bgImage.trim();
      if (url === "") {
        out.bgImage = "";
      } else if (
        url.length <= 2048 &&
        !/[\s"'()<>\\]/.test(url) &&
        /^(https?:\/\/|\/)/i.test(url)
      ) {
        out.bgImage = url;
      }
    }
    if (["cover", "contain", "auto"].indexOf(raw.bgSize) !== -1) {
      out.bgSize = raw.bgSize;
    }
    ["bgRepeat", "parallax", "fullWidth", "fullScreen"].forEach(
      function (key) {
        if (key in raw) out[key] = Boolean(raw[key]);
      },
    );
    ["bgFocusX", "bgFocusY", "overlayOpacity"].forEach(function (key) {
      if (isFinite(Number(raw[key]))) {
        out[key] = Math.max(0, Math.min(100, Math.round(Number(raw[key]))));
      }
    });
    ["padTop", "padBottom"].forEach(function (key) {
      if (isFinite(Number(raw[key]))) {
        out[key] = Math.max(0, Math.min(200, Math.round(Number(raw[key]))));
      }
    });
    return out;
  }

  function mergedSectionStyles(raw) {
    return Object.assign({}, SECTION_STYLE_DEFAULTS, sanitizeSectionStyles(raw));
  }

  function sectionStylesAreDefault(raw) {
    var styles = mergedSectionStyles(raw);
    return Object.keys(SECTION_STYLE_DEFAULTS).every(function (key) {
      return styles[key] === SECTION_STYLE_DEFAULTS[key];
    });
  }

  function hexToRgbaCss(hex, alpha) {
    var value = String(hex || "#000000").replace("#", "");
    if (value.length !== 6) value = "000000";
    var r = parseInt(value.slice(0, 2), 16);
    var g = parseInt(value.slice(2, 4), 16);
    var b = parseInt(value.slice(4, 6), 16);
    var a = Math.max(0, Math.min(1, Number(alpha) || 0));
    return ("rgba(" + r + "," + g + "," + b + ",") + a + ")";
  }

  function sectionStyleDeclarations(raw) {
    var styles = mergedSectionStyles(raw);
    var decl = {};
    decl["background-color"] = styles.bgColor || "";
    if (styles.bgType === "image" && styles.bgImage) {
      var image = 'url("' + styles.bgImage.replace(/"/g, "%22") + '")';
      if (styles.overlayOpacity > 0) {
        var overlay = hexToRgbaCss(
          styles.overlayColor || "#000000",
          styles.overlayOpacity / 100,
        );
        decl["background-image"] =
          "linear-gradient(" + overlay + ", " + overlay + "), " + image;
      } else {
        decl["background-image"] = image;
      }
      decl["background-size"] = styles.bgSize;
      decl["background-repeat"] = styles.bgRepeat ? "repeat" : "no-repeat";
      decl["background-position"] =
        styles.bgFocusX + "% " + styles.bgFocusY + "%";
      decl["background-attachment"] = styles.parallax ? "fixed" : "scroll";
    } else {
      decl["background-image"] = "";
      decl["background-size"] = "";
      decl["background-repeat"] = "";
      decl["background-position"] = "";
      decl["background-attachment"] = "";
    }
    decl["min-height"] = styles.fullScreen ? "100vh" : "";
    decl["padding-top"] = styles.padTop > 0 ? styles.padTop + "px" : "";
    decl["padding-bottom"] =
      styles.padBottom > 0 ? styles.padBottom + "px" : "";
    return decl;
  }

  function applySectionStyleState(component) {
    if (!component) return;
    var styles = mergedSectionStyles(component.get("bldSectionStyles"));
    var decl = sectionStyleDeclarations(styles);
    // setStyle(object) REPLACES the whole style map, so merge the managed
    // keys over the component's existing styles (e.g. padding edited via
    // the Layout sliders) and apply them in one call.
    var merged = Object.assign({}, component.getStyle() || {}, decl);
    component.setStyle(merged);
    // The preview HTML ships the section with an inline min-height baseline;
    // inline styles beat the composed rules, so drop that one property and
    // let the managed min-height (Full screen / default) win.
    var el = component.getEl ? component.getEl() : null;
    if (el && el.style && el.style.length) {
      el.style.removeProperty("min-height");
    }
    var classes = component.getClasses ? component.getClasses() : [];
    var hasClass = classes.indexOf("bld-sec-fullwidth") !== -1;
    if (styles.fullWidth && !hasClass) {
      component.addClass("bld-sec-fullwidth");
    } else if (!styles.fullWidth && hasClass) {
      component.removeClass("bld-sec-fullwidth");
    }
  }

  // Self-healing re-apply: the load sequence (stylesheet replacement, canvas
  // re-render) can drop composed section rules after the first application.
  // Re-running the state-to-style pass at the end of the load always wins.
  function reapplyAllSectionStyles() {
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper) return;
    wrapper.find("[data-bld-key]").forEach(function (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      if (attrs["data-bld-type"] !== "section") return;
      var state = component.get("bldSectionStyles");
      if (!state || !Object.keys(state).length) return;
      applySectionStyleState(component);
    });
  }

  function applySectionStyles(savedSections) {
    var wrapper = editor.DomComponents.getWrapper();
    Object.keys(savedSections || {}).forEach(function (sectionKey) {
      var section = wrapper.find(
        '[data-bld-key="' + sectionKey + '"]',
      )[0];
      if (!section) return;
      var saved = savedSections[sectionKey] || {};
      section.set("bldSectionStyles", sanitizeSectionStyles(saved.styles));
      applySectionStyleState(section);
    });
  }

  function collectSectionPatches() {
    var result = {};
    var wrapper = editor.DomComponents.getWrapper();

    var expectedSections = BUILDER_SECTIONS[activePage] || {};
    var seenSections = {};

    // Guard: the Layers panel can drop a custom block INSIDE a theme element.
    // Such descendants are not part of the before/after save format and would
    // be silently lost on reload; refuse the save with a clear message instead.
    // Registered nodes (data-bld-node) are exempt: they represent theme
    // elements, which are saved through base-overrides, not section patches.
    var nestedCustom = null;
    wrapper.find("[data-bld-origin='custom']").forEach(function (component) {
      if (nestedCustom) return;
      var componentAttrs = component.getAttributes
        ? component.getAttributes()
        : {};
      if (componentAttrs["data-bld-node"]) return;
      var cursor = component.parent && component.parent();
      var ancestryOk = false;
      while (cursor) {
        var cursorAttrs = cursor.getAttributes
          ? cursor.getAttributes()
          : {};
        if (cursorAttrs["data-bld-origin"] === "custom") {
          cursor = cursor.parent && cursor.parent();
          continue;
        }
        ancestryOk = cursorAttrs["data-bld-type"] === "section";
        cursor = null;
      }
      if (!ancestryOk) {
        nestedCustom = component;
      }
    });
    if (nestedCustom) {
      throw new Error(
        "A custom element is nested inside a theme element. Drag it back into the section before saving.",
      );
    }

    wrapper.components().each(function (section) {
      var attrs = section.getAttributes();
      var sectionKey = attrs["data-bld-key"];
      if (!sectionKey) {
        // Skip UI helper nodes such as the empty-canvas placeholder that
        // updateEmptyState() appends for pages with no components.
        var sectionClasses = section.getClasses ? section.getClasses() : [];
        if (sectionClasses.indexOf("empty-canvas-placeholder") !== -1) {
          return;
        }
        throw new Error("The canvas contains an unknown page section.");
      }
      if (
        !Object.prototype.hasOwnProperty.call(expectedSections, sectionKey)
      ) {
        throw new Error("The canvas contains an unknown page section.");
      }
      if (seenSections[sectionKey]) {
        throw new Error(
          'The canvas contains duplicate section "' + sectionKey + '".',
        );
      }
      seenSections[sectionKey] = true;

      var before = [];
      var after = [];
      var baseSeen = false;

      section.components().each(function (child) {
        var childAttrs = child.getAttributes();
        if (childAttrs["data-bld-origin"] === "base") {
          baseSeen = true;
          return;
        }
        // Skip components not explicitly marked by the block plugin
        if (!childAttrs["data-bld-origin"]) return;

        var normalized = normalizeSavedComponent(child.toJSON());
        if (!normalized) return;

        if (baseSeen) {
          after.push(normalized);
        } else {
          before.push(normalized);
        }
      });

      var sectionStyleState = sanitizeSectionStyles(
        section.get("bldSectionStyles"),
      );
      var patch = {
        before: before,
        after: after,
      };
      if (!sectionStylesAreDefault(sectionStyleState)) {
        patch.styles = sectionStyleState;
      }
      result[sectionKey] = patch;
    });

    Object.keys(expectedSections).forEach(function (sectionKey) {
      if (!seenSections[sectionKey]) {
        throw new Error('Required section "' + sectionKey + '" is missing.');
      }
    });

    return result;
  }

  function currentSectionKey(component) {
    var cursor = component;
    while (cursor) {
      var attrs = cursor.getAttributes ? cursor.getAttributes() : {};
      if (attrs["data-bld-type"] === "section" && attrs["data-bld-key"]) {
        return attrs["data-bld-key"];
      }
      cursor = cursor.parent && cursor.parent();
    }
    return "";
  }

  function collectBaseOverrides() {
    var result = {};
    var page = normalizePageSlug(activePage);
    var wrapper = editor.DomComponents.getWrapper();
    // A shared page only renders one audience branch. Retain overrides for
    // nodes absent from that branch so saving it cannot erase the other one.
    wrapper.find('[data-bld-type="section"][data-bld-key]').forEach(function (section) {
      var key = section.getAttributes()["data-bld-key"];
      var retained = section.get("bldLoadedBaseOverrides");
      if (retained && typeof retained === "object" && !Array.isArray(retained)) {
        result[key] = JSON.parse(JSON.stringify(retained));
      }
    });
    var seen = {};

    wrapper.find("[data-bld-node]").forEach(function (component) {
      var attrs = component.getAttributes();
      var nodeId = attrs["data-bld-node"];
      var section = currentSectionKey(component);
      var definition = baseNodeDefinition(page, section, nodeId);
      if (!definition || !section) return;
      seen[section] = seen[section] || {};
      if (!seen[section][nodeId]) {
        if (result[section]) delete result[section][nodeId];
        seen[section][nodeId] = true;
      }

      var capabilities = BaseNodeUtils.definitionCapabilities(definition);
      var initial = component.get("bldBaseInitialState") || {
        styles: {},
        content: "",
        attributes: {},
      };
      var current = {
        styles: Object.assign({}, component.getStyle() || {}),
        content: capabilities.content ? readBaseNodeContent(component) : "",
        attributes: readBaseNodeAttributes(component, capabilities.attributes),
      };
      var override = BaseNodeUtils.diffNodeOverride(
        definition,
        initial,
        current,
      );

      if (!BaseNodeUtils.isEmptyOverride(override)) {
        result[section] = result[section] || {};
        result[section][nodeId] = override;
      }
    });

    Object.keys(result).forEach(function (section) {
      if (!Object.keys(result[section]).length) delete result[section];
    });
    return result;
  }

  // Applies saved theme-content style/content overrides. The target page
  // must be passed explicitly: during a page switch activePage still points
  // at the outgoing page, which would silently skip every override.
  function applyBaseOverrides(overrides, page) {
    if (!overrides || typeof overrides !== "object") return;

    var targetPage = normalizePageSlug(page || activePage);
    var wrapper = editor.DomComponents.getWrapper();
    Object.keys(BUILDER_SECTIONS[targetPage] || {}).forEach(function (key) {
      var section = wrapper.find('[data-bld-key="' + key + '"]')[0];
      if (section) {
        // Keep this on the section model so undo/restore snapshots carry it.
        section.set("bldLoadedBaseOverrides", JSON.parse(JSON.stringify(overrides[key] || {})), { silent: true });
      }
    });

    Object.keys(overrides).forEach(function (section) {
      Object.keys(overrides[section] || {}).forEach(function (nodeId) {
        var override = overrides[section][nodeId] || {};
        var definition = baseNodeDefinition(targetPage, section, nodeId);
        if (!definition) return;

        var capabilities = BaseNodeUtils.definitionCapabilities(definition);

        baseNodeComponents(section, nodeId).forEach(function (component) {
          if (override.styles && typeof override.styles === "object") {
            component.setStyle(
              Object.assign({}, component.getStyle() || {}, override.styles),
            );
          }
          if (capabilities.content && typeof override.content === "string") {
            writeBaseNodeContent(component, override.content);
          }
          if (override.attributes && typeof override.attributes === "object") {
            var allowed = {};
            capabilities.attributes.forEach(function (name) {
              if (typeof override.attributes[name] === "string") {
                allowed[name] = override.attributes[name];
              }
            });
            component.addAttributes(allowed);
          }
        });
      });
    });
  }

  function updateBaseNodeGroup(component, callback) {
    var attrs = component.getAttributes();
    var nodeId = attrs["data-bld-node"];
    var section = currentSectionKey(component);
    if (!nodeId || !section) {
      callback(component);
      return;
    }
    baseNodeComponents(section, nodeId).forEach(callback);
  }

  function formatValidationErrors(details) {
    if (!Array.isArray(details) || details.length === 0) {
      return "";
    }

    return details
      .slice(0, 5)
      .map(function (item) {
        var subject =
          item.block_id ||
          item.node_id ||
          item.section ||
          item.path ||
          "Change";
        return subject + ": " + (item.message || item.code);
      })
      .join("\n");
  }

  function showBuilderErrorPanel(message, details) {
    var panel = document.getElementById("builderErrorPanel");
    if (!panel) return;

    var titleEl = panel.querySelector(".builder-error-panel__title");
    var detailsEl = panel.querySelector(".builder-error-panel__details");
    var toggleEl = panel.querySelector(".builder-error-panel__toggle");
    if (titleEl) titleEl.textContent = message || "Something went wrong";
    if (detailsEl) {
      detailsEl.textContent = details || "";
      // Technical details stay collapsed so a non-technical user sees a plain
      // message first and can reveal the raw error only if support asks.
      detailsEl.hidden = true;
    }
    if (toggleEl) {
      toggleEl.hidden = !details;
      toggleEl.setAttribute("aria-expanded", "false");
      toggleEl.textContent = "Show technical details";
    }
    panel.classList.add("is-visible");
  }

  function hideBuilderErrorPanel() {
    var panel = document.getElementById("builderErrorPanel");
    if (panel) panel.classList.remove("is-visible");
  }

  (function setupBuilderErrorPanelToggle() {
    var panel = document.getElementById("builderErrorPanel");
    if (!panel) return;
    var toggleEl = panel.querySelector(".builder-error-panel__toggle");
    var detailsEl = panel.querySelector(".builder-error-panel__details");
    if (!toggleEl || !detailsEl) return;
    on(toggleEl, "click", function () {
      var expanded = toggleEl.getAttribute("aria-expanded") === "true";
      toggleEl.setAttribute("aria-expanded", expanded ? "false" : "true");
      detailsEl.hidden = expanded;
      toggleEl.textContent = expanded
        ? "Show technical details"
        : "Hide technical details";
    });
  })();

  function normalizeStyleDeclarations(style) {
    var result = {};

    function addDeclaration(property, value) {
      property = String(property || "")
        .trim()
        .toLowerCase();
      if (!/^(--[a-z0-9-]+|[a-z][a-z0-9-]*)$/.test(property)) return;
      if (value === undefined || value === null) return;
      result[property] = String(value).trim();
    }

    function parseDeclarationText(text) {
      String(text || "")
        .split(";")
        .forEach(function (declaration) {
          var separator = declaration.indexOf(":");
          if (separator <= 0) return;
          addDeclaration(
            declaration.slice(0, separator),
            declaration.slice(separator + 1),
          );
        });
    }

    if (typeof style === "string") {
      parseDeclarationText(style);
      return result;
    }

    if (Array.isArray(style)) {
      style.forEach(function (entry) {
        if (typeof entry === "string") {
          parseDeclarationText(entry);
        } else if (entry && typeof entry === "object") {
          Object.keys(entry).forEach(function (property) {
            addDeclaration(property, entry[property]);
          });
        }
      });
      return result;
    }

    if (style && typeof style === "object") {
      Object.keys(style).forEach(function (property) {
        addDeclaration(property, style[property]);
      });
    }

    return result;
  }

  function serializeCssRule(rule) {
    var json = rule && typeof rule.toJSON === "function" ? rule.toJSON() : {};
    var selectorsModel =
      rule && typeof rule.get === "function" ? rule.get("selectors") : null;
    var selectors =
      selectorsModel && typeof selectorsModel.toJSON === "function"
        ? selectorsModel.toJSON()
        : Array.isArray(json.selectors)
          ? json.selectors
          : [];
    var style =
      rule && typeof rule.getStyle === "function"
        ? rule.getStyle()
        : json.style;

    var serialized = {
      selectors: selectors,
      style: normalizeStyleDeclarations(style),
    };

    ["state", "atRuleType", "mediaText"].forEach(function (key) {
      var value =
        rule && typeof rule.get === "function" ? rule.get(key) : json[key];
      if (value !== undefined && value !== null && String(value) !== "") {
        serialized[key] = String(value);
      }
    });

    return serialized;
  }

  var _cssWarned = false;

  function serializeCssRules() {
    var cssComposer = editor.CssComposer || editor.Css;
    if (!cssComposer || typeof cssComposer.getAll !== "function") {
      return [];
    }

    var rules = cssComposer.getAll();
    var models = Array.isArray(rules)
      ? rules
      : Array.isArray(rules.models)
        ? rules.models
        : [];

    var skipped = 0;
    var serialized = models.map(serializeCssRule).filter(function (rule) {
      if (!Array.isArray(rule.selectors) || rule.selectors.length === 0) {
        return false;
      }
      if (Object.keys(rule.style).length === 0) {
        return false;
      }
      // Component-bound rules use #id selectors; they are never storable by
      // design and must be skipped SILENTLY (the warning below is only for
      // unexpected selectors such as unstable Advanced-tab selectors).
      // NOTE: rule.toJSON() serializes selectors as plain strings ("#ihkh"),
      // while live selector models are objects with a type field — both
      // shapes must be recognized.
      var allIdSelectors = rule.selectors.every(function (sel) {
        if (typeof sel === "string") {
          return sel.charAt(0) === "#";
        }
        return (
          sel && typeof sel === "object" && String(sel.type || "") === "id"
        );
      });
      if (allIdSelectors) {
        // GrapesJS moves component JSON styles into temporary #id rules.
        // Persist custom elements using their stable instance classes so
        // their original block design survives save, reload and publish.
        var stableSelectors = rule.selectors.map(function (sel) {
          var id = typeof sel === "string" ? sel.slice(1) : sel.name;
          var component = editor.DomComponents.getById(id);
          var attrs = component && component.getAttributes();
          var instance = attrs && attrs["data-bld-instance"];
          return attrs && attrs["data-bld-origin"] === "custom" &&
            /^bld-[a-z0-9-]{8,64}$/.test(String(instance || ""))
            ? "bld-i-" + instance : null;
        });
        if (stableSelectors.some(function (selector) { return !selector; })) {
          return false;
        }
        rule.selectors = stableSelectors;
      }
      // Only keep rules with stable class selectors
      var allStable = rule.selectors.every(function (sel) {
        var name = (sel.name || sel || "").toString();
        return /^bld-i-bld-[a-z0-9-]{8,64}$/.test(name);
      });
      if (!allStable) {
        // "Builder styles could not be serialized. No data was saved." was the
        // legacy hard-fail behavior; skip unstable rules instead so a single
        // Advanced-tab edit can never block saving the whole page.
        skipped += 1;
        return false;
      }
      rule.selectors = rule.selectors.map(function (selector) {
        return typeof selector === "string"
          ? { name: selector, type: 1 } : selector;
      });
      return true;
    });

    if (skipped > 0) {
      if (!_cssWarned) {
        toast(
          "Some Advanced-tab styles use selectors the theme cannot store (" +
            skipped +
            " rule(s)). These styles were not saved. Use the Design tab for styles that persist.",
          "warn",
          8000,
        );
        _cssWarned = true;
      }
    } else {
      _cssWarned = false;
    }

    return serialized;
  }

  var INSTANCE_ID_PATTERN = /^bld-[a-z0-9-]{8,64}$/;

  // Serialization preflight (Step 14): every custom node below a registered
  // section must carry a valid data-bld-instance and IDs must be unique.
  // Corrupt imported data is reported before save; duplicates are never
  // silently renumbered at publish time.
  function assertSerializedInstanceIds(payload) {
    var seen = {};

    function walk(nodes, sectionKey, slot, path) {
      if (!Array.isArray(nodes)) return;
      nodes.forEach(function (node, index) {
        if (!node || typeof node !== "object") return;
        var nodePath =
          sectionKey + "/" + slot + "/" + path + index;
        var type = String(node.type || "");
        var attrs =
          node.attributes && typeof node.attributes === "object"
            ? node.attributes
            : {};
        var instance = attrs["data-bld-instance"];
        if (type !== "bld-section") {
          if (
            typeof instance !== "string" ||
            !INSTANCE_ID_PATTERN.test(instance)
          ) {
            throw new Error(
              "The canvas contains an element without a stable ID at " +
                nodePath +
                ". Reload the page and try again.",
            );
          }
        }
        if (typeof instance === "string" && INSTANCE_ID_PATTERN.test(instance)) {
          if (Object.prototype.hasOwnProperty.call(seen, instance)) {
            var duplicateError = new Error(
              "Two elements share the same ID. Duplicate one again or reload the page before saving.",
            );
            duplicateError.code = "INSTANCE_ID_DUPLICATE";
            duplicateError.details = {
              instance: instance,
              first: seen[instance],
              second: nodePath,
            };
            throw duplicateError;
          }
          seen[instance] = nodePath;
        }
        if (Array.isArray(node.components)) {
          walk(node.components, sectionKey, slot, nodePath + "/");
        }
      });
    }

    var sections = payload && payload.sections;
    if (!sections || typeof sections !== "object") return;
    Object.keys(sections).forEach(function (sectionKey) {
      var patch = sections[sectionKey] || {};
      walk(patch.before, sectionKey, "before", "");
      walk(patch.after, sectionKey, "after", "");
    });
  }

  // The server validator accepts at most 250 components per saved layout
  // (core/lib/theme_builder_validator.php). Keep the exact same budget on the
  // client so a very long page fails with plain-language guidance before the
  // request is sent, instead of a technical 422 after the user's work.
  var MAX_LAYOUT_COMPONENT_COUNT = 250;

  function countSerializedComponents(components) {
    var count = 0;
    function walk(list) {
      if (!Array.isArray(list)) return;
      list.forEach(function (component) {
        if (!component || typeof component !== "object") return;
        count += 1;
        var attrs = component.attributes || {};
        if (isDynamicPreviewBlockId(attrs["data-bld-block-id"] || component.type)) {
          return; // preview rows are not serialized, so they do not count
        }
        walk(component.components);
      });
    }
    walk(components);
    return count;
  }

  function layoutComponentCount(payload) {
    var sections = payload && payload.sections;
    if (!sections || typeof sections !== "object") return 0;
    var count = 0;
    Object.keys(sections).forEach(function (key) {
      var patch = sections[key] || {};
      count += countSerializedComponents(patch.before);
      count += countSerializedComponents(patch.after);
    });
    return count;
  }

  function pageComponentLimitMessage() {
    return (
      "This page is full (" +
      MAX_LAYOUT_COMPONENT_COUNT +
      " elements maximum). Remove a section you no longer need, or build the rest on another page."
    );
  }

  // Single budget gate for every insertion path (click add, replace selected
  // section, ready-made page/makeover). Without this, replace/makeover could
  // exceed the server cap and the owner only found out at save time.
  function ensureInsertionBudget(incomingContents, removedModels) {
    var incoming;
    try {
      incoming = countSerializedComponents(incomingContents || []);
    } catch (incomingError) {
      toast(
        "That layout could not be prepared. Reload the builder and try again.",
        "error",
        5000,
      );
      return false;
    }
    var removed = 0;
    if (removedModels && removedModels.length) {
      try {
        removed = countSerializedComponents(
          JSON.parse(JSON.stringify(removedModels)),
        );
      } catch (removedError) {
        removed = 0;
      }
    }
    var current;
    try {
      current = layoutComponentCount({ sections: collectSectionPatches() });
    } catch (collectError) {
      toast(
        "The page could not be checked. Reload the builder and try again.",
        "warn",
        5000,
      );
      return false;
    }
    if (current - removed + incoming > MAX_LAYOUT_COMPONENT_COUNT) {
      toast(pageComponentLimitMessage(), "warn", 6500);
      return false;
    }
    return true;
  }

  function buildSavePayload(page) {
    // Sync all base node content overrides from live DOM before collecting
    var wrapper = editor.DomComponents.getWrapper();
    if (wrapper) {
      wrapper.find("[data-bld-node]").forEach(function (component) {
        syncBaseNodeContentOverride(component);
      });
    }
    var stylesArr = serializeCssRules();

    var payload = {
      "bld-schema-version": BUILDER_SCHEMA_VERSION,
      "bld-mode": BUILDER_MODE,
      "bld-page": page,
      "bld-theme": THEME_NAME,
      sections: collectSectionPatches(),
      "base-overrides": collectBaseOverrides(),
      "gjs-styles": stylesArr,
    };

    if (!payload.sections || Array.isArray(payload.sections)) {
      throw new Error("Builder could not collect page sections.");
    }
    if (
      !payload["base-overrides"] ||
      Array.isArray(payload["base-overrides"])
    ) {
      throw new Error("Builder could not collect theme styles.");
    }
    if (!Array.isArray(payload["gjs-styles"])) {
      throw new Error("Builder styles are not in a saveable format.");
    }

    // Fail before any request is sent when instance IDs are missing or
    // duplicated in what we are about to save.
    assertSerializedInstanceIds(payload);

    // Fail before the request when the page outgrew the server's component
    // budget. A technical 422 would otherwise arrive after the user finished
    // their work.
    var componentCount = layoutComponentCount(payload);
    if (componentCount > MAX_LAYOUT_COMPONENT_COUNT) {
      var limitError = new Error(pageComponentLimitMessage());
      limitError.code = "COMPONENT_LIMIT";
      limitError.details = { count: componentCount };
      throw limitError;
    }

    return payload;
  }

  function storePayloadToServer(page, payload, expectedChecksum) {
    var requestPayload = Object.assign({}, payload);
    if (expectedChecksum) {
      requestPayload.expected_checksum = expectedChecksum;
    }

    return requestBuilderJson(getEndpoints(page).save, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
      credentials: "same-origin",
      body: JSON.stringify(requestPayload),
    }).then(function (res) {
      return Object.assign(res || {}, { page: page });
    });
  }

  // storeToServer removed - use buildSavePayload + storePayloadToServer

  // -- Mount GrapesJS panels into our custom containers -----
  var _libraryFilter = null;
  var _libraryRenderedSignature = "";

  function blockLibrarySignature(blocks) {
    return blocks.map(function (block) {
      return block.get("id");
    }).join("|");
  }

  function renderBlockLibrary() {
    var blocks = SectionLibrary.orderedBlocks(editor);
    _libraryRenderedSignature = blockLibrarySignature(blocks);
    return editor.BlockManager.render(blocks);
  }

  function refreshBlockLibrary() {
    var host = document.getElementById("blocksContainer");
    if (!host || !_managersDidMount) return;

    var blocks = SectionLibrary.orderedBlocks(editor);
    var signature = blockLibrarySignature(blocks);

    if (signature !== _libraryRenderedSignature) {
      var scrollTop = host.scrollTop;
      var focused = document.activeElement;
      var focusedId = focused && host.contains(focused)
        ? focused.getAttribute("data-id")
        : null;

      _libraryRenderedSignature = signature;
      var rendered = editor.BlockManager.render(blocks);
      if (rendered) host.replaceChildren(rendered);
      host.scrollTop = scrollTop;

      if (focusedId) {
        $$(".gjs-block", host).some(function (card) {
          if (card.getAttribute("data-id") !== focusedId) return false;
          card.focus({ preventScroll: true });
          return true;
        });
      }
    }

    if (_libraryFilter) _libraryFilter();
    updateHiddenBlocksNote();
  }

  var _managersDidMount = false;
  function mountManagers() {
    if (_managersDidMount) return; // Prevent double-mount
    _managersDidMount = true;

    var bm = editor.BlockManager;
    var sm = editor.StyleManager;
    var tm = editor.TraitManager;
    var lm = editor.LayerManager || editor.Layers;
    var sel = editor.SelectorManager;
    setupLayerRename();

    var blocksHost = document.getElementById("blocksContainer");
    var stylesHost = document.getElementById("stylesContainer");
    var selectorsHost = document.getElementById("selectorsContainer");
    var traitsHost = document.getElementById("traitsContainer");
    var layersHost = document.getElementById("layersContainer");

    var bmEl = bm ? renderBlockLibrary() : null;
    var selEl = sel ? sel.render() : null;
    var smEl = sm ? sm.render() : null;
    if (tm && typeof tm.addType === "function") {
      // Date setting (YYYY-MM-DD). Stored as plain text, read by the renderer.
      tm.addType("bld-date", {
        createInput: function (opts) {
          var input = document.createElement("input");
          input.type = "date";
          input.className = "gjs-trt-trait__input bld-trait-date";
          input.value = String(opts.trait.getValue() || "");
          return input;
        },
        onUpdate: function (opts) {
          opts.elInput.value = String(opts.trait.getValue() || "");
        },
      });
      // Service checklist (5.1): the stored value is a comma list of service numbers.
      tm.addType("bld-services", {
        createInput: function (opts) {
          var wrap = document.createElement("div");
          wrap.className = "bld-trait-services";
          var search = document.createElement("input");
          search.type = "search";
          search.placeholder = "Search services";
          search.setAttribute("aria-label", "Search services");
          var list = document.createElement("div");
          list.className = "bld-trait-services__list";
          var hidden = document.createElement("input");
          hidden.type = "hidden";
          hidden.className = "bld-trait-services__value";
          hidden.value = String(opts.trait.getValue() || "");
          wrap.appendChild(search);
          wrap.appendChild(list);
          wrap.appendChild(hidden);
          var rows = [];
          var chosen = function () {
            return hidden.value.split(",").map(function (v) { return v.trim(); }).filter(Boolean);
          };
          var write = function (ids) {
            hidden.value = ids.join(",");
            hidden.dispatchEvent(new Event("change", { bubbles: true }));
          };
          var draw = function () {
            var query = String(search.value || "").toLowerCase().trim();
            var picked = chosen();
            list.textContent = "";
            rows.forEach(function (row) {
              var text = (row.service_name + " " + row.category_name).toLowerCase();
              if (query && text.indexOf(query) === -1) return;
              var label = document.createElement("label");
              label.className = "bld-trait-services__row";
              var box = document.createElement("input");
              box.type = "checkbox";
              box.checked = picked.indexOf(row.service_id) !== -1;
              box.addEventListener("change", function () {
                var ids = chosen().filter(function (v) { return v !== row.service_id; });
                if (box.checked) ids.push(row.service_id);
                write(ids);
              });
              var name = document.createElement("span");
              name.textContent = "#" + row.service_id + " " + row.service_name + " (" + row.category_name + ")";
              label.appendChild(box);
              label.appendChild(name);
              list.appendChild(label);
            });
            if (!list.childNodes.length) {
              var empty = document.createElement("p");
              empty.textContent = rows.length ? "No services match." : "Loading services\u2026";
              list.appendChild(empty);
            }
          };
          search.addEventListener("input", draw);
          requestBuilderJson(getEndpoints(activePage).servicesList, { method: "GET", credentials: "same-origin" })
            .then(function (res) { rows = (res && res.items) || []; draw(); })
            .catch(function () { list.textContent = "Services could not be loaded."; });
          return wrap;
        },
        onUpdate: function (opts) {
          var field = opts.elInput.querySelector(".bld-trait-services__value");
          if (field) field.value = String(opts.trait.getValue() || "");
        },
        onEvent: function (opts) {
          var field = opts.elInput.querySelector(".bld-trait-services__value");
          if (field) opts.trait.setTargetValue(field.value);
        },
      });
    }
    var tmEl = tm ? tm.render() : null;
    var lmEl = lm && typeof lm.render === "function" ? lm.render() : null;

    if (bmEl && blocksHost) blocksHost.appendChild(bmEl);
    if (selEl && selectorsHost) selectorsHost.appendChild(selEl);
    if (smEl && stylesHost) stylesHost.appendChild(smEl);
    var blockSettingsBody = document.getElementById("bldBlockSettingsBody");
    if (tmEl && blockSettingsBody && isDesignerV2()) {
      blockSettingsBody.appendChild(tmEl);
      setupBlockSettingsVisibility();
    } else if (tmEl && traitsHost) {
      traitsHost.appendChild(tmEl);
    }
    if (lmEl && layersHost) layersHost.appendChild(lmEl);
    enhanceLayerDragHints();
    setupLayerDragAssist();
    setupDropIndicatorMirror();
    setupSmoothCanvasDragScroll();

    setupBlockClickToAdd();
    editor.on("smm:library-policy-applied", refreshBlockLibrary);

    // Also display component count in canvas footer when selection changes
    function updateComponentCount() {
      var wrapper = editor.DomComponents.getWrapper();
      var n = wrapper ? wrapper.components().length : 0;
      var el = document.getElementById("crumbSelected");
      if (el && editor.getSelected() === null) {
        el.textContent = "body (" + n + " components)";
      }
    }
    var componentCountFrame = null;
    editor.on("component:add component:remove", function () {
      if (componentCountFrame !== null) return;
      componentCountFrame = requestAnimationFrame(function () {
        componentCountFrame = null;
        updateComponentCount();
      });
    });
  }

  // -- Layers panel: drag affordances + canvas drop assist -----
  // 1) A lock icon marks rows that cannot be moved (sections, theme
  //    elements) so the difference from draggable custom-block rows is
  //    obvious at a glance. 2) While dragging a row, the canvas follows by
  //    scrolling the target element into view and a "Block Insert Here"
  //    divider is drawn inside the canvas at the prospective drop position.
  var LAYER_LOCK_SVG =
    '<svg viewBox="0 0 24 24" width="10" height="10" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Zm3 4a1.75 1.75 0 0 1 1 3.2V19h-2v-1.8a1.75 1.75 0 0 1 1-3.2Z"/></svg>';

  var layerDragRefresh = null;

  // GrapesJS layer-row views store their component model on the row element
  // via their bundled jQuery ($el.data('model')). window.grapesjs.$ is that
  // exact jQuery instance, so this resolves the component for ANY row
  // (wrapper, sections, textnodes, custom blocks).
  function layerRowModel(row) {
    var gjq = window.grapesjs && window.grapesjs.$;
    if (!gjq || !row) return null;
    try {
      return gjq(row).data("model") || null;
    } catch (err) {
      return null;
    }
  }

  // Row-scoped icon host: the row's OWN .gjs-layer-item-right. Plain
  // row.querySelector() would also match icon elements of NESTED child
  // rows (a locked section row would grab its inner widget's handle), so
  // walk direct children only.
  function rowIconHost(row) {
    var item = null;
    for (var i = 0; i < row.children.length; i++) {
      if (row.children[i].classList && row.children[i].classList.contains("gjs-layer-item")) {
        item = row.children[i];
        break;
      }
    }
    if (!item) return null;
    for (var k = 0; k < item.children.length; k++) {
      if (item.children[k].classList && item.children[k].classList.contains("gjs-layer-item-right")) {
        return item.children[k];
      }
    }
    return null;
  }

  // Shared "Insert Block here" band drawn inside the canvas iframe. Used
  // by the layer drag assist and by block drags from the blocks panel.
  // The band is centered on the insert boundary line, spans the target
  // width and shows the label between two border lines on purple.
  var layerDropIndicator = null;
  var layerDropIndicatorDoc = null;
  var layerDropDragging = false;
  var LAYER_DROP_BAND_HEIGHT = 26;

  function ensureLayerDropIndicator(doc) {
    if (layerDropIndicator && layerDropIndicatorDoc === doc && layerDropIndicator.isConnected) {
      return layerDropIndicator;
    }
    var band = doc.createElement("div");
    band.className = "bld-layer-drop-indicator";
    band.setAttribute("data-gjs-selectable", "false");
    band.setAttribute("data-gjs-removable", "false");
    band.textContent = "Insert element here";
    band.style.cssText = [
      "position:absolute",
      "left:0",
      "top:0",
      "height:" + LAYER_DROP_BAND_HEIGHT + "px",
      "display:none",
      "pointer-events:none",
      "z-index:99999",
      "box-sizing:border-box",
      "background:#a855f7",
      "border-top:2px solid #7c3aed",
      "border-bottom:2px solid #7c3aed",
      "border-radius:3px",
      "color:#ffffff",
      "font:600 11px/22px Inter,sans-serif",
      "letter-spacing:0.03em",
      "text-align:center",
      "white-space:nowrap",
      "overflow:hidden",
      "text-overflow:ellipsis",
    ].join(";");
    doc.body.appendChild(band);
    layerDropIndicator = band;
    layerDropIndicatorDoc = doc;
    return band;
  }

  function positionLayerDropIndicator(doc, left, centerY, width) {
    var band = ensureLayerDropIndicator(doc);
    band.style.left = Math.round(left) + "px";
    band.style.width = Math.max(150, Math.round(width)) + "px";
    band.style.top = Math.round(centerY - LAYER_DROP_BAND_HEIGHT / 2) + "px";
    band.style.display = "block";
  }

  function hideLayerDropIndicator() {
    if (layerDropIndicator) layerDropIndicator.style.display = "none";
  }

  // Continuous, retargetable canvas scrolling: instead of restarting a
  // scrollIntoView smooth animation on every target change (which stutters
  // and fights itself while dragging), one rAF loop eases the canvas
  // scroll position toward the latest target every frame.
  var canvasScrollAnim = null;

  function smoothScrollCanvasTo(win, targetY) {
    var docEl = win.document.documentElement;
    var max = Math.max(0, docEl.scrollHeight - docEl.clientHeight);
    var capped = Math.max(0, Math.min(targetY, max));
    if (!canvasScrollAnim || canvasScrollAnim.win !== win) {
      canvasScrollAnim = { win: win, target: capped, raf: null };
    }
    canvasScrollAnim.target = capped;
    if (canvasScrollAnim.raf) return;
    var step = function () {
      canvasScrollAnim.raf = null;
      var cur = canvasScrollAnim.win.pageYOffset;
      var diff = canvasScrollAnim.target - cur;
      if (Math.abs(diff) < 1.2) {
        canvasScrollAnim.win.scrollTo(0, canvasScrollAnim.target);
        return;
      }
      canvasScrollAnim.win.scrollTo(0, cur + diff * 0.18);
      canvasScrollAnim.raf = requestAnimationFrame(step);
    };
    canvasScrollAnim.raf = requestAnimationFrame(step);
  }

  // Band used while the VENDOR drags (blocks panel, canvas moves). It is
  // appended as a sibling of the vendor's own placeholder inside the SAME
  // parent-page .gjs-tools overlay, one z-level ABOVE the vendor's ghost
  // and highlighter — so nothing can cover it — and needs no coordinate
  // conversion at all.
  var dropMirrorBand = null;

  function hideDropMirrorBand() {
    if (dropMirrorBand) dropMirrorBand.style.display = "none";
  }

  function positionDropMirrorBand(placer, rect) {
    var host = placer.parentElement;
    if (!host) {
      hideDropMirrorBand();
      return;
    }
    if (!dropMirrorBand || dropMirrorBand.parentElement !== host) {
      if (dropMirrorBand && dropMirrorBand.parentElement) dropMirrorBand.remove();
      dropMirrorBand = document.createElement("div");
      dropMirrorBand.className = "bld-layer-drop-indicator";
      dropMirrorBand.textContent = "Insert element here";
      dropMirrorBand.style.cssText = [
        "position:absolute",
        "left:0",
        "top:0",
        "height:" + LAYER_DROP_BAND_HEIGHT + "px",
        "display:none",
        "pointer-events:none",
        "z-index:2147483001",
        "box-sizing:border-box",
        "background:#a855f7",
        "border-top:2px solid #7c3aed",
        "border-bottom:2px solid #7c3aed",
        "border-radius:3px",
        "color:#ffffff",
        "font:600 11px/22px Inter,sans-serif",
        "letter-spacing:0.03em",
        "text-align:center",
        "white-space:nowrap",
        "overflow:hidden",
        "text-overflow:ellipsis",
      ].join(";");
      host.appendChild(dropMirrorBand);
    }
    var base = dropMirrorBand.offsetParent || host;
    var baseRect = base.getBoundingClientRect();
    var left = rect.left - baseRect.left + (base.scrollLeft || 0);
    var top =
      rect.top -
      baseRect.top +
      (base.scrollTop || 0) +
      rect.height / 2 -
      LAYER_DROP_BAND_HEIGHT / 2;
    dropMirrorBand.style.left = Math.round(left) + "px";
    dropMirrorBand.style.top = Math.round(top) + "px";
    dropMirrorBand.style.width = Math.max(150, Math.round(rect.width)) + "px";
    dropMirrorBand.style.display = "block";
  }

  function syncLayerDragRows() {
    if (typeof layerDragRefresh === "function") layerDragRefresh();
  }

  // Show the human label of registered theme nodes / sections in the Layers
  // tree instead of raw component names ("Div", "Box", "Text").
  function applyLayerFriendlyNames() {
    var lm = editor.LayerManager;
    var dc = editor.DomComponents;
    if (!lm || typeof lm.setName !== "function" || !dc) return;
    function walk(cmp) {
      if (!cmp || typeof cmp.getAttributes !== "function") return;
      var attrs = cmp.getAttributes();
      var label =
        attrs["data-bld-custom-label"] ||
        attrs["data-bld-node-label"] ||
        attrs["data-bld-label"] ||
        "";
      if (label && lm.getName(cmp) !== label) {
        lm.setName(cmp, label);
      }
      var kids = cmp.components ? cmp.components() : null;
      if (kids && kids.models) kids.models.forEach(walk);
    }
    walk(dc.getWrapper());
  }

  // Double-click a layer row to rename a custom block; built-in theme parts
  // keep their protected names.
  function setupLayerRename() {
    var host = document.getElementById("layersContainer");
    if (!host || host.getAttribute("data-rename-ready") === "1") return;
    host.setAttribute("data-rename-ready", "1");
    host.addEventListener("dblclick", function (event) {
      var titleEl =
        event.target && event.target.closest
          ? event.target.closest(".gjs-layer-title")
          : null;
      if (!titleEl) return;
      var row = titleEl.closest(".gjs-layer");
      var model = row ? layerRowModel(row) : null;
      if (!model || typeof model.getAttributes !== "function") return;
      var attrs = model.getAttributes();
      if (attrs["data-bld-origin"] !== "custom") {
        toast(
          I18N.t(
            "outline.customOnly",
            "Only your own sections and elements can be renamed here.",
          ),
          "info",
          2600,
        );
        return;
      }
      event.preventDefault();
      var current = String(titleEl.textContent || "").trim();
      var input = document.createElement("input");
      input.type = "text";
      input.value = current;
      input.maxLength = 60;
      input.className = "bld-layer-rename";
      titleEl.textContent = "";
      titleEl.appendChild(input);
      input.focus();
      input.select();
      var done = false;
      function commit(save) {
        if (done) return;
        done = true;
        var next = String(input.value || "").trim();
        if (save && next && next !== current) {
          model.addAttributes({ "data-bld-custom-label": next });
          if (editor.LayerManager && editor.LayerManager.setName) {
            editor.LayerManager.setName(model, next);
          }
          markDirty();
          titleEl.textContent = next;
          toast(
            I18N.t("outline.renamed", 'Renamed to "{name}".', {
              name: next,
            }),
            "success",
            2000,
          );
        } else {
          titleEl.textContent = current;
        }
      }
      input.addEventListener("keydown", function (keyEvent) {
        if (keyEvent.key === "Enter") {
          keyEvent.preventDefault();
          commit(true);
        } else if (keyEvent.key === "Escape") {
          commit(false);
        }
      });
      input.addEventListener("blur", function () {
        commit(true);
      });
    });
  }

  function enhanceLayerDragHints() {
    var host = document.getElementById("layersContainer");
    if (!host || host.getAttribute("data-drag-hints") === "1") return;
    host.setAttribute("data-drag-hints", "1");

    function ensureLegend() {
      if (host.querySelector(".bld-layers-legend")) return;
      var legend = document.createElement("div");
      legend.className = "bld-layers-legend";
      legend.innerHTML =
        '<span class="bld-layers-legend__grip">\u22EE\u22EE</span>' +
        "<span>Drag to reorder</span>" +
        '<span class="bld-layers-legend__lock">' +
        LAYER_LOCK_SVG +
        "</span>" +
        "<span>Fixed element</span>";
      host.insertBefore(legend, host.firstChild);
    }

    function refresh() {
      ensureLegend();
      var rows = host.querySelectorAll(".gjs-layer");
      Array.prototype.forEach.call(rows, function (row) {
        var model = layerRowModel(row);
        // Fail-open: if the component cannot be resolved, leave the row
        // exactly as the vendor rendered it — never disarm a real handle.
        if (!model || typeof model.get !== "function") return;
        // Reconcile only rows whose icon area exists; if it is missing
        // mid-render, leave the row untouched until the next pass.
        var right = rowIconHost(row);
        if (!right) return;
        var isDraggable = model.get("draggable") === true;
        var realHandle = right.querySelector(".gjs-layer-move");
        var lock = right.querySelector(".gjs-layer-move-disabled");
        if (isDraggable) {
          if (lock) lock.remove();
          // The vendor handle may be missing here: this reconciler itself
          // removes handles while a row is still locked (e.g. between
          // component:add and component:mount). Re-create an equivalent
          // handle so drags work once the component turns draggable.
          if (!realHandle) {
            realHandle = document.createElement("div");
            realHandle.className = "gjs-layer-move";
            realHandle.setAttribute("data-toggle-move", "");
            var icons = editor.getConfig && editor.getConfig().icons;
            realHandle.innerHTML = (icons && icons.move) || "\u22EE\u22EE";
            right.appendChild(realHandle);
          }
          if (!realHandle.getAttribute("title")) {
            realHandle.setAttribute("title", "Drag to reorder");
          }
          return;
        }
        // GrapesJS 0.21.10 never removes the handle itself (its removal
        // check only inspects direct children but the handle is nested
        // three levels deep — a vendor no-op). Remove it here: without
        // data-toggle-move no sorter drag can start from this row.
        if (realHandle) realHandle.remove();
        if (!lock) {
          lock = document.createElement("div");
          lock.className = "gjs-layer-move-disabled";
          lock.setAttribute("aria-hidden", "true");
          lock.setAttribute("title", "Fixed element — it cannot be reordered");
          lock.innerHTML = LAYER_LOCK_SVG;
          right.appendChild(lock);
        }
      });
    }

    var scheduled = false;
    function schedule() {
      if (scheduled) return;
      scheduled = true;
      requestAnimationFrame(function () {
        scheduled = false;
        refresh();
      });
    }

    // Re-sync when the model's draggable state changes (component:mount
    // runs the builder's lock passes) or rows are re-rendered.
    if (typeof editor.on === "function") {
      editor.on("component:mount component:update component:remove", schedule);
    }

    new MutationObserver(schedule).observe(host, {
      childList: true,
      subtree: true,
    });
    layerDragRefresh = refresh;
    refresh();
  }

  function setupLayerDragAssist() {
    var host = document.getElementById("layersContainer");
    if (!host || host.getAttribute("data-drag-assist") === "1") return;
    host.setAttribute("data-drag-assist", "1");

    var dragging = false;
    var dragRow = null;
    var rafId = null;
    var mouse = { x: 0, y: 0 };
    var lastKey = "";

    function componentEl(cmp) {
      var el = cmp.getEl && cmp.getEl();
      if (!el && cmp.view) el = cmp.view.el;
      return el && el.ownerDocument ? el : null;
    }

    function scrollCanvasToComponent(cmp) {
      var el = componentEl(cmp);
      if (!el) return;
      var bounds = el.getBoundingClientRect();
      // Hidden elements (display:none) have a zero rect — nothing to reveal.
      if (!bounds.width && !bounds.height) return;
      var doc = el.ownerDocument;
      var win = doc.defaultView || window;
      var viewH = doc.documentElement.clientHeight;
      // Only scroll when the target leaves the comfortable middle band;
      // small hops between nearby rows must not jitter the canvas.
      var comfortTop = viewH * 0.2;
      var comfortBottom = viewH * 0.8;
      if ((bounds.top >= comfortTop && bounds.bottom <= comfortBottom) ||
          (bounds.top <= comfortTop && bounds.bottom >= comfortBottom)) return;
      var targetTop =
        bounds.top +
        win.pageYOffset -
        Math.max(48, (viewH - bounds.height) / 2);
      smoothScrollCanvasTo(win, targetTop);
    }

    function positionIndicator(cmp, insertAfter) {
      var el = componentEl(cmp);
      if (!el) {
        hideLayerDropIndicator();
        return;
      }
      var doc = el.ownerDocument;
      if (!doc.body) return;
      var rect = el.getBoundingClientRect();
      // A hidden target (display:none) has a zero rect; an insert band
      // would be meaningless there — hide instead of stacking at 0,0.
      if (!rect.width && !rect.height) {
        hideLayerDropIndicator();
        return;
      }
      var win = doc.defaultView || window;
      var boundary = (insertAfter ? rect.bottom : rect.top) + win.pageYOffset;
      positionLayerDropIndicator(
        doc,
        rect.left + win.pageXOffset,
        boundary,
        rect.width,
      );
    }

    function tick() {
      rafId = null;
      if (!dragging) return;
      var hostRect = host.getBoundingClientRect();
      var insideHost =
        mouse.x >= hostRect.left &&
        mouse.x <= hostRect.right &&
        mouse.y >= hostRect.top &&
        mouse.y <= hostRect.bottom;
      if (insideHost && document.elementFromPoint) {
        var under = document.elementFromPoint(mouse.x, mouse.y);
        var row = under && under.closest ? under.closest(".gjs-layer") : null;
        if (row === dragRow) row = null;
        if (row) {
          var cmp = layerRowModel(row);
          if (cmp) {
            var rect = row.getBoundingClientRect();
            var insertAfter = mouse.y > rect.top + rect.height / 2;
            var key = String(cmp.cid || "") + ":" + insertAfter;
            if (key !== lastKey) {
              lastKey = key;
              scrollCanvasToComponent(cmp);
            }
            positionIndicator(cmp, insertAfter);
          }
        }
      } else {
        hideLayerDropIndicator();
      }
      rafId = requestAnimationFrame(tick);
    }

    function onPointerMove(ev) {
      mouse.x = ev.clientX;
      mouse.y = ev.clientY;
    }

    function onTouchMove(ev) {
      if (ev.touches && ev.touches[0]) {
        mouse.x = ev.touches[0].clientX;
        mouse.y = ev.touches[0].clientY;
      }
    }

    function startDrag(sourceRow) {
      var sourceModel = layerRowModel(sourceRow);
      // Only draggable custom blocks can start a reorder; the assist must
      // never light up for locked theme elements or sections.
      if (!sourceModel || typeof sourceModel.get !== "function") return;
      if (sourceModel.get("draggable") !== true) return;
      dragging = true;
      layerDropDragging = true;
      lastKey = "";
      if (!rafId) rafId = requestAnimationFrame(tick);
    }

    function lockedHandleGuard(ev, row) {
      var model = layerRowModel(row);
      if (model && typeof model.get === "function" && model.get("draggable") === true) {
        return false; // not locked — the vendor drag may proceed
      }
      // Defense in depth: capture phase runs before the vendor sorter's
      // delegated handler, so nothing downstream can start a drag.
      ev.stopPropagation();
      if (typeof ev.preventDefault === "function") ev.preventDefault();
      return true;
    }

    function onMouseDown(ev) {
      var handle =
        ev.target && ev.target.closest
          ? ev.target.closest(".gjs-layer-move")
          : null;
      if (!handle || !handle.hasAttribute("data-toggle-move")) return;
      var row = handle.closest(".gjs-layer");
      if (lockedHandleGuard(ev, row)) return;
      dragRow = row;
      startDrag(row);
    }

    function onTouchStart(ev) {
      var handle =
        ev.target && ev.target.closest
          ? ev.target.closest(".gjs-layer-move")
          : null;
      if (!handle || !handle.hasAttribute("data-toggle-move")) return;
      var row = handle.closest(".gjs-layer");
      if (lockedHandleGuard(ev, row)) return;
      dragRow = row;
      onTouchMove(ev);
      startDrag(row);
    }

    function endDrag() {
      if (!dragging && !rafId) return;
      dragging = false;
      layerDropDragging = false;
      if (canvasScrollAnim && canvasScrollAnim.raf) cancelAnimationFrame(canvasScrollAnim.raf);
      canvasScrollAnim = null;
      dragRow = null;
      lastKey = "";
      if (rafId) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      hideLayerDropIndicator();
    }

    host.addEventListener("mousedown", onMouseDown, true);
    host.addEventListener("touchstart", onTouchStart, true);
    document.addEventListener("mousemove", onPointerMove, true);
    document.addEventListener("touchmove", onTouchMove, true);
    document.addEventListener("mouseup", endDrag, true);
    document.addEventListener("touchend", endDrag, true);
    document.addEventListener("touchcancel", endDrag, true);
  }

  // Mirror the vendor's canvas drop indicator — the .gjs-placeholder line
  // inside the editor's .gjs-tools overlay (parent page) — with the
  // "Insert Block here" band drawn inside the canvas iframe. This runs
  // for EVERY vendor drag: new blocks from the blocks panel (native HTML5
  // drag), moving a block on the canvas, and toolbar moves — they all
  // position that same placeholder element. A cheap interval looks for an
  // active placeholder, then tracks it per animation frame.
  function setupDropIndicatorMirror() {
    if (document.body.getAttribute("data-drop-mirror") === "1") return;
    document.body.setAttribute("data-drop-mirror", "1");

    var tracking = false;
    var rafId = null;

    function stopTracking() {
      tracking = false;
      if (rafId) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      hideDropMirrorBand();
    }

    // Returns true while the vendor placeholder stays visible.
    function update() {
      // The layer-row drag assist owns its own band while it runs.
      if (layerDropDragging || _dragLibraryBlockId) {
        hideDropMirrorBand();
        return false;
      }
      var placer = document.querySelector(".gjs-tools .gjs-placeholder");
      var rect = placer ? placer.getBoundingClientRect() : null;
      if (!placer || !rect || (!rect.width && !rect.height)) {
        hideDropMirrorBand();
        return false;
      }
      positionDropMirrorBand(placer, rect);
      return true;
    }

    function tick() {
      rafId = null;
      if (!tracking) return;
      if (update()) {
        rafId = requestAnimationFrame(tick);
      } else {
        tracking = false;
      }
    }

    setInterval(function () {
      if (tracking || rafId) return;
      if (layerDropDragging || !_canvasGestureActive) return;
      var placer = document.querySelector(".gjs-tools .gjs-placeholder");
      if (!placer) return;
      var rect = placer.getBoundingClientRect();
      if (!rect.width && !rect.height) return;
      tracking = true;
      rafId = requestAnimationFrame(tick);
    }, 120);

    // Safety: clear tracking when the pointer is released anywhere.
    document.addEventListener(
      "mouseup",
      function () {
        if (tracking) stopTracking();
        else hideDropMirrorBand();
      },
      true,
    );
  }

  // The canvas is CSS-scaled. Vendor edge scrolling compares logical iframe
  // pointer coordinates with its scaled rectangle and can scroll in mid-page.
  // Own the public scroll hooks so only the iframe scrolls, at visible edges.
  function setupSmoothCanvasDragScroll() {
    var canvas = editor.Canvas;
    if (!canvas || typeof canvas.startAutoscroll !== "function" ||
        typeof canvas.stopAutoscroll !== "function") return;
    var originalStart = canvas.startAutoscroll;
    var originalStop = canvas.stopAutoscroll;
    var frameId = null;
    var endFrame = null;
    var pointer = null;
    var lastTime = null;
    var boundDocuments = [];
    function updatePointer(event, insideFrame) {
      var point = event.touches && event.touches[0] ? event.touches[0] : event;
      pointer = { x: point.clientX, y: point.clientY, insideFrame: insideFrame };
    }
    function outerMove(event) { updatePointer(event, false); }
    function innerMove(event) { updatePointer(event, true); }
    function tick(time) {
      frameId = null;
      if (!_canvasGestureActive) return;
      var elapsed = lastTime === null ? 0 : Math.min(40, time - lastTime);
      lastTime = time;
      var frame = canvas.getFrameEl();
      if (frame && pointer) {
        var rect = frame.getBoundingClientRect();
        var scale = rect.height / Math.max(1, frame.clientHeight);
        var x = pointer.insideFrame ? rect.left + pointer.x * scale : pointer.x;
        var y = pointer.insideFrame ? rect.top + pointer.y * scale : pointer.y;
        if (scale > 0 && x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom) {
          var edge = Math.min(32, rect.height / 5);
          var relativeY = y - rect.top;
          var speed = relativeY < edge ? -(1 - relativeY / edge)
            : relativeY > rect.height - edge ? 1 - (rect.height - relativeY) / edge : 0;
          if (speed && elapsed && frame.contentWindow) {
            frame.contentWindow.scrollBy(0, speed * 400 * elapsed / 1000 / scale);
          }
        }
      }
      frameId = requestAnimationFrame(tick);
    }
    function start() {
      if (endFrame !== null) { cancelAnimationFrame(endFrame); endFrame = null; }
      originalStop.call(canvas);
      _canvasGestureActive = true;
      document.body.classList.add("builder-is-dragging");
      var doc = canvas.getDocument();
      if (doc && doc.body) doc.body.classList.add("bld-canvas-dragging");
      if (frameId === null) { lastTime = null; frameId = requestAnimationFrame(tick); }
    }
    function stop() {
      originalStop.call(canvas);
      if (frameId !== null) { cancelAnimationFrame(frameId); frameId = null; }
      pointer = null;
      lastTime = null;
      if (endFrame !== null || !_canvasGestureActive) return;
      // Selection during a drop must not open a panel and resize the target.
      endFrame = requestAnimationFrame(function () {
        endFrame = null;
        _canvasGestureActive = false;
        document.body.classList.remove("builder-is-dragging");
        var doc = canvas.getDocument();
        if (doc && doc.body) doc.body.classList.remove("bld-canvas-dragging");
      });
    }
    function bindFrame() {
      var doc = canvas.getDocument();
      if (!doc || boundDocuments.indexOf(doc) !== -1) return;
      boundDocuments.push(doc);
      doc.addEventListener("pointermove", innerMove, { capture: true, passive: true });
      doc.addEventListener("mousemove", innerMove, { capture: true, passive: true });
      doc.addEventListener("dragover", innerMove, { capture: true, passive: true });
      doc.addEventListener("touchmove", innerMove, { capture: true, passive: true });
      doc.addEventListener("mouseup", stop, true);
      doc.addEventListener("touchend", stop, true);
      doc.addEventListener("touchcancel", stop, true);
      doc.addEventListener("keydown", cancelOnEscape, true);
    }
    function cancelOnEscape(event) { if (event.key === "Escape") stop(); }
    canvas.startAutoscroll = start;
    canvas.stopAutoscroll = stop;
    editor.on("block:drag:start", start);
    editor.on("block:drag:stop smm:page-changed", stop);
    editor.on("load canvas:frame:load smm:page-loaded", bindFrame);
    document.addEventListener("pointermove", outerMove, { capture: true, passive: true });
    document.addEventListener("mousemove", outerMove, { capture: true, passive: true });
    document.addEventListener("dragover", outerMove, { capture: true, passive: true });
    document.addEventListener("touchmove", outerMove, { capture: true, passive: true });
    document.addEventListener("mouseup", stop, true);
    document.addEventListener("touchend", stop, true);
    document.addEventListener("touchcancel", stop, true);
    document.addEventListener("keydown", cancelOnEscape, true);
    window.addEventListener("blur", stop);
    bindFrame();
    editor.on("destroy", function () {
      stop();
      if (endFrame !== null) cancelAnimationFrame(endFrame);
      _canvasGestureActive = false;
      canvas.startAutoscroll = originalStart;
      canvas.stopAutoscroll = originalStop;
      document.body.classList.remove("builder-is-dragging");
      [document].concat(boundDocuments).forEach(function (doc) {
        doc.removeEventListener("pointermove", doc === document ? outerMove : innerMove, true);
        doc.removeEventListener("mousemove", doc === document ? outerMove : innerMove, true);
        doc.removeEventListener("dragover", doc === document ? outerMove : innerMove, true);
        doc.removeEventListener("touchmove", doc === document ? outerMove : innerMove, true);
        doc.removeEventListener("mouseup", stop, true);
        doc.removeEventListener("touchend", stop, true);
        doc.removeEventListener("touchcancel", stop, true);
        doc.removeEventListener("keydown", cancelOnEscape, true);
      });
      window.removeEventListener("blur", stop);
    });
  }

  // -- Inspector tabs -----
  function setupTabs() {
    var tabs = $$(".panel-tab");
    var panes = $$(".panel-pane");
    tabs.forEach(function (t) {
      on(t, "click", function () {
        var name = t.dataset.tab;
        var selected = editor.getSelected();
        var selectedAttrs =
          selected && selected.getAttributes ? selected.getAttributes() : {};
        if (
          name === "advanced" &&
          selectedAttrs["data-bld-origin"] === "base"
        ) {
          toast(
            "Use the Design tab for theme elements. Advanced CSS is available for custom elements only.",
            "warn",
            5000,
          );
          return;
        }
        editor.trigger("smm:advanced-mode", name === "advanced");
        tabs.forEach(function (x) {
          x.classList.toggle("is-active", x === t);
          x.setAttribute("aria-selected", x === t ? "true" : "false");
        });
        panes.forEach(function (p) {
          p.hidden = p.dataset.pane !== name;
        });
      });
    });
  }

  // -- Block search filter & Goal categories -----
  function setupBlockSearch() {
    var input = $("#blockSearch");
    var empty = document.getElementById("blockSearchEmpty");
    var host = document.getElementById("blocksContainer");
    var chips = document.getElementById("bldGoalChips");
    var results = document.getElementById("bldLibraryResults");
    var count = document.getElementById("blocksCount");
    var timer = null;
    var activeGoal = isGuidedWorkspace() &&
      !new URLSearchParams(window.location.search).has("page") ? "recommended" : "all";
    if (isGuidedWorkspace() && chips) {
      $$("[data-goal]", chips).forEach(function (button) {
        var active = button.getAttribute("data-goal") === activeGoal;
        button.classList.toggle("is-active", active);
        button.setAttribute("aria-pressed", active ? "true" : "false");
      });
    }
    var categorySnapshot = null;
    var clearSearch = document.getElementById("bldClearSearch");
    var resetLibrary = document.getElementById("bldResetLibrary");

    if (!host) return;

    // The goal chips are a single-row scroller. Wrap it with a right-edge
    // fade so a half-scrolled chip never shows as a clipped glyph.
    if (chips && chips.parentElement &&
      !chips.parentElement.classList.contains("bld-chip-scroller")) {
      var chipScroller = document.createElement("div");
      chipScroller.className = "bld-chip-scroller";
      var chipFade = document.createElement("span");
      chipFade.className = "bld-chip-fade";
      chipFade.setAttribute("aria-hidden", "true");
      chips.parentElement.insertBefore(chipScroller, chips);
      chipScroller.appendChild(chips);
      chipScroller.appendChild(chipFade);
    }

    function categoryModel(groupId) {
      return editor.BlockManager.getCategories().get(
        "library-" + groupId,
      );
    }

    function pageLabelFor(pageSelect) {
      if (pageSelect && pageSelect.selectedOptions.length) {
        return pageSelect.selectedOptions[0].textContent
          .replace(/^[●○]\s*/, "")
          .replace(/\s*\*$/, "")
          .replace(/\s+/g, " ")
          .trim();
      }
      return String(currentPage() || "");
    }

    function blockIdForNode(node) {
      if (!node || node.nodeType !== 1) return "";
      var direct = node.getAttribute("data-id");
      if (direct) return direct;
      var inner = node.querySelector(".gjs-block[data-id]");
      return inner ? inner.getAttribute("data-id") : "";
    }

    // Recommended-first order inside each category. Re-ordering is skipped
    // when the order already matches so a filter pass never churns the DOM
    // (and the card-enhancement MutationObserver) for nothing.
    function sortCategoryBlocks(categoryEl, libraryPage) {
      var content = categoryEl.querySelector(".gjs-blocks-c");
      if (!content) return;
      var nodes = [];
      Array.prototype.forEach.call(content.children, function (child) {
        if (child.nodeType === 1 && blockIdForNode(child)) nodes.push(child);
      });
      if (nodes.length < 2) return;

      var rows = nodes.map(function (node, index) {
        var recommended = SectionLibrary.isRecommended(
          blockIdForNode(node),
          libraryPage,
        ) ? 0 : 1;
        return { node: node, rank: recommended, index: index };
      });
      rows.sort(function (left, right) {
        return left.rank - right.rank || left.index - right.index;
      });
      var changed = rows.some(function (row, index) {
        return nodes[index] !== row.node;
      });
      if (!changed) return;

      var fragment = document.createDocumentFragment();
      rows.forEach(function (row) {
        fragment.appendChild(row.node);
      });
      content.appendChild(fragment);
    }

    function updateCategoryCount(categoryEl, filtering) {
      var title = categoryEl.querySelector(".gjs-title");
      if (!title) return;
      var countEl = title.querySelector(".bld-category-count");
      if (!countEl) {
        countEl = document.createElement("span");
        countEl.className = "bld-category-count";
        title.appendChild(countEl);
      }
      var total = 0;
      var visible = 0;
      $$(".gjs-block", categoryEl).forEach(function (card) {
        // Sections the current page does not allow are not part of the count:
        // the header should describe what an owner can actually add here.
        if (card.getAttribute("data-policy-hidden") === "1") return;
        var item = card.closest(".bld-library-item");
        var cardVisible =
          card.style.display !== "none" && !(item && item.hidden);
        total += 1;
        if (cardVisible) visible += 1;
      });
      countEl.textContent = filtering && visible !== total
        ? visible + "/" + total
        : String(visible);
      countEl.title = filtering && visible !== total
        ? visible + " of " + total + " shown by the current filter"
        : visible + (visible === 1 ? " item" : " items") + " on this page";
    }

    function filterBlocks() {
      var query = input ? input.value.trim().toLowerCase() : "";
      var pageSelect = document.getElementById("tbPageSelect");
      var libraryPage = pageSelect ? pageSelect.value : currentPage();
      var pageLabel = pageLabelFor(pageSelect);
      var context = document.getElementById("bldLibraryContext");
      var recommendedAvailable = SectionLibrary.entries.some(function (entry) {
        var block = editor.BlockManager.get(entry[0]);
        return block && !block.get("hidden") && SectionLibrary.isRecommended(entry[0], libraryPage);
      });
      var recommendedChip = chips && chips.querySelector('[data-goal="recommended"]');
      if (recommendedChip) {
        recommendedChip.disabled = !recommendedAvailable;
        recommendedChip.title = recommendedAvailable ? "Suggested starting points for this page" : "Browse All for designs on this page";
      }
      if (!recommendedAvailable && activeGoal === "recommended") {
        activeGoal = "all";
        if (chips) $$("[data-goal]", chips).forEach(function (button) {
          var active = button.getAttribute("data-goal") === "all";
          button.classList.toggle("is-active", active);
          button.setAttribute("aria-pressed", active ? "true" : "false");
        });
      }
      var filtering = Boolean(query || activeGoal !== "all");
      var availableSections = 0;
      var recommendedSections = 0;
      var matchingItems = 0;
      var matchingGroups = Object.create(null);

      if (filtering && categorySnapshot === null) {
        categorySnapshot = Object.create(null);
        SectionLibrary.groups.forEach(function (group) {
          var category = categoryModel(group.id);
          if (category) {
            categorySnapshot[group.id] = category.get("open");
          }
        });
      }

      if (!filtering && categorySnapshot !== null) {
        Object.keys(categorySnapshot).forEach(function (groupId) {
          var category = categoryModel(groupId);
          if (category) category.set("open", categorySnapshot[groupId]);
        });
        categorySnapshot = null;
      }

      var recentBlockIds = activeGoal === "recent" ? readStoredBlockList(RECENT_BLOCKS_KEY) : [];
      $$(".gjs-block", host).forEach(function (card) {
        var blockId = card.getAttribute("data-id");
        var block = blockId ? editor.BlockManager.get(blockId) : null;
        var entry = SectionLibrary.entryById(blockId);
        var policyAllowed = Boolean(block && !block.get("hidden"));
        var goalMatches =
          activeGoal === "recommended"
            ? SectionLibrary.isRecommended(blockId, libraryPage)
            : activeGoal === "favourites"
              ? isFavouriteBlock(blockId)
              : activeGoal === "recent"
                ? recentBlockIds.indexOf(String(blockId || "")) !== -1
                : SectionLibrary.matchesGoal(entry, activeGoal);
        var matches = Boolean(
          entry &&
          policyAllowed &&
          SectionLibrary.matchesQuery(entry, query) &&
          goalMatches,
        );

        var itemBadge = card.parentElement.querySelector(".bld-card-recommended");
        if (itemBadge) itemBadge.hidden = !SectionLibrary.isRecommended(blockId, libraryPage);
        card.setAttribute(
          "data-policy-hidden",
          policyAllowed ? "0" : "1",
        );
        card.style.display = matches ? "" : "none";
        var item = card.closest(".bld-library-item");
        if (item) item.hidden = !matches;
        card.setAttribute("aria-hidden", matches ? "false" : "true");
        card.setAttribute("tabindex", matches ? "0" : "-1");

        if (policyAllowed && SectionLibrary.isSection(entry)) {
          availableSections += 1;
          if (SectionLibrary.isRecommended(blockId, libraryPage)) {
            recommendedSections += 1;
          }
        }

        if (matches) {
          matchingItems += 1;
          matchingGroups[entry[2]] = true;
        }
      });

      $$(".gjs-block-category", host).forEach(function (categoryEl) {
        var firstCard = categoryEl.querySelector(".gjs-block");
        var groupId = firstCard
          ? firstCard.getAttribute("data-library-group")
          : "";
        var hasMatches = Boolean(matchingGroups[groupId]);

        categoryEl.style.display = hasMatches ? "" : "none";
        categoryEl.setAttribute("data-library-group", groupId || "");

        var category = groupId ? categoryModel(groupId) : null;
        if (filtering && hasMatches && category) {
          category.set("open", true);
        }

        var title = categoryEl.querySelector(".gjs-title");
        if (title && category) {
          title.setAttribute(
            "aria-expanded",
            category.get("open") ? "true" : "false",
          );
        }

        // Recommended sections rise to the top of their group, and every
        // group header states how many items it currently shows.
        sortCategoryBlocks(categoryEl, libraryPage);
        updateCategoryCount(categoryEl, filtering);
      });

      if (context) {
        var pageName = pageLabel || "this page";
        if (filtering && !query) {
          var filterContextNames = {
            favourites: "Your saved sections",
            recent: "Recently added sections",
            recommended: "Recommended starting points",
            attention: "Sections that get attention",
            sell: "Sections that sell services",
            trust: "Sections that build trust",
            help: "Sections that help customers",
            basics: "Basic elements",
          };
          context.textContent =
            (filterContextNames[activeGoal] || "Filtered sections") +
            " for " + pageName;
        } else {
          context.textContent = recommendedSections > 0
            ? recommendedSections + " recommended for " + pageName
            : availableSections + " ready-made " +
              (availableSections === 1 ? "section" : "sections") +
              " for " + pageName;
        }
      }

      if (count) {
        count.textContent = String(availableSections);
        count.title = availableSections +
          " ready-made sections available on this page";
      }

      if (results) {
        var goalNames = {
          recommended: "recommended",
          favourites: "saved",
          recent: "recent",
          attention: "get attention",
          sell: "sell services",
          trust: "build trust",
          help: "help customers",
          basics: "basic elements"
        };
        var filterName = goalNames[activeGoal] || "";
        results.textContent = filtering
          ? matchingItems + " matching " +
            (matchingItems === 1 ? "item" : "items") +
            (query
              ? ' for "' + input.value.trim() + '"'
              : filterName
                ? " in " + filterName
                : "")
          : availableSections + " ready-made " +
            (availableSections === 1 ? "section" : "sections") +
            " to choose from.";
      }

      if (empty) {
        empty.hidden = matchingItems > 0;
        if (matchingItems === 0) {
          var emptyStrong = empty.querySelector("strong");
          var emptySpan = empty.querySelector("span");
          var emptyIcon = empty.querySelector("i");
          var emptyReset = empty.querySelector("#bldResetLibrary");
          if (query) {
            if (emptyStrong) emptyStrong.textContent = "No matching sections or elements";
            if (emptySpan) emptySpan.textContent = "Try another search or choose All.";
            if (emptyIcon) emptyIcon.className = "fa-solid fa-magnifying-glass";
            if (emptyReset) emptyReset.textContent = "Show all sections";
          } else if (activeGoal === "favourites") {
            if (emptyStrong) emptyStrong.textContent = "Nothing saved yet";
            if (emptySpan) emptySpan.textContent = "Hover a section and click its star to keep it here for later.";
            if (emptyIcon) emptyIcon.className = "fa-regular fa-star";
            if (emptyReset) emptyReset.textContent = "Browse all sections";
          } else if (activeGoal === "recent") {
            if (emptyStrong) emptyStrong.textContent = "No recent sections yet";
            if (emptySpan) emptySpan.textContent = "Sections you add will appear here for quick reuse.";
            if (emptyIcon) emptyIcon.className = "fa-regular fa-clock";
            if (emptyReset) emptyReset.textContent = "Browse all sections";
          } else if (activeGoal === "recommended") {
            if (emptyStrong) emptyStrong.textContent = "No recommendations for this page yet";
            if (emptySpan) emptySpan.textContent = "Choose All to see every section that works on this page.";
            if (emptyIcon) emptyIcon.className = "fa-regular fa-lightbulb";
            if (emptyReset) emptyReset.textContent = "Show every section";
          } else if (activeGoal !== "all") {
            if (emptyStrong) emptyStrong.textContent = "Nothing in this category for this page";
            if (emptySpan) emptySpan.textContent = "Choose All to see the sections that work on this page.";
            if (emptyIcon) emptyIcon.className = "fa-solid fa-filter";
            if (emptyReset) emptyReset.textContent = "Show all sections";
          }
        }
      }
      updateHiddenBlocksNote();

      if (clearSearch) clearSearch.hidden = !query;
    }

    if (chips) {
      on(chips, "click", function (event) {
        var chip = event.target.closest("[data-goal]");
        if (!chip || !chips.contains(chip)) return;

        activeGoal = chip.getAttribute("data-goal") || "all";
        $$("[data-goal]", chips).forEach(function (button) {
          var active = button === chip;
          button.classList.toggle("is-active", active);
          button.setAttribute("aria-pressed", active ? "true" : "false");
        });

        clearTimeout(timer);
        filterBlocks();
      });
    }

    on(input, "input", function () {
      clearTimeout(timer);
      timer = setTimeout(filterBlocks, 150);
    });

    on(clearSearch, "click", function () {
      if (input) input.value = "";
      clearTimeout(timer);
      filterBlocks();
      if (input) input.focus();
    });

    on(resetLibrary, "click", function () {
      if (input) input.value = "";
      activeGoal = "all";
      clearTimeout(timer);

      if (chips) {
        $$("[data-goal]", chips).forEach(function (button) {
          var active = button.getAttribute("data-goal") === "all";
          button.classList.toggle("is-active", active);
          button.setAttribute("aria-pressed", active ? "true" : "false");
        });
      }

      filterBlocks();
      if (input) input.focus();
    });

    _libraryFilter = filterBlocks;
    filterBlocks();
  }

  // "No silent hiding": when the current page hides sections that exist for
  // other pages, say so under the list instead of leaving users wondering.
  function updateHiddenBlocksNote() {
    var note = document.getElementById("bldHiddenNote");
    if (!note) return;

    var hiddenCount = SectionLibrary.entries.filter(function (entry) {
      if (!SectionLibrary.isSection(entry)) return false;

      var block = editor.BlockManager.get(entry[0]);
      if (!block || !block.get("hidden")) return false;

      return Object.keys(BUILDER_BLOCK_POLICIES || {}).some(
        function (slug) {
          var policy = BUILDER_BLOCK_POLICIES[slug] || {};
          return (policy.visible_ids || []).indexOf(entry[0]) !== -1;
        },
      );
    }).length;

    note.hidden = hiddenCount === 0;
    note.textContent = hiddenCount
      ? hiddenCount + " more " +
        (hiddenCount === 1 ? "section is" : "sections are") +
        " on other pages."
      : "";
    note.title = hiddenCount
      ? "Choose a page to see those sections"
      : "";
  }

  (function setupHiddenBlocksNote() {
    var note = document.getElementById("bldHiddenNote");
    if (!note || note.dataset.ready === "1") return;
    note.dataset.ready = "1";
    on(note, "click", function () {
      var select = document.getElementById("tbPageSelect");
      if (!select) return;
      select.focus();
      try {
        if (typeof select.showPicker === "function") select.showPicker();
      } catch (error) {
        // showPicker is best-effort; focusing the select still works.
      }
      toast(
        "Choose a page here to use those extra sections.",
        "info",
        2600,
      );
    });
    editor.on("smm:page-changed", function () {
      setTimeout(updateHiddenBlocksNote, 700);
      setTimeout(updateHiddenBlocksNote, 1600);
    });
  })();

  // Items hidden on the current device stay selectable as dashed ghosts;
  // this banner tells users how many there are and jumps to the first one.
  function currentHiddenClass() {
    var device = getActiveDeviceName();
    if (device === "Mobile") return "bld-hide-mobile";
    if (device === "Tablet") return "bld-hide-tablet";
    return "bld-hide-desktop";
  }

  function updateHiddenDeviceBanner() {
    var banner = document.getElementById("bldHiddenBanner");
    if (!banner) return;
    if (document.body.classList.contains("is-preview-mode")) {
      banner.hidden = true;
      return;
    }
    var doc =
      editor.Canvas && editor.Canvas.getDocument
        ? editor.Canvas.getDocument()
        : null;
    if (!doc || !doc.body) {
      banner.hidden = true;
      return;
    }
    var hiddenEls = doc.body.querySelectorAll("." + currentHiddenClass());
    var count = hiddenEls.length;
    if (!count) {
      banner.hidden = true;
      return;
    }
    var device = getActiveDeviceName();
    var word = device === "Mobile" ? "phone" : device.toLowerCase();
    banner.hidden = false;
    banner.innerHTML =
      '<i class="fa-regular fa-eye-slash" aria-hidden="true"></i><span><strong>' +
      count +
      (count === 1 ? " item is" : " items are") +
      " hidden on " +
      word +
      "</strong> - kept as dashed ghosts. Click to find the first one.</span>";
  }

  (function setupHiddenDeviceBanner() {
    var banner = document.getElementById("bldHiddenBanner");
    if (!banner || banner.dataset.ready === "1") return;
    banner.dataset.ready = "1";
    on(banner, "click", function () {
      var doc =
        editor.Canvas && editor.Canvas.getDocument
          ? editor.Canvas.getDocument()
          : null;
      if (!doc || !doc.body) return;
      var el = doc.body.querySelector("." + currentHiddenClass());
      if (!el) return;
      var idEl = el.getAttribute("data-gjs-id")
        ? el
        : el.closest
          ? el.closest("[data-gjs-id]")
          : null;
      var component = idEl
        ? editor.DomComponents.getById(idEl.getAttribute("data-gjs-id"))
        : null;
      if (component) editor.select(component);
      if (typeof el.scrollIntoView === "function") {
        try {
          el.scrollIntoView({ behavior: "smooth", block: "center" });
        } catch (error) {
          el.scrollIntoView(false);
        }
      }
    });
  })();

  var _lastBlockDragAt = 0;
  var _dragLibraryBlockId = null;
  var _dragLibraryPlacement = null;

  function componentSection(component) {
    while (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      if (
        attrs["data-bld-type"] === "section" &&
        attrs["data-bld-key"]
      ) return component;
      component = component.parent && component.parent();
    }
    return null;
  }

  function firstEditableSection(component) {
    if (!component) return null;
    var direct = componentSection(component);
    if (direct) return direct;
    if (!component.components || typeof component.components !== "function") {
      return null;
    }
    var found = null;
    component.components().each(function (child) {
      if (!found) found = firstEditableSection(child);
    });
    return found;
  }

  // Where can this block be used? Mirrors the page policy check in
  // smm-blocks.js (visible_ids + advanced_ids per page).
  function hiddenBlockMessage(blockId) {
    var policies = BUILDER_BLOCK_POLICIES || {};
    var pageNames = BUILDER_PAGES || {};
    var suggestion = "";
    Object.keys(policies).forEach(function (slug) {
      if (suggestion) return;
      var policy = policies[slug] || {};
      var ids = [].concat(
        policy.visible_ids || [],
        policy.advanced_ids || [],
      );
      if (ids.indexOf(blockId) !== -1 && pageNames[slug]) {
        suggestion = pageNames[slug];
      }
    });
    if (suggestion) {
      return (
        "This section isn't designed for this page. Try it on " +
        suggestion +
        " instead - switch pages from the top bar."
      );
    }
    return "This section isn't designed for this page. Try switching pages from the top bar.";
  }

  var _pendingInsertion = null;
  var _isReplaceModeActive = false;

  function replaceSelectedSectionWithBlock(targetSection, block) {
    if (!targetSection || !block) return;
    var blockContent = block.get("content");
    if (!blockContent) return;

    editor.UndoManager.stop();
    var oldComponents = snapshotComponentsDeep(targetSection.components());
    var incomingContent;
    try {
      incomingContent = JSON.parse(JSON.stringify(blockContent));
    } catch (parseError) {
      editor.UndoManager.start();
      toast("That section could not be read. Try another one.", "error", 4200);
      return false;
    }
    // Replacing still has to respect the saveable component budget.
    if (!ensureInsertionBudget([incomingContent], oldComponents)) {
      editor.UndoManager.start();
      return false;
    }

    targetSection.components().reset();
    var added = targetSection.components().add(incomingContent);
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;

    editor.UndoManager.start();
    _isReplaceModeActive = false;
    updateInsertionDestination();
    if (component) {
      editor.select(component);
      flashAddedComponent(component);
    }
    markDirty();
    toast(
      "Replaced with " + (block.get("label") || "section") + ".",
      "success",
      5000,
      {
        label: "Undo",
        run: function () {
          targetSection.components().reset(oldComponents);
          editor.select(targetSection);
          markDirty();
          toast("Section restored.", "info", 2400);
        }
      }
    );
    return component;
  }

  function currentInsertionPlacement() {
    return EditorInteractions.resolveInsertionPlacement(
      editor.DomComponents.getWrapper(),
      editor.getSelected(),
      _pendingInsertion,
    );
  }

  function updateInsertionDestination() {
    var label = document.getElementById("bldInsertDestination");
    var cancel = document.getElementById("bldClearInsertDestination");
    var replaceBtn = document.getElementById("bldToggleReplaceMode");
    var placement = currentInsertionPlacement();
    var selected = editor.getSelected();
    var selectedAttrs = selected && selected.getAttributes ? selected.getAttributes() : {};
    var isSectionSelected = Boolean(
      selected &&
      (selectedAttrs["data-bld-type"] === "section" ||
        (selectedAttrs["data-id"] && /section/i.test(selectedAttrs["data-id"])))
    );

    if (cancel) cancel.hidden = !_pendingInsertion && !_isReplaceModeActive;
    if (replaceBtn) {
      replaceBtn.hidden = !isSectionSelected;
      replaceBtn.classList.toggle("is-active", _isReplaceModeActive);
      replaceBtn.setAttribute("aria-pressed", _isReplaceModeActive ? "true" : "false");
    }
    var destination = document.querySelector(".bld-insert-destination");
    if (destination) {
      destination.classList.toggle(
        "has-replace",
        Boolean(replaceBtn && !replaceBtn.hidden),
      );
    }
    if (!label) return;

    if (!placement) {
      label.textContent = "This page has no place for new sections.";
      return;
    }

    var attrs = placement.section.getAttributes();
    var sectionName = attrs["data-bld-label"] || "page section";
    if (_isReplaceModeActive) {
      label.textContent = "Replacing: " + sectionName + " (Click a template below)";
      return;
    }

    var action = placement.source === "before"
      ? "Add before "
      : placement.source === "selection"
        ? "Add after the selected item in "
        : "Add at the end of ";

    label.textContent = action + sectionName;
  }

  on(document.getElementById("bldClearInsertDestination"), "click", function () {
    _pendingInsertion = null;
    _isReplaceModeActive = false;
    updateInsertionDestination();
  });

  on(document.getElementById("bldToggleReplaceMode"), "click", function () {
    _isReplaceModeActive = !_isReplaceModeActive;
    updateInsertionDestination();
  });

  editor.on("smm:page-changed", function () {
    _pendingInsertion = null;
  });

  editor.on("smm:page-loaded", updateInsertionDestination);

  editor.on("component:selected", function () {
    _pendingInsertion = null;
    updateInsertionDestination();
  });

  editor.on("component:deselected", function () {
    requestAnimationFrame(updateInsertionDestination);
  });

  var FAV_BLOCKS_KEY = "royalpanel.builder.favblocks.v1";
  var RECENT_BLOCKS_KEY = "royalpanel.builder.recentblocks.v1";
  var FIRST_DROP_TIP_KEY = "royalpanel.builder.tip-first-drop.v1";

  function readStoredBlockList(key) {
    try {
      var raw = localStorage.getItem(key);
      var parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed.filter(Boolean) : [];
    } catch (e) {
      return [];
    }
  }

  function writeStoredBlockList(key, list) {
    try {
      localStorage.setItem(key, JSON.stringify(list));
    } catch (e) {
      /* ignore */
    }
  }

  function isFavouriteBlock(blockId) {
    return readStoredBlockList(FAV_BLOCKS_KEY).indexOf(String(blockId || "")) !== -1;
  }

  function toggleFavouriteBlock(blockId) {
    var id = String(blockId || "");
    if (!id) return false;
    var list = readStoredBlockList(FAV_BLOCKS_KEY);
    var idx = list.indexOf(id);
    var nextState = idx === -1;
    if (nextState) {
      list.unshift(id);
    } else {
      list.splice(idx, 1);
    }
    writeStoredBlockList(FAV_BLOCKS_KEY, list.slice(0, 24));
    return nextState;
  }

  function recordRecentBlock(blockId) {
    var id = String(blockId || "");
    if (!id) return;
    var list = readStoredBlockList(RECENT_BLOCKS_KEY).filter(function (item) {
      return item !== id;
    });
    list.unshift(id);
    writeStoredBlockList(RECENT_BLOCKS_KEY, list.slice(0, 8));
    if (_libraryFilter) _libraryFilter();
  }

  function addBlockById(blockId, dropPlacement) {
    if (_isLoading || isPublishing || document.body.classList.contains("builder-is-busy")) {
      toast("Please wait until the page is ready.", "info", 2400);
      return;
    }
    // Canvas is read-only while previewing a restore point.
    if (versionPreview) {
      toast(
        "You are previewing an older version. Return to your draft before editing.",
        "info",
        3600,
      );
      return;
    }

    var block = editor.BlockManager.get(blockId);
    if (!block || block.get("hidden")) {
      toast(hiddenBlockMessage(blockId), "warn", 4500);
      return;
    }

    var placement = dropPlacement || currentInsertionPlacement();
    if (!placement) {
      toast("This page has no editable section for new elements.", "warn", 4500);
      return;
    }

    if (_isReplaceModeActive && placement.section) {
      return replaceSelectedSectionWithBlock(placement.section, block);
    }

    // Refuse to start an insertion that would exceed the saveable component
    // budget, with the same plain-language message the save path uses.
    if (!ensureInsertionBudget([JSON.parse(JSON.stringify(block.get("content")))], null)) {
      return;
    }

    // The editor's insert lanes are plain DOM nodes inside the section, so
    // GrapesJS renders the new element at the raw child index while the
    // component order uses the component index. Remember the component the
    // new block should sit in front of and re-place the element after the
    // insert so both orders agree.
    var refComponent = placement.section.components().at(placement.at) || null;

    var added = placement.section.components().add(
      JSON.parse(JSON.stringify(block.get("content"))),
      { at: placement.at },
    );
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;
    if (!component) {
      toast("The element could not be added. Try dragging it instead.", "error", 4500);
      return;
    }

    syncInsertedElement(placement.section, component, refComponent);

    editor.trigger("block:drag:stop", component, block);
    if (!component.parent || !component.parent()) return;
    _pendingInsertion = null;
    editor.select(component);
    completeGuideStep("add");
    if (typeof window.checkChecklistStep === "function") {
      window.checkChecklistStep(1);
    }
    recordRecentBlock(blockId);
    flashAddedComponent(component);
    markDirty();
    var showFirstDropTip = false;
    try {
      if (!localStorage.getItem(FIRST_DROP_TIP_KEY)) {
        localStorage.setItem(FIRST_DROP_TIP_KEY, "1");
        showFirstDropTip = true;
      }
    } catch (e) {
      /* ignore */
    }
    if (showFirstDropTip) {
      toast(
        (block.get("label") || "Element") +
          " added! Tip: click any headline, text, or button on the page to change its words.",
        "success",
        4200,
      );
    } else {
      toast((block.get("label") || "Element") + " added.", "success", 2200);
    }
    updateInsertionDestination();
    return component;
  }

  // Moves a freshly inserted element into the DOM position that matches
  // its component index. refComponent is the component that should stay
  // right after the new block, or null when it lands at the section end.
  var pendingInsertedElements = new Map();
  var insertedElementFrame = null;
  function alignInsertedElement(section, component) {
    var wrapper = editor.DomComponents.getWrapper();
    if (!EditorInteractions.isAttachedTo(component, wrapper) || component.parent() !== section) return true;
    var sectionEl = section.getEl && section.getEl();
    var newEl = component.getEl && component.getEl();
    if (!sectionEl || !newEl || newEl.parentElement !== sectionEl) return false;
    var collection = section.components();
    var index = collection.indexOf(component);
    if (index < 0) return true;
    var refComponent = collection.at(index + 1);
    var refEl = refComponent && refComponent.getEl && refComponent.getEl();
    if (refEl && refEl.parentElement === sectionEl) {
      if (newEl.nextElementSibling !== refEl) sectionEl.insertBefore(newEl, refEl);
      return true;
    }
    var afterLines = sectionEl.querySelectorAll(
      ":scope > .bld-insert-line[data-bld-insert-side='after']",
    );
    var lastLine = afterLines[afterLines.length - 1] || null;
    if (lastLine) {
      if (newEl.nextElementSibling !== lastLine) sectionEl.insertBefore(newEl, lastLine);
    } else if (sectionEl.lastElementChild !== newEl) {
      sectionEl.appendChild(newEl);
    }
    return true;
  }
  function flushInsertedElements() {
    insertedElementFrame = null;
    pendingInsertedElements.forEach(function (entry, component) {
      var aligned = alignInsertedElement(entry.section, component);
      entry.attempts += 1;
      if (aligned || entry.attempts >= 3) pendingInsertedElements.delete(component);
    });
    if (pendingInsertedElements.size) insertedElementFrame = requestAnimationFrame(flushInsertedElements);
  }
  function syncInsertedElement(section, component) {
    // Views mount after collection updates. Reconcile after that render using
    // the CURRENT model order, so rapid add/move/undo never uses a stale sibling.
    alignInsertedElement(section, component);
    pendingInsertedElements.set(component, { section: section, attempts: 0 });
    if (insertedElementFrame === null) insertedElementFrame = requestAnimationFrame(flushInsertedElements);
  }

  editor.on("destroy", function () {
    if (insertedElementFrame !== null) cancelAnimationFrame(insertedElementFrame);
    pendingInsertedElements.clear();
  });

  // Bring a freshly added component into view and flash it briefly so
  // users see exactly where it landed (used by block adds and My blocks).
  function flashAddedComponent(component) {
    var newEl = component && component.getEl && component.getEl();
    if (!newEl) return;
    var canvasWindow = newEl.ownerDocument.defaultView;
    var bounds = newEl.getBoundingClientRect();
    var viewportHeight = newEl.ownerDocument.documentElement.clientHeight;
    if (canvasWindow && (bounds.bottom < 24 || bounds.top > viewportHeight - 24)) {
      canvasWindow.scrollTo({ top: Math.max(0, canvasWindow.scrollY + bounds.top - 24),
        behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
    }
    newEl.classList.add("bld-added-flash");
    setTimeout(function () {
      newEl.classList.remove("bld-added-flash");
    }, 1600);
  }

  var _previewSectionId = null;

  var _previewSectionWidth = 1000;
  function renderSectionDesignPreview() {
    var graphic = document.getElementById("bldSectionPreviewGraphic");
    var devices = document.getElementById("bldSectionPreviewDevices");
    var block = _previewSectionId && editor.BlockManager.get(_previewSectionId);
    if (!graphic || !block) return;
    var actual = block.get("bldStaticPreview") === true;
    if (devices) devices.hidden = !actual;
    graphic.setAttribute("data-actual-design", actual ? "true" : "false");
    if (!actual) {
      var details = SectionLibrary.detailsById(_previewSectionId);
      graphic.innerHTML = SectionLibrary.previewSvg(details.previewKind);
      return;
    }
    var palette = {};
    var paletteFields = {
      cssPrimary: ["--primary-color", "--smm-primary"], cssSurface: ["--card-bg", "--smm-surface"],
      cssText: ["--text-primary", "--smm-text"], cssBorder: ["--border-color", "--smm-border"],
      cssBg: ["--primary-bg"],
      // The v7 section designs also resolve the success colour, the dark-band
      // colour and the short --accent-color alias. Without these the real
      // design preview falls back to hard-coded placeholder colours.
      cssAccent: ["--accent-color", "--smm-accent"],
      cssSecondary: ["--smm-secondary"]
    };
    Object.keys(paletteFields).forEach(function (id) {
      var input = document.getElementById(id);
      if (input) paletteFields[id].forEach(function (name) { palette[name] = input.value; });
    });
    var frame = document.createElement("iframe");
    frame.title = "Section design preview";
    frame.setAttribute("sandbox", "");
    frame.srcdoc = SectionLibrary.createPreviewDocument(block.get("content"), palette);
    var width = _previewSectionWidth;
    var scale = Math.min(1, Math.max(1, graphic.clientWidth - 2) / width);
    var height = Math.min(width === 375 ? 700 : 570,
      Math.max(220, Math.floor(window.innerHeight * 0.46 / scale)));
    var stage = document.createElement("div");
    stage.className = "bld-section-preview-stage";
    stage.style.width = width * scale + "px";
    stage.style.height = height * scale + "px";
    frame.style.width = width + "px";
    frame.style.height = height + "px";
    frame.style.transform = "scale(" + scale + ")";
    stage.appendChild(frame);
    graphic.replaceChildren(stage);
    if (devices) $$("[data-preview-width]", devices).forEach(function (button) {
      var active = Number(button.getAttribute("data-preview-width")) === width;
      button.classList.toggle("is-active", active);
      button.setAttribute("aria-pressed", active ? "true" : "false");
    });
    var note = document.getElementById("bldSectionPreviewNote");
    if (note) note.textContent = (_previewSectionId === "template-pricing-table"
      ? "Example prices: edit the offers and links before publishing. " : "Review the wording to match your panel. ") +
      "Actual starting design using your current colours. Scroll inside to see the full section.";
  }
  on(document.getElementById("bldSectionPreviewDevices"), "click", function (event) {
    var button = event.target.closest("[data-preview-width]");
    if (!button) return;
    var width = Number(button.getAttribute("data-preview-width"));
    if (width !== 375 && width !== 1000) return;
    _previewSectionWidth = width;
    renderSectionDesignPreview();
  });
  var sectionPreviewResizeTimer;
  on(window, "resize", function () {
    clearTimeout(sectionPreviewResizeTimer);
    sectionPreviewResizeTimer = setTimeout(function () {
      if (modalIsUsable(document.getElementById("bldSectionPreviewModal"))) renderSectionDesignPreview();
    }, 120);
  });



  function openSectionPreview(blockId) {
    var block = editor.BlockManager.get(blockId);
    var entry = SectionLibrary.entryById(blockId);
    var details = SectionLibrary.detailsById(blockId);

    if (
      !block || block.get("hidden") ||
      !SectionLibrary.isSection(entry) || !details
    ) {
      return;
    }

    _previewSectionId = blockId;
    _previewSectionWidth = 1000;

    // Null-safe text writes: a renamed/removed preview node must degrade to a
    // closed (or empty) modal instead of throwing a TypeError.
    var setText = function (id, value) {
      var el = document.getElementById(id);
      if (el) el.textContent = value;
    };
    setText("bldSectionPreviewTitle", details.label);
    setText("bldSectionPreviewPurpose", details.purpose);
    setText("bldSectionPreviewNote", details.note);

    var addButton = document.getElementById("bldSectionPreviewAdd");
    if (addButton) {
      addButton.disabled =
        !currentInsertionPlacement() ||
        _isLoading ||
        isPublishing ||
        Boolean(versionPreview) ||
        document.body.classList.contains("builder-is-busy");
    }

    openBuilderModal(
      document.getElementById("bldSectionPreviewModal"),
      document.getElementById("bldSectionPreviewClose"),
    );
    renderSectionDesignPreview();
  }

  on(document.getElementById("bldSectionPreviewClose"), "click", function () {
    closeBuilderModal(
      document.getElementById("bldSectionPreviewModal"),
    );
  });

  on(document.getElementById("bldSectionPreviewAdd"), "click", function () {
    if (!_previewSectionId) return;

    var component = addBlockById(_previewSectionId);
    if (component) {
      closeBuilderModal(
        document.getElementById("bldSectionPreviewModal"),
      );
    }
  });

  editor.on("smm:page-changed", function () {
    _previewSectionId = null;
    closeBuilderModal(
      document.getElementById("bldSectionPreviewModal"),
    );
  });

  function setupBlockClickToAdd() {
    var host = document.getElementById("blocksContainer");
    if (!host || host.dataset.clickToAdd === "1") return;
    host.dataset.clickToAdd = "1";

    // Step 38 Action B: categories subscribe once to change:open and sync
    // aria-expanded, contents inertness and card tabindex. The verified
    // GrapesJS category content class is .gjs-blocks-c; a fallback walks to
    // the element that actually contains this category's .gjs-block cards.
    var _categoryA11ySubscribed = new WeakSet();

    function categoryContentElement(categoryEl) {
      var content = categoryEl.querySelector(".gjs-blocks-c");
      if (content) return content;
      var card = categoryEl.querySelector(".gjs-block");
      if (!card) return null;
      var cursor = card.parentElement;
      while (cursor && cursor.parentElement !== categoryEl) {
        cursor = cursor.parentElement;
      }
      return cursor && cursor !== categoryEl ? cursor : null;
    }

    function syncCategoryAccessibility(categoryEl, category) {
      if (!categoryEl) return;
      var open = category ? Boolean(category.get("open")) : true;
      var title = categoryEl.querySelector(".gjs-title");
      if (title) {
        title.setAttribute("aria-expanded", open ? "true" : "false");
      }
      var content = categoryContentElement(categoryEl);
      if (content && "inert" in content) {
        content.inert = !open;
      }
      $$(".gjs-block", categoryEl).forEach(function (card) {
        var visible = card.style.display !== "none";
        card.setAttribute("tabindex", open && visible ? "0" : "-1");
      });
    }

    function categoryElementForGroup(groupId) {
      return $$(".gjs-block-category", host).filter(function (candidate) {
        var firstCard = candidate.querySelector(".gjs-block");
        return (
          firstCard &&
          firstCard.getAttribute("data-library-group") === groupId
        );
      })[0] || null;
    }

    function createCardChip(className, text) {
      var chip = document.createElement("span");
      chip.className = "bld-card-chip " + className;
      chip.textContent = text;
      return chip;
    }

    // Section cards: a cropped 16:9 thumbnail with the design name, the chips
    // over the artwork, a two-line purpose and two 44px actions. Preview is
    // deliberately the first focusable element after the card so Tab lands on
    // it, then Add section.
    function buildSectionCardBody(wrapper, blockId, details) {
      var body = document.createElement("div");
      body.className = "bld-card-body";

      var purpose = document.createElement("p");
      purpose.className = "bld-card-purpose";
      purpose.textContent = details.purpose;
      body.appendChild(purpose);

      var actions = document.createElement("div");
      actions.className = "bld-card-actions";

      var previewButton = document.createElement("button");
      previewButton.type = "button";
      previewButton.className = "bld-card-preview";
      previewButton.setAttribute("data-preview-block", blockId);
      previewButton.setAttribute("aria-label", "Preview " + details.label);
      previewButton.title = "See this design at a larger size";
      previewButton.textContent = "Preview";
      actions.appendChild(previewButton);

      var addButton = document.createElement("button");
      addButton.type = "button";
      addButton.className = "bld-card-add";
      addButton.setAttribute("data-add-block", blockId);
      addButton.setAttribute("aria-label", "Add " + details.label + " section");
      addButton.title = "Add this section to the page";
      addButton.textContent = "Add section";
      actions.appendChild(addButton);

      body.appendChild(actions);
      wrapper.appendChild(body);

      // Chips sit on the lower edge of the thumbnail so the design's headline
      // stays visible, and the body only carries the purpose and the actions.
      var chips = document.createElement("div");
      chips.className = "bld-card-chips";
      var badge = document.createElement("span");
      badge.className = "bld-card-chip bld-card-recommended";
      badge.textContent = "Recommended";
      var picker = document.getElementById("tbPageSelect");
      badge.hidden = !SectionLibrary.isRecommended(
        blockId,
        picker ? picker.value : currentPage(),
      );
      chips.appendChild(badge);
      chips.appendChild(createCardChip("bld-card-ready", "Ready-made"));
      var media = wrapper.querySelector(".gjs-block__media");
      (media || wrapper).appendChild(chips);

      var favButton = document.createElement("button");
      favButton.type = "button";
      favButton.className = "bld-card-fav";
      favButton.setAttribute("data-fav-block", blockId);
      var isFav = isFavouriteBlock(blockId);
      favButton.setAttribute("aria-pressed", isFav ? "true" : "false");
      favButton.setAttribute(
        "aria-label",
        (isFav ? "Remove " : "Save ") + details.label + " as favourite",
      );
      favButton.title = isFav ? "Saved to favourites" : "Save to favourites";
      favButton.textContent = isFav ? "\u2605" : "\u2606";
      wrapper.classList.toggle("is-favourite", isFav);
      wrapper.appendChild(favButton);
    }

    function updateSectionCardBody(wrapper, blockId, details) {
      var existingFav = wrapper.querySelector("[data-fav-block]");
      if (existingFav) {
        var favActive = isFavouriteBlock(blockId);
        existingFav.setAttribute("aria-pressed", favActive ? "true" : "false");
        existingFav.textContent = favActive ? "\u2605" : "\u2606";
        wrapper.classList.toggle("is-favourite", favActive);
      }
      var purpose = wrapper.querySelector(".bld-card-purpose");
      if (purpose && details.purpose) purpose.textContent = details.purpose;
      var previewButton = wrapper.querySelector("[data-preview-block]");
      if (previewButton) {
        previewButton.setAttribute("aria-label", "Preview " + details.label);
      }
      var addButton = wrapper.querySelector("[data-add-block]");
      if (addButton) {
        addButton.setAttribute("aria-label", "Add " + details.label + " section");
      }
    }

    function enhanceBlockCards() {
      $$(".gjs-block", host).forEach(function (block) {
        var blockId = block.getAttribute("data-id");
        var model = blockId ? editor.BlockManager.get(blockId) : null;
        var label = model ? model.get("label") : "Element";
        var visible = block.style.display !== "none";

        var entry = SectionLibrary.entryById(blockId);
        var details = SectionLibrary.detailsById(blockId);

        if (SectionLibrary.isSection(entry) && details) {
          var wrapper = block.parentElement;

          if (!wrapper.classList.contains("bld-library-item")) {
            wrapper = document.createElement("div");
            wrapper.className = "bld-library-item";
            block.parentElement.insertBefore(wrapper, block);
            wrapper.appendChild(block);
            buildSectionCardBody(wrapper, blockId, details);
          } else {
            updateSectionCardBody(wrapper, blockId, details);
          }
        }

        block.setAttribute("role", "button");
        block.setAttribute("tabindex", visible ? "0" : "-1");
        block.setAttribute(
          "aria-label",
          label + ". Click to add, or drag to choose its position.",
        );
        block.setAttribute("aria-describedby", "bldLibraryHint");
      });

      $$(".gjs-block-category", host).forEach(function (categoryEl) {
        var firstCard = categoryEl.querySelector(".gjs-block");
        var groupId = firstCard
          ? firstCard.getAttribute("data-library-group")
          : "";
        var category = groupId
          ? editor.BlockManager.getCategories().get(
              "library-" + groupId,
            )
          : null;
        var title = categoryEl.querySelector(".gjs-title");

        categoryEl.setAttribute("data-library-group", groupId || "");

        if (title && category) {
          title.setAttribute("role", "button");
          title.setAttribute("tabindex", "0");
        }

        // Re-run the accessibility sync after every render/filter pass.
        syncCategoryAccessibility(categoryEl, category);

        if (category && !_categoryA11ySubscribed.has(category)) {
          _categoryA11ySubscribed.add(category);
          category.on("change:open", function () {
            var targetEl = categoryElementForGroup(groupId);
            if (targetEl) syncCategoryAccessibility(targetEl, category);
          });
        }
      });
    }

    function activate(event) {
      var addButton = event.target.closest("[data-add-block]");
      if (addButton && host.contains(addButton)) {
        if (event.type === "click") {
          event.preventDefault();
          addBlockById(addButton.getAttribute("data-add-block"));
        }
        return;
      }

      var favButton = event.target.closest("[data-fav-block]");
      if (favButton && host.contains(favButton)) {
        if (event.type === "click") {
          event.preventDefault();
          var favBlockId = favButton.getAttribute("data-fav-block");
          var nowFav = toggleFavouriteBlock(favBlockId);
          var favDetails = SectionLibrary.detailsById(favBlockId);
          var favName = favDetails ? favDetails.label : "Section";
          favButton.setAttribute("aria-pressed", nowFav ? "true" : "false");
          favButton.setAttribute(
            "aria-label",
            (nowFav ? "Remove " : "Save ") + favName + " as favourite",
          );
          favButton.title = nowFav ? "Saved to favourites" : "Save to favourites";
          favButton.textContent = nowFav ? "\u2605" : "\u2606";
          var itemWrap = favButton.closest(".bld-library-item");
          if (itemWrap) itemWrap.classList.toggle("is-favourite", nowFav);
          if (_libraryFilter) _libraryFilter();
          toast(
            nowFav ? favName + " saved to favourites." : favName + " removed from favourites.",
            "info",
            1800,
          );
        }
        return;
      }

      var previewButton = event.target.closest("[data-preview-block]");
      if (previewButton && host.contains(previewButton)) {
        if (event.type === "click") {
          event.preventDefault();
          openSectionPreview(
            previewButton.getAttribute("data-preview-block"),
          );
        }
        return;
      }

      var blockElement = event.target.closest(".gjs-block");
      if (!blockElement || !host.contains(blockElement)) return;
      if (Date.now() - _lastBlockDragAt < 350) return;
      var blockId = blockElement.getAttribute("data-id");
      if (!blockId) {
        toast("Drag this element onto the page to add it.", "info", 2600);
        return;
      }
      event.preventDefault();
      addBlockById(blockId);
    }

    on(host, "click", activate);
    on(host, "keydown", function (event) {
      if (event.key !== "Enter" && event.key !== " ") return;

      var title = event.target.closest(".gjs-title");
      if (title && host.contains(title)) {
        event.preventDefault();
        title.click();
        requestAnimationFrame(enhanceBlockCards);
        return;
      }

      activate(event);
    });

    on(host, "click", function (event) {
      if (event.target.closest(".gjs-title")) {
        requestAnimationFrame(enhanceBlockCards);
      }
    });

    function clearLibraryDrag() {
      _dragLibraryBlockId = null;
      _dragLibraryPlacement = null;
      hideLayerDropIndicator();
      hideDropMirrorBand();
      editor.Canvas.stopAutoscroll();
      _lastBlockDragAt = Date.now();
    }
    function insertionIndex(container, clientY) {
      var children = container.components().models;
      for (var i = 0; i < children.length; i++) {
        var el = children[i].getEl && children[i].getEl();
        if (!el) continue;
        var rect = el.getBoundingClientRect();
        if (clientY < rect.top + rect.height / 2) return i;
      }
      return children.length;
    }
    function libraryDropPlacement(event) {
      var element = event.target && event.target.closest ? event.target : null;
      if (!element || !_dragLibraryBlockId) return null;
      var slotEl = element.closest("[data-bld-key]");
      if (!slotEl) return null;
      var wrapper = editor.DomComponents.getWrapper();
      var section = wrapper.find('[data-bld-key="' + slotEl.getAttribute("data-bld-key") + '"]')[0];
      if (!section || !EditorInteractions.isAttachedTo(section, wrapper)) return null;
      var target = section;
      var entry = SectionLibrary.entryById(_dragLibraryBlockId);
      // Basic elements can enter custom rows, columns and cards. Whole ready-made
      // sections stay beside the original theme content and existing sections.
      if (entry && !SectionLibrary.isSection(entry)) {
        var cursorEl = element;
        while (cursorEl && cursorEl !== slotEl) {
          var id = cursorEl.getAttribute("data-gjs-id") || cursorEl.id;
          var candidate = id && editor.DomComponents.getById(id);
          var attrs = candidate && candidate.getAttributes ? candidate.getAttributes() : {};
          var type = candidate && candidate.get("type");
          var layoutContainer = type === "row-container" || type === "column-block" ||
            type === "bld-section" || attrs["data-bld-block-id"] === "smm-card";
          if (candidate && candidate.getEl() === cursorEl && layoutContainer &&
              attrs["data-bld-origin"] === "custom" && candidate.get("droppable") !== false) {
            target = candidate;
            break;
          }
          cursorEl = cursorEl.parentElement;
        }
      }
      var lane = element.closest(".bld-insert-line");
      var at = lane ? (lane.getAttribute("data-bld-insert-side") === "before" ? 0 : section.components().length)
        : insertionIndex(target, event.clientY);
      return { section: target, at: at, source: "drop" };
    }
    function showLibraryDrop(placement) {
      var el = placement.section.getEl();
      if (!el) return;
      var doc = el.ownerDocument;
      var win = doc.defaultView;
      var bounds = el.getBoundingClientRect();
      var next = placement.section.components().at(placement.at);
      var refEl = next && next.getEl();
      var previous = placement.section.components().at(placement.at - 1);
      var previousEl = placement.at > 0 && previous && previous.getEl();
      var boundary = refEl ? refEl.getBoundingClientRect().top
        : previousEl ? previousEl.getBoundingClientRect().bottom : bounds.top + 12;
      positionLayerDropIndicator(doc, bounds.left + win.scrollX, boundary + win.scrollY, bounds.width);
    }
    on(host, "dragstart", function (event) {
      var card = event.target.closest(".gjs-block");
      var id = card && card.getAttribute("data-id");
      var block = id && editor.BlockManager.get(id);
      if (!block || block.get("hidden") || _isLoading || isPublishing || versionPreview) return;
      _dragLibraryBlockId = id;
      _dragLibraryPlacement = null;
      if (event.dataTransfer) event.dataTransfer.setData("application/x-royalpanel-block", id);
      editor.Canvas.startAutoscroll();
    });
    on(host, "dragend", clearLibraryDrag);
    // Library drags use one pointer gesture across the scaled iframe rather
    // than the vendor's competing HTML5 ghost, scroll and sorter pipelines.
    // A short press adds once; a deliberate move previews an exact destination.
    var libraryPointer = null;
    var libraryGhost = null;
    var libraryPointerFrame = null;
    var latestLibraryPointer = null;
    function scheduleLibraryPointer() {
      if (!libraryPointer || !libraryPointer.dragging || libraryPointerFrame !== null) return;
      libraryPointerFrame = requestAnimationFrame(function () {
        libraryPointerFrame = null;
        if (!libraryPointer || !latestLibraryPointer) return;
        _dragLibraryPlacement = pointerPlacement(latestLibraryPointer);
        if (_dragLibraryPlacement) showLibraryDrop(_dragLibraryPlacement);
        else hideLayerDropIndicator();
        showPointerGhost(latestLibraryPointer);
      });
    }
    function pointerPlacement(event) {
      var frame = editor.Canvas.getFrameEl();
      if (!frame) return null;
      var rect = frame.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right ||
          event.clientY < rect.top || event.clientY > rect.bottom) return null;
      var scaleX = rect.width / Math.max(1, frame.clientWidth);
      var scaleY = rect.height / Math.max(1, frame.clientHeight);
      if (!scaleX || !scaleY) return null;
      var x = (event.clientX - rect.left) / scaleX;
      var y = (event.clientY - rect.top) / scaleY;
      var doc = editor.Canvas.getDocument();
      var target = doc && doc.elementFromPoint(x, y);
      return target ? libraryDropPlacement({ target: target, clientY: y }) : null;
    }
    function showPointerGhost(event) {
      if (!libraryGhost) {
        libraryGhost = document.createElement("div");
        libraryGhost.className = "bld-library-drag-ghost";
        var block = editor.BlockManager.get(libraryPointer.id);
        libraryGhost.textContent = "Add " + (block.get("label") || "element");
        document.body.appendChild(libraryGhost);
      }
      libraryGhost.style.transform = "translate(" + (event.clientX + 16) + "px," + (event.clientY + 16) + "px)";
    }
    function finishLibraryPointer(event, cancelled) {
      if (!libraryPointer) return;
      var gesture = libraryPointer;
      if (libraryPointerFrame !== null) { cancelAnimationFrame(libraryPointerFrame); libraryPointerFrame = null; }
      latestLibraryPointer = null;
      var placement = !cancelled && gesture.dragging ? pointerPlacement(event) : null;
      libraryPointer = null;
      gesture.card.draggable = gesture.wasDraggable;
      if (gesture.card.hasPointerCapture && gesture.card.hasPointerCapture(gesture.pointerId)) {
        gesture.card.releasePointerCapture(gesture.pointerId);
      }
      if (libraryGhost) { libraryGhost.remove(); libraryGhost = null; }
      if (!cancelled && gesture.dragging && placement) {
        _isReplaceModeActive = false;
        addBlockById(gesture.id, placement);
      } else if (!cancelled && !gesture.dragging) {
        addBlockById(gesture.id);
      } else if (!cancelled && gesture.dragging) {
        toast("Drop over a highlighted page area, or click the element to add it.", "info", 3000);
      }
      clearLibraryDrag();
    }
    on(host, "pointerdown", function (event) {
      if (event.button !== 0 || event.pointerType === "touch" || libraryPointer) return;
      var card = event.target.closest(".gjs-block");
      var id = card && card.getAttribute("data-id");
      var block = id && editor.BlockManager.get(id);
      if (!block || block.get("hidden") || _isLoading || isPublishing || versionPreview ||
          document.body.classList.contains("builder-is-busy")) return;
      event.preventDefault();
      libraryPointer = { id: id, card: card, pointerId: event.pointerId,
        x: event.clientX, y: event.clientY, dragging: false, wasDraggable: card.draggable };
      card.draggable = false;
      card.focus({ preventScroll: true });
      if (card.setPointerCapture) card.setPointerCapture(event.pointerId);
    });
    function pointerMove(event) {
      if (!libraryPointer || event.pointerId !== libraryPointer.pointerId) return;
      if (!libraryPointer.dragging && Math.hypot(event.clientX - libraryPointer.x,
          event.clientY - libraryPointer.y) < 6) return;
      if (!libraryPointer.dragging) {
        libraryPointer.dragging = true;
        _dragLibraryBlockId = libraryPointer.id;
        editor.trigger("block:drag:start", editor.BlockManager.get(libraryPointer.id));
        editor.Canvas.startAutoscroll();
      }
      latestLibraryPointer = { clientX: event.clientX, clientY: event.clientY };
      scheduleLibraryPointer();
    }
    function pointerUp(event) {
      if (libraryPointer && event.pointerId === libraryPointer.pointerId) finishLibraryPointer(event, false);
    }
    function pointerCancel(event) {
      if (libraryPointer && event.pointerId === libraryPointer.pointerId) finishLibraryPointer(event, true);
    }
    function pointerKey(event) {
      if (libraryPointer && event.key === "Escape") finishLibraryPointer(event, true);
    }
    function pointerBlur() { if (libraryPointer) finishLibraryPointer({}, true); }
    document.addEventListener("pointermove", pointerMove, true);
    document.addEventListener("pointerup", pointerUp, true);
    document.addEventListener("pointercancel", pointerCancel, true);
    document.addEventListener("keydown", pointerKey, true);
    window.addEventListener("blur", pointerBlur);
    editor.on("smm:page-changed", pointerBlur);
    on(host, "lostpointercapture", function (event) {
      if (libraryPointer && event.pointerId === libraryPointer.pointerId) finishLibraryPointer(event, true);
    });
    editor.on("destroy", function () {
      pointerBlur();
      document.removeEventListener("pointermove", pointerMove, true);
      document.removeEventListener("pointerup", pointerUp, true);
      document.removeEventListener("pointercancel", pointerCancel, true);
      document.removeEventListener("keydown", pointerKey, true);
      window.removeEventListener("blur", pointerBlur);
    });
    var dragDocuments = [];
    function frameDragOver(event) {
      if (!_dragLibraryBlockId) return;
      var placement = libraryDropPlacement(event);
      _dragLibraryPlacement = placement;
      if (!placement) { hideLayerDropIndicator(); return; }
      event.preventDefault();
      event.stopImmediatePropagation();
      if (event.dataTransfer) event.dataTransfer.dropEffect = "copy";
      showLibraryDrop(placement);
    }
    function frameDrop(event) {
      if (!_dragLibraryBlockId) return;
      var placement = libraryDropPlacement(event);
      if (!placement) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      var id = _dragLibraryBlockId;
      _isReplaceModeActive = false;
      addBlockById(id, placement);
      clearLibraryDrag();
    }
    function bindLibraryDrop() {
      var doc = editor.Canvas.getDocument();
      if (!doc || dragDocuments.indexOf(doc) !== -1) return;
      dragDocuments.push(doc);
      doc.addEventListener("dragover", frameDragOver, true);
      doc.addEventListener("drop", frameDrop, true);
      doc.defaultView.addEventListener("scroll", scheduleLibraryPointer, { passive: true });
    }
    editor.on("load canvas:frame:load smm:page-loaded", bindLibraryDrop);
    editor.on("smm:page-changed", clearLibraryDrag);
    bindLibraryDrop();
    editor.on("destroy", function () {
      dragDocuments.forEach(function (doc) {
        doc.removeEventListener("dragover", frameDragOver, true);
        doc.removeEventListener("drop", frameDrop, true);
        doc.defaultView.removeEventListener("scroll", scheduleLibraryPointer);
      });
    });

    var blockCardFrame = null;
    function scheduleBlockCards() {
      if (blockCardFrame !== null) return;
      blockCardFrame = requestAnimationFrame(function () {
        blockCardFrame = null;
        enhanceBlockCards();
      });
    }
    var observer = new MutationObserver(scheduleBlockCards);
    observer.observe(host, { childList: true, subtree: true });
    enhanceBlockCards();

    editor.on("block:drag:start block:drag:stop", function () {
      _lastBlockDragAt = Date.now();
    });
  }

  // -- My blocks: save a customised area and reuse it on any page -----
  var MY_BLOCKS_KEY = "royalpanel.builder.myblocks.v1";

  function readMyBlocks() {
    try {
      var raw = window.localStorage.getItem(MY_BLOCKS_KEY);
      var list = raw ? JSON.parse(raw) : [];
      return Array.isArray(list) ? list : [];
    } catch (error) {
      return [];
    }
  }

  function writeMyBlocks(list) {
    try {
      window.localStorage.setItem(
        MY_BLOCKS_KEY,
        JSON.stringify(list.slice(0, 20)),
      );
    } catch (error) {
      toast("Could not update your saved sections. Browser storage may be full or blocked. Keep this page open and try again.", "error", 7000);
      return false;
    }
    renderMyBlocks();
    return true;
  }

  function renderMyBlocks() {
    var host = document.getElementById("bldMyBlocks");
    var grid = document.getElementById("bldMyBlocksGrid");
    if (!host || !grid) return;
    var list = readMyBlocks();
    if (!list.length) {
      host.hidden = true;
      grid.innerHTML = "";
      return;
    }
    grid.innerHTML = list
      .map(function (entry) {
        return (
          '<div class="bld-my-block">' +
          '<button type="button" class="bld-my-block__add" data-my-block="' +
          escapeHtml(entry.id) +
          '"><i class="fa-regular fa-bookmark" aria-hidden="true"></i><span>' +
          escapeHtml(entry.name) +
          "</span></button>" +
          '<button type="button" class="bld-my-block__remove" data-my-block-remove="' +
          escapeHtml(entry.id) +
          '" aria-label="Delete ' +
          escapeHtml(entry.name) +
          '">&times;</button></div>'
        );
      })
      .join("");
    host.hidden = false;
  }

  // Recursive page-policy check for saved JSON trees (Step 22): every
  // recognized block id must be allowed on the active page.
  function savedJsonForbiddenOnPage(json, pageSlug) {
    var isKnown = function (id) {
      return !!(editor.BlockManager && editor.BlockManager.get(id));
    };
    var ids;
    try {
      ids = EditorInteractions.collectBlockIds(json, new Set(), isKnown);
    } catch (error) {
      // A missing callback or collector failure must not grant permission.
      return { forbidden: [json && json.type ? json.type : "unknown"] };
    }
    var policy = BUILDER_BLOCK_POLICIES[pageSlug] || {
      visible_ids: [],
      advanced_ids: [],
    };
    var forbidden = [];
    ids.forEach(function (blockId) {
      var allowed = policy.visible_ids.indexOf(blockId) !== -1;
      if (!allowed) forbidden.push(blockId);
    });
    return { forbidden: forbidden };
  }

  function insertMyBlock(entryId) {
    if (
      _isLoading ||
      isPublishing ||
      document.body.classList.contains("builder-is-busy")
    ) {
      toast("Please wait until the page is ready.", "info", 2400);
      return;
    }
    if (versionPreview) {
      toast(
        "You are previewing an older version. Return to your draft before editing.",
        "info",
        3600,
      );
      return;
    }
    var entry = null;
    readMyBlocks().forEach(function (item) {
      if (item.id === entryId) entry = item;
    });
    if (!entry) return;

    // Parse without mutating the canvas first, then check the page policy
    // recursively BEFORE anything is inserted.
    var parsed;
    try {
      parsed = JSON.parse(JSON.stringify(entry.json));
    } catch (parseError) {
      toast("This saved section is damaged and cannot be added.", "error", 4200);
      return;
    }
    var pageSlug = normalizePageSlug(activePage);
    var check = savedJsonForbiddenOnPage(parsed, pageSlug);
    if (check.forbidden.length) {
      toast(
        "This saved section is not compatible with this page (" +
          check.forbidden.join(", ") +
          "). Switch to its original page first.",
        "warn",
        5200,
      );
      return;
    }

    // Placement: an attached registered section with an allowed before /
    // after slot, exactly like normal block insertion.
    var placement = currentInsertionPlacement();
    if (!placement) {
      toast("This page has no editable section for new elements.", "warn", 4500);
      return;
    }
    var refComponent = placement.section.components().at(placement.at) || null;

    var added = placement.section.components().add(parsed, {
      at: placement.at,
    });
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;
    if (!component) {
      toast("The saved section could not be added.", "error", 4000);
      return;
    }

    syncInsertedElement(placement.section, component, refComponent);
    // Clear old instance IDs/classes recursively, then stamp the new tree.
    ensureUniqueClone(component);
    restoreReusableStyles(entry, parsed, component);
    markCustomComponentsRecursively(component);
    editor.select(component);
    flashAddedComponent(component);
    // Only after success: consume the pending destination and mark dirty
    // exactly once for this insertion.
    _pendingInsertion = null;
    updateInsertionDestination();
    if (typeof window.checkChecklistStep === "function") {
      window.checkChecklistStep(1);
    }
    markDirty();
    toast(I18N.t("myblocks.inserted", "Added from Saved sections."), "success", 2400);
  }

  function reusableStyles(json) {
    var classes = Object.create(null);
    function collect(node) {
      if (!node || typeof node !== "object") return;
      var instance = node.attributes && node.attributes["data-bld-instance"];
      if (/^bld-[a-z0-9-]{8,64}$/.test(String(instance || ""))) {
        classes["bld-i-" + instance] = true;
      }
      (node.components || []).forEach(collect);
    }
    collect(json);
    return serializeCssRules().filter(function (rule) {
      return rule.selectors.length === 1 && classes[rule.selectors[0].name];
    });
  }

  function restoreReusableStyles(entry, json, component) {
    var replacements = Object.create(null);
    function mapTree(source, target) {
      if (!source || !target) return;
      var oldInstance = source.attributes && source.attributes["data-bld-instance"];
      var newInstance = target.getAttributes()["data-bld-instance"];
      if (oldInstance && newInstance) {
        replacements["bld-i-" + oldInstance] = "bld-i-" + newInstance;
      }
      var children = target.components().models;
      (Array.isArray(source.components) ? source.components : []).forEach(function (child, index) {
        mapTree(child, children[index]);
      });
    }
    mapTree(json, component);
    (Array.isArray(entry.styles) ? entry.styles : []).forEach(function (rule) {
      if (!rule || !Array.isArray(rule.selectors) || rule.selectors.length !== 1) return;
      var selector = rule.selectors[0];
      var name = typeof selector === "string" ? selector : selector && selector.name;
      var replacement = replacements[name];
      if (!replacement) return;
      editor.Css.setRule("." + replacement, normalizeStyleDeclarations(rule.style), {
        state: rule.state || "",
        atRuleType: rule.atRuleType || "",
        mediaText: rule.mediaText || "",
      });
    });
  }

  (function setupMyBlocks() {
    var modal = document.getElementById("bldMyBlockModal");
    var input = document.getElementById("bldMyBlockName");
    var save = document.getElementById("bldMyBlockSave");
    var cancel = document.getElementById("bldMyBlockCancel");
    var grid = document.getElementById("bldMyBlocksGrid");

    on(document.getElementById("tbSaveMyBlock"), "click", function () {
      var target = selectedCustomBlock();
      if (!target) {
        toast(
          I18N.t(
            "myblocks.needSelection",
            "Select one of your own sections on the page first (built-in theme parts cannot be saved).",
          ),
          "info",
          4200,
        );
        return;
      }
      if (!modal || !input) return;
      var attrs = target.getAttributes ? target.getAttributes() : {};
      input.value =
        attrs["data-bld-custom-label"] ||
        (target.getName ? target.getName() : "") ||
        "";
      openBuilderModal(modal, input);
    });

    if (cancel) {
      on(cancel, "click", function () {
        closeBuilderModal(modal);
      });
    }
    if (modal) {
      on(modal, "click", function (event) {
        if (event.target === modal) closeBuilderModal(modal);
      });
    }
    if (save) {
      on(save, "click", function () {
        var target = selectedCustomBlock();
        var name = String(input && input.value ? input.value : "").trim();
        if (!target) {
          closeBuilderModal(modal);
          return;
        }
        if (!name) {
          if (input) input.focus();
          return;
        }
        var list = readMyBlocks();
        var savedJson = normalizeSavedComponent(target.toJSON());
        list.unshift({
          id:
            "my-" +
            Date.now().toString(36) +
            "-" +
            Math.random().toString(36).slice(2, 6),
          name: name,
          savedAt: Date.now(),
          json: savedJson,
          styles: reusableStyles(savedJson),
        });
        if (!writeMyBlocks(list)) return;
        closeBuilderModal(modal);
        toast(
          I18N.t(
            "myblocks.saved",
            "Section saved. Find it under Saved sections in the Add panel on any page.",
          ),
          "success",
          3600,
        );
      });
    }
    if (grid) {
      on(grid, "click", function (event) {
        var removeBtn = event.target.closest
          ? event.target.closest("[data-my-block-remove]")
          : null;
        if (removeBtn) {
          var removeId = removeBtn.getAttribute("data-my-block-remove");
          var removed = writeMyBlocks(
            readMyBlocks().filter(function (item) {
              return item.id !== removeId;
            }),
          );
          if (!removed) return;
          toast("Removed from Saved sections.", "info", 2000);
          return;
        }
        var addBtn = event.target.closest
          ? event.target.closest("[data-my-block]")
          : null;
        if (addBtn) insertMyBlock(addBtn.getAttribute("data-my-block"));
      });
    }
    renderMyBlocks();
  })();

  // -- Page status dots in the Pages dropdown -----
  function applyPageStatusDots(pages) {
    var select = document.getElementById("tbPageSelect");
    if (!select) return;
    pages = pages || {};
    _serverDraftPages = {};
    Object.keys(pages).forEach(function (slug) {
      var info = pages[slug] || {};
      // Step 14: pending state comes from the server decision table, not
      // from draft row existence (a retained draft with no changes is not
      // pending). Fall back to the legacy field for older responses.
      _serverDraftPages[slug] =
        info.has_unpublished_changes !== undefined
          ? Boolean(info.has_unpublished_changes)
          : Boolean(info.draft);
    });
    updateGoLiveCounter();
    updatePageStateBadge();
    Array.prototype.forEach.call(select.options, function (option) {
      var base = String(option.textContent || "")
        .replace(/^[\u25CF\u25CB]\s*/, "")
        .replace(/\s+/g, " ")
        .trim();
      var info = pages[option.value];
      var mark = "";
      if (info && info.published) mark = "\u25CF ";
      else if (info && info.draft) mark = "\u25CB ";
      option.textContent = mark + base;
    });
    select.title = "\u25CF live  \u25CB draft only";
  }

  function loadPageStatusDots(required) {
    var select = document.getElementById("tbPageSelect");
    if (!select) return Promise.resolve();
    return requestBuilderJson(getEndpoints(activePage).pagesStatus, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (response) {
        if (!response || !response.pages || typeof response.pages !== "object") {
          throw new Error("Page statuses could not be checked. Try again.");
        }
        applyPageStatusDots(response.pages);
        return response.pages;
      })
      .catch(function (error) {
        // Status dots are optional in the editor. Review needs a fresh list.
        if (required) throw error;
      });
  }

  // Refresh the dots after publishing so the new live page shows a fill dot.
  function invalidatePageStatusDots() {
    setTimeout(function () {
      loadPageStatusDots();
    }, 700);
  }

  // -- Preview tools: new-tab preview and phone QR modal -----
  (function setupPreviewTools() {
    // 1. Preview in a new tab (renders the draft server-side).
    var previewTabBtn = document.getElementById("tbPreviewTab");
    if (previewTabBtn) {
      on(previewTabBtn, "click", function () {
        function previewError(message) {
          var feedback = $("#tsReviewStatus");
          if (feedback && window.innerWidth < 640) feedback.textContent = message;
          else toast(message, "warn", 4500);
        }
        var page = normalizePageSlug(currentPage());
        var previewFlush = flushInspectorPending();
        if (previewFlush && previewFlush.ok === false) {
          previewError("Finish typing before opening the preview.");
          return;
        }
        var win = window.open("", "_blank");
        if (!win) {
          previewError("Allow pop-ups for this site to open the preview in a new tab.");
          return;
        }
        if (win) {
          try {
            win.opener = null;
          } catch (openerError) {
            // Best effort: the preview tab must not control the builder.
          }
          try {
            win.document.write(
              "<title>Preparing preview\u2026</title>" +
                '<p style="font-family:sans-serif;padding:24px;">Preparing your preview\u2026</p>',
            );
          } catch (error) {
            // Writing early is best-effort.
          }
        }
        var previewSave = activeState().dirty
          ? saveDraft({ silent: true, force: true })
          : Promise.resolve();
        previewSave
          .then(function () {
            return fetchCompareData(page);
          })
          .then(function (data) {
            var docHtml = buildCompareDocument((data && data.draft) || {}, "");
            win.document.open();
            win.document.write(docHtml);
            win.document.close();
            win.document.title =
              "Preview - " + (BUILDER_PAGES[page] || page);
          })
          .catch(function () {
            if (win) win.close();
            previewError("Could not open the preview. Save your draft and try again.");
          });
      });
    }

    // 2. Preview on your phone (QR code + copyable link).
    var phoneModal = document.getElementById("bldPhoneModal");
    var phoneBtn = document.getElementById("tbPhonePreview");
    var phoneClose = document.getElementById("bldPhoneClose");
    var phoneUrl = document.getElementById("bldPhoneUrl");
    var phoneQr = document.getElementById("bldPhoneQr");
    var phoneFallback = document.getElementById("bldPhoneFallback");
    var phoneCopy = document.getElementById("bldPhoneCopy");
    if (phoneModal && phoneBtn) {
      var phoneExpiry = document.getElementById("bldPhoneExpiry");
      var phoneLocalMode = false;
      var phoneLocalUrl = "";

      // Step 32-C: phone preview depends on the optional snapshot table.
      // When it is unavailable, disable only this feature with a readable
      // explanation; everything else keeps working.
      if (!PREVIEW_SNAPSHOT_READY) {
        phoneBtn.disabled = true;
        phoneBtn.title = PREVIEW_SNAPSHOT_REASON;
        var phoneMenuLabel = phoneBtn.querySelector("small");
        if (phoneMenuLabel) {
          phoneMenuLabel.textContent = "Unavailable until the update is applied";
        }
      }

      // The QR code is drawn in the browser. Nothing is sent to a third party.
      function renderLocalQr(text) {
        if (!phoneQr) return false;
        try {
          if (typeof window.qrcode !== "function") {
            throw new Error("QR library missing");
          }
          var qr = window.qrcode(0, "M");
          qr.addData(text);
          qr.make();
          phoneQr.src = qr.createDataURL(4, 8);
          phoneQr.hidden = false;
          if (phoneFallback) phoneFallback.hidden = true;
          return true;
        } catch (error) {
          phoneQr.hidden = true;
          if (phoneFallback) phoneFallback.hidden = false;
          return false;
        }
      }

      on(phoneBtn, "click", function () {
        if (phoneBtn.disabled) return;
        phoneBtn.disabled = true;

        // Step 21: finish typing first, then save the page before the
        // snapshot is created.
        var phoneFlush = flushInspectorPending();
        if (phoneFlush && phoneFlush.ok === false) {
          toast("Finish typing before creating the preview link.", "info", 3400);
          phoneBtn.disabled = false;
          return;
        }

        var phonePage = normalizePageSlug(activePage);
        var phoneAudience = previewAudienceForPage(phonePage);

        var savePromise;
        try {
          savePromise = activeState().dirty
            ? saveDraft({ silent: true, force: true })
            : Promise.resolve();
        } catch (saveError) {
          savePromise = Promise.reject(saveError);
        }
        savePromise
          .then(function () {
            return requestBuilderJson(getEndpoints(phonePage).previewLink, {
              method: "POST",
              headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": CSRF,
              },
              credentials: "same-origin",
              body: JSON.stringify({
                page: phonePage,
                audience: phoneAudience,
                expected_checksum: activeState().savedChecksum || null,
                expected_brand_checksum: brandState.draftChecksum,
              }),
            });
          })
          .then(function (res) {
            if (!res || !res.token) {
              throw new Error("No preview link was returned.");
            }

            // Use only the backend-returned URL resolved against SITE_URL.
            var resolved = new URL(
              String(res.url || "/?bld_preview=" + encodeURIComponent(res.token)),
              SITE_URL,
            );
            var siteOrigin = new URL(SITE_URL, window.location.href).origin;
            if (
              resolved.origin !== siteOrigin ||
              resolved.searchParams.get("bld_preview") !== String(res.token)
            ) {
              throw new Error("The preview link could not be verified.");
            }
            var url = resolved.href;

            if (phoneUrl) phoneUrl.value = url;
            var minutes = Math.max(
              1,
              Math.round((Number(res.expires_in) || 1800) / 60),
            );

            var localHosts = ["localhost", "127.0.0.1", "::1", "[::1]"];
            if (localHosts.indexOf(resolved.hostname) !== -1) {
              // A local address cannot open on a phone: show the honest
              // message and hide the misleading Scan-on-phone QR action.
              phoneLocalMode = true;
              phoneLocalUrl = url;
              if (phoneQr) phoneQr.hidden = true;
              if (phoneFallback) phoneFallback.hidden = true;
              if (phoneExpiry) {
                phoneExpiry.textContent =
                  "This local address opens on this computer. Use a reachable test address for phone preview. Press Copy link to open it here.";
              }
              toast(
                "This local address opens on this computer only. Use a reachable test address for phone preview.",
                "info",
                6200,
              );
            } else {
              phoneLocalMode = false;
              phoneLocalUrl = "";
              renderLocalQr(url);
              if (phoneQr) phoneQr.hidden = false;
              if (phoneFallback) phoneFallback.hidden = true;
              if (phoneExpiry) {
                phoneExpiry.textContent =
                  "This link stops working in about " + minutes + " minutes.";
              }
            }
            openBuilderModal(phoneModal, phoneCopy || phoneClose);
          })
          .catch(function (error) {
            var message =
              (error && error.message
                ? error.message
                : "Could not create the preview link.") +
              " Save your draft and try again.";
            if (error && error.code === "PREVIEW_CHANGED") {
              message =
                "Your saved changes moved. Save again and create a new link.";
            }
            toast(message, "error", 5600);
          })
          .finally(function () {
            phoneBtn.disabled = false;
          });
      });
      on(phoneClose, "click", function () {
        closeBuilderModal(phoneModal);
      });
      on(phoneModal, "click", function (event) {
        if (event.target === phoneModal) closeBuilderModal(phoneModal);
      });
      if (phoneCopy) {
        on(phoneCopy, "click", function () {
          var value = phoneUrl ? phoneUrl.value : "";
          if (phoneLocalMode && phoneLocalUrl) {
            // Local mode: the copy button opens the preview on this computer.
            window.open(phoneLocalUrl, "_blank", "noopener");
            return;
          }
          var done = function () {
            toast("Preview link copied. Open it on your phone.", "success", 2600);
          };
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(done).catch(function () {
              if (phoneUrl) {
                phoneUrl.focus();
                phoneUrl.select();
              }
            });
          } else if (phoneUrl) {
            phoneUrl.focus();
            phoneUrl.select();
          }
        });
      }
    }
  })();

  // -- Gentle nudges: one friendly suggestion per page, once per browser -----
  function runPageNudges() {
    try {
      // Step 22 Action E: nudges require a ready page and never claim the
      // page is "empty" - the default layout already renders real content.
      if (!builderReady) return;
      var page = activePage;
      if (
        page === "login" ||
        page === "signup" ||
        page === "resetpassword" ||
        page === "verify"
      ) {
        return;
      }
      var key = "royalpanel.builder.nudge." + page + ".v1";
      if (window.localStorage.getItem(key) === "1") return;
      var wrapper = editor.DomComponents.getWrapper();
      if (!wrapper) return;
      var customCount = wrapper.find("[data-bld-origin='custom']").length;
      if (customCount > 0) return;
      window.localStorage.setItem(key, "1");
      toast(
        I18N.t(
          "nudge.defaultLayout",
          "This page uses the default layout. Add a section to customize it.",
        ),
        "info",
        6500,
      );
    } catch (error) {
      // Nudges are optional.
    }
  }

  // -- Universal command palette -----
  var _commandItems = [];
  var _commandVisibleItems = [];
  var _commandActiveIndex = 0;

  function clickBuilderControl(id) {
    var control = document.getElementById(id);
    if (control && !control.disabled) control.click();
  }

  function builderCommandItems() {
    var items = [
      {
        kind: "Action",
        icon: "fa-regular fa-floppy-disk",
        label: "Save",
        hint: "Keep changes private",
        keywords: "save autosave draft",
        run: function () {
          clickBuilderControl("tbSave");
        },
      },
      {
        kind: "Action",
        icon: "fa-regular fa-eye",
        label: document.body.classList.contains("is-preview-mode")
          ? "Back to editor"
          : "Preview page",
        hint: "View without editor controls",
        keywords: "preview view website",
        run: function () {
          clickBuilderControl("tbPreviewMode");
        },
      },
      {
        kind: "Action",
        icon: "fa-solid fa-cloud-arrow-up",
        label: "Publish page",
        hint: "Make the draft live",
        keywords: "publish live update",
        run: function () {
          clickBuilderControl("tbPublish");
        },
      },
      {
        kind: "Action",
        icon: "fa-solid fa-palette",
        label: "Change site colors",
        hint: "Edit the global brand palette",
        keywords: "color palette theme brand",
        run: function () {
          clickBuilderControl("tbColorScheme");
        },
      },
      {
        kind: "Action",
        icon: "fa-solid fa-timeline",
        label: "Open version history",
        hint: "Restore an earlier published design",
        keywords: "history restore version backup",
        run: function () {
          clickBuilderControl("tbHistory");
        },
      },
      {
        kind: "Action",
        icon: "fa-solid fa-plus",
        label: "Browse elements",
        hint: "Open the Add panel",
        keywords: "add block element widget",
        run: function () {
          if (document.body.classList.contains("left-panel-collapsed")) {
            clickBuilderControl("tbToggleBlocks");
          }
          var search = document.getElementById("blockSearch");
          if (search) search.focus();
        },
      },
      {
        kind: "Action",
        icon: "fa-regular fa-circle-question",
        label: "Open help",
        hint: "Guide and keyboard shortcuts",
        keywords: "help guide shortcuts tutorial",
        run: function () {
          clickBuilderControl("tbHelp");
        },
      },
    ];

    Object.keys(BUILDER_PAGES).forEach(function (pageSlug) {
      items.push({
        kind: "Page",
        icon: "fa-regular fa-file-lines",
        label: BUILDER_PAGES[pageSlug],
        hint: pageSlug === activePage ? "Current page" : "Switch page",
        keywords: "page " + pageSlug,
        run: function () {
          var select = document.getElementById("tbPageSelect");
          if (!select || select.value === pageSlug) return;
          select.value = pageSlug;
          select.dispatchEvent(new Event("change", { bubbles: true }));
        },
      });
    });

    editor.BlockManager.getAll().each(function (block) {
      if (block.get("hidden")) return;
      var label = String(block.get("label") || "Element")
        .replace(/<[^>]*>/g, " ")
        .replace(/\s+/g, " ")
        .trim();
      var blockId = block.get("id");
      items.push({
        kind: "Element",
        icon: "fa-solid fa-cube",
        label: label,
        hint: "Add to the current page",
        keywords: "add element block " + blockId,
        run: function () {
          addBlockById(blockId);
        },
      });
    });
    return items;
  }

  function renderCommandPalette(query) {
    var results = document.getElementById("bldCommandResults");
    if (!results) return;
    var normalized = String(query || "").trim().toLowerCase();
    // Round 3 / F4: plain-language synonyms ("colour" finds Brand,
    // "words" finds text tools) expand the query before matching.
    var synonymTerms = [];
    if (normalized) {
      var map =
        window.BuilderI18n && window.BuilderI18n.synonyms
          ? window.BuilderI18n.synonyms
          : null;
      if (map && map[normalized]) {
        synonymTerms = map[normalized].split(/\s+/).filter(Boolean);
      }
    }
    _commandVisibleItems = _commandItems
      .filter(function (item) {
        var haystack = [item.kind, item.label, item.hint, item.keywords]
          .join(" ")
          .toLowerCase();
        if (!normalized) return true;
        if (haystack.indexOf(normalized) !== -1) return true;
        return synonymTerms.some(function (term) {
          return haystack.indexOf(term) !== -1;
        });
      })
      .slice(0, 14);
    _commandActiveIndex = Math.min(
      _commandActiveIndex,
      Math.max(0, _commandVisibleItems.length - 1),
    );

    if (!_commandVisibleItems.length) {
      results.innerHTML =
        '<div class="bld-command-empty"><i class="fa-solid fa-magnifying-glass"></i><strong>No results</strong><span>Try another word.</span></div>';
      return;
    }

    results.innerHTML = _commandVisibleItems
      .map(function (item, index) {
        return (
          '<button type="button" role="option" data-command-index="' +
          index +
          '" aria-selected="' +
          (index === _commandActiveIndex ? "true" : "false") +
          '" class="' +
          (index === _commandActiveIndex ? "is-active" : "") +
          '"><i class="' +
          escapeHtml(item.icon) +
          '" aria-hidden="true"></i><span><strong>' +
          escapeHtml(item.label) +
          "</strong><small>" +
          escapeHtml(item.hint) +
          '</small></span><em>' +
          escapeHtml(item.kind) +
          "</em></button>"
        );
      })
      .join("");
  }

  function activateCommand(index) {
    var item = _commandVisibleItems[index];
    if (!item) return;
    var modal = document.getElementById("bldCommandModal");
    closeBuilderModal(modal);
    setTimeout(item.run, 0);
  }

  function openCommandPalette() {
    if (_isLoading || document.body.classList.contains("builder-is-busy")) {
      toast("Please wait until the editor is ready.", "info", 2200);
      return;
    }
    var modal = document.getElementById("bldCommandModal");
    var input = document.getElementById("bldCommandInput");
    if (!modal || !input) return;
    _commandItems = builderCommandItems();
    _commandActiveIndex = 0;
    input.value = "";
    renderCommandPalette("");
    openBuilderModal(modal, input);
  }

  (function setupCommandPalette() {
    var modal = document.getElementById("bldCommandModal");
    var input = document.getElementById("bldCommandInput");
    var results = document.getElementById("bldCommandResults");
    on(document.getElementById("tbCommandPalette"), "click", openCommandPalette);
    on(input, "input", function () {
      _commandActiveIndex = 0;
      renderCommandPalette(input.value);
    });
    on(input, "keydown", function (event) {
      if (event.key === "ArrowDown" && _commandVisibleItems.length) {
        event.preventDefault();
        _commandActiveIndex =
          (_commandActiveIndex + 1) % _commandVisibleItems.length;
        renderCommandPalette(input.value);
      } else if (event.key === "ArrowUp" && _commandVisibleItems.length) {
        event.preventDefault();
        _commandActiveIndex =
          (_commandActiveIndex - 1 + _commandVisibleItems.length) %
          _commandVisibleItems.length;
        renderCommandPalette(input.value);
      } else if (event.key === "Enter") {
        event.preventDefault();
        activateCommand(_commandActiveIndex);
      }
    });
    on(results, "click", function (event) {
      var button = event.target.closest("[data-command-index]");
      if (!button) return;
      activateCommand(Number(button.getAttribute("data-command-index")));
    });
    on(modal, "click", function (event) {
      if (event.target === modal) closeBuilderModal(modal);
    });
  })();

  function installInertCanvasGuards(doc) {
    if (!doc || doc.documentElement.dataset.bldInertGuards === "1") return;
    doc.documentElement.dataset.bldInertGuards = "1";

    doc.addEventListener(
      "submit",
      function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
      },
      true,
    );

    doc.addEventListener(
      "click",
      function (event) {
        var target = event.target.closest("a,button,input,select,textarea");
        if (!target) return;
        if (target.matches("a,[type='submit'],[formaction]")) {
          event.preventDefault();
        }
      },
      true,
    );

    // Suppress Enter-key form submissions inside the canvas sandbox.
    doc.addEventListener(
      "keydown",
      function (event) {
        if (event.key !== "Enter") return;
        var form = event.target.closest("form");
        if (form) {
          event.preventDefault();
          event.stopImmediatePropagation();
        }
      },
      true,
    );

    // Forward iframe keydown events to global editor shortcuts
    doc.addEventListener("keydown", handleGlobalKeydown);
  }

  // -- Device toggle -----

  function normalizeDeviceName(value) {
    var normalized = String(value || "Desktop")
      .trim()
      .toLowerCase();

    if (normalized === "tablet") return "Tablet";
    if (normalized === "mobile") return "Mobile";
    return "Desktop";
  }

  function getActiveDeviceName() {
    if (!editor || typeof editor.getDevice !== "function") {
      return "Desktop";
    }

    return normalizeDeviceName(editor.getDevice());
  }

  function scheduleCanvasGeometryRefresh() {
    requestAnimationFrame(function () {
      updateCanvasScale();
      if (editor && typeof editor.refresh === "function") editor.refresh();
      if (typeof updateCanvasSelectionUI === "function") {
        updateCanvasSelectionUI(editor.getSelected());
      }
    });
  }

  function setupDevices() {
    var crumbDevice = $("#crumbDevice");
    var canvasEl = document.querySelector(".builder-canvas");

    function syncDeviceUi(deviceName) {
      var normalizedName = normalizeDeviceName(deviceName);

      $$(".tb-device").forEach(function (button) {
        var isActive = button.dataset.device === normalizedName;
        button.classList.toggle("is-active", isActive);
        button.setAttribute("aria-pressed", isActive ? "true" : "false");
      });

      var rotateButton = document.getElementById("tbRotateDevice");
      if (normalizedName === "Desktop" && deviceRotated) {
        deviceRotated = false;
      }
      if (rotateButton) {
        rotateButton.hidden = normalizedName === "Desktop";
        rotateButton.setAttribute(
          "aria-pressed",
          deviceRotated ? "true" : "false",
        );
      }

      if (crumbDevice) {
        crumbDevice.textContent =
          normalizedName + (deviceRotated ? " (rotated)" : "");
      }

      if (canvasEl) {
        canvasEl.dataset.device = normalizedName.toLowerCase();
      }

      // Keep the canvas iframe body in sync so items that are hidden on the
      // active device can render as dashed ghost outlines while editing.
      var frameDoc =
        editor.Canvas && editor.Canvas.getDocument
          ? editor.Canvas.getDocument()
          : null;
      if (frameDoc && frameDoc.body) {
        [
          "bld-device-desktop",
          "bld-device-tablet",
          "bld-device-mobile",
        ].forEach(function (cls) {
          frameDoc.body.classList.remove(cls);
        });
        frameDoc.body.classList.add(
          "bld-device-" + normalizedName.toLowerCase(),
        );
      }
      updateHiddenDeviceBanner();
    }

    $$(".tb-device").forEach(function (btn) {
      on(btn, "click", function () {
        var deviceName = normalizeDeviceName(btn.dataset.device);
        editor.setDevice(deviceName);
        syncDeviceUi(deviceName);
        scheduleCanvasGeometryRefresh();
      });
    });

    on(document.getElementById("tbRotateDevice"), "click", function () {
      if (getActiveDeviceName() === "Desktop") return;
      deviceRotated = !deviceRotated;
      var rotateButton = document.getElementById("tbRotateDevice");
      if (rotateButton) {
        rotateButton.setAttribute(
          "aria-pressed",
          deviceRotated ? "true" : "false",
        );
      }
      syncDeviceUi(getActiveDeviceName());
      scheduleCanvasGeometryRefresh();
    });

    editor.on("change:device", function () {
      var deviceName = getActiveDeviceName();
      syncDeviceUi(deviceName);
      scheduleCanvasGeometryRefresh();
    });

    var PHONE_FIRST_PAGES = {
      dashboard: true, neworder: true, massorder: true, orders: true,
      "completed-orders": true, services: true, subscriptions: true,
      dripfeeds: true, refill: true, addfunds: true, transferfunds: true,
      affiliates: true, tickets: true, viewticket: true, api: true,
      "child-panels": true, kupon: true, login: true, signup: true,
      resetpassword: true, verify: true,
    };
    var initialDevice = isDesignerV2() && (phoneEditor() || PHONE_FIRST_PAGES[activePage] === true) ? "Mobile" : "Desktop";
    editor.setDevice(initialDevice);
    syncDeviceUi(initialDevice);
    scheduleCanvasGeometryRefresh();

    var _resizeDebounceTimer = null;
    window.addEventListener("resize", function () {
      clearTimeout(_resizeDebounceTimer);
      _resizeDebounceTimer = setTimeout(scheduleCanvasGeometryRefresh, 120);
    });
  }

  function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
  }

  var deviceRotated = false;

  function currentLogicalWidth() {
    var device = editor.getDevice();
    if (device === "Tablet") return deviceRotated ? 1024 : 768;
    if (device === "Mobile") return deviceRotated ? 667 : 375;
    return 1280;
  }

  function updateCanvasScale() {
    if (!editor || _canvasGestureActive) return;

    var frameHost = document.querySelector(".canvas-frame");
    var frame = editor.Canvas.getFrameEl();
    if (!frameHost || !frame) return;

    var canvasEl = document.querySelector(".builder-canvas");
    var deviceName = getActiveDeviceName();

    if (canvasEl) {
      canvasEl.dataset.device = deviceName.toLowerCase();
    }

    var zoomCrumb = document.getElementById("crumbZoom");

    // One geometry helper owns each device's logical
    // viewport, the fit scale and the display box; rotation swaps width and
    // height instead of rotating the frame (text stays upright).
    var availableWidth = Math.max(1, frameHost.clientWidth - 32);
    var availableHeight = Math.max(
      1,
      (frameHost.clientHeight || window.innerHeight) - 32,
    );
    var zoomPercent = Math.round((availableWidth / currentLogicalWidth()) * 100);
    var geometry = EditorInteractions.builderViewportGeometry({
      device: deviceName,
      landscape: deviceRotated,
      availableWidth: availableWidth,
      availableHeight: availableHeight,
      fitWidth: phoneEditor(),
      zoom: clamp(zoomPercent, 25, 100),
    });
    // Easy Studio: the desktop preview uses all the height it has, so a page
    // no longer ends halfway down the canvas.
    if (deviceName === "Desktop" && document.body.classList.contains("bld-easy")) {
      var filledHeight = Math.max(geometry.height, Math.floor(availableHeight / geometry.scale));
      geometry = Object.assign({}, geometry, {
        height: filledHeight,
        displayHeight: filledHeight * geometry.scale,
      });
    }

    frame.style.width = geometry.width + "px";
    frame.style.height = geometry.height + "px";
    frame.style.transformOrigin = "top left";
    frame.style.transform = "scale(" + geometry.scale + ")";

    // GrapesJS paints its toolbar, resizer handles and component badge in its
    // parent tools layer and positions them with its own (unscaled) zoom
    // coordinates. When the builder CSS-scales the iframe those overlays drift
    // away from the element, so they are suppressed while scaled (the builder
    // has its own correctly-positioned floating toolbar and in-iframe
    // hover/selection outlines).
    document.body.classList.toggle(
      "bld-canvas-scaled",
      geometry.scale < 0.995,
    );

    // The scaled iframe only occupies displayWidth/displayHeight inside the
    // layout, so the host reserves exactly that much scroll space.
    var displayHost = frame.parentElement;
    if (displayHost) {
      displayHost.style.width = Math.round(geometry.displayWidth) + "px";
      displayHost.style.height = Math.round(geometry.displayHeight) + "px";
      // Easy Studio: phone and tablet previews sit in the middle of the canvas.
      displayHost.style.marginLeft = deviceName !== "Desktop" && document.body.classList.contains("bld-easy")
        ? Math.max(0, Math.round((frameHost.clientWidth - geometry.displayWidth) / 2 - 12)) + "px"
        : "";
    }

    // Report the APPLIED scale, not merely the requested zoom.
    if (zoomCrumb) {
      zoomCrumb.textContent = Math.round(geometry.scale * 100) + "%";
    }
  }

  // -- Undo / redo -----
  var undoBtn = $("#tbUndo");
  var redoBtn = $("#tbRedo");
  function refreshUndoRedo() {
    var um = editor.UndoManager;
    undoBtn.disabled = !um.hasUndo();
    redoBtn.disabled = !um.hasRedo();
  }
  on(undoBtn, "click", function () {
    runCanvasHistory("undo");
  });
  on(redoBtn, "click", function () {
    runCanvasHistory("redo");
  });

  // -- Save -----
  var isSaving = false;
  var loadGeneration = 0;
  var activeLoadController = null;

  var isPublishing = false;
  var isHydratingPreview = false;

  function setBuilderBusy(busy) {
    [
      "tbPageSelect",
      "tbPreviewAudience",
      "tbSave",
      "tbPublish",
      "tbRevert",
      "tbHistory",
      "tbExport",
      "tbUndo",
      "tbRedo",
      "tbPreviewMode",
      "tbToggleBlocks",
      "tbToggleInspector",
      "tbMoreToggle",
      "tbCommandPalette",
    ].forEach(function (id) {
      var element = document.getElementById(id);
      if (element) {
        element.disabled = busy;
      }
    });
    document.body.classList.toggle("builder-is-busy", busy);
    if (!busy) refreshUndoRedo();
  }

  // Round 3 / F3: a failed save becomes a persistent banner with Retry
  // instead of a toast that disappears - a lost connection must never look
  // like silence.
  function showSaveErrorBanner(error) {
    // The guided workspace shows the save summary with its own Retry button.
    if (isGuidedWorkspace()) return;
    var banner = document.getElementById("bldSaveErrorBanner");
    if (!banner) return;
    var text = banner.querySelector(".bld-save-error__text");
    var reason = error && error.message ? String(error.message).trim() : "";
    if (text) {
      text.textContent = reason
        ? "Could not save: " + reason + " Your edits are still on this screen."
        : "Could not save your latest changes. Your edits are still on this screen.";
    }
    banner.hidden = false;
  }
  function hideSaveErrorBanner() {
    var banner = document.getElementById("bldSaveErrorBanner");
    if (banner) banner.hidden = true;
  }

  function saveDraft(options) {
    options = Object.assign({ silent: false, force: false }, options || {});

    if (!editor) {
      return Promise.reject(new Error("Editor not initialized"));
    }
    if (_isLoading) {
      return Promise.reject(
        new Error(
          "Hang on - your page is still loading. Try again in a moment.",
        ),
      );
    }
    // A restore point is being previewed: the canvas shows an old version and
    // must never overwrite the user's current draft. Guard here (not only on
    // the buttons) so the Ctrl/Cmd+S shortcut cannot bypass the lock.
    if (versionPreview) {
      return Promise.reject(
        new Error(
          "You are previewing an older version. Return to your draft before saving.",
        ),
      );
    }

    try {
      editor.trigger("smm:commit-inspector");
    } catch (error) {
      return Promise.reject(error);
    }

    var operationPage = normalizePageSlug(activePage);
    var st = stateFor(operationPage);

    if (!st.dirty && !options.force) {
      return Promise.resolve({
        success: true,
        checksum: st.savedChecksum,
        page: operationPage,
        skipped: true,
      });
    }

    var snapshot;
    try {
      snapshot = {
        page: operationPage,
        revision: st.revision,
        payload: buildSavePayload(operationPage),
      };
    } catch (error) {
      showSaveErrorBanner(error);
      if (error && typeof error === "object") {
        try {
          error.__builderHandled = true;
        } catch (flagError) {
          // Best effort duplicate-toast guard.
        }
      }
      if (!options.silent) {
        toast(error.message || "Your changes could not be saved.", "error", 6000);
      }
      return Promise.reject(error);
    }

    st.savePromise = st.savePromise
      .catch(function () {
        return null;
      })
      .then(function () {
        isSaving = true;
        setStatus("saving");

        var requestState = stateFor(snapshot.page);
        requestState.autoSaveDueAt = null;
        if (activePage === snapshot.page) updateLastSaveTime();
        var expectedChecksum = requestState.savedChecksum;

        return storePayloadToServer(
          snapshot.page,
          snapshot.payload,
          expectedChecksum,
        ).then(function (response) {
            var currentSt = stateFor(snapshot.page);
            currentSt.savedChecksum = response.checksum;
            currentSt.loadedChecksum = response.checksum;
            currentSt.loadedStatus = "draft";
            if (currentSt.revision === snapshot.revision) clearLocalCopy(snapshot.page);
            else scheduleLocalCopy();
            // A saved edit is ahead of the live version until the server's
            // pages-status confirms otherwise; mark it pending eagerly so the
            // counter stays truthful before the next refresh.
            _serverDraftPages[snapshot.page] = true;
            currentSt.autoSaveDueAt = null;

            if (
              activePage !== snapshot.page &&
              currentSt.revision === snapshot.revision
            ) {
              // The user switched pages while this save was in flight: the
              // saved page is clean now, otherwise it stays "dirty" forever.
              currentSt.dirty = false;
              currentSt.lastSavedAt = Date.now();
              updatePageStateBadge(snapshot.page);
            }

            if (
              activePage === snapshot.page &&
              stateFor(snapshot.page).revision === snapshot.revision
            ) {
              currentSt.dirty = false;
              currentSt.lastSavedAt = Date.now();
              updateLastSaveTime();
              completeGuideStep("save");
              setStatus("saved");
              updatePageStateBadge(snapshot.page);
              fadeStatus();
              hideSaveErrorBanner();
            }

            return response;
          })
          .catch(function (error) {
            var currentSt = stateFor(operationPage);
            if (activePage === snapshot.page) {
              currentSt.dirty = true;
              updatePageStateBadge(snapshot.page);
            }
            handleBuilderRequestError(error);
            // handleBuilderRequestError already shows one friendly toast; the
            // banner adds the retry action, so do not duplicate the message.
            showSaveErrorBanner(error);
            throw error;
          })
          .finally(function () {
            isSaving = false;
          });
      });

    return st.savePromise;
  }
  on($("#tbSave"), "click", function () {
    saveDraft({ silent: false, force: true }).catch(function () {
      // saveDraft already reports the structured error in the builder UI.
    });
  });
  on($("#bldSaveErrorRetry"), "click", function () {
    saveDraft({ silent: false, force: true }).catch(function () {
      // The banner stays visible; saveDraft explains the reason.
    });
  });
  on($("#bldSaveErrorDismiss"), "click", hideSaveErrorBanner);

  // -- Go live with everything: pages + brand colours -----
  // Uses only existing endpoints. Pages are published one after another so a
  // failure in one page never blocks the others; one summary toast follows.
  function listPendingPublishItems() {
    var current = normalizePageSlug(currentPage());
    var items = [];
    var seen = {};
    function addPage(slug) {
      if (seen[slug]) return;
      seen[slug] = true;
      items.push({
        kind: "page",
        slug: slug,
        label: (BUILDER_PAGES && BUILDER_PAGES[slug]) || slug,
      });
    }
    var currentState = stateFor(current);
    if (currentState.dirty || _serverDraftPages[current]) {
      addPage(current);
    }
    Object.keys(_serverDraftPages).forEach(function (slug) {
      if (!_serverDraftPages[slug]) return;
      var st = pageStates[slug];
      // Published in this session: live even if the status list is stale.
      if (st && st.loadedStatus === "published" && !st.dirty) return;
      addPage(slug);
    });
    Object.keys(pageStates).forEach(function (slug) {
      var st = pageStates[slug];
      if (st && (st.dirty || _serverDraftPages[slug])) addPage(slug);
    });
    if (_brandDraftPending) {
      items.push({ kind: "brand", label: "Brand colours" });
    }
    return items;
  }

  // -- Go live batch (Step 19) -----
  // One outer owner runs the whole batch: one busy lock, sequential verified
  // publishes, exact per-item success/failure reporting. Each page publish
  // stays a separate committed transaction; partial success is reported
  // honestly and nothing is rolled back.
  var frozenManifest = null;
  var publishBatchPromise = null;

  function buildPendingManifest(reviewedPages) {
    var current = normalizePageSlug(currentPage());
    var items = [];
    var seen = {};

    function addPage(slug, label) {
      if (seen[slug]) return;
      seen[slug] = true;
      var st = stateFor(slug);
      items.push({
        kind: "page",
        slug: slug,
        label: label || (BUILDER_PAGES && BUILDER_PAGES[slug]) || slug,
        checksum: (reviewedPages && reviewedPages[slug] && reviewedPages[slug].draft_checksum) ||
          st.savedChecksum || st.loadedChecksum || null,
        revision: st.revision,
      });
    }

    Object.keys(_serverDraftPages).forEach(function (slug) {
      if (!_serverDraftPages[slug]) return;
      var st = pageStates[slug];
      // Published in this session: live even if the status list is stale.
      if (st && st.loadedStatus === "published" && !st.dirty) return;
      addPage(slug);
    });
    Object.keys(pageStates).forEach(function (slug) {
      var st = pageStates[slug];
      if (st && (st.dirty || _serverDraftPages[slug])) addPage(slug);
    });
    if (_brandDraftPending) {
      items.push({
        kind: "brand",
        label: "Brand colours",
        checksum: brandState.draftChecksum,
        styleRevision: brandState.styleRevision,
        revision: 0,
      });
    }

    // Freeze every item and the manifest; later edits invalidate it.
    var frozenItems = items.map(function (item) {
      return Object.freeze(item);
    });
    return Object.freeze({
      page: current,
      items: Object.freeze(frozenItems),
    });
  }

  function publishBrandChecksum() {
    return requestBuilderJson(getEndpoints(activePage).themeSettingsLoad, {
      method: "GET",
      credentials: "same-origin",
    }).then(function (res) {
      var checksum = res && res.status === "draft" && res.checksum
        ? res.checksum
        : null;
      return { checksum: checksum, styleRevision: res.style_revision };
    });
  }

  function publishSingleItemVerified(item) {
    if (item.kind === "brand") {
      return publishBrandChecksum().then(function (fresh) {
        if (!fresh.checksum) {
          throw new Error("DRAFT_MISSING");
        }
        if ((item.checksum && fresh.checksum !== item.checksum) ||
            fresh.styleRevision !== item.styleRevision) {
          var conflict = new Error("DRAFT_CONFLICT");
          conflict.code = "DRAFT_CONFLICT";
          throw conflict;
        }
        var expected = item.checksum || fresh.checksum;
        return requestBuilderJson(
          getEndpoints(activePage).themeSettingsPublish,
          {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              "X-CSRF-Token": CSRF,
            },
            credentials: "same-origin",
            body: JSON.stringify({ expected_checksum: expected, expected_style_revision: item.styleRevision }),
          },
        ).then(function () {
          return { item: item, checksum: expected };
        });
      });
    }

    var slug = item.slug;
    return requestBuilderJson(getEndpoints(slug).status, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (status) {
        if (!status || !status.draft || !status.draft.exists || !status.draft.checksum) {
          var missing = new Error("DRAFT_MISSING");
          missing.code = "DRAFT_MISSING";
          throw missing;
        }
        if (item.checksum && status.draft.checksum !== item.checksum) {
          var conflict = new Error("DRAFT_CONFLICT");
          conflict.code = "DRAFT_CONFLICT";
          throw conflict;
        }
        return requestBuilderJson(getEndpoints(slug).publish, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({ expected_checksum: status.draft.checksum }),
        }).then(function (publishRes) {
          // Verify the response matches the item before any success side effect.
          if (
            (publishRes.page && publishRes.page !== slug) ||
            (publishRes.checksum && publishRes.checksum !== status.draft.checksum)
          ) {
            throw new Error("Publish verification failed.");
          }
          return requestBuilderJson(getEndpoints(slug).status, {
            method: "GET",
            credentials: "same-origin",
          }).then(function (after) {
            if (
              !after ||
              !after.published ||
              after.published.checksum !== publishRes.checksum
            ) {
              throw new Error("Publish verification failed.");
            }
            return { item: item, checksum: publishRes.checksum };
          });
        });
      })
      .then(function (result) {
        // Only after verification: clear this page's pending state.
        _serverDraftPages[slug] = false;
        var st = pageStates[slug];
        if (st) {
          st.loadedStatus = "published";
          // Clear local dirty only when the revision still equals the
          // captured revision (no edits happened while publishing).
          if (st.revision === item.revision) {
            st.dirty = false;
          }
        }
        updatePageStateBadge(slug);
        return result;
      });
  }

  // Round 3 / F7: the first successful publish gets a small celebration
  // with the site link; later publishes keep the plain summary toast.
  function isFirstLivePublish() {
    try {
      return (
        window.localStorage.getItem("royalpanel.builder.firstpublish.done") !==
        "1"
      );
    } catch (error) {
      return false;
    }
  }

  function celebrateFirstLivePublish() {
    if (!isFirstLivePublish()) return;
    try {
      window.localStorage.setItem("royalpanel.builder.firstpublish.done", "1");
    } catch (error) {}
    var modalEl = document.getElementById("bldFirstLiveModal");
    var closeBtn = document.getElementById("bldFirstLiveClose");
    if (modalEl) openBuilderModal(modalEl, closeBtn);
  }

  function runPublishBatch(manifest) {
    manifest = manifest || frozenManifest;
    if (!manifest || !Array.isArray(manifest.items)) {
      return Promise.reject(new Error("REVIEW_REQUIRED"));
    }
    if (publishBatchPromise) return publishBatchPromise;

    publishBatchPromise = (function () {
      bldTrack("publish.started", { items: manifest.items.length });
      isPublishing = true;
      setBuilderBusy(true);
      var summary = { done: [], failed: [] };
      var chain = Promise.resolve();
      manifest.items.forEach(function (item) {
        chain = chain.then(function () {
          return publishSingleItemVerified(item).then(
            function (result) {
              summary.done.push(result.item);
            },
            function (error) {
              summary.failed.push({
                item: item,
                code: (error && error.code) || "PUBLISH_FAILED",
                message: (error && error.message) || String(error),
              });
            },
          );
        });
      });

      return chain.then(function () {
        // Checklist completion happens once, after verified successes only.
        if (!summary.failed.length && summary.done.length) {
          if (typeof window.checkChecklistStep === "function") {
            window.checkChecklistStep(5);
          }
        }
        return loadPageStatusDots()
          .catch(function () {
            return null;
          })
          .then(function () {
            return loadThemeColorSettings().catch(function () {
              return null;
            });
          })
          .then(function () {
            invalidatePageStatusDots();
            updateGoLiveCounter();
            if (summary.failed.length) {
              toast(
                "These did not go live: " +
                  summary.failed
                    .map(function (entry) {
                      return entry.item.label;
                    })
                    .join(", ") +
                  (manifest.partial ? ". Unchecked changes remain private." : ". Everything else is live.") +
                  " Open the item, save it, and publish again.",
                "error",
                9000,
              );
            } else if (summary.done.length) {
              toast(
                (manifest.partial ? "Published selected changes · " : "Everything is live: ") +
                  summary.done
                    .map(function (entry) {
                      // summary.done holds the items themselves; only
                      // summary.failed wraps each item.
                      return entry.label;
                    })
                    .join(", ") +
                  ".",
                "success",
                6000,
              );
              celebrateFirstLivePublish();
            }
            return summary;
          });
      });
    })()
      .finally(function () {
        isPublishing = false;
        setBuilderBusy(false);
        toggleAudienceSelect();
        publishBatchPromise = null;
        frozenManifest = null;
      });

    return publishBatchPromise;
  }

  // Step 19: any edit invalidates a frozen review manifest immediately.
  function invalidateReviewManifest() {
    frozenManifest = null;
  }

  function publishEverything(manifest) {
    manifest = manifest || frozenManifest || buildPendingManifest();
    if (!manifest || !manifest.items || !manifest.items.length) {
      toast("Your saved changes are already live.", "info", 4200);
      return Promise.resolve({ done: [], failed: [] });
    }
    return runPublishBatch(manifest);
  }

  // Step 19 Action A: opening the review flushes pending edits, saves the
  // current page, refreshes pending counts, and freezes the manifest the
  // Confirm button will publish. An existing Brand draft is reflected by
  // the pending flags; no new draft is created when there were no edits.
  function openGoLiveReview(previousSelection) {
    if (brandState.busy) {
      toast("Wait for the site style update to finish, then review your changes.", "info");
      return Promise.resolve(false);
    }
    if (hasGuidedBrandCandidate()) {
      toast("Save your site style privately in Site style, then review your changes.", "info", 5000);
      return Promise.resolve(false);
    }
    var publishPage = normalizePageSlug(currentPage());
    var flush = flushInspectorPending();
    if (flush && flush.ok === false) {
      toast("Finish typing before going live.", "info", 3400);
      return Promise.resolve(false);
    }

    setBuilderBusy(true);
    var saveChain = Promise.resolve();
    if (activeState().dirty) {
      saveChain = saveChain.then(function () {
        return saveDraft({ silent: true, force: true });
      });
    }

    return saveChain
      .then(function () {
        return Promise.all([loadPageStatusDots(true), loadThemeColorSettings()]);
      })
      .then(function (results) {
        frozenManifest = buildPendingManifest(results[0]);
        var goLiveModal = document.getElementById("bldGoLiveModal");
        var goLiveConfirm = document.getElementById("bldGoLiveConfirm");
        var goLivePage = document.getElementById("bldGoLivePage");
        if (goLivePage) {
          var pageMap = BUILDER_PAGES || {};
          goLivePage.textContent = pageMap[publishPage] || publishPage;
        }
        var goLiveTitle = document.getElementById("bldGoLiveTitle");
        if (goLiveTitle) {
          goLiveTitle.textContent = isDesignerV2()
            ? "Publish your changes?"
            : "Go live with your changes?";
        }
        // Step 19/20: Confirm stays disabled until the comparison panes for
        // the frozen manifest load successfully.
        if (goLiveConfirm) {
          goLiveConfirm.disabled = true;
          goLiveConfirm.textContent =
            frozenManifest && !frozenManifest.items.length
              ? "Already live"
              : publishConfirmLabel(1, false);
        }
        renderGoLiveChecks();
        var reviewPage = renderGoLiveList(previousSelection) || publishPage;
        if (isGuidedWorkspace()) {
          var guidedReviewTitle = document.getElementById("bldGoLiveTitle");
          var guidedReviewIntro = document.querySelector("#bldGoLiveModal .bld-golive-intro");
          if (guidedReviewTitle) guidedReviewTitle.textContent = "Review your changes";
          if (guidedReviewIntro) guidedReviewIntro.textContent =
            "Choose what goes live. Unchecked items stay private.";
        }
        loadGoLiveCompare(reviewPage);
        if (goLiveModal) {
          openBuilderModal(goLiveModal, goLiveConfirm);
        }
        // Round 3 / F7: first ever go-live gets the three-step guide above
        // the review; afterwards it never appears again.
        var firstTimeBox = document.getElementById("bldGoLiveFirst");
        if (firstTimeBox) {
          firstTimeBox.hidden = isGuidedWorkspace() || !isFirstLivePublish();
        }
        return true;
      })
      .catch(function (error) {
        handleBuilderRequestError(error);
        toast(
          (error && error.message) || "Could not prepare the review.",
          "error",
          5200,
        );
        return false;
      })
      .finally(function () {
        setBuilderBusy(false);
      });
  }

  // Round E: one verb per mode. v2 says "Publish"; the classic builder keeps
  // its original "go live" wording.
  function publishConfirmLabel(count, singleBrand) {
    if (isDesignerV2()) {
      return count > 1 ? "Publish all " + count : "Publish now";
    }
    if (count > 1) return "Yes, go live with all " + count;
    return singleBrand ? "Yes, make it live" : "Yes, go live";
  }

  function renderGuidedPublishList(previousSelection) {
    var host = document.getElementById("bldGoLiveList");
    var confirm = document.getElementById("bldGoLiveConfirm");
    if (!host || !window.ThemeBuilderBeginnerWorkspace) return;
    var items = frozenManifest ? frozenManifest.items : [];
    host.replaceChildren();
    var heading = document.createElement("strong");
    var updateSelection;
    heading.textContent = items.length ? "Items included in this publish" : "No unpublished items";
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
      var original = frozenManifest;
      var list = document.createElement("ul");
      var choices = [];
      var firstPage = items.find(function (item) { return item.kind === "page"; });
      var previewPage = firstPage && !items.some(function (item) { return item.slug === original.page; })
        ? firstPage.slug : original.page;
      var tools = document.createElement("div");
      tools.className = "bld-publish-tools";
      updateSelection = function (skipCompare) {
        if (!frozenManifest) return;
        var chosen = items.filter(function (_, index) { return choices[index].checked; });
        frozenManifest = Object.freeze({ page: original.page, items: Object.freeze(chosen), partial: chosen.length < items.length });
        var pages = chosen.filter(function (item) { return item.kind === "page"; });
        if (!pages.some(function (item) { return item.slug === previewPage; })) {
          previewPage = pages.length ? pages[0].slug : original.page;
        }
        reach.textContent = chosen.length + " of " + items.length + " selected. Unchecked items stay private.";
        confirm.textContent = chosen.length ? "Publish " + chosen.length + (chosen.length === 1 ? " item" : " items") : "Select items to publish";
        confirm.disabled = true;
        var checks = document.getElementById("bldGoLiveChecks");
        if (checks) checks.hidden = !pages.some(function (item) { return item.slug === original.page; });
        if (skipCompare !== true) loadGoLiveCompare(previewPage);
      };
      function shortcut(text, predicate) {
        var button = document.createElement("button");
        button.className = "tb-btn";
        button.type = "button";
        button.textContent = text;
        on(button, "click", function () {
          choices.forEach(function (input, index) { input.checked = predicate(items[index]); });
          updateSelection();
        });
        tools.appendChild(button);
      }
      if (items.length > 1) {
        var currentOnly = function (item) { return item.slug === original.page; };
        if (items.some(currentOnly)) shortcut("This page only", currentOnly);
        shortcut("Select all", function () { return true; });
        host.appendChild(tools);
      }
      items.forEach(function (item) {
        var row = document.createElement("li");
        var content = document.createElement("label");
        var input = document.createElement("input");
        input.type = "checkbox";
        input.checked = !previousSelection || previousSelection.some(function (prior) {
          return prior.kind === item.kind && prior.slug === item.slug;
        });
        input.value = item.slug || "site-style";
        input.setAttribute("aria-label", item.kind === "brand" ? "Site style" : item.label);
        on(input, "change", updateSelection);
        choices.push(input);
        content.appendChild(input);
        var name = document.createElement("strong");
        name.textContent = item.kind === "brand" ? "Site style" : item.label;
        var scope = document.createElement("small");
        scope.textContent = window.ThemeBuilderBeginnerWorkspace.publishScope(item);
        content.append(name, scope);
        row.appendChild(content);
        if (item.kind === "page" && items.length > 1) {
          var view = document.createElement("button");
          view.type = "button";
          view.className = "tb-btn";
          view.textContent = "Compare";
          view.setAttribute("aria-label", "Compare " + item.label);
          on(view, "click", function () {
            previewPage = item.slug;
            loadGoLiveCompare(previewPage);
            document.getElementById("bldGoLiveCompare").scrollIntoView({ block: "nearest" });
          });
          row.appendChild(view);
        }
        list.appendChild(row);
      });
      host.appendChild(list);
    }
    var explanation = document.createElement("p");
    explanation.textContent = items.length
      ? "Items publish one at a time. If an item fails, the result will tell you which items are live and which still need attention."
      : "Keep editing to create a new private change.";
    host.appendChild(explanation);
    host.hidden = false;
    if (confirm) confirm.textContent = items.length
      ? "Publish " + items.length + " item" + (items.length === 1 ? "" : "s")
      : "No changes to publish";
    if (items.length && previousSelection) updateSelection(true);
    return previewPage;
  }
  function renderGoLiveList(previousSelection) {
    if (isGuidedWorkspace()) {
      return renderGuidedPublishList(previousSelection);
    }
    var host = document.getElementById("bldGoLiveList");
    var confirmBtn = document.getElementById("bldGoLiveConfirm");
    if (!host) return;
    var items = listPendingPublishItems();
    var multiple =
      items.length > 1 || (items.length === 1 && items[0].kind === "brand");
    if (!multiple) {
      host.hidden = true;
      host.innerHTML = "";
      // Keep the "Already live" label when nothing is pending; only a real
      // single item renames the confirm action.
      if (confirmBtn && items.length) {
        confirmBtn.textContent = publishConfirmLabel(1, false);
      }
      return;
    }
    var html = "<strong>These go live together</strong><ul>";
    items.forEach(function (item) {
      html +=
        '<li><i class="fa-solid ' +
        (item.kind === "brand" ? "fa-palette" : "fa-file-lines") +
        '" aria-hidden="true"></i><span>' +
        escapeHtml(item.label) +
        "</span></li>";
    });
    html += "</ul>";
    host.innerHTML = html;
    host.hidden = false;
    if (confirmBtn) {
      confirmBtn.textContent = publishConfirmLabel(
        items.length,
        items.length === 1,
      );
    }
  }

  // -- Pre-publish checks (review screen) -----
  // Suggestions only - they never block publishing. Wording follows
  // "what happened / why / what to do" like the rest of the redesign.
  function componentDisplayLabel(component) {
    if (!component) return "Element";
    var attrs = component.getAttributes ? component.getAttributes() : {};
    var label =
      attrs["data-bld-node-label"] || attrs["data-bld-label"] || "";
    if (!label && component.getName) label = component.getName() || "";
    if (!label && component.get("tagName")) {
      label = String(component.get("tagName")).toLowerCase();
    }
    var el = component.getEl && component.getEl();
    if (el && el.textContent) {
      var text = String(el.textContent).trim().replace(/\s+/g, " ");
      if (text) {
        label = label + ' - "' + text.slice(0, 40) + (text.length > 40 ? "..." : "") + '"';
      }
    }
    return label || "Element";
  }

  function collectPrePublishIssues() {
    var issues = [];
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper) return issues;

    var missingAlt = [];
    var missingAltTargets = [];
    wrapper.find("img").forEach(function (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      var src = String(attrs.src || "").trim();
      var alt = String(attrs.alt || "").trim();
      if (src !== "" && alt === "") {
        missingAlt.push(componentDisplayLabel(component));
        missingAltTargets.push(component);
      }
    });
    if (missingAlt.length) {
      issues.push({
        icon: "fa-regular fa-image",
        targets: missingAltTargets,
        title:
          missingAlt.length === 1
            ? "1 picture has no description"
            : missingAlt.length + " pictures have no description",
        detail:
          "Describe what the pictures show for visitors who cannot see them: " +
          missingAlt.slice(0, 3).join("; ") +
          (missingAlt.length > 3 ? " ..." : ""),
      });
    }

    var emptyLinks = [];
    var emptyLinkTargets = [];
    wrapper.find("a").forEach(function (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      var href = String(attrs.href || "").trim();
      if (href === "" || href === "#" || /^javascript:/i.test(href)) {
        emptyLinks.push(componentDisplayLabel(component));
        emptyLinkTargets.push(component);
      }
    });
    if (emptyLinks.length) {
      issues.push({
        icon: "fa-solid fa-link-slash",
        targets: emptyLinkTargets,
        title:
          emptyLinks.length === 1
            ? "1 link has no destination"
            : emptyLinks.length + " links have no destination",
        detail:
          "These links do nothing when clicked. Point them at a page or website: " +
          emptyLinks.slice(0, 3).join("; ") +
          (emptyLinks.length > 3 ? " ..." : ""),
      });
    }

    var placeholderText = [];
    var placeholderTargets = [];
    wrapper
      .find("p, h1, h2, h3, h4, h5, h6, span, li, button, a, code, input")
      .forEach(function (component) {
        var attrs = component.getAttributes ? component.getAttributes() : {};
        var content = String(component.get("content") || "") + " " + String(attrs.value || "");
        if (content.trim() === "") return;
        var isGenericPlaceholder =
          /lorem ipsum|your text here|placeholder text|insert text|sample text/i.test(
            content,
          );
        var isCustomSample =
          attrs["data-bld-origin"] === "custom" &&
          /yoursite\.com|sk-xxxxxxxxxxxxxxxxxxxx|Example price|Example plans:/i.test(
            content,
          );
        if (isGenericPlaceholder || isCustomSample) {
          placeholderText.push(componentDisplayLabel(component));
          placeholderTargets.push(component);
        }
      });
    if (placeholderText.length) {
      issues.push({
        icon: "fa-solid fa-keyboard",
        targets: placeholderTargets,
        title:
          placeholderText.length === 1
            ? "1 text still looks like a placeholder"
            : placeholderText.length + " texts still look like placeholders",
        detail:
          "Replace the sample text with your own words so visitors see real information: " +
          placeholderText.slice(0, 3).join("; ") +
          (placeholderText.length > 3 ? " ..." : ""),
      });
    }

    // Text that may be too small to read comfortably on a phone.
    var tinyText = [];
    var tinyTargets = [];
    try {
      editor.DomComponents.getWrapper()
        .find('[style*="font-size"]')
        .forEach(function (component) {
          var tinyStyle = component.getStyle ? component.getStyle() : {};
          var tinyMatch = String(tinyStyle["font-size"] || "").match(
            /^(\d+(?:\.\d+)?)px$/i,
          );
          if (tinyMatch && parseFloat(tinyMatch[1]) < 12) {
            tinyText.push(componentDisplayLabel(component));
            tinyTargets.push(component);
          }
        });
    } catch (error) {
      // The tiny-text check is optional.
    }
    if (tinyText.length) {
      issues.push({
        icon: "fa-solid fa-text-height",
        targets: tinyTargets,
        title:
          tinyText.length === 1
            ? "1 text may be too small on a phone"
            : tinyText.length + " texts may be too small on a phone",
        detail:
          "Small text is hard to read on phones. Consider making it larger: " +
          tinyText.slice(0, 3).join("; ") +
          (tinyText.length > 3 ? " ..." : ""),
      });
    }

    // Elements that overflow horizontally in Phone preview.
    var overflowText = [];
    var overflowTargets = [];
    try {
      var activeDev = getActiveDeviceName ? getActiveDeviceName() : "Desktop";
      var frameDoc = editor.Canvas && editor.Canvas.getDocument ? editor.Canvas.getDocument() : null;
      if (activeDev === "Mobile" && frameDoc && frameDoc.body) {
        var viewportW = frameDoc.documentElement.clientWidth || 375;
        wrapper.find("[data-bld-origin='custom']").forEach(function (component) {
          var el = component.getEl && component.getEl();
          if (!el || !el.getBoundingClientRect) return;
          var rect = el.getBoundingClientRect();
          if (rect.width > viewportW + 8 && overflowTargets.length < 5) {
            overflowText.push(componentDisplayLabel(component));
            overflowTargets.push(component);
          }
        });
      }
    } catch (error) {
      // Optional check.
    }
    if (overflowText.length) {
      issues.push({
        key: "mobile-overflow",
        icon: "fa-solid fa-mobile-screen",
        targets: overflowTargets,
        title:
          overflowText.length === 1
            ? "1 item is wider than a phone screen"
            : overflowText.length + " items are wider than a phone screen",
        detail:
          "Visitors on phones may have to scroll sideways. Try setting Width to Auto or Full width: " +
          overflowText.slice(0, 3).join("; ") +
          (overflowText.length > 3 ? " ..." : ""),
      });
    }

    return issues;
  }

  var _dismissedGoLiveIssues = Object.create(null);

  function renderGoLiveChecks() {
    var host = document.getElementById("bldGoLiveChecks");
    if (!host) return;
    if (isGuidedWorkspace() && frozenManifest && !frozenManifest.items.some(function (item) {
      return item.slug === frozenManifest.page;
    })) {
      host.hidden = true;
      return;
    }
    var allIssues = collectPrePublishIssues();
    var issues = allIssues.filter(function (issue) {
      var issueKey = String(issue.key || issue.title || "");
      return !_dismissedGoLiveIssues[issueKey];
    });
    host.hidden = false;

    // Changes summary: a quick count of what this update actually contains.
    var summaryHtml = "";
    try {
      var payload = buildSavePayload(normalizePageSlug(currentPage()));
      var sections = payload.sections || {};
      var customCount = 0;
      var styledCount = 0;
      Object.keys(sections).forEach(function (key) {
        var patch = sections[key] || {};
        customCount += (patch.before || []).length + (patch.after || []).length;
        if (patch.styles) styledCount += 1;
      });
      var overrides = payload["base-overrides"] || {};
      var overrideCount = Object.keys(overrides).reduce(function (
        total,
        section,
      ) {
        return total + Object.keys(overrides[section] || {}).length;
      }, 0);
      var bits = [];
      if (customCount) {
        bits.push(
          customCount +
            (customCount === 1 ? " section" : " sections") +
            " with your content",
        );
      }
      if (overrideCount) {
        bits.push(
          overrideCount +
            (overrideCount === 1 ? " theme element" : " theme elements") +
            " with text or design changes",
        );
      }
      if (styledCount) {
        bits.push(
          styledCount +
            (styledCount === 1 ? " section" : " sections") +
            " with background or spacing changes",
        );
      }
      if (bits.length) {
        summaryHtml =
          '<div class="bld-golive-check bld-golive-check--summary"><i class="fa-solid fa-list-check" aria-hidden="true"></i><div><strong>This update includes</strong><span>' +
          escapeHtml(bits.join(", ")) +
          ".</span></div></div>";
      }
    } catch (error) {
      // A summary is optional; never block the review because of it.
    }

    if (!issues.length) {
      host.className = "bld-golive-checks is-clean";
      host.innerHTML =
        summaryHtml +
        '<div class="bld-golive-check"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><div><strong>Ready to publish \u2713 — Quick check passed</strong><span>No missing picture descriptions, empty links or placeholder text found.</span></div></div>';
      return;
    }
    host.className = "bld-golive-checks";
    var html =
      summaryHtml +
      '<div class="bld-golive-status-head"><strong>' +
      issues.length +
      (issues.length === 1 ? " thing to review" : " things to review") +
      "</strong><span>Optional suggestions before publishing</span></div>";
    issues.forEach(function (issue, issueIndex) {
      var issueKey = String(issue.key || issue.title || issueIndex);
      var fixButton = "";
      if (issue.targets && issue.targets.length) {
        fixButton =
          '<button type="button" class="bld-golive-fix" data-fix-issue="' +
          issueIndex +
          '">' +
          (issue.targets.length > 1 ? "Show me the first one" : "Show me") +
          "</button>";
      }
      var dismissButton =
        '<button type="button" class="bld-golive-dismiss" data-dismiss-issue="' +
        escapeHtml(issueKey) +
        '">This is fine</button>';
      html +=
        '<div class="bld-golive-check"><i class="fa-solid ' +
        issue.icon +
        '" aria-hidden="true"></i><div><strong>' +
        escapeHtml(issue.title) +
        "</strong><span>" +
        escapeHtml(issue.detail) +
        "</span><div class=\"bld-golive-check__actions\">" +
        fixButton +
        dismissButton +
        "</div></div></div>";
    });
    html +=
      '<p class="bld-golive-checks__hint">These are suggestions - you can still publish and fix them later.</p>';
    host.innerHTML = html;
    host.onclick = function (event) {
      var dismissBtn =
        event.target && event.target.closest
          ? event.target.closest("[data-dismiss-issue]")
          : null;
      if (dismissBtn) {
        var keyToDismiss = dismissBtn.getAttribute("data-dismiss-issue");
        if (keyToDismiss) {
          _dismissedGoLiveIssues[keyToDismiss] = true;
          renderGoLiveChecks();
        }
        return;
      }
      var btn =
        event.target && event.target.closest
          ? event.target.closest("[data-fix-issue]")
          : null;
      if (!btn) return;
      var issue = issues[parseInt(btn.getAttribute("data-fix-issue"), 10)];
      var target = issue && issue.targets ? issue.targets[0] : null;
      if (!target) return;
      var modal = document.getElementById("bldGoLiveModal");
      if (modal) closeBuilderModal(modal);
      try {
        editor.select(target);
        var targetEl = target.getEl ? target.getEl() : null;
        if (targetEl && targetEl.scrollIntoView) {
          targetEl.scrollIntoView({ block: "center" });
        }
      } catch (error) {
        // Selection is a convenience; the modal is already closed.
      }
      toast(
        "Selected it for you. Fix it in the Edit panel, then publish again.",
        "info",
        5000,
      );
    };
  }

  // -- Before / after comparison for the Go-live review -----
  // Renders both the live page and the current draft server-side so the
  // review can show exactly what will change (Step 20).
  // Comparison documents use ONLY each pane's server-provided asset
  // manifest, body class and CSS. The live editor canvas contributes
  // nothing, so unrelated canvas styles can never alter a pane.
  function isApprovedAssetUrl(url) {
    var value = String(url || "");
    if (!value) return false;
    if (value.indexOf("//") === 0) return false;
    if (/^[a-z][a-z0-9+.-]*:/i.test(value)) return false;
    if (value.indexOf("..") !== -1) return false;
    return (
      /^core\/temp\/client\/[a-zA-Z0-9_-]+\//.test(value) ||
      /^\/assets\//.test(value)
    );
  }

  function neutralizedStyleText(css) {
    return String(css || "").replace(/<\/style/gi, "<\\/style");
  }

  function buildCompareDocument(pane, fallbackBodyClass, approvedAssets) {
    pane = pane || {};
    var html = String(pane.html || "");
    var css = String(pane.css || "");
    var bodyClass = String(pane.body_class || fallbackBodyClass || "");

    var assets = [];
    var approved =
      approvedAssets instanceof Set
        ? approvedAssets
        : new Set(approvedAssets || []);
    (Array.isArray(pane.assets) ? pane.assets : []).forEach(function (asset) {
      var url = String(asset || "");
      if (approved.has(url) || isApprovedAssetUrl(url)) {
        if (assets.indexOf(url) === -1) assets.push(url);
      }
    });

    // Defense in depth: no scripts, embedded frames, base tags or inline
    // handlers inside a comparison pane.
    html = html
      .replace(/<script[\s\S]*?<\/script\s*>/gi, "")
      .replace(/<(script|iframe|object|embed|base)(\s[^>]*)?>/gi, "<$1-disabled>")
      .replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, "")
      .replace(/\ssrcdoc\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, "");

    var head = '<!DOCTYPE html><html><head><meta charset="utf-8">';
    head +=
      '<style>html,body{margin:0;padding:0;} .bld-golive-pane-label{margin:0 0 6px;' +
      "font:600 12px/1.4 system-ui,sans-serif;color:#cbd5e1;" +
      'text-transform:uppercase;letter-spacing:.4px;}</style>';
    assets.forEach(function (url) {
      head +=
        '<link rel="stylesheet" href="' +
        escapeHtml(url) +
        '">';
    });
    head += "<style>" + neutralizedStyleText(css) + "</style></head>";

    return (
      head +
      '<body class="' +
      escapeHtml(bodyClass) +
      '">' +
      html +
      "</body></html>"
    );
  }

  // Historical thumbnails render from the version pane's own assets.
  function buildThumbPreview(data) {
    return buildCompareDocument(
      {
        html: data.html || "",
        css: data.css || "",
        assets: data.assets,
        body_class: data.body_class,
      },
      "",
    );
  }

  function fetchCompareData(page, selection) {
    var audience = previewAudienceForPage(page);
    var scope = "";
    if (selection) {
      if (!selection.items.some(function (item) { return item.slug === page; })) scope += "&layout=live";
      if (!selection.items.some(function (item) { return item.kind === "brand"; })) scope += "&style=live";
    }
    return requestBuilderJson(
      getEndpoints(page).comparePages + "&audience=" + audience + scope,
      {
        method: "GET",
        credentials: "same-origin",
        headers: { "X-CSRF-Token": CSRF },
      },
    );
  }

  // The latest review compare request wins; a stale response can never
  // replace a newer review's panes.
  var compareLoadGeneration = 0;

  function loadGoLiveCompare(page) {
    var host = document.getElementById("bldGoLiveCompare");
    if (!host) return Promise.resolve();
    var hint = document.getElementById("bldGoLiveCompareHint");
    var liveFrame = document.getElementById("bldGoLiveFrameLive");
    var draftFrame = document.getElementById("bldGoLiveFrameDraft");
    if (!liveFrame || !draftFrame) return Promise.resolve();
    var requestId = ++compareLoadGeneration;
    var reviewed = frozenManifest;
    var confirmBtn = document.getElementById("bldGoLiveConfirm");
    var retry = document.getElementById("bldGoLiveCompareRetry");
    retry.hidden = true;
    if (confirmBtn) confirmBtn.disabled = true;
    liveFrame.removeAttribute("srcdoc");
    draftFrame.removeAttribute("srcdoc");

    var liveLabel = document.getElementById("bldGoLiveLiveLabel");
    var draftLabel = document.getElementById("bldGoLiveDraftLabel");
    var audienceLabel = previewAudienceForPage(page) === "guest" ? "Guest" : "Signed-in";
    if (liveLabel) liveLabel.textContent = "Live \u00b7 " + audienceLabel;
    if (draftLabel) draftLabel.textContent = "Draft \u00b7 " + audienceLabel;

    host.hidden = false;
    if (hint) {
      hint.hidden = false;
      hint.textContent = "Loading the before / after preview\u2026";
    }

    var pageLabel = document.getElementById("bldGoLivePage");
    if (pageLabel) pageLabel.textContent = BUILDER_PAGES[page] || page;
    var title = document.getElementById("bldCompareTitle");
    if (title) title.textContent = BUILDER_PAGES[page] || page;
    return fetchCompareData(page, reviewed)
      .then(function (data) {
        if (requestId !== compareLoadGeneration) return;
        if (!data || data.success !== true) {
          throw new Error("compare unavailable");
        }

        // Review verification: the compare panes must match the frozen
        // manifest. Any mismatch disables Confirm and asks for a refresh.
        if (reviewed !== frozenManifest) return;
        if (frozenManifest && Array.isArray(frozenManifest.items)) {
          var pageItem = frozenManifest.items.filter(function (entry) {
            return entry.kind === "page" && entry.slug === page;
          })[0];
          var manifestBrand = frozenManifest.items.filter(function (entry) {
            return entry.kind === "brand";
          })[0];
          var layoutMismatch =
            pageItem &&
            data.draft_checksum !== undefined &&
            pageItem.checksum &&
            data.draft_checksum !== pageItem.checksum;
          var brandMismatch =
            manifestBrand &&
            data.brand_draft_checksum !== undefined &&
            manifestBrand.checksum &&
            data.brand_draft_checksum !== manifestBrand.checksum;
          var styleMismatch = manifestBrand && manifestBrand.styleRevision !== undefined &&
            data.style_revision !== manifestBrand.styleRevision;
          if ((layoutMismatch || brandMismatch || styleMismatch) && confirmBtn) {
            confirmBtn.disabled = true;
            if (hint) {
              hint.textContent =
                "Changes updated. Refresh preview to continue.";
            }
            retry.hidden = false;
            return;
          }
        }

        var approvedAssets = [];
        [data.live, data.draft].forEach(function (pane) {
          (pane && Array.isArray(pane.assets) ? pane.assets : []).forEach(
            function (asset) {
              var url = String(asset || "");
              if (
                isApprovedAssetUrl(url) &&
                approvedAssets.indexOf(url) === -1
              ) {
                approvedAssets.push(url);
              }
            },
          );
        });

        liveFrame.setAttribute(
          "srcdoc",
          buildCompareDocument(data.live, "bld-preview-auth", approvedAssets),
        );
        draftFrame.setAttribute(
          "srcdoc",
          buildCompareDocument(data.draft, "bld-preview-auth", approvedAssets),
        );
        if (hint) {
          var hasLive = Boolean(data.live && data.live.has_layout);
          var hasDraft = Boolean(data.draft && data.draft.has_layout);
          if (data.can_publish === false) {
            hint.textContent = "You can review and save private changes. Ask the site owner to publish them.";
          } else if (!manifestBrand && !pageItem && reviewed && reviewed.items.length) {
            hint.textContent = "This page is excluded. Its live design will stay the same.";
          } else if (manifestBrand && !pageItem) {
            hint.textContent = "Compare the live site style with your saved style on this page. The style applies across the website.";
          } else if (!hasDraft) {
            hint.textContent =
              "No saved draft changes yet - the two previews match.";
          } else if (!hasLive) {
            hint.textContent =
              "This page has never been live. Left: the plain theme. Right: your changes.";
          } else {
            hint.textContent =
              "Left is what visitors see today. Right is what they will see after you go live.";
          }
        }
        if (confirmBtn && reviewed && reviewed.items.length) {
          confirmBtn.disabled = data.can_publish === false;
          if (confirmBtn.disabled) confirmBtn.textContent = "Only owners can publish";
        }
      })
      .catch(function (error) {
        if (requestId !== compareLoadGeneration || reviewed !== frozenManifest) return;
        console.error("[builder] compare preview failed:", error);
        retry.hidden = false;
        if (hint) hint.textContent = "The before / after preview could not be loaded.";
      });
  }

  // -- Restore point thumbnails: tiny live previews, loaded one by one -----
  function fetchVersionPreview(page, version) {
    return requestBuilderJson(
      getEndpoints(page).versionPreview + "&version=" + version + "&audience=" + previewAudienceForPage(page),
      {
        method: "GET",
        credentials: "same-origin",
        headers: { "X-CSRF-Token": CSRF },
      },
    );
  }

  function loadHistoryThumbnails(historyBody) {
    var thumbs = Array.prototype.slice.call(
      historyBody.querySelectorAll("[data-thumb-version]"),
    );
    // Only the newest versions get live mini-previews; older rows keep the
    // Preview button (keeps the modal fast on pages with long histories).
    thumbs.slice(12).forEach(function (thumb) {
      thumb.classList.remove("is-loading");
      thumb.classList.add("is-paused");
    });
    thumbs = thumbs.slice(0, 12);
    if (!thumbs.length) return;
    var page = normalizePageSlug(currentPage());
    var index = 0;
    function next() {
      if (index >= thumbs.length) return;
      var thumb = thumbs[index++];
      var version = parseInt(thumb.getAttribute("data-thumb-version"), 10);
      fetchVersionPreview(page, version)
        .then(function (data) {
          if (!data || data.success !== true || !data.html) {
            throw new Error("no preview");
          }
          var frame = document.createElement("iframe");
          frame.setAttribute("tabindex", "-1");
          frame.setAttribute("aria-hidden", "true");
          frame.setAttribute("sandbox", "");
          frame.setAttribute("referrerpolicy", "no-referrer");
          frame.setAttribute("srcdoc", buildThumbPreview(data));
          thumb.classList.remove("is-loading");
          thumb.appendChild(frame);
        })
        .catch(function () {
          thumb.classList.remove("is-loading");
          thumb.classList.add("is-empty");
        })
        .then(next);
    }
    next();
  }

  (function setupGoLiveCompare() {
    var grid = document.getElementById("bldGoLiveCompareGrid");
    var buttons = $$("[data-cmp-device]");
    if (!grid || !buttons.length) return;
    buttons.forEach(function (button) {
      on(button, "click", function () {
        var device = button.getAttribute("data-cmp-device");
        buttons.forEach(function (item) {
          var isActive = item === button;
          item.classList.toggle("is-active", isActive);
          item.setAttribute("aria-pressed", isActive ? "true" : "false");
        });
        grid.classList.toggle("is-phone", device === "phone");
      });
    });
  })();

  // -- Publish -----
  on($("#tbPublish"), "click", function () {
    var publishPage = normalizePageSlug(currentPage());
    var goLiveModal = document.getElementById("bldGoLiveModal");
    var goLiveConfirm = document.getElementById("bldGoLiveConfirm");

    if (goLiveModal && goLiveConfirm) {
      // Step 19: the review is prepared against the SAVED state (flush, save,
      // refresh counts) before the manifest is frozen.
      openGoLiveReview();
      return;
    }

    confirmDialog({
      eye: "Publish - " + THEME_NAME,
      title: "Publish this layout?",
      body:
        "This will replace the live <code>" +
        escapeHtml(publishPage) +
        "</code> page for the <code>" +
        escapeHtml(THEME_NAME) +
        "</code> theme. Visitors will see the updated layout immediately.",
      okText: "Publish now",
      cancelText: "Not yet",
    }).then(function (ok) {
      if (!ok) return;
      // Single-page jobs run through the same verified batch owner so the
      // checklist completes exactly once, after verification.
      toast("Going live. This only takes a moment.", "info", 2600);
      flushInspectorPending();
      var saveThenPublish = activeState().dirty
        ? saveDraft({ silent: true, force: true })
        : Promise.resolve();
      saveThenPublish
        .then(function () {
          return publishEverything();
        })
        .catch(function (publishError) {
          handleBuilderRequestError(publishError);
          toast(
            (publishError && publishError.message) ||
              "Your page could not go live.",
            "error",
            6000,
          );
        });
    });
  });

  // -- Dirty tracking -----
  var _isLoading = true; // suppress dirty marking during initial load - must be true before event bindings
  var _statusFadeTimer = null;
  var _dirtyTimer = null;
  var _dirtyUiFrame = null;
  var _autoSaveResetTask = null;
  var _isRteActive = false;   // true while GrapesJS RTE (inline text editor) is active
  var _isWritingBaseContent = false; // true during programmatic writeBaseNodeContent calls

  // Track RTE state via GrapesJS events
  editor.on("rte:enable", function () {
    _isRteActive = true;
  });
  editor.on("rte:disable", function () {
    _isRteActive = false;
    // Sync base node content override after RTE closes
    var selected = editor.getSelected();
    if (selected) {
      syncBaseNodeContentOverride(selected);
    }
  });

  // One local copy per editor tab. A successful save in one tab must never
  // delete unsaved work in another. Only validated server responses reach the canvas.
  var recoveryAccount = Number(bootstrap.accountId);
  var recoveryPrefix = "royalpanel.builder.recovery.v1:" + recoveryAccount + ":" + THEME_NAME + ":";
  var recoveryTab = Date.now().toString(36) + Math.random().toString(36).slice(2) + ":";
  var recoveryTimer, recoveryWarned = false;
  var recoveryLifetime = 7 * 86400000;

  function clearLocalCopy(key) {
    try { localStorage.removeItem(recoveryPrefix + recoveryTab + key); } catch (_) {}
  }

  function writeLocalCopy(key, payload, checksum, revision) {
    localStorage.setItem(recoveryPrefix + recoveryTab + key, JSON.stringify({
      key: key, payload: payload, checksum: checksum || null, styleRevision: revision, time: Date.now(),
    }));
  }

  function captureLocalEdits() {
    clearTimeout(recoveryTimer);
    recoveryTimer = null;
    if (!recoveryAccount || !builderReady || _isLoading || versionPreview) return;
    try {
      if (brandState.localDirty) {
        writeLocalCopy("@style", previewThemeColorVars, brandState.draftChecksum, brandState.styleRevision);
      }
      if (activeState().dirty) {
        writeLocalCopy(activePage, buildSavePayload(activePage), activeState().savedChecksum);
      }
    } catch (_) {
      if (!recoveryWarned) toast("Local recovery is unavailable. Save your changes privately before leaving.", "warn");
      recoveryWarned = true;
    }
  }

  function scheduleLocalCopy() {
    if (!recoveryTimer) recoveryTimer = setTimeout(captureLocalEdits, 350);
  }
  on(window, "pagehide", captureLocalEdits);
  on(document, "visibilitychange", function () {
    if (document.visibilityState === "hidden") captureLocalEdits();
  });

  function availableCopies() {
    var entries = [];
    if (!recoveryAccount) return entries;
    try {
      Object.keys(localStorage).forEach(function (storageKey) {
        if (!storageKey.startsWith(recoveryPrefix) || storageKey.startsWith(recoveryPrefix + recoveryTab)) return;
        var raw = localStorage.getItem(storageKey);
        var item;
        try { item = JSON.parse(raw); } catch (_) { return; }
        if (!item || !item.payload || !Number.isFinite(item.time)) return;
        if (Date.now() - item.time > recoveryLifetime) {
          localStorage.removeItem(storageKey);
          return;
        }
        if (item.key !== "@style" && (normalizePageSlug(item.key) !== item.key ||
            item.payload["bld-page"] !== item.key || item.payload["bld-theme"] !== THEME_NAME)) return;
        entries.push({ item: item, storageKey: storageKey, raw: raw });
      });
    } catch (_) {}
    return entries.sort(function (a, b) { return b.item.time - a.item.time; });
  }

  function offerLocalRecovery() {
    var panel = document.getElementById("bldRecovery");
    if (panel) panel.remove();
    var record = availableCopies()[0];
    if (!record) return;
    var item = record.item;
    var style = item.key === "@style";
    var label = style ? "Site style" : BUILDER_PAGES[item.key];
    panel = historyElement("aside", "", "bld-recovery");
    panel.id = "bldRecovery";
    panel.setAttribute("aria-label", "Draft recovery");
    panel.append(historyElement("strong", "Unsaved edits · " + label),
      historyElement("small", "On this device · " + new Date(item.time).toLocaleString()));
    var actions = historyElement("div", "", "bld-publish-tools");
    panel.appendChild(actions);
    function action(label, handler) {
      var button = historyElement("button", label, "tb-btn");
      button.type = "button";
      on(button, "click", handler);
      actions.appendChild(button);
      return button;
    }
    function forget() {
      try {
        if (localStorage.getItem(record.storageKey) === record.raw) localStorage.removeItem(record.storageKey);
      } catch (_) {}
      offerLocalRecovery();
    }
    var recover = action("Recover privately", function () {
      if (guidedWorkspaceBusy() || brandState.busy || (style ? brandState.localDirty : stateFor(item.key).dirty)) {
        toast("Save or cancel your current edits before recovering.", "info");
        return;
      }
      if (localStorage.getItem(record.storageKey) !== record.raw) return offerLocalRecovery();
      var page = style ? currentPage() : item.key;
      var current = style ? brandState.styleRevision : stateFor(page).savedChecksum;
      if ((style && (!brandState.loaded || !item.styleRevision || current !== item.styleRevision)) ||
          (!style && page === activePage && current !== item.checksum)) {
        panel.querySelector("small").textContent = "The saved draft changed. Download this copy to keep both.";
        recover.disabled = true;
        return;
      }
      panel.inert = true;
      setBuilderBusy(true);
      var shell = document.getElementById("builderShell");
      shell.inert = true;
      var request = style ? requestBuilderJson(getEndpoints(page).themeSettingsSave, {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
        body: JSON.stringify({ color_vars: item.payload, expected_checksum: item.checksum,
          expected_style_revision: item.styleRevision }),
      }) : storePayloadToServer(page, item.payload, item.checksum);
      request.then(function () {
        forget();
        invalidateReviewManifest();
        if (style) return loadThemeColorSettings();
        if (page === activePage) return loadPageContent(page, true);
      }).then(function () {
        loadPageStatusDots(true).catch(function () {});
        notifyGuidedWorkspace();
        updateStudioHome();
        toast(label + " recovered as a private draft.", "success");
      }).catch(function (error) {
        panel.querySelector("small").textContent = error.message || "Could not recover. Download the copy or try again.";
        toast(error.message || "Could not refresh your draft.", "error");
      }).finally(function () {
        shell.inert = false;
        panel.inert = false;
        setBuilderBusy(false);
      });
    });
    recover.classList.add("tb-btn--primary");
    action("Download", function () {
      var link = document.createElement("a");
      link.href = URL.createObjectURL(new Blob([JSON.stringify(item.payload)], { type: "application/json" }));
      link.download = "recovered-" + (style ? "style" : item.key) + ".json";
      link.click();
      setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
    });
    action("Discard", function () {
      confirmDialog({ title: "Discard the local copy?", body: "Your saved draft and live website will stay unchanged.",
        okText: "Discard", cancelText: "Keep copy", danger: true }).then(function (ok) { if (ok) forget(); });
    });
    action("Later", function () { panel.remove(); });
    document.body.appendChild(panel);
  }

  function markDirty() {
    if (_isLoading) return;
    // While a restore point is being previewed the canvas is read-only;
    // nothing may be marked dirty or auto-saved.
    if (versionPreview) return;
    // Any edit invalidates a frozen Go-live review manifest immediately.
    invalidateReviewManifest();
    var st = activeState();
    st.revision += 1;
    st.dirty = true;
    scheduleLocalCopy();
    if (_dirtyUiFrame === null) {
      _dirtyUiFrame = requestAnimationFrame(function () {
        _dirtyUiFrame = null;
        updatePageStateBadge(activePage);
        clearTimeout(_dirtyTimer);
        _dirtyTimer = setTimeout(function () {
          // Keep a failed save visible until the owner retries; edits stay on screen.
          if (activeState().dirty && !isSaving && statusEl.dataset.state !== "error") setStatus("dirty");
        }, 300);
      });
    }
  }

  var BUILDER_CHANGE_EVENTS =
    "component:add component:remove component:update component:drag-end " +
    // GrapesJS 0.21 emits element style edits as component:styleUpdate (the
    // old "style:update" name never fires here); without it, style-only edits
    // never mark the page dirty and autosave skips them.
    "component:styleUpdate styleable:change trait:value";

  // Backbone batches the pending change keys on the model while the event is
  // dispatched. View-only keys - layer rows auto-expanding to reveal the
  // selection, and the internal base-content mirror - must not count as
  // user edits, otherwise the first click on a deep element marks the whole
  // page "Unsaved changes" (and autosaves an unchanged page).
  var VIEW_ONLY_CHANGE_KEYS = {
    open: true,
    bldBaseContentOverride: true,
  };

  function isViewOnlyComponentChange(component) {
    if (!component || !component.changed) return false;
    var keys = Object.keys(component.changed);
    if (!keys.length) return false;
    return keys.every(function (key) {
      return VIEW_ONLY_CHANGE_KEYS[key] === true;
    });
  }

  editor.on(BUILDER_CHANGE_EVENTS, function (component) {
    if (_isLoading || isHydratingPreview || isPublishing) return;
    // Programmatic snapshot restores (failed page switch / failed audience
    // reload / failed revert) rebuild the whole tree. Those component:add
    // events are not user intent and must never mark a clean page dirty or
    // spawn a phantom autosave draft.
    if (programmaticRestoreDepth > 0) return;
    if (isViewOnlyComponentChange(component)) return;
    // During RTE editing, only mark dirty once (not on every keystroke) to reduce lag
    if (_isRteActive && activeState().dirty) return;
    markDirty();
    if (_autoSaveResetTask === null) {
      _autoSaveResetTask = setTimeout(function () {
        _autoSaveResetTask = null;
        if (activeState().dirty) resetAutoSave();
      }, 0);
    }
  });
  editor.on("undo redo", refreshUndoRedo);
  editor.on("change:changesCount", refreshUndoRedo);

  // Sync base node content override whenever a component's content changes (e.g. RTE edits)
  editor.on("component:update", function (component) {
    if (_isLoading || !component || _isRteActive) return;
    // Layer auto-expanding and the override mirror itself are not text edits;
    // mirroring them here would stamp ancestor textContent into the override.
    if (isViewOnlyComponentChange(component)) return;
    var attrs = component.getAttributes ? component.getAttributes() : {};
    if (attrs["data-bld-origin"] !== "base" || !attrs["data-bld-node"]) return;
    // Only sync if this is a registered base node with content capability
    var el = component.getEl ? component.getEl() : null;
    if (el) {
      component.set("bldBaseContentOverride", el.textContent || "", { silent: true });
    }
  });

  editor.on("component:remove", function (component) {
    if (_isLoading) return;
    // Programmatic snapshot restores deliberately rebuild the whole tree;
    // they are not the user deleting a built-in theme part.
    if (programmaticRestoreDepth > 0) return;
    // Suppress lock handler during RTE inline editing or programmatic content writes
    if (_isRteActive || _isWritingBaseContent) return;

    var attrs =
      component && component.getAttributes ? component.getAttributes() : {};
    if (attrs["data-bld-origin"] === "base") {
      // Only trigger for registered base nodes (data-bld-node), not their internal children
      if (!attrs["data-bld-node"]) return;
      toast(
        "This part is built into your theme. You can hide it on some devices or edit its text instead of removing it.",
        "warn",
        4500,
      );
      loadPageContent(currentPage(), true).catch(function () {
        // loadPageContent already surfaced the failure; swallow the rejection
        // so it never becomes an unhandled promise error.
      });
    }
  });

  // Auto-fade status back to idle after 3s (for saved/published)
  function fadeStatus() {
    clearTimeout(_statusFadeTimer);
    _statusFadeTimer = setTimeout(function () {
      var cur = statusEl.dataset.state;
      if (cur === "saved" || cur === "published") setStatus("idle");
    }, 3000);
  }

  // -- Auto-save: visible countdown, resets on every edit -----
  var _autoSaveTimer = null;
  var AUTO_SAVE_DELAY_MS = 20000;

  function updateLastSaveTime() {
    var el = document.querySelector("#tbStatus .last-save");
    if (!el) return;
    var state = activeState();
    if (state.dirty && state.autoSaveDueAt) {
      // Simple mode stays quiet (no countdown); Pro shows the timer.
      if (document.body.classList.contains("bld-mode-simple")) {
        el.textContent = "Saving automatically soon";
        return;
      }
      var remaining = Math.max(
        0,
        Math.ceil((state.autoSaveDueAt - Date.now()) / 1000),
      );
      el.textContent = remaining
        ? "Autosave in " + remaining + "s"
        : "Autosaving soon";
      return;
    }
    if (!state.lastSavedAt) {
      el.textContent = "Autosave on";
      return;
    }
    var seconds = Math.floor((Date.now() - state.lastSavedAt) / 1000);
    if (seconds < 60) {
      el.textContent = "Saved " + seconds + "s ago";
    } else {
      el.textContent = "Saved " + Math.floor(seconds / 60) + "m ago";
    }
  }
  window.setInterval(updateLastSaveTime, 1000);

  function resetAutoSave() {
    clearTimeout(_autoSaveTimer);
    activeState().autoSaveDueAt = Date.now() + AUTO_SAVE_DELAY_MS;
    updateLastSaveTime();
    _autoSaveTimer = setTimeout(function () {
      if (_canvasGestureActive) { resetAutoSave(); return; }
      if (activeState().dirty && !isSaving && !isPublishing) {
        saveDraft({ silent: true })
          .then(updateLastSaveTime)
          .catch(function () {
            activeState().autoSaveDueAt = null;
            updateLastSaveTime();
            // Auto-save rejected gracefully (e.g. page still loading)
          });
      }
    }, AUTO_SAVE_DELAY_MS);
  }

  // Restart the auto-save countdown on every meaningful edit
  // Autosave is now driven by BUILDER_CHANGE_EVENTS above

  // -- Revert to published -----
  on($("#tbRevert"), "click", function () {
    confirmDialog({
      eye: "Revert - " + THEME_NAME,
      title: "Revert to published version?",
      body:
        "This will discard your current draft and restore the last <em>published</em> version of <code>" +
        escapeHtml(THEME_NAME) +
        " - " +
        escapeHtml(currentPage()) +
        "</code>. This action cannot be undone.",
      okText: "Revert now",
      cancelText: "Keep editing",
      danger: true,
    }).then(function (ok) {
      if (!ok) return;
      setBuilderBusy(true);
      var page = normalizePageSlug(currentPage());
      var revertSnapshot = {
        components: snapshotComponentsDeep(editor.getComponents()),
        styles: snapshotStylesDeep(editor.getStyle()),
      };
      return requestBuilderJson(getEndpoints(page).revert, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        body: JSON.stringify({ theme: THEME_NAME, page: page }),
      })
        .then(function (res) {
          var row = res && res.data ? res.data : {};
          clearLocalCopy(page);
          var successMessage = row.layout
            ? "Reverted to published version."
            : "No published version found.";
          // Step 18: the reload is awaited in BOTH branches; busy state
          // stays locked until the canvas actually shows the reverted page.
          return loadPageContent(page, true).then(function (result) {
            if (result && result.stale) return;
            if (!row.layout) {
              toast(successMessage, "warn", 4000);
              return;
            }
            // Round 3 / F1: going back to the live version is destructive for
            // the draft, so offer one visible Undo that puts the captured
            // draft back (canvas + server save).
            toast(successMessage, "success", 8000, {
              label: "Undo",
              run: function () {
                if (currentPage() !== page || guidedWorkspaceBusy() || activeState().dirty || activeState().savedChecksum) {
                  toast("The page changed. Undo is no longer available.", "info");
                  return;
                }
                var undo = editor.UndoManager;
                var wasTracking =
                  typeof undo.isTracking === "function"
                    ? undo.isTracking()
                    : true;
                if (wasTracking) undo.stop();
                programmaticRestoreDepth += 1;
                try {
                  safeSetComponents(
                    snapshotComponentsDeep(revertSnapshot.components),
                  );
                  safeSetStyle(snapshotStylesDeep(revertSnapshot.styles));
                } finally {
                  programmaticRestoreDepth -= 1;
                  if (wasTracking) undo.start();
                }
                injectCanvasStyles();
                updateEmptyState();
                markDirty();
                saveDraft({ silent: false, force: true })
                  .then(function () {
                    toast("Undone: your draft is back.", "success", 2800);
                  })
                  .catch(function () {
                    // The persistent banner explains the save failure.
                  });
              },
            });
          });
        })
        .catch(function (error) {
          // A failed reload must not leave a clean-looking fresh canvas:
          // restore the prior in-memory snapshot and say so.
          console.error("[builder] revert reload failed:", error);
          var undo = editor.UndoManager;
          var wasTracking =
            typeof undo.isTracking === "function" ? undo.isTracking() : true;
          if (wasTracking) undo.stop();
          programmaticRestoreDepth += 1;
          try {
            safeSetComponents(revertSnapshot.components);
            safeSetStyle(revertSnapshot.styles);
          } finally {
            programmaticRestoreDepth -= 1;
            if (wasTracking) undo.start();
          }
          injectCanvasStyles();
          restoreCanvasReadiness();
          toast(
            "Reverted on server; preview reload failed. Retry.",
            "error",
            6000,
            {
              label: "Retry",
              run: function () {
                loadPageContent(page, true).catch(function () {
                  toast("Preview reload failed again.", "error", 5000);
                });
              },
            },
          );
        })
        .finally(function () {
          setBuilderBusy(false);
          toggleAudienceSelect();
        });
    });
  });

  // -- Version history -----
  var historyModal = document.getElementById("bldHistoryModal");
  var historyBody = document.getElementById("bldHistoryBody");
  var historyClose = document.getElementById("bldHistoryClose");

  function historyElement(tag, text, className) {
    var el = document.createElement(tag);
    if (text) el.textContent = text;
    if (className) el.className = className;
    return el;
  }

  function renderStyleSample(title, vars, images) {
    var card = historyElement("section", "", "bld-style-sample");
    card.appendChild(historyElement("strong", title));
    var palette = historyElement("div", "", "bld-version-palette");
    Object.keys(DEFAULT_THEME_COLORS).forEach(function (key) {
      var swatch = historyElement("span");
      var color = vars[key] || DEFAULT_THEME_COLORS[key];
      swatch.style.backgroundColor = color;
      swatch.title = key.slice(6) + " " + color;
      swatch.setAttribute("aria-label", swatch.title);
      palette.appendChild(swatch);
    });
    card.append(palette, historyElement("small", "Font " + (vars.font_pairing || "default") +
      " · Buttons " + (vars.button_style || "default")));
    if (!images) {
      card.appendChild(historyElement("small", "No image history. Your current images will stay in place."));
    } else {
      ["logo", "favicon"].forEach(function (key) {
        var line = historyElement("div", key === "logo" ? "Logo " : "Favicon ");
        if (images[key]) {
          var image = historyElement("img");
          image.alt = key;
          image.referrerPolicy = "no-referrer";
          image.src = /^https?:/i.test(images[key]) ? images[key] : SITE_URL.replace(/\/+$/, "") + "/" + images[key].replace(/^\/+/, "");
          line.appendChild(image);
        } else line.append("· None");
        card.appendChild(line);
      });
    }
    return card;
  }

  function renderStyleHistory(styles) {
    if (!styles || !styles.length) return;
    var panel = historyElement("details", "", "bld-style-history");
    panel.appendChild(historyElement("summary", "Site style history (" + styles.length + ")"));
    var select = historyElement("select", "", "tb-page-select");
    select.setAttribute("aria-label", "Saved site style");
    styles.forEach(function (style, index) {
      select.add(new Option("Version " + style.version + " · " + style.published_at, String(index)));
    });
    var compare = historyElement("div", "", "bld-version-grid");
    function showStyle() {
      var selected = styles[select.selectedIndex];
      compare.replaceChildren(renderStyleSample("Current saved style", committedThemeColorVars, brandState.images),
        renderStyleSample("Version " + selected.version, selected.color_vars, selected.branding));
    }
    on(select, "change", showStyle);
    showStyle();
    var restore = historyElement("button", "Restore style to draft", "tb-btn");
    restore.type = "button";
    restore.id = "bldRestoreStyle";
    on(restore, "click", function () {
      if (brandState.busy || brandState.localDirty || !brandState.loaded) {
        toast("Finish saving or cancel your site style edits first.", "info");
        return;
      }
      var selected = styles[select.selectedIndex];
      var request = { restore_style_version: selected.version,
        expected_checksum: brandState.draftChecksum, expected_style_revision: brandState.styleRevision };
      confirmDialog({
        eye: "Site style", title: "Restore style version " + selected.version + "?",
        body: "Replace the saved private site style " + (selected.branding ? "including logo and favicon" : "while keeping your current images") +
          ". Visitors will see the change only after you publish.",
        okText: "Restore privately", cancelText: "Cancel", danger: true,
      }).then(function (ok) {
        if (!ok || brandState.busy) return;
        brandState.busy = true;
        restore.disabled = true;
        return requestBuilderJson(getEndpoints(currentPage()).themeSettingsSave, {
          method: "POST", credentials: "same-origin",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
          body: JSON.stringify(request),
        }).then(loadThemeColorSettings).then(function () {
          closeBuilderModal(historyModal);
          invalidateReviewManifest();
          toast("Site style restored privately.", "success");
        }).catch(function (error) {
          toast(error.message || "Could not restore the site style.", "error");
        }).finally(function () {
          restore.disabled = false;
          brandState.busy = false;
          updateStudioHome();
          notifyGuidedWorkspace();
        });
      });
    });
    panel.append(select, compare, restore);
    historyBody.prepend(panel);
  }

  function compareLayoutVersion(page, version, button) {
    var existing = historyBody.querySelector(".bld-version-layout");
    if (existing) existing.remove();
    var grid = historyElement("li", "Loading comparison…", "bld-version-grid bld-version-layout");
    button.closest("li").after(grid);
    grid.scrollIntoView({ block: "nearest" });
    // Use the same live branding in both panes to isolate layout changes.
    Promise.all([fetchCompareData(page, { items: [{ slug: page }] }), fetchVersionPreview(page, version)])
      .then(function (results) {
        if (!grid.isConnected) return;
        grid.replaceChildren();
        [results[0].draft, results[1]].forEach(function (pane, index) {
          var title = index ? "Version " + version : "Current saved layout";
          var col = historyElement("section");
          var frame = historyElement("iframe");
          frame.title = title;
          frame.setAttribute("sandbox", "");
          frame.referrerPolicy = "no-referrer";
          frame.srcdoc = buildCompareDocument(pane, "");
          col.append(historyElement("strong", title), frame);
          grid.appendChild(col);
        });
        grid.appendChild(historyElement("small", "Both layouts use the current live site style."));
        grid.scrollIntoView({ block: "nearest" });
      }).catch(function () { grid.textContent = "Could not compare these versions. Try again."; });
  }

  function openHistoryModal() {
    if (!historyModal || !historyBody) return;
    historyBody.innerHTML =
      '<div class="bld-history-state"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Loading restore points&hellip;</span></div>';
    openBuilderModal(historyModal, historyClose);

    // Phase 6.3: recent publishes, restores and discards for this site, above the list.
    var activityBox = document.getElementById("bldHistoryActivity");
    if (activityBox) {
      requestBuilderJson(getEndpoints(normalizePageSlug(currentPage())).activity, {
        method: "GET",
        credentials: "same-origin",
      }).then(function (res) {
        var items = (res && res.items) || [];
        activityBox.textContent = "";
        if (!items.length) {
          activityBox.hidden = true;
          return;
        }
        var heading = document.createElement("strong");
        heading.textContent = "Recent activity";
        activityBox.appendChild(heading);
        var list = document.createElement("ul");
        items.slice(0, 8).forEach(function (item) {
          var row = document.createElement("li");
          var verb = { publish: "published", "publish-colours": "published colours and logo", revert: "discarded the draft of", restore: "restored a version of" }[item.action] || item.action;
          row.textContent = item.who + " " + verb + " " + (BUILDER_PAGES[item.page_slug] || item.page_slug || "the site") + " · " + item.created_at + (item.detail ? " (" + item.detail + ")" : "");
          list.appendChild(row);
        });
        activityBox.appendChild(list);
        activityBox.hidden = false;
      }).catch(function () {
        activityBox.hidden = true;
      });
    }

    var page = normalizePageSlug(currentPage());
    requestBuilderJson(getEndpoints(page).history, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (res) {
        if (!res || !res.success || !Array.isArray(res.items)) {
          historyBody.innerHTML =
            '<div class="bld-history-state"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><strong>History could not be loaded</strong><span>Check your connection and try opening this window again.</span></div>';
          return;
        }
        if (res.items.length === 0) {
          historyBody.innerHTML =
            '<div class="bld-history-state"><i class="fa-regular fa-clock" aria-hidden="true"></i><strong>No restore points yet</strong><span>Every time you publish, a restore point appears here so you can safely come back to it later.</span></div>';
          renderStyleHistory(res.styles);
          return;
        }

        var html = '<ul style="list-style:none;padding:0;margin:0;">';
        res.items.forEach(function (item) {
          var ver = escapeHtml(String(item.version));
          var ts = escapeHtml(item.published_at || "Unknown");
          var chk = escapeHtml((item.checksum || "").substring(0, 12));
          var by = escapeHtml(
            String(item.published_by_name || item.published_by || "?"),
          );
          html += '<li class="bld-history-row">';
          html += '<div class="bld-history-thumb is-loading" data-thumb-version="' + ver + '" aria-hidden="true"></div>';
          html +=
            '<div class="bld-history-meta"><strong>Version ' +
            ver +
            '</strong><br><small class="bld-history-meta__sub">' +
            ts +
            " &middot; " +
            chk +
            " &middot; by " +
            by +
            "</small></div>";
          html +=
            '<div class="bld-history-actions">' +
            '<button type="button" class="tb-btn" data-compare-version="' + ver + '">Compare</button>' +
            '<button type="button" class="tb-btn" data-preview-version="' +
            ver +
            '">Preview</button>' +
            '<button type="button" class="tb-btn" data-version="' +
            ver +
            '">Restore to draft</button></div>';
          html += "</li>";
        });
        html += "</ul>";
        historyBody.innerHTML = html;
        renderStyleHistory(res.styles);
        historyBody.querySelectorAll("[data-compare-version]").forEach(function (button) {
          on(button, "click", function () { compareLayoutVersion(page, Number(button.dataset.compareVersion), button); });
        });
        loadHistoryThumbnails(historyBody);

        // Preview opens the version on the canvas without touching the draft.
        historyBody
          .querySelectorAll("[data-preview-version]")
          .forEach(function (btn) {
            on(btn, "click", function () {
              var previewVersion = parseInt(
                btn.getAttribute("data-preview-version"),
                10,
              );
              closeBuilderModal(historyModal);
              previewRestorePoint(previewVersion);
            });
          });

        // Bind restore buttons
        historyBody.querySelectorAll("[data-version]").forEach(function (btn) {
          on(btn, "click", function () {
            var selectedVersion = parseInt(
              btn.getAttribute("data-version"),
              10,
            );
            confirmDialog({
              eye: "Restore version",
              title: "Restore version " + selectedVersion + "?",
              body:
                "This will replace your current draft with version <strong>" +
                selectedVersion +
                "</strong> of <code>" +
                escapeHtml(THEME_NAME) +
                " &middot; " +
                escapeHtml(currentPage()) +
                "</code>. The published version is not affected until you press Publish.",
              okText: "Restore",
              cancelText: "Cancel",
            }).then(function (ok) {
              if (!ok) return;
              closeBuilderModal(historyModal);
              restoreVersionToDraft(selectedVersion).catch(function (error) {
                toast(error.message || "Could not restore this version.", "error");
              });
            });
          });
        });
      })
      .catch(function (err) {
        historyBody.innerHTML =
          '<p style="color:var(--bld-fg-mute);font-size:13px;text-align:center;padding:40px 0;">Failed to load history.</p>';
        console.error("[builder] History load error:", err);
      });
  }

  on(document.getElementById("tbHistory"), "click", openHistoryModal);

  if (historyClose) {
    on(historyClose, "click", function () {
      closeBuilderModal(historyModal);
    });
  }
  on(historyModal, "click", function (event) {
    if (event.target === historyModal) closeBuilderModal(historyModal);
  });

  // -- Contextual element actions -----
  function selectedCustomBlock() {
    var component = editor.getSelected();
    var customRoot = null;
    while (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      if (attrs["data-bld-origin"] === "custom") customRoot = component;
      var parent = component.parent && component.parent();
      var parentAttrs =
        parent && parent.getAttributes ? parent.getAttributes() : {};
      if (
        parentAttrs["data-bld-type"] === "section" &&
        parentAttrs["data-bld-key"]
      ) {
        return customRoot;
      }
      component = parent;
    }
    return null;
  }

  function ensureUniqueClone(component) {
    var ensureStable =
      editor.getConfig("pluginsOpts") &&
      editor.getConfig("pluginsOpts").smmBlocksPlugin &&
      editor.getConfig("pluginsOpts").smmBlocksPlugin.ensureStableInstance;
    if (typeof ensureStable !== "function" || !component) return;

    function refreshInstance(node) {
      var attrs = node.getAttributes ? node.getAttributes() : {};
      if (attrs["data-bld-origin"] === "custom") {
        var style = Object.assign({}, node.getStyle ? node.getStyle() : {});
        ensureStable(node, true);
        if (Object.keys(style).length && typeof node.setStyle === "function") {
          node.setStyle(style);
        }
      }
      if (node.components && typeof node.components === "function") {
        node.components().each(refreshInstance);
      }
    }

    refreshInstance(component);
  }

  function duplicateSelectedComponent() {
    var target = selectedCustomBlock();
    if (!target) {
      toast("Select a custom element to duplicate it.", "info", 2800);
      return;
    }
    var parent = target.parent && target.parent();
    if (!parent) return;
    var clone = target.clone();
    ensureUniqueClone(clone);
    parent.components().add(clone, {
      at: parent.components().indexOf(target) + 1,
    });
    editor.select(clone);
    // Reveal the copy: a large section can be duplicated while the canvas is
    // scrolled elsewhere, which would leave the floating actions off-screen.
    function revealClone() {
      var cloneEl = clone.getEl && clone.getEl();
      if (cloneEl && typeof cloneEl.scrollIntoView === "function") {
        cloneEl.scrollIntoView({ block: "center", inline: "nearest" });
      }
    }
    revealClone();
    requestAnimationFrame(revealClone);
    markDirty();
    toast("Copy made.", "success", 2000);
  }

  function deleteSelectedComponent() {
    var selected = editor.getSelected();
    if (!selected) return;
    var selectedAttrs = selected.getAttributes ? selected.getAttributes() : {};
    if (selectedAttrs["data-bld-origin"] === "base") {
      toast(
        "This part is built into your theme. You can hide it on some devices or edit its text instead of removing it.",
        "warn",
        3500,
      );
      return;
    }
    var target = selectedCustomBlock();
    if (!target) return;
    var removedLabel = componentDisplayLabel(target).slice(0, 40);
    function removeTarget() {
      if (EditorInteractions.isAttachedTo(editor.getSelected(), target)) {
        editor.select(null);
      }
      target.remove();
      toast("Element deleted." + (removedLabel ? " (" + removedLabel + ")" : ""), "info", 8000, {
        label: "Undo",
        run: function () {
          editor.UndoManager.undo();
          refreshUndoRedo();
          toast(
            "Undone: deleted " + (removedLabel || "element") + ".",
            "success",
            2800,
          );
        },
      });
    }
    // Count every descendant, not just direct children: a designed section
    // often wraps its content in a single layout div, and deleting it must
    // still ask for confirmation before removing the whole tree. Non-section
    // elements keep the historical direct-child rule so the quick delete path
    // for small elements stays unchanged.
    var descendantCount = 0;
    (function countDescendants(collection) {
      if (!collection) return;
      var models = collection.models || [];
      models.forEach(function (child) {
        descendantCount += 1;
        if (child.components) countDescendants(child.components());
      });
    })(target.components ? target.components() : null);

    var directChildCount = target.components ? target.components().length : 0;
    var targetAttrs = target.getAttributes ? target.getAttributes() : {};
    var isSectionTarget = targetAttrs["data-bld-type"] === "section";
    var shouldConfirm =
      directChildCount > 1 || (isSectionTarget && descendantCount > 1);
    var confirmCount = Math.max(directChildCount, descendantCount);

    if (shouldConfirm) {
      confirmDialog({
        eye: "Delete element",
        title: "Delete this element and all its contents?",
        body:
          "This element contains " +
          confirmCount +
          " items that will also be deleted. You can undo this action afterward.",
        okText: "Delete element",
        cancelText: "Keep it",
        danger: true,
      }).then(function (ok) {
        if (ok) removeTarget();
      });
      return;
    }
    removeTarget();
  }

  function moveSelectedComponent(direction) {
    var target = selectedCustomBlock();
    if (!target) return;
    var parent = target.parent && target.parent();
    if (!parent) return;
    var collection = parent.components();
    var currentIndex = collection.indexOf(target);
    var nextIndex = currentIndex + direction;
    if (nextIndex < 0 || nextIndex >= collection.length) return;
    if (typeof target.move === "function") {
      // GrapesJS expects the insertion boundary BEFORE removing the source.
      // Moving down therefore crosses the next sibling (current + 2).
      target.move(parent, { at: direction > 0 ? nextIndex + 1 : nextIndex });
    } else {
      collection.remove(target, { temporary: true });
      collection.add(target, { at: nextIndex });
    }
    if (collection.indexOf(target) !== nextIndex) {
      toast("The element could not be moved. Try choosing another position.", "warn", 2800);
      return;
    }
    syncInsertedElement(parent, target, collection.at(nextIndex + 1) || null);
    editor.select(target);
    markDirty();
    refreshSelectionActions();
    toast(direction < 0 ? "Moved up." : "Moved down.", "success", 1800);
  }

  function refreshSelectionActions() {
    var bar = document.getElementById("selectionActions");
    var target = selectedCustomBlock();
    if (!bar) return;
    bar.hidden = !target;
    if (!target) return;
    var parent = target.parent && target.parent();
    var collection = parent && parent.components ? parent.components() : null;
    var index = collection ? collection.indexOf(target) : -1;
    var up = document.getElementById("selectionMoveUp");
    var down = document.getElementById("selectionMoveDown");
    if (up) up.disabled = index <= 0;
    if (down) down.disabled = !collection || index >= collection.length - 1;
  }

  on(document.getElementById("selectionMoveUp"), "click", function () {
    moveSelectedComponent(-1);
  });
  on(document.getElementById("selectionMoveDown"), "click", function () {
    moveSelectedComponent(1);
  });
  on(document.getElementById("selectionDuplicate"), "click", duplicateSelectedComponent);
  on(document.getElementById("selectionDelete"), "click", deleteSelectedComponent);

  // Round 3 / F5: beginners swap a section instead of deleting and re-adding
  // it. The picker lists the same ready-made sections the Add panel offers
  // for this page, and one Undo puts the original back.
  function populateReplaceGrid() {
    var grid = document.getElementById("bldReplaceGrid");
    if (!grid) return;
    var pageSlug = normalizePageSlug(activePage);
    var policy = BUILDER_BLOCK_POLICIES[pageSlug] || {
      visible_ids: [],
      advanced_ids: [],
    };
    var html = "";
    editor.BlockManager.getAll().each(function (block) {
      if (block.get("readyMade") !== true) return;
      if (block.get("hidden")) return;
      var blockId = String(block.get("id") || "");
      var allowed =
        policy.visible_ids.indexOf(blockId) !== -1 ||
        policy.advanced_ids.indexOf(blockId) !== -1;
      if (!allowed) return;
      var label = String(block.get("label") || blockId)
        .replace(/<[^>]*>/g, " ")
        .replace(/\s+/g, " ")
        .trim();
      html +=
        '<button type="button" class="bld-replace-item" data-replace-block="' +
        escapeHtml(blockId) +
        '"><i class="fa-regular fa-clone" aria-hidden="true"></i><span>' +
        escapeHtml(label) +
        "</span><small>Click to swap it in</small></button>";
    });
    grid.innerHTML =
      html ||
      '<div class="bld-history-state"><i class="fa-regular fa-clone" aria-hidden="true"></i><strong>No compatible sections</strong><span>This page has no ready-made sections you can swap in yet. Try the Add panel to see what fits.</span></div>';
  }

  function openReplaceModal() {
    if (!selectedCustomBlock()) {
      toast("Select one of your sections on the page first.", "info", 3200);
      return;
    }
    populateReplaceGrid();
    var modalEl = document.getElementById("bldReplaceModal");
    var cancel = document.getElementById("bldReplaceCancel");
    if (modalEl) openBuilderModal(modalEl, cancel);
  }

  function replaceSectionFromLibraryPicker(blockId) {
    var target = selectedCustomBlock();
    var block = blockId ? editor.BlockManager.get(blockId) : null;
    if (!target || !block) {
      toast("That section could not be replaced. Try again.", "error", 4200);
      return;
    }
    var parent = target.parent && target.parent();
    if (!parent) return;
    var index = parent.components().indexOf(target);
    var blockLabel = String(block.get("label") || "the new section")
      .replace(/<[^>]*>/g, " ")
      .replace(/\s+/g, " ")
      .trim();

    target.remove();
    var added = parent.components().add(
      JSON.parse(JSON.stringify(block.get("content"))),
      { at: index },
    );
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;
    if (!component) {
      toast("The section could not be replaced. Try again.", "error", 4200);
      return;
    }
    editor.trigger("block:drag:stop", component, block);
    if (!component.parent || !component.parent()) return;
    editor.select(component);
    flashAddedComponent(component);
    markDirty();
    closeBuilderModal(document.getElementById("bldReplaceModal"));
    toast(
      "Section replaced with " + blockLabel + ".",
      "success",
      8000,
      {
        label: "Undo",
        run: function () {
          editor.UndoManager.undo();
          refreshUndoRedo();
          toast("Undone: your original section is back.", "success", 2800);
        },
      },
    );
  }

  on($("#selectionReplace"), "click", openReplaceModal);
  on($("#bldReplaceCancel"), "click", function () {
    closeBuilderModal(document.getElementById("bldReplaceModal"));
  });
  on($("#bldReplaceGrid"), "click", function (event) {
    var button =
      event.target && event.target.closest
        ? event.target.closest("[data-replace-block]")
        : null;
    if (!button) return;
    replaceSectionFromLibraryPicker(
      button.getAttribute("data-replace-block"),
    );
  });

  // -- Selection feedback -----
  editor.on("component:selected", function (component) {
    var editableOwner = EditorInteractions.editableBaseOwner(component);
    if (editableOwner && editableOwner !== component) {
      editor.select(editableOwner);
      return;
    }
    var crumb = document.getElementById("crumbSelected");

    if (crumb) {
      crumb.innerHTML = "";
      var cursor = component;
      var chain = [];
      while (cursor) {
        var cursorAttrs = cursor.getAttributes ? cursor.getAttributes() : {};
        if (cursorAttrs["data-bld-node"]) {
          chain.unshift({
            component: cursor,
            label:
              cursorAttrs["data-bld-node-label"] ||
              cursorAttrs["data-bld-node"],
          });
        } else if (cursorAttrs["data-bld-type"] !== "section") {
          var tagName = (cursor.get("tagName") || "div").toLowerCase();
          var cursorClasses = cursor.getClasses ? cursor.getClasses() : [];
          var shortClass =
            cursorClasses.length > 0 ? "." + cursorClasses[0] : "";
          chain.unshift({
            component: cursor,
            label: tagName + shortClass,
          });
        }
        cursor = cursor.parent && cursor.parent();
      }

      chain.forEach(function (item, index) {
        if (index > 0) crumb.appendChild(document.createTextNode(" / "));
        var button = document.createElement("button");
        button.type = "button";
        button.className = "crumb-button";
        button.textContent = item.label;
        button.addEventListener("click", function () {
          editor.select(item.component);
        });
        crumb.appendChild(button);
      });
    }

    completeGuideStep("edit");
    // One-time contextual tip: point beginners at the floating toolbar.
    try {
      if (
        window.localStorage.getItem("royalpanel.builder.tip-select.v1") !==
        "1"
      ) {
        window.localStorage.setItem("royalpanel.builder.tip-select.v1", "1");
        if (!document.body.classList.contains("bld-easy")) toast(
          "Edit this item in the right panel. Use the toolbar above the element to move, duplicate, hide or delete it.",
          "info",
          4200,
        );
      }
    } catch (error) {
      // Storage is optional; the tip simply shows again next time.
    }
    refreshSelectionActions();
    if (typeof updateCanvasSelectionUI === "function") {
      updateCanvasSelectionUI(component);
    }

    if (!_isLoading && !_canvasGestureActive && document.body.classList.contains("right-panel-collapsed")) {
      document.body.classList.remove("right-panel-collapsed");
      var inspectorToggle = document.getElementById("tbToggleInspector");
      if (inspectorToggle) {
        inspectorToggle.classList.add("is-active");
        inspectorToggle.setAttribute("aria-pressed", "true");
      }
      scheduleCanvasGeometryRefresh();
    }
  });
  editor.on("component:deselected", function () {
    $("#crumbSelected").textContent = "Nothing selected";
    refreshSelectionActions();
    if (typeof updateCanvasSelectionUI === "function") {
      updateCanvasSelectionUI(null);
    }
  });

  editor.on("smm:focus-edit-panel", function () {
    document.body.classList.remove("right-panel-collapsed");

    var toggle = document.getElementById("tbToggleInspector");
    if (toggle) {
      toggle.classList.add("is-active");
      toggle.setAttribute("aria-pressed", "true");
    }

    var editTab = document.querySelector(
      '.panel-tab[data-tab="design"]',
    );
    if (editTab) editTab.click();

    scheduleCanvasGeometryRefresh();
  });

  // -- Empty canvas state -----
  // The guidance element is pure canvas chrome appended to the canvas DOM,
  // never a component: refreshing it must not touch component count,
  // revision, dirty flag or the undo stack (Step 13).
  function emptyChromeHost(doc) {
    if (!doc || !doc.body) return null;
    var wrapperEl = doc.querySelector('[data-gjs-type="wrapper"]');
    return wrapperEl || doc.body;
  }

  function realCustomRootsCount(wrapper) {
    var pageSlug = currentPage();
    var registry = BUILDER_SECTIONS[pageSlug] || {};
    var count = 0;
    Object.keys(registry).forEach(function (sectionKey) {
      var sectionComponents = wrapper.find(
        '[data-bld-key="' + sectionKey + '"]',
      );
      var section = sectionComponents && sectionComponents[0];
      if (!section || !section.components) return;
      section.components().each(function (child) {
        var attrs = child.getAttributes ? child.getAttributes() : {};
        if (attrs["data-bld-type"] === "section" && attrs["data-bld-key"]) return;
        if (attrs["data-bld-origin"] === "base") return;
        count += 1;
      });
    });
    return count;
  }

  function compatibleEmptyAddButtons() {
    if (!SectionLibrary || !Array.isArray(SectionLibrary.entries)) return [];
    var pageSlug = currentPage();
    var policy = BUILDER_BLOCK_POLICIES[pageSlug] || {
      visible_ids: [],
      advanced_ids: [],
    };
    var buttons = [];
    SectionLibrary.entries.forEach(function (entry) {
      if (buttons.length >= 3) return;
      if (!SectionLibrary.isSection(entry)) return;
      var blockId = entry[0];
      var allowed = policy.visible_ids.indexOf(blockId) !== -1;
      if (allowed) {
        buttons.push(blockId);
      }
    });
    return buttons;
  }

  function updateEmptyState() {
    var doc = editor.Canvas.getDocument();
    if (!doc || !doc.body) {
      // The canvas document is not ready yet; callers re-run this after
      // every page load, so no recursive retry is scheduled here.
      return;
    }

    // Remove legacy component placeholders once during import/reset only.
    var wrapper = editor.DomComponents.getWrapper();
    if (wrapper) {
      var legacy = wrapper.find(".empty-canvas-placeholder");
      if (legacy && legacy.length) {
        legacy.forEach(function (c) {
          c.remove();
        });
      }
    }

    var host = emptyChromeHost(doc);
    if (!host) return;
    var helper = doc.getElementById("bldEmptyCanvasChrome");

    var errorPanel = document.getElementById("builderErrorPanel");
    var errorVisible = Boolean(
      errorPanel && errorPanel.classList.contains("is-visible"),
    );

    if (!builderReady || errorVisible || !wrapper) {
      if (helper) helper.remove();
      return;
    }

    // Only genuinely empty custom content shows the helper. A page whose
    // registered slots contain custom roots (or protected base forms) is
    // not an empty page.
    if (realCustomRootsCount(wrapper) > 0) {
      if (helper) helper.remove();
      return;
    }

    if (helper) return;

    var pageName = BUILDER_PAGES[currentPage()] || "this page";
    helper = doc.createElement("div");
    helper.id = "bldEmptyCanvasChrome";
    helper.setAttribute("data-bld-canvas-chrome", "true");
    helper.setAttribute("data-gjs-selectable", "false");
    helper.setAttribute("data-gjs-removable", "false");
    helper.setAttribute("data-gjs-draggable", "false");
    helper.setAttribute("data-gjs-droppable", "false");
    helper.textContent =
      "This page uses the default layout. Add a section to customize it.";
    helper.style.cssText =
      "padding:32px 20px;text-align:center;color:#94a3b8;font-size:14px;";

    var buttons = compatibleEmptyAddButtons();
    if (buttons.length) {
      var actions = doc.createElement("div");
      actions.className = "bld-empty-actions";
      buttons.forEach(function (blockId) {
        var button = doc.createElement("button");
        button.type = "button";
        button.className = "bld-empty-add-btn";
        button.setAttribute("data-bld-empty-add", blockId);
        var details = SectionLibrary.detailsById(blockId);
        button.textContent = "Add " + ((details && details.label) || blockId);
        actions.appendChild(button);
      });
      helper.appendChild(actions);
    }

    helper.setAttribute(
      "aria-label",
      "Empty page hint for " + pageName,
    );
    host.appendChild(helper);
  }

  // "+ Add section here" lines between areas so dragging is never the only
  // way to place something. The line is drawn inside each section element;
  // it is pure canvas chrome (never part of the component tree) and is
  // rebuilt after every page load.
  function installSectionInsertLines() {
    var frame = editor.Canvas.getFrameEl();
    var doc = frame && frame.contentDocument;
    if (!doc || !doc.body) return;

    Array.prototype.slice
      .call(doc.querySelectorAll(".bld-insert-line"))
      .forEach(function (node) {
        node.remove();
      });

    var sections = doc.body.querySelectorAll(
      '[data-bld-type="section"][data-bld-key]',
    );
    Array.prototype.forEach.call(sections, function (sectionEl) {
      ["before", "after"].forEach(function (side) {
        var line = doc.createElement("div");
        line.className = "bld-insert-line";
        line.setAttribute("data-bld-insert-side", side);
        line.setAttribute("data-gjs-selectable", "false");
        line.setAttribute("data-gjs-removable", "false");
        line.setAttribute("data-gjs-draggable", "false");
        line.setAttribute("data-gjs-droppable", "false");

        var button = doc.createElement("button");
        button.type = "button";
        button.className = "bld-insert-btn";
        button.textContent = side === "before"
          ? "+ Add section before"
          : "+ Add section after";
        button.setAttribute(
          "aria-label",
          button.textContent.slice(2),
        );

        line.appendChild(button);

        if (!sectionEl.style.position) {
          sectionEl.style.position = "relative";
        }

        if (side === "before") {
          sectionEl.insertBefore(line, sectionEl.firstChild);
        } else {
          sectionEl.appendChild(line);
        }
      });
    });

    if (doc.documentElement.getAttribute("data-bld-insert-wired") !== "1") {
      doc.documentElement.setAttribute("data-bld-insert-wired", "1");
      doc.addEventListener(
        "click",
        function (event) {
          var emptyButton =
            event.target && event.target.closest
              ? event.target.closest(".bld-empty-add-btn")
              : null;
          if (emptyButton) {
            event.preventDefault();
            event.stopPropagation();
            addBlockById(emptyButton.getAttribute("data-bld-empty-add"));
            return;
          }
          var button =
            event.target && event.target.closest
              ? event.target.closest(".bld-insert-btn")
              : null;
          if (!button) return;
          event.preventDefault();
          event.stopPropagation();
          var sectionEl = button.closest('[data-bld-type="section"]');
          var key = sectionEl
            ? sectionEl.getAttribute("data-bld-key")
            : "";
          var sectionComponent = key
            ? editor.DomComponents.getWrapper().find(
                '[data-bld-key="' + key + '"]',
              )[0]
            : null;

          if (!sectionComponent) return;

          // Select the target section first: its selection event clears any
          // older pending destination, so the new hint must be set after.
          if (sectionComponent) editor.select(sectionComponent);

          _pendingInsertion = {
            section: sectionComponent,
            side: button.closest(".bld-insert-line")
              .getAttribute("data-bld-insert-side"),
          };
          updateInsertionDestination();
          document.body.classList.remove("left-panel-collapsed");
          var toggle = document.getElementById("tbToggleBlocks");
          if (toggle) {
            toggle.classList.add("is-active");
            toggle.setAttribute("aria-pressed", "true");
          }
          var search = document.getElementById("blockSearch");
          if (search) search.focus();
          toast(
            "Choose a section below. It will be added at this position.",
            "info",
            2800,
          );
        },
        true,
      );
    }
  }

  // Floating "what is this?" chip that follows the pointer across named
  // areas and theme parts, so users learn the vocabulary by hovering.
  function installHoverChip() {
    var doc = editor.Canvas.getDocument && editor.Canvas.getDocument();
    if (!doc || !doc.body) return;
    if (!doc.getElementById("bld-hover-chip")) {
      var chip = doc.createElement("div");
      chip.id = "bld-hover-chip";
      chip.className = "bld-hover-chip";
      chip.setAttribute("data-gjs-selectable", "false");
      chip.setAttribute("data-gjs-removable", "false");
      chip.setAttribute("data-gjs-draggable", "false");
      chip.setAttribute("data-gjs-droppable", "false");
      doc.body.appendChild(chip);
    }
    if (doc.documentElement.getAttribute("data-bld-hover-wired") !== "1") {
      doc.documentElement.setAttribute("data-bld-hover-wired", "1");
      doc.addEventListener(
        "mouseover",
        function (event) {
          var chip = doc.getElementById("bld-hover-chip");
          if (!chip) return;
          var el =
            event.target && event.target.closest
              ? event.target.closest(
                  "[data-bld-node], [data-bld-type='section'], [data-bld-origin='custom']",
                )
              : null;
          if (!el) {
            chip.style.display = "none";
            return;
          }
          var label =
            el.getAttribute("data-bld-custom-label") ||
            el.getAttribute("data-bld-node-label") ||
            el.getAttribute("data-bld-label") ||
            "";
          if (!label && el.getAttribute("data-bld-origin") === "custom") {
            label = "Your element";
          }
          if (!label) {
            chip.style.display = "none";
            return;
          }
          var isEditable =
            el.getAttribute("data-bld-can-content") === "1" ||
            el.getAttribute("data-bld-origin") === "custom";
          var rect = el.getBoundingClientRect();
          var win = doc.defaultView || window;
          chip.textContent = isEditable ? label + " \u00b7 Click to edit" : label;
          chip.style.left =
            Math.round(rect.left + (win.pageXOffset || 0)) + "px";
          chip.style.top =
            Math.max(
              0,
              Math.round(rect.top + (win.pageYOffset || 0) - 18),
            ) + "px";
          chip.style.display = "block";
        },
        true,
      );
      doc.addEventListener(
        "mouseout",
        function (event) {
          var related = event.relatedTarget;
          var chip = doc.getElementById("bld-hover-chip");
          if (!chip) return;
          var stillInside =
            related && related.closest
              ? related.closest("[data-bld-node], [data-bld-type='section']")
              : null;
          if (!stillInside) chip.style.display = "none";
        },
        true,
      );
    }
  }

  function applyCanvasThemeSurface(doc) {
    if (!doc || !doc.head) return;

    var styleId = "bld-theme-surface";
    var styleEl = doc.getElementById(styleId);

    if (!styleEl) {
      styleEl = doc.createElement("style");
      styleEl.id = styleId;
      doc.head.appendChild(styleEl);
    }

    styleEl.textContent = [
      ":root, html, body {",
      "  background-color: var(--primary-bg, var(--smm-bg, #020204)) !important;",
      "  color: var(--text-primary, var(--smm-text, #f0f0f0)) !important;",
      "  min-height: 100% !important;",
      "}",
      "body.builder-preview-mode {",
      "  background-color: var(--primary-bg, var(--smm-bg, #020204)) !important;",
      "}",
    ].join("\n");
  }

  function resolveCanvasCssFiles(pageSlug, audience) {
    var manifest = bootstrap.assetManifest || {};
    var files = [];

    files = files.concat(manifest.base || []);
    files = files.concat(
      (manifest.audience && manifest.audience[audience]) || [],
    );

    var pageAssets = (manifest.pages && manifest.pages[pageSlug]) || [];
    if (Array.isArray(pageAssets)) {
      files = files.concat(pageAssets);
    } else {
      files = files.concat(pageAssets[audience] || []);
    }

    return Array.from(new Set(files));
  }

  // -- Canvas highlight styles -----
  // Designer v2 (Phase 3.7): theme-owned parts show a lock chip on hover, so a
  // locked element explains itself on the canvas instead of failing later.
  function setupBlockSettingsVisibility() {
    var section = document.getElementById("bldBlockSettings");
    var body = document.getElementById("bldBlockSettingsBody");
    if (!section || !body || !editor) return;
    var sync = function () {
      var shown = 0;
      Array.prototype.forEach.call(body.querySelectorAll(".gjs-trt-trait"), function (row) {
        var labelEl = row.querySelector("[class*=\"label\"]");
        var labelText = String((labelEl && labelEl.textContent) || "").trim().toLowerCase();
        var hidden = labelText === "id" || labelText === "title";
        row.style.display = hidden ? "none" : "";
        if (!hidden) shown++;
      });
      section.hidden = shown === 0;
    };
    editor.on("component:selected", function () { setTimeout(sync, 0); });
    editor.on("component:deselected", function () { setTimeout(sync, 0); });
    setTimeout(sync, 0);
  }

  function injectLockedChipStyles(doc) {
    if (!isDesignerV2() || !doc || !doc.head) return;
    if (doc.getElementById("bld-locked-chip")) return;
    var style = doc.createElement("style");
    style.id = "bld-locked-chip";
    style.textContent =
      '[data-bld-origin="base"]:hover{outline:1px dashed #64748b !important;}' +
      '[data-bld-origin="base"]:hover{position:relative;}' +
      '[data-bld-origin="base"]:hover::after{' +
      'content:"Part of your theme: you can edit it, not remove it";' +
      "position:absolute;top:-22px;left:0;z-index:9000;" +
      "background:#1e293b;color:#f8fafc;font:600 11px/1.3 system-ui,sans-serif;" +
      "padding:4px 8px;border-radius:6px;white-space:nowrap;pointer-events:none;}";
    doc.head.appendChild(style);
  }

  function injectCanvasStyles(attempt) {
    attempt = attempt || 1;
    var frame = editor.Canvas.getFrameEl();
    if (!frame || !frame.contentDocument || !frame.contentDocument.head) {
      if (attempt < 5) {
        setTimeout(function () {
          injectCanvasStyles(attempt + 1);
        }, 200);
      }
      return;
    }
    var doc = frame.contentDocument;
    var head = doc.head || doc.querySelector("head");
    if (!head) return;
    injectLockedChipStyles(doc);

    // Match the live body without applying app-container to the body.
    // app-container is display:flex in header_auth.css and must remain a nested
    // live-shell element, not the GrapesJS document body.
    var pageSlug = currentPage();
    var isGuestPage = _activePreviewMode === "guest";
    var isPreviewMode = document.body.classList.contains("is-preview-mode");
    var deviceKey = String(editor.getDevice ? editor.getDevice() : "Desktop")
      .trim()
      .toLowerCase();

    if (doc.body) {
      doc.body.className =
        (isGuestPage
          ? "builder-preview-mode builder-preview-guest"
          : "dashboard-body builder-preview-mode builder-preview-auth") +
        " bld-device-" +
        deviceKey +
        (isPreviewMode ? " bld-preview-on" : "");
    }

    // For auth pages: inject a background style since they use standalone layouts
    var AUTH_PAGES = {
      login: true,
      signup: true,
      resetpassword: true,
      verify: true,
    };
    var authStyleId = "bld-auth-page-style";
    var existingAuthStyle = doc.getElementById(authStyleId);
    if (AUTH_PAGES[pageSlug]) {
      if (!existingAuthStyle) {
        var authStyle = doc.createElement("style");
        authStyle.id = authStyleId;
        authStyle.textContent =
          "body.builder-preview-mode { background: var(--primary-bg, #020204); display: flex; align-items: center; justify-content: center; min-height: 100vh; }";
        doc.head.appendChild(authStyle);
      }
    } else {
      if (existingAuthStyle) {
        existingAuthStyle.remove();
      }
    }

    // -- CANVAS HIGHLIGHT STYLES (one-time) --
    if (!doc.getElementById("bld-canvas-styles")) {
      var style = doc.createElement("style");
      style.id = "bld-canvas-styles";
      style.textContent = [
        'html, body { background-color: var(--primary-bg, var(--smm-bg, #020204)) !important; color: var(--text-primary, var(--smm-text, #f0f0f0)) !important; font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; min-height: 100vh; }',
        "body.builder-preview-auth { padding: var(--space-lg, 1.5rem); overflow-x: hidden; }",
        "body.builder-preview-guest { overflow-x: hidden; }",
        'body.builder-preview-mode > [data-bld-type="section"] { width: 100%; display: block; }',
        "@media (max-width: 768px) { body.builder-preview-auth { padding: 1rem 0.75rem; } }",
        "html body .gjs-selected { outline: 2px dashed #a855f7 !important; outline-offset: 4px !important; }",
        "html body .gjs-hovered { outline: 2px dashed #93c5fd !important; outline-offset: 3px !important; }",
        "[data-gjs-type] { min-height: 20px; transition: outline 0.15s ease; }",
        ".empty-canvas-placeholder { pointer-events: none; user-select: none; }",
        ".gjs-droppable { outline: 2px dashed #4ade80 !important; outline-offset: -3px; background: rgba(74,222,128,0.08) !important; box-shadow: inset 0 0 0 1px rgba(74,222,128,0.25) !important; transition: outline 0.1s ease, background 0.1s ease, box-shadow 0.1s ease; }",
        ".gjs-droppable-over { outline: 2px solid #22c55e !important; outline-offset: -2px; background: rgba(34,197,94,0.12) !important; }",
        ".builder-drag-handle:active { cursor: grabbing !important; }",
        ".builder-drag-handle:hover { background: rgba(255,255,255,0.95) !important; color: #1f2937 !important; }",
        ".builder-action-overlay button:hover { background: #f3f4f6 !important; border-color: #9ca3af !important; }",
        ".bld-style-drip:hover { background: #0369a1 !important; transform: scale(1.08); }",
        ".bld-style-drip svg { width: 14px; height: 14px; display: block; }",
        '[data-bld-type="section"] { position: relative; outline: 1px dashed rgba(14,165,233,0.3) !important; outline-offset: -1px; min-height: 45px; transition: all 0.15s ease; }',
        '[data-bld-type="section"]:hover { outline: 2px dashed rgba(14,165,233,0.6) !important; }',
        '[data-bld-type="section"].gjs-selected { outline: 2px solid #0ea5e9 !important; }',
        '[data-bld-type="section"]::before { content: "\\270E\\00a0 " attr(data-bld-label); position: absolute; top: 0; left: 0; background: #2f6bff; color: #fff; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 0 0 8px 0; z-index: 99; pointer-events: none; opacity: 0; transition: opacity 0.15s ease; }',
        '[data-bld-type="section"]:hover::before, [data-bld-type="section"].gjs-selected::before { opacity: 1; }',
        /* Editable base node visual indicator */
        '[data-bld-can-content="1"] { cursor: text; }',
        '[data-bld-can-content="1"]:hover { outline: 1px dashed rgba(59, 130, 246, 0.4); outline-offset: 2px; }',
        '[data-bld-can-content="1"]:focus-within { outline: 2px solid rgba(59, 130, 246, 0.6); outline-offset: 2px; }',
        /* Locked base node subtle dimming */
        '[data-bld-origin="base"]:not([data-bld-can-content="1"]):not([data-bld-node]) { opacity: 0.97; }',
        /* Section full-width toggle: neutralize inner container caps */
        '[data-bld-type="section"].bld-sec-fullwidth .container, [data-bld-type="section"].bld-sec-fullwidth .container-fluid { max-width: 100% !important; width: 100% !important; }',
        /* Responsive visibility */
        "@media (min-width: 1025px) { .bld-hide-desktop { display: none !important; } }",
        "@media (min-width: 769px) and (max-width: 1024px) { .bld-hide-tablet { display: none !important; } }",
        "@media (max-width: 768px) { .bld-hide-mobile { display: none !important; } }",
        /* Hidden-on-this-device items stay visible as dashed ghost outlines
           so they remain selectable while editing the matching device. */
        "body:not(.bld-preview-on).bld-device-desktop .bld-hide-desktop,",
        "body:not(.bld-preview-on).bld-device-tablet .bld-hide-tablet,",
        "body:not(.bld-preview-on).bld-device-mobile .bld-hide-mobile {",
        "  display: block !important;",
        "  outline: 2px dashed rgba(239, 68, 68, 0.55) !important;",
        "  outline-offset: -2px !important;",
        "  opacity: 0.45;",
        "}",
        'body:not(.bld-preview-on).bld-device-desktop .bld-hide-desktop::after { content: "Hidden on desktop"; }',
        'body:not(.bld-preview-on).bld-device-tablet .bld-hide-tablet::after { content: "Hidden on tablet"; }',
        'body:not(.bld-preview-on).bld-device-mobile .bld-hide-mobile::after { content: "Hidden on phone"; }',
        "body:not(.bld-preview-on).bld-hide-desktop::after,",
        "body:not(.bld-preview-on).bld-hide-tablet::after,",
        "body:not(.bld-preview-on).bld-hide-mobile::after {",
        "  position: absolute;",
        "  top: 4px;",
        "  right: 4px;",
        "  background: rgba(239, 68, 68, 0.85);",
        "  color: #fff;",
        "  font: 600 9px/1 Inter, sans-serif;",
        "  padding: 3px 6px;",
        "  border-radius: 3px;",
        "  z-index: 9999;",
        "  pointer-events: none;",
        "}",
        /* "+ Add section here" insertion lines between areas */
        ".bld-insert-line {",
        "  position: absolute;",
        "  left: 0;",
        "  right: 0;",
        "  top: 0;",
        "  height: 0;",
        "  display: flex;",
        "  align-items: center;",
        "  justify-content: flex-start;",
        "  padding-left: 12px;",
        "  box-sizing: border-box;",
        "  z-index: 98;",
        "  pointer-events: none;",
        "}",
        ".bld-insert-btn {",
        "  transform: translateY(-50%);",
        "  opacity: 0;",
        "  transition: opacity 0.12s ease;",
        "  pointer-events: none;",
        "  background: rgba(168, 85, 247, 0.92);",
        "  color: #ffffff;",
        "  border: 1px dashed #7c3aed;",
        "  border-radius: 999px;",
        "  font: 600 10px/1 Inter, sans-serif;",
        "  padding: 5px 12px;",
        "  cursor: pointer;",
        "}",
        "[data-bld-type='section']:hover > .bld-insert-line .bld-insert-btn,",
        ".bld-insert-btn:focus-visible { opacity: 1; pointer-events: auto; }",
        ".bld-insert-btn:hover { background: #7c3aed; }",
        "body.bld-preview-on .bld-insert-line { display: none !important; }",
        /* Brief highlight after a click-to-add so users see where it landed */
        ".bld-added-flash { outline: 3px solid #a855f7 !important; outline-offset: 2px !important; }",
        /* Hover name chip: shows what each area/theme part is called */
        ".bld-hover-chip { position: absolute; z-index: 9990; display: none; background: rgba(14, 165, 233, 0.92); color: #ffffff; font: 600 10px/1 Inter, sans-serif; padding: 3px 7px; border-radius: 4px; pointer-events: none; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }",
        /* Empty-state quick actions (the placeholder itself ignores pointers) */
        ".empty-canvas-placeholder .bld-empty-actions { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; margin-top: 18px; }",
        ".empty-canvas-placeholder .bld-empty-add-btn { pointer-events: auto; background: rgba(168, 85, 247, 0.92); color: #ffffff; border: 1px dashed #7c3aed; border-radius: 999px; font: 600 11px/1 Inter, sans-serif; padding: 8px 14px; cursor: pointer; }",
        ".empty-canvas-placeholder .bld-empty-add-btn:hover { background: #7c3aed; }",
        ".bld-insert-line[data-bld-insert-side='after'] { top: auto; bottom: 0; }",
        ".bld-insert-line[data-bld-insert-side='before'] .bld-insert-btn { transform: translateY(50%); }",
        ".bld-insert-btn { min-height: 32px; background: #e8a93b; border-color: #c8861d; color: #141925; }",
        ".bld-insert-btn:hover { background: #f2bc5c; }",
        ".bld-added-flash { outline-color: #e8a93b !important; }",
        // Dedicated edit-mode lanes keep insertion controls off real content.
        ".bld-insert-line { position: relative; top: auto; bottom: auto; height: 32px; align-items: center; }",
        ".bld-insert-line .bld-insert-btn, .bld-insert-line[data-bld-insert-side='before'] .bld-insert-btn { transform: none; }",
      ].join("\n");
      doc.head.appendChild(style);
    }

    // -- PAGE-SPECIFIC CSS INJECTION --
    // Base theme CSS is already loaded by GrapesJS canvas.styles.
    // Here we inject page-specific CSS from the manifest only.
    var cssFiles = resolveCanvasCssFiles(pageSlug, _activePreviewMode);

    // Remove previously injected page CSS links
    var existing = head.querySelectorAll("link[data-builder-injected]");
    existing.forEach(function (el) {
      el.remove();
    });

    // Inject fresh CSS links
    cssFiles.forEach(function (href) {
      var resolvedHref = href;
      if (href.indexOf("http") !== 0 && href.indexOf("//") !== 0) {
        var base = SITE_URL;
        if (base.charAt(base.length - 1) !== "/") {
          base += "/";
        }
        if (href.indexOf("assets/") === 0) {
          resolvedHref = base + href;
        } else {
          resolvedHref = base + THEME_ASSET_BASE + href;
        }
      }
      var link = doc.createElement("link");
      link.rel = "stylesheet";
      link.href = resolvedHref;
      link.setAttribute("data-builder-injected", "true");
      head.appendChild(link);
    });
    applyCanvasThemeSurface(doc);
    bldLog("css", "Injecting canvas styles for page: " + pageSlug);

    // Re-apply color vars after CSS refresh (they get wiped by setComponents)
    if (typeof _applyCanvasColors === "function") {
      setTimeout(_applyCanvasColors, 100);
    }
  }

  //  Load lifecycle
  // GrapesJS fires 'load' after the canvas iframe document is fully initialized.
  // This is the ONLY safe point to call setComponents() or access Canvas.getFrameEl().
  editor.on("load", function () {
    initBuilder();
  });

  // Fallback: if 'load' does not fire within 4 seconds (e.g. CDN timeout),
  // force-initialize anyway so the UI does not stay stuck.
  var _readyFallback = setTimeout(function () {
    if (!editorReady) {
      console.warn(
        "[builder] GrapesJS load event did not fire - forcing initBuilder()",
      );
      initBuilder();
    }
  }, 4000);

  var updateCanvasSelectionUI = null;

  function setupRedesignFeatures(editor) {
    var pageNavigator = document.getElementById("bldPageNavigator");
    var contentLibrary = document.getElementById("bldContentLibrary");
    var pageList = document.getElementById("bldPageList");
    var pageSearch = document.getElementById("bldPageSearch");
    var pagePicker = document.getElementById("tbPageSelect");
    var privatePages = document.getElementById("bldPrivatePagesOnly");
    var pageEmpty = document.getElementById("bldPageSearchEmpty");
    var resetPageFilters = document.getElementById("bldResetPageFilters");
    var pageNavigatorSignature = "";

    function pageListState(slug) {
      if (pageStates[slug] && pageStates[slug].dirty) return "unsaved";
      if (_serverDraftPages[slug]) return "draft";
      if (Object.prototype.hasOwnProperty.call(_serverDraftPages, slug)) return "clean";
      return "unknown";
    }
    var pageNavigatorFrame = null;
    function schedulePageNavigator() {
      if (pageNavigatorFrame !== null) return;
      pageNavigatorFrame = requestAnimationFrame(function () {
        pageNavigatorFrame = null;
        renderPageNavigator();
      });
    }
    function renderPageNavigator() {
      if (!pageList || !pagePicker) return;
      var query = String(pageSearch.value || "").trim().toLowerCase();
      var onlyPrivate = Boolean(privatePages && privatePages.checked);
      var signature = [query, onlyPrivate, activePage, pagePicker.disabled].concat(
        Array.prototype.map.call(pagePicker.options, function (option) {
          return [option.value, option.textContent, pageListState(option.value)].join(":");
        })).join("|");
      if (signature === pageNavigatorSignature) return;
      pageNavigatorSignature = signature;
      var focusedPage = pageList.contains(document.activeElement)
        ? document.activeElement.dataset.page : null;
      var groups = [
        { label: "Across your site", pages: [] },
        { label: "Public pages", pages: [] },
        { label: "Member pages", pages: [] },
      ];
      var memberPages = ["dashboard", "neworder", "massorder", "orders", "tickets", "addfunds", "affiliates", "subscriptions", "child-panels", "kupon", "dripfeeds", "refill", "transferfunds", "viewticket", "completed-orders"];
      Array.prototype.forEach.call(pagePicker.options, function (option) {
        var label = String(option.textContent).replace(/^[\u25CF\u25CB]\s*/, "").replace(/\s*\*$/, "").trim();
        if (query && !label.toLowerCase().includes(query) && !option.value.toLowerCase().includes(query)) return;
        var state = pageListState(option.value);
        if (onlyPrivate && state !== "draft" && state !== "unsaved") return;
        var index = option.value === "header" || option.value === "footer" ? 0 : memberPages.indexOf(option.value) !== -1 ? 2 : 1;
        groups[index].pages.push({ slug: option.value, label: label, state: state });
      });
      pageList.replaceChildren();
      var matches = 0;
      groups.forEach(function (group) {
        if (!group.pages.length) return;
        var heading = document.createElement("h3");
        heading.className = "bld-page-group";
        heading.textContent = group.label;
        pageList.appendChild(heading);
        group.pages.forEach(function (page) {
          matches += 1;
          var button = document.createElement("button");
          button.type = "button";
          button.className = "bld-page-item";
          button.dataset.page = page.slug;
          button.disabled = pagePicker.disabled;
          if (page.slug === activePage) button.setAttribute("aria-current", "page");
          var name = document.createElement("span");
          name.textContent = page.label;
          var status = document.createElement("small");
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
          button.append(name, status);
          pageList.appendChild(button);
        });
      });
      pageEmpty.textContent = onlyPrivate
        ? (query ? "No private pages match this search. Clear the search or turn off the filter."
          : "No pages with private changes are shown. Turn off the filter to see all pages.")
        : "No pages match your search.";
      pageEmpty.hidden = matches > 0;
      resetPageFilters.hidden = matches > 0 || (!query && !onlyPrivate);
      if (focusedPage) {
        Array.prototype.some.call(pageList.querySelectorAll("[data-page]"), function (button) {
          if (button.dataset.page !== focusedPage) return false;
          button.focus({ preventScroll: true });
          return true;
        });
      }
    }
    if (pageList && pagePicker) {
      on(pageSearch, "input", renderPageNavigator);
      on(pageSearch, "keydown", function (event) {
        if (event.isComposing || (event.key !== "ArrowDown" && event.key !== "Enter")) return;
        var results = pageList.querySelectorAll("button[data-page]:enabled");
        if (!results.length) return;
        event.preventDefault();
        if (event.key === "Enter" && results.length === 1) results[0].click();
        else results[0].focus();
      });
      on(pageList, "keydown", function (event) {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (event.key !== "ArrowUp" && event.key !== "ArrowDown" && event.key !== "Escape") return;
        var results = $$("button[data-page]:enabled", pageList);
        var index = results.indexOf(event.target);
        if (index < 0) return;
        event.preventDefault();
        event.stopPropagation();
        if (event.key === "Escape" || (event.key === "ArrowUp" && index === 0)) pageSearch.focus();
        else results[Math.min(results.length - 1, index + (event.key === "ArrowDown" ? 1 : -1))].focus();
      });
      on(resetPageFilters, "click", function () {
        pageSearch.value = "";
        if (privatePages) privatePages.checked = false;
        renderPageNavigator();
        pageSearch.focus();
      });
      var shell = document.getElementById("builderShell");
      on(privatePages, "change", renderPageNavigator);
      if (privatePages) on(shell, "builder:ui-state", schedulePageNavigator);
      editor.on("destroy", function () {
        if (privatePages) {
          privatePages.removeEventListener("change", renderPageNavigator);
          shell.removeEventListener("builder:ui-state", schedulePageNavigator);
        }
      });
      on(pageList, "click", function (event) {
        var button = event.target.closest("[data-page]");
        if (!button || pagePicker.disabled) return;
        if (button.dataset.page === activePage) {
          if (phoneEditor()) clickBuilderControl("tbToggleBlocks");
          return;
        }
        pagePicker.value = button.dataset.page;
        pagePicker.dispatchEvent(new Event("change", { bubbles: true }));
      });
      editor.on("smm:page-loaded smm:page-changed component:update undo redo", schedulePageNavigator);
      var pageObserver = new MutationObserver(schedulePageNavigator);
      pageObserver.observe(pagePicker, { subtree: true, childList: true, characterData: true, attributes: true });
      editor.on("destroy", function () { pageObserver.disconnect(); if (pageNavigatorFrame !== null) cancelAnimationFrame(pageNavigatorFrame); });
      renderPageNavigator();
    }
    var friendlyHost = document.getElementById("friendlyInspector");
    if (friendlyHost) on(friendlyHost, "click", function (event) {
      var goalBtn = event.target.closest("[data-builder-goal]");
      if (goalBtn) {
        var goalKey = goalBtn.getAttribute("data-builder-goal") || "all";
        var addRailBtn = document.querySelector('[data-rail-tab="add"]');
        if (addRailBtn && (!addRailBtn.classList.contains("is-active") || document.body.classList.contains("left-panel-collapsed"))) {
          addRailBtn.click();
        }
        var goalChip = document.querySelector('#bldGoalChips [data-goal="' + goalKey + '"]');
        if (goalChip && !goalChip.disabled) goalChip.click();
        return;
      }
      var action = event.target.closest("[data-builder-shortcut]");
      if (!action) return;
      var target = action.getAttribute("data-builder-shortcut") === "layout"
        ? document.getElementById("tbMakeoverMenu")
        : document.querySelector('[data-rail-tab="brand"]');
      if (target && !target.disabled) target.click();
    });
    // 1. Mode Switching (Simple Mode vs Pro Mode)
    var modeToggle = document.getElementById("tbModeToggle");
    var modeLabel = document.getElementById("tbModeLabel");
    var savedMode = "simple";
    try {
      savedMode = window.localStorage.getItem("rp_bld_mode") || "simple";
    } catch (e) {}

    function applyBuilderMode(mode, showNotification) {
      var isSimple = mode === "simple";
      var wasPro = document.body.classList.contains("bld-mode-pro");
      document.body.classList.toggle("bld-mode-simple", isSimple);
      document.body.classList.toggle("bld-mode-pro", !isSimple);
      if (modeLabel) {
        modeLabel.textContent = isSimple ? "Simple mode" : "Pro tools";
      }
      try {
        window.localStorage.setItem("rp_bld_mode", mode);
      } catch (e) {}

      if (isSimple) {
        var activeTab = document.querySelector(".panel-tab.is-active");
        if (
          activeTab &&
          (activeTab.getAttribute("data-tab") === "advanced" ||
            activeTab.getAttribute("data-tab") === "layers")
        ) {
          var designTab = document.querySelector('.panel-tab[data-tab="design"]');
          if (designTab) designTab.click();
        }
      }

      if (showNotification) {
        if (!isSimple && !wasPro) {
          var explained = false;
          try {
            explained =
              window.localStorage.getItem("rp_bld_pro_explained") === "1";
          } catch (e) {}
          if (!explained) {
            toast(
              "Pro tools unlocked: the page outline, exact values and custom HTML. Everything you used before still works the same - switch back any time from this pill.",
              "info",
              7000,
            );
            try {
              window.localStorage.setItem("rp_bld_pro_explained", "1");
            } catch (e) {}
          } else {
            toast("Pro tools on.", "info", 2000);
          }
        } else {
          toast(
            "Simple mode on - only the easy controls are shown.",
            "info",
            2400,
          );
        }
      }
      if (typeof window.refreshFriendlyInspector === "function") {
        window.refreshFriendlyInspector();
      }
    }

    applyBuilderMode(savedMode, false);

    if (modeToggle) {
      on(modeToggle, "click", function () {
        var current = document.body.classList.contains("bld-mode-pro") ? "pro" : "simple";
        var next = current === "simple" ? "pro" : "simple";
        applyBuilderMode(next, true);
      });
    }

    // 2. Navigation Rail (#builderRail)
    var rail = document.getElementById("builderRail");
    if (rail) {
      var railTabs = rail.querySelectorAll(".rail-btn[data-rail-tab]");
      railTabs.forEach(function (btn) {
        on(btn, "click", function (event) {
          // Round 3 / F6: the progress ring on the Pages icon opens the
          // getting-started list instead of switching the left pane.
          if (event && event.target && event.target.closest(".rail-btn__ring")) {
            var ringChecklist = document.getElementById("bldChecklist");
            var ringToggle = document.getElementById("bldChecklistToggle");
            var ringChevron = document.getElementById("bldChecklistChevron");
            if (ringChecklist) ringChecklist.classList.remove("is-minimized");
            if (ringToggle) ringToggle.setAttribute("aria-expanded", "true");
            if (ringChevron) {
              ringChevron.className = "fa-solid fa-chevron-down";
            }
            return;
          }
          var tabName = btn.getAttribute("data-rail-tab");
          if (tabName !== "brand" && $("#bldColorDrawer.is-open")) {
            if (brandState.busy) return;
            $("#bldColorDrawerClose").click();
          }
          var wasCurrentTab = btn.classList.contains("is-active");
          railTabs.forEach(function (b) {
            var isCurrent = b === btn;
            b.classList.toggle("is-active", isCurrent);
            if (isCurrent) b.setAttribute("aria-current", "page");
            else b.removeAttribute("aria-current");
          });

          if (tabName === "add") {
            if (pageNavigator) pageNavigator.hidden = true;
            if (contentLibrary) contentLibrary.hidden = false;
            // Clicking the active Add icon collapses the drawer, like the
            // other rail destinations; clicking again brings it back.
            var wasCollapsed =
              document.body.classList.contains("left-panel-collapsed") || !wasCurrentTab;
            document.body.classList.toggle("left-panel-collapsed", !wasCollapsed);
            var toggleBlocks = document.getElementById("tbToggleBlocks");
            if (toggleBlocks) {
              toggleBlocks.classList.toggle("is-active", wasCollapsed);
              toggleBlocks.setAttribute(
                "aria-pressed",
                wasCollapsed ? "true" : "false",
              );
            }
            try {
              window.localStorage.setItem(
                "royalpanel.builder.left-collapsed",
                wasCollapsed ? "0" : "1",
              );
            } catch (e) {}
            if (wasCollapsed) {
              var search = document.getElementById("blockSearch");
              if (search && !phoneEditor()) search.focus();
            }
          } else if (tabName === "pages") {
            if (wasCurrentTab && phoneEditor() &&
                !document.body.classList.contains("left-panel-collapsed")) {
              clickBuilderControl("tbToggleBlocks");
              return;
            }
            document.body.classList.remove("left-panel-collapsed");
            var toggleAdd = document.getElementById("tbToggleBlocks");
            if (toggleAdd) toggleAdd.setAttribute("aria-pressed", "true");
            if (contentLibrary) contentLibrary.hidden = true;
            if (pageNavigator) pageNavigator.hidden = false;
            renderPageNavigator();
            if (pageSearch && !phoneEditor()) pageSearch.focus();
          } else if (tabName === "brand") {
            var colorBtn = document.getElementById("tbColorScheme");
            if (colorBtn) colorBtn.click();
            else {
              var drawer = document.getElementById("bldColorDrawer");
              if (drawer) drawer.classList.add("is-open");
            }
          } else if (tabName === "layers") {
            if (document.body.classList.contains("bld-mode-pro")) {
              document.body.classList.remove("right-panel-collapsed");
              var layersTab = document.querySelector('.panel-tab[data-tab="layers"]');
              if (layersTab) layersTab.click();
            } else {
              toast("Page Outline is a Pro tool. Switching to Pro Mode...", "info", 2500);
              applyBuilderMode("pro", true);
              document.body.classList.remove("right-panel-collapsed");
              var layersTab2 = document.querySelector('.panel-tab[data-tab="layers"]');
              if (layersTab2) layersTab2.click();
            }
          } else if (tabName === "makeover") {
            openMakeoverModal();
          } else if (tabName === "help") {
            var helpBtn = document.getElementById("tbHelp");
            if (helpBtn) helpBtn.click();
          }
        });
      });
    }

    // 3. Floating Canvas Toolbar (#bldFloatingToolbar)
    var ftBar = document.getElementById("bldFloatingToolbar");
    var ftMoveUp = document.getElementById("ftMoveUp");
    var ftMoveDown = document.getElementById("ftMoveDown");
    var ftDuplicate = document.getElementById("ftDuplicate");
    var ftHideDevice = document.getElementById("ftHideDevice");
    var ftDelete = document.getElementById("ftDelete");
    var ftEdit = document.getElementById("ftEdit");

    function positionFloatingToolbar(selected) {
      if (!ftBar) return;

      var frameEl = editor.Canvas.getFrameEl();
      var canvas = document.querySelector(".builder-canvas");
      var element = selected && selected.getEl && selected.getEl();

      if (
        !selected || !element || !element.isConnected ||
        !frameEl || !canvas ||
        document.body.classList.contains("is-preview-mode")
      ) {
        ftBar.hidden = true;
        return;
      }

      var attrs = selected.getAttributes();
      var customRoot = selectedCustomBlock();
      var locked = attrs["data-bld-origin"] === "base" &&
        !attrs["data-bld-node"];
      var busy = _isLoading || isPublishing ||
        document.body.classList.contains("builder-is-busy");

      var parent = customRoot && customRoot.parent();
      var collection = parent && parent.components();
      var index = collection ? collection.indexOf(customRoot) : -1;

      if (ftMoveUp) ftMoveUp.disabled =
        busy || !customRoot || index <= 0;
      if (ftMoveDown) ftMoveDown.disabled =
        busy || !customRoot || !collection ||
        index >= collection.length - 1;
      if (ftDuplicate) ftDuplicate.disabled = busy || !customRoot;
      var ftSwapButton = document.getElementById("ftSwap");
      if (ftSwapButton) {
        ftSwapButton.hidden = !document.body.classList.contains("bld-easy") || busy || !customRoot;
      }
      if (ftDelete) ftDelete.disabled = busy || !customRoot;
      if (ftEdit) ftEdit.disabled = busy || locked;
      if (ftHideDevice) ftHideDevice.disabled =
        busy || locked || EditorInteractions.isRegisteredSection(selected);

      var rect = element.getBoundingClientRect();
      var frameRect = frameEl.getBoundingClientRect();
      var canvasRect = canvas.getBoundingClientRect();
      var scaleX = frameRect.width / (frameEl.clientWidth || 1);
      var scaleY = frameRect.height / (frameEl.clientHeight || 1);

      var selectionRect = {
        left: frameRect.left + rect.left * scaleX,
        right: frameRect.left + rect.right * scaleX,
        top: frameRect.top + rect.top * scaleY,
        bottom: frameRect.top + rect.bottom * scaleY,
      };

      var guide = document.getElementById("canvasGuide");
      var guideBottom = guide && !guide.hidden
        ? guide.getBoundingClientRect().bottom
        : canvasRect.top;

      var bounds = {
        left: Math.max(frameRect.left, canvasRect.left),
        right: Math.min(frameRect.right, canvasRect.right),
        top: Math.max(frameRect.top, guideBottom),
        bottom: Math.min(frameRect.bottom, canvasRect.bottom - 32),
      };

      ftBar.hidden = false;
      ftBar.style.visibility = "hidden";
      ftBar.style.maxWidth =
        Math.max(0, bounds.right - bounds.left - 16) + "px";

      var toolbarRect = ftBar.getBoundingClientRect();
      var position = EditorInteractions.placeToolbar(
        selectionRect,
        bounds,
        { width: toolbarRect.width, height: toolbarRect.height },
      );

      if (!position) {
        ftBar.hidden = true;
        ftBar.style.visibility = "";
        return;
      }

      ftBar.style.left = position.left + "px";
      ftBar.style.top = position.top + "px";
      ftBar.style.visibility = "";
    }

    if (ftMoveUp) on(ftMoveUp, "click", function () { moveSelectedComponent(-1); });
    if (ftMoveDown) on(ftMoveDown, "click", function () { moveSelectedComponent(1); });
    if (ftDuplicate) on(ftDuplicate, "click", function () { duplicateSelectedComponent(); });
    on(document.getElementById("ftSwap"), "click", function () {
      var replaceButton = document.getElementById("selectionReplace");
      if (replaceButton) replaceButton.click();
    });
    if (ftDelete) on(ftDelete, "click", function () { deleteSelectedComponent(); });
    if (ftEdit) on(ftEdit, "click", function () {
      editor.trigger("smm:focus-edit-panel");
    });
    if (ftHideDevice) on(ftHideDevice, "click", function () {
      var selected = editor.getSelected();
      if (!selected) return;
      var dev = editor.getDevice ? editor.getDevice() : "Desktop";
      var cls = dev === "Mobile" ? "bld-hide-mobile" : (dev === "Tablet" ? "bld-hide-tablet" : "bld-hide-desktop");
      if (selected.getClasses().indexOf(cls) !== -1) {
        selected.removeClass(cls);
        toast("Showing again on " + (dev === "Mobile" ? "phone" : dev.toLowerCase()) + ".", "info", 1800);
      } else {
        selected.addClass(cls);
        toast("Hidden on " + (dev === "Mobile" ? "phone" : dev.toLowerCase()) + ". Other sizes still show it.", "info", 2600);
      }
      if (typeof window.refreshFriendlyInspector === "function") {
        window.refreshFriendlyInspector();
      }
    });

    // 4. Breadcrumbs Path (#bldBreadcrumbPath)
    var crumbPageRoot = document.getElementById("crumbPageRoot");
    var crumbPageName = document.getElementById("crumbPageName");
    var crumbSectionSep = document.getElementById("crumbSectionSep");
    var crumbSectionItem = document.getElementById("crumbSectionItem");
    var crumbSectionName = document.getElementById("crumbSectionName");
    var crumbComponentSep = document.getElementById("crumbComponentSep");
    var crumbComponentItem = document.getElementById("crumbComponentItem");
    var crumbComponentName = document.getElementById("crumbComponentName");

    function updateBreadcrumbs(selected) {
      if (crumbPageName) {
        var pageMap = BUILDER_PAGES || {};
        crumbPageName.textContent = pageMap[currentPage()] || currentPage();
      }

      if (!selected) {
        if (crumbSectionSep) crumbSectionSep.hidden = true;
        if (crumbSectionItem) crumbSectionItem.hidden = true;
        if (crumbComponentSep) crumbComponentSep.hidden = true;
        if (crumbComponentItem) crumbComponentItem.hidden = true;
        return;
      }

      var sec = componentSection(selected);
      var secAttrs = sec && sec.getAttributes ? sec.getAttributes() : {};
      var secLabel = secAttrs["data-bld-label"] || (sec ? "Page section" : "");

      var compName = selected.getName ? selected.getName() : (selected.get("tagName") || "Element");
      var compAttrs = selected.getAttributes ? selected.getAttributes() : {};
      var plainCrumbNames = { h1: "Heading", h2: "Heading", h3: "Heading", h4: "Heading", h5: "Heading", h6: "Heading", p: "Text", span: "Text", a: "Link", img: "Picture", image: "Picture", div: "Box", ul: "List", li: "List item" };
      compName = plainCrumbNames[String(compName).toLowerCase()] || compName;
      if (compAttrs["data-bld-node-label"]) compName = compAttrs["data-bld-node-label"];

      if (sec && sec !== selected) {
        if (crumbSectionSep) crumbSectionSep.hidden = false;
        if (crumbSectionItem) {
          crumbSectionItem.hidden = false;
          if (crumbSectionName) crumbSectionName.textContent = secLabel;
        }
      } else {
        if (crumbSectionSep) crumbSectionSep.hidden = true;
        if (crumbSectionItem) crumbSectionItem.hidden = true;
      }

      if (crumbComponentSep) crumbComponentSep.hidden = false;
      if (crumbComponentItem) {
        crumbComponentItem.hidden = false;
        if (crumbComponentName) crumbComponentName.textContent = compName;
      }
    }

    if (crumbPageRoot) {
      on(crumbPageRoot, "click", function () {
        editor.select();
      });
    }
    if (crumbSectionItem) {
      on(crumbSectionItem, "click", function () {
        var sel = editor.getSelected();
        var sec = sel && componentSection(sel);
        if (sec) editor.select(sec);
      });
    }

    updateCanvasSelectionUI = function (selected) {
      positionFloatingToolbar(selected);
      updateBreadcrumbs(selected);
      if (selected) {
        checkChecklistStep(2);
      }
    };

    var toolbarRefreshFrame = null;
    var watchedFrameWindow = null;

    function scheduleToolbarRefresh() {
      if (toolbarRefreshFrame !== null) return;
      toolbarRefreshFrame = requestAnimationFrame(function () {
        toolbarRefreshFrame = null;
        positionFloatingToolbar(editor.getSelected());
      });
    }

    function bindToolbarFrameScroll() {
      var frame = editor.Canvas.getFrameEl();
      var frameWindow = frame && frame.contentWindow;
      if (frameWindow === watchedFrameWindow) return;

      if (watchedFrameWindow) {
        watchedFrameWindow.removeEventListener(
          "scroll", scheduleToolbarRefresh,
        );
      }

      watchedFrameWindow = frameWindow;

      if (watchedFrameWindow) {
        watchedFrameWindow.addEventListener(
          "scroll", scheduleToolbarRefresh, { passive: true },
        );
      }

      scheduleToolbarRefresh();
    }

    window.addEventListener("resize", scheduleToolbarRefresh);
    document.querySelector(".builder-canvas").addEventListener(
      "scroll", scheduleToolbarRefresh, { passive: true },
    );

    editor.on("canvas:frame:load smm:page-loaded", bindToolbarFrameScroll);
    editor.on("component:update undo redo", scheduleToolbarRefresh);
    bindToolbarFrameScroll();

    editor.on("destroy", function () {
      window.removeEventListener("resize", scheduleToolbarRefresh);
      if (watchedFrameWindow) {
        watchedFrameWindow.removeEventListener(
          "scroll", scheduleToolbarRefresh,
        );
      }
      if (toolbarRefreshFrame !== null) {
        cancelAnimationFrame(toolbarRefreshFrame);
      }
    });

    // 5. Getting Started Checklist (#bldChecklist)
    var chkBox = document.getElementById("bldChecklist");
    var chkToggle = document.getElementById("bldChecklistToggle");
    var chkChevron = document.getElementById("bldChecklistChevron");
    var chkProgress = document.getElementById("bldChecklistProgress");

    function updateChecklistProgress() {
      if (!chkBox) return;
      var total = 0;
      var checked = 0;
      for (var i = 1; i <= 5; i++) {
        var chk = document.getElementById("chkStep" + i);
        if (!chk) continue;
        total++;
        if (chk.checked) checked++;
      }
      if (chkProgress) chkProgress.textContent = checked + "/" + total;
      // Round 3 / F6: mirror the progress on the Pages rail ring.
      var railRing = document.getElementById("bldRailProgress");
      if (railRing) {
        var pct = total ? Math.round((checked / total) * 100) : 0;
        railRing.style.setProperty("--bld-ring", String(pct));
        railRing.setAttribute(
          "data-done",
          checked === total && total > 0 ? "1" : "0",
        );
        var ringLabel =
          "Getting started: " + checked + " of " + total + " done";
        railRing.setAttribute("title", ringLabel);
        var ringSr = railRing.querySelector(".sr-only");
        if (ringSr) ringSr.textContent = ringLabel;
      }
      // Designer v2 (Phase 4.4): mirror the same steps on Studio Home.
      var homeDone = 0;
      $$("[data-home-step]").forEach(function (item) {
        var source = document.getElementById("chkStep" + item.getAttribute("data-home-step"));
        var done = !!(source && source.checked);
        if (done) homeDone++;
        item.classList.toggle("is-done", done);
      });
      var homeCount = document.getElementById("bldHomeSetupCount");
      if (homeCount) {
        homeCount.textContent = homeDone + " of " + $$("[data-home-step]").length;
      }
    }

    if (chkToggle && chkBox) {
      on(chkToggle, "click", function () {
        var isMin = chkBox.classList.toggle("is-minimized");
        if (chkChevron) {
          chkChevron.className = isMin ? "fa-solid fa-chevron-up" : "fa-solid fa-chevron-down";
        }
      });
    }

    function checkChecklistStep(stepNum) {
      var chk = document.getElementById("chkStep" + stepNum);
      if (chk && !chk.checked) {
        chk.checked = true;
        updateChecklistProgress();
      }
    }

    // Other modules (block adds, AI helper, saves) mark checklist progress too.
    window.checkChecklistStep = checkChecklistStep;

    updateChecklistProgress();

    // 6. Page Makeover Wizard (#bldMakeoverModal)
    var makeoverModal = document.getElementById("bldMakeoverModal");
    var makeoverMenu = document.getElementById("tbMakeoverMenu");
    var makeoverCancel = document.getElementById("bldMakeoverCancel");
    var makeoverApply = document.getElementById("bldMakeoverApply");

    function openMakeoverModal() {
      if (!makeoverModal) return;
      populateMakeoverTemplates();
      openBuilderModal(makeoverModal, makeoverApply);
    }

    // Ready-made page templates (Step 22 Action B): metadata-driven via the
    // readyMade flag from Step 10 instead of a category label, excluding
    // hidden/incompatible blocks. Repopulated on every modal opening and
    // page-policy change (no permanent data-ready freeze).
    function getStarterKitBlocksForPage(pageSlug) {
      var policy = BUILDER_BLOCK_POLICIES[pageSlug] || {
        visible_ids: [],
        advanced_ids: [],
      };
      var kit = [];
      editor.BlockManager.getAll().each(function (block) {
        if (block.get("readyMade") !== true) return;
        if (block.get("hidden")) return;
        var blockId = String(block.get("id") || "");
        var allowed =
          policy.visible_ids.indexOf(blockId) !== -1 ||
          policy.advanced_ids.indexOf(blockId) !== -1;
        if (!allowed) return;
        if (SectionLibrary.isRecommended(blockId, pageSlug)) {
          kit.push(block);
        }
      });
      return kit.slice(0, 3);
    }

    function populateMakeoverTemplates() {
      var select = document.getElementById("bldMakeoverTemplate");
      if (!select) return;
      var previous = String(select.value || "");
      var pageSlug = normalizePageSlug(activePage);
      var policy = BUILDER_BLOCK_POLICIES[pageSlug] || {
        visible_ids: [],
        advanced_ids: [],
      };
      var options = "";
      var kitBlocks = getStarterKitBlocksForPage(pageSlug);
      if (kitBlocks.length >= 2) {
        options +=
          '<option value="__starter_kit__">&#9733; Recommended page kit (' +
          kitBlocks.length +
          " matched sections)</option>";
      }
      editor.BlockManager.getAll().each(function (block) {
        if (block.get("readyMade") !== true) return;
        if (block.get("hidden")) return;
        var blockId = String(block.get("id") || "");
        var allowed =
          policy.visible_ids.indexOf(blockId) !== -1 ||
          policy.advanced_ids.indexOf(blockId) !== -1;
        if (!allowed) return;
        var label = String(block.get("label") || blockId)
          .replace(/<[^>]*>/g, " ")
          .replace(/\s+/g, " ")
          .trim();
        options +=
          '<option value="' +
          escapeHtml(blockId) +
          '">' +
          escapeHtml(label) +
          "</option>";
      });
      select.innerHTML =
        '<option value="">&#8212; keep my content &#8212;</option>' + options;
      if (previous && select.querySelector('option[value="' + previous + '"]')) {
        select.value = previous;
      } else {
        select.value = "";
      }
      var picker = document.getElementById("bldMakeoverTemplateRow");
      if (picker) picker.hidden = !options;
    }

    function applyReadyMadeTemplate() {
      var select = document.getElementById("bldMakeoverTemplate");
      var blockId = select ? String(select.value || "") : "";
      if (!blockId) {
        // "Keep my content" stays first and is a plain no-op.
        return;
      }
      var pageSlug = normalizePageSlug(activePage);
      var targetBlocks = [];
      if (blockId === "__starter_kit__") {
        targetBlocks = getStarterKitBlocksForPage(pageSlug);
        if (!targetBlocks.length) {
          toast("That ready-made layout is not available right now.", "warn", 3600);
          return;
        }
      } else {
        var singleBlock = editor.BlockManager.get(blockId);
        if (!singleBlock || singleBlock.get("hidden")) {
          toast("That ready-made layout is not available right now.", "warn", 3600);
          return;
        }
        targetBlocks = [singleBlock];
      }

      // Validate compatibility recursively BEFORE any removals.
      for (var bIdx = 0; bIdx < targetBlocks.length; bIdx += 1) {
        var compatibility = savedJsonForbiddenOnPage(
          targetBlocks[bIdx].get("content"),
          pageSlug,
        );
        if (compatibility.forbidden.length) {
          toast(
            "This ready-made layout is not compatible with this page (".concat(
              compatibility.forbidden.join(", "),
              ").",
            ),
            "warn",
            5200,
          );
          return;
        }
      }

      var modeRadio = document.querySelector(
        'input[name="mkTemplateMode"]:checked',
      );
      var mode = modeRadio ? modeRadio.value : "replace";

      function performApply() {
        // Snapshot the full canvas state first so any parsing/insertion
        // failure leaves the old content untouched.
        var snapshot = {
          components: snapshotComponentsDeep(editor.getComponents()),
          styles: snapshotStylesDeep(editor.getStyle()),
        };

        // Construct detached clones and validate before touching live wrapper.
        var stagedList = [];
        try {
          for (var sIdx = 0; sIdx < targetBlocks.length; sIdx += 1) {
            stagedList.push(
              JSON.parse(JSON.stringify(targetBlocks[sIdx].get("content"))),
            );
          }
        } catch (parseError) {
          toast("That ready-made layout could not be read.", "error", 4200);
          return false;
        }

        var wrapper = editor.DomComponents.getWrapper();
        var placement = currentInsertionPlacement();
        var section =
          placement && placement.section
            ? placement.section
            : firstEditableSection(wrapper);
        if (!section) {
          toast("This page has no editable section for new elements.", "warn", 4200);
          return false;
        }
        var registry = BUILDER_SECTIONS[pageSlug] || {};
        var sectionAttrs = section.getAttributes ? section.getAttributes() : {};
        var sectionKey = String(sectionAttrs["data-bld-key"] || "");
        if (!Object.prototype.hasOwnProperty.call(registry, sectionKey)) {
          toast("That page area cannot receive layouts right now.", "warn", 4200);
          return false;
        }
        var insertAt =
          placement && placement.section === section
            ? placement.at
            : section.components().length;
        var refComponent = section.components().at(insertAt) || null;

        var previousRoots = section
          .components()
          .models.filter(function (child) {
            var attrs = child.getAttributes ? child.getAttributes() : {};
            return attrs["data-bld-origin"] === "custom";
          });

        // Apply-mode insertions must respect the same saveable budget as a
        // single block add, otherwise the page only fails at save time.
        if (!ensureInsertionBudget(stagedList, mode === "replace" ? previousRoots : null)) {
          return false;
        }

        var restoreNeeded = false;
        var lastComponent = null;
        try {
          if (mode === "replace") {
            previousRoots.forEach(function (child) {
              child.remove();
            });
            insertAt = section.components().length;
            refComponent = null;
          }
          for (var cIdx = 0; cIdx < stagedList.length; cIdx += 1) {
            var added = section.components().add(stagedList[cIdx], {
              at: insertAt + cIdx,
            });
            var component = Array.isArray(added)
              ? added[0]
              : added && added.models
                ? added.models[0]
                : added;
            if (!component) {
              restoreNeeded = true;
              break;
            }
            syncInsertedElement(section, component, refComponent);
            ensureUniqueClone(component);
            markCustomComponentsRecursively(component);
            lastComponent = component;
          }
        } catch (insertError) {
          console.error("[builder] ready-made insert failed:", insertError);
          restoreNeeded = true;
        }
        if (!restoreNeeded && !lastComponent) restoreNeeded = true;

        if (!restoreNeeded && lastComponent) {
          editor.select(lastComponent);
          flashAddedComponent(lastComponent);
        }

        if (restoreNeeded) {
          var undo = editor.UndoManager;
          var wasTracking =
            typeof undo.isTracking === "function" ? undo.isTracking() : true;
          if (wasTracking) undo.stop();
          programmaticRestoreDepth += 1;
          try {
            safeSetComponents(snapshot.components);
            safeSetStyle(snapshot.styles);
          } finally {
            programmaticRestoreDepth -= 1;
            if (wasTracking) undo.start();
          }
          injectCanvasStyles();
          updateEmptyState();
          toast(
            "That layout could not be applied, so your previous content was kept.",
            "error",
            5200,
          );
          return false;
        }

        markDirty();
        return true;
      }

      function celebrate() {
        toast(
          I18N.t(
            "templates.replaced",
            "Ready-made page applied. Use Undo if you change your mind.",
          ),
          "success",
          8000,
          {
            label: "Undo",
            run: function () {
              editor.UndoManager.undo();
              refreshUndoRedo();
              toast(
                "Undone: the ready-made page was removed.",
                "success",
                2800,
              );
            },
          },
        );
      }

      if (mode === "replace") {
        confirmDialog({
          eye: "Ready-made page",
          title: "Replace this page's content?",
          body:
            "Your own sections on this page will be replaced with the ready-made layout. Undo is available afterwards.",
          okText: "Replace",
          cancelText: "Keep mine",
          danger: true,
        }).then(function (ok) {
          if (!ok) return;
          if (performApply()) celebrate();
        });
      } else if (performApply()) {
        celebrate();
      }
    }

    if (makeoverMenu) {
      on(makeoverMenu, "click", openMakeoverModal);
    }
    if (makeoverCancel) {
      on(makeoverCancel, "click", function () {
        closeBuilderModal(makeoverModal);
      });
    }

    $$(".bld-niche-card, .bld-palette-card, .bld-layout-card").forEach(function (card) {
      on(card, "click", function () {
        var group = card.parentElement;
        if (group) {
          group.querySelectorAll("label").forEach(function (c) { c.classList.remove("is-selected"); });
        }
        card.classList.add("is-selected");
        var radio = card.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
      });
    });

    var MAKEOVER_PALETTES = {
      gold: { primary: "#ffd700", secondary: "#1a1a2e", accent: "#10b981", bg: "#020204", surface: "#0a0a0a", text: "#e2e8f0", border: "#1e293b" },
      cyan: { primary: "#06b6d4", secondary: "#0f172a", accent: "#8b5cf6", bg: "#020617", surface: "#0f172a", text: "#f8fafc", border: "#1e293b" },
      purple: { primary: "#a855f7", secondary: "#18181b", accent: "#ec4899", bg: "#09090b", surface: "#18181b", text: "#fafafa", border: "#27272a" },
      emerald: { primary: "#10b981", secondary: "#064e3b", accent: "#84cc16", bg: "#022c22", surface: "#064e3b", text: "#ecfdf5", border: "#047857" }
    };

    if (makeoverApply) {
      on(makeoverApply, "click", function () {
        var palRadio = document.querySelector('input[name="mkPalette"]:checked');
        var palKey = palRadio ? palRadio.value : "gold";
        var pal = MAKEOVER_PALETTES[palKey] || MAKEOVER_PALETTES.gold;

        // Step 22 Action D: palette changes route through the same candidate
        // state as Brand editing. Nothing is published or saved from here;
        // the Brand drawer keeps showing this candidate and saving uses the
        // expected_checksum flow.
        var candidate = {
          "--smm-primary": pal.primary,
          "--smm-secondary": pal.secondary,
          "--smm-accent": pal.accent,
          "--smm-bg": pal.bg,
          "--smm-surface": pal.surface,
          "--smm-text": pal.text,
          "--smm-border": pal.border,
        };
        var nextVars = Object.assign(
          {},
          getBuilderColorVars(),
          candidate,
        );
        previewThemeColorVars = Object.assign(
          {},
          DEFAULT_THEME_COLORS,
          nextVars,
        );
        applyColorVarsToCanvas(previewThemeColorVars);
        colorPreviewActive = true;

        // Reflect the candidate in the Brand controls so opening Brand shows
        // the new colours instead of resetting them. The flag makes the
        // Brand drawer keep this unsaved candidate until it is saved,
        // published or explicitly discarded.
        brandState.localDirty = true;
        scheduleLocalCopy();
        setBuilderColorControls(previewThemeColorVars);
        [
          ["cssPrimary", pal.primary],
          ["cssSecondary", pal.secondary],
          ["cssAccent", pal.accent],
          ["cssBg", pal.bg],
          ["cssSurface", pal.surface],
          ["cssText", pal.text],
          ["cssBorder", pal.border],
        ].forEach(function (pair) {
          var el = document.getElementById(pair[0]);
          if (el) el.value = pair[1];
        });

        markDirty();
        closeBuilderModal(makeoverModal);
        toast(
          "Makeover applied. Open Brand and press Save colours to keep the new colours.",
          "success",
          3600,
        );
        applyReadyMadeTemplate();
      });
    }

    // 7. Go Live Review Modal (#bldGoLiveModal)
    var goLiveModal = document.getElementById("bldGoLiveModal");
    var goLiveCancel = document.getElementById("bldGoLiveCancel");
    var goLiveConfirm = document.getElementById("bldGoLiveConfirm");

    on(document.getElementById("bldGoLiveCompareRetry"), "click", function () {
      var selection = frozenManifest && frozenManifest.items;
      closeBuilderModal(goLiveModal);
      openGoLiveReview(selection);
    });
    if (goLiveCancel) {
      on(goLiveCancel, "click", function () {
        closeBuilderModal(goLiveModal);
      });
    }
    if (goLiveConfirm) {
      on(goLiveConfirm, "click", function () {
        if (goLiveConfirm.disabled) return;
        closeBuilderModal(goLiveModal);
        // Step 19 Action C: no pre-request checklist completion; the batch
        // marks Go live complete only after verified successes.
        if (!frozenManifest || !frozenManifest.items.length) {
          toast("Your saved changes are already live.", "info", 4200);
          return;
        }
        publishEverything(frozenManifest);
      });
    }

    // Round 3 / F7: celebration actions shown after the first go-live.
    var firstLiveModal = document.getElementById("bldFirstLiveModal");
    var firstLiveClose = document.getElementById("bldFirstLiveClose");
    if (firstLiveClose) {
      on(firstLiveClose, "click", function () {
        closeBuilderModal(firstLiveModal);
      });
    }
    on($("#bldFirstLiveView"), "click", function () {
      window.open(SITE_URL, "_blank", "noopener");
    });
    on($("#bldFirstLiveCopy"), "click", function () {
      var copyDone = function () {
        toast("Link copied. Share it with the world!", "success", 2600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(SITE_URL).then(copyDone, function () {
          window.prompt("Copy your site link:", SITE_URL);
        });
      } else {
        window.prompt("Copy your site link:", SITE_URL);
      }
    });

    // The mobile gate covers the editor and its toasts. Report failures
    // here as well so a blocked popup never looks like a dead button.
    on($("#tsReviewButton"), "click", function () {
      var previewTab = document.getElementById("tbPreviewTab");
      var feedback = $("#tsReviewStatus");
      if (!builderReady || !previewTab || previewTab.disabled) {
        if (feedback) feedback.textContent = guidedInitialLoadState === "error"
          ? "The draft could not load. Refresh this page to retry."
          : "The draft is still loading. Try again in a moment.";
        return;
      }
      if (feedback) feedback.textContent = "";
      previewTab.click();
    });

    // 8. AI Headline Helper (#bldAiPopover)
    var aiPopover = document.getElementById("bldAiPopover");
    var aiClose = document.getElementById("bldAiPopoverClose");
    var aiList = document.getElementById("bldAiSuggestionsList");
    var activeAiInput = null;

    var AI_COPY = {
      growth: [
        "Boost Your Social Presence in Minutes",
        "Instant Delivery • Real Followers & Engagement",
        "Skyrocket Your Reach with Premium SMM Services",
        "The #1 SMM Provider for Creators and Agencies",
        "Viral Growth Packages for Instagram & TikTok"
      ],
      trust: [
        "Trusted by Over 50,000+ Brands Worldwide",
        "Safe, Secure & Guaranteed Non-Drop Refill",
        "24/7 Dedicated Support & 99.9% Uptime SLA",
        "Enterprise-Grade Social Media Marketing Solutions",
        "100% Confidential with Money-Back Guarantee"
      ],
      wholesale: [
        "Direct API Provider with Unbeatable Wholesale Rates",
        "Bulk Order Processing at Lightning Speeds",
        "Automated Reseller API with Sub-Cent Pricing",
        "Scalable Infrastructure Handling 1M+ Orders Daily",
        "Wholesale SMM Services for High-Volume Resellers"
      ],
      cta: [
        "Get Started Today - Instant Setup",
        "Explore Services & Pricing",
        "Boost Your Account Now",
        "Deposit Funds & Order Instantly",
        "Join 50,000+ Happy Customers"
      ]
    };

    function renderAiSuggestions(tone) {
      if (!aiList) return;
      var items = AI_COPY[tone] || AI_COPY.growth;
      var html = "";
      items.forEach(function (text) {
        html += '<button type="button" class="bld-ai-suggestion-item">' +
          '<i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>' +
          '<span>' + escapeHtml(text) + '</span>' +
          '</button>';
      });
      aiList.innerHTML = html;

      aiList.querySelectorAll(".bld-ai-suggestion-item").forEach(function (btn) {
        on(btn, "click", function () {
          var chosen = btn.querySelector("span").textContent;
          if (activeAiInput) {
            activeAiInput.value = chosen;
            activeAiInput.dispatchEvent(new Event("input", { bubbles: true }));
            activeAiInput.dispatchEvent(new Event("change", { bubbles: true }));
          }
          if (aiPopover) aiPopover.hidden = true;
          toast("Idea applied. You can edit the text any time.", "success", 2200);
        });
      });
    }

    if (aiPopover) {
      var tabs = aiPopover.querySelectorAll("[data-ai-tone]");
      tabs.forEach(function (tBtn) {
        on(tBtn, "click", function () {
          tabs.forEach(function (b) { b.classList.remove("is-active"); });
          tBtn.classList.add("is-active");
          renderAiSuggestions(tBtn.getAttribute("data-ai-tone"));
        });
      });

      if (aiClose) {
        on(aiClose, "click", function () {
          aiPopover.hidden = true;
        });
      }
    }

    window.openAiHeadlineHelper = function (targetInput) {
      activeAiInput = targetInput;
      if (!aiPopover) return;
      aiPopover.hidden = false;
      renderAiSuggestions("growth");
      if (targetInput && targetInput.getBoundingClientRect) {
        var rect = targetInput.getBoundingClientRect();
        var popWidth = 320;
        var popLeft = Math.max(
          8,
          Math.min(rect.left, window.innerWidth - popWidth - 8),
        );
        var popTop = rect.bottom + 8;
        if (popTop + 300 > window.innerHeight) {
          popTop = Math.max(8, rect.top - 300);
        }
        aiPopover.style.left = Math.round(popLeft) + "px";
        aiPopover.style.top = Math.round(popTop) + "px";
      }
    };

    // 9. Device preview checklist trigger
    $$(".tb-device").forEach(function (dBtn) {
      on(dBtn, "click", function () {
        var dev = dBtn.getAttribute("data-device");
        if (dev === "Tablet" || dev === "Mobile") {
          checkChecklistStep(4);
        }
      });
    });
  }

  // Inspector pending-write flush bridge (Step 16). Returns {ok, reason}.
  var _wireInspectorFlush = null;
  function flushInspectorPending() {
    if (typeof _wireInspectorFlush === "function") {
      return _wireInspectorFlush();
    }
    return { ok: true };
  }

  function guidedOutlineRows() {
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper || !builderReady) return [];
    var selected = editor.getSelected();
    var rows = [];

    function containsSelection(model) {
      var cursor = selected;
      while (cursor && cursor !== wrapper) {
        if (cursor === model) return true;
        cursor = cursor.parent && cursor.parent();
      }
      return false;
    }

    // Sections added straight to the page (custom, no theme key) also belong
    // in the outline so owners can select and move them.
    var topLevel = wrapper.components();
    topLevel.each(function (top) {
      var topAttrs = top.getAttributes();
      if (topAttrs["data-bld-type"] !== "section" || topAttrs["data-bld-key"]) return;
      if (topAttrs["data-bld-origin"] !== "custom") return;
      var topIndex = topLevel.indexOf(top);
      var topDetails = SectionLibrary.detailsById(topAttrs["data-bld-block-id"] || "");
      rows.push({
        id: top.cid, model: top,
        label: String(topAttrs["data-bld-label"] || (topDetails && topDetails.label) || "Added section"),
        note: "Your addition", addition: true, depth: 0, selectable: true,
        selected: selected === top,
        canUp: topIndex > 0, canDown: topIndex < topLevel.length - 1
      });
    });
    wrapper.find('[data-bld-type="section"][data-bld-key]').forEach(function (section) {
      var attrs = section.getAttributes();
      var label = String(attrs["data-bld-label"] || attrs["data-bld-key"] || "Page section");
      rows.push({
        id: section.cid, model: section, label: label,
        note: "Section appearance", depth: 0, selectable: true,
        selected: selected === section, canUp: false, canDown: false
      });
      var children = section.components();
      children.each(function (child) {
        var childAttrs = child.getAttributes();
        var custom = childAttrs["data-bld-origin"] === "custom";
        var base = childAttrs["data-bld-origin"] === "base";
        if (!custom && !base) return;
        var details = custom && SectionLibrary.detailsById(childAttrs["data-bld-block-id"] || "");
        var childLabel = base ? "Managed page content" : String(
          childAttrs["data-bld-label"] || (details && details.label) ||
          (child.getName && child.getName()) || "Added section"
        );
        var index = children.indexOf(child);
        rows.push({
          id: child.cid, model: child, label: childLabel,
          note: base ? "Managed by your panel. Select the section above for appearance." : "Your addition",
          depth: 1, addition: custom, selectable: custom, selected: containsSelection(child),
          canUp: custom && index > 0,
          canDown: custom && index < children.length - 1
        });
      });
    });
    return rows;
  }

  function guidedWorkspaceBusy() {
    return _isLoading || isSaving || isPublishing || isAudienceSwitching ||
      document.body.classList.contains("builder-is-busy") || Boolean(versionPreview);
  }

  function selectGuidedOutlineRow(id) {
    if (!builderReady || guidedWorkspaceBusy()) return false;
    var flushed = flushInspectorPending();
    if (flushed && flushed.ok === false) {
      toast("Finish typing before choosing another section.", "info", 3000);
      return false;
    }
    var row = guidedOutlineRows().find(function (entry) { return entry.id === id; });
    if (!row || !row.selectable) return false;
    var wrapper = editor.DomComponents.getWrapper();
    if (!EditorInteractions.isAttachedTo(row.model, wrapper)) return false;
    editor.select(row.model);
    var element = row.model.getEl && row.model.getEl();
    if (element) element.scrollIntoView({ block: "nearest", inline: "nearest" });
    return true;
  }

  function moveGuidedOutlineRow(id, direction) {
    if (direction !== -1 && direction !== 1) return false;
    var row = guidedOutlineRows().find(function (entry) { return entry.id === id; });
    if (!row || !(direction === -1 ? row.canUp : row.canDown)) return false;
    if (!selectGuidedOutlineRow(id)) return false;
    moveSelectedComponent(direction);
    return true;
  }

  function openGuidedPages() {
    closeStudioHome();
    var rail = document.querySelector('#builderRail [data-rail-tab="pages"]');
    if (rail && !rail.disabled) rail.click();
  }

  function initializeGuidedWorkspace() {
    if (!isGuidedWorkspace() || !window.ThemeBuilderBeginnerWorkspace) return;
    var guided = window.ThemeBuilderBeginnerWorkspace;
    var shell = document.getElementById("builderShell");
    // One live region describes saving. Retain the original status DOM for
    // the editor's existing handlers and counters.
    statusEl.setAttribute("aria-live", "off");
    function setButtonLabel(id, value) {
      var button = document.getElementById(id);
      var label = button && button.querySelector("span");
      if (label) label.textContent = value;
    }
    setButtonLabel("tbSave", document.body.classList.contains("bld-easy") ? "Save" : "Save page privately");
    setButtonLabel("tbPublish", "Review & publish");
    var siteStyle = document.querySelector('#builderRail [data-rail-tab="brand"] span');
    if (siteStyle) siteStyle.textContent = "Site style";
    var publish = document.getElementById("tbPublish");
    if (publish && !publish.disabled) publish.title = "Review saved changes before publishing";
    var libraryTitle = document.querySelector("#bldContentLibrary .panel-title");
    if (libraryTitle && libraryTitle.firstChild) libraryTitle.firstChild.textContent = "Add a section ";
    var homePublish = document.querySelector('#bldWizard [data-goal="publish"]');
    if (homePublish) homePublish.textContent = "Review & publish";
    var styleSave = document.getElementById("bldColorApply");
    if (styleSave) styleSave.textContent = "Save site style privately";
    guided.mount(editor, {
      read: function () {
        return {
          ready: guidedInitialLoadState === "ready" && builderReady,
          bootFailed: guidedInitialLoadState === "error",
          busy: guidedWorkspaceBusy(), dirty: hasUnsavedWork(), brandDirty: hasGuidedBrandCandidate(),
          pendingCount: countUnpublishedChanges(),
          saveState: isPublishing ? "publishing" : statusEl.dataset.state,
          page: activePage, pageLabel: BUILDER_PAGES[activePage] || activePage,
          outline: guidedOutlineRows().map(function (row) {
            return {
              id: row.id, label: row.label, note: row.note, depth: row.depth,
              addition: !!row.addition, selectable: row.selectable, selected: row.selected,
              canUp: row.canUp, canDown: row.canDown
            };
          })
        };
      },
      select: selectGuidedOutlineRow,
      move: moveGuidedOutlineRow,
      openPages: openGuidedPages,
      openStyle: function () {
        var drawer = document.getElementById("bldColorDrawer");
        var button = document.getElementById("tbColorScheme");
        if (drawer && !drawer.classList.contains("is-open") && button && !button.disabled) button.click();
      },
      onChange: function (callback) {
        shell.addEventListener("builder:ui-state", callback);
        var observer = new MutationObserver(callback);
        observer.observe(statusEl, { attributes: true, childList: true, subtree: true, characterData: true });
        var pending = document.getElementById("tbPublishCount");
        if (pending) observer.observe(pending, { attributes: true, childList: true, subtree: true, characterData: true });
        observer.observe(document.body, { attributes: true, attributeFilter: ["class"] });
        var publishButton = document.getElementById("tbPublish");
        if (publishButton) observer.observe(publishButton, { attributes: true, attributeFilter: ["disabled"] });
        var drawer = document.getElementById("bldColorDrawer");
        if (drawer) {
          observer.observe(drawer, { attributes: true, subtree: true, attributeFilter: ["class"] });
          drawer.addEventListener("input", callback);
          drawer.addEventListener("change", callback);
          drawer.addEventListener("click", callback);
        }
        return function () {
          shell.removeEventListener("builder:ui-state", callback);
          observer.disconnect();
          if (drawer) {
            drawer.removeEventListener("input", callback);
            drawer.removeEventListener("change", callback);
            drawer.removeEventListener("click", callback);
          }
        };
      }
    });
    if (window.ThemeBuilderEasyStudio) {
      window.ThemeBuilderEasyStudio.mount(editor, {
        read: function () {
          return { pageLabel: BUILDER_PAGES[activePage] || activePage };
        },
        openPages: openGuidedPages,
        subscribe: function (callback) {
          shell.addEventListener("builder:ui-state", callback);
          return function () {
            shell.removeEventListener("builder:ui-state", callback);
          };
        }
      });
    }
    if (window.ThemeBuilderComfortKit) {
      window.ThemeBuilderComfortKit.mount(editor, {
        notify: function (message, kind) {
          toast(message, kind || "info", 4200);
        }
      });
    }
    // Explicit ?page deep links retain the existing drawer behavior. Normal
    // Studio Home entry opens Pages; Home's Edit a page action does too.
    if (!new URLSearchParams(window.location.search).has("page")) openGuidedPagesBehindHome();
    if (typeof window.refreshFriendlyInspector === "function") window.refreshFriendlyInspector();
    function openGuidedPagesBehindHome() {
      var wasHomeVisible = studioHomeEl && !studioHomeEl.hidden;
      openGuidedPages();
      if (wasHomeVisible) studioHomeEl.hidden = false;
    }
  }
  function initBuilder() {
    if (editorReady) return; // guard against double-init
    editorReady = true;
    clearTimeout(_readyFallback);

    mountManagers();
    if (window.initFriendlyInspector) {
      window.initFriendlyInspector(editor, {
        container: document.getElementById("friendlyInspector"),
        // Pending inspector writes flush through this bridge before page
        // switches, saves, publishes and uploads (Step 12/16).
        exposeControls: function (controls) {
          _wireInspectorFlush = controls.flushPending;
        },
        getCurrentPageGeneration: function () {
          return loadGeneration;
        },
        onChange: function () {
          markDirty();
        },
        updateBaseNodeGroup: updateBaseNodeGroup,
        getBaseNodeContent: readBaseNodeContent,
        setBaseNodeContent: writeBaseNodeContent,
        sectionStyles: {
          defaults: SECTION_STYLE_DEFAULTS,
          sanitize: sanitizeSectionStyles,
          merge: mergedSectionStyles,
          declarations: sectionStyleDeclarations,
          apply: applySectionStyleState,
        },
      });
    }
    setupTabs();
    setupBlockSearch();
    setupDevices();
    setupPageSelector();
    refreshUndoRedo();
    setupRedesignFeatures(editor);
    initializeGuidedWorkspace();
    loadPageStatusDots();

    // Load page content: saved layout first, then preview fallback
    // Note: injectCanvasStyles() is called after loadPageContent resolves below.
    var initialLoadPage = initialPage;
    editor.trigger("smm:page-changed", initialLoadPage);
    loadThemeColorSettings()
      .catch(function () {
        // Theme settings are optional; proceed with defaults if unavailable
        return null;
      })
      .then(function () {
        return loadPageContent(initialLoadPage, true);
      })
      .then(function () {
        _isLoading = false;
        guidedInitialLoadState = "ready";
        setStatus("idle");
        stateFor(initialLoadPage).dirty = false;
        offerLocalRecovery();
        notifyGuidedWorkspace();
        if (window.ThemeBuilderBoot) {
          window.ThemeBuilderBoot.markReady();
        }
        var loader = document.getElementById("canvasLoader");
        var loaderLabel = loader
          ? loader.querySelector(".bld-loader__label")
          : null;
        if (loader) {
          loader.hidden = true;
          loader.style.opacity = "";
          if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
        }
        // Round 3 / V9: the server-rendered skeleton hands over to the real
        // canvas as soon as the editor reports the page loaded.
        var canvasSkeleton = document.getElementById("canvasSkeleton");
        if (canvasSkeleton) canvasSkeleton.hidden = true;
        var wrapper = editor.DomComponents.getWrapper();
        if (wrapper) {
          // Setting a wrapper property emits component:update events across
          // the whole tree. This runs after _isLoading was cleared, so guard
          // it with isHydratingPreview to keep the dirty tracker from
          // marking the freshly loaded page as unsaved.
          isHydratingPreview = true;
          try {
            wrapper.set("droppable", false);
          } finally {
            isHydratingPreview = false;
          }
        }
        injectCanvasStyles();
        setTimeout(function () {
          // Re-applying saved section styles and canvas colours emits
          // component:update events. Those are not user edits; without this
          // guard a freshly loaded page with saved custom content flipped to
          // "Unsaved changes" a second after load and triggered the leave
          // guard plus a phantom autosave.
          isHydratingPreview = true;
          try {
            injectCanvasStyles();
            reapplyAllSectionStyles();
            updateEmptyState();
            updateCanvasScale();
            installSectionInsertLines();
            updateHiddenBlocksNote();
            // Re-apply canvas colors after setComponents and stylesheet injection.
            if (typeof _applyCanvasColors === "function") {
              _applyCanvasColors();
            }
            if (typeof window.__builderApplyCanvasBranding === "function") {
              window.__builderApplyCanvasBranding();
            }
          } finally {
            isHydratingPreview = false;
          }
          setTimeout(runPageNudges, 1200);
        }, 350);
        // First visit: introduce the editor with the welcome guide.
        try {
          if (
            window.localStorage.getItem("royalpanel.builder.welcome.v1") !==
            "1"
          ) {
            setTimeout(showWelcomeGuide, 600);
          }
        } catch (error) {
          // Storage is optional; skip the auto-guide when unavailable.
        }
      })
      .catch(function (err) {
        guidedInitialLoadState = "error";
        notifyGuidedWorkspace();
        if (window.ThemeBuilderBoot) {
          window.ThemeBuilderBoot.fail(
            err && err.message ? err.message : "Initial page load failed.",
          );
        }
        // Boot failure (audit Step 27/plan): no ready state means no Save or
        // Go live - both stay disabled until a reload succeeds.
        ["tbSave", "tbPublish"].forEach(function (id) {
          var control = document.getElementById(id);
          if (control) control.disabled = true;
        });
        console.warn("[builder] initBuilder loadPageContent failed:", err);
        _isLoading = false;
        setStatus("idle");
        var loader = document.getElementById("canvasLoader");
        var loaderLabel = loader
          ? loader.querySelector(".bld-loader__label")
          : null;
        if (loader) {
          loader.hidden = true;
          loader.style.opacity = "";
          if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
        }
        // Round 3 / V9: the server-rendered skeleton hands over to the real
        // canvas as soon as the editor reports the page loaded.
        var canvasSkeleton = document.getElementById("canvasSkeleton");
        if (canvasSkeleton) canvasSkeleton.hidden = true;
        setTimeout(function () {
          updateEmptyState();
        }, 300);
      });
  }

  var emptyStateTask = null;
  function scheduleEmptyState() {
    clearTimeout(emptyStateTask);
    emptyStateTask = setTimeout(function () {
      emptyStateTask = null;
      updateEmptyState();
    }, 100);
  }
  editor.on("component:mount", function (component) {
    if (!component || !component.getAttributes || !component.parent) return;
    var attrs = component.getAttributes();
    var parent = component.parent();
    if (parent && attrs["data-bld-origin"] === "custom" && attrs["data-bld-block-id"]) {
      syncInsertedElement(parent, component);
    }
  });
  editor.on("component:add", function (component) {
    if (!_isLoading && programmaticRestoreDepth === 0 && component && component.getAttributes) {
      if (!component.getAttributes()["data-bld-origin"]) component.addAttributes({ "data-bld-origin": "custom" });
      completeGuideStep("add");
    }
    scheduleEmptyState();
  });
  editor.on("component:remove", function () {
    // GrapesJS emits removal before it clears the model's parent reference.
    setTimeout(function () {
      var selected = editor.getSelected();
      var wrapper = editor.DomComponents.getWrapper();
      if (selected && !EditorInteractions.isAttachedTo(selected, wrapper)) {
        editor.select(null);
      }
    }, 0);
    scheduleEmptyState();
    setTimeout(refreshSelectionActions, 0);
  });

  // canvas styles are injected in the 'load' handler  no need for duplicate listener

  //  Back link with unsaved-changes guard
  on($("#tbBack"), "click", function (e) {
    if (!activeState().dirty) return; // allow navigation
    e.preventDefault();
    var href = e.currentTarget.getAttribute("href");
    confirmDialog({
      eye: "Unsaved changes",
      title: "Leave the builder?",
      body:
        "You have unsaved edits to <code>" +
        escapeHtml(THEME_NAME) +
        " - " +
        escapeHtml(currentPage()) +
        "</code>.",
      okText: I18N.t("leave.saveAndLeave", "Save & leave"),
      thirdText: I18N.t("leave.withoutSaving", "Leave without saving"),
      cancelText: I18N.t("leave.stay", "Stay here"),
    }).then(function (choice) {
      if (choice === true) {
        saveDraft({ silent: true, force: true })
          .then(function () {
            window.location.href = href;
          })
          .catch(function () {
            // saveDraft already reported the error; keep the user here.
          });
      } else if (choice === "third") {
        window.location.href = href;
      }
    });
  });

  // beforeunload guard: any page with unsaved edits, or an unsaved Brand
  // candidate, blocks leaving silently.
  function hasUnsavedWork() {
    if (brandState.localDirty) return true;
    return Object.keys(pageStates).some(function (slug) {
      return pageStates[slug].dirty === true;
    });
  }
  window.addEventListener("beforeunload", function (e) {
    if (hasUnsavedWork()) {
      e.preventDefault();
      e.returnValue = "";
      return "";
    }
  });

  //  Keyboard shortcuts
  // Canvas undo/redo ownership (Step 17): flush non-composing inspector
  // writes first; an unresolved composition delays the canvas operation.
  // After the operation the inspector drops its stale commit cache so an
  // old delayed control cannot write back the value undo just removed.
  function runCanvasHistory(kind) {
    bldTrack("undo.used", { kind: kind === "redo" ? "redo" : "undo" });
    var flush = flushInspectorPending();
    if (flush && flush.ok === false && flush.reason === "composing") {
      toast("Finish typing first.", "info", 3000);
      return;
    }
    if (kind === "redo") {
      editor.UndoManager.redo();
    } else {
      editor.UndoManager.undo();
    }
    editor.trigger("smm:canvas-history", {
      kind: kind,
      focusOutsideEditor: !(
        document.activeElement &&
        document.activeElement.closest &&
        document.activeElement.closest(
          'input,textarea,select,[contenteditable="true"],[contenteditable=""],[role="textbox"]',
        )
      ),
    });
    refreshUndoRedo();
  }

  function handleGlobalKeydown(e) {
    if (e.key === "Escape" && isSpotlightOpen()) {
      e.preventDefault();
      stopSpotlight();
      return;
    }
    // Modal handling (before editor shortcuts). The active modal is the
    // Step 38 stack top, not the last modal in document order.
    var openModal = activeModalElement();
    if (openModal) {
      if (e.key === "Escape") {
        e.preventDefault();
        if (openModal === modal) {
          closeModal(false);
        } else if (!isPublishing) {
          // An in-flight publish keeps its dialog locked deliberately.
          closeBuilderModal(openModal);
        }
        return;
      }
      trapModalTab(e, openModal);
      return;
    }
    if (studioHomeEl && !studioHomeEl.hidden && studioHomeEl.getClientRects().length) {
      trapModalTab(e, studioHomeEl);
      return;
    }

    var colorDrawer = document.getElementById("bldColorDrawer");
    if (
      e.key === "Escape" &&
      colorDrawer &&
      colorDrawer.classList.contains("is-open")
    ) {
      e.preventDefault();
      if (colorDrawer.inert) return;
      document.getElementById("bldColorDrawerClose").click();
      return;
    }
    if (colorDrawer && colorDrawer.classList.contains("is-open")) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === "s" && colorDrawer.contains(e.target)) {
        e.preventDefault();
        if (!colorDrawer.inert) document.getElementById("bldColorApply").click();
      }
      return;
    }

    // Determine if focus or event target is inside an editable field
    var target = e.target;
    var isTargetInput =
      target &&
      (target.tagName === "INPUT" ||
        target.tagName === "TEXTAREA" ||
        target.tagName === "SELECT" ||
        target.isContentEditable ||
        (EditorInteractions && EditorInteractions.isEditableTarget(target)));

    // Help modal  '?' key (only if no text field is focused)
    if (
      e.key === "?" &&
      !isTargetInput &&
      document.activeElement.tagName !== "INPUT" &&
      document.activeElement.tagName !== "TEXTAREA"
    ) {
      e.preventDefault();
      var sm = document.getElementById("bldShortcutsModal");
      var closeHelp = document.getElementById("bldShortcutsClose");
      if (sm) openBuilderModal(sm, closeHelp);
      return;
    }
    // Delete selected custom component. Backspace is always reserved for text.
    if (document.body.classList.contains("builder-is-busy")) return;
    if (e.key === "Escape" && document.body.classList.contains("is-preview-mode")) {
      e.preventDefault();
      var previewButton = document.getElementById("tbPreviewMode");
      if (previewButton) previewButton.click();
      return;
    }
    var meta = e.metaKey || e.ctrlKey;
    if (
      meta &&
      !e.shiftKey &&
      (e.key === "k" || e.key === "K") &&
      !isTargetInput
    ) {
      e.preventDefault();
      openCommandPalette();
      return;
    }

    // Native-edit guard (Step 17): inside text fields, Ctrl/Cmd+Z/Y/D belong
    // to the browser's own text history and must never reach the canvas.
    // isContentEditable covers inherited contenteditable ancestors.
    var nativeEdit = Boolean(
      (target && target.closest && target.closest(
        'input,textarea,select,[contenteditable="true"],[contenteditable=""],[role="textbox"]',
      )) ||
        (target && target.isContentEditable),
    );
    if (
      nativeEdit &&
      meta &&
      (e.key.toLowerCase() === "z" ||
        e.key.toLowerCase() === "y" ||
        e.key.toLowerCase() === "d")
    ) {
      return;
    }

    if (
      e.altKey &&
      (e.key === "ArrowUp" || e.key === "ArrowDown") &&
      !isTargetInput &&
      !_isRteActive
    ) {
      e.preventDefault();
      moveSelectedComponent(e.key === "ArrowUp" ? -1 : 1);
      return;
    }
    if (EditorInteractions.shouldDeleteSelectedComponent(e)) {
      e.preventDefault();
      deleteSelectedComponent();
      return;
    }
    if (meta && e.shiftKey && (e.key === "s" || e.key === "S")) {
      e.preventDefault();
      // Ctrl/Cmd+Shift+S: Publish (documented in help modal)
      var publishBtn = document.getElementById("tbPublish");
      if (publishBtn && !publishBtn.disabled) {
        publishBtn.click();
      }
    } else if (meta && !e.shiftKey && (e.key === "s" || e.key === "S")) {
      e.preventDefault();
      // A restore point is being previewed - never save the previewed old
      // version over the user's real draft (matches the disabled Save button).
      if (versionPreview) {
        toast(
          "You are previewing an older version. Return to your draft before saving.",
          "info",
          4200,
        );
        return;
      }
      // Flush pending inspector text first; a failed flush is reported once
      // instead of leaving an unhandled rejection.
      var saveFlush = flushInspectorPending();
      if (saveFlush && saveFlush.ok === false) {
        toast("Finish typing before saving.", "info", 3200);
      } else {
        var savePromise = saveDraft({ silent: false, force: true });
        if (savePromise && typeof savePromise.catch === "function") {
          savePromise.catch(function (saveError) {
            // The save path already shows one friendly message plus the retry
            // banner; do not stack a second toast on top of it.
            if (saveError && saveError.__builderHandled) return;
            toast(
              (saveError && saveError.message) ||
                "Your changes could not be saved. Try again.",
              "error",
              5200,
            );
          });
        }
      }
    } else if (meta && !e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      runCanvasHistory("undo");
    } else if (meta && e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      runCanvasHistory("redo");
    } else if (meta && !e.shiftKey && (e.key === "d" || e.key === "D")) {
      e.preventDefault();
      duplicateSelectedComponent();
    } else if (e.key === "Escape") {
      if (!isTargetInput && !_isRteActive) {
        var openMore = document.getElementById("tbMoreMenu");
        if (openMore && !openMore.hidden) {
          e.preventDefault();
          openMore.hidden = true;
          var moreButton = document.getElementById("tbMoreToggle");
          if (moreButton) {
            moreButton.setAttribute("aria-expanded", "false");
            moreButton.focus({ preventScroll: true });
          }
          return;
        }
        // Easy Studio: Escape clears the selection and never leaves the editor.
        if (document.body.classList.contains("bld-easy")) {
          if (editor.getSelected()) editor.select();
          return;
        }
        var backButton = document.getElementById("tbBack");
        if (backButton) backButton.click();
      }
    }
  }

  document.addEventListener("keydown", handleGlobalKeydown);

  //  Global Color Scheme Drawer
  //  Global Color Scheme Drawer (Transactional)
  var _applyCanvasColors = null;
  var refreshStyleControls = null;
  (function () {
    var drawerEl = document.getElementById("bldColorDrawer");
    var openBtn = document.getElementById("tbColorScheme");
    var closeBtn = document.getElementById("bldColorDrawerClose");
    var cancelBtn = document.getElementById("bldColorCancel");
    var applyBtn = document.getElementById("bldColorApply");
    var colorMap = {
      cssPrimary: "--smm-primary",
      cssSecondary: "--smm-secondary",
      cssAccent: "--smm-accent",
      cssSurface: "--smm-surface",
      cssBg: "--smm-bg",
      cssText: "--smm-text",
      cssBorder: "--smm-border",
    };

    if (!drawerEl || !openBtn) return;

    // Keep the drawer below the full, responsive toolbar. The toolbar can wrap
    // onto multiple rows, so the legacy fixed 52px offset could cover Save and
    // Publish on common laptop widths.
    function positionColorDrawer() {
      var toolbar = document.querySelector(".builder-topbar");
      if (!toolbar) return;
      drawerEl.style.setProperty(
        "--bld-color-drawer-top",
        Math.ceil(Math.max(0, toolbar.getBoundingClientRect().bottom)) + "px",
      );
    }

    window.addEventListener("resize", function () {
      if (!drawerEl.classList.contains("is-open")) return;
      window.requestAnimationFrame(positionColorDrawer);
    });
    // The top bar can change height without a window resize (for example when
    // the save summary text wraps). Follow it so the drawer never covers the toolbar.
    var topbarEl = document.querySelector(".builder-topbar");
    if (topbarEl && typeof window.ResizeObserver === "function") {
      new window.ResizeObserver(function () {
        if (drawerEl.classList.contains("is-open")) window.requestAnimationFrame(positionColorDrawer);
      }).observe(topbarEl);
    }

    // Ready-made looks: one click fills every colour, previewing live.
    var COLOR_PRESETS = {
      gold: {
        label: "Gold dark",
        vars: {
          "--smm-primary": "#ffd700",
          "--smm-secondary": "#1a1a2e",
          "--smm-accent": "#10b981",
          "--smm-surface": "#0a0a0a",
          "--smm-bg": "#020204",
          "--smm-text": "#e2e8f0",
          "--smm-border": "#1e293b",
        },
      },
      ocean: {
        label: "Ocean",
        vars: {
          "--smm-primary": "#06b6d4",
          "--smm-secondary": "#0f172a",
          "--smm-accent": "#8b5cf6",
          "--smm-surface": "#0f172a",
          "--smm-bg": "#020617",
          "--smm-text": "#f8fafc",
          "--smm-border": "#1e293b",
        },
      },
      midnight: {
        label: "Midnight",
        vars: {
          "--smm-primary": "#a855f7",
          "--smm-secondary": "#18181b",
          "--smm-accent": "#ec4899",
          "--smm-surface": "#18181b",
          "--smm-bg": "#09090b",
          "--smm-text": "#fafafa",
          "--smm-border": "#27272a",
        },
      },
      emerald: {
        label: "Emerald",
        vars: {
          "--smm-primary": "#10b981",
          "--smm-secondary": "#064e3b",
          "--smm-accent": "#84cc16",
          "--smm-surface": "#064e3b",
          "--smm-bg": "#022c22",
          "--smm-text": "#ecfdf5",
          "--smm-border": "#047857",
        },
      },
      sunset: {
        label: "Sunset",
        vars: {
          "--smm-primary": "#f97316",
          "--smm-secondary": "#292524",
          "--smm-accent": "#f43f5e",
          "--smm-surface": "#1c1917",
          "--smm-bg": "#0c0a09",
          "--smm-text": "#fafaf9",
          "--smm-border": "#44403c",
        },
      },
      royal: {
        label: "Royal blue",
        vars: {
          "--smm-primary": "#6366f1",
          "--smm-secondary": "#1e1b4b",
          "--smm-accent": "#22d3ee",
          "--smm-surface": "#1e1b4b",
          "--smm-bg": "#0c0a2a",
          "--smm-text": "#eef2ff",
          "--smm-border": "#312e81",
        },
      },
      rose: {
        label: "Rose",
        vars: {
          "--smm-primary": "#f43f5e",
          "--smm-secondary": "#27272a",
          "--smm-accent": "#fb7185",
          "--smm-surface": "#1c1917",
          "--smm-bg": "#0c0a0b",
          "--smm-text": "#fff1f2",
          "--smm-border": "#3f3f46",
        },
      },
      clean: {
        label: "Clean white",
        vars: {
          "--smm-primary": "#2563eb",
          "--smm-secondary": "#e2e8f0",
          "--smm-accent": "#0ea5e9",
          "--smm-surface": "#f8fafc",
          "--smm-bg": "#ffffff",
          "--smm-text": "#0f172a",
          "--smm-border": "#cbd5e1",
        },
      },
      sky: {
        label: "Soft sky",
        vars: {
          "--smm-primary": "#0369a1",
          "--smm-secondary": "#e0f2fe",
          "--smm-accent": "#f59e0b",
          "--smm-surface": "#f1f5f9",
          "--smm-bg": "#f8fbff",
          "--smm-text": "#1e293b",
          "--smm-border": "#bae6fd",
        },
      },
      slate: {
        label: "Slate",
        vars: {
          "--smm-primary": "#94a3b8",
          "--smm-secondary": "#1e293b",
          "--smm-accent": "#38bdf8",
          "--smm-surface": "#0f172a",
          "--smm-bg": "#020617",
          "--smm-text": "#e2e8f0",
          "--smm-border": "#334155",
        },
      },
    };

    function relativeLuminance(hex) {
      var value = String(hex || "").replace("#", "");
      if (value.length !== 6) return null;
      var parts = [0, 2, 4].map(function (offset) {
        var channel = parseInt(value.slice(offset, offset + 2), 16) / 255;
        return channel <= 0.03928
          ? channel / 12.92
          : Math.pow((channel + 0.055) / 1.055, 2.4);
      });
      return 0.2126 * parts[0] + 0.7152 * parts[1] + 0.0722 * parts[2];
    }

    function readabilityRatio(a, b) {
      var l1 = relativeLuminance(a);
      var l2 = relativeLuminance(b);
      if (l1 === null || l2 === null) return null;
      var hi = Math.max(l1, l2);
      var lo = Math.min(l1, l2);
      return (hi + 0.05) / (lo + 0.05);
    }

    function updateColorReadability() {
      var readEl = document.getElementById("bldColorReadability");
      if (!readEl) return;
      var vars = getBuilderColorVars();
      var text = vars["--smm-text"] || "#e2e8f0";
      var bg = vars["--smm-bg"] || "#020204";
      var surface = vars["--smm-surface"] || "#0a0a0a";
      var bgRatio = readabilityRatio(text, bg);
      var cardRatio = readabilityRatio(text, surface);
      var readable = Math.min(bgRatio, cardRatio) >= 4.5;
      readEl.className = "bld-color-readability" + (readable ? "" : " is-warn");
      readEl.textContent = (readable ? "Text contrast passes" : "Text contrast needs attention") +
        " · Page " + bgRatio.toFixed(2) + ":1 · Cards " + cardRatio.toFixed(2) + ":1. Target 4.5:1.";
    }

    var presetsHost = document.getElementById("bldColorPresets");
    if (presetsHost) {
      Object.keys(COLOR_PRESETS).forEach(function (key) {
        var preset = COLOR_PRESETS[key];
        var button = document.createElement("button");
        button.type = "button";
        button.className = "bld-color-preset";
        button.setAttribute("data-preset", key);
        button.title = preset.label;
        button.setAttribute("aria-label", "Colour preset: " + preset.label);
        ["--smm-primary", "--smm-secondary", "--smm-accent"].forEach(
          function (varName) {
            var swatch = document.createElement("span");
            swatch.style.background = preset.vars[varName];
            button.appendChild(swatch);
          },
        );
        on(button, "click", function () {
          Object.keys(preset.vars).forEach(function (varName) {
            var input = document.querySelector(
              '[data-color-var="' + varName + '"]',
            );
            if (input) input.value = preset.vars[varName];
          });
          applyLookPreview();
          toast(
            preset.label + " applied to the preview.",
            "info",
            3400,
          );
        });
        presetsHost.appendChild(button);
      });
    }

    // Designer v2 Look kit (Phase 2.2): three questions derive the full palette.
    // Every value still goes into the same seven colour inputs, so Save and
    // Make colours live keep working unchanged.
    var LOOK_BASES = {
      light: {
        "--smm-bg": "#ffffff",
        "--smm-surface": "#f8fafc",
        "--smm-text": "#0f172a",
        "--smm-border": "#cbd5e1",
        "--smm-secondary": "#1e293b",
      },
      dark: {
        "--smm-bg": "#020204",
        "--smm-surface": "#0a0a0a",
        "--smm-text": "#e2e8f0",
        "--smm-border": "#1e293b",
        "--smm-secondary": "#1a1a2e",
      },
    };
    var lookMainInput = document.getElementById("bldLookMain");
    var lookAccentInput = document.getElementById("bldLookAccent");
    var lookBgButtons = $$("[data-look-bg]");

    function setLookColor(varName, value) {
      var input = document.querySelector('[data-color-var="' + varName + '"]');
      if (input) input.value = value;
    }

    function currentLookBackground() {
      var lum = relativeLuminance(getBuilderColorVars()["--smm-bg"] || "#ffffff");
      return lum !== null && lum < 0.2 ? "dark" : "light";
    }

    function syncLookControls() {
      var vars = getBuilderColorVars();
      if (presetsHost) presetsHost.querySelectorAll("[data-preset]").forEach(function (button) {
        var palette = COLOR_PRESETS[button.dataset.preset].vars;
        var match = Object.keys(palette).every(function (key) { return palette[key] === vars[key]; });
        button.setAttribute("aria-pressed", String(match));
      });
      $$("#bldStudioHome [data-kit]").forEach(function (button) {
        var preset = COLOR_PRESETS[button.dataset.kit];
        if (!preset) return;
        var matches = Object.keys(preset.vars).every(function (key) {
          return preset.vars[key] === String(vars[key]).toLowerCase();
        });
        button.setAttribute("aria-pressed", String(matches));
      });
      if (!lookMainInput || !lookAccentInput) return;
      lookMainInput.value = vars["--smm-primary"];
      lookAccentInput.value = vars["--smm-accent"];
      var mode = currentLookBackground();
      lookBgButtons.forEach(function (button) {
        var active = button.getAttribute("data-look-bg") === mode;
        button.classList.toggle("is-active", active);
        button.setAttribute("aria-pressed", active ? "true" : "false");
      });
    }

    // Use the actual editor palette for the home thumbnails, including the
    // background and accent colours, so they always match the saved result.
    $$("#bldStudioHome [data-kit]").forEach(function (button) {
      var preset = COLOR_PRESETS[button.dataset.kit];
      if (!preset) return;
      ["primary", "accent", "surface", "bg", "text"].forEach(function (key) {
        button.style.setProperty("--kit-" + key, preset.vars["--smm-" + key]);
      });
    });
    refreshStyleControls = function () {
      syncLookControls();
      updateColorReadability();
    };

    function trackStylePreview() {
      previewThemeColorVars = getBuilderColorVars();
      brandState.localDirty = styleDiffersFromSaved(previewThemeColorVars);
      if (brandState.localDirty) scheduleLocalCopy();
      else clearLocalCopy("@style");
      colorPreviewActive = true;
      notifyGuidedWorkspace();
      updateStudioHome();
    }

    function applyLookPreview() {
      clearTimeout(_colorApplyTimer);
      trackStylePreview();
      syncLookControls();
      applyColorVarsToCanvas(previewThemeColorVars);
      updateColorReadability();
    }

    lookBgButtons.forEach(function (button) {
      on(button, "click", function () {
        var mode = button.getAttribute("data-look-bg") === "dark" ? "dark" : "light";
        var base = LOOK_BASES[mode];
        Object.keys(base).forEach(function (varName) {
          setLookColor(varName, base[varName]);
        });
        applyLookPreview();
      });
    });
    on(lookMainInput, "input", function () {
      setLookColor("--smm-primary", lookMainInput.value);
      applyLookPreview();
    });
    on(lookAccentInput, "input", function () {
      setLookColor("--smm-accent", lookAccentInput.value);
      applyLookPreview();
    });

    // "Fix it for me": move text to the dark or light end of the palette
    // only when the current text fails 4.5:1 on the background or cards.
    on(document.getElementById("bldLookFix"), "click", function () {
      var vars = getBuilderColorVars();
      var worst = Math.min(
        readabilityRatio(vars["--smm-text"], vars["--smm-bg"]) || 21,
        readabilityRatio(vars["--smm-text"], vars["--smm-surface"]) || 21,
      );
      if (worst >= 4.5) {
        toast("Your text is already easy to read.", "info", 3200);
        return;
      }
      function minimumContrast(colour) {
        return Math.min(readabilityRatio(colour, vars["--smm-bg"]), readabilityRatio(colour, vars["--smm-surface"]));
      }
      var fixed = minimumContrast("#000000") >= minimumContrast("#ffffff") ? "#000000" : "#ffffff";
      if (minimumContrast(fixed) > worst) {
        setLookColor("--smm-text", fixed);
        applyLookPreview();
      }
      if (minimumContrast(fixed) < 4.5) {
        toast("Bring the page and card backgrounds closer in brightness, then check again.", "info", 5000);
      } else {
        toast("Text now meets the contrast target on the page and cards.", "success", 4200);
      }
    });

    // Font pairing + button style preview live, exactly like a preset colour.
    var fontHost = document.getElementById("bldFontPairing");
    if (fontHost) {
      fontHost.querySelectorAll(".bld-font-card").forEach(function (card) {
        on(card, "click", function () {
          var wasActive = card.classList.contains("is-active");
          var choices = getBuilderColorVars();
          choices.font_pairing = wasActive ? "" : card.dataset.pair;
          setBrandStyleControls(choices);
          applyLookPreview();
          toast(
            wasActive
              ? I18N.t(
                  "brand.fontCleared",
                  "Font pairing removed - your theme fonts are back.",
                )
              : I18N.t(
                  "brand.fontApplied",
                  "Font pairing applied. Save your site style to keep it.",
                ),
            "info",
            3200,
          );
        });
      });
    }
    var btnStyleHost = document.getElementById("bldButtonStyle");
    if (btnStyleHost) {
      btnStyleHost
        .querySelectorAll("button[data-style]")
        .forEach(function (button) {
          on(button, "click", function () {
            var wasActive = button.classList.contains("is-active");
            var choices = getBuilderColorVars();
            choices.button_style = wasActive ? "" : button.dataset.style;
            setBrandStyleControls(choices);
            applyLookPreview();
            toast(
              I18N.t(
                "brand.buttonApplied",
                "Button style applied. Save your site style to keep it.",
              ),
              "info",
              3200,
            );
          });
        });
    }

    // Private uploads are saved independently of the colour controls.
    var brandingState = { logo: "", favicon: "" };
    var brandingStatus = document.getElementById("bldBrandingStatus");

    function brandingSrc(value) {
      value = String(value || "");
      if (!value) return "";
      if (/^https?:/i.test(value)) return value;
      return SITE_URL.replace(/\/+$/, "") + "/" + value.replace(/^\/+/, "");
    }

    function renderBranding() {
      var logoPreview = document.getElementById("bldLogoPreview");
      var faviconPreview = document.getElementById("bldFaviconPreview");
      var logoSrc = brandingSrc(brandingState.logo);
      var faviconSrc = brandingSrc(brandingState.favicon);
      if (logoPreview) {
        logoPreview.hidden = !logoSrc;
        if (logoSrc) logoPreview.src = logoSrc;
      }
      if (faviconPreview) {
        faviconPreview.hidden = !faviconSrc;
        if (faviconSrc) faviconPreview.src = faviconSrc;
      }
    }

    var originalLogoSources = new WeakMap();
    var clearLogoPreview = false;
    function applyCanvasBranding() {
      var logoSrc = brandingSrc(brandingState.logo);
      var frameDoc =
        editor.Canvas && editor.Canvas.getDocument
          ? editor.Canvas.getDocument()
          : null;
      if (!frameDoc) return;
      frameDoc.querySelectorAll('[data-bld-node="header.logo"], [data-bld-node="header.public-logo"]').forEach(function (link) {
        var img = link.querySelector("img");
        var fallback = link.querySelector("span");
        if (img && !img.dataset.builderLogoPreview) {
          img.hidden = clearLogoPreview;
          if (fallback) fallback.hidden = !clearLogoPreview;
        }
        if (!img && !logoSrc) return;
        if (!img) {
          img = frameDoc.createElement("img");
          img.dataset.builderLogoPreview = "true";
          img.className = link.dataset.bldNode === "header.logo" ? "logo-lg" : "nonauth-header__logo-img";
          img.alt = fallback ? fallback.textContent.trim() : "Site logo";
          link.appendChild(img);
        }
        if (img.dataset.builderLogoPreview) {
          if (fallback) fallback.hidden = !!logoSrc;
          if (!logoSrc) { img.remove(); return; }
        }
        if (!originalLogoSources.has(img)) originalLogoSources.set(img, img.getAttribute("src"));
        var src = logoSrc || originalLogoSources.get(img);
        if (src === null) img.removeAttribute("src");
        else img.setAttribute("src", src);
      });
    }

    function uploadBranding(field) {
      var pickInput = document.getElementById(
        field === "logo" ? "bldLogoInput" : "bldFaviconInput",
      );
      var pickedFile = pickInput && pickInput.files && pickInput.files[0];
      if (!pickedFile) return;
      // Fail fast with a friendly message instead of letting the server
      // reject the request as a raw 413 (which shows no useful feedback).
      if (pickedFile.size > 4 * 1024 * 1024) {
        if (pickInput) pickInput.value = "";
        if (brandingStatus) {
          brandingStatus.textContent =
            (field === "logo" ? "Logo" : "Favicon") +
            " is larger than 4 MB. Pick a smaller image.";
        }
        toast(
          (field === "logo" ? "Logo" : "Favicon") +
            " is larger than 4 MB. Pick a smaller image.",
          "warn",
          6000,
        );
        return;
      }
      // Designer v2: no live change happens, so no confirmation is needed.
      if (isDesignerV2() && BRAND_IMAGE_DRAFTS) {
        performBrandingUpload(field);
        return;
      }
      confirmDialog({
        eye: "Brand",
        title: "Change your live " + (field === "logo" ? "logo" : "favicon") + "?",
        body:
          "This updates your public website right away. It does not wait for Go live.",
        okText: "Yes, update the live site",
        cancelText: "Cancel",
      }).then(function (ok) {
        if (!ok) {
          pickInput.value = "";
          return;
        }
        performBrandingUpload(field);
      });
    }

    function performBrandingUpload(field) {
      var input = document.getElementById(
        field === "logo" ? "bldLogoInput" : "bldFaviconInput",
      );
      var file = input && input.files && input.files[0];
      if (!file || brandState.busy) return;
      setStyleBusy(true);
      var form = new FormData();
      form.append(field, file, file.name || field + ".png");
      // Designer v2 (Phase 2.1): the image is a private change until Publish.
      if (isDesignerV2() && BRAND_IMAGE_DRAFTS) form.append("mode", "draft");
      if (brandState.styleRevision) form.append("expected_style_revision", brandState.styleRevision);
      if (brandingStatus) brandingStatus.textContent = "Uploading " + field + "...";
      // requestBuilderJson retries once after a CSRF rotation and reports an
      // expired session as such instead of a JSON parse error.
      requestBuilderJson(getEndpoints(activePage).saveBranding, {
        method: "POST",
        headers: { "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        body: form,
      })
        .then(function (payload) {
          if (payload.draft) {
            // Designer v2: show the pending image; the live site is untouched.
            if (payload.draft_checksum) brandState.draftChecksum = payload.draft_checksum;
            brandState.styleRevision = payload.style_revision;
            if (brandState.localDirty) scheduleLocalCopy();
            setBrandDraftPending(true);
          }
          if (payload.branding) window.__builderApplyBrandingState(payload.branding, payload.branding_draft);
          if (brandingStatus) {
            brandingStatus.textContent = payload.draft
              ? "Saved as a private change. It goes live when you Publish."
              : field === "logo"
                ? I18N.t("brand.logoUpdated", "Logo updated on your live site.")
                : I18N.t(
                    "brand.faviconUpdated",
                    "Favicon updated on your live site.",
                  );
          }
        })
        .catch(function (error) {
          var uploadMessage =
            (error && error.message) ||
            "The upload failed. Try again in a moment.";
          if (brandingStatus) brandingStatus.textContent = uploadMessage;
          if (reportStyleConflict(error)) return;
          toast(uploadMessage, "error", 6000);
        })
        .finally(function () {
          setStyleBusy(false);
          if (input) input.value = "";
        });
    }

    on(document.getElementById("bldLogoInput"), "change", function () {
      uploadBranding("logo");
    });
    on(document.getElementById("bldFaviconInput"), "change", function () {
      uploadBranding("favicon");
    });

    window.__builderApplyBrandingState = function (branding, draft) {
      clearLogoPreview = !!(draft && draft.logo === "");
      brandingState.logo = String(draft && draft.logo != null ? draft.logo : branding.logo || "");
      brandingState.favicon = String(draft && draft.favicon != null ? draft.favicon : branding.favicon || "");
      brandState.images = Object.assign({}, brandingState);
      renderBranding();
      applyCanvasBranding();
    };
    window.__builderApplyCanvasBranding = applyCanvasBranding;

    var styleOpener = null;
    function setStyleBusy(busy) {
      brandState.busy = busy;
      drawerEl.inert = busy;
      drawerEl.setAttribute("aria-busy", String(busy));
      updateStudioHome();
      notifyGuidedWorkspace();
    }

    function closeColorDrawer() {
      if (!drawerEl.classList.contains("is-open")) return;
      drawerEl.classList.remove("is-open");
      var brandTab = $('#builderRail [data-rail-tab="brand"]');
      if (brandTab && brandTab.classList.contains("is-active")) {
        brandTab.classList.remove("is-active");
        brandTab.removeAttribute("aria-current");
        var pageNav = $("#bldPageNavigator");
        var previousTab = $('#builderRail [data-rail-tab="' + (pageNav && !pageNav.hidden ? "pages" : "add") + '"]');
        if (previousTab) {
          previousTab.classList.add("is-active");
          previousTab.setAttribute("aria-current", "page");
        }
      }
      if (studioHomeEl && !studioHomeEl.hidden) return;
      var target = styleOpener && styleOpener.getClientRects().length ? styleOpener :
        document.querySelector('#builderRail [data-rail-tab="brand"]');
      if (target) target.focus({ preventScroll: true });
    }

    // Open: initialize preview from committed state. An unsaved candidate
    // (Makeover palette) is kept instead of being reset.
    on(openBtn, "click", function () {
      if (drawerEl.inert) return;
      if (guidedInitialLoadState !== "ready" || isPublishing) {
        toast("Wait for the editor to finish loading before changing site style.", "info");
        return;
      }
      if (!brandState.loaded) {
        setStyleBusy(true);
        loadThemeColorSettings().then(function () {
          setStyleBusy(false);
          openBtn.click();
        }).catch(function () {
          setStyleBusy(false);
          toast("Could not load your saved site style. Try opening it again.", "error");
        });
        return;
      }
      if (drawerEl.classList.contains("is-open")) {
        closeColorDrawer();
        return;
      }

      if (!brandState.localDirty) {
        previewThemeColorVars = Object.assign({}, committedThemeColorVars);
        setBuilderColorControls(previewThemeColorVars);
        setBrandStyleControls(previewThemeColorVars);
      }
      styleOpener = document.activeElement;
      colorPreviewActive = true;
      positionColorDrawer();
      drawerEl.classList.add("is-open");
      syncLookControls();
      updateColorReadability();
      closeBtn.focus({ preventScroll: true });
    });

    // Cancel: restore committed state
    function cancelColorPreview() {
      clearLocalCopy("@style");
      clearTimeout(_colorApplyTimer);
      brandState.localDirty = false;
      colorPreviewActive = false;
      previewThemeColorVars = Object.assign({}, committedThemeColorVars);
      setBuilderColorControls(committedThemeColorVars);
      setBrandStyleControls(committedThemeColorVars);
      refreshStyleControls();
      applyColorVarsToCanvas(committedThemeColorVars);
      updateStudioHome();
      notifyGuidedWorkspace();
    }

    on(closeBtn, "click", function () {
      closeColorDrawer();
    });
    if (cancelBtn) {
      on(cancelBtn, "click", function () {
        cancelColorPreview();
        closeColorDrawer();
      });
    }

    // Real-time color preview on input change
    var _colorApplyTimer = null;
    Object.keys(colorMap).forEach(function (inputId) {
      var el = document.getElementById(inputId);
      if (el) {
        on(el, "input", function () {
          clearTimeout(_colorApplyTimer);
          trackStylePreview();
          syncLookControls();
          updateColorReadability();
          _colorApplyTimer = setTimeout(function () {
            applyColorVarsToCanvas(previewThemeColorVars);
          }, 300);
        });
      }
    });

    // Apply: save privately (does NOT affect the live site until Make colours live is pressed)
    on(applyBtn, "click", function () {
      var candidate = getBuilderColorVars();
      if (drawerEl.inert) return;
      clearTimeout(_colorApplyTimer);
      setStyleBusy(true);
      applyBtn.disabled = true;
      saveThemeColorSettings(candidate)
        .then(function (response) {
          committedThemeColorVars = Object.assign({}, candidate);
          previewThemeColorVars = Object.assign({}, candidate);
          colorPreviewActive = false;
          brandState.localDirty = false;
          applyColorVarsToCanvas(candidate);
          closeColorDrawer();
          setBrandDraftPending(response.has_unpublished_changes !== false);
          toast(isGuidedWorkspace() ? "Site style saved privately. Choose Review & publish when you are ready." : "Colours saved privately. Press \u2018Make colours live\u2019 when you are ready.", "info", 5000);
        })
        .catch(function (error) {
          if (reportStyleConflict(error)) return;
          toast(
            (error && error.message ? error.message + " " : "") +
              "Your colours could not be saved. Please try again.",
            "error",
          );
          // Keep the editable preview available for retry.
        })
        .finally(function () {
          applyBtn.disabled = false;
          setStyleBusy(false);
          if (drawerEl.classList.contains("is-open")) applyBtn.focus();
        });
    });

    function reportStyleConflict(error) {
      var conflict = error && (error.code === "DRAFT_CONFLICT" || error.code === "DRAFT_CHANGED");
      if (!conflict) return false;
      toast("The site style changed in another window. Reloading replaces your unsaved style edits.", "error", 12000, {
        label: "Reload latest",
        run: function () {
          if (brandState.busy) return;
          setStyleBusy(true);
          loadThemeColorSettings().then(function () {
            if (brandingStatus) brandingStatus.textContent = "";
          }).catch(function () {
            toast("The latest site style could not be loaded.", "error");
          }).finally(function () { setStyleBusy(false); });
        },
      });
      return true;
    }

    // Publish: save draft then promote to published
    var publishColorsBtn = document.getElementById("bldColorPublish");
    if (publishColorsBtn) {
      on(publishColorsBtn, "click", function () {
        if (isGuidedWorkspace()) {
          openGoLiveReview();
          return;
        }
        var candidate = getBuilderColorVars();
        if (brandState.busy) return;
        setStyleBusy(true);
        publishColorsBtn.disabled = true;
        saveThemeColorSettings(candidate)
          .then(function (saveRes) {
            committedThemeColorVars = Object.assign({}, candidate);
            brandState.localDirty = false;
            setBrandDraftPending(saveRes.has_unpublished_changes !== false);
            var checksum = saveRes && saveRes.checksum ? saveRes.checksum : null;
            if (!checksum) {
              throw new Error("Server did not return a color settings checksum.");
            }
            return requestBuilderJson(getEndpoints(activePage).themeSettingsPublish, {
              method: "POST",
              headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": CSRF,
              },
              credentials: "same-origin",
              body: JSON.stringify({ expected_checksum: checksum, expected_style_revision: brandState.styleRevision }),
            });
          })
          .then(function (response) {
            brandState.styleRevision = response.style_revision;
            committedThemeColorVars = Object.assign({}, candidate);
            previewThemeColorVars = Object.assign({}, candidate);
            colorPreviewActive = false;
            brandState.localDirty = false;
            applyColorVarsToCanvas(candidate);
            closeColorDrawer();
            setBrandDraftPending(false);
            toast("Your colours are now live.", "success", 4500);
          })
          .catch(function (err) {
            if (reportStyleConflict(err)) return;
            toast(
              (err && err.message ? err.message : "Your colours could not go live.") +
                " Press Save colours first, then try again.",
              "error",
              6000,
            );
          })
          .finally(function () {
            setStyleBusy(false);
            publishColorsBtn.disabled = false;
          });
      });
    }

    // Revert Draft: delete the saved colour draft and restore live colours
    var revertColorsBtn = document.getElementById("bldColorRevert");
    if (revertColorsBtn) {
      on(revertColorsBtn, "click", function () {
        if (brandState.busy || !_brandDraftPending) return;
        confirmDialog({
          eye: "Site style",
          title: "Discard the saved site style?",
          body: "This removes the private colours, fonts, button styles and any pending logo or favicon. Unsaved style edits will also be lost. Your live website and page layouts stay unchanged.",
          okText: "Discard draft",
          cancelText: "Keep draft",
          danger: true,
        }).then(function (confirmed) {
          if (confirmed) discardStyleDraft();
        });
      });

      function discardStyleDraft() {
        clearTimeout(_colorApplyTimer);
        setStyleBusy(true);
        revertColorsBtn.disabled = true;
        requestBuilderJson(getEndpoints(activePage).themeSettingsRevert, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({
            expected_checksum: brandState.draftChecksum,
            expected_style_revision: brandState.styleRevision,
          }),
        })
          .then(function (res) {
            var data = res && res.data ? res.data : {};
            var vars =
              data.color_vars && typeof data.color_vars === "object"
                ? data.color_vars
                : {};
            brandState.localDirty = false;
            brandState.draftChecksum = null;
            clearLocalCopy("@style");
            brandState.styleRevision = res.style_revision;
            applyLoadedColorVars(vars);
            if (data.branding) window.__builderApplyBrandingState(data.branding);
            if (brandingStatus) brandingStatus.textContent = "";
            closeColorDrawer();
            setBrandDraftPending(false);
            toast(
              "Site style draft discarded. The preview now shows your live style.",
              "success",
              4500,
            );
          })
          .catch(function (err) {
            if (reportStyleConflict(err)) return;
            toast(
              err && err.message
                ? err.message
                : "Could not revert your colour changes.",
              "error",
              6000,
            );
          })
          .finally(function () {
            setStyleBusy(false);
            revertColorsBtn.disabled = false;
            if (drawerEl.classList.contains("is-open")) revertColorsBtn.focus();
          });
      }
    }

    // Expose cancelColorPreview globally
    window.cancelColorPreview = cancelColorPreview;

    // _applyCanvasColors reads the correct vars depending on preview state
    _applyCanvasColors = function () {
      applyColorVarsToCanvas(
        colorPreviewActive ? previewThemeColorVars : committedThemeColorVars,
      );
    };
  })();

  //  HTML Import Modal
  (function () {
    var importModal = document.getElementById("bldImportModal");
    var importCode = document.getElementById("bldImportCode");
    var importConfirm = document.getElementById("bldImportConfirm");
    var importCancel = document.getElementById("bldImportCancel");
    var openImportBtn = document.getElementById("tbImportHtml");
    if (!importModal) return;

    function selectedBuilderSection() {
      var component = editor.getSelected();
      while (component) {
        var attrs = component.getAttributes ? component.getAttributes() : {};
        if (attrs["data-bld-type"] === "section" && attrs["data-bld-key"]) {
          return component;
        }
        component = component.parent && component.parent();
      }
      return null;
    }

    on(openImportBtn, "click", function () {
      var activeTab = document.querySelector(".panel-tab.is-active");
      if (!activeTab || activeTab.dataset.tab !== "advanced") {
        toast(
          "Open Advanced and select a page section before importing HTML.",
          "warn",
          5000,
        );
        return;
      }

      if (!selectedBuilderSection()) {
        toast(
          "Select the highlighted section that should receive the HTML.",
          "warn",
          5000,
        );
        return;
      }

      importCode.value = "";
      openBuilderModal(importModal, importCode);
    });

    on(importCancel, "click", function () {
      closeBuilderModal(importModal);
    });
    on(importModal, "click", function (e) {
      if (e.target === importModal) closeBuilderModal(importModal);
    });

    on(importConfirm, "click", function () {
      var html = importCode.value.trim();
      var section = selectedBuilderSection();

      if (!html) {
        toast("Nothing to import.", "warn");
        return;
      }
      if (!section) {
        toast("The target section is no longer selected.", "error", 5000);
        return;
      }

      section.components().add({
        type: "smm-custom-html",
        tagName: "div",
        attributes: {
          "data-gjs-type": "smm-custom-html",
          "data-bld-origin": "custom",
          "data-bld-block-id": "smm-custom-html",
          "data-bld-advanced-only": "1",
        },
        components: html,
      });

      markDirty();
      toast(
        "HTML added to the selected section. Save to run validation.",
        "success",
      );
      closeBuilderModal(importModal);
    });
  })();

  //  Server-validated export
  on(document.getElementById("tbExport"), "click", function () {
    saveDraft({ silent: true, force: false })
      .then(function (saveResponse) {
        var page = saveResponse.page || normalizePageSlug(currentPage());
        return requestBuilderJson(getEndpoints(page).export, {
          method: "GET",
          credentials: "same-origin",
        });
      })
      .then(function (exportData) {
        if (!exportData || !exportData.success) {
          toast(
            exportData && exportData.message
              ? exportData.message
              : "Export failed.",
            "error",
            5000,
          );
          return;
        }
        var blob = new Blob([JSON.stringify(exportData, null, 2)], {
          type: "application/json;charset=utf-8",
        });
        var url = URL.createObjectURL(blob);
        var link = document.createElement("a");
        link.href = url;
        link.download =
          THEME_NAME + "-" + currentPage() + "-builder-export.json";
        link.click();
        URL.revokeObjectURL(url);
        toast("Exported server-validated layout.", "success");
      })
      .catch(handleBuilderRequestError);
  });

  //  Shortcuts modal close
  (function () {
    var sm = document.getElementById("bldShortcutsModal");
    var closeBtn = document.getElementById("bldShortcutsClose");
    if (!sm) return;
    on(closeBtn, "click", function () {
      closeBuilderModal(sm);
    });
    on(sm, "click", function (e) {
      if (e.target === sm) closeBuilderModal(sm);
    });
  })();

  //  Canvas Dark Mode Toggle
  (function () {
    var darkBtn = document.getElementById("tbDarkCanvas");
    var isDark = false;
    if (!darkBtn) return;
    on(darkBtn, "click", function () {
      isDark = !isDark;
      darkBtn.setAttribute("aria-pressed", isDark ? "true" : "false");
      var frame = editor.Canvas.getFrameEl();
      if (!frame || !frame.contentDocument) return;
      var doc = frame.contentDocument;
      var styleId = "bld-canvas-dark";
      var existing = doc.getElementById(styleId);
      if (isDark) {
        if (!existing) {
          var s = doc.createElement("style");
          s.id = styleId;
          s.textContent =
            "html,body{background:#1a1a2e!important;color:#e2e8f0!important;} .gjs-selected{outline-color:#f59e0b!important}";
          doc.head.appendChild(s);
        }
        toast("Canvas dark mode ON", "info", 1800);
      } else {
        if (existing) existing.remove();
        toast("Canvas dark mode OFF", "info", 1800);
      }
    });
  })();

  //  Grid Overlay Toggle
  (function () {
    var gridBtn = document.getElementById("tbGridOverlay");
    var gridOn = false;
    if (!gridBtn) return;
    on(gridBtn, "click", function () {
      gridOn = !gridOn;
      gridBtn.classList.toggle("is-active", gridOn);
      gridBtn.setAttribute("aria-pressed", gridOn ? "true" : "false");
      var frame = editor.Canvas.getFrameEl();
      if (!frame || !frame.contentDocument) return;
      var doc = frame.contentDocument;
      var styleId = "bld-grid-overlay";
      var existing = doc.getElementById(styleId);
      if (gridOn) {
        if (!existing) {
          var s = doc.createElement("style");
          s.id = styleId;
          // 12-column overlay using repeating gradient
          s.textContent =
            'body::before{content:"";position:fixed;top:0;left:0;right:0;bottom:0;pointer-events:none;z-index:99999;background:repeating-linear-gradient(90deg,rgba(99,102,241,0.06) 0,rgba(99,102,241,0.06) calc(8.333% - 8px),transparent calc(8.333% - 8px),transparent 8.333%);border-left:1px solid rgba(99,102,241,0.15);border-right:1px solid rgba(99,102,241,0.15);}';
          doc.head.appendChild(s);
        }
      } else {
        if (existing) existing.remove();
      }
    });
  })();
})();
