(function () {
  "use strict";

  // Local-only event recorder for the Theme Builder redesign (Phase 0.4).
  // Events are kept in memory (last 200) and logged to the console only when
  // the page is opened with ?debug. Nothing is sent over the network, and no
  // personal, customer or order data may be passed as a property.
  var MAX_EVENTS = 200;
  var ALLOWED = {
    "page.opened": true,
    "publish.started": true,
    "publish.finished": true,
    "error.shown": true,
    "look.changed": true,
    "mode.switched": true,
    "undo.used": true,
    "help.opened": true,
  };
  var events = [];
  var debugMode = /[?&]debug(=|&|$)/.test(window.location.search);

  function track(name, props) {
    if (!ALLOWED[name]) return false;
    var safeProps = {};
    if (props && typeof props === "object") {
      Object.keys(props).forEach(function (key) {
        var value = props[key];
        // Only short scalar values. Objects and long strings are dropped so
        // free text (which may contain customer data) is never recorded.
        if (
          (typeof value === "string" && value.length <= 40) ||
          typeof value === "number" ||
          typeof value === "boolean"
        ) {
          safeProps[key] = value;
        }
      });
    }
    var record = { name: name, props: safeProps, at: Date.now() };
    events.push(record);
    if (events.length > MAX_EVENTS) events.shift();
    if (debugMode && window.console && console.log) {
      console.log("[builder:telemetry]", name, safeProps);
    }
    return true;
  }

  window.BuilderTelemetry = {
    track: track,
    recent: function () {
      return events.slice();
    },
  };
})();
