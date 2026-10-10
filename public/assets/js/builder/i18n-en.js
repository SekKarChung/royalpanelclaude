/**
 * RoyalPanel Theme Builder - English copy dictionary.
 *
 * All redesign wording lives here so copy changes never require logic edits.
 * Usage:
 *   BuilderI18n.t("upload.failed")                      -> dictionary string
 *   BuilderI18n.t("upload.failed", "Fallback text")     -> fallback when the
 *                                                          key is missing
 *   BuilderI18n.t("version.restored", "fallback", {version: 3})
 *                                                       -> {placeholders} filled
 *
 * Both editor-app.js and friendly-inspector.js consume window.BuilderI18n and
 * fall back to their inline English text when this file is not loaded.
 */
(function () {
  "use strict";

  var STRINGS = {
    // Picture uploads / My uploads (Edit panel picture picker)
    "upload.pickedPicture":
      "Picture uploaded and added. Add a description below so everyone understands it.",
    "upload.failed":
      "The picture could not be uploaded. Try again in a moment.",
    "uploads.empty":
      "No uploads yet - the first picture you upload will appear here.",
    "uploads.loadFailed": "Your uploaded pictures could not be loaded.",

    // Restore points
    "version.previewing": "Previewing restore point",
    "version.restored":
      "Restore point {version} restored to your draft. Press Go live to make it public.",
    "version.backToDraft": "Back on your current draft.",

    // Saved sections
    "myblocks.saved":
      "Section saved. Find it under Saved sections in the Add panel on any page.",
    "myblocks.inserted": "Added from Saved sections.",
    "myblocks.needSelection":
      "Select one of your own sections on the page first (built-in theme parts cannot be saved).",

    // Gentle nudges
    "nudge.emptyPage":
      "This page still looks empty - open the Add panel and drop in your first ready-made section.",
    "nudge.services":
      "Your Services page uses the default layout. Add a pricing section from the Add panel to make it your own.",

    // Brand & colours
    "brand.fontApplied":
      "Font pairing applied. It stays private until you press Make colours live.",
    "brand.fontCleared": "Font pairing removed - your theme fonts are back.",
    "brand.buttonApplied":
      "Button style applied. It stays private until you press Make colours live.",
    "brand.logoUpdated": "Your live site now shows the new logo.",
    "brand.faviconUpdated": "Your live site now shows the new favicon.",

    // Editor appearance toggles
    "chrome.biggerOn": "Bigger editor text on.",
    "chrome.biggerOff": "Bigger editor text off.",
    "chrome.lightOn": "Light editor theme on.",
    "chrome.lightOff": "Light editor theme off.",

    // Page outline
    "outline.renamed": 'Renamed to "{name}".',
    "outline.customOnly": "Only your own sections and elements can be renamed here.",

    // Ready-made pages
    "templates.replaced":
      "Ready-made page applied. Use Undo if you change your mind.",

    // Leave guard
    "leave.saveAndLeave": "Save & leave",
    "leave.withoutSaving": "Leave without saving",
    "leave.stay": "Stay here",
  };

  function t(key, fallback, vars) {
    var value = Object.prototype.hasOwnProperty.call(STRINGS, key)
      ? STRINGS[key]
      : fallback !== undefined
        ? fallback
        : key;
    if (vars) {
      Object.keys(vars).forEach(function (name) {
        value = String(value)
          .split("{" + name + "}")
          .join(String(vars[name]));
      });
    }
    return value;
  }

  window.BuilderI18n = {
    strings: STRINGS,
    t: t,
  };
})();
