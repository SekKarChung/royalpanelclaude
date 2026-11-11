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
    "upload.libraryOnly":
      "Picture uploaded. Select an element to use it.",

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
    "nudge.defaultLayout":
      "This page uses the default layout. Add a section to customize it.",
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
    "chrome.lightOff": "Dark editor theme on.",

    // Page outline
    "outline.renamed": 'Renamed to "{name}".',
    "outline.customOnly": "Only your own sections and elements can be renamed here.",

    // Ready-made pages and section replacement
    "templates.replaced":
      "Ready-made page applied. Use Undo if you change your mind.",
    "section.replaced":
      "Section replaced with {name}. Use Undo if you change your mind.",

    // Leave guard
    "leave.saveAndLeave": "Save & leave",
    "leave.withoutSaving": "Leave without saving",
    "leave.stay": "Stay here",
    // Designer v2 (Studio Home, banner, cards)
    "designer.home.title": "Website designer",
    "designer.home.searchLabel": "Search for what you want to do",
    "designer.home.searchPlaceholder": "For example: change my logo, publish, phone, undo",
    "designer.home.nextLabel": "Recommended next step",
    "designer.home.viewSite": "View my website",
    "designer.home.question": "What would you like to do?",
    "designer.banner.private": "You are editing private changes. Customers cannot see them until you Publish.",
    "designer.card.look": "Change my colours and logo",
    "designer.card.pages": "Edit a page",
    "designer.card.add": "Add an announcement or section",
    "designer.card.phone": "See it on my phone",
    "designer.card.makeover": "Start from a ready-made page",
    "designer.card.history": "Go back to an earlier version",
    "designer.card.help": "Get help",
    "designer.card.pro": "Pro tools (optional)",
  };

  // Round 3 / F4: plain-language search synonyms for Ctrl+K search.
  // Beginners search for what they see, not for our internal names.
  var SEARCH_SYNONYMS = {
    colour: "brand colour colors palette theme",
    color: "brand colour colors palette theme",
    colours: "brand colour colors palette theme",
    colors: "brand colour colors palette theme",
    words: "text headline content edit",
    photo: "image picture upload",
    picture: "image photo upload",
    menu: "header navigation nav",
    phone: "mobile preview qr",
    mobile: "phone preview",
    live: "publish go live public online",
    public: "publish go live live",
    publish: "go live public live",
    undo: "restore revert back mistake",
    mistake: "undo restore revert",
    font: "text typography size",
    spacing: "size width margin padding",
    banner: "hero welcome section",
    button: "cta link click",
    sale: "pricing services offer",
    backup: "export download copy",
    tips: "help guide tour",
    logo: "brand logo favicon picture image",
    cart: "order orders services pricing",
    rates: "pricing services plans prices cost",
    contact: "contact form support ticket whatsapp telegram",
    login: "auth login signin member",
    signup: "auth register join member",
    footer: "bottom links copyright footer"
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
    synonyms: SEARCH_SYNONYMS,
  };
})();
