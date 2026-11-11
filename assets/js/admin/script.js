"use strict";
// script.js
/**
 * Generates a secure password with configurable length and character sets
 * @param {number} length - Password length (default: 12)
 * @param {boolean} includeSpecialChars - Whether to include special characters (default: true)
 * @returns {string} Generated password
 */
function generatePassword(length = 12, includeSpecialChars = true) {
  // Basic character set with lowercase, uppercase, and numbers
  let charset =
    "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";

  // Add special characters if requested
  if (includeSpecialChars) {
    charset += "!@#$%^&*()_-+=<>?";
  }

  // Use a more secure random number generation approach when possible
  let password = "";
  const randomValues = new Uint32Array(length);

  // Use crypto.getRandomValues if available (more secure), fall back to Math.random
  if (window.crypto && window.crypto.getRandomValues) {
    window.crypto.getRandomValues(randomValues);
    for (let i = 0; i < length; i++) {
      password += charset.charAt(randomValues[i] % charset.length);
    }
  } else {
    for (let i = 0; i < length; i++) {
      password += charset.charAt(Math.floor(Math.random() * charset.length));
    }
  }

  return password;
}

/**
 * Sets a generated password to the user_password field
 */
function setUserPassword() {
  $("#user_password").val(generatePassword());
}

// Cache commonly used selectors and values
const App = {
  init: function () {
    this.siteUrl = $("head base").attr("href") || "";
    this.cache();
    this.bindEvents();
    this.initializeComponents();
    this.applyCollapsedFromStorage();
    // Reveal the page only after applying prefs to avoid flicker
    $("#servicesPageRoot").removeClass("prefs-pending");
  },

  cache: function () {
    this.$document = $(document);
    this.$modalDiv = $("#modalDiv");
    this.$subsDiv = $("#subsDiv");
    this.$modalTitle = $("#modalTitle");
    this.$modalContent = $("#modalContent");
    this.$subsTitle = $("#subsTitle");
    this.$subsContent = $("#subsContent");
    this.$serviceMode = $("#serviceMode");
    this.$provider = $("#provider");
    this.$checkAll = $("#checkAll");
    this.loadingHtml =
      '<div class="modal-body text-center"><div class="fa-3x"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i></div></div>';
    this.collapsedLsKey = "servicesPage.collapsedCategoryIds";
  },

  bindEvents: function () {
    // Service list loading
    $("#serviceList").on("click", this.loadServiceList.bind(this));

    // Modal events
    this.$modalDiv.on("show.bs.modal", this.handleModalShow.bind(this));
    this.$modalDiv.on("hidden.bs.modal", this.handleModalHidden.bind(this));
    this.$subsDiv.on("show.bs.modal", this.handleSubsShow.bind(this));

    // Service import form submit handling
    this.$document.on(
      "submit",
      "#serviceImportForm",
      this.handleServiceImport.bind(this),
    );

    // Rate buttons
    this.$document.on(
      "click",
      '[id^="delete_rate_button-"]',
      this.handleRateButtonClick,
    );
    this.$document.on("keyup", '[id^="rate-"]', this.handleRateInput);

    // Service category collapse/expand
    this.$document.on(
      "click",
      '[id^="collapedAdd-"]',
      this.toggleServiceCategory,
    );
    $("#allServices").on("click", this.toggleAllServices);

    // Search handlers
    $("#priceSearch").on("keyup", this.handlePriceSearch);
    $("#priceService").on("keyup", this.handleServiceSearch.bind(this));
    this.$document.on(
      "click",
      ".search-filter-option",
      this.handleSearchFilterChange,
    );

    // Provider service selection
    this.$provider.on("change", this.handleProviderChange.bind(this));
    this.$serviceMode.on("change", this.handleServiceModeChange);

    // Other change handlers
    $("#saleprice_cal").on("change", getSalePrice);
    $("#subscription_package").on("change", getSubscription);

    // Confirm modal
    $("#confirmChange").on("show.bs.modal", this.handleConfirmShow.bind(this));
    $("#confirmYes").on("click", this.handleConfirmYes.bind(this));

    // Bulk actions
    // Unbind any legacy immediate-submit handlers to avoid accidental submits
    this.$document.off("click", ".bulk-drip");
    this.$document.off("click", ".bulk-sort");
    // Tickets and Clients pages own .bulkorder, #checkAll, .selectOrder
    // (Logs and orders pages need the generic handler; those pages use their own)
    if (
      window.location.pathname.indexOf('/admin/tickets') === -1 &&
      window.location.pathname.indexOf('/admin/clients') === -1
    ) {
      this.$document.off("click", ".bulkorder");
      this.$document.on("click", ".bulkorder", this.handleBulkOrder);
      this.$checkAll.on("click", this.handleCheckAll);
      this.$document.on("click", ".selectOrder", this.handleSelectOrder);
    }
    // Support both old and new class names for bulk actions so either HTML version works
    this.$document.on(
      "click",
      ".bulk-change-status, .bulk-status",
      this.handleBulkChangeStatus.bind(this),
    );
    this.$document.on(
      "click",
      ".bulk-cancel-refund, .bulk-cancel",
      this.handleBulkCancelRefund.bind(this),
    );
    // Removed direct AJAX handlers for .bulk-status and .bulk-cancel to enforce single POST via the form.
    this.$document.on("click", ".bulk-copy", this.handleBulkCopy.bind(this));

    // === SUBMENU: hover-only submenus are unreachable without a mouse ===
    this.$document.on(
      "click",
      "li.dropdown-submenu > a.dropdown_menu",
      function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $li = $(this).closest("li.dropdown-submenu");
        var wasOpen = $li.hasClass("open");
        $li
          .parent()
          .find("> li.dropdown-submenu.open")
          .removeClass("open")
          .find("> a.dropdown_menu")
          .attr("aria-expanded", "false");
        $li.toggleClass("open", !wasOpen);
        $(this).attr("aria-expanded", wasOpen ? "false" : "true");
      },
    );
    this.$document.on("click", function () {
      $("li.dropdown-submenu.open")
        .removeClass("open")
        .find("> a.dropdown_menu")
        .attr("aria-expanded", "false");
    });
    this.$document.on("keydown", function (e) {
      if (e.key === "Escape") {
        $("li.dropdown-submenu.open")
          .removeClass("open")
          .find("> a.dropdown_menu")
          .attr("aria-expanded", "false");
      }
    });

    // === BULK: Assign Category ===
    this.$document.on("click", ".bulk-assign-category", function (e) {
      e.preventDefault();
      const $select = $("#bulkTargetCategory").empty();

      // Build the dropdown options using ONLY the visible category name
      $(".categories").each(function () {
        const cid = String($(this).data("id"));
        // Only grab the clean category label
        const name =
          $(this).find(".category-name").first().text().trim() ||
          `Category #${cid}`;

        $select.append($("<option/>", { value: cid, text: name }));
      });

      $("#bulkAssignCategoryModal").modal("show");
    });

    // Confirm Assign
    this.$document.on("click", "#bulkAssignCategorySubmit", function () {
      const target = $("#bulkTargetCategory").val();
      if (!target) return;
      $("#bulkTargetCategoryInput").val(target);
      $("#bulkStatus").val("assign_category");
      $("#confirmYes").removeAttr("href");
      $("#confirmChange").modal("show");
      $("#bulkAssignCategoryModal").modal("hide");
    });

    // === BULK: Drip-feed on/off ===
    this.$document.on("click", ".bulk-drip", function (e) {
      e.preventDefault();
      const val = $(this).data("value"); // "2" enable, "1" disable
      $("#bulkDripValueInput").val(val);
      $("#bulkStatus").val("bulk_drip");
      $("#confirmYes").removeAttr("href");
      $("#confirmChange").modal("show");
    });

    // === BULK: Sort by rate (per affected categories) ===
    this.$document.on("click", ".bulk-sort", function (e) {
      e.preventDefault();
      const order = $(this).data("order"); // "asc" | "desc"
      $("#bulkSortOrderInput").val(order);
      $("#bulkStatus").val("bulk_sort");
      $("#confirmYes").removeAttr("href");
      $("#confirmChange").modal("show");
    });

    // Duplicate bulk-edit handler intentionally removed to prefer the view's implementation.
  },

  // New method to handle service import form submission
  handleServiceImport: function (e) {
    e.preventDefault();
    const $form = $(e.currentTarget);
    const formData = $form.serialize();

    // Show loading spinner
    const $submitButton = $form.find('button[type="submit"]');
    const originalButtonText = $submitButton.html();
    $submitButton.html('<i class="fas fa-spinner fa-spin"></i> Processing...');
    $submitButton.prop("disabled", true);

    // Clear any previous error messages
    $form.find(".alert").remove();

    // Get the action URL - ensure it's correct
    let actionUrl = $form.attr("action");

    // If action is empty or undefined, try to determine it from the form ID or context
    if (!actionUrl) {
      if ($form.attr("id") === "serviceImportForm") {
        actionUrl = this.siteUrl + "admin/services/get_service_add";
      } else {
        actionUrl = this.siteUrl + "admin/services/get_services_add";
      }
    }

    $.ajax({
      url: actionUrl,
      type: $form.attr("method") || "POST",
      data: formData,
      dataType: "text", // <-- accept text
      success: function (raw) {
        $submitButton.html(originalButtonText);
        $submitButton.prop("disabled", false);

        let response;
        try {
          response = JSON.parse(raw);
        } catch (e) {
          alert("Server returned non-JSON:\n" + raw.slice(0, 600));
          return;
        }

        // Normalize keys from different backend response shapes
        const status = response.status || response.t || response.s || "";
        const message = response.message || response.m || "";
        const redirect = response.redirect || response.r || "";

        if (status === "success" || status === "warning") {
          if (redirect) {
            window.location.href = redirect;
            return;
          }
          $form.prepend(
            '<div class="alert alert-' +
              (status === "success" ? "success" : "warning") +
              '">' +
              (message || "Services imported successfully") +
              "</div>",
          );
          setTimeout(function () {
            if (response.closeModal) {
              $form.closest(".modal").modal("hide");
            }
            if (response.reload) {
              window.location.reload();
            } else {
              window.location.reload();
            } // Always reload to see changes
          }, 1500);
        } else {
          $form.prepend(
            '<div class="alert alert-danger">' +
              (message || "Failed to import services") +
              "</div>",
          );
        }
      },
      error: function (xhr, status, error) {
        $submitButton.html(originalButtonText);
        $submitButton.prop("disabled", false);

        // Enhanced error handling with more details
        let errorMessage = "Request failed";

        if (xhr.responseJSON && xhr.responseJSON.message) {
          errorMessage += ": " + xhr.responseJSON.message;
        } else if (xhr.responseText) {
          try {
            const response = JSON.parse(xhr.responseText);
            if (response.message) {
              errorMessage += ": " + response.message;
            } else if (response.m) {
              errorMessage += ": " + response.m;
            }
          } catch (e) {
            // If it's not JSON, show the actual response for debugging
            if (xhr.responseText.trim()) {
              // Show error details on page
              $form.prepend(
                '<div class="alert alert-warning"><strong>Debug Info:</strong><br><pre style="font-size: 11px; max-height: 200px; overflow-y: auto;">' +
                  xhr.responseText.slice(0, 1000) +
                  "</pre></div>",
              );
              alert(
                "Server returned non-JSON response:\n" +
                  xhr.responseText.slice(0, 800),
              );
            }
            errorMessage += " (" + xhr.status + ")";
          }
        } else {
          errorMessage += " (" + xhr.status + ")";
        }

        $form.prepend(
          '<div class="alert alert-danger">' + errorMessage + "</div>",
        );
      },
    });
  },

  initializeComponents: function () {
    // Initialize TinyToggle components
    this.initTinyToggle();

    // Initial setup calls
    getProvider();
    getSalePrice();
    getSubscription();

    // Initialize rate button visibility
    $('[id^="delete_rate_button-"]').each(function () {
      const id = $(this).attr("data-service");
      const priceLength = $("#rate-" + id).val().length;
      $(this).css("visibility", priceLength > 0 ? "visible" : "hidden");
    });
  },

  loadServiceList: function (e) {
    const $target = $(e.currentTarget);
    $("#serviceListContent").html(this.loadingHtml);

    const href = $target.attr("data-href");
    const active = $target.attr("data-active");

    // Build POST data and include CSRF token if present (non-breaking)
    const postData = { active: active };

    // Try common places for CSRF token: meta tags or global vars
    try {
      const metaToken =
        document.querySelector('meta[name="csrf-token"]') ||
        document.querySelector('meta[name="_csrf"]');
      const metaParam =
        document.querySelector('meta[name="csrf-param"]') ||
        document.querySelector('meta[name="csrf-name"]');
      const token = metaToken
        ? metaToken.getAttribute("content")
        : window.CSRF_TOKEN || window.csrfToken || null;
      const param = metaParam
        ? metaParam.getAttribute("content")
        : window.CSRF_PARAM || window.csrfParam || "_csrf";
      if (token) {
        postData[param] = token;
      }
    } catch (err) {
      // ignore errors; leave postData as-is
    }

    $.ajax({
      // `data-href` already contains the full absolute URL generated by PHP's site_url()
      url: href,
      type: "POST",
      data: postData,
      dataType: "html",
      success: function (data) {
        $("#serviceListContent").html(data);
        // Initialize handlers for the service multi-select UI
        if (typeof App.initServiceDropdownHandlers === "function") {
          App.initServiceDropdownHandlers();
        }
      },
      error: function (xhr, status, error) {
        let errorMessage = "Failed to load service list";

        if (xhr.responseText) {
          try {
            errorMessage += ": " + JSON.parse(xhr.responseText).message;
          } catch (e) {
            errorMessage += " (" + xhr.status + ")";
          }
        }

        $("#serviceListContent").html(
          '<div class="alert alert-danger">' + errorMessage + "</div>",
        );
      }.bind(this),
    });
  },

  handleModalShow: function (e) {
    const $trigger = $(e.relatedTarget);
    if (!$trigger || !$trigger.length) {
      return;
    }
    const action = $trigger.data("action");
    if (!action) {
      return;
    }

    // Clean up any existing content first
    this.$modalContent.empty();
    this.$modalContent.html(this.loadingHtml);

    const id = $trigger.data("id");

    // Remove any existing event handlers to prevent conflicts
    $(document).off("submit", "#editServiceForm");
    $(document).off("submit", "#serviceImportForm");

    $.ajax({
      url: this.siteUrl + "admin/ajax_data",
      type: "POST",
      data: {
        action: action,
        id: id,
        csrf_token:
          $('meta[name="csrf-token"]').attr("content") ||
          $('input[name="csrf_token"]').val() ||
          "",
      },
      dataType: "json",
      success: function (data) {
        if (data && data.title && data.content) {
          this.$modalTitle.html(data.title);
          this.$modalContent.html(data.content);
          this.initDatepicker();

          // Re-initialize components after content load
          setTimeout(() => {
            if (typeof this.initServiceImport === "function") {
              this.initServiceImport();
            }
            if (typeof this.initSeoKeywords === "function") {
              this.initSeoKeywords();
            }
          }, 100);
        } else {
          this.$modalContent.html(
            '<div class="alert alert-danger">Invalid response data</div>',
          );
        }
      }.bind(this),
      error: function (xhr, status, error) {
        let errorMessage = "Request failed";
        if (xhr.responseJSON && xhr.responseJSON.message) {
          errorMessage += ": " + xhr.responseJSON.message;
        } else if (xhr.responseText) {
          try {
            const response = JSON.parse(xhr.responseText);
            if (response.message) {
              errorMessage += ": " + response.message;
            }
          } catch (e) {
            errorMessage += " (" + xhr.status + ")";
          }
        } else {
          errorMessage += " (" + xhr.status + ")";
        }
        this.$modalContent.html(
          '<div class="alert alert-danger">' + errorMessage + "</div>",
        );
      }.bind(this),
    });
  },

  // Initialize service import specific features
  initServiceImport: function () {
    // Add specific initialization for service import if needed
    const $calculateButton = $("#calculatePrices");
    if ($calculateButton.length) {
      $calculateButton.on("click", function () {
        const fixed = parseFloat($("#raise-fixed").val()) || 0;
        const percent = parseFloat($("#raise-percent").val()) || 0;

        $(".services-import__price").each(function () {
          if (!$(this).prop("readonly")) {
            const baseRate = parseFloat($(this).attr("data-rate")) || 0;
            const percentValue = (baseRate * percent) / 100;
            const total = baseRate + percentValue + fixed;
            $(this).val(total.toFixed(2));
          }
        });
      });
    }

    // Add functionality for service locking and deletion
    this.initServiceImportControls();
  },

  // Initialize service import control buttons
  initServiceImportControls: function () {
    // Handle service deletion
    $(".delete-service")
      .off("click")
      .on("click", function () {
        const id = $(this).attr("data-service");
        const category = $(this).attr("data-category");
        $("li#providerService-" + id).remove();

        // Remove category if empty
        if (
          $(
            "#providerCategory-" +
              category +
              " > .services-import__packages > ul > li",
          ).length === 0
        ) {
          $("#providerCategory-" + category).remove();
        }
      });

    // Handle service locking
    $(".toggle-lock")
      .off("click")
      .on("click", function () {
        const serviceId = $(this).attr("data-service");
        const $icon = $(this).find("i");
        const $input = $(
          '.services-import__price[data-service="' + serviceId + '"]',
        );

        if ($icon.hasClass("fa-unlock")) {
          $icon.removeClass("fa-unlock").addClass("fa-lock");
          $input.prop("readonly", true).addClass("locked");
        } else {
          $icon.removeClass("fa-lock").addClass("fa-unlock");
          $input.prop("readonly", false).removeClass("locked");
        }
      });

    // Reset calculations
    $("#reset-calculations")
      .off("click")
      .on("click", function () {
        $("#raise-fixed").val("");
        $("#raise-percent").val("");

        $(".services-import__price").each(function () {
          if (!$(this).prop("readonly")) {
            const rate = $(this).attr("data-rate");
            const service = $(this).attr("data-service");
            $("#servicePriceCal" + service).val(rate);
          }
        });
      });
  },

  handleModalHidden: function () {
    this.$modalTitle.html("");
    this.$modalContent.html("");
  },

  handleSubsShow: function (e) {
    $.ajax({
      url: this.siteUrl + "admin/ajax_data",
      type: "POST",
      data: {
        action: $(e.relatedTarget).data("action"),
        id: $(e.relatedTarget).data("id"),
        csrf_token:
          $('meta[name="csrf-token"]').attr("content") ||
          $('input[name="csrf_token"]').val() ||
          "",
      },
      dataType: "json",
      success: function (data) {
        if (data && data.title && data.content) {
          this.$subsTitle.html(data.title);
          this.$subsContent.html(data.content);
          this.initDatepicker();
        } else {
          this.$subsContent.html(
            '<div class="alert alert-danger">Invalid response data</div>',
          );
        }
      }.bind(this),
      error: function (xhr, status, error) {
        let errorMessage = "Request failed";

        if (xhr.responseJSON && xhr.responseJSON.message) {
          errorMessage += ": " + xhr.responseJSON.message;
        } else if (xhr.responseText) {
          try {
            const response = JSON.parse(xhr.responseText);
            if (response.message) {
              errorMessage += ": " + response.message;
            }
          } catch (e) {
            errorMessage += " (" + xhr.status + ")";
          }
        } else {
          errorMessage += " (" + xhr.status + ")";
        }

        this.$subsContent.html(
          '<div class="alert alert-danger">' + errorMessage + "</div>",
        );
      }.bind(this),
    });
  },

  handleRateButtonClick: function () {
    const id = $(this).attr("data-service");
    $("#rate-" + id).val("");
    $("#delete_rate_button-" + id).css("visibility", "hidden");
  },

  handleRateInput: function () {
    const id = $(this).attr("data-service");
    const priceLength = $("#rate-" + id).val().length;
    $("#delete_rate_button-" + id).css(
      "visibility",
      priceLength > 0 ? "visible" : "hidden",
    );
  },

  toggleServiceCategory: function () {
    const id = $(this).data("category");
    const isCollapsed = $(this).hasClass("collapsed");

    if (!isCollapsed) {
      $(".Service" + id).hide();
      $(this).addClass("collapsed");
      App.persistAddCollapsed(id);
    } else {
      $(".Service" + id).show();
      $(this).removeClass("collapsed");
      App.persistRemoveCollapsed(id);
    }
    App.updateGlobalCollapseIcon();
  },

  toggleAllServices: function () {
    if ($(this).hasClass("fa-compress")) {
      $(this).removeClass("fa-compress").addClass("fa-expand");
      // Select any element that has a class containing 'Servicecategory-' (robust for multiple classes)
      $('[class*="Servicecategory-"]').hide();
      $('[id^="collapedAdd-"]').addClass("collapsed");
      App.persistCollapseAll();
    } else {
      $(this).removeClass("fa-expand").addClass("fa-compress");
      $('[class*="Servicecategory-"]').show();
      $('[id^="collapedAdd-"]').removeClass("collapsed");
      App.persistClearAll();
    }
  },

  handlePriceSearch: function () {
    const filter = $(this).val().toUpperCase();
    $('[id^="servicepriceList-"]').each(function () {
      const name = $(this).attr("data-name") || "";
      $(this).toggle(name.toUpperCase().indexOf(filter) > -1);
    });
  },

  _searchDebounceTimer: null,
  _searchRowCache: null,

  buildSearchCache: function () {
    // Build a flat array of row data ONCE to avoid repeated DOM queries
    const rows = [];
    $('[data-id^="service-"]').each(function () {
      const $el = $(this);
      rows.push({
        el: this,
        $el: $el,
        serviceName: ($el.attr("data-service") || "").toUpperCase(),
        serviceId: ($el.data("id") || "").toString().replace("service-", ""),
        apiService: $el.attr("data-api-service") || "",
        categoryName: ($el.attr("data-category-name") || "").toUpperCase(),
      });
    });
    App._searchRowCache = rows;
  },

  handleServiceSearch: function () {
    // Debounce: wait 150ms after last keystroke before filtering
    clearTimeout(App._searchDebounceTimer);
    App._searchDebounceTimer = setTimeout(function () {
      App.executeServiceSearch();
    }, 150);
  },

  executeServiceSearch: function () {
    if (!App._searchRowCache) {
      App.buildSearchCache();
    }

    const filter = $("#priceService").val().toUpperCase();
    const searchFilter = $("#search-filter-label").attr("data-filter") || "all";
    const cache = App._searchRowCache;

    // Track which categories have visible rows
    const categoryVisibleCounts = {};

    for (let i = 0; i < cache.length; i++) {
      const row = cache[i];
      let match = false;

      if (filter === "") {
        match = true; // empty filter shows all
      } else if (searchFilter === "all") {
        match =
          row.serviceName.indexOf(filter) > -1 ||
          row.serviceId.indexOf(filter) > -1 ||
          row.apiService.indexOf(filter) > -1 ||
          row.categoryName.indexOf(filter) > -1;
      } else if (searchFilter === "service_name") {
        match = row.serviceName.indexOf(filter) > -1;
      } else if (searchFilter === "service_id") {
        match = row.serviceId.indexOf(filter) > -1;
      } else if (searchFilter === "api_service") {
        match = row.apiService.indexOf(filter) > -1;
      } else if (searchFilter === "category_name") {
        match = row.categoryName.indexOf(filter) > -1;
      }

      row.$el.toggle(match);
      row.$el.toggleClass("serviceshow", match);

      if (match) {
        const catId = row.$el.closest(".categories").data("id");
        categoryVisibleCounts[catId] = (categoryVisibleCounts[catId] || 0) + 1;
      }
    }

    // Show/hide category blocks based on visible rows
    $(".categories").each(function () {
      const catId = $(this).data("id");
      $(this).toggle((categoryVisibleCounts[catId] || 0) > 0);
    });
  },

  _handleServiceSearchCompat: function () {
    // Compatibility wrapper for direct calls
    App.handleServiceSearch();
  },

  handleSearchFilterChange: function (e) {
    e.preventDefault();
    const filter = $(this).data("filter");
    const label = $(this).text();
    $("#search-filter-label").text(label).attr("data-filter", filter);
    // Trigger search
    App.handleServiceSearch();
  },

  initTinyToggle: function () {
    // Prefer the dedicated initializer if present to avoid conflicts
    if (typeof window.initSecretToggle === "function") {
      window.initSecretToggle();
      return;
    }

    // Fallback: initialize tinyToggle directly with secure POST
    if (typeof $.fn.tinyToggle !== "function") {
      return; // plugin not loaded; leave native checkbox visible
    }

    $(".tiny-toggle").each(function () {
      var $toggle = $(this);
      var isProcessing = false;

      $toggle.tinyToggle({
        onCheck: function () {
          if (isProcessing) return false;
          isProcessing = true;
          var id = $toggle.data("id");
          var url = $toggle.data("url");
          var token = $toggle.data("token");
          var originalState = $toggle.prop("checked");

          $.ajax({
            url: url,
            type: "POST",
            data: { id: id, type: "on", csrf_token: token },
            dataType: "text",
          })
            .done(function (result) {
              var normalized =
                typeof result === "string"
                  ? result.replace(/\uFEFF/g, "").trim()
                  : result;
              var ok =
                normalized == "1" ||
                normalized == 1 ||
                normalized === true ||
                normalized === "ok";
              if (ok) {
                $toggle.prop("checked", true);
                $('[data-toggle="' + id + '"]').removeClass("grey");
              } else {
                $toggle.prop("checked", originalState);
                App.showToast("Unsuccessful", "Operation failed", "error");
              }
            })
            .fail(function (xhr, status, error) {
              $toggle.prop("checked", originalState);
              App.showToast("Unsuccessful", "Operation failed", "error");
            })
            .always(function () {
              isProcessing = false;
            });

          return false; // prevent immediate visual flip
        },
        onUncheck: function () {
          if (isProcessing) return false;
          isProcessing = true;
          var id = $toggle.data("id");
          var url = $toggle.data("url");
          var token = $toggle.data("token");
          var originalState = $toggle.prop("checked");

          $.ajax({
            url: url,
            type: "POST",
            data: { id: id, type: "off", csrf_token: token },
            dataType: "text",
          })
            .done(function (result) {
              var normalized =
                typeof result === "string"
                  ? result.replace(/\uFEFF/g, "").trim()
                  : result;
              var ok =
                normalized == "1" ||
                normalized == 1 ||
                normalized === true ||
                normalized === "ok";
              if (ok) {
                $toggle.prop("checked", false);
                $('[data-toggle="' + id + '"]').addClass("grey");
              } else {
                $toggle.prop("checked", originalState);
                App.showToast("Unsuccessful", "Operation failed", "error");
              }
            })
            .fail(function (xhr, status, error) {
              $toggle.prop("checked", originalState);
              App.showToast("Unsuccessful", "Operation failed", "error");
            })
            .always(function () {
              isProcessing = false;
            });

          return false; // prevent immediate visual flip
        },
      });
    });
  },

  handleProviderChange: function () {
    const provider = this.$provider.val();
    this.getProviderServices(provider);
  },

  getProviderServices: function (provider) {
    if (provider == 0) {
      $("#provider_service").hide();
      return;
    }

    // Show loading indicator
    $("#provider_service")
      .show()
      .html(
        '<div class="text-center"><i class="fas fa-spinner fa-spin"></i> Loading services...</div>',
      );

    $.ajax({
      url: this.siteUrl + "admin/ajax_data",
      type: "POST",
      data: {
        action: "providers_list",
        provider: provider,
      },
      dataType: "html",
      success: function (data) {
        $("#provider_service").html(data);
      },
      error: function (xhr, status, error) {
        let errorMessage = "Error loading provider services!";

        if (xhr.responseText) {
          try {
            const response = JSON.parse(xhr.responseText);
            if (response.message) {
              errorMessage += " " + response.message;
            }
          } catch (e) {
            // If not JSON, add status code
            errorMessage += " (" + xhr.status + ")";
          }
        } else {
          errorMessage += " (" + xhr.status + ")";
        }

        $("#provider_service").html(
          '<div class="alert alert-danger">' + errorMessage + "</div>",
        );
      }.bind(this),
    });
  },

  handleServiceModeChange: function () {
    getProvider();
  },

  handleConfirmShow: function (e) {
    // If modal was opened by a button/link (per-row), use its data-href.
    // If opened programmatically for bulk, leave href empty so the click submits the form.
    const href = e.relatedTarget ? $(e.relatedTarget).data("href") || "" : "";
    $("#confirmYes").attr("href", href);

    // Ensure the modal is properly positioned and visible
    setTimeout(function () {
      $("#confirmChange").css("display", "block");
    }, 100);
  },

  handleConfirmYes: function (e) {
    // Let tickets-page.js own the confirm flow on the admin tickets page
    if (window.location.pathname.indexOf('/admin/tickets') !== -1) {
      return;
    }
    const href = $("#confirmYes").attr("href");
    if (!href || href === "") {
      // bulk path
      if (e && e.preventDefault) e.preventDefault();

      // Make sure the form exists and has elements before submitting
      if ($("#changebulkForm").length && $(".selectOrder:checked").length > 0) {
        $("#changebulkForm").submit();
      } else {
        // Close the modal
        $("#confirmChange").modal("hide");
      }
      return false;
    }
    // otherwise let the link follow through
  },

  handleBulkOrder: function (e) {
    e.preventDefault();
    // BUG 30 FIX: Validate at least one order is checked
    if ($(".selectOrder:checked").length === 0) {
      if (typeof showToast === "function") {
        showToast("Please select at least one order.", "error");
      } else {
        alert("Please select at least one order.");
      }
      return;
    }
    const status = $(this).attr("data-type");
    $("#bulkStatus").val(status);
    // Trigger confirm modal for bulk actions
    $("#confirmYes").removeAttr("href");
    $("#confirmChange").modal("show");
  },

  handleCheckAll: function () {
    const isChecked = $(this).prop("checked");
    $(".selectOrder").prop("checked", isChecked);
    App.updateOrderCounter();
  },

  handleSelectOrder: function () {
    App.updateOrderCounter();
  },

  updateOrderCounter: function () {
    const count = $(".selectOrder:checked").length;
    $(".countOrders").html(count);
    $(".checkAll-th").toggleClass("show-action-menu", count > 0);
  },

  getSelectedRowsData: function () {
    const trs = $(".selectOrder:checked")
      .map(function () {
        return $(this).closest("tr");
      })
      .get();
    return trs.map(($tr) => ({
      order_id: $($tr).data("order-id") + "" || "",
      external_id: $($tr).data("external-id") + "" || "",
      link: $($tr).data("link") + "" || "",
      user: $($tr).data("user") + "" || "",
      charge: $($tr).data("charge") + "" || "",
      start: $($tr).data("start") + "" || "",
      qty: $($tr).data("qty") + "" || "",
      service_id: $($tr).data("service-id") + "" || "",
      service_name: $($tr).data("service-name") + "" || "",
      status: $($tr).data("status") + "" || "",
      remains: $($tr).data("remains") + "" || "",
      created: $($tr).data("created") + "" || "",
      mode: $($tr).data("mode") + "" || "",
      provider: $($tr).data("provider") + "" || "",
    }));
  },

  copyToClipboard: function (text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    // Fallback
    return new Promise((resolve, reject) => {
      const ta = document.createElement("textarea");
      ta.value = text;
      ta.style.position = "fixed";
      ta.style.opacity = "0";
      document.body.appendChild(ta);
      ta.select();
      try {
        document.execCommand("copy") ? resolve() : reject();
      } catch (e) {
        reject(e);
      }
      document.body.removeChild(ta);
    });
  },

  /* Bulk actions: Change status */
  handleBulkChangeStatus: function (e) {
    e.preventDefault();
    const status = $(e.currentTarget).data("status");
    if (!$(".selectOrder:checked").length) {
      return this.showToast(
        "No orders",
        "Select at least one order",
        "warning",
      );
    }
    $("#bulkStatus").val(status);
    $("#confirmYes").removeAttr("href");
    $("#confirmChange").modal("show");
  },

  /* NOTE: direct AJAX bulk handlers removed in favor of form + confirm modal flow */

  /* Bulk actions: Cancel & refund */
  handleBulkCancelRefund: function (e) {
    e.preventDefault();
    if (!$(".selectOrder:checked").length) {
      return this.showToast(
        "No orders",
        "Select at least one order",
        "warning",
      );
    }
    $("#bulkStatus").val("canceled");
    $("#confirmYes").removeAttr("href");
    $("#confirmChange").modal("show");
  },

  /* Bulk actions: Copy to clipboard */
  handleBulkCopy: function (e) {
    e.preventDefault();
    const type = $(e.currentTarget).data("copy");
    const rows = this.getSelectedRowsData();
    if (!rows.length) {
      return this.showToast(
        "No orders",
        "Select at least one order",
        "warning",
      );
    }

    let text = "";
    if (type === "order_id") {
      // Comma-separated (e.g., 564,563,562)
      text = rows
        .map((r) => r.order_id)
        .filter((id) => id && id !== 0 && id !== "0")
        .join(",");
    } else if (type === "external_id") {
      // Comma-separated, skip 0/empty
      text = rows
        .map((r) => r.external_id)
        .filter((id) => id && id !== 0 && id !== "0")
        .join(",");
    } else if (type === "link") {
      // Keep as new lines
      text = rows.map((r) => r.link || "").join("\n");
    } else if (type === "user") {
      text = rows.map((r) => r.user).filter(Boolean).join("\n");
    } else if (type === "service_id") {
      text = rows
        .map((r) => r.service_id)
        .filter(Boolean)
        .join(",");
    } else if (type === "service_name") {
      text = rows.map((r) => r.service_name).filter(Boolean).join("\n");
    } else if (type === "charge") {
      text = rows.map((r) => r.charge).filter(Boolean).join("\n");
    } else if (type === "status") {
      text = rows.map((r) => r.status).filter(Boolean).join("\n");
    } else {
      const colsBase = [
        "order_id",
        "user",
        "charge",
        "link",
        "start",
        "qty",
        "service_id",
        "service_name",
        "status",
        "remains",
        "created",
        "mode",
      ];
      const cols =
        type === "all_with_provider" ? [...colsBase, "provider"] : colsBase;
      const header = cols.join("\t");
      const lines = rows.map((r) => cols.map((k) => r[k] ?? "").join("\t"));
      text = [header, ...lines].join("\n");
    }

    this.copyToClipboard(text)
      .then(() =>
        this.showToast("Copied", "Data copied to clipboard", "success"),
      )
      .catch(() =>
        this.showToast(
          "Copy failed",
          "Your browser blocked clipboard write",
          "error",
        ),
      );
  },

  initDatepicker: function () {
    $(".datetime").datepicker({
      format: "dd/mm/yyyy",
      language: "tr",
      startDate: new Date(window.serverTime),
      autoclose: true,
    });
  },

  initServiceDropdownHandlers: function () {
    const $wrap = $("#serviceListContent");

    // Clear → uncheck everything
    $wrap.off("click", "#svc-clear").on("click", "#svc-clear", function (e) {
      e.stopPropagation();
      $wrap.find(".svc-check").prop("checked", false);
    });

    // Apply → rebuild URL while keeping other params (simpler, clearer)
    $wrap.off("click", "#svc-apply").on("click", "#svc-apply", function (e) {
      e.stopPropagation();

      const ids = $wrap
        .find(".svc-check:checked")
        .map(function () {
          return $(this).val();
        })
        .get();
      const url = new URL(window.location.href);
      const params = new URLSearchParams(url.search);

      // Strip any previous service_id params
      [...params.keys()].forEach((k) => {
        if (k === "service_id" || k === "service_id[]") params.delete(k);
      });

      // Append selected (if any). If none selected => no service_id[] => show all
      ids.forEach((id) => params.append("service_id[]", id));

      url.search = params.toString();
      window.location.assign(url.toString());
    });
  },

  showToast: function (heading, text, icon) {
    if ($.toast) {
      $.toast({
        heading: heading,
        text: text,
        icon: icon,
        loader: true,
        loaderBg: "#9EC600",
      });
    } else {
      console.warn("$.toast is not available");
    }
  },

  // ====== PERSIST COLLAPSE STATE ======
  getCollapsedSet: function () {
    try {
      const raw = localStorage.getItem(this.collapsedLsKey);
      if (!raw) return new Set();
      const arr = JSON.parse(raw);
      if (!Array.isArray(arr)) return new Set();
      return new Set(arr.map(String));
    } catch (e) {
      return new Set();
    }
  },
  saveCollapsedSet: function (set) {
    try {
      localStorage.setItem(
        this.collapsedLsKey,
        JSON.stringify(Array.from(set)),
      );
    } catch (e) {}
  },
  persistAddCollapsed: function (key) {
    const s = this.getCollapsedSet();
    s.add(String(key));
    this.saveCollapsedSet(s);
  },
  persistRemoveCollapsed: function (key) {
    const s = this.getCollapsedSet();
    s.delete(String(key));
    this.saveCollapsedSet(s);
  },
  persistCollapseAll: function () {
    const s = new Set();
    $('[id^="collapedAdd-"]').each(function () {
      const k = String($(this).data("category"));
      if (k) s.add(k);
    });
    this.saveCollapsedSet(s);
  },
  persistClearAll: function () {
    this.saveCollapsedSet(new Set());
  },
  applyCollapsedFromStorage: function () {
    const s = this.getCollapsedSet();
    if (!s.size) {
      this.updateGlobalCollapseIcon();
      return;
    }
    $('[id^="collapedAdd-"]').each(function () {
      const $btn = $(this);
      const key = String($btn.data("category"));
      if (s.has(key)) {
        $btn.addClass("collapsed");
        $(".Service" + key).hide();
      } else {
        $btn.removeClass("collapsed");
        $(".Service" + key).show();
      }
    });
    this.updateGlobalCollapseIcon();
  },
  updateGlobalCollapseIcon: function () {
    const total = $('[id^="collapedAdd-"]').length || 0;
    const s = this.getCollapsedSet();
    const $icon = $("#allServices");
    if (!$icon.length) return;
    if (total > 0 && s.size === total) {
      $icon.removeClass("fa-compress").addClass("fa-expand");
    } else {
      $icon.removeClass("fa-expand").addClass("fa-compress");
    }
  },

  // Initialize Meta keywords tag input inside modals
  initSeoKeywords: function () {
    try {
      var wrap = document.getElementById("seo-keywords");
      var input = document.getElementById("seo-keywords-input");
      var hidden = document.getElementById("seo-keywords-hidden");
      var tagsEl = wrap ? wrap.querySelector(".tags") : null;
      if (!wrap || !input || !hidden || !tagsEl) return;
      // Avoid double-binding by cloning input
      var clone = input.cloneNode(true);
      input.parentNode.replaceChild(clone, input);
      input = clone;
      function current() {
        var v = (hidden.value || "").trim();
        if (!v) return [];
        return v
          .split(",")
          .map(function (s) {
            return s.trim();
          })
          .filter(Boolean);
      }
      function render() {
        var arr = current();
        tagsEl.innerHTML = "";
        arr.forEach(function (t) {
          var span = document.createElement("span");
          span.className = "tag";
          span.appendChild(document.createTextNode(t));
          var btn = document.createElement("button");
          btn.type = "button";
          btn.className = "x";
          btn.setAttribute("aria-label", "Remove");
          btn.textContent = "\u00D7";
          btn.addEventListener("click", function () {
            var next = current().filter(function (x) {
              return x.toLowerCase() !== t.toLowerCase();
            });
            hidden.value = next.join(", ");
            render();
          });
          span.appendChild(btn);
          tagsEl.appendChild(span);
        });
      }
      function add(val) {
        if (!val) return;
        var parts = val.split(",");
        var arr = current();
        var lows = arr.map(function (s) {
          return s.toLowerCase();
        });
        parts.forEach(function (p) {
          var t = p.trim();
          if (!t) return;
          if (lows.indexOf(t.toLowerCase()) === -1) {
            arr.push(t);
            lows.push(t.toLowerCase());
          }
        });
        hidden.value = arr.join(", ");
        render();
      }
      input.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
          e.preventDefault();
          add(input.value);
          input.value = "";
        } else if (e.key === ",") {
          e.preventDefault();
          add(input.value);
          input.value = "";
        } else if (e.key === "Backspace" && input.value === "") {
          var arr = current();
          arr.pop();
          hidden.value = arr.join(", ");
          render();
        }
      });
      wrap.addEventListener("click", function () {
        input.focus();
      });
      render();
    } catch (e) {}
  },
};

