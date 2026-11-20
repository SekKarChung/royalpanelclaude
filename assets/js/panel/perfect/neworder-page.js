(function (root, factory) {
  "use strict";
  const api = factory();
  if (typeof module === "object" && module.exports) {
    module.exports = api;
  } else {
    root.NewOrderPage = api;
  }
})(typeof window !== "undefined" ? window : globalThis, function () {
  "use strict";

  function firstValidQuantity(minimum, step) {
    const min = Number(minimum) || 0;
    const size = Number(step) || 0;
    return size > 0 ? Math.ceil(min / size) * size : min;
  }

  function calculateCharge(service, quantity, runs) {
    const packageId = Number(service.package);
    if (packageId >= 11 && packageId <= 19) return null;
    if (packageId === 2) return Number(service.price_per_1000) || 0;
    return (
      ((Number(service.price_per_1000) || 0) *
        (Number(quantity) || 0) *
        (Number(runs) || 1)) /
      1000
    );
  }

  function commentLines(value) {
    return String(value || "")
      .replace(/\\n/g, "\n")
      .split(/\r\n|\r|\n/)
      .map((line) => line.trim())
      .filter(Boolean);
  }

  function localIsoDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
  }

  function validateFields(service, values, options) {
    const errors = [];
    const packageId = Number(service.package);
    const min = Number(service.min);
    const max = Number(service.max);
    const step = Number(service.qty_increment) || 0;
    const add = (field, message) => errors.push({ field, message });
    const config = options || {};

    if ([1, 2, 3, 4].includes(packageId) && !String(values.link || "").trim()) {
      add("link", "Link is required.");
    } else if (
      [1, 2, 3, 4].includes(packageId) &&
      String(values.link || "").trim().length > 700
    ) {
      add("link", "Link must be at most 700 characters.");
    }
    if ([3, 4].includes(packageId) && !String(values.comments || "").trim()) {
      add("comments", "Comments are required.");
    }
    if (packageId === 1) {
      const quantity = Number(values.quantity);
      if (!Number.isInteger(quantity) || quantity <= 0) {
        add("quantity", "Quantity must be a positive whole number.");
      } else if (quantity < min) {
        add("quantity", `Minimum quantity is ${min}.`);
      } else if (quantity > max) {
        add("quantity", `Maximum quantity is ${max}.`);
      } else if (step > 0 && quantity % step !== 0) {
        add(
          "quantity",
          `Quantity must be a multiple of ${step}; the first valid quantity is ${firstValidQuantity(min, step)}.`
        );
      }
    }

    if (config.termsRequired && values.neworder_check !== "on") {
      add("neworder_check", "Accept the Terms of Service to continue.");
    }

    if ([3, 4].includes(packageId)) {
      const count = commentLines(values.comments).length;
      if (count < min) {
        add("comments", `Minimum quantity is ${min}.`);
      } else if (count > max) {
        add("comments", `Maximum quantity is ${max}.`);
      }
    }

    if (values["drip-feed"] === "on") {
      const runs = Number(values.runs);
      const interval = Number(values.interval);
      if (!service.dripfeed || packageId !== 1) {
        add("drip-feed", "The selected service does not support drip-feed.");
      } else if (!Number.isInteger(runs) || runs < 1) {
        add("runs", "Drip-feed runs must be at least 1.");
      } else if (
        !Number.isInteger(interval) ||
        interval < Math.max(1, Number(config.minimumInterval) || 1)
      ) {
        add(
          "interval",
          `Drip-feed interval must be at least ${Math.max(1, Number(config.minimumInterval) || 1)} minute(s).`
        );
      } else if (runs > 1000) {
        add("runs", "Drip-feed runs cannot exceed 1000.");
      } else if (interval > 44640) {
        add("interval", "Drip-feed interval cannot exceed 44640 minutes.");
      }
    }

    if (packageId >= 11 && packageId <= 19) {
      if (!String(values.username || "").trim()) {
        add("username", "Username is required.");
      }
      const rangeMin = Number(values.min);
      const rangeMax = Number(values.max);
      if (!Number.isInteger(rangeMin) || !Number.isInteger(rangeMax)) {
        add("min", "Minimum and maximum are required.");
      } else if (rangeMin > rangeMax) {
        add("min", "Minimum cannot exceed maximum.");
      } else if (rangeMin < min) {
        add("min", `Minimum quantity is ${min}.`);
      } else if (rangeMax > max) {
        add("max", `Maximum quantity is ${max}.`);
      }

      // Reject negative posts even if native validation is bypassed
      if (Number(values.posts) < 0 || Number(values.old_posts) < 0) {
        add("posts", "Post counts cannot be negative.");
      }

      const isReselling =
        service.api_servicetype === "Subscription reselling";
      if (isReselling) {
        if (!Number.isInteger(Number(values.old_posts)) || Number(values.old_posts) < 1) {
          add("old_posts", "Old Posts must be at least 1.");
        }
      } else {
        if (
          values.posts === "" ||
          values.posts == null ||
          values.old_posts === "" ||
          values.old_posts == null
        ) {
          add("posts", "New Posts and Old Posts are required.");
        } else if (
          Number(values.posts) === 0 &&
          Number(values.old_posts) === 0
        ) {
          add("posts", "New Posts and Old Posts cannot both be 0.");
        }
      }
    }
    return errors;
  }

  function init() {
    const page = document.getElementById("neworder-page");
    if (!page || page.dataset.initialized === "1") return;

    const form = document.getElementById("orderForm");
    if (!form || form.dataset.bldPreviewInert === "1") return;

    const categorySelect = document.getElementById("neworder_category");
    const serviceSelect = document.getElementById("neworder_services");
    const fields = document.getElementById("neworder_fields");
    const errorBox = document.getElementById("neworder-client-errors");
    if (!categorySelect || !serviceSelect || !fields || !errorBox) return;

    page.dataset.initialized = "1";
    const submitButton = form.querySelector('.place-order-btn[type="submit"]');

    const state = {
      endpoint: page.dataset.endpoint,
      csrf: form.querySelector('[name="csrf_token"]')?.value || "",
      services: [],
      service: null,
      serviceController: null,
      detailController: null,
      priceController: null,
      searchController: null,
      serviceSequence: 0,
      detailSequence: 0,
      searchTimer: null,
      submitted: false,
      termsRequired: page.dataset.termsRequired === "1",
      minimumInterval: Math.max(
        1,
        parseInt(page.dataset.minimumDripfeedInterval || "1", 10) || 1
      ),
      searchSequence: 0,
      categoryFilter: "",
    };

    async function post(action, values, controller) {
      const body = new URLSearchParams({
        action,
        csrf_token: state.csrf,
        ...values,
      });
      const response = await fetch(state.endpoint, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
          "X-Requested-With": "XMLHttpRequest",
        },
        body: body.toString(),
        signal: controller.signal,
      });
      const text = await response.text();
      let payload;
      try {
        payload = JSON.parse(text);
      } catch (_) {
        throw new Error(`invalid_json_response:${response.status}`);
      }
      if (!response.ok || payload.ok !== true) {
        throw new Error(payload.error || `HTTP ${response.status}`);
      }
      return payload;
    }

    function element(tag, attributes, text) {
      const node = document.createElement(tag);
      Object.entries(attributes || {}).forEach(([name, value]) => {
        if (name === "className") node.className = value;
        else if (name === "checked") node.checked = Boolean(value);
        else node.setAttribute(name, String(value));
      });
      if (text !== undefined) node.textContent = String(text);
      return node;
    }

    function fieldGroup(labelText, control) {
      const group = element("div", { className: "form-group fields" });
      const label = element(
        "label",
        { className: "control-label", for: control.id },
        labelText
      );
      group.append(label, control);
      return group;
    }

    function showError(message, fieldName) {
      errorBox.textContent = message;
      errorBox.hidden = false;
      const target =
        form.elements.namedItem(fieldName) ||
        document.getElementById(fieldName) ||
        serviceSelect;
      if (target) {
        target.setAttribute("aria-invalid", "true");
        const visibleTarget =
          target.offsetParent === null && fieldName === "services"
            ? document.getElementById("serviceDropdown")
            : target;
        visibleTarget?.scrollIntoView({ behavior: "smooth", block: "center" });
        visibleTarget?.focus?.();
      }
    }

    function clearError() {
      errorBox.textContent = "";
      errorBox.hidden = true;
      form
        .querySelectorAll('[aria-invalid="true"]')
        .forEach((node) => node.removeAttribute("aria-invalid"));
    }

    function setBusy(busy, message) {
      const toggles = document.querySelectorAll("#categoryDropdown, #serviceDropdown");
      toggles.forEach(function (toggle) {
        if (busy) {
          toggle.setAttribute("disabled", "");
          toggle.parentElement?.querySelector(".dropdown-menu")?.classList.add("is-loading");
        } else {
          toggle.removeAttribute("disabled");
          toggle.parentElement?.querySelector(".dropdown-menu")?.classList.remove("is-loading");
        }
      });
    }

    function updateCategoryTitle() {
      const title = document.getElementById("categoryTitle");
      if (!title) return;
      const opt = categorySelect.options[categorySelect.selectedIndex];
      if (!opt) return;

      title.replaceChildren();
      title.textContent = opt.textContent.trim();
    }

    function updateServiceTitle() {
      const title = document.getElementById("serviceTitle");
      if (!title) return;
      const opt = serviceSelect.options[serviceSelect.selectedIndex];
      if (!opt) {
        title.textContent = "Select a service";
        return;
      }
      title.replaceChildren();
      title.textContent = opt.textContent.trim();
    }

    function syncCategoryDropdown() {
      const dropdown = document.getElementById("category-drop");
      if (!dropdown) return;
      dropdown.replaceChildren();
      const activeFilter = (state.categoryFilter || "").trim().toLowerCase();
      for (let i = 0; i < categorySelect.options.length; i++) {
        const opt = categorySelect.options[i];
        if (!opt.value) continue;
        if (
          activeFilter !== "" &&
          opt.textContent.trim().toLowerCase().indexOf(activeFilter) === -1
        ) {
          continue;
        }

        const iconClass = opt.dataset.icon || "";
        const btn = element("button", {
          type: "button",
          className: "dropdown-item",
          "data-value": opt.value,
          role: "option",
          "aria-selected": String(categorySelect.value === opt.value),
        });

        if (categorySelect.value === opt.value) {
          btn.classList.add("active");
        }

        if (iconClass) {
          const icon = element("i", { className: iconClass });
          btn.append(icon, " " + opt.textContent.trim());
        } else {
          btn.textContent = opt.textContent.trim();
        }

        btn.addEventListener("click", function () {
          categorySelect.value = opt.value;
          categorySelect.dispatchEvent(new Event("change", { bubbles: true }));
          document.getElementById("categoryDropdown")?.click();
        });
        dropdown.append(btn);
      }
      updateCategoryTitle();
    }

    function syncServiceDropdown() {
      const dropdown = document.getElementById("orders-drop");
      if (!dropdown) return;
      dropdown.replaceChildren();
      for (let i = 0; i < serviceSelect.options.length; i++) {
        const opt = serviceSelect.options[i];
        if (!opt.value) continue;

        let service = null;
        try {
          if (opt.dataset.service) {
            service = JSON.parse(opt.dataset.service);
          }
        } catch (e) {}

        let id = "";
        let name = opt.textContent;
        let price = "";

        if (service) {
          id = String(service.id);
          name = service.name;
          price = service.price_formatted;
        } else {
          const parts = opt.textContent.split(" - ");
          if (parts.length >= 2) {
            id = (parts[0] || "").trim();
            name = (parts.slice(1, parts.length - 1).join(" - ") || "").trim();
            price = (parts[parts.length - 1] || "").trim();
          }
        }

        let currencyPart = "";
        let amountPart = "";
        if (price) {
          const match = price.match(/^([^\d\-+,.]+)\s*(.*)$/);
          if (match) {
            currencyPart = match[1].trim();
            amountPart = match[2].trim();
          } else {
            amountPart = price;
          }
        }

        const btn = element("button", {
          type: "button",
          className: "dropdown-item result-item",
          "data-value": opt.value,
          "data-service-id": opt.value,
          role: "option",
          "aria-selected": String(serviceSelect.value === opt.value),
        });

        if (serviceSelect.value === opt.value) {
          btn.classList.add("active");
        }

        const idSpan = element("span", { className: "result-id" }, id);
        const sepSpan1 = element("span", { className: "result-sep" }, " - ");
        const nameSpan = element("span", { className: "result-name" }, name);

        btn.append(idSpan, sepSpan1, nameSpan);

        if (price) {
          const sepSpan2 = element("span", { className: "result-sep" }, " - ");
          const priceSpan = element("span", { className: "result-price", "aria-label": "Price" });
          if (currencyPart) {
            const currSpan = element("span", { className: "currency" }, currencyPart);
            priceSpan.append(currSpan);
          }
          const amountSpan = element("span", { className: "amount" }, amountPart);
          priceSpan.append(amountSpan);
          btn.append(sepSpan2, priceSpan);
        }

        btn.addEventListener("click", function () {
          serviceSelect.value = opt.value;
          serviceSelect.dispatchEvent(new Event("change", { bubbles: true }));
          document.getElementById("serviceDropdown")?.click();
        });
        dropdown.append(btn);
      }
    }

    function normalizeSavedExpiry(value) {
      if (!value) return "";
      const parts = value.split("/");
      if (parts.length === 3) {
        let year = parseInt(parts[2], 10);
        if (year < 100) year += 2000;
        return `${year}-${String(parts[1]).padStart(2, "0")}-${String(parts[0]).padStart(2, "0")}`;
      }
      if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value;
      return "";
    }

    function renderFeatures(service) {
      const featureBox = document.getElementById("service-features");
      if (!featureBox) return;
      featureBox.style.display = "";
      const dripfeed = document.getElementById("feature-dripfeed");
      if (dripfeed) {
        const status = dripfeed.querySelector(".status");
        if (status) {
          status.innerHTML = service.dripfeed
            ? '<span style="color: var(--success);">&#10004;</span>'
            : '<span style="color: var(--danger);">&#10006;</span>';
        }
      }
      const refill = document.getElementById("feature-refill");
      if (refill) {
        const status = refill.querySelector(".status");
        if (status) {
          status.innerHTML = service.refill
            ? '<span style="color: var(--success);">&#10004;</span>'
            : '<span style="color: var(--danger);">&#10006;</span>';
        }
      }
      const cancel = document.getElementById("feature-cancel");
      if (cancel) {
        const status = cancel.querySelector(".status");
        if (status) {
          status.innerHTML = service.cancel
            ? '<span style="color: var(--success);">&#10004;</span>'
            : '<span style="color: var(--danger);">&#10006;</span>';
        }
      }
    }

    function renderServiceDetails(service) {
      const details = document.getElementById("service-details");
      if (!details) return;
      details.style.display = "";
      const desc = document.getElementById("service-description");
      if (desc) desc.textContent = service.description || "";
      const avg = document.getElementById("service-avgtime");
      if (avg) avg.textContent = service.average_time || "Not Enough Data";
      const minEl = document.getElementById("service-min");
      if (minEl) minEl.textContent = service.min;
      const maxEl = document.getElementById("service-max");
      if (maxEl) maxEl.textContent = service.max;
    }

    function renderFields(service, saved) {
      fields.replaceChildren();

      const linkLabel = service.link_label || "Link";
      const isReselling = service.api_servicetype === "Subscription reselling";

      if ([1, 2, 3, 4].includes(service.package)) {
        const linkInput = element("input", {
          className: "form-control",
          id: "field-orderform-fields-link",
          name: "link",
          type: "text",
          required: "required",
          value: saved.link || "",
        });
        fields.append(fieldGroup(linkLabel, linkInput));
      }

      if (service.package === 1) {
        const qty = element("input", {
          className: "form-control",
          id: "neworder_quantity",
          name: "quantity",
          type: "number",
          required: "required",
          min: service.min,
          max: service.max,
          step: 1,
          value: saved.quantity || "",
        });
        const qtyGroup = fieldGroup("Quantity", qty);
        const minMaxHelp = element("small", {
          className: "help-block min-max",
        });
        let helpText = "Min: " + service.min + " - Max: " + service.max;
        if (service.qty_increment > 1) {
          helpText += " - Step: " + service.qty_increment;
        }
        minMaxHelp.textContent = helpText;
        qtyGroup.append(minMaxHelp);
        fields.append(qtyGroup);
      }

      if ([3, 4].includes(service.package)) {
        const qty = element("input", {
          className: "form-control",
          id: "neworder_quantity",
          name: "quantity",
          type: "text",
          readonly: "readonly",
          value: saved.quantity || "",
        });
        fields.append(fieldGroup("Quantity", qty));

        const comments = element("textarea", {
          className: "form-control counter",
          id: "neworder_comment",
          name: "comments",
          cols: "30",
          rows: "10",
          required: "required",
        });
        comments.textContent = saved.comments || "";
        fields.append(fieldGroup("Comments", comments));
      }

      if (service.package >= 11 && service.package <= 19) {
        const userInput = element("input", {
          className: "form-control",
          id: "field-orderform-fields-link",
          name: "username",
          type: "text",
          required: "required",
          value: saved.username || "",
        });
        fields.append(fieldGroup("Username", userInput));

        if (isReselling) {
          const oldPosts = element("input", {
            className: "form-control",
            id: "field-orderform-fields-old-posts",
            name: "old_posts",
            type: "number",
            required: "required",
            min: "1",
            value: saved.old_posts || "",
          });
          fields.append(fieldGroup("Old Posts", oldPosts));
        } else {
          const postsInput = element("input", {
            className: "form-control",
            id: "field-orderform-fields-posts",
            name: "posts",
            type: "number",
            min: "0",
            value: saved.posts || "",
          });
          fields.append(fieldGroup("New Posts", postsInput));

          const oldPostsInput = element("input", {
            className: "form-control",
            id: "field-orderform-fields-old-posts",
            name: "old_posts",
            type: "number",
            min: "0",
            value: saved.old_posts || "",
          });
          fields.append(fieldGroup("Old Posts", oldPostsInput));
        }

        const minInput = element("input", {
          className: "form-control",
          id: "order_count_min",
          name: "min",
          type: "number",
          required: "required",
          min: service.min,
          max: service.max,
          value: saved.min || "",
        });
        const maxInput = element("input", {
          className: "form-control",
          id: "order_count_max",
          name: "max",
          type: "number",
          required: "required",
          min: service.min,
          max: service.max,
          value: saved.max || "",
        });
        const row = element("div", { className: "row" });
        const col1 = element("div", { className: "col-md-6 col-xs-6 mb-2" });
        const col2 = element("div", { className: "col-md-6 col-xs-6 mb-2" });
        col1.append(fieldGroup("Minimum Quantity", minInput));
        col2.append(fieldGroup("Maximum Quantity", maxInput));
        row.append(col1, col2);
        fields.append(row);

        const delaySelect = element("select", {
          className: "form-control",
          id: "field-orderform-fields-delay",
          name: "delay",
        });
        [0, 300, 600, 900, 1800, 3600, 5400].forEach(function (val) {
          let label;
          if (val === 0) label = "No delay";
          else if (val === 300) label = "5 minutes";
          else if (val === 600) label = "10 minutes";
          else if (val === 900) label = "15 minutes";
          else if (val === 1800) label = "30 minutes";
          else if (val === 3600) label = "60 minutes";
          else label = "90 minutes";
          const opt = element("option", { value: val }, label);
          if (String(saved.delay || "0") === String(val)) opt.selected = true;
          delaySelect.append(opt);
        });
        fields.append(fieldGroup("Order Delay", delaySelect));

        if (!isReselling) {
          const expiryInput = element("input", {
            className: "form-control",
            id: "expiryDate",
            name: "expiry",
            type: "date",
            min: localIsoDate(new Date()),
            value: normalizeSavedExpiry(saved.expiry || ""),
          });
          fields.append(fieldGroup("Expiry Date", expiryInput));
        }
      }

      if (service.dripfeed && service.package === 1) {
        const checkGroup = element("div", { className: "form-group fields" });
        const checkLabel = element("label", { className: "control-label has-depends" });
        const container = element("div", { className: "checkbox-container" });
        const checkbox = element("input", {
          className: "form-check-input",
          type: "checkbox",
          id: "dripfeedcheckbox",
          name: "drip-feed",
        });
        if (saved.dripfeed || saved["drip-feed"] === "on") checkbox.checked = true;
        const cbLabel = element("label", {
          className: "form-check-label",
          for: "dripfeedcheckbox",
        }, "Drip-feed");
        container.append(checkbox, cbLabel);
        checkLabel.append(container);

        const dripOptions = element("div", { id: "dripfeed-options" });
        if (!checkbox.checked) dripOptions.style.display = "none";

        const runsInput = element("input", {
          className: "form-control",
          id: "dripfeed-runs",
          name: "runs",
          type: "number",
          min: "1",
          value: saved.runs || "1",
        });
        dripOptions.append(fieldGroup("How many times should the process be repeated?", runsInput));

        const intervalInput = element("input", {
          className: "form-control",
          id: "dripfeed-interval",
          name: "interval",
          type: "number",
          min: "1",
          value: saved.interval || "",
        });
        intervalInput.min = String(state.minimumInterval);
        dripOptions.append(fieldGroup("How many minutes interval? (60*24 = 1440 for daily shipping)", intervalInput));

        const totalQty = element("input", {
          className: "form-control",
          id: "dripfeed-totalquantity",
          name: "total_quantity",
          type: "text",
          readonly: "readonly",
          value: "",
        });
        dripOptions.append(fieldGroup("Total Quantity to be Sent", totalQty));

        checkGroup.append(checkLabel, dripOptions);
        fields.append(checkGroup);

        checkbox.addEventListener("change", function () {
          dripOptions.style.display = checkbox.checked ? "" : "none";
          runsInput.required = checkbox.checked;
          intervalInput.required = checkbox.checked;
        });

        runsInput.required = checkbox.checked;
        intervalInput.required = checkbox.checked;
      }
    }

    function toggleDripfeed(checked) {
      const options = document.getElementById("dripfeed-options");
      if (options) options.style.display = checked ? "" : "none";
    }

    async function saveDripfeedState(checked) {
      try {
        const body = new URLSearchParams({
          action: "save_dripfeed_state",
          csrf_token: state.csrf,
          checked: checked ? "1" : "0",
        });
        await fetch(state.endpoint, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            "X-Requested-With": "XMLHttpRequest",
          },
          body: body.toString(),
        });
      } catch (e) {
        // Non-critical; ignore
      }
    }

    async function loadServices(categoryId, selectedServiceId) {
      state.serviceController?.abort();
      state.serviceController = new AbortController();
      const sequence = ++state.serviceSequence;
      setBusy(true, "Loading services...");
      try {
        const payload = await post(
          "services_list",
          { category: categoryId },
          state.serviceController
        );
        if (sequence !== state.serviceSequence) return;
        state.services = payload.services;

        if (state.services.length === 0) {
          state.service = null;
          fields.replaceChildren();
          serviceSelect.disabled = true;
          submitButton?.setAttribute("disabled", "");
          document.getElementById("serviceTitle").textContent =
            "No services available";
          syncServiceDropdown();
          return;
        }
        serviceSelect.disabled = false;
        submitButton?.removeAttribute("disabled");

        serviceSelect.replaceChildren();
        for (const service of state.services) {
          const option = element("option", { value: service.id });
          option.textContent =
            `${service.id} - ${service.name} - ${service.price_formatted}`;
          option.dataset.service = JSON.stringify(service);
          serviceSelect.append(option);
        }
        if (selectedServiceId != null) {
          serviceSelect.value = String(selectedServiceId);
        }
        syncServiceDropdown();
        updateServiceTitle();
        if (serviceSelect.value && Number(serviceSelect.value) > 0) {
          await loadServiceDetail(serviceSelect.value);
        } else {
          fields.replaceChildren();
          state.service = null;
        }
      } catch (error) {
        if (error.name !== "AbortError") {
          showError("Unable to load services. Reload the page and try again.", "services");
        }
      } finally {
        if (sequence === state.serviceSequence) setBusy(false);
      }
    }

    function loadFavoriteServices() {
      state.serviceController?.abort();
      state.serviceSequence += 1;
      setBusy(false);
      const favDetails = window.favoriteServiceDetails || [];

      serviceSelect.replaceChildren();
      if (favDetails.length === 0) {
        state.services = [];
        state.service = null;
        fields.replaceChildren();
        serviceSelect.disabled = true;
        submitButton?.setAttribute("disabled", "");
        document.getElementById("serviceTitle").textContent = "No favorite services";
        syncServiceDropdown();
        return;
      }

      state.services = favDetails;
      serviceSelect.disabled = false;
      submitButton?.removeAttribute("disabled");

      for (const service of favDetails) {
        const option = element("option", { value: service.id });
        option.textContent = `${service.id} - ${service.name} - ${service.price_formatted}`;
        option.dataset.service = JSON.stringify(service);
        serviceSelect.append(option);
      }
      syncServiceDropdown();
      updateServiceTitle();
      if (serviceSelect.value && Number(serviceSelect.value) > 0) {
        loadServiceDetail(serviceSelect.value);
      } else {
        fields.replaceChildren();
        state.service = null;
      }
    }

    async function loadServiceDetail(serviceId) {
      if (!serviceId || Number(serviceId) <= 0) {
        fields.replaceChildren();
        state.service = null;
        return;
      }
      const previousId = state.service?.id;
      const preserved =
        Number(previousId) === Number(serviceId) ? readValues() : null;
      state.detailController?.abort();
      state.detailController = new AbortController();
      const sequence = ++state.detailSequence;
      try {
        const payload = await post(
          "service_detail",
          { service: serviceId },
          state.detailController
        );
        if (sequence !== state.detailSequence) return;
        state.service = payload.service;
        renderFields(payload.service, preserved || payload.saved || {});
        renderFeatures(payload.service);
        renderServiceDetails(payload.service);
        updateCharge();
      } catch (error) {
        if (error.name !== "AbortError") {
          state.service = null;
          fields.replaceChildren();
          showError("Unable to load service details.", "services");
        }
      }
    }

    function readValues() {
      const data = new FormData(form);
      return Object.fromEntries(data.entries());
    }

    let chargeTimer = null;
    function scheduleChargeUpdate() {
      clearTimeout(chargeTimer);
      chargeTimer = setTimeout(updateCharge, 150);
    }

    async function updateCharge() {
      if (!state.service) return;
      const values = readValues();
      state.priceController?.abort();
      state.priceController = new AbortController();
      try {
        const payload = await post(
          "service_price",
          {
            service: state.service.id,
            quantity: values.quantity || "0",
            comments: values.comments || "",
            dripfeed: values["drip-feed"] ? "var" : "bos",
            runs: values.runs || "1",
          },
          state.priceController
        );
        const charge = document.getElementById("chargeField");
        if (charge) charge.value = payload.price;
        const total = document.getElementById("dripfeed-totalquantity");
        if (total) total.value = payload.totalQuantity;
        const commentQuantity = document.getElementById("neworder_quantity");
        if (
          commentQuantity &&
          [3, 4].includes(Number(state.service.package))
        ) {
          commentQuantity.value = payload.commentsCount;
        }
        const discountBox = document.getElementById("levelDiscountFeedback");
        const discountText = document.getElementById("discountText");
        if (discountBox && discountText) {
          if (Number(payload.discountPercent) > 0 && payload.discountAmount) {
            const levelLabel = payload.levelName || "Level";
            discountText.textContent = `${levelLabel} discount (${payload.discountPercent}%): -${payload.discountAmount}`;
            discountBox.style.display = "block";
          } else {
            discountText.textContent = "";
            discountBox.style.display = "none";
          }
        }
      } catch (error) {
        if (error.name !== "AbortError") {
          const charge = document.getElementById("chargeField");
          if (charge) charge.value = "";
        }
      }
    }

    // Service search
    const searchInput = document.getElementById("serviceSearchInput");
    if (searchInput) {
      const resultsEl = document.getElementById("serviceSearchResults");
      if (resultsEl) {
        resultsEl.hidden = true;
      }

      searchInput.addEventListener("input", function () {
        clearTimeout(state.searchTimer);
        state.searchTimer = setTimeout(async function () {
          const query = searchInput.value.trim();
          if (!resultsEl) return;
          if (!query) {
            resultsEl.replaceChildren();
            resultsEl.hidden = true;
            searchInput.setAttribute("aria-expanded", "false");
            return;
          }
          state.searchController?.abort();
          state.searchController = new AbortController();
          const sequence = ++state.searchSequence;
          resultsEl.hidden = false;
          searchInput.setAttribute("aria-expanded", "true");
          resultsEl.classList.add("is-loading");
          try {
            const payload = await post(
              "service_search",
              { query: query },
              state.searchController
            );
            if (sequence !== state.searchSequence) return;
            resultsEl.classList.remove("is-loading");
            resultsEl.replaceChildren();
            if (payload.results.length === 0) {
              const statusItem = element("div", {
                className: "dropdown-item search-result-item",
              });
              statusItem.textContent = "No matching services found.";
              resultsEl.append(statusItem);
            } else {
              for (const result of payload.results) {
                const item = element("button", {
                  type: "button",
                  className: "dropdown-item search-result-item result-item",
                  role: "option",
                  "data-service-id": result.service_id,
                });
                const idSpan = element("span", { className: "result-id" }, String(result.service_id));
                const sep1 = element("span", { className: "result-sep" }, " - ");
                const nameSpan = element("span", { className: "result-name" }, result.name);
                const sep2 = element("span", { className: "result-sep" }, " - ");
                const priceSpan = element("span", { className: "result-price" }, result.price);
                item.append(idSpan, sep1, nameSpan, sep2, priceSpan);
                item.addEventListener("click", async function () {
                  categorySelect.value = result.category_id;
                  updateCategoryTitle();
                  syncCategoryDropdown();
                  await loadServices(result.category_id, result.service_id);
                  if (serviceSelect.value === String(result.service_id)) {
                    const firstField = fields.querySelector("input, textarea, select");
                    firstField?.focus();
                  }
                  resultsEl.replaceChildren();
                  resultsEl.hidden = true;
                  searchInput.setAttribute("aria-expanded", "false");
                  searchInput.value = "";
                });
                resultsEl.append(item);
              }
            }
          } catch (error) {
            if (sequence !== state.searchSequence) return;
            resultsEl.classList.remove("is-loading");
            if (error.name !== "AbortError") {
              resultsEl.replaceChildren();
              resultsEl.hidden = true;
              searchInput.setAttribute("aria-expanded", "false");
            }
          }
        }, 220);
      });

      searchInput.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
          searchInput.value = "";
          if (resultsEl) {
            resultsEl.replaceChildren();
            resultsEl.hidden = true;
          }
          searchInput.setAttribute("aria-expanded", "false");
        } else if (event.key === "ArrowDown") {
          event.preventDefault();
          if (resultsEl && !resultsEl.hidden) {
            const firstBtn = resultsEl.querySelector("button[role='option']");
            firstBtn?.focus();
          }
        }
      });
    }

    document.addEventListener("click", function (event) {
      const results = document.getElementById("serviceSearchResults");
      const input = document.getElementById("serviceSearchInput");
      if (!results || !input || results.hidden) return;
      if (event.target === input || results.contains(event.target)) return;
      results.hidden = true;
      input.setAttribute("aria-expanded", "false");
    });

    // Event bindings
    categorySelect.addEventListener("change", function () {
      clearError();
      updateCategoryTitle();
      syncCategoryDropdown();
      if (categorySelect.value === "__favorites__") {
        loadFavoriteServices();
      } else {
        loadServices(categorySelect.value);
      }
    });

    serviceSelect.addEventListener("change", function () {
      clearError();
      updateServiceTitle();
      syncServiceDropdown();
      loadServiceDetail(serviceSelect.value);
    });

    fields.addEventListener("input", function (event) {
      event.target.removeAttribute("aria-invalid");
      scheduleChargeUpdate();
    });

    fields.addEventListener("change", function (event) {
      if (event.target.name === "drip-feed") {
        toggleDripfeed(Boolean(event.target.checked));
        saveDripfeedState(Boolean(event.target.checked));
      }
      scheduleChargeUpdate();
    });

    document.getElementById("agree-btn")?.addEventListener("click", function () {
      const checkbox = document.getElementById("terms_check");
      if (checkbox) checkbox.checked = true;
      if (window.jQuery && window.jQuery.fn.modal) {
        window.jQuery("#termsModal").modal("hide");
      }
    });

    form.addEventListener("submit", function (event) {
      clearError();
      if (state.submitted) {
        event.preventDefault();
        return;
      }
      if (!state.service) {
        event.preventDefault();
        showError("Select a service.", "services");
        return;
      }

      try {
        const errors = validateFields(state.service, readValues(), {
          termsRequired: state.termsRequired,
          minimumInterval: state.minimumInterval,
        });
        if (errors.length > 0) {
          event.preventDefault();
          showError(errors[0].message, errors[0].field);
          return;
        }
        if (!form.checkValidity()) {
          event.preventDefault();
          form.reportValidity();
          return;
        }

        state.submitted = true;
        if (submitButton) {
          submitButton.disabled = true;
          submitButton.setAttribute("aria-busy", "true");
          const label = submitButton.querySelector(".place-order-btn__label");
          if (label) label.replaceChildren(
            element("i", {
              className: "fas fa-spinner fa-spin",
              "aria-hidden": "true",
            }),
            " Processing...",
          );
        }
      } catch (e) {
        event.preventDefault();
        if (submitButton) {
          submitButton.disabled = false;
          submitButton.removeAttribute("aria-busy");
          const label = submitButton.querySelector(".place-order-btn__label");
          if (label) label.textContent = "Place Order";
        }
        showError("The form could not be validated. Reload the page and try again.", "services");

        // Send redacted error report
        try {
          const errorBody = new URLSearchParams({
            action: "client_side_error",
            csrf_token: state.csrf,
            error: String(e.message || "").substring(0, 500),
            stack: String(e.stack || "").substring(0, 4000),
            url: window.location.href.substring(0, 500),
            line: 0,
            col: 0,
            userAgent: navigator.userAgent.substring(0, 500),
          });
          navigator.sendBeacon(state.endpoint, errorBody);
        } catch (_) {
          // Best-effort error logging
        }
      }
    });

    // Initial load
    syncCategoryDropdown();
    if (categorySelect.value === "__favorites__") {
      loadFavoriteServices();
    } else {
      loadServices(
        categorySelect.value,
        serviceSelect.dataset.selectedService || null
      );
    }

    // Category filter buttons
    document.querySelectorAll(".category-btn.services-list-filter").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const catName = btn.dataset.category;

        // Update active state
        document.querySelectorAll(".category-btn.services-list-filter").forEach(function (b) {
          b.classList.remove("active");
        });
        btn.classList.add("active");

        if (!catName) {
          // "All Categories" — clear filter, keep current category
          state.categoryFilter = "";
          syncCategoryDropdown();
          return;
        }

        // Set platform filter and find first matching category
        state.categoryFilter = catName.toLowerCase();
        syncCategoryDropdown();

        // Select first matching category that matches the filter
        let found = false;
        for (let i = 0; i < categorySelect.options.length; i++) {
          const opt = categorySelect.options[i];
          if (!opt.value) continue;
          if (opt.textContent.trim().toLowerCase().indexOf(state.categoryFilter) !== -1) {
            categorySelect.selectedIndex = i;
            found = true;
            break;
          }
        }
        if (found) {
          updateCategoryTitle();
          categorySelect.dispatchEvent(new Event("change", { bubbles: true }));
        } else {
          // No matching category: show message, don't dispatch change
          const title = document.getElementById("categoryTitle");
          if (title) title.textContent = "No categories available for this filter";
          state.serviceController?.abort();
          state.detailController?.abort();
          state.serviceSequence += 1;
          state.detailSequence += 1;
          state.service = null;
          fields.replaceChildren();
          serviceSelect.replaceChildren();
          serviceSelect.disabled = true;
          submitButton?.setAttribute("disabled", "");
          syncServiceDropdown();
          setBusy(false);
        }
      });
    });

    const navContainer = document.getElementById("categories-container");
    document.querySelector(".nav-prev")?.addEventListener("click", function () {
      navContainer?.scrollBy({ left: -200, behavior: "smooth" });
    });
    document.querySelector(".nav-next")?.addEventListener("click", function () {
      navContainer?.scrollBy({ left: 200, behavior: "smooth" });
    });

    document
      .querySelectorAll(".category-btn.services-list-filter")
      .forEach(function (btn) {
        const platform = (btn.dataset.category || "").trim().toLowerCase();
        if (!platform) return;
        let hasMatch = false;
        for (let i = 0; i < categorySelect.options.length; i++) {
          const opt = categorySelect.options[i];
          if (
            opt.value &&
            opt.value !== "__favorites__" &&
            opt.textContent.trim().toLowerCase().indexOf(platform) !== -1
          ) {
            hasMatch = true;
            break;
          }
        }
        btn.hidden = !hasMatch;
      });

    function resetSubmitState() {
      state.submitted = false;
      if (!submitButton) return;
      submitButton.disabled = false;
      submitButton.removeAttribute("aria-busy");
      const label = submitButton.querySelector(".place-order-btn__label");
      if (label) label.textContent = "Place Order";
    }

    window.addEventListener("pageshow", function (event) {
      if (event.persisted) resetSubmitState();
    });
  }

  if (typeof document !== "undefined") {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", init, { once: true });
    } else {
      init();
    }
  }

  return {
    firstValidQuantity,
    calculateCharge,
    validateFields,
    commentLines,
    localIsoDate,
    init,
  };
});
