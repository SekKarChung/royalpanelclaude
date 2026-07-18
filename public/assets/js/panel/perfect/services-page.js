(function () {
  "use strict";

  const root = document.getElementById("services-page");
  if (!root) return;
  if (root.dataset.initialized === "true") return;
  root.dataset.initialized = "true";

  const rows = Array.from(root.querySelectorAll(".service-row"));
  const categories = Array.from(root.querySelectorAll(".services-category"));
  const searchInput = document.getElementById("serv-inp");
  const platformButtons = Array.from(root.querySelectorAll(".platform-filter"));
  const categoryTrigger = document.getElementById("category-trigger");
  const categoryMenu = document.getElementById("category-menu");
  const categorySearch = categoryMenu.querySelector(".category-search");
  const categoryOptions = Array.from(categoryMenu.querySelectorAll(".category-option"));
  const visibleCount = document.getElementById("services-visible-count");
  const emptyState = document.getElementById("services-empty-state");
  const copyStatus = document.getElementById("services-copy-status");
  const modal = document.getElementById("services-details-modal");
  const modalTitle = document.getElementById("services-details-title");
  const modalLoading = document.getElementById("services-details-loading");
  const modalError = document.getElementById("services-details-error");
  const modalDescription = document.getElementById("services-details-description");
  const orderLink = document.getElementById("services-order-link");

  const state = {
    platform: "all",
    categoryId: "all",
    query: "",
  };

  function normalize(value) {
    return String(value || "").trim().toLocaleLowerCase();
  }

  function applyFilters() {
    let totalVisible = 0;

    rows.forEach(function (row) {
      const platformMatch =
        state.platform === "all" || row.dataset.platform === state.platform;
      const categoryMatch =
        state.categoryId === "all" ||
        row.dataset.categoryId === state.categoryId;
      const searchMatch =
        state.query === "" ||
        normalize(row.dataset.search).includes(state.query);
      const visible = platformMatch && categoryMatch && searchMatch;
      row.hidden = !visible;
      if (visible) totalVisible += 1;
    });

    categories.forEach(function (category) {
      const hasVisibleRow = Array.from(
        category.querySelectorAll(".service-row")
      ).some(function (row) {
        return !row.hidden;
      });
      category.hidden = !hasVisibleRow;
    });

    visibleCount.textContent = String(totalVisible);
    emptyState.hidden = totalVisible !== 0;
  }

  let searchFrame = 0;
  searchInput.addEventListener("input", function () {
    state.query = normalize(searchInput.value);
    cancelAnimationFrame(searchFrame);
    searchFrame = requestAnimationFrame(applyFilters);
  });

  platformButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      state.platform = String(button.dataset.filter || "all");
      platformButtons.forEach(function (candidate) {
        const active = candidate === button;
        candidate.classList.toggle("active", active);
        candidate.setAttribute("aria-pressed", active ? "true" : "false");
      });
      applyFilters();
    });
  });

  function setCategoryMenuOpen(open) {
    categoryMenu.classList.toggle("open", open);
    categoryTrigger.setAttribute("aria-expanded", open ? "true" : "false");
    if (open) categorySearch.focus();
  }

  categoryTrigger.addEventListener("click", function () {
    setCategoryMenuOpen(!categoryMenu.classList.contains("open"));
  });

  categoryOptions.forEach(function (option) {
    option.addEventListener("click", function () {
      state.categoryId = String(option.dataset.value || "all");
      categoryOptions.forEach(function (candidate) {
        candidate.setAttribute(
          "aria-selected",
          candidate === option ? "true" : "false"
        );
      });
      categoryTrigger.querySelector(".category-current").textContent =
        option.querySelector("span").textContent;
      setCategoryMenuOpen(false);
      applyFilters();
    });
  });

  categorySearch.addEventListener("input", function () {
    const query = normalize(categorySearch.value);
    categoryOptions.forEach(function (option) {
      if (option.dataset.value === "all") {
        option.hidden = false;
        return;
      }
      option.hidden = !normalize(option.textContent).includes(query);
    });
  });

  document.addEventListener("click", function (event) {
    if (!event.target.closest("#category-trigger, #category-menu")) {
      setCategoryMenuOpen(false);
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") setCategoryMenuOpen(false);
  });

  async function copyText(value) {
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(value);
        return;
      } catch (error) {
        // Permission can be denied even when the Clipboard API exists.
      }
    }
    const textarea = document.createElement("textarea");
    textarea.value = value;
    textarea.setAttribute("readonly", "");
    textarea.style.position = "fixed";
    textarea.style.opacity = "0";
    document.body.appendChild(textarea);
    textarea.select();
    const copied = document.execCommand("copy");
    textarea.remove();
    if (!copied) throw new Error("copy_failed");
  }

  root.addEventListener("click", async function (event) {
    const copyButton = event.target.closest(".copy-service-id");
    if (copyButton) {
      const serviceId = String(copyButton.dataset.serviceId || "");
      try {
        await copyText(serviceId);
        copyStatus.textContent = "Service ID " + serviceId + " copied.";
        copyButton.classList.add("is-copied");
        window.setTimeout(function () {
          copyButton.classList.remove("is-copied");
        }, 1200);
      } catch (error) {
        copyStatus.textContent = "Unable to copy service ID.";
      }
      return;
    }

    const detailsButton = event.target.closest(".details-button");
    if (!detailsButton) {
      // Handle favorite star toggle
      const starBtn = event.target.closest(".btn-toggle-favorite");
      if (starBtn) {
        event.preventDefault();
        event.stopPropagation();

        var elog = function () {
          var args = Array.prototype.slice.call(arguments);
          var msg = args.join(" ");
          console.log("[FAV]", msg);

          fetch(root.dataset.endpoint || "/ajax_data", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
            body: new URLSearchParams({
              action: "log_favorite_client_debug",
              message: msg
            }).toString()
          }).catch(function() {});
        };

        if (starBtn.classList.contains("loading")) {
          elog("SKIP: already loading");
          return;
        }
        starBtn.classList.add("loading");

        let serviceId = Number(starBtn.dataset.id);
        let icon = starBtn.querySelector("i");
        let wasFav = icon.classList.contains("fas");

        elog("CLICK service=", serviceId, "wasFavorited=", wasFav, "csrfLen=", (window.csrfTokenVal || "").length, "endpoint=", root.dataset.endpoint || "/ajax_data");

        // Optimistic UI
        icon.className = wasFav ? "far fa-star" : "fas fa-star text-neon-cyan";

        let body = new URLSearchParams({ action: "toggle_favorite", service: serviceId, csrf_token: window.csrfTokenVal || "" });
        elog("REQUEST body=", body.toString());

        fetch(root.dataset.endpoint || "/ajax_data", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
          body: body.toString(),
        })
          .then(function (r) {
            starBtn.classList.remove("loading");
            elog("RESPONSE status=", r.status, "ok=", r.ok);
            return r.text().then(function (txt) { elog("RESPONSE raw=", txt.substring(0, 300)); return JSON.parse(txt); });
          })
          .then(function (res) {
            elog("PARSED ok=", res.ok, "favorited=", res.favorited, "error=", res.error || "none");
            if (res && res.ok) {
              icon.className = res.favorited ? "fas fa-star text-neon-cyan" : "far fa-star";
              elog("SUCCESS: new state =", res.favorited ? "FAVORITED" : "UNFAVORITED");
            } else {
              elog("FAIL: reverting UI to wasFavorited=", wasFav);
              icon.className = wasFav ? "fas fa-star text-neon-cyan" : "far fa-star";
            }
          })
          .catch(function (err) {
            starBtn.classList.remove("loading");
            elog("NETWORK ERROR:", err.message || err);
            icon.className = wasFav ? "fas fa-star text-neon-cyan" : "far fa-star";
          });
        return;
      }
      return;
    }

    const serviceId = String(detailsButton.dataset.serviceId || "");
    const serviceName = String(detailsButton.dataset.serviceName || "");
    modalTitle.textContent = serviceId + " - " + serviceName;
    modalDescription.textContent = "";
    modalError.hidden = true;
    modalLoading.hidden = false;
    if (orderLink) {
      orderLink.href =
        "/neworder?select_service_id=" + encodeURIComponent(serviceId);
    }

    if (
      !window.jQuery ||
      typeof window.jQuery.fn.modal !== "function"
    ) {
      modalError.textContent = "The details dialog could not be opened.";
      modalError.hidden = false;
      modalLoading.hidden = true;
      return;
    }

    window.jQuery(modal).modal("show");

    try {
      const body = new URLSearchParams({
        action: "services_public_detail",
        service: serviceId,
        csrf_token: root.dataset.csrfToken || "",
      });
      const endpoint = root.dataset.endpoint || "/ajax_data";
      const response = await fetch(endpoint, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8",
          "X-Requested-With": "XMLHttpRequest",
        },
        body: body.toString(),
      });
      const payload = await response.json();
      if (!response.ok || !payload.ok) {
        throw new Error(payload.error || "detail_request_failed");
      }
      modalDescription.textContent =
        payload.service.description || "No description is available.";
    } catch (error) {
      modalError.textContent =
        "Unable to load service details. Please try again.";
      modalError.hidden = false;
    } finally {
      modalLoading.hidden = true;
    }
  });

  applyFilters();
})();
