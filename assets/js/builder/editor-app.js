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
  var BaseNodeUtils = window.ThemeBuilderBaseNodeUtils;
  var EditorInteractions = window.ThemeBuilderEditorInteractions;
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
  var pageStates = Object.create(null);

  function stateFor(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug);
    if (!pageStates[pageSlug]) {
      pageStates[pageSlug] = {
        dirty: false,
        savedChecksum: null,
        loadedChecksum: null,
        loadedStatus: null,
        lastSavedAt: null,
        autoSaveDueAt: null,
        revision: 0,
        savePromise: Promise.resolve(),
        previewMode: "auth",
      };
    }
    return pageStates[pageSlug];
  }

  function activeState() {
    return stateFor(activePage);
  }

  var initialPage = normalizePageSlug(bootstrap.initialPage || "dashboard");
  var activePage = normalizePageSlug(bootstrap.initialPage || "dashboard");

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

  function currentPage() {
    var el = document.getElementById("tbPageSelect");
    return normalizePageSlug(el && el.value ? el.value : initialPage);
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
      return fetch(getEndpoints(activePage).uploadImage, {
        method: "POST",
        headers: { "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        body: form,
      }).then(function (response) {
        return response.json().then(function (payload) {
          if (
            !response.ok ||
            !payload ||
            payload.success !== true ||
            !payload.url
          ) {
            throw new Error(
              (payload && payload.message) ||
                I18N.t(
                  "upload.failed",
                  "The picture could not be uploaded. Try again in a moment.",
                ),
            );
          }
          return payload.url;
        });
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
  function toast(msg, kind, ttl, action) {
    kind = kind || "info";
    ttl = ttl || 3200;
    var icons = {
      success: "fa-circle-check",
      warn: "fa-triangle-exclamation",
      error: "fa-circle-xmark",
      info: "fa-circle-info",
    };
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
  }

  // -- "Not live yet" counter on the Go live button -----
  var _serverDraftPages = {};
  var _brandDraftPending = false;

  function countUnpublishedChanges() {
    var counted = {};
    var total = 0;
    Object.keys(pageStates).forEach(function (slug) {
      var st = pageStates[slug];
      if (st.dirty || st.loadedStatus === "draft") {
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
  }

  function setBrandDraftPending(value) {
    _brandDraftPending = value === true;
    updateGoLiveCounter();
  }

  function updatePageStateBadge(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug || activePage);
    updateGoLiveCounter();
    if (pageSlug !== activePage) return;
    var badge = document.getElementById("tbPageState");
    if (!badge) return;
    var state = stateFor(pageSlug);
    var value = state.dirty
      ? "unsaved"
      : state.loadedStatus === "draft"
        ? "draft"
        : "live";
    var labels = { unsaved: "Unsaved", draft: "Draft", live: "Live" };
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

  function closeBuilderModal(element) {
    if (!element) return;
    element.classList.remove("is-open");
    element.setAttribute("aria-hidden", "true");
    var focusReturn = element._bldFocusReturn;
    if (focusReturn && typeof focusReturn.focus === "function") {
      focusReturn.focus();
    }
    element._bldFocusReturn = null;
  }

  function openBuilderModal(element, initialFocus) {
    if (!element) return;
    element._bldFocusReturn = document.activeElement;
    element.classList.add("is-open");
    element.setAttribute("aria-hidden", "false");
    if (initialFocus && typeof initialFocus.focus === "function") {
      setTimeout(function () {
        initialFocus.focus();
      }, 0);
    }
  }

  function trapModalTab(event, element) {
    if (
      event.key !== "Tab" ||
      !element ||
      !element.classList.contains("is-open")
    ) {
      return;
    }
    var focusable = Array.prototype.slice.call(
      element.querySelectorAll(
        'button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex="0"]',
      ),
    );
    if (!focusable.length) return;
    var first = focusable[0];
    var last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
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
      openBuilderModal(modal, modalOk);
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
    var welcome = document.getElementById("bldWelcomeModal");
    var start = document.getElementById("bldWelcomeStart");
    if (!welcome || !start) return;

    openBuilderModal(welcome, start);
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

    if (window.innerWidth < 1100) {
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
      try {
        window.localStorage.setItem("royalpanel.builder.welcome.v1", "1");
      } catch (error) {
        // Storage is optional; the guide still closes for this session.
      }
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
    var lightBtn = document.getElementById("tbLightChrome");
    var bigOn = false;
    var lightOn = false;
    try {
      bigOn = window.localStorage.getItem("royalpanel.builder.bigtext") === "1";
      lightOn =
        window.localStorage.getItem("royalpanel.builder.lightchrome") === "1";
    } catch (error) {
      // Storage is optional.
    }
    function sync() {
      document.body.classList.toggle("bld-text-large", bigOn);
      document.body.classList.toggle("bld-chrome-light", lightOn);
      if (biggerBtn) biggerBtn.setAttribute("aria-pressed", bigOn ? "true" : "false");
      if (lightBtn) lightBtn.setAttribute("aria-pressed", lightOn ? "true" : "false");
    }
    sync();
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
    on(lightBtn, "click", function () {
      lightOn = !lightOn;
      try {
        window.localStorage.setItem(
          "royalpanel.builder.lightchrome",
          lightOn ? "1" : "0",
        );
      } catch (error) {}
      sync();
      toast(
        I18N.t(
          lightOn ? "chrome.lightOn" : "chrome.lightOff",
          lightOn ? "Light editor theme on." : "Light editor theme off.",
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
    showOffsets: true,
    noticeOnUnload: false,

    // Layers panel: drag-sorting is allowed only for custom blocks — a layer
    // row renders its move handle only when the component has draggable: true,
    // which component:mount grants to custom blocks alone (see smm-blocks.js).
    layerManager: { sortable: true },

    storageManager: false,

    deviceManager: {
      devices: [
        { name: "Desktop", width: "1920px", widthMedia: "1920px" },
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

    undoManager: { maximumStackLength: 200 },

    plugins: pluginList,
    pluginsOpts: {
      smmBlocksPlugin: {
        blockPolicies: BUILDER_BLOCK_POLICIES,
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
          var attrs = component.getAttributes ? component.getAttributes() : {};
          var instance = attrs["data-bld-instance"];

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

          return instance;
        },
        allowedProps: bootstrap.builderAllowedProps || [],
      },
    },
  });

  // Editor readiness guard
  var editorReady = false;
  var _activePreviewMode = "auth";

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
  editor.on("load", function () {
    var canvasDoc = editor.Canvas.getDocument();
    if (!canvasDoc) return;
    installInertCanvasGuards(canvasDoc);
    canvasDoc.addEventListener(
      "click",
      function (e) {
        if (
          e.target === canvasDoc.body ||
          e.target === canvasDoc.documentElement
        )
          return;
        var el = e.target;
        // Walk up from the clicked DOM element to find the nearest GrapesJS component
        var deepest = null;
        while (el && el !== canvasDoc.body) {
          // Fallback: check if GrapesJS has a component for this element
          var gjsId = el.getAttribute && el.getAttribute("data-gjs-id");
          if (gjsId) {
            var byId = editor.DomComponents.getById(gjsId);
            if (byId) {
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
    versionPreview = null;
    var banner = document.getElementById("bldVersionPreviewBanner");
    if (banner) banner.hidden = true;
    setPreviewPaused(false);
    if (loadDraft) {
      loadPageContent(activePage, true).then(function () {
        toast(
          I18N.t("version.backToDraft", "Back on your current draft."),
          "info",
          2600,
        );
      });
    }
  }

  function restoreVersionToDraft(selectedVersion) {
    return new Promise(function (resolve, reject) {
      setBuilderBusy(true);
      var page = normalizePageSlug(currentPage());
      var restorePayload = { version: selectedVersion };
      var restoreState = stateFor(page);
      if (restoreState.savedChecksum) {
        restorePayload.expected_checksum = restoreState.savedChecksum;
      }
      requestBuilderJson(getEndpoints(page).restoreVersion, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": CSRF,
        },
        credentials: "same-origin",
        body: JSON.stringify(restorePayload),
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
              "Restore point {version} restored to your draft. Press Go live to make it public.",
              { version: selectedVersion },
            ),
            "success",
            4000,
          );
          resolve(loadPageContent(page, false));
        })
        .catch(function (error) {
          handleBuilderRequestError(error);
          reject(error);
        })
        .finally(function () {
          setBuilderBusy(false);
          toggleAudienceSelect();
        });
    });
  }

  function previewRestorePoint(versionNumber) {
    var page = normalizePageSlug(currentPage());
    // Quietly save current work first so previewing can never lose it.
    saveDraft({ silent: true, force: true })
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
          resetEditorForPageLoad();
          _activePreviewMode =
            preview.previewMode === "guest" ? "guest" : "auth";
          buildBaseSections(page, preview.html);
          applyLoadedLayoutResponse(
            {
              data: {
                layout: response.layout,
                status: "published",
                checksum: null,
              },
            },
            page,
          );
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
          showVersionPreviewBanner(versionNumber);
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
          "</strong> will replace your current draft for this page. The live site only changes when you press Go live.",
        okText: "Restore to draft",
        cancelText: "Keep previewing",
      }).then(function (ok) {
        if (ok) restoreVersionToDraft(chosen);
      });
    });
  })();

  // loadFromServer() removed - use loadPageContent() instead

  // Load rendered HTML preview from the server for the current page
  function loadPreviewHtml(pageSlug, signal) {
    pageSlug = normalizePageSlug(pageSlug || currentPage());
    var url = getEndpoints(pageSlug).preview;
    var audienceEl = document.getElementById("tbPreviewAudience");
    if (audienceEl && pageSlug === "header") {
      url += "&audience=" + encodeURIComponent(audienceEl.value);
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

  function writeBaseNodeContent(component, value) {
    var text = String(value || "");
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
    var currentText = el.textContent || "";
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
      copy.selectors = Array.isArray(copy.selectors) ? copy.selectors : [];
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
    applyBaseOverrides(layout["base-overrides"] || {});
    if (Array.isArray(layout["gjs-styles"])) {
      safeSetStyle(layout["gjs-styles"]);
    }
    // Section styles go LAST: safeSetStyle() replaces the global stylesheet
    // (editor.setStyle) and wipes composed component rules applied before it
    // (verified live: state survived, rendering did not).
    applySectionStyles(layout.sections || {});

    if (originalSchema < 6) {
      toast(
        "Legacy layout loaded. Save Draft to migrate it to the current schema.",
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
    var undo = editor.UndoManager;
    undo.stop();
    safeSetStyle([]);
    hideBuilderErrorPanel();
    undo.clear();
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
    editor.trigger("smm:page-loaded");
  }

  // Load page content into the canvas: first try saved layout, then preview
  function loadPageContent(pageSlug, silent) {
    pageSlug = normalizePageSlug(pageSlug || currentPage());
    var generation = ++loadGeneration;

    if (activeLoadController) {
      activeLoadController.abort();
    }
    activeLoadController = new AbortController();
    var signal = activeLoadController.signal;

    _isLoading = true;

    return Promise.all([
      loadPreviewHtml(pageSlug, signal),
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
      var newPage = select.value;
      // Always bail out if the user re-selects the same page (no reload needed)
      if (newPage === activePage) return;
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
          danger: true,
        }).then(function (ok) {
          if (!ok) {
            select.value = activePage;
            return;
          }
          switchToPage(newPage);
        });
      } else {
        switchToPage(newPage);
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

    function switchToPage(pageSlug) {
      pageSlug = normalizePageSlug(pageSlug);
      var previousPage = activePage;
      var previousSelectValue = select.value;

      // Leaving a restore-point preview silently returns to the draft.
      if (versionPreview) {
        exitVersionPreview(false);
      }

      // Cancel color preview before changing pages
      if (typeof window.cancelColorPreview === "function") {
        window.cancelColorPreview();
      }

      // Clear pending auto-save to prevent saving stale/empty content for new page
      if (_autoSaveTimer) {
        clearTimeout(_autoSaveTimer);
        _autoSaveTimer = null;
      }
      stateFor(pageSlug).dirty = false;
      setStatus("saving"); // show activity
      var loader = document.getElementById("canvasLoader");
      var loaderLabel = loader
        ? loader.querySelector(".bld-loader__label")
        : null;
      if (loader) loader.hidden = false;
      if (loaderLabel)
        loaderLabel.textContent =
          "Loading " + (BUILDER_PAGES[pageSlug] || pageSlug) + "\u2026";

      // Apply block restrictions for this page BEFORE loading content
      editor.trigger("smm:page-changed", pageSlug);

      _isLoading = true;
      loadPageContent(pageSlug, true)
        .then(function () {
          select.value = pageSlug;
          activePage = pageSlug;
          replaceBuilderPageInUrl(pageSlug);
          toggleAudienceSelect();
          updatePageStateBadge(pageSlug);
          updateLastSaveTime();
          // Inject styles immediately, then again after GrapesJS finishes rendering
          injectCanvasStyles();
          setTimeout(function () {
            injectCanvasStyles();
          }, 350);
          updateEmptyState();
          _isLoading = false;
          setStatus("idle");
          stateFor(pageSlug).dirty = false;
          if (loader) {
            loader.style.opacity = "0";
            if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
            setTimeout(function () {
              loader.hidden = true;
              loader.style.opacity = "";
            }, 280);
          }
          setTimeout(updateCanvasScale, 300);
          if (typeof window.__builderApplyCanvasBranding === "function") {
            setTimeout(window.__builderApplyCanvasBranding, 420);
          }
          setTimeout(runPageNudges, 1400);
        })
        .catch(function (err) {
          console.error(
            '[builder] switchToPage failed for "' + pageSlug + '":',
            err,
          );
          select.value = previousSelectValue || previousPage;
          activePage = previousPage;
          replaceBuilderPageInUrl(previousPage);
          toggleAudienceSelect();
          updatePageStateBadge(previousPage);
          updateLastSaveTime();
          editor.trigger("smm:page-changed", previousPage);
          return loadPageContent(previousPage, true)
            .then(function () {
              injectCanvasStyles();
              updateEmptyState();
              toast(
                "That page could not be opened, so the previous page was restored.",
                "warn",
                4500,
              );
            })
            .catch(function (restoreError) {
              showBuilderErrorPanel(
                "Page load failed",
                (err.message || "Unknown page load error") +
                  "\nRestore failed: " +
                  (restoreError.message || "Unknown restore error"),
              );
            })
            .finally(function () {
              _isLoading = false;
              setStatus(activeState().dirty ? "dirty" : "idle");
              updatePageStateBadge(previousPage);
              updateLastSaveTime();
              if (loader) {
                loader.style.opacity = "0";
                if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
                setTimeout(function () {
                  loader.hidden = true;
                  loader.style.opacity = "";
                }, 280);
              }
              setTimeout(updateCanvasScale, 300);
            });
        });
    }
  }

  // -- Header audience preview toggle --
  var audienceSelect = document.getElementById("tbPreviewAudience");
  function toggleAudienceSelect() {
    if (!audienceSelect) return;

    var isHeader = activePage === "header";
    audienceSelect.hidden = !isHeader;
    audienceSelect.disabled = !isHeader;
    audienceSelect.style.display = isHeader ? "inline-block" : "none";
  }
  toggleAudienceSelect();

  var previousAudience = audienceSelect ? audienceSelect.value : "";

  if (audienceSelect) {
    on(audienceSelect, "change", function () {
      if (activePage !== "header") {
        return;
      }
      var nextAudience = audienceSelect.value;
      if (nextAudience === previousAudience) {
        return;
      }
      if (stateFor("header").dirty) {
        confirmDialog({
          eye: "Unsaved changes",
          title: "Switch header audience?",
          body:
            "You have unsaved changes on the header. Switching the audience preview now will discard them.",
          okText: "Discard & switch",
          cancelText: "Stay here",
          danger: true,
        }).then(function (ok) {
          if (!ok) {
            audienceSelect.value = previousAudience;
            return;
          }
          reloadHeaderAudience(nextAudience);
        });
        return;
      }
      reloadHeaderAudience(nextAudience);
    });
  }

  function reloadHeaderAudience(nextAudience) {
    loadPageContent("header", false)
      .then(function () {
        previousAudience = nextAudience;
        injectCanvasStyles();
        updateEmptyState();
      })
      .catch(function (error) {
        console.error("[builder] Header audience reload failed:", error);
        audienceSelect.value = previousAudience;
        toast("Could not switch the header audience preview.", "error", 5000);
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
        card.classList.toggle(
          "is-active",
          card.getAttribute("data-pair") === pairing,
        );
      });
    }
    var styleHost = document.getElementById("bldButtonStyle");
    if (styleHost) {
      var buttonStyle = String(vars.button_style || "");
      styleHost.querySelectorAll("button[data-style]").forEach(function (button) {
        button.classList.toggle(
          "is-active",
          button.getAttribute("data-style") === buttonStyle,
        );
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
    committedThemeColorVars = Object.assign(
      {},
      DEFAULT_THEME_COLORS,
      vars && typeof vars === "object" ? vars : {},
    );
    previewThemeColorVars = Object.assign({}, committedThemeColorVars);
    colorPreviewActive = false;
    setBuilderColorControls(committedThemeColorVars);
    setBrandStyleControls(committedThemeColorVars);
    applyColorVarsToCanvas(committedThemeColorVars);
  }

  function loadThemeColorSettings() {
    return requestBuilderJson(getEndpoints(currentPage()).themeSettingsLoad, {
      method: "GET",
      credentials: "same-origin",
    }).then(function (response) {
      resetBuilderColorControlsToDefaults();
      applyLoadedColorVars(response.color_vars || {});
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
      body: JSON.stringify({ color_vars: vars }),
    });
  }

  var isRetryingCsrf = false;
  function requestBuilderJson(url, options) {
    return fetch(url, options || {}).then(function (response) {
      var contentType = (
        response.headers.get("content-type") || ""
      ).toLowerCase();

      if (contentType.indexOf("application/json") === -1) {
        throw new Error(
          "Builder endpoint returned " +
            (contentType || "an unknown content type") +
            " instead of JSON. Your admin session may have expired.",
        );
      }

      return response.json().then(function (payload) {
        if (
          response.status === 401 ||
          (payload && payload.code === "AUTH_EXPIRED")
        ) {
          var authError = new Error(
            payload.message || "Admin session expired.",
          );
          authError.code = "AUTH_EXPIRED";
          throw authError;
        }

        // Catch CSRF failure, auto-refresh token and retry the request once
        if (
          payload &&
          payload.success === false &&
          payload.message &&
          payload.message.indexOf("CSRF") !== -1
        ) {
          if (!isRetryingCsrf) {
            isRetryingCsrf = true;
            return refreshCsrfToken().then(function (refreshed) {
              isRetryingCsrf = false;
              if (refreshed) {
                // Shallow-copy options to avoid mutating the caller's reference.
                // JSON.parse(JSON.stringify(...)) would strip undefined/non-serializable
                // properties (e.g. body on GET requests).
                var src = options || {};
                var retryOptions = {
                  method: src.method,
                  credentials: src.credentials,
                  signal: src.signal || null,
                };
                retryOptions.headers = {};
                if (src.headers) {
                  Object.keys(src.headers).forEach(function (k) {
                    retryOptions.headers[k] = src.headers[k];
                  });
                }
                retryOptions.headers["X-CSRF-Token"] = CSRF;
                if (typeof src.body === "string") {
                  try {
                    var parsedBody = JSON.parse(src.body);
                    if (parsedBody && parsedBody._csrf !== undefined) {
                      parsedBody._csrf = CSRF;
                      retryOptions.body = JSON.stringify(parsedBody);
                    } else {
                      retryOptions.body = src.body;
                    }
                  } catch (e) {
                    retryOptions.body = src.body;
                  }
                }
                // Retry request with cloned options
                return requestBuilderJson(url, retryOptions);
              }
              var requestError = new Error(payload.message);
              requestError.code = "CSRF_INVALID";
              throw requestError;
            });
          }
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
          throw requestError;
        }

        return payload;
      });
    });
  }

  function handleBuilderRequestError(error) {
    setStatus("error");
    hideBuilderErrorPanel();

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
    var rawMessage = error && error.message ? String(error.message) : "";
    var isConflict =
      (error && error.code === "CHECKSUM_MISMATCH") ||
      rawMessage.indexOf("checksum") !== -1;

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
    if (raw.indexOf("checksum") !== -1 || code === "CHECKSUM_MISMATCH") {
      return "This page was changed somewhere else since you opened it. Reload the page to see the newest version, then redo your change.";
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

    wrapper.find("[data-bld-node]").forEach(function (component) {
      var attrs = component.getAttributes();
      var nodeId = attrs["data-bld-node"];
      var section = currentSectionKey(component);
      var definition = baseNodeDefinition(page, section, nodeId);
      if (!definition || !section) return;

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

    return result;
  }

  function applyBaseOverrides(overrides) {
    if (!overrides || typeof overrides !== "object") return;

    Object.keys(overrides).forEach(function (section) {
      Object.keys(overrides[section] || {}).forEach(function (nodeId) {
        var override = overrides[section][nodeId] || {};
        var definition = baseNodeDefinition(activePage, section, nodeId);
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
    if (titleEl) titleEl.textContent = message || "Builder error";
    if (detailsEl) detailsEl.textContent = details || "";
    panel.classList.add("is-visible");
  }

  function hideBuilderErrorPanel() {
    var panel = document.getElementById("builderErrorPanel");
    if (panel) panel.classList.remove("is-visible");
  }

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
        return false;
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

    var bmEl = bm ? bm.render() : null;
    var selEl = sel ? sel.render() : null;
    var smEl = sm ? sm.render() : null;
    var tmEl = tm ? tm.render() : null;
    var lmEl = lm && typeof lm.render === "function" ? lm.render() : null;

    if (bmEl && blocksHost) blocksHost.appendChild(bmEl);
    if (selEl && selectorsHost) selectorsHost.appendChild(selEl);
    if (smEl && stylesHost) stylesHost.appendChild(smEl);
    if (tmEl && traitsHost) traitsHost.appendChild(tmEl);
    if (lmEl && layersHost) layersHost.appendChild(lmEl);
    enhanceLayerDragHints();
    setupLayerDragAssist();
    setupDropIndicatorMirror();

    var count = bm ? bm.getAll().length : 0;
    var countEl = document.getElementById("blocksCount");
    if (countEl) countEl.textContent = String(count);
    setupBlockClickToAdd();
    setupQuickAddSections();

    // Also display component count in canvas footer when selection changes
    function updateComponentCount() {
      var wrapper = editor.DomComponents.getWrapper();
      var n = wrapper ? wrapper.components().length : 0;
      var el = document.getElementById("crumbSelected");
      if (el && editor.getSelected() === null) {
        el.textContent = "body (" + n + " components)";
      }
    }
    editor.on("component:add component:remove", updateComponentCount);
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
      if (bounds.top >= comfortTop && bounds.bottom <= comfortBottom) return;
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
      if (layerDropDragging) {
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
      if (layerDropDragging) return;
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
    var _searchTimer = null;
    var activeGoal = "all";

    var SYNONYMS = {
      price: ["pricing", "cost", "plan", "rate", "service"],
      pricing: ["price", "cost", "plan", "rate", "service"],
      cost: ["price", "pricing"],
      rate: ["price", "pricing"],
      plan: ["pricing", "price"],
      star: ["review", "rating", "testimonial", "trust", "feedback"],
      review: ["star", "rating", "testimonial", "trust", "feedback"],
      rating: ["review", "star", "testimonial"],
      testimonial: ["review", "star", "feedback"],
      questions: ["faq", "help", "support", "answers"],
      question: ["faq", "help", "support", "answers"],
      faq: ["question", "help", "support", "answers"],
      help: ["support", "faq", "ticket", "contact"],
      support: ["help", "ticket", "contact"],
      contact: ["support", "ticket", "email", "help"],
      ticket: ["support", "tickets", "contact"],
      tickets: ["ticket", "support", "contact"],
      banner: ["hero", "announcement", "header", "alert"],
      hero: ["banner", "headline", "intro", "announcement"],
      header: ["hero", "banner", "navbar"],
      api: ["key", "doc", "developer", "endpoint"],
      stats: ["counter", "number", "metrics", "data"],
      counter: ["stats", "metrics"],
      order: ["form", "services", "mass"],
      service: ["services", "pricing", "catalog"],
      services: ["service", "pricing", "catalog"]
    };

    var GOAL_KEYWORDS = {
      attention: ["hero", "banner", "announcement", "alert", "headline", "intro"],
      sell: ["pricing", "service", "order", "catalog", "feature", "table"],
      trust: ["review", "stat", "counter", "metric", "faq", "trust", "testimonial"],
      help: ["support", "ticket", "contact", "api", "help", "guide", "faq"],
      basics: ["text", "heading", "picture", "image", "button", "spacer", "divider", "column", "row", "container", "section", "box"]
    };

    function filterBlocks() {
      var q = (input && input.value ? input.value : "").trim().toLowerCase();
      var synList = [];
      if (q && SYNONYMS[q]) {
        synList = SYNONYMS[q];
      }

      $$("#blocksContainer .gjs-block").forEach(function (b) {
        var label = (b.textContent || "").toLowerCase();
        var blockId = (b.getAttribute("data-id") || "").toLowerCase();
        var policyHidden = b.getAttribute("data-policy-hidden") === "1";

        var matchesQuery = !q || label.indexOf(q) !== -1 || blockId.indexOf(q) !== -1;
        if (!matchesQuery && synList.length > 0) {
          for (var i = 0; i < synList.length; i++) {
            if (label.indexOf(synList[i]) !== -1 || blockId.indexOf(synList[i]) !== -1) {
              matchesQuery = true;
              break;
            }
          }
        }

        var matchesGoal = true;
        if (activeGoal !== "all" && GOAL_KEYWORDS[activeGoal]) {
          matchesGoal = false;
          var kws = GOAL_KEYWORDS[activeGoal];
          for (var k = 0; k < kws.length; k++) {
            if (label.indexOf(kws[k]) !== -1 || blockId.indexOf(kws[k]) !== -1) {
              matchesGoal = true;
              break;
            }
          }
        }

        b.style.display = matchesQuery && matchesGoal && !policyHidden ? "" : "none";
      });

      $$("#blocksContainer .gjs-block-category").forEach(function (cat) {
        var blocks = cat.querySelectorAll(".gjs-block");
        var anyVisible = Array.prototype.some.call(blocks, function (b) {
          return b.style.display !== "none";
        });
        cat.style.display = anyVisible ? "" : "none";
      });

      if (empty) {
        var visibleCount = $$("#blocksContainer .gjs-block").filter(function (block) {
          return block.style.display !== "none";
        }).length;
        empty.hidden = visibleCount > 0 || (!q && activeGoal === "all");
      }
    }

    // Goal chips injection
    var blocksContainer = document.getElementById("blocksContainer");
    var existingChips = document.getElementById("bldGoalChips");
    if (!existingChips && blocksContainer && blocksContainer.parentNode) {
      var chipsWrap = document.createElement("div");
      chipsWrap.id = "bldGoalChips";
      chipsWrap.className = "bld-goal-chips";
      chipsWrap.setAttribute("role", "tablist");
      chipsWrap.setAttribute("aria-label", "Filter sections by goal");
      chipsWrap.innerHTML =
        '<button type="button" class="bld-goal-chip is-active" data-goal="all">All</button>' +
        '<button type="button" class="bld-goal-chip" data-goal="attention">Get attention</button>' +
        '<button type="button" class="bld-goal-chip" data-goal="sell">Sell services</button>' +
        '<button type="button" class="bld-goal-chip" data-goal="trust">Build trust</button>' +
        '<button type="button" class="bld-goal-chip" data-goal="help">Help customers</button>' +
        '<button type="button" class="bld-goal-chip" data-goal="basics">Basics</button>';
      blocksContainer.parentNode.insertBefore(chipsWrap, blocksContainer);

      chipsWrap.querySelectorAll(".bld-goal-chip").forEach(function (chip) {
        on(chip, "click", function () {
          chipsWrap.querySelectorAll(".bld-goal-chip").forEach(function (c) {
            c.classList.remove("is-active");
          });
          chip.classList.add("is-active");
          activeGoal = chip.getAttribute("data-goal") || "all";
          filterBlocks();
        });
      });
    }

    on(input, "input", function () {
      clearTimeout(_searchTimer);
      _searchTimer = setTimeout(filterBlocks, 200);
    });
  }

  // "No silent hiding": when the current page hides sections that exist for
  // other pages, say so under the list instead of leaving users wondering.
  function updateHiddenBlocksNote() {
    var note = document.getElementById("bldHiddenNote");
    if (!note) return;
    var host = document.getElementById("blocksContainer");
    if (!host) return;
    var hidden = host.querySelectorAll('.gjs-block[data-policy-hidden="1"]');
    if (!hidden.length) {
      note.hidden = true;
      note.innerHTML = "";
      return;
    }
    var count = hidden.length;
    note.innerHTML =
      "<strong>" +
      count +
      (count === 1 ? " more section works" : " more sections work") +
      "</strong> on other pages - not on this one. Click to change page.";
    note.hidden = false;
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

  function componentSection(component) {
    while (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      if (attrs["data-bld-type"] === "section") return component;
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

  function addBlockById(blockId) {
    if (_isLoading || isPublishing || document.body.classList.contains("builder-is-busy")) {
      toast("Please wait until the page is ready.", "info", 2400);
      return;
    }

    var block = editor.BlockManager.get(blockId);
    if (!block || block.get("hidden")) {
      toast(hiddenBlockMessage(blockId), "warn", 4500);
      return;
    }

    var section = componentSection(editor.getSelected());
    if (!section) {
      section = firstEditableSection(editor.DomComponents.getWrapper());
    }
    if (!section) {
      toast("This page has no editable section for new elements.", "warn", 4500);
      return;
    }

    var added = section.components().add(block.get("content"));
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;
    if (!component) {
      toast("The element could not be added. Try dragging it instead.", "error", 4500);
      return;
    }

    editor.trigger("block:drag:stop", component, block);
    if (!component.parent || !component.parent()) return;
    editor.select(component);
    completeGuideStep("add");
    if (typeof window.checkChecklistStep === "function") {
      window.checkChecklistStep(1);
    }
    flashAddedComponent(component);
    markDirty();
    toast((block.get("label") || "Element") + " added.", "success", 2200);
  }

  // Bring a freshly added component into view and flash it briefly so
  // users see exactly where it landed (used by block adds and My blocks).
  function flashAddedComponent(component) {
    var newEl = component && component.getEl && component.getEl();
    if (!newEl) return;
    if (typeof newEl.scrollIntoView === "function") {
      try {
        newEl.scrollIntoView({ behavior: "smooth", block: "center" });
      } catch (error) {
        newEl.scrollIntoView(false);
      }
    }
    newEl.classList.add("bld-added-flash");
    setTimeout(function () {
      newEl.classList.remove("bld-added-flash");
    }, 1600);
  }

  function setupBlockClickToAdd() {
    var host = document.getElementById("blocksContainer");
    if (!host || host.dataset.clickToAdd === "1") return;
    host.dataset.clickToAdd = "1";

    function enhanceBlockCards() {
      $$(".gjs-block", host).forEach(function (block) {
        var label = (block.textContent || "Element").trim();
        block.setAttribute("role", "button");
        block.setAttribute("tabindex", "0");
        block.setAttribute(
          "aria-label",
          label + ". Click to add, or drag to choose its position.",
        );
      });
    }

    function activate(event) {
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
      if (event.key === "Enter" || event.key === " ") activate(event);
    });

    var observer = new MutationObserver(enhanceBlockCards);
    observer.observe(host, { childList: true, subtree: true });
    enhanceBlockCards();

    editor.on("block:drag:start block:drag:stop", function () {
      _lastBlockDragAt = Date.now();
    });
  }

  function setupQuickAddSections() {
    var container = document.getElementById("bldQuickAdd");
    if (!container || container.dataset.ready === "1") return;
    container.dataset.ready = "1";

    function syncAvailability() {
      var visible = 0;
      $$("[data-quick-block]", container).forEach(function (button) {
        var block = editor.BlockManager.get(button.dataset.quickBlock);
        var available = Boolean(block && !block.get("hidden"));
        button.hidden = !available;
        if (available) visible += 1;
      });
      container.hidden = visible === 0;
    }

    on(container, "click", function (event) {
      var button = event.target.closest("[data-quick-block]");
      if (!button || button.hidden) return;
      addBlockById(button.dataset.quickBlock);
    });

    editor.on("smm:page-changed", function () {
      setTimeout(syncAvailability, 0);
    });
    syncAvailability();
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
      // Storage is optional; the list still refreshes for this session.
    }
    renderMyBlocks();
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

  function insertMyBlock(entryId) {
    if (
      _isLoading ||
      isPublishing ||
      document.body.classList.contains("builder-is-busy")
    ) {
      toast("Please wait until the page is ready.", "info", 2400);
      return;
    }
    var entry = null;
    readMyBlocks().forEach(function (item) {
      if (item.id === entryId) entry = item;
    });
    if (!entry) return;
    var section =
      componentSection(editor.getSelected()) ||
      firstEditableSection(editor.DomComponents.getWrapper());
    if (!section) {
      toast("This page has no editable section for new elements.", "warn", 4500);
      return;
    }
    var added = section
      .components()
      .add(JSON.parse(JSON.stringify(entry.json)));
    var component = Array.isArray(added)
      ? added[0]
      : added && added.models
        ? added.models[0]
        : added;
    if (!component) {
      toast("The saved section could not be added.", "error", 4000);
      return;
    }
    ensureUniqueClone(component);
    markCustomComponentsRecursively(component);
    editor.select(component);
    flashAddedComponent(component);
    if (typeof window.checkChecklistStep === "function") {
      window.checkChecklistStep(1);
    }
    markDirty();
    toast(I18N.t("myblocks.inserted", "Added from Saved sections."), "success", 2400);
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
        list.unshift({
          id:
            "my-" +
            Date.now().toString(36) +
            "-" +
            Math.random().toString(36).slice(2, 6),
          name: name,
          savedAt: Date.now(),
          json: normalizeSavedComponent(target.toJSON()),
        });
        writeMyBlocks(list);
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
          writeMyBlocks(
            readMyBlocks().filter(function (item) {
              return item.id !== removeId;
            }),
          );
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
      _serverDraftPages[slug] = Boolean(pages[slug] && pages[slug].draft);
    });
    updateGoLiveCounter();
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

  function loadPageStatusDots() {
    var select = document.getElementById("tbPageSelect");
    if (!select) return Promise.resolve();
    return requestBuilderJson(getEndpoints(activePage).pagesStatus, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (response) {
        applyPageStatusDots((response && response.pages) || {});
      })
      .catch(function () {
        // The dots are optional; the dropdown still works without them.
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
        var page = normalizePageSlug(currentPage());
        var win = window.open("", "_blank");
        if (win) {
          try {
            win.document.write(
              "<title>Preparing preview\u2026</title>" +
                '<p style="font-family:sans-serif;padding:24px;">Preparing your preview\u2026</p>',
            );
          } catch (error) {
            // Writing early is best-effort.
          }
        }
        fetchCompareData(page)
          .then(function (data) {
            var docHtml = buildCompareDocument(
              (data && data.draft) || {},
              String((data && data.css) || ""),
            );
            if (!win) {
              toast(
                "Please allow pop-ups to open the preview in a new tab.",
                "warn",
                4200,
              );
              return;
            }
            win.document.open();
            win.document.write(docHtml);
            win.document.close();
            win.document.title =
              "Preview - " + (BUILDER_PAGES[page] || page);
          })
          .catch(function () {
            if (win) win.close();
            toast(
              "Could not open the preview. Save your draft and try again.",
              "error",
              4500,
            );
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
      on(phoneBtn, "click", function () {
        var url = window.location.href;
        if (phoneUrl) phoneUrl.value = url;
        // Round A: no external QR service. The menu item is hidden until the
        // signed draft-preview link ships (Round B). Never send the admin
        // address to a third party.
        if (phoneQr) {
          phoneQr.hidden = true;
          if (phoneFallback) phoneFallback.hidden = false;
        }
        openBuilderModal(phoneModal, phoneCopy || phoneClose);
      });
      on(phoneClose, "click", function () {
        closeBuilderModal(phoneModal);
      });
      on(phoneModal, "click", function (event) {
        if (event.target === phoneModal) closeBuilderModal(phoneModal);
      });
      if (phoneCopy) {
        on(phoneCopy, "click", function () {
          var value = phoneUrl ? phoneUrl.value : window.location.href;
          var done = function () {
            toast("Editor link copied. Open it on your phone.", "success", 2600);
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
        page === "services"
          ? I18N.t(
              "nudge.services",
              "Your Services page uses the default layout. Add a pricing section from the Add panel to make it your own.",
            )
          : I18N.t(
              "nudge.emptyPage",
              "This page still looks empty - open the Add panel and drop in your first ready-made section.",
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
        label: "Save draft",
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
    _commandVisibleItems = _commandItems
      .filter(function (item) {
        var haystack = [item.kind, item.label, item.hint, item.keywords]
          .join(" ")
          .toLowerCase();
        return !normalized || haystack.indexOf(normalized) !== -1;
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

    editor.setDevice("Desktop");
    syncDeviceUi("Desktop");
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
    return 1920;
  }

  function updateCanvasScale() {
    if (!editor) return;

    var frameHost = document.querySelector(".canvas-frame");
    var frame = editor.Canvas.getFrameEl();
    if (!frameHost || !frame) return;

    var canvasEl = document.querySelector(".builder-canvas");
    var deviceName = getActiveDeviceName();

    if (canvasEl) {
      canvasEl.dataset.device = deviceName.toLowerCase();
    }

    var availableWidth = Math.max(1, frameHost.clientWidth - 32);
    var zoomCrumb = document.getElementById("crumbZoom");

    if (deviceName === "Desktop") {
      // Desktop: fill the available canvas width without transform scaling.
      // CSS transform does not change the layout box, so a 1920px iframe
      // scaled to 80% still reserves 1920px of scroll space — producing
      // visible dark margins.  100% width avoids that entirely.
      frame.style.width = "100%";
      frame.style.transform = "";
      frame.style.transformOrigin = "";
      if (zoomCrumb) zoomCrumb.textContent = "100%";
    } else {
      // Tablet / Mobile: fixed logical viewport, scaled to fit.
      var logicalWidth = currentLogicalWidth();
      var zoom = clamp(
        Math.floor((availableWidth / logicalWidth) * 100),
        25,
        100,
      );
      frame.style.width = logicalWidth + "px";
      frame.style.transformOrigin = "top left";
      if (deviceRotated) {
        // Landscape: rotate the frame and shift it so it fills the host.
        var frameHeight = frame.clientHeight || frame.offsetHeight || 600;
        var rotatedZoom = zoom / 100;
        frame.style.transform =
          "translateX(" +
          Math.round(frameHeight * rotatedZoom) +
          "px) rotate(90deg) scale(" +
          rotatedZoom +
          ")";
      } else {
        frame.style.transform = "scale(" + zoom / 100 + ")";
      }
      if (zoomCrumb) zoomCrumb.textContent = zoom + "%";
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
    editor.UndoManager.undo();
  });
  on(redoBtn, "click", function () {
    editor.UndoManager.redo();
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

    var snapshot = {
      page: operationPage,
      revision: st.revision,
      payload: buildSavePayload(operationPage),
    };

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
            currentSt.autoSaveDueAt = null;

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
            if (!options.silent) {
              toast(error.message || "Draft save failed.", "error", 6000);
            }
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

  function executePublishWorkflow(publishPage) {
    publishPage = publishPage || normalizePageSlug(currentPage());
    isPublishing = true;
    setBuilderBusy(true);
    return saveDraft({ silent: true, force: true })
      .then(function (saveResponse) {
        if (!saveResponse || !saveResponse.checksum) {
          throw new Error(
            "The server did not confirm the saved draft checksum.",
          );
        }
        if (saveResponse.page && saveResponse.page !== publishPage) {
          throw new Error(
            "Save targeted a different page. Retry publishing.",
          );
        }

        setStatus("publishing");

        return requestBuilderJson(getEndpoints(publishPage).publish, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({
            expected_checksum: saveResponse.checksum,
          }),
        });
      })
      .then(function (publishResponse) {
        if (publishResponse.checksum !== stateFor(publishPage).savedChecksum) {
          throw new Error(
            "Published checksum does not match the saved draft.",
          );
        }

        return requestBuilderJson(getEndpoints(publishPage).status, {
          method: "GET",
          credentials: "same-origin",
        }).then(function (statusResponse) {
          if (
            !statusResponse.published ||
            statusResponse.published.checksum !== publishResponse.checksum
          ) {
            throw new Error("Publish verification failed.");
          }

          setStatus("published");
          var publishedState = stateFor(publishPage);
          publishedState.loadedStatus = "published";
          publishedState.dirty = false;
          updatePageStateBadge(publishPage);
          invalidatePageStatusDots();
          fadeStatus();
          if (typeof window.checkChecklistStep === "function") {
            window.checkChecklistStep(5);
          }
          toast(
            "Your page is live now (version " +
              publishResponse.version +
              "). Visitors can see it immediately.",
            "success",
            4500,
          );
        });
      })
      .catch(handleBuilderRequestError)
      .finally(function () {
        isPublishing = false;
        setBuilderBusy(false);
        toggleAudienceSelect();
      });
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
    wrapper.find("img").forEach(function (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      var src = String(attrs.src || "").trim();
      var alt = String(attrs.alt || "").trim();
      if (src !== "" && alt === "") {
        missingAlt.push(componentDisplayLabel(component));
      }
    });
    if (missingAlt.length) {
      issues.push({
        icon: "fa-regular fa-image",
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
    wrapper.find("a").forEach(function (component) {
      var attrs = component.getAttributes ? component.getAttributes() : {};
      var href = String(attrs.href || "").trim();
      if (href === "" || href === "#" || /^javascript:/i.test(href)) {
        emptyLinks.push(componentDisplayLabel(component));
      }
    });
    if (emptyLinks.length) {
      issues.push({
        icon: "fa-solid fa-link-slash",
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
    wrapper
      .find("p, h1, h2, h3, h4, h5, h6, span, li, button, a")
      .forEach(function (component) {
        var content = component.get("content");
        if (typeof content !== "string" || content.trim() === "") return;
        if (
          /lorem ipsum|your text here|placeholder text|insert text|sample text/i.test(
            content,
          )
        ) {
          placeholderText.push(componentDisplayLabel(component));
        }
      });
    if (placeholderText.length) {
      issues.push({
        icon: "fa-solid fa-keyboard",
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
          }
        });
    } catch (error) {
      // The tiny-text check is optional.
    }
    if (tinyText.length) {
      issues.push({
        icon: "fa-solid fa-text-height",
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

    return issues;
  }

  function renderGoLiveChecks() {
    var host = document.getElementById("bldGoLiveChecks");
    if (!host) return;
    var issues = collectPrePublishIssues();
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
        '<div class="bld-golive-check"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><div><strong>Quick check passed</strong><span>No missing picture descriptions, empty links or placeholder text found.</span></div></div>';
      return;
    }
    host.className = "bld-golive-checks";
    var html = summaryHtml;
    issues.forEach(function (issue) {
      html +=
        '<div class="bld-golive-check"><i class="fa-solid ' +
        issue.icon +
        '" aria-hidden="true"></i><div><strong>' +
        escapeHtml(issue.title) +
        "</strong><span>" +
        escapeHtml(issue.detail) +
        "</span></div></div>";
    });
    html +=
      '<p class="bld-golive-checks__hint">These are suggestions - you can still go live and fix them later.</p>';
    host.innerHTML = html;
  }

  // -- Before / after comparison for the Go-live review -----
  // Renders both the live page and the current draft server-side so the
  // review can show exactly what will change.
  function canvasHeadHtml() {
    var html = "";
    try {
      var doc = editor.Canvas.getDocument();
      if (!doc) return "";
      var nodes = doc.querySelectorAll('link[rel="stylesheet"], style');
      Array.prototype.forEach.call(nodes, function (node) {
        if (
          node.tagName === "STYLE" &&
          (node.textContent || "").indexOf('[data-bld-type="section"]') !== -1
        ) {
          // Editor-only section markers; keep the previews clean.
          return;
        }
        html += node.outerHTML;
      });
    } catch (error) {
      // Styles are best-effort; the pane still renders without them.
    }
    return html;
  }

  function canvasBodyClasses() {
    try {
      var doc = editor.Canvas.getDocument();
      return doc && doc.body ? String(doc.body.className || "") : "";
    } catch (error) {
      return "";
    }
  }

  function buildCompareDocument(pane, baseCss) {
    pane = pane || {};
    return (
      '<!DOCTYPE html><html><head><meta charset="utf-8">' +
      '<base href="' +
      escapeHtml(SITE_URL.replace(/\/+$/, "") + "/") +
      '">' +
      "<style>html,body{margin:0;padding:0;}</style>" +
      canvasHeadHtml() +
      "<style>" +
      String(baseCss || "") +
      "\n" +
      String(pane.css || "") +
      '</style></head><body class="' +
      escapeHtml(canvasBodyClasses()) +
      '">' +
      String(pane.html || "") +
      "</body></html>"
    );
  }

  function fetchCompareData(page) {
    return requestBuilderJson(getEndpoints(page).comparePages, {
      method: "GET",
      credentials: "same-origin",
      headers: { "X-CSRF-Token": CSRF },
    });
  }

  function loadGoLiveCompare(page) {
    var host = document.getElementById("bldGoLiveCompare");
    if (!host) return;
    var hint = document.getElementById("bldGoLiveCompareHint");
    var liveFrame = document.getElementById("bldGoLiveFrameLive");
    var draftFrame = document.getElementById("bldGoLiveFrameDraft");
    if (!liveFrame || !draftFrame) return;
    host.hidden = false;
    if (hint) {
      hint.hidden = false;
      hint.textContent = "Loading the before / after preview\u2026";
    }
    fetchCompareData(page)
      .then(function (data) {
        if (!data || data.success !== true) {
          throw new Error("compare unavailable");
        }
        var baseCss = String(data.css || "");
        liveFrame.setAttribute(
          "srcdoc",
          buildCompareDocument(data.live, baseCss),
        );
        draftFrame.setAttribute(
          "srcdoc",
          buildCompareDocument(data.draft, baseCss),
        );
        if (hint) {
          var hasLive = Boolean(data.live && data.live.has_layout);
          var hasDraft = Boolean(data.draft && data.draft.has_layout);
          if (!hasDraft) {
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
      })
      .catch(function () {
        // The rest of the review stays fully usable without the previews.
        host.hidden = true;
      });
  }

  // -- Restore point thumbnails: tiny live previews, loaded one by one -----
  function fetchVersionPreview(page, version) {
    return requestBuilderJson(
      getEndpoints(page).versionPreview + "&version=" + version,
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
          frame.setAttribute(
            "srcdoc",
            buildCompareDocument(
              { html: data.html, css: data.css || "" },
              "",
            ),
          );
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
    var goLivePage = document.getElementById("bldGoLivePage");

    if (goLiveModal && goLiveConfirm) {
      if (goLivePage) {
        var pageMap = BUILDER_PAGES || {};
        goLivePage.textContent = pageMap[publishPage] || publishPage;
      }
      renderGoLiveChecks();
      loadGoLiveCompare(publishPage);
      openBuilderModal(goLiveModal, goLiveConfirm);
      if (_brandDraftPending) {
        toast(
          "Your colour changes are separate. Open Brand and press Make colours live to publish them too.",
          "info",
          6000,
        );
      }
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
      executePublishWorkflow(publishPage);
    });
  });

  // -- Dirty tracking -----
  var _isLoading = true; // suppress dirty marking during initial load - must be true before event bindings
  var _statusFadeTimer = null;
  var _dirtyTimer = null;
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

  function markDirty() {
    if (_isLoading) return;
    // While a restore point is being previewed the canvas is read-only;
    // nothing may be marked dirty or auto-saved.
    if (versionPreview) return;
    var st = activeState();
    st.revision += 1;
    st.dirty = true;
    updatePageStateBadge(activePage);
    clearTimeout(_dirtyTimer);
    _dirtyTimer = setTimeout(function () {
      if (activeState().dirty && !isSaving) setStatus("dirty");
    }, 300);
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
    if (isViewOnlyComponentChange(component)) return;
    // During RTE editing, only mark dirty once (not on every keystroke) to reduce lag
    if (_isRteActive && activeState().dirty) return;
    markDirty();
    if (typeof requestIdleCallback === "function") {
      requestIdleCallback(resetAutoSave);
    } else {
      setTimeout(resetAutoSave, 0);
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
      loadPageContent(currentPage(), true);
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
      requestBuilderJson(getEndpoints(page).revert, {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        body: JSON.stringify({ theme: THEME_NAME, page: page }),
      })
        .then(function (res) {
          var row = res && res.data ? res.data : {};
          if (row.layout) {
            loadPageContent(currentPage(), true).then(function () {
              toast("Reverted to published version.", "success", 3000);
            });
          } else {
            loadPageContent(currentPage(), true).then(function () {
              toast("No published version found.", "warn", 4000);
            });
          }
        })
        .catch(handleBuilderRequestError)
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

  function openHistoryModal() {
    if (!historyModal || !historyBody) return;
    historyBody.innerHTML =
      '<p style="color:var(--bld-fg-mute);font-size:13px;text-align:center;padding:40px 0;">Loading history\u2026</p>';
    openBuilderModal(historyModal, historyClose);

    var page = normalizePageSlug(currentPage());
    requestBuilderJson(getEndpoints(page).history, {
      method: "GET",
      credentials: "same-origin",
    })
      .then(function (res) {
        if (!res || !res.success || !Array.isArray(res.items)) {
          historyBody.innerHTML =
            '<p style="color:var(--bld-fg-mute);font-size:13px;text-align:center;padding:40px 0;">No history available.</p>';
          return;
        }
        if (res.items.length === 0) {
          historyBody.innerHTML =
            '<p style="color:var(--bld-fg-mute);font-size:13px;text-align:center;padding:40px 0;">No published versions yet.</p>';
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
            '</strong><br><span style="font-size:11px;color:var(--bld-fg-mute);">' +
            ts +
            " &middot; " +
            chk +
            " &middot; by " +
            by +
            "</span></div>";
          html +=
            '<div style="display:flex;gap:6px;flex:0 0 auto;">' +
            '<button type="button" class="tb-btn" data-preview-version="' +
            ver +
            '" style="font-size:12px;">Preview</button>' +
            '<button type="button" class="tb-btn" data-version="' +
            ver +
            '" style="font-size:12px;">Restore to draft</button></div>';
          html += "</li>";
        });
        html += "</ul>";
        historyBody.innerHTML = html;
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
              restoreVersionToDraft(selectedVersion);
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
      if (parentAttrs["data-bld-type"] === "section") {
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
    markDirty();
    toast("Element duplicated.", "success", 2000);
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
    function removeTarget() {
      target.remove();
      toast("Element deleted.", "info", 6000, {
        label: "Undo",
        run: function () {
          editor.UndoManager.undo();
          refreshUndoRedo();
        },
      });
    }
    var childCount = target.components ? target.components().length : 0;
    if (childCount > 1) {
      confirmDialog({
        eye: "Delete element",
        title: "Delete this element and all its contents?",
        body:
          "This element contains " +
          childCount +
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
      target.move(parent, { at: nextIndex });
    } else {
      collection.remove(target, { temporary: true });
      collection.add(target, { at: nextIndex });
    }
    editor.select(target);
    markDirty();
    refreshSelectionActions();
    toast(direction < 0 ? "Element moved up." : "Element moved down.", "success", 1800);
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

  // -- Selection feedback -----
  editor.on("component:selected", function (component) {
    var crumb = document.getElementById("crumbSelected");
    var target = document.getElementById("inspectorTarget");
    var inspectorTitle = document.getElementById("inspectorTitle");
    var attrs = component.getAttributes ? component.getAttributes() : {};
    var label =
      attrs["data-bld-node-label"] ||
      (component.getName ? component.getName() : "") ||
      component.get("tagName") ||
      "element";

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

    if (target) target.textContent = label;
    if (inspectorTitle) inspectorTitle.textContent = "Edit " + label;
    completeGuideStep("edit");
    // One-time contextual tip: point beginners at the floating toolbar.
    try {
      if (
        window.localStorage.getItem("royalpanel.builder.tip-select.v1") !==
        "1"
      ) {
        window.localStorage.setItem("royalpanel.builder.tip-select.v1", "1");
        toast(
          "Use the toolbar above the element to move, duplicate, hide or delete it.",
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

    if (document.body.classList.contains("right-panel-collapsed")) {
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
    $("#inspectorTarget").textContent = " - ";
    var inspectorTitle = document.getElementById("inspectorTitle");
    if (inspectorTitle) inspectorTitle.textContent = "Edit element";
    refreshSelectionActions();
    if (typeof updateCanvasSelectionUI === "function") {
      updateCanvasSelectionUI(null);
    }
  });

  // -- Empty canvas state -----
  function updateEmptyState() {
    var wrapper = editor.DomComponents.getWrapper();
    if (!wrapper) {
      // Editor not ready - retry once
      setTimeout(updateEmptyState, 300);
      return;
    }
    var components = wrapper.components();
    // Remove existing placeholder if present
    var existing = wrapper.find(".empty-canvas-placeholder");
    if (existing && existing.length) {
      existing.forEach(function (c) {
        c.remove();
      });
    }
    // Count real components (ignore placeholder itself)
    var realCount = components.filter(function (c) {
      var cls = c.getClasses ? c.getClasses() : [];
      return cls.indexOf("empty-canvas-placeholder") === -1;
    }).length;
    if (realCount === 0) {
      var pageName = BUILDER_PAGES[currentPage()] || "this page";
      var guidanceText = {
        dashboard:
          "Drag stats cards, recent orders, and announcement banners to build your dashboard.",
        header:
          "Customize the site header with logo, navigation, and branding.",
        footer: "Design the site footer with links, copyright, and widgets.",
        login:
          "Build the login page with the login form, social buttons, and hero banner.",
        signup:
          "Create the registration page with signup form and feature highlights.",
        neworder:
          "Design the order placement page with service selector, link field, and quantity input.",
        services:
          "Arrange service cards, category filters, and pricing tables.",
        orders:
          "Design the order history page with filters, table, and status badges.",
        blog: "Build the blog listing page with cards, categories, and sidebar.",
        tickets:
          "Design the support ticket page with ticket list and create-ticket form.",
      };
      var pageGuidance =
        guidanceText[currentPage()] ||
        "Choose blocks from the left panel and drop them onto this canvas to design the " +
          pageName +
          " page.";
      wrapper.append(
        '<div class="empty-canvas-placeholder" data-gjs-removable="false" data-gjs-copyable="false" data-gjs-selectable="false" data-gjs-draggable="false" style="text-align:center;padding:80px 20px;color:#666;font-size:18px;"><p style="font-size:48px;margin-bottom:16px;">\uD83C\uDFA8</p><h3 style="margin:0 0 8px;color:#444;">Design the ' +
          escapeHtml(pageName) +
          ' Page</h3><p style="margin:0 0 6px;color:#999;max-width:420px;margin-left:auto;margin-right:auto;">' +
          pageGuidance +
          '</p><div class="bld-empty-actions"><button type="button" class="bld-empty-add-btn" data-bld-empty-add="hero-section">Add a hero</button><button type="button" class="bld-empty-add-btn" data-bld-empty-add="feature-cards-row">Add features</button><button type="button" class="bld-empty-add-btn" data-bld-empty-add="template-pricing-table">Add pricing</button></div><p style="margin:16px 0 0;font-size:12px;color:#bbb;">Tip: Try the <strong>Page Templates</strong> category for pre-built sections</p></div>',
      );
    }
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

    var sections = doc.body.querySelectorAll('[data-bld-type="section"]');
    Array.prototype.forEach.call(sections, function (sectionEl) {
      var line = doc.createElement("div");
      line.className = "bld-insert-line";
      line.setAttribute("data-gjs-selectable", "false");
      line.setAttribute("data-gjs-removable", "false");
      line.setAttribute("data-gjs-draggable", "false");
      line.setAttribute("data-gjs-droppable", "false");
      var button = doc.createElement("button");
      button.type = "button";
      button.className = "bld-insert-btn";
      button.textContent = "+ Add section here";
      button.setAttribute("aria-label", "Add an element to this section");
      line.appendChild(button);
      if (sectionEl.style && !sectionEl.style.position) {
        sectionEl.style.position = "relative";
      }
      sectionEl.insertBefore(line, sectionEl.firstChild);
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
          if (sectionComponent) editor.select(sectionComponent);
          document.body.classList.remove("left-panel-collapsed");
          var toggle = document.getElementById("tbToggleBlocks");
          if (toggle) {
            toggle.classList.add("is-active");
            toggle.setAttribute("aria-pressed", "true");
          }
          var search = document.getElementById("blockSearch");
          if (search) search.focus();
          toast(
            "Nice - pick an element and it will be added inside this section.",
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
                  "[data-bld-node], [data-bld-type='section']",
                )
              : null;
          if (!el) {
            chip.style.display = "none";
            return;
          }
          var label =
            el.getAttribute("data-bld-node-label") ||
            el.getAttribute("data-bld-label") ||
            "";
          if (!label) {
            chip.style.display = "none";
            return;
          }
          var rect = el.getBoundingClientRect();
          var win = doc.defaultView || window;
          chip.textContent = label;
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
        '[data-bld-type="section"]::before { content: "Section: " attr(data-bld-label); position: absolute; top: 0; left: 0; background: rgba(14,165,233,0.85); color: #fff; font-size: 10px; font-weight: 600; padding: 2px 6px; border-radius: 0 0 4px 0; z-index: 99; pointer-events: none; opacity: 0.6; transition: opacity 0.15s ease; }',
        '[data-bld-type="section"]:hover::before { opacity: 1; }',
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
        "  justify-content: center;",
        "  z-index: 98;",
        "  pointer-events: none;",
        "}",
        ".bld-insert-btn {",
        "  pointer-events: auto;",
        "  transform: translateY(-50%);",
        "  opacity: 0;",
        "  transition: opacity 0.12s ease;",
        "  background: rgba(168, 85, 247, 0.92);",
        "  color: #ffffff;",
        "  border: 1px dashed #7c3aed;",
        "  border-radius: 999px;",
        "  font: 600 10px/1 Inter, sans-serif;",
        "  padding: 5px 12px;",
        "  cursor: pointer;",
        "}",
        "[data-bld-type='section']:hover > .bld-insert-line .bld-insert-btn,",
        ".bld-insert-btn:focus-visible { opacity: 1; }",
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

  // â”€â”€ Load lifecycle â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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
        "[builder] GrapesJS load event did not fire â€” forcing initBuilder()",
      );
      initBuilder();
    }
  }, 4000);

  var updateCanvasSelectionUI = null;

  function setupRedesignFeatures(editor) {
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
        on(btn, "click", function () {
          var tabName = btn.getAttribute("data-rail-tab");
          railTabs.forEach(function (b) { b.classList.remove("is-active"); });
          btn.classList.add("is-active");

          if (tabName === "add") {
            // Clicking the active Add icon collapses the drawer, like the
            // other rail destinations; clicking again brings it back.
            var wasCollapsed =
              document.body.classList.contains("left-panel-collapsed");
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
              if (search) search.focus();
            }
          } else if (tabName === "pages") {
            var pageSelect = document.getElementById("tbPageSelect");
            if (pageSelect) {
              pageSelect.focus();
              try { if (typeof pageSelect.showPicker === "function") pageSelect.showPicker(); } catch (e) {}
            }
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
      if (!selected || !selected.view || !selected.view.el || !selected.view.el.isConnected) {
        ftBar.hidden = true;
        return;
      }

      var frameEl = document.querySelector("iframe.gjs-frame");
      if (!frameEl) {
        ftBar.hidden = true;
        return;
      }

      var el = selected.view.el;
      var rect = el.getBoundingClientRect();
      var frameRect = frameEl.getBoundingClientRect();
      var scaleX = frameRect.width / (frameEl.clientWidth || 1);
      var scaleY = frameRect.height / (frameEl.clientHeight || 1);

      var topOnParent = frameRect.top + rect.top * scaleY - 44;
      var leftOnParent = frameRect.left + (rect.left + rect.width / 2) * scaleX;

      if (topOnParent < frameRect.top + 8) {
        topOnParent = frameRect.top + rect.bottom * scaleY + 8;
      }

      ftBar.style.top = Math.round(topOnParent) + "px";
      ftBar.style.left = Math.round(leftOnParent) + "px";
      ftBar.style.transform = "translateX(-50%)";
      ftBar.hidden = false;
    }

    if (ftMoveUp) on(ftMoveUp, "click", function () { moveSelectedComponent(-1); });
    if (ftMoveDown) on(ftMoveDown, "click", function () { moveSelectedComponent(1); });
    if (ftDuplicate) on(ftDuplicate, "click", function () { duplicateSelectedComponent(); });
    if (ftDelete) on(ftDelete, "click", function () { deleteSelectedComponent(); });
    if (ftEdit) on(ftEdit, "click", function () {
      var openDrip = document.getElementById("openStyleEditorButton");
      if (openDrip && !openDrip.disabled) openDrip.click();
      else {
        document.body.classList.remove("right-panel-collapsed");
        var dTab = document.querySelector('.panel-tab[data-tab="design"]');
        if (dTab) dTab.click();
      }
    });
    if (ftHideDevice) on(ftHideDevice, "click", function () {
      var selected = editor.getSelected();
      if (!selected) return;
      var dev = editor.getDevice ? editor.getDevice() : "Desktop";
      var cls = dev === "Mobile" ? "bld-hide-mobile" : (dev === "Tablet" ? "bld-hide-tablet" : "bld-hide-desktop");
      if (selected.getClasses().indexOf(cls) !== -1) {
        selected.removeClass(cls);
        toast("Element visible on " + dev + ".", "info", 1800);
      } else {
        selected.addClass(cls);
        toast("Element hidden on " + dev + ".", "info", 1800);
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

    // Ready-made page templates (the "Page Templates" block category) can be
    // applied from the makeover wizard, replacing or extending the page.
    function populateMakeoverTemplates() {
      var select = document.getElementById("bldMakeoverTemplate");
      if (!select || select.getAttribute("data-ready") === "1") return;
      var options = "";
      editor.BlockManager.getAll().each(function (block) {
        var category = block.get("category");
        var categoryName =
          category && typeof category === "object" && category.get
            ? category.get("id") || category.get("name") || ""
            : String(category || "");
        if (String(categoryName).toLowerCase() !== "page templates") return;
        var label = String(block.get("label") || block.get("id") || "")
          .replace(/<[^>]*>/g, " ")
          .replace(/\s+/g, " ")
          .trim();
        options +=
          '<option value="' +
          escapeHtml(String(block.get("id"))) +
          '">' +
          escapeHtml(label) +
          "</option>";
      });
      if (options) {
        select.insertAdjacentHTML("beforeend", options);
        select.setAttribute("data-ready", "1");
      }
    }

    function applyReadyMadeTemplate() {
      var select = document.getElementById("bldMakeoverTemplate");
      var blockId = select ? String(select.value || "") : "";
      if (!blockId) return;
      var block = editor.BlockManager.get(blockId);
      if (!block) {
        toast("That ready-made layout is not available right now.", "warn", 3600);
        return;
      }
      var modeRadio = document.querySelector(
        'input[name="mkTemplateMode"]:checked',
      );
      var mode = modeRadio ? modeRadio.value : "replace";

      function applyTemplate() {
        var wrapper = editor.DomComponents.getWrapper();
        if (mode === "replace") {
          wrapper.find("[data-bld-origin='custom']").forEach(function (component) {
            var parent = component.parent && component.parent();
            var parentAttrs =
              parent && parent.getAttributes ? parent.getAttributes() : {};
            if (parentAttrs["data-bld-type"] === "section") {
              component.remove();
            }
          });
        }
        var section = firstEditableSection(wrapper);
        if (!section) {
          toast("This page has no editable section for new elements.", "warn", 4200);
          return false;
        }
        var added = section.components().add(block.get("content"));
        var component = Array.isArray(added)
          ? added[0]
          : added && added.models
            ? added.models[0]
            : added;
        if (!component) return false;
        editor.trigger("block:drag:stop", component, block);
        editor.select(component);
        flashAddedComponent(component);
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
          6500,
          {
            label: "Undo",
            run: function () {
              editor.UndoManager.undo();
              refreshUndoRedo();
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
          if (applyTemplate()) celebrate();
        });
      } else if (applyTemplate()) {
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

        var themeVarMap = {
          "--smm-primary": pal.primary,
          "--smm-secondary": pal.secondary,
          "--smm-accent": pal.accent,
          "--smm-bg": pal.bg,
          "--smm-surface": pal.surface,
          "--smm-text": pal.text,
          "--smm-border": pal.border
        };

        Object.keys(themeVarMap).forEach(function (prop) {
          document.documentElement.style.setProperty(prop, themeVarMap[prop]);
        });

        var frame = document.querySelector("iframe.gjs-frame");
        if (frame && frame.contentDocument && frame.contentDocument.documentElement) {
          Object.keys(themeVarMap).forEach(function (prop) {
            frame.contentDocument.documentElement.style.setProperty(prop, themeVarMap[prop]);
          });
        }

        var cssP = document.getElementById("cssPrimary"); if (cssP) cssP.value = pal.primary;
        var cssS = document.getElementById("cssSecondary"); if (cssS) cssS.value = pal.secondary;
        var cssA = document.getElementById("cssAccent"); if (cssA) cssA.value = pal.accent;
        var cssB = document.getElementById("cssBg"); if (cssB) cssB.value = pal.bg;
        var cssSf = document.getElementById("cssSurface"); if (cssSf) cssSf.value = pal.surface;
        var cssT = document.getElementById("cssText"); if (cssT) cssT.value = pal.text;
        var cssBd = document.getElementById("cssBorder"); if (cssBd) cssBd.value = pal.border;

        closeBuilderModal(makeoverModal);
        toast("Makeover applied. Open Brand and press Save colours to keep the new colours.", "success", 3600);
        applyReadyMadeTemplate();
      });
    }

    // 7. Go Live Review Modal (#bldGoLiveModal)
    var goLiveModal = document.getElementById("bldGoLiveModal");
    var goLiveCancel = document.getElementById("bldGoLiveCancel");
    var goLiveConfirm = document.getElementById("bldGoLiveConfirm");

    if (goLiveCancel) {
      on(goLiveCancel, "click", function () {
        closeBuilderModal(goLiveModal);
      });
    }
    if (goLiveConfirm) {
      on(goLiveConfirm, "click", function () {
        closeBuilderModal(goLiveModal);
        checkChecklistStep(5);
        executePublishWorkflow(normalizePageSlug(currentPage()));
      });
    }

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
          checkChecklistStep(3);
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

  function initBuilder() {
    if (editorReady) return; // guard against double-init
    editorReady = true;
    clearTimeout(_readyFallback);

    mountManagers();
    if (window.initFriendlyInspector) {
      window.initFriendlyInspector(editor, {
        container: document.getElementById("friendlyInspector"),
        onAutoRegister: function (component) {
          var attrs = component.getAttributes ? component.getAttributes() : {};
          if (attrs["data-bld-node"]) return; // already registered

          var section = currentSectionKey(component);
          var tag = (component.get("tagName") || "div").toLowerCase();
          var classes = component.getClasses ? component.getClasses() : [];

          // Generate a unique node ID based on the element's position
          var autoId =
            "auto." +
            section +
            "." +
            tag +
            "-" +
            Array.from(component.parent().components().models).indexOf(
              component,
            );

          component.addAttributes({
            "data-bld-origin": "custom",
            "data-bld-node": autoId,
            "data-bld-node-label":
              tag + (classes.length ? "." + classes[0] : ""),
            "data-bld-node-multiple": "0",
            "data-bld-can-content": "0",
            "data-bld-attributes": "",
          });

          // Store a minimal definition so lockBaseTree recognizes it
          var definition = {
            label: tag + (classes.length ? "." + classes[0] : ""),
            preview_selector: '[data-bld-node="' + autoId + '"]',
            runtime_selector: '[data-bld-node="' + autoId + '"]',
            groups: ["spacing", "typography", "surface"],
            multiple: false,
            capabilities: { content: false, attributes: [] },
            allowed_properties: [
              "padding",
              "margin",
              "color",
              "font-size",
              "font-weight",
              "text-align",
              "background-color",
              "border-style",
              "border-width",
              "border-color",
              "border-radius",
              "box-shadow",
              "width",
              "height",
              "max-width",
              "min-height",
              "line-height",
            ],
          };

          component.set("bldBaseDefinition", definition);
          component.set("bldBaseInitialState", {
            styles: Object.assign({}, component.getStyle() || {}),
            content: "",
            attributes: {},
          });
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
      .then(function (settingsResponse) {
        if (
          settingsResponse &&
          settingsResponse.branding &&
          typeof window.__builderApplyBrandingState === "function"
        ) {
          window.__builderApplyBrandingState(settingsResponse.branding);
        }
        return loadPageContent(initialLoadPage, true);
      })
      .then(function () {
        _isLoading = false;
        setStatus("idle");
        stateFor(initialLoadPage).dirty = false;
        if (window.ThemeBuilderBoot) {
          window.ThemeBuilderBoot.markReady();
        }
        var loader = document.getElementById("canvasLoader");
        var loaderLabel = loader
          ? loader.querySelector(".bld-loader__label")
          : null;
        if (loader) {
          loader.style.opacity = "0";
          if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
          setTimeout(function () {
            loader.hidden = true;
          }, 280);
        }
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
          setTimeout(runPageNudges, 1200);
        }, 350);
        // First visit: introduce the editor with the welcome guide.
        try {
          if (
            window.localStorage.getItem("royalpanel.builder.welcome.v1") !==
            "1"
          ) {
            setTimeout(showWelcomeGuide, 600);
            window.localStorage.setItem("royalpanel.builder.welcome.v1", "1");
          }
        } catch (error) {
          // Storage is optional; skip the auto-guide when unavailable.
        }
      })
      .catch(function (err) {
        if (window.ThemeBuilderBoot) {
          window.ThemeBuilderBoot.fail(
            err && err.message ? err.message : "Initial page load failed.",
          );
        }
        console.warn("[builder] initBuilder loadPageContent failed:", err);
        _isLoading = false;
        setStatus("idle");
        var loader = document.getElementById("canvasLoader");
        var loaderLabel = loader
          ? loader.querySelector(".bld-loader__label")
          : null;
        if (loader) {
          loader.style.opacity = "0";
          if (loaderLabel) loaderLabel.textContent = "Preparing canvas";
          setTimeout(function () {
            loader.hidden = true;
          }, 280);
        }
        setTimeout(function () {
          updateEmptyState();
        }, 300);
      });
  }

  editor.on("component:add", function (component) {
    if (!_isLoading) {
      markCustomComponentsRecursively(component);
      completeGuideStep("add");
    }
    setTimeout(updateEmptyState, 100);
  });
  editor.on("component:remove", function () {
    setTimeout(updateEmptyState, 100);
    setTimeout(refreshSelectionActions, 0);
  });

  // canvas styles are injected in the 'load' handler â€” no need for duplicate listener

  // â”€â”€ Back link with unsaved-changes guard â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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

  // beforeunload guard
  window.addEventListener("beforeunload", function (e) {
    if (activeState().dirty) {
      e.preventDefault();
      e.returnValue = "";
      return "";
    }
  });

  // â”€â”€ Keyboard shortcuts â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
  function handleGlobalKeydown(e) {
    if (e.key === "Escape" && isSpotlightOpen()) {
      e.preventDefault();
      stopSpotlight();
      return;
    }
    var colorDrawer = document.getElementById("bldColorDrawer");
    if (
      e.key === "Escape" &&
      colorDrawer &&
      colorDrawer.classList.contains("is-open")
    ) {
      e.preventDefault();
      window.cancelColorPreview();
      colorDrawer.classList.remove("is-open");
      return;
    }
    if (colorDrawer && colorDrawer.classList.contains("is-open")) return;

    // Modal handling (before editor shortcuts)
    var openModals = document.querySelectorAll(".bld-modal.is-open");
    var openModal = openModals.length
      ? openModals[openModals.length - 1]
      : null;
    if (openModal) {
      if (e.key === "Escape") {
        e.preventDefault();
        if (openModal === modal) {
          closeModal(false);
        } else {
          closeBuilderModal(openModal);
        }
        return;
      }
      trapModalTab(e, openModal);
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

    // Help modal â€” '?' key (only if no text field is focused)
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
    if (meta && !e.shiftKey && (e.key === "k" || e.key === "K")) {
      e.preventDefault();
      openCommandPalette();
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
      saveDraft({ silent: false, force: true });
    } else if (meta && !e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      editor.UndoManager.undo();
    } else if (meta && e.shiftKey && (e.key === "z" || e.key === "Z")) {
      e.preventDefault();
      editor.UndoManager.redo();
    } else if (meta && !e.shiftKey && (e.key === "d" || e.key === "D")) {
      e.preventDefault();
      duplicateSelectedComponent();
    } else if (e.key === "Escape") {
      if (!isTargetInput && !_isRteActive) {
        var backButton = document.getElementById("tbBack");
        if (backButton) backButton.click();
      }
    }
  }

  document.addEventListener("keydown", handleGlobalKeydown);

  // â”€â”€ Global Color Scheme Drawer â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
  // â”€â”€ Global Color Scheme Drawer (Transactional) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
  var _applyCanvasColors = null;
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
      var ratioBg = readabilityRatio(text, bg);
      var ratioSurface = readabilityRatio(text, surface);
      var worst = Math.min(
        ratioBg === null ? 21 : ratioBg,
        ratioSurface === null ? 21 : ratioSurface,
      );
      if (worst >= 4.5) {
        readEl.className = "bld-color-readability";
        readEl.textContent = "All text colours are easy to read. ✓";
      } else if (worst >= 3) {
        readEl.className = "bld-color-readability is-warn";
        readEl.textContent =
          "Some text may be hard to read on this background. A lighter text colour would help.";
      } else {
        readEl.className = "bld-color-readability is-warn";
        readEl.textContent =
          "Text will be hard to read on this background. Choose a much lighter text colour or a darker background.";
      }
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
          previewThemeColorVars = getBuilderColorVars();
          applyColorVarsToCanvas(previewThemeColorVars);
          updateColorReadability();
          toast(
            preset.label +
              " applied to the preview. Press Save colours to keep it.",
            "info",
            3400,
          );
        });
        presetsHost.appendChild(button);
      });
    }

    // Font pairing + button style preview live, exactly like a preset colour.
    var fontHost = document.getElementById("bldFontPairing");
    if (fontHost) {
      fontHost.querySelectorAll(".bld-font-card").forEach(function (card) {
        on(card, "click", function () {
          var wasActive = card.classList.contains("is-active");
          fontHost.querySelectorAll(".bld-font-card").forEach(function (item) {
            item.classList.remove("is-active");
          });
          if (!wasActive) card.classList.add("is-active");
          previewThemeColorVars = getBuilderColorVars();
          applyColorVarsToCanvas(previewThemeColorVars);
          toast(
            wasActive
              ? I18N.t(
                  "brand.fontCleared",
                  "Font pairing removed - your theme fonts are back.",
                )
              : I18N.t(
                  "brand.fontApplied",
                  "Font pairing applied - save the colour draft and go live to publish it.",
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
            btnStyleHost
              .querySelectorAll("button[data-style]")
              .forEach(function (item) {
                item.classList.remove("is-active");
              });
            if (!wasActive) button.classList.add("is-active");
            previewThemeColorVars = getBuilderColorVars();
            applyColorVarsToCanvas(previewThemeColorVars);
            toast(
              I18N.t(
                "brand.buttonApplied",
                "Button style applied - save the colour draft and go live to publish it.",
              ),
              "info",
              3200,
            );
          });
        });
    }

    // Logo & favicon upload: applies to the live site immediately.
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

    function applyCanvasBranding() {
      var logoSrc = brandingSrc(brandingState.logo);
      if (!logoSrc) return;
      var frameDoc =
        editor.Canvas && editor.Canvas.getDocument
          ? editor.Canvas.getDocument()
          : null;
      if (!frameDoc) return;
      frameDoc
        .querySelectorAll(
          '[data-bld-node="header.logo"] img, [data-bld-node="header.public-logo"] img',
        )
        .forEach(function (img) {
          img.src = logoSrc;
        });
    }

    function uploadBranding(field) {
      var pickInput = document.getElementById(
        field === "logo" ? "bldLogoInput" : "bldFaviconInput",
      );
      var pickedFile = pickInput && pickInput.files && pickInput.files[0];
      if (!pickedFile) return;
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
      if (!file) return;
      var form = new FormData();
      form.append(field, file, file.name || field + ".png");
      if (brandingStatus) brandingStatus.textContent = "Uploading " + field + "...";
      fetch(getEndpoints(activePage).saveBranding, {
        method: "POST",
        headers: { "X-CSRF-Token": CSRF },
        credentials: "same-origin",
        body: form,
      })
        .then(function (response) {
          return response.json().then(function (payload) {
            if (!response.ok || !payload || payload.success !== true) {
              throw new Error(
                (payload && payload.message) ||
                  "The " + field + " could not be uploaded.",
              );
            }
            return payload;
          });
        })
        .then(function (payload) {
          if (payload.branding) {
            brandingState.logo = String(payload.branding.logo || "");
            brandingState.favicon = String(payload.branding.favicon || "");
          }
          renderBranding();
          applyCanvasBranding();
          if (brandingStatus) {
            brandingStatus.textContent =
              field === "logo"
                ? I18N.t("brand.logoUpdated", "Logo updated on your live site.")
                : I18N.t(
                    "brand.faviconUpdated",
                    "Favicon updated on your live site.",
                  );
          }
        })
        .catch(function (error) {
          if (brandingStatus) {
            brandingStatus.textContent =
              error && error.message
                ? error.message
                : "The upload failed. Try again.";
          }
        })
        .finally(function () {
          if (input) input.value = "";
        });
    }

    on(document.getElementById("bldLogoInput"), "change", function () {
      uploadBranding("logo");
    });
    on(document.getElementById("bldFaviconInput"), "change", function () {
      uploadBranding("favicon");
    });

    window.__builderApplyBrandingState = function (branding) {
      brandingState.logo = String((branding && branding.logo) || "");
      brandingState.favicon = String((branding && branding.favicon) || "");
      renderBranding();
      applyCanvasBranding();
    };
    window.__builderApplyCanvasBranding = applyCanvasBranding;

    // Open: initialize preview from committed state
    on(openBtn, "click", function () {
      if (drawerEl.classList.contains("is-open")) {
        cancelColorPreview();
        drawerEl.classList.remove("is-open");
        return;
      }

      previewThemeColorVars = Object.assign({}, committedThemeColorVars);
      setBuilderColorControls(previewThemeColorVars);
      setBrandStyleControls(previewThemeColorVars);
      colorPreviewActive = true;
      drawerEl.classList.add("is-open");
      updateColorReadability();
    });

    // Cancel: restore committed state
    function cancelColorPreview() {
      colorPreviewActive = false;
      previewThemeColorVars = Object.assign({}, committedThemeColorVars);
      setBuilderColorControls(committedThemeColorVars);
      setBrandStyleControls(committedThemeColorVars);
      applyColorVarsToCanvas(committedThemeColorVars);
    }

    on(closeBtn, "click", function () {
      cancelColorPreview();
      drawerEl.classList.remove("is-open");
    });
    if (cancelBtn) {
      on(cancelBtn, "click", function () {
        cancelColorPreview();
        drawerEl.classList.remove("is-open");
      });
    }

    // Real-time color preview on input change
    var _colorApplyTimer = null;
    Object.keys(colorMap).forEach(function (inputId) {
      var el = document.getElementById(inputId);
      if (el) {
        on(el, "input", function () {
          clearTimeout(_colorApplyTimer);
          updateColorReadability();
          _colorApplyTimer = setTimeout(function () {
            previewThemeColorVars = getBuilderColorVars();
            applyColorVarsToCanvas(previewThemeColorVars);
          }, 300);
        });
      }
    });

    // Apply: save privately (does NOT affect the live site until Make colours live is pressed)
    on(applyBtn, "click", function () {
      var candidate = getBuilderColorVars();
      saveThemeColorSettings(candidate)
        .then(function () {
          committedThemeColorVars = Object.assign({}, candidate);
          previewThemeColorVars = Object.assign({}, candidate);
          colorPreviewActive = false;
          applyColorVarsToCanvas(candidate);
          drawerEl.classList.remove("is-open");
          setBrandDraftPending(true);
          toast("Colours saved privately. Press \u2018Make colours live\u2019 when you are ready.", "info", 5000);
        })
        .catch(function () {
          toast("Your colours could not be saved. Please try again.", "error");
          // Keep drawer open, keep preview visible, do not modify committed state
        });
    });

    // Publish: save draft then promote to published
    var publishColorsBtn = document.getElementById("bldColorPublish");
    if (publishColorsBtn) {
      on(publishColorsBtn, "click", function () {
        var candidate = getBuilderColorVars();
        publishColorsBtn.disabled = true;
        saveThemeColorSettings(candidate)
          .then(function (saveRes) {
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
              body: JSON.stringify({ expected_checksum: checksum }),
            });
          })
          .then(function () {
            committedThemeColorVars = Object.assign({}, candidate);
            previewThemeColorVars = Object.assign({}, candidate);
            colorPreviewActive = false;
            applyColorVarsToCanvas(candidate);
            drawerEl.classList.remove("is-open");
            setBrandDraftPending(false);
            toast("Your colours are now live.", "success", 4500);
          })
          .catch(function (err) {
            toast(
              (err && err.message ? err.message : "Your colours could not go live.") +
                " Press Save colours first, then try again.",
              "error",
              6000,
            );
          })
          .finally(function () {
            publishColorsBtn.disabled = false;
          });
      });
    }

    // Revert Draft: delete the saved colour draft and restore live colours
    var revertColorsBtn = document.getElementById("bldColorRevert");
    if (revertColorsBtn) {
      on(revertColorsBtn, "click", function () {
        revertColorsBtn.disabled = true;
        requestBuilderJson(getEndpoints(activePage).themeSettingsRevert, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": CSRF,
          },
          credentials: "same-origin",
          body: JSON.stringify({}),
        })
          .then(function (res) {
            var data = res && res.data ? res.data : {};
            var vars =
              data.color_vars && typeof data.color_vars === "object"
                ? data.color_vars
                : {};
            applyLoadedColorVars(vars);
            drawerEl.classList.remove("is-open");
            setBrandDraftPending(false);
            toast(
              "Colour changes discarded. Your live colours are back.",
              "success",
              4500,
            );
          })
          .catch(function (err) {
            toast(
              err && err.message
                ? err.message
                : "Could not revert your colour changes.",
              "error",
              6000,
            );
          })
          .finally(function () {
            revertColorsBtn.disabled = false;
          });
      });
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

  // â”€â”€ HTML Import Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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

  // â”€â”€ Server-validated export â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
  on(document.getElementById("tbExport"), "click", function () {
    saveDraft({ silent: true, force: true })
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

  // â”€â”€ Shortcuts modal close â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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

  // â”€â”€ Canvas Dark Mode Toggle â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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

  // â”€â”€ Grid Overlay Toggle â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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
