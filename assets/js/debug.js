/**
 * RoyalPanel Centralized Frontend Debug & Error Tracking
 *
 * Provides client-side error capture and structured console logging.
 * Remote reporting is opt-in (CONFIG.remoteReporting === true) because the
 * /ajax_data `client_side_error` action is not implemented server-side.
 * Includes: window.onerror, unhandledrejection, AJAX error interception.
 *
 * Load this file early (in <head>) to catch initialization errors.
 */
(function () {
  "use strict";

  // Prevent double initialization
  if (window.__RoyalPanelDebugLoaded) return;
  window.__RoyalPanelDebugLoaded = true;

  var CONFIG = {
    // Enable console logging
    enabled: true,
    // Log level: 'debug', 'info', 'warn', 'error'
    level: "debug",
    // Batch errors before flushing (ms)
    batchInterval: 5000,
    // Maximum queued errors per flush
    batchMax: 10,
    // Remote error reporting is opt-in only. The /ajax_data endpoint does not
    // implement the `client_side_error` action (it answers 400/403), so the
    // queue is drained locally unless a caller explicitly enables this flag.
    remoteReporting: false,
    // Server endpoint for error reporting (only used when remoteReporting is true)
    errorEndpoint: "/ajax_data",
    // Session info (populated on init)
    sessionUserId: null,
    sessionCsrf: null,
  };

  // Error queue for batching
  var errorQueue = [];
  var batchTimer = null;

  // -----------------------------------------------------------------------
  // Console Wrapper
  // -----------------------------------------------------------------------

  var originalConsole = {
    log: console.log.bind(console),
    warn: console.warn.bind(console),
    error: console.error.bind(console),
    info: console.info.bind(console),
    debug: console.debug.bind(console),
  };

  var levelOrder = {
    debug: 0,
    info: 1,
    log: 1,
    warn: 2,
    error: 3,
  };

  function shouldLog(level) {
    return (levelOrder[level] || 0) >= (levelOrder[CONFIG.level] || 0);
  }

  /**
   * Main public API - DebugLogger
   */
  window.DebugLogger = {
    /**
     * Log a debug message
     */
    debug: function (msg, data) {
      if (!shouldLog("debug")) return;
      originalConsole.debug("[RoyalPanel] " + msg, data || "");
    },

    /**
     * Log an info message
     */
    info: function (msg, data) {
      if (!shouldLog("info")) return;
      originalConsole.info("[RoyalPanel] " + msg, data || "");
    },

    /**
     * Log a warning
     */
    warn: function (msg, data) {
      if (!shouldLog("warn")) return;
      originalConsole.warn("[RoyalPanel] " + msg, data || "");
    },

    /**
     * Log an error
     */
    error: function (msg, data) {
      if (!shouldLog("error")) return;
      originalConsole.error("[RoyalPanel] " + msg, data || "");
      this.reportError(msg, (data && data.stack) || "", data);
    },

    /**
     * Send an error report to the server
     */
    reportError: function (message, stack, extra) {
      if (!CONFIG.enabled) return;

      errorQueue.push({
        message: message || "Unknown error",
        stack: stack || "",
        url: window.location.href,
        line: (extra && extra.line) || 0,
        col: (extra && extra.col) || 0,
        userAgent: navigator.userAgent,
        timestamp: new Date().toISOString(),
        userId: CONFIG.sessionUserId,
      });

      if (errorQueue.length >= CONFIG.batchMax) {
        flushErrorQueue();
      } else if (!batchTimer) {
        batchTimer = setTimeout(flushErrorQueue, CONFIG.batchInterval);
      }
    },

    /**
     * Mark a performance measurement point
     */
    mark: function (name) {
      if (window.performance && window.performance.mark) {
        window.performance.mark("[RoyalPanel] " + name);
      }
    },

    /**
     * Measure time between two marks
     */
    measure: function (name, startMark, endMark) {
      if (window.performance && window.performance.measure) {
        try {
          window.performance.measure(
            "[RoyalPanel] " + name,
            "[RoyalPanel] " + startMark,
            "[RoyalPanel] " + endMark
          );
        } catch (e) {
          // Ignore measurement errors
        }
      }
    },

    /**
     * Initialize the debugger with session data
     */
    init: function (options) {
      if (options) {
        if (options.level) CONFIG.level = options.level;
        if (options.enabled !== undefined) CONFIG.enabled = options.enabled;
        if (options.userId) CONFIG.sessionUserId = options.userId;
        if (options.csrfToken) CONFIG.sessionCsrf = options.csrfToken;
        if (options.remoteReporting !== undefined) {
          CONFIG.remoteReporting = options.remoteReporting === true;
        }
      }

      if (CONFIG.enabled) {
        this.info("DebugLogger initialized", {
          level: CONFIG.level,
          userId: CONFIG.sessionUserId,
          url: window.location.href,
        });
      }
    },
  };

  // -----------------------------------------------------------------------
  // Flush queued errors to server
  // -----------------------------------------------------------------------

  function flushErrorQueue() {
    if (batchTimer) {
      clearTimeout(batchTimer);
      batchTimer = null;
    }

    if (errorQueue.length === 0) return;

    var batch = errorQueue.splice(0, CONFIG.batchMax);

    // Remote reporting is disabled by default: never hit /ajax_data with an
    // unsupported `client_side_error` action (it would answer 400/403).
    if (CONFIG.remoteReporting !== true) {
      errorQueue.length = 0;
      return;
    }

    // Send via fetch (don't use jQuery to avoid circular issues)
    try {
      var formData = new URLSearchParams();
      formData.append("action", "client_side_error");

      // Send the most recent error
      var lastError = batch[batch.length - 1];
      formData.append("error", lastError.message);
      formData.append("stack", lastError.stack);
      formData.append("url", lastError.url);
      formData.append("line", lastError.line);
      formData.append("col", lastError.col);
      formData.append("userAgent", lastError.userAgent);

      if (CONFIG.sessionCsrf) {
        formData.append("csrf_token", CONFIG.sessionCsrf);
      }

      navigator.sendBeacon(CONFIG.errorEndpoint, formData);
    } catch (e) {
      originalConsole.warn(
        "[RoyalPanel] Failed to send error report:",
        e
      );
    }
  }

  // -----------------------------------------------------------------------
  // Global Error Handlers
  // -----------------------------------------------------------------------

  if (CONFIG.enabled) {
    // Capture uncaught JavaScript errors
    window.onerror = function (message, source, lineno, colno, error) {
      var stack = error && error.stack ? error.stack : "";
      var errorData = {
        line: lineno || 0,
        col: colno || 0,
        stack: stack,
      };
      originalConsole.error(
        "[RoyalPanel] Uncaught error:",
        message,
        "at",
        source,
        "line",
        lineno
      );
      DebugLogger.reportError(
        String(message) + " (" + source + ":" + lineno + ")",
        stack,
        errorData
      );
      // Let the default handler run as well
      return false;
    };

    // Capture unhandled promise rejections
    window.addEventListener("unhandledrejection", function (event) {
      var reason = event.reason;
      var message =
        reason && reason.message ? reason.message : String(reason);
      var stack = reason && reason.stack ? reason.stack : "";
      originalConsole.error(
        "[RoyalPanel] Unhandled Promise rejection:",
        message
      );
      DebugLogger.reportError(
        "Unhandled Promise: " + message,
        stack,
        {}
      );
    });
  }

  // -----------------------------------------------------------------------
  // AJAX Error Interception (via jQuery)
  // -----------------------------------------------------------------------

  if (typeof jQuery !== "undefined" && CONFIG.enabled) {
    try {
      jQuery(document).ajaxError(function (event, jqXHR, settings, thrownError) {
        if (!settings || !settings.url) return;

        // Skip our own error reporting endpoint to avoid loops
        if (
          settings.url.indexOf("client_side_error") !== -1 ||
          settings.url.indexOf("debug_fetch") !== -1
        ) {
          return;
        }

        var errorMsg =
          "AJAX Error: " +
          (thrownError || "Unknown") +
          " [" +
          (jqXHR.status || 0) +
          "] " +
          settings.url;

        originalConsole.warn("[RoyalPanel] " + errorMsg);

        // Only report server errors (5xx) or network errors
        if (!jqXHR.status || jqXHR.status >= 500) {
          DebugLogger.reportError(errorMsg, "", {
            url: settings.url,
            method: settings.type || "GET",
            status: jqXHR.status,
          });
        }
      });
    } catch (e) {
      originalConsole.warn("[RoyalPanel] Failed to attach AJAX error handler");
    }
  }

  // -----------------------------------------------------------------------
  // Auto-initialize on DOMContentLoaded with meta tags
  // -----------------------------------------------------------------------

  document.addEventListener("DOMContentLoaded", function () {
    // Try to read CSRF token from meta tag
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    if (csrfMeta) {
      CONFIG.sessionCsrf = csrfMeta.getAttribute("content");
    }

    DebugLogger.debug("DebugLogger ready", {
      url: window.location.href,
      level: CONFIG.level,
    });
  });
})();
