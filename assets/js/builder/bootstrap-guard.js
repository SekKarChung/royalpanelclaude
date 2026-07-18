(function () {
  "use strict";

  var state = {
    ready: false,
    failed: false,
    timer: null,
  };

  var ERROR_CATEGORIES = {
    BOOTSTRAP_JSON_INVALID: "Bootstrap configuration is invalid.",
    GRAPESJS_MISSING: "GrapesJS library failed to load.",
    EDITOR_LOAD_TIMEOUT: "Editor did not become ready in time.",
    PREVIEW_LOAD_FAILED: "Page preview could not be loaded.",
    AUTH_EXPIRED: "Your session has expired. Please log in again.",
  };

  function textFromError(value) {
    if (!value) return "Unknown JavaScript error.";
    if (value.message) return String(value.message);
    return String(value);
  }

  function showFailure(message) {
    if (state.ready || state.failed) return;
    state.failed = true;

    var loader = document.getElementById("canvasLoader");
    if (loader) {
      loader.hidden = true;
    }

    var panel = document.getElementById("builderErrorPanel");
    if (panel) {
      var title = panel.querySelector(".builder-error-panel__title");
      var details = panel.querySelector(".builder-error-panel__details");
      if (title) title.textContent = "Builder failed to start";
      if (details) {
        details.textContent =
          message +
          "\nReload the page. If this repeats, check the browser console and network responses.";
      }
      panel.classList.add("is-visible");
    }
  }

  window.ThemeBuilderBoot = {
    markReady: function () {
      state.ready = true;
      if (state.timer !== null) {
        clearTimeout(state.timer);
        state.timer = null;
      }
    },
    fail: function (message) {
      if (state.ready) {
        // Post-ready errors use the builder error panel but do not replace UI
        var panel = document.getElementById("builderErrorPanel");
        if (panel) {
          var details = panel.querySelector(".builder-error-panel__details");
          if (details) details.textContent = String(message);
          panel.classList.add("is-visible");
        }
        return;
      }
      showFailure(message);
    },
    ERROR_CATEGORIES: ERROR_CATEGORIES,
  };

  window.addEventListener("error", function (event) {
    showFailure(textFromError(event.error || event.message));
  });

  window.addEventListener("unhandledrejection", function (event) {
    showFailure(textFromError(event.reason));
  });

  state.timer = setTimeout(function () {
    showFailure("Builder startup exceeded 15 seconds.");
  }, 15000);
})();