// Helper functions outside the main App object
function getProvider() {
  const mode = $("#serviceMode").val();
  $("#autoMode").toggle(mode != 1);
}

function getSalePrice() {
  const type = $("#saleprice_cal").val();
  const isNormal = type === "normal";
  $("#saleprice").toggle(!isNormal);
  $("#servicePrice").toggle(isNormal);
}

function getSubscription() {
  const type = $("#subscription_package").val();
  const isUnlimited = type === "11" || type === "12";
  $("#unlimited").toggle(isUnlimited);
  $("#limited").toggle(!isUnlimited);
}

function startPollingForRow(providerId) {
  var row = $("#provider-row-" + providerId);
  if (!row.length) return;

  var pollingCount = 0;
  var maxPolls = 15;
  var pollingInterval = setInterval(function () {
    pollingCount++;
    if (pollingCount > maxPolls) {
      clearInterval(pollingInterval);
      row
        .find(".status-cell")
        .html('<small class="text-danger">Sync timed out.</small>');
      row.find(".dropdown-toggle").prop("disabled", false);
      return;
    }
    $.ajax({
      url: App.siteUrl + "admin/ajax_data",
      type: "POST",
      data: { action: "get_provider_status", id: providerId },
      dataType: "json",
      success: function (response) {
        if (
          response &&
          (response.status === "complete" || response.status === "error")
        ) {
          clearInterval(pollingInterval);
          if (response.status === "complete") {
            row.find(".balance-cell").text(response.balance);
            var statusHtml = "";
            if (response.last_balance_check_formatted) {
              statusHtml = response.last_balance_check_formatted;
            } else {
              statusHtml = "<span>Never</span>";
              if (response.balance_error) {
                statusHtml +=
                  '<br><small class="text-danger">Reason: ' +
                  response.balance_error +
                  "</small>";
              }
            }
            row.find(".status-cell").html(statusHtml);
          } else {
            row.find(".balance-cell").text("N/A");
            row
              .find(".status-cell")
              .html(
                '<small class="text-danger">' +
                  (response.message || "Error checking status.") +
                  "</small>",
              );
          }
          row.find(".dropdown-toggle").prop("disabled", false);
        }
      },
      error: function () {
        clearInterval(pollingInterval);
        row
          .find(".status-cell")
          .html('<small class="text-danger">Error checking status.</small>');
        row.find(".dropdown-toggle").prop("disabled", false);
      },
    });
  }, 2000);
}

