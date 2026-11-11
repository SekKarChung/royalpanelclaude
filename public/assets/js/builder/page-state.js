(function (root) {
  "use strict";

  function createStore(normalizePageSlug) {
    var states = Object.create(null);
    function get(pageSlug) {
      var slug = normalizePageSlug(pageSlug);
      if (!states[slug]) {
        states[slug] = {
          dirty: false,
          savedChecksum: null,
          loadedChecksum: null,
          loadedStatus: null,
          lastSavedAt: null,
          autoSaveDueAt: null,
          revision: 0,
          savePromise: Promise.resolve(),
          previewMode: ["login", "signup", "resetpassword", "verify"].indexOf(slug) !== -1 ? "guest" : "auth",
        };
      }
      return states[slug];
    }
    return { states: states, get: get };
  }

  root.ThemeBuilderPageState = Object.freeze({ createStore: createStore });
})(window);
