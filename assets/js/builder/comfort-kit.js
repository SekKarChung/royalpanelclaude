(function () {
  "use strict";

  // Comfort Kit: gestures people already know from other apps.
  // Presentation only. It never saves, publishes, or edits the layout itself:
  // every action is forwarded to a control that already exists on the page.

  var ACCEPTED_TYPES = ["image/png", "image/jpeg", "image/gif", "image/webp"];
  var LIMITS = { headline: 60, button: 25, text: 300 };
  var GOOD_COPY = {
    headline: "Good length for a headline.",
    button: "Good length for a button.",
    text: "Good length for a paragraph."
  };
  var LONG_COPY = {
    headline: "Long for a headline: it may take 3 lines on a phone.",
    button: "Long for a button: it may be cut off on a phone.",
    text: "Long paragraph: consider splitting it in two."
  };
  var TIP_DELAY_MS = 450;
  var TIP_SCOPE = ".builder-topbar, .builder-rail, .bld-floating-toolbar, .canvas-footer";
  var TIP_TARGET = "button, a, [role='button']";
  var MOD = typeof navigator !== "undefined" && /Mac|iPhone|iPad/.test(String(navigator.platform || ""))
    ? "Cmd"
    : "Ctrl";

  // key -> [title, explanation, shortcut]. "Mod" becomes Ctrl or Cmd.
  var TIPS = {
    tbBack: ["Exit", "Leaves the designer and returns to your themes.", ""],
    bldEasyPageButton: ["Change page", "Opens the list of pages so you can pick another page to edit.", ""],
    tbUndo: ["Undo", "Takes back your last change on this page.", "Mod Z"],
    tbRedo: ["Redo", "Puts back the change you just undid.", "Mod Shift Z"],
    tbSave: ["Save", "Keeps your changes private. Customers do not see them until you publish.", "Mod S"],
    tbPublish: ["Review & publish", "Shows what will change, then puts it on your live website when you confirm.", "Mod Shift S"],
    tbMoreToggle: ["More tools", "Restore points, editor colours and other tools you rarely need.", ""],
    ftMoveUp: ["Move up", "Moves the selected part one place higher on the page.", "Alt Up"],
    ftMoveDown: ["Move down", "Moves the selected part one place lower on the page.", "Alt Down"],
    ftDuplicate: ["Make a copy", "Adds an identical copy of the selected part.", "Mod D"],
    ftSwap: ["Swap design", "Replaces this section with a different ready-made design. Undo brings the old one back.", ""],
    ftHideDevice: ["Hide on this device", "Hides the selected part on the device size you are previewing. Click again to show it.", ""],
    ftDelete: ["Delete", "Removes the selected part from this page. You can undo it.", "Delete"],
    ftEdit: ["Edit", "Opens the Edit panel to change words, pictures and colours.", ""],
    "device:Desktop": ["Desktop preview", "Shows the page as it looks on a computer.", ""],
    "device:Tablet": ["Tablet preview", "Shows the page as it looks on a tablet.", ""],
    "device:Mobile": ["Phone preview", "Shows the page as it looks on a phone. Most customers visit on a phone.", ""],
    "rail:pages": ["Pages", "Choose which page to edit.", ""],
    "rail:add": ["Add", "Add ready-made sections such as banners, pricing and FAQ.", ""],
    "rail:brand": ["Site style", "Logo, colours, fonts and buttons for your whole website.", ""],
    "rail:help": ["Help", "Answers, short guides and keyboard shortcuts.", ""]
  };

  // Each item forwards to an existing control. That control's own hidden and
  // disabled state decides whether the item is offered.
  var MENU_ITEMS = [
    { key: "edit", source: "ftEdit", label: "Edit words and look", icon: "fa-solid fa-pen", keys: "" },
    { key: "copy", source: "ftDuplicate", label: "Make a copy", icon: "fa-regular fa-copy", keys: "Mod D" },
    { key: "swap", source: "ftSwap", label: "Swap design", icon: "fa-solid fa-arrows-rotate", keys: "" },
    { key: "up", source: "ftMoveUp", label: "Move up", icon: "fa-solid fa-arrow-up", keys: "" },
    { key: "down", source: "ftMoveDown", label: "Move down", icon: "fa-solid fa-arrow-down", keys: "" },
    { key: "hide", source: "ftHideDevice", label: "Hide or show on this device", icon: "fa-regular fa-eye-slash", keys: "" },
    { separator: true },
    { key: "delete", source: "ftDelete", label: "Delete", icon: "fa-regular fa-trash-can", keys: "Delete", danger: true },
    { separator: true },
    { key: "undo", source: "tbUndo", label: "Undo last change", icon: "fa-solid fa-rotate-left", keys: "Mod Z" }
  ];

  function noop() {}

  function clean(value) {
    return String(value == null ? "" : value).replace(/\s+/g, " ").trim();
  }

  function clamp(value, min, max) {
    return Math.max(min, Math.min(max, value));
  }

  function keysText(keys) {
    return clean(keys).replace(/\bMod\b/g, MOD);
  }

  // ---- Pure helpers (unit tested) -------------------------------------

  function kindFor(tagName, classNames) {
    var tag = String(tagName || "").toLowerCase();
    if (/^h[1-6]$/.test(tag)) return "headline";
    if (tag === "button" || tag === "a") return "button";
    if (/(^|[\s_-])(btn|button)([\s_-]|$)/i.test(String(classNames || ""))) return "button";
    return "text";
  }

  function textMeter(length, kind) {
    var key = Object.prototype.hasOwnProperty.call(LIMITS, kind) ? kind : "text";
    var limit = LIMITS[key];
    var count = Math.max(0, Math.floor(Number(length) || 0));
    if (count === 0) {
      return { state: "empty", percent: 0, message: "No words yet. Type here to fill this in." };
    }
    var counted = count + " character" + (count === 1 ? "" : "s") + ". ";
    if (count <= limit) {
      return { state: "good", percent: Math.round((count / limit) * 100), message: counted + GOOD_COPY[key] };
    }
    return { state: "long", percent: 100, message: counted + LONG_COPY[key] };
  }

  function tipFor(key, label, title) {
    if (Object.prototype.hasOwnProperty.call(TIPS, key)) {
      var known = TIPS[key];
      return { title: known[0], body: known[1], keys: keysText(known[2]) };
    }
    var heading = clean(label);
    var body = clean(title);
    if (!heading && !body) return null;
    if (!heading) {
      heading = body;
      body = "";
    }
    if (body === heading) body = "";
    return { title: heading, body: body, keys: "" };
  }

  // read(id) -> { present, hidden, disabled } for an existing control.
  function menuModel(read) {
    var out = [];
    MENU_ITEMS.forEach(function (item) {
      if (item.separator) {
        if (out.length && !out[out.length - 1].separator) out.push({ separator: true });
        return;
      }
      var state = read(item.source) || {};
      if (!state.present || state.hidden) return;
      out.push({
        key: item.key,
        source: item.source,
        label: item.label,
        icon: item.icon,
        keys: keysText(item.keys),
        danger: item.danger === true,
        disabled: state.disabled === true
      });
    });
    while (out.length && out[out.length - 1].separator) out.pop();
    return out;
  }

  // Keeps a box of width x height inside the window, 8 px from every edge.
  function placeMenu(x, y, width, height, viewportWidth, viewportHeight) {
    var left = clamp(x, 8, Math.max(8, viewportWidth - width - 8));
    var top = y + height + 8 > viewportHeight ? y - height : y;
    return {
      left: Math.round(left),
      top: Math.round(clamp(top, 8, Math.max(8, viewportHeight - height - 8)))
    };
  }

  // Converts a point inside the (possibly scaled) preview frame to a point
  // in the builder window.
  function framePoint(frameRect, frameClientWidth, frameClientHeight, x, y) {
    var scaleX = frameRect.width / (frameClientWidth || 1);
    var scaleY = frameRect.height / (frameClientHeight || 1);
    return { x: frameRect.left + x * scaleX, y: frameRect.top + y * scaleY };
  }

  function isPictureFile(file) {
    return !!file && ACCEPTED_TYPES.indexOf(String(file.type || "").toLowerCase()) !== -1;
  }

  // ---- DOM helpers ----------------------------------------------------

  function byId(id) {
    return document.getElementById(id);
  }

  function blocked() {
    var classes = document.body.classList;
    return classes.contains("is-preview-mode") || classes.contains("builder-is-busy");
  }

  function isShown(node) {
    return !!node && node.offsetParent !== null;
  }

  // Runs bind(doc) once for every preview document the editor creates.
  function onCanvasDocument(editor, flag, bind) {
    var events = "load canvas:frame:load smm:page-loaded";
    function attach() {
      var doc = editor.Canvas && editor.Canvas.getDocument ? editor.Canvas.getDocument() : null;
      if (!doc || !doc.documentElement) return;
      if (doc.documentElement.getAttribute(flag) === "1") return;
      doc.documentElement.setAttribute(flag, "1");
      bind(doc);
    }
    editor.on(events, attach);
    attach();
    return function () {
      editor.off(events, attach);
    };
  }

  // ---- 1. Explain bubbles ---------------------------------------------

  function mountTips() {
    var tip = document.createElement("div");
    tip.id = "bldCkTip";
    tip.className = "bld-ck-tip";
    tip.setAttribute("role", "tooltip");
    tip.hidden = true;
    var title = document.createElement("strong");
    title.className = "bld-ck-tip__title";
    var body = document.createElement("span");
    body.className = "bld-ck-tip__body";
    var keys = document.createElement("kbd");
    keys.className = "bld-ck-tip__keys";
    tip.appendChild(title);
    tip.appendChild(body);
    tip.appendChild(keys);
    document.body.appendChild(tip);

    var timer = null;
    var waiting = null; // element whose bubble is scheduled
    var owner = null; // element whose bubble is showing
    var pressed = null; // element the pointer pressed; no bubble until it leaves
    var canHover = !(window.matchMedia && window.matchMedia("(hover: none)").matches);

    function targetOf(node) {
      if (!node || !node.closest) return null;
      var found = node.closest(TIP_TARGET);
      if (!found || !found.closest(TIP_SCOPE) || found.closest(".bld-color-preset")) return null;
      return found;
    }

    function keyOf(node) {
      if (node.id) return node.id;
      if (node.hasAttribute("data-device")) return "device:" + node.getAttribute("data-device");
      if (node.hasAttribute("data-rail-tab")) return "rail:" + node.getAttribute("data-rail-tab");
      return "";
    }

    function hide() {
      if (timer !== null) {
        clearTimeout(timer);
        timer = null;
      }
      waiting = null;
      if (owner) {
        var kept = owner.getAttribute("data-bld-ck-title");
        if (kept !== null) {
          if (!owner.hasAttribute("title")) owner.setAttribute("title", kept);
          owner.removeAttribute("data-bld-ck-title");
        }
        if (owner.getAttribute("aria-describedby") === "bldCkTip") owner.removeAttribute("aria-describedby");
        owner = null;
      }
      tip.hidden = true;
    }

    function show(node) {
      var copy = tipFor(keyOf(node), node.getAttribute("aria-label") || node.textContent, node.getAttribute("title"));
      hide();
      if (!copy || !node.isConnected) return;
      owner = node;
      // The browser's own title bubble would repeat this one. The title is
      // put back as soon as the bubble closes.
      if (node.hasAttribute("title")) {
        node.setAttribute("data-bld-ck-title", node.getAttribute("title"));
        node.removeAttribute("title");
      }
      if (!node.hasAttribute("aria-describedby")) node.setAttribute("aria-describedby", "bldCkTip");
      title.textContent = copy.title;
      body.textContent = copy.body;
      body.hidden = !copy.body;
      keys.textContent = copy.keys;
      keys.hidden = !copy.keys;
      tip.hidden = false;
      var rect = node.getBoundingClientRect();
      var box = tip.getBoundingClientRect();
      var centre = rect.left + rect.width / 2;
      var left = clamp(centre - box.width / 2, 8, Math.max(8, window.innerWidth - box.width - 8));
      var below = rect.bottom + 10;
      var above = below + box.height + 8 > window.innerHeight;
      tip.setAttribute("data-side", above ? "above" : "below");
      tip.style.left = Math.round(left) + "px";
      tip.style.top = Math.round(above ? rect.top - box.height - 10 : below) + "px";
      tip.style.setProperty("--bld-ck-arrow", Math.round(clamp(centre - left, 14, box.width - 14)) + "px");
    }

    function onOver(event) {
      var node = targetOf(event.target);
      if (node && (node === owner || node === waiting)) return;
      hide();
      if (node !== pressed) pressed = null;
      if (!node || node === pressed || !canHover) return;
      waiting = node;
      timer = setTimeout(function () {
        timer = null;
        waiting = null;
        show(node);
      }, TIP_DELAY_MS);
    }

    function onOut(event) {
      if (!event.relatedTarget) hide();
    }

    function onDown(event) {
      pressed = targetOf(event.target);
      hide();
    }

    function onFocusIn(event) {
      var node = targetOf(event.target);
      if (!node) return;
      var viaKeyboard = false;
      try {
        viaKeyboard = node.matches(":focus-visible");
      } catch (e) {}
      if (viaKeyboard) show(node);
    }

    function onKey(event) {
      if (event.key === "Escape" && !tip.hidden) hide();
    }

    document.addEventListener("mouseover", onOver);
    document.addEventListener("mouseout", onOut);
    document.addEventListener("mousedown", onDown, true);
    document.addEventListener("focusin", onFocusIn);
    document.addEventListener("focusout", hide);
    document.addEventListener("scroll", hide, true);
    window.addEventListener("resize", hide);
    window.addEventListener("keydown", onKey, true);

    return function () {
      hide();
      document.removeEventListener("mouseover", onOver);
      document.removeEventListener("mouseout", onOut);
      document.removeEventListener("mousedown", onDown, true);
      document.removeEventListener("focusin", onFocusIn);
      document.removeEventListener("focusout", hide);
      document.removeEventListener("scroll", hide, true);
      window.removeEventListener("resize", hide);
      window.removeEventListener("keydown", onKey, true);
      if (tip.parentNode) tip.parentNode.removeChild(tip);
    };
  }

  // ---- 2. Right-click menu --------------------------------------------

  function mountMenu(editor, live) {
    var menu = document.createElement("div");
    menu.id = "bldCkMenu";
    menu.className = "bld-ck-menu";
    menu.setAttribute("role", "menu");
    menu.setAttribute("aria-label", "Actions for the selected part");
    menu.hidden = true;
    document.body.appendChild(menu);
    var openTimer = null;
    var openedAt = 0;

    function close() {
      if (openTimer !== null) {
        clearTimeout(openTimer);
        openTimer = null;
      }
      if (menu.hidden) return;
      menu.hidden = true;
      menu.textContent = "";
    }

    function readSource(id) {
      var node = byId(id);
      return { present: !!node, hidden: !!node && node.hidden, disabled: !!node && node.disabled };
    }

    function selectedName() {
      var pairs = [["crumbComponentItem", "crumbComponentName"], ["crumbSectionItem", "crumbSectionName"]];
      for (var i = 0; i < pairs.length; i += 1) {
        var item = byId(pairs[i][0]);
        var name = byId(pairs[i][1]);
        if (item && !item.hidden && name && clean(name.textContent)) return clean(name.textContent);
      }
      return "Selected part";
    }

    function render() {
      menu.textContent = "";
      var heading = document.createElement("div");
      heading.className = "bld-ck-menu__title";
      heading.textContent = selectedName();
      menu.appendChild(heading);
      var anyDisabled = false;
      menuModel(readSource).forEach(function (item) {
        if (item.separator) {
          var line = document.createElement("div");
          line.className = "bld-ck-menu__sep";
          line.setAttribute("role", "separator");
          menu.appendChild(line);
          return;
        }
        var button = document.createElement("button");
        button.type = "button";
        button.className = "bld-ck-menu__item" + (item.danger ? " is-danger" : "");
        button.setAttribute("role", "menuitem");
        button.setAttribute("data-ck-source", item.source);
        button.disabled = item.disabled;
        if (item.disabled) anyDisabled = true;
        var icon = document.createElement("i");
        icon.className = item.icon;
        icon.setAttribute("aria-hidden", "true");
        var label = document.createElement("span");
        label.textContent = item.label;
        button.appendChild(icon);
        button.appendChild(label);
        if (item.keys) {
          var hint = document.createElement("small");
          hint.textContent = item.keys;
          button.appendChild(hint);
        }
        menu.appendChild(button);
      });
      if (anyDisabled) {
        var note = document.createElement("p");
        note.className = "bld-ck-menu__note";
        note.textContent = "Greyed-out actions are not available for this part.";
        menu.appendChild(note);
      }
    }

    function enabledItems() {
      return Array.prototype.slice.call(menu.querySelectorAll(".bld-ck-menu__item:not(:disabled)"));
    }

    function openAt(x, y) {
      close();
      if (blocked() || !editor.getSelected()) return;
      render();
      menu.hidden = false;
      openedAt = Date.now();
      var box = menu.getBoundingClientRect();
      var spot = placeMenu(x, y, box.width, box.height, window.innerWidth, window.innerHeight);
      menu.style.left = spot.left + "px";
      menu.style.top = spot.top + "px";
      var first = enabledItems()[0];
      if (first) first.focus({ preventScroll: true });
    }

    function toBuilderPoint(x, y) {
      var frame = editor.Canvas.getFrameEl();
      if (!frame) return null;
      return framePoint(frame.getBoundingClientRect(), frame.clientWidth, frame.clientHeight, x, y);
    }

    function onMenuClick(event) {
      var button = event.target && event.target.closest ? event.target.closest(".bld-ck-menu__item") : null;
      if (!button || button.disabled) return;
      var source = byId(button.getAttribute("data-ck-source"));
      close();
      if (source && !source.disabled) source.click();
    }

    function onOutsideDown(event) {
      if (!menu.hidden && !menu.contains(event.target)) close();
    }

    function onKey(event) {
      if (menu.hidden) return;
      var items = enabledItems();
      var index = items.indexOf(document.activeElement);
      if (event.key === "Escape") {
        // Stop here so Escape closes only the menu and keeps the selection.
        event.preventDefault();
        event.stopImmediatePropagation();
        close();
      } else if (event.key === "Tab") {
        close();
      } else if (event.key === "ArrowDown" && items.length) {
        event.preventDefault();
        items[(index + 1) % items.length].focus();
      } else if (event.key === "ArrowUp" && items.length) {
        event.preventDefault();
        items[(index - 1 + items.length) % items.length].focus();
      } else if (event.key === "Home" && items.length) {
        event.preventDefault();
        items[0].focus();
      } else if (event.key === "End" && items.length) {
        event.preventDefault();
        items[items.length - 1].focus();
      }
    }

    var unbind = onCanvasDocument(editor, "data-bld-ck-menu", function (doc) {
      doc.addEventListener("contextmenu", function (event) {
        // While typing on the page, or in Preview, keep the browser's own menu.
        if (blocked() || live.rte) return;
        var target = event.target;
        if (!target || !target.closest || target.closest(".bld-insert-line,.bld-hover-chip")) return;
        event.preventDefault();
        close();
        var selected = editor.getSelected();
        var selectedEl = selected && selected.getEl ? selected.getEl() : null;
        if (!selectedEl || !selectedEl.contains(target)) {
          // Select what is under the pointer with the builder's own click rules.
          target.dispatchEvent(new MouseEvent("click", {
            bubbles: true,
            cancelable: true,
            view: doc.defaultView,
            clientX: event.clientX,
            clientY: event.clientY
          }));
        }
        var point = toBuilderPoint(event.clientX, event.clientY);
        if (!point) return;
        openTimer = setTimeout(function () {
          openTimer = null;
          openAt(point.x, point.y);
        }, 60);
      }, true);
      doc.addEventListener("mousedown", close, true);
      doc.addEventListener("keydown", function (event) {
        var wantsMenu = event.key === "ContextMenu" || (event.shiftKey && event.key === "F10");
        if (!wantsMenu || blocked() || live.rte) return;
        var selected = editor.getSelected();
        var el = selected && selected.getEl ? selected.getEl() : null;
        if (!el) return;
        event.preventDefault();
        var rect = el.getBoundingClientRect();
        var point = toBuilderPoint(Math.max(rect.left, 0) + 12, Math.max(rect.top, 0) + 12);
        if (point) openAt(point.x, point.y);
      }, true);
      // Selecting a part scrolls it into view. That scroll must not close the
      // menu that the same right-click just opened.
      if (doc.defaultView) {
        doc.defaultView.addEventListener("scroll", function () {
          if (Date.now() - openedAt > 600) close();
        }, { passive: true });
      }
    });

    var closeEvents = "smm:page-loaded smm:page-changed";
    menu.addEventListener("click", onMenuClick);
    document.addEventListener("mousedown", onOutsideDown, true);
    window.addEventListener("keydown", onKey, true);
    window.addEventListener("blur", close);
    window.addEventListener("resize", close);
    editor.on(closeEvents, close);

    return function () {
      close();
      unbind();
      document.removeEventListener("mousedown", onOutsideDown, true);
      window.removeEventListener("keydown", onKey, true);
      window.removeEventListener("blur", close);
      window.removeEventListener("resize", close);
      editor.off(closeEvents, close);
      if (menu.parentNode) menu.parentNode.removeChild(menu);
    };
  }

  // ---- 3. Double-click words to type -----------------------------------

  function mountDoubleClick(editor, live) {
    function focusWords(attempt) {
      var host = byId("friendlyInspector");
      if (!host) return;
      var field = host.querySelector('textarea[data-fi-action="content"]');
      if (isShown(field)) {
        field.focus();
        field.select();
        field.classList.add("bld-ck-pulse");
        setTimeout(function () {
          field.classList.remove("bld-ck-pulse");
        }, 1200);
        return;
      }
      if (attempt >= 3) return;
      if (attempt === 0) {
        var tab = host.querySelector('[data-fi-tab-btn="content"]');
        if (tab) tab.click();
      }
      requestAnimationFrame(function () {
        focusWords(attempt + 1);
      });
    }

    return onCanvasDocument(editor, "data-bld-ck-dblclick", function (doc) {
      doc.addEventListener("dblclick", function () {
        if (blocked()) return;
        setTimeout(function () {
          // Words you add yourself can be typed on the page; leave that alone.
          if (live.rte || blocked() || !editor.getSelected()) return;
          var edit = byId("ftEdit");
          if (!edit || edit.disabled) return;
          edit.click();
          focusWords(0);
        }, 80);
      });
    });
  }

  // ---- 4. Text length guide --------------------------------------------

  function mountMeter(editor) {
    var host = byId("friendlyInspector");
    if (!host) return noop;
    var frame = null;

    function selectedKind() {
      var selected = editor.getSelected();
      if (!selected || typeof selected.get !== "function") return "text";
      var classes = typeof selected.getClasses === "function" ? selected.getClasses().join(" ") : "";
      return kindFor(selected.get("tagName"), classes);
    }

    function buildMeter() {
      var meter = document.createElement("p");
      meter.className = "bld-ck-meter";
      var bar = document.createElement("span");
      bar.className = "bld-ck-meter__bar";
      bar.setAttribute("aria-hidden", "true");
      bar.appendChild(document.createElement("i"));
      var text = document.createElement("span");
      text.className = "bld-ck-meter__text";
      meter.appendChild(bar);
      meter.appendChild(text);
      return meter;
    }

    // Idempotent: writes only when a value differs, so the observer settles.
    function ensure() {
      frame = null;
      var kind = selectedKind();
      var fields = host.querySelectorAll('textarea[data-fi-action="content"]');
      Array.prototype.forEach.call(fields, function (field) {
        var next = field.nextElementSibling;
        var meter = next && next.classList.contains("bld-ck-meter") ? next : null;
        if (!meter) {
          meter = buildMeter();
          field.parentNode.insertBefore(meter, field.nextSibling);
        }
        var view = textMeter(String(field.value).trim().length, kind);
        if (meter.getAttribute("data-state") !== view.state) meter.setAttribute("data-state", view.state);
        var fill = meter.querySelector("i");
        var width = view.percent + "%";
        if (fill.style.width !== width) fill.style.width = width;
        var text = meter.querySelector(".bld-ck-meter__text");
        if (text.textContent !== view.message) text.textContent = view.message;
      });
    }

    function schedule() {
      if (frame === null) frame = requestAnimationFrame(ensure);
    }

    var observer = new MutationObserver(schedule);
    observer.observe(host, { childList: true, subtree: true });
    host.addEventListener("input", schedule);
    host.addEventListener("focusin", schedule);
    editor.on("component:selected", schedule);
    schedule();

    return function () {
      if (frame !== null) cancelAnimationFrame(frame);
      observer.disconnect();
      host.removeEventListener("input", schedule);
      host.removeEventListener("focusin", schedule);
      editor.off("component:selected", schedule);
    };
  }

  // ---- 5. Drop or paste a picture --------------------------------------

  function mountPictureDrop(editor, notify) {
    var marked = null;
    var NOT_PICTURE = "That file is not a picture. Use a PNG, JPG, GIF or WebP file.";
    var NO_PLACE = "Select a picture on the page first, then drop your file on the Edit panel. For your logo, open Site style.";
    var NO_SUPPORT = "This browser cannot take a dropped picture here. Use the Upload button instead.";

    function hasFiles(event) {
      var types = event.dataTransfer ? event.dataTransfer.types : null;
      return !!types && Array.prototype.indexOf.call(types, "Files") !== -1;
    }

    function inspectorZone() {
      var host = byId("friendlyInspector");
      var input = host ? host.querySelector("input[data-fi-upload]") : null;
      if (!input) return null;
      return { box: input.closest(".fi-row") || input.parentNode, input: input };
    }

    function zoneFor(target) {
      if (!target || !target.closest) return null;
      var brand = target.closest(".bld-brand-upload");
      if (brand) {
        var brandInput = brand.querySelector('input[type="file"]');
        return brandInput ? { box: brand, input: brandInput } : null;
      }
      return target.closest(".builder-panel--right") ? inspectorZone() : null;
    }

    function mark(box) {
      if (marked === box) return;
      if (marked) marked.classList.remove("is-ck-over");
      marked = box || null;
      if (marked) marked.classList.add("is-ck-over");
    }

    function stop() {
      mark(null);
      document.body.classList.remove("bld-ck-dragging");
    }

    // Hands the file to the existing upload control, which owns the upload.
    function feed(input, file) {
      if (!isPictureFile(file)) {
        notify(NOT_PICTURE, "warn");
        return;
      }
      try {
        var transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
      } catch (e) {
        notify(NO_SUPPORT, "warn");
        return;
      }
      input.dispatchEvent(new Event("change", { bubbles: true }));
    }

    function overWith(zoneOf) {
      return function (event) {
        if (!hasFiles(event)) return;
        // Without this the browser opens the file and the builder is lost.
        event.preventDefault();
        event.stopImmediatePropagation();
        var zone = blocked() ? null : zoneOf(event);
        event.dataTransfer.dropEffect = zone ? "copy" : "none";
        document.body.classList.add("bld-ck-dragging");
        mark(zone ? zone.box : null);
      };
    }

    function dropWith(zoneOf) {
      return function (event) {
        if (!hasFiles(event)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        var zone = blocked() ? null : zoneOf(event);
        var file = event.dataTransfer.files && event.dataTransfer.files[0];
        stop();
        if (!file) return;
        if (!zone) {
          notify(NO_PLACE, "info");
          return;
        }
        feed(zone.input, file);
      };
    }

    function builderZone(event) {
      return zoneFor(event.target);
    }

    var onOver = overWith(builderZone);
    var onDrop = dropWith(builderZone);

    function onLeave(event) {
      if (!event.relatedTarget) stop();
    }

    function onPaste(event) {
      var zone = inspectorZone();
      var files = event.clipboardData ? event.clipboardData.files : null;
      if (!zone || blocked() || !files || !files.length || !isPictureFile(files[0])) return;
      event.preventDefault();
      feed(zone.input, files[0]);
    }

    // One line under the Upload button says that dropping and pasting work.
    var host = byId("friendlyInspector");
    var hintFrame = null;

    function ensureHint() {
      hintFrame = null;
      var zone = inspectorZone();
      var row = zone ? zone.input.closest(".fi-upload-row") : null;
      if (!row) return;
      var next = row.nextElementSibling;
      if (next && next.classList.contains("bld-ck-drop-hint")) return;
      var hint = document.createElement("p");
      hint.className = "bld-ck-drop-hint";
      hint.textContent = "You can also drop a picture file here, or copy a picture and press " + MOD + " V.";
      row.parentNode.insertBefore(hint, row.nextSibling);
    }

    function scheduleHint() {
      if (hintFrame === null) hintFrame = requestAnimationFrame(ensureHint);
    }

    var hintObserver = host ? new MutationObserver(scheduleHint) : null;
    if (hintObserver) {
      hintObserver.observe(host, { childList: true, subtree: true });
      scheduleHint();
    }

    // A file dropped on the preview goes to the picture that is selected.
    var unbind = onCanvasDocument(editor, "data-bld-ck-drop", function (doc) {
      var over = overWith(inspectorZone);
      doc.addEventListener("dragenter", over, true);
      doc.addEventListener("dragover", over, true);
      doc.addEventListener("drop", dropWith(inspectorZone), true);
    });

    document.addEventListener("dragenter", onOver, true);
    document.addEventListener("dragover", onOver, true);
    document.addEventListener("dragleave", onLeave, true);
    document.addEventListener("drop", onDrop, true);
    document.addEventListener("dragend", stop, true);
    document.addEventListener("paste", onPaste);

    return function () {
      stop();
      unbind();
      if (hintFrame !== null) cancelAnimationFrame(hintFrame);
      if (hintObserver) hintObserver.disconnect();
      document.removeEventListener("dragenter", onOver, true);
      document.removeEventListener("dragover", onOver, true);
      document.removeEventListener("dragleave", onLeave, true);
      document.removeEventListener("drop", onDrop, true);
      document.removeEventListener("dragend", stop, true);
      document.removeEventListener("paste", onPaste);
    };
  }

  // ---- Mount -----------------------------------------------------------

  function mount(editor, bridge) {
    var shell = byId("builderShell");
    if (!shell || !document.body.classList.contains("bld-easy")) return;
    if (shell.getAttribute("data-comfort-mounted") === "1") return;
    shell.setAttribute("data-comfort-mounted", "1");
    var notify = bridge && typeof bridge.notify === "function" ? bridge.notify : noop;
    var live = { rte: false };
    function rteOn() {
      live.rte = true;
    }
    function rteOff() {
      live.rte = false;
    }
    editor.on("rte:enable", rteOn);
    editor.on("rte:disable", rteOff);
    var disposers = [
      mountTips(),
      mountMenu(editor, live),
      mountDoubleClick(editor, live),
      mountMeter(editor),
      mountPictureDrop(editor, notify)
    ];
    editor.on("destroy", function () {
      editor.off("rte:enable", rteOn);
      editor.off("rte:disable", rteOff);
      disposers.forEach(function (dispose) {
        dispose();
      });
      shell.removeAttribute("data-comfort-mounted");
    });
  }

  window.ThemeBuilderComfortKit = Object.freeze({
    kindFor: kindFor,
    textMeter: textMeter,
    tipFor: tipFor,
    menuModel: menuModel,
    placeMenu: placeMenu,
    framePoint: framePoint,
    isPictureFile: isPictureFile,
    mount: mount
  });
})();