// Initialize the application when document is ready
$(document).ready(function () {
  App.init();

  // Alias the old function name for backward compatibility
  window.UserPassword = setUserPassword;

  // Specific logic for the providers page
  if ($(".providers-table").length) {
    // Fix for dropdown menu being blocked by table container
    $(".table-responsive").on("show.bs.dropdown", function () {
      $(".table-responsive").css("overflow", "inherit");
    });

    $(".table-responsive").on("hide.bs.dropdown", function () {
      $(".table-responsive").css("overflow", "auto");
    });
  }

  // Handle module toggle loading states
  $(document).on("click", ".module-toggle", function (e) {
    var $btn = $(this);
    if ($btn.find(".fa-spinner").length) {
      e.preventDefault();
      return false;
    }
  });

  // Handle module disable confirmation
  $(document).on("click", ".module-disable", function (e) {
    e.preventDefault();
    var $btn = $(this);
    var moduleName = $btn.data("module-name") || "this module";
    var targetUrl = $btn.attr("href");

    if (confirm('Are you sure you want to disable "' + moduleName + '"?')) {
      window.location.href = targetUrl;
    }
    return false;
  });

  // S-ADM-06: deactivate/delete links in AJAX modals must POST the CSRF token in the
  // request body. Links carrying data-post-url are submitted as POST forms; legacy
  // plain links (e.g. appearance/news delete) keep their GET navigation behaviour.
  $(document).on("click", ".deactivate-integration-btn", function (e) {
    e.preventDefault();
    var $btn = $(this);
    var message =
      $btn.attr("data-confirm-text") ||
      "Are you sure you want to deactivate this integration?";
    if (!window.confirm(message)) {
      return false;
    }
    var url = $btn.attr("data-post-url");
    if (!url) {
      var href = $btn.attr("href");
      if (href && href !== "#") {
        window.location.href = href;
      }
      return false;
    }
    var token = $('meta[name="csrf-token"]').attr("content") || "";
    var $form = $("<form>", {
      method: "post",
      action: url,
      style: "display:none",
    });
    $form.append($("<input>", { type: "hidden", name: "csrf_token", value: token }));
    $form.appendTo("body");
    $form[0].submit();
    return false;
  });

  // Handle integration activate with loading state
  $(document).on("click", ".activate-integration", function (e) {
    var $btn = $(this);
    if ($btn.find(".fa-spinner").length) {
      e.preventDefault();
      return false;
    }
    $btn.html('<i class="fa fa-spinner fa-spin"></i> Activating...');
  });
});
