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
      "Theme Builder database migration is required. Missing columns or tables: " +
      (bootstrap.schemaMissing || []).join(", ") +
      ". Run the latest migration SQL and reload.";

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
      blockData: base + "/block-data",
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
    publishing: { label: "Publishing..." },
    published: { label: "Published" },
    error: { label: "Save failed" },
  };
  function setStatus(state) {
    if (!STATES[state]) return;
    statusEl.dataset.state = state === "publishing" ? "saving" : state;
    statusLabel.textContent = STATES[state].label;
  }

  function updatePageStateBadge(pageSlug) {
    pageSlug = normalizePageSlug(pageSlug || activePage);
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

    function setPanelCollapsed(side, collapsed) {
      var bodyClass = side + "-panel-collapsed";
      var button = side === "left" ? blocksToggle : inspectorToggle;
      document.body.classList.toggle(bodyClass, collapsed);
      if (button) {
        button.classList.toggle("is-active", !collapsed);
        button.setAttribute("aria-pressed", collapsed ? "false" : "true");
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
      setPanelCollapsed("left", true);
      setPanelCollapsed("right", true);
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
    });

    on(helpButton, "click", function () {
      var shortcuts = document.getElementById("bldShortcutsModal");
      var close = document.getElementById("bldShortcutsClose");
      openBuilderModal(shortcuts, close);
    });
    on(showWelcomeButton, "click", function () {
      var shortcuts = document.getElementById("bldShortcutsModal");
      closeBuilderModal(shortcuts);
      showWelcomeGuide();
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
      className.indexOf("builder-drag-handle") !== -1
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

    if (Array.isArray(c.components)) {
      next.components = c.components.map(cleanComponent).filter(Boolean);
    }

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

      normalized.sections[sectionKey] = {
        before: Array.isArray(section.before) ? section.before : [],
        after: Array.isArray(section.after) ? section.after : legacyComponents,
      };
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

  if (audienceSelect) {
    on(audienceSelect, "change", function () {
      if (activePage === "header") {
        loadPageContent("header", false);
      }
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
        "Session expired. Sign in again, then reopen the builder.",
        "error",
        8000,
      );
      return;
    }

    var detailText = formatValidationErrors(error && error.details);
    var message =
      error && error.message ? error.message : "Builder request failed.";

    showBuilderErrorPanel(message, detailText);
    toast(
      detailText ? message + " Open Details for the exact cause." : message,
      "error",
      8000,
    );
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

  function collectSectionPatches() {
    var result = {};
    var wrapper = editor.DomComponents.getWrapper();

    var expectedSections = BUILDER_SECTIONS[activePage] || {};
    var seenSections = {};

    wrapper.components().each(function (section) {
      var attrs = section.getAttributes();
      var sectionKey = attrs["data-bld-key"];
      if (
        !sectionKey ||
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

      result[sectionKey] = {
        before: before,
        after: after,
      };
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

    return models.map(serializeCssRule).filter(function (rule) {
      if (!Array.isArray(rule.selectors) || rule.selectors.length === 0) {
        return false;
      }
      if (Object.keys(rule.style).length === 0) {
        return false;
      }
      // Only keep rules with stable class selectors
      var allStable = rule.selectors.every(function (sel) {
        var name = (sel.name || sel || "").toString();
        return /^bld-i-bld-[a-z0-9-]{8,64}$/.test(name);
      });
      if (!allStable) {
        throw new Error(
          "Builder styles could not be serialized. No data was saved.",
        );
      }
      return true;
    });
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
            "Use the Design tab for theme elements. Advanced CSS is available for custom blocks only.",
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

  // -- Block search filter -----
  function setupBlockSearch() {
    var input = $("#blockSearch");
    var empty = document.getElementById("blockSearchEmpty");
    var _searchTimer = null;
    on(input, "input", function () {
      clearTimeout(_searchTimer);
      _searchTimer = setTimeout(function () {
        var q = (input.value || "").trim().toLowerCase();
        // Hide/show individual blocks by label match
        $$("#blocksContainer .gjs-block").forEach(function (b) {
          var label = (b.textContent || "").toLowerCase();
          b.style.display = !q || label.indexOf(q) !== -1 ? "" : "none";
        });
        // Hide category headers when ALL blocks inside are hidden
        $$("#blocksContainer .gjs-block-category").forEach(function (cat) {
          var blocks = cat.querySelectorAll(".gjs-block");
          var anyVisible = Array.prototype.some.call(blocks, function (b) {
            return b.style.display !== "none";
          });
          cat.style.display = anyVisible ? "" : "none";
        });
        if (empty) {
          var visibleCount = $$("#blocksContainer .gjs-block").filter(
            function (block) {
              return block.style.display !== "none";
            },
          ).length;
          empty.hidden = visibleCount > 0 || !q;
        }
      }, 200);
    });
  }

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

  function addBlockById(blockId) {
    if (_isLoading || isPublishing || document.body.classList.contains("builder-is-busy")) {
      toast("Please wait until the page is ready.", "info", 2400);
      return;
    }

    var block = editor.BlockManager.get(blockId);
    if (!block || block.get("hidden")) {
      toast("This element is not available on the selected page.", "warn", 3500);
      return;
    }

    var section = componentSection(editor.getSelected());
    if (!section) {
      section = firstEditableSection(editor.DomComponents.getWrapper());
    }
    if (!section) {
      toast("This page has no editable area for new elements.", "warn", 4500);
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
    markDirty();
    toast((block.get("label") || "Element") + " added.", "success", 2200);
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

      if (crumbDevice) {
        crumbDevice.textContent = normalizedName;
      }

      if (canvasEl) {
        canvasEl.dataset.device = normalizedName.toLowerCase();
      }
    }

    $$(".tb-device").forEach(function (btn) {
      on(btn, "click", function () {
        var deviceName = normalizeDeviceName(btn.dataset.device);
        editor.setDevice(deviceName);
        syncDeviceUi(deviceName);
        scheduleCanvasGeometryRefresh();
      });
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

  function currentLogicalWidth() {
    var device = editor.getDevice();
    if (device === "Tablet") return 768;
    if (device === "Mobile") return 375;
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
      frame.style.transform = "scale(" + zoom / 100 + ")";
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
          "Page content is still loading. Wait a moment and try again.",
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

  // -- Publish -----
  on($("#tbPublish"), "click", function () {
    var publishPage = normalizePageSlug(currentPage());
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
      isPublishing = true;
      setBuilderBusy(true);
      saveDraft({ silent: true, force: true })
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
            fadeStatus();
            toast(
              "Published version " + publishResponse.version + " successfully.",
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
    "style:update trait:value";

  editor.on(BUILDER_CHANGE_EVENTS, function () {
    if (_isLoading || isHydratingPreview || isPublishing) return;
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
        "Theme content is locked. Add blocks around it instead of deleting it.",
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
          var by = escapeHtml(String(item.published_by || "?"));
          html +=
            '<li style="display:flex;align-items:center;justify-content:space-between;padding:10px 12px;border-bottom:1px solid var(--bld-line);">';
          html +=
            "<div><strong>Version " +
            ver +
            '</strong><br><span style="font-size:11px;color:var(--bld-fg-mute);">' +
            ts +
            " &middot; " +
            chk +
            " &middot; by " +
            by +
            "</span></div>";
          html +=
            '<button type="button" class="tb-btn" data-version="' +
            ver +
            '" style="font-size:12px;">Restore to draft</button>';
          html += "</li>";
        });
        html += "</ul>";
        historyBody.innerHTML = html;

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
              setBuilderBusy(true);
              requestBuilderJson(getEndpoints(page).restoreVersion, {
                method: "POST",
                headers: {
                  "Content-Type": "application/json",
                  "X-CSRF-Token": CSRF,
                },
                credentials: "same-origin",
                body: JSON.stringify({ version: selectedVersion }),
              })
                .then(function (restoreRes) {
                  if (restoreRes && restoreRes.success) {
                    closeBuilderModal(historyModal);
                    toast(
                      "Version " + selectedVersion + " restored to draft.",
                      "success",
                      3000,
                    );
                    return loadPageContent(currentPage(), false);
                  } else {
                    toast(
                      restoreRes && restoreRes.message
                        ? restoreRes.message
                        : "Failed to restore version.",
                      "error",
                      5000,
                    );
                  }
                })
                .catch(handleBuilderRequestError)
                .finally(function () {
                  setBuilderBusy(false);
                  toggleAudienceSelect();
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
        "Theme elements cannot be deleted. Use Backspace only while editing text.",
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
    refreshSelectionActions();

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
          '</p><p style="margin:16px 0 0;font-size:12px;color:#bbb;">Tip: Try the <strong>Page Templates</strong> category for pre-built sections</p></div>',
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

    if (doc.body) {
      doc.body.className = isGuestPage
        ? "builder-preview-mode builder-preview-guest"
        : "dashboard-body builder-preview-mode builder-preview-auth";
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
        ".gjs-selected { outline: 2px solid #3b82f6 !important; outline-offset: -2px; }",
        ".gjs-hovered { outline: 2px dashed #93c5fd !important; outline-offset: -2px; }",
        "[data-gjs-type] { min-height: 20px; transition: outline 0.15s ease; }",
        ".empty-canvas-placeholder { pointer-events: none; user-select: none; }",
        ".gjs-droppable { outline: 2px dashed #4ade80 !important; outline-offset: -3px; background: rgba(74,222,128,0.08) !important; box-shadow: inset 0 0 0 1px rgba(74,222,128,0.25) !important; transition: outline 0.1s ease, background 0.1s ease, box-shadow 0.1s ease; }",
        ".gjs-droppable-over { outline: 2px solid #22c55e !important; outline-offset: -2px; background: rgba(34,197,94,0.12) !important; }",
        ".builder-drag-handle:active { cursor: grabbing !important; }",
        ".builder-drag-handle:hover { background: rgba(255,255,255,0.95) !important; color: #1f2937 !important; }",
        ".builder-action-overlay button:hover { background: #f3f4f6 !important; border-color: #9ca3af !important; }",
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
      });
    }
    setupTabs();
    setupBlockSearch();
    setupDevices();
    setupPageSelector();
    refreshUndoRedo();

    // Load page content: saved layout first, then preview fallback
    // Note: injectCanvasStyles() is called after loadPageContent resolves below.
    var initialLoadPage = initialPage;
    editor.trigger("smm:page-changed", initialLoadPage);
    loadThemeColorSettings()
      .catch(function () {
        // Theme settings are optional; proceed with defaults if unavailable
      })
      .then(function () {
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
          wrapper.set("droppable", false);
        }
        injectCanvasStyles();
        setTimeout(function () {
          injectCanvasStyles();
          updateEmptyState();
          updateCanvasScale();
          // Re-apply canvas colors after setComponents and stylesheet injection.
          if (typeof _applyCanvasColors === "function") {
            _applyCanvasColors();
          }
        }, 350);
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
        "</code>. They will be lost if you leave now.",
      okText: "Discard & leave",
      cancelText: "Stay here",
      danger: true,
    }).then(function (ok) {
      if (ok) window.location.href = href;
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
  document.addEventListener("keydown", function (e) {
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

    // Help modal â€” '?' key (only if no text field is focused)
    if (
      e.key === "?" &&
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
      !document.activeElement.matches("input,textarea,select") &&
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
      var activeElement = document.activeElement;
      var isEditingField =
        activeElement &&
        (activeElement.matches("input,textarea,select") ||
          activeElement.isContentEditable);
      if (!isEditingField && !_isRteActive) {
        var backButton = document.getElementById("tbBack");
        if (backButton) backButton.click();
      }
    }
  });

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

    // Open: initialize preview from committed state
    on(openBtn, "click", function () {
      if (drawerEl.classList.contains("is-open")) {
        cancelColorPreview();
        drawerEl.classList.remove("is-open");
        return;
      }

      previewThemeColorVars = Object.assign({}, committedThemeColorVars);
      setBuilderColorControls(previewThemeColorVars);
      colorPreviewActive = true;
      drawerEl.classList.add("is-open");
    });

    // Cancel: restore committed state
    function cancelColorPreview() {
      colorPreviewActive = false;
      previewThemeColorVars = Object.assign({}, committedThemeColorVars);
      setBuilderColorControls(committedThemeColorVars);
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
          _colorApplyTimer = setTimeout(function () {
            previewThemeColorVars = getBuilderColorVars();
            applyColorVarsToCanvas(previewThemeColorVars);
          }, 300);
        });
      }
    });

    // Apply: save draft only (does NOT affect live site until Publish Colors is pressed)
    on(applyBtn, "click", function () {
      var candidate = getBuilderColorVars();
      saveThemeColorSettings(candidate)
        .then(function () {
          committedThemeColorVars = Object.assign({}, candidate);
          previewThemeColorVars = Object.assign({}, candidate);
          colorPreviewActive = false;
          applyColorVarsToCanvas(candidate);
          drawerEl.classList.remove("is-open");
          toast("Color draft saved. Press \u2018Publish Colors\u2019 to apply to the live site.", "info", 5000);
        })
        .catch(function () {
          toast("Failed to save global colors.", "error");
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
            toast("Global colors published to the live site.", "success", 4500);
          })
          .catch(function (err) {
            toast(
              (err && err.message ? err.message : "Failed to publish colors.") +
                " Save draft first then retry.",
              "error",
              6000,
            );
          })
          .finally(function () {
            publishColorsBtn.disabled = false;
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
