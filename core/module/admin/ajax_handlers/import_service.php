<?php
$providers = $conn->prepare("SELECT * FROM service_api ORDER BY api_name");
$providers->execute();
$providers = $providers->fetchAll(PDO::FETCH_ASSOC);

$return = <<<HTML
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/css/selectize.bootstrap3.min.css" integrity="sha256-ze/OEYGcFbPRmvCnrSeKbRTtjG4vGLHXgOqsyLFTRjg=" crossorigin="anonymous" />
<<style>
:root {
  --primary-color: #3b82f6;
  --secondary-color: #1d4ed8;
  --success-color: #10b981;
  --danger-color: #ef4444;
  --warning-color: #f59e0b;
  --background-light: #f8fafc;
  --text-primary: #1e293b;
  --text-secondary: #64748b;
  --border-color: #e2e8f0;
  --radius-lg: 12px;
  --radius-md: 8px;
  --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.05);
  --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
}

/* Loader Icon */
.loader-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 15px;
  color: var(--text-secondary);
  padding: 40px;
  margin: 20px 0;
  font-weight: 500;
  gap: 12px;
}
.loader-icon i {
  font-size: 20px;
  color: var(--primary-color);
}
/* Fixed modal footer using sticky positioning */
.modal-footer {
  position: sticky;
  bottom: 0;
  left: 0;
  right: 0;
  background: #fff;
  border-top: 1px solid var(--border-color);
  padding: 16px 24px;
  z-index: 10;
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}
.modal-footer .btn {
  margin: 0 !important;
  padding: 9px 18px;
  font-size: 13px;
  font-weight: 600;
  border-radius: var(--radius-md);
  transition: all 0.2s ease;
}
.modal-footer .btn-default {
  background: #fff;
  border: 1px solid var(--border-color);
  color: var(--text-primary);
}
.modal-footer .btn-default:hover {
  background: var(--background-light);
  border-color: var(--text-secondary);
}
.modal-footer .btn-secondary {
  background: #fff;
  border: 1px solid var(--border-color);
  color: var(--text-primary);
}
.modal-footer .btn-secondary:hover {
  background: var(--background-light);
}
.modal-footer .btn-primary {
  background: var(--primary-color);
  border: none;
  color: #fff;
}
.modal-footer .btn-primary:hover {
  background: var(--secondary-color);
}
.modal-footer .btn-primary[disabled] {
  background: #cbd5e1;
  color: #94a3b8;
  cursor: not-allowed;
  opacity: 0.7;
}
.modal-footer .btn-success {
  background: var(--success-color);
  border: none;
  color: #fff;
}
.modal-footer .btn-success:hover {
  background: #059669;
}

/* Ensure the modal body has enough bottom padding so content isn't hidden behind the sticky footer */
.modal-body {
  padding: 24px !important;
}

.selectize-dropdown-content{
  z-index:9999;
}

/* Modern Stepper Indicator */
.stepper-container {
  display: flex;
  margin-bottom: 2rem;
  padding: 12px 20px;
  background: var(--background-light);
  border-radius: var(--radius-lg);
  border: 1px solid var(--border-color);
  justify-content: space-between;
  align-items: center;
}
.stepper-step {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  opacity: 0.55;
  transition: all 0.3s ease;
}
.stepper-step.active {
  opacity: 1;
}
.stepper-step.completed {
  opacity: 0.85;
}
.stepper-badge {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  background: #fff;
  border: 2px solid var(--border-color);
  color: var(--text-secondary);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 700;
  transition: all 0.3s ease;
}
.stepper-step.active .stepper-badge {
  background: var(--primary-color);
  border-color: var(--primary-color);
  color: #fff;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}
.stepper-step.completed .stepper-badge {
  background: var(--success-color);
  border-color: var(--success-color);
  color: #fff;
}
.stepper-title {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--text-primary);
}
.stepper-step.active .stepper-title {
  color: var(--primary-color);
}
.stepper-chevron {
  color: var(--text-secondary);
  opacity: 0.4;
  font-size: 11px;
}

/* Step 1 Card Selection */
.import-card {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  padding: 24px;
  background: #fff;
  border: 1px solid var(--border-color);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  margin-top: 10px;
}
.import-card-icon {
  width: 44px;
  height: 44px;
  border-radius: 10px;
  background: rgba(59, 130, 246, 0.08);
  color: var(--primary-color);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
}
.import-card-body {
  flex: 1;
}
.import-card-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-primary);
  margin: 0 0 4px 0;
}
.import-card-description {
  font-size: 13px;
  color: var(--text-secondary);
  margin: 0 0 16px 0;
  line-height: 1.4;
}

/* Form styling */
.form-group label {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 6px;
  display: block;
}
.form-control {
  border-radius: var(--radius-md) !important;
  border: 1px solid var(--border-color) !important;
  box-shadow: none !important;
  height: auto !important;
  padding: 10px 14px !important;
  font-size: 14px !important;
  transition: all 0.2s ease !important;
}
.form-control:focus {
  border-color: var(--primary-color) !important;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1) !important;
}
.selectize-input {
  border-radius: var(--radius-md) !important;
  border: 1px solid var(--border-color) !important;
  padding: 10px 14px !important;
  box-shadow: none !important;
  transition: all 0.2s ease !important;
}
.selectize-input.focus {
  border-color: var(--primary-color) !important;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1) !important;
}

.dropdown-menu {
  border: 1px solid var(--border-color);
  box-shadow: var(--shadow-md);
  border-radius: var(--radius-md);
}
</style>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />

<form class="form" id="importWithCategoriesForm_unique" action="
HTML;
$return .= site_url("admin/services/get_service_add/");
$return .= <<<HTML
" method="post" data-xhr="true">
    <input type="hidden" name="csrf_token" value="
HTML;
$return .= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, 'UTF-8');
$return .= <<<HTML
">
<div class="modal-body">
<!-- Step indicators -->
<div class="stepper-container">
  <div class="stepper-step active">
    <span class="stepper-badge">1</span>
    <span class="stepper-title">Select Provider</span>
  </div>
  <i class="fa fa-chevron-right stepper-chevron"></i>
  <div class="stepper-step">
    <span class="stepper-badge">2</span>
    <span class="stepper-title">Choose Services</span>
  </div>
  <i class="fa fa-chevron-right stepper-chevron"></i>
  <div class="stepper-step">
    <span class="stepper-badge">3</span>
    <span class="stepper-title">Configure Pricing</span>
  </div>
</div>
<div id="firstStep">
  <div class="import-card">
    <div class="import-card-icon">
      <i class="fa fa-plug"></i>
    </div>
    <div class="import-card-body">
      <h5 class="import-card-title">Choose Service Provider</h5>
      <p class="import-card-description">Select the external API provider to fetch services from.</p>
      <div class="form-group mb-0">
        <select class="form-control" name="provider" id="import_provider">
          <option value="">Choose provider</option>
HTML;
foreach ($providers as $provider) {
    $return .= '<option value="' . $provider["id"] . '">' . htmlspecialchars($provider["api_name"]) . '</option>';
}
$return .= <<<HTML
        </select>
      </div>
    </div>
  </div>
</div>
<div id="secondStep" style="display:none;"></div>
<div id="thirdStep" style="display:none;"></div>
</div>
<div class="modal-footer">
<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
<button type="button" class="btn btn-secondary" id="import_prevStep" style="display:none;">Previous</button>
<button type="button" class="btn btn-primary" id="import_nextStep" data-step="first" disabled>Next step</button>
<button type="button" class="btn btn-success" id="import_submitStep" style="display:none;">Add services</button>
</div>
</form>

<!-- The wizard owns its state so selection and mapping choices survive paging/search. -->
<script>
(function() {
    var \$ = window.jQuery;
    if (!\$) return;

    var \$form = \$("#importWithCategoriesForm_unique");
    var state = { step: "first", provider: "", servicesLoaded: false, selections: {}, mappings: {}, request: null };

    function csrfToken() { return \$form.find('input[name="csrf_token"]').val() || ""; }
    function notify(message) {
        if (\$.toast) { \$.toast({ heading: "Import services", text: message, icon: "error", loader: true, loaderBg: "#9EC600" }); }
        else { \$("#secondStep, #thirdStep").filter(":visible").prepend('<div class="alert alert-danger">' + \$("<div>").text(message).html() + '</div>'); }
    }

    function selectedServices() {
        return Object.keys(state.selections).map(function(id) {
            return { id: id, category: state.selections[id].category };
        });
    }

    function updateNextButton() {
        if (state.step === "first") {
            \$("#import_nextStep").prop("disabled", !state.provider);
        } else if (state.step === "second") {
            \$("#import_nextStep").prop("disabled", !state.servicesLoaded || selectedServices().length === 0);
        }
    }

    // Load script helper
    function loadScript(url, callback) {
        var script = document.createElement('script');
        script.type = 'text/javascript';
        script.src = url;
        script.onload = function() { if (callback) callback(true); };
        script.onerror = function() { if (callback) callback(false); };
        document.head.appendChild(script);
    }

    function navigateToStep(step) {
        console.log("[Wizard] navigateToStep called for step:", step);
        state.step = step;
        var \$steps = \$(".stepper-step");
        \$steps.removeClass("active completed");
        if (step === "first") {
            \$steps.eq(0).addClass("active");
            \$("#firstStep").show();
            \$("#secondStep, #thirdStep").hide();
            \$("#import_prevStep").hide(); \$("#import_nextStep").show().attr("data-step", "first"); \$("#import_submitStep").hide();
            updateNextButton();
        } else if (step === "second") {
            \$steps.eq(0).addClass("completed");
            \$steps.eq(1).addClass("active");
            \$("#firstStep").hide(); \$("#secondStep").show(); \$("#thirdStep").hide();
            \$("#import_prevStep").show(); \$("#import_nextStep").show().attr("data-step", "second"); \$("#import_submitStep").hide();
            updateNextButton();
        } else if (step === "third") {
            \$steps.eq(0).addClass("completed");
            \$steps.eq(1).addClass("completed");
            \$steps.eq(2).addClass("active");
            \$("#firstStep, #secondStep").hide(); \$("#thirdStep").show();
            \$("#import_prevStep").show(); \$("#import_nextStep").hide(); \$("#import_submitStep").show();
        }
        console.log("[Wizard] Navigation complete. Current state:", JSON.stringify(state));
    }

    function loadStep2(page, search, forceRefresh) {
        if (!state.provider) {
            console.warn("[Wizard] Cannot load Step 2: No provider selected.");
            return;
        }
        if (state.request) {
            console.log("[Wizard] Aborting previous active request.");
            state.request.abort();
        }
        state.servicesLoaded = false;
        updateNextButton();
        console.log("[Wizard] Loading Step 2 list. Page:", page, "Search:", search);
        \$("#secondStep").html('<div class="loader-icon"><i class="fa fa-spinner fa-spin"></i> Loading services...</div>');
        state.request = \$.ajax({
            url: "admin/ajax_data", type: "POST", dataType: "html",
            data: { provider: state.provider, category: "", action: "import_services_list", page: page || 1, search: search || "", fresh: forceRefresh ? 1 : 0, csrf_token: csrfToken() }
        }).done(function(data) {
            console.log("[Wizard] Step 2 ajax success. Injected response.");
            \$("#secondStep").html(data);
            var svcCount = \$("#secondStep .selectService").length;
            console.log("[Wizard] Found selectService checkboxes in Step 2 DOM:", svcCount);
            state.servicesLoaded = svcCount > 0;
            initializeStep2();
        }).fail(function(xhr, status, error) {
            if (status !== "abort") {
                console.error("[Wizard] Step 2 ajax failed. Status:", status, "Error:", error);
                \$("#secondStep").html('<div class="alert alert-danger">Failed to load services. Please try again.</div>');
            }
        }).always(function() {
            state.request = null;
            updateNextButton();
        });
    }

    function initializeStep2() {
        var \$step = \$("#secondStep");
        \$step.find(".selectService").each(function() {
            var id = String(\$(this).val());
            \$(this).prop("checked", !!state.selections[id]);
        });
        \$step.find(".category-dropdown").each(function() {
            var original = String(\$(this).data("original"));
            if (Object.prototype.hasOwnProperty.call(state.mappings, original)) \$(this).val(state.mappings[original]);
        });
        refreshStep2Summary();
    }

    function refreshStep2Summary() {
        var \$step = \$("#secondStep");
        \$step.find("#selectedCount").text(selectedServices().length);
        \$step.find(".category-group").each(function() {
            var \$group = \$(this), \$available = \$group.find(".selectService:not(:disabled)"), \$checked = \$available.filter(":checked"), \$category = \$group.find(".selectCategory");
            if (\$available.length) \$category.prop("checked", \$checked.length === \$available.length).prop("indeterminate", \$checked.length > 0 && \$checked.length < \$available.length);
        });
        var \$categories = \$step.find(".selectCategory:not(:disabled)");
        var checked = \$categories.filter(":checked").length;
        \$step.find("#selectAllCategories").prop("disabled", !\$categories.length).prop("checked", !!\$categories.length && checked === \$categories.length).prop("indeterminate", checked > 0 && checked < \$categories.length);
        updateNextButton();
    }

    function bindListeners() {
        console.log("[Wizard] Binding event listeners.");

        \$(document).off("change.importWizard", "#import_provider").on("change.importWizard", "#import_provider", function() {
            var nextProvider = \$(this).val() || "";
            console.log("[Wizard] Provider select changed. Previous:", state.provider, "Next:", nextProvider);
            if (nextProvider === state.provider) {
                updateNextButton();
                return;
            }
            if (nextProvider !== state.provider) {
                console.log("[Wizard] Resetting selections and mappings due to provider change.");
                state.selections = {};
                state.mappings = {};
            }
            state.provider = nextProvider;
            state.servicesLoaded = false;
            updateNextButton();
            if (state.provider) loadStep2(1, "");
        });

        \$(document).off("change.importWizard", "#secondStep .selectService").on("change.importWizard", "#secondStep .selectService", function() {
            var id = String(\$(this).val());
            console.log("[Wizard] Service checkbox changed. ID:", id, "Checked:", this.checked);
            if (this.checked) {
                state.selections[id] = { category: String(\$(this).data("category") || "") };
            } else {
                delete state.selections[id];
            }
            console.log("[Wizard] Total selected services count:", Object.keys(state.selections).length);
            refreshStep2Summary();
        });

        \$(document).off("change.importWizard", "#secondStep .selectCategory, #secondStep #selectAllCategories").on("change.importWizard", "#secondStep .selectCategory, #secondStep #selectAllCategories", function() {
            var \$source = \$(this);
            var isAll = \$source.is("#selectAllCategories");
            console.log("[Wizard] Category checkbox changed. Selector:", isAll ? "All Categories" : "Single Category", "Checked:", this.checked);
            var \$services = isAll ? \$("#secondStep .selectService:not(:disabled)") : \$source.closest(".category-group").find(".selectService:not(:disabled)");
            console.log("[Wizard] Toggling", \$services.length, "service checkboxes to", this.checked);
            \$services.prop("checked", this.checked).trigger("change");
        });

        \$(document).off("click.importWizard", "#secondStep .category-header").on("click.importWizard", "#secondStep .category-header", function(e) {
            if (\$(e.target).closest("input, button, select, label, .category-assignment").length) return;
            var catName = \$(this).data("catname");
            console.log("[Wizard] Accordion header clicked for category:", catName);
            var \$services = \$(this).next(".category-services");
            \$services.stop(true, true).slideToggle();
        });

        \$(document).off("click.importWizard", "#secondStep .category-change-btn").on("click.importWizard", "#secondStep .category-change-btn", function(e) {
            e.preventDefault(); e.stopPropagation();
            var id = \$(this).data("categoryid");
            var catName = \$(this).data("category");
            console.log("[Wizard] Change category assignment clicked for:", catName, "ID:", id);
            \$("#selected-" + id).hide(); \$(this).hide(); \$("#dropdown-" + id + ", #save-" + id).show();
        });

        \$(document).off("click.importWizard", "#secondStep .category-save-btn").on("click.importWizard", "#secondStep .category-save-btn", function(e) {
            e.preventDefault(); e.stopPropagation();
            var id = String(\$(this).attr("id")).replace("save-", ""), \$dropdown = \$("#dropdown-" + id), original = String(\$dropdown.data("original")), value = String(\$dropdown.val() || ""), label = \$dropdown.find("option:selected").text().replace(/ \(Default\)$/, "");
            console.log("[Wizard] Save category mapping clicked. Original:", original, "Mapped to:", value, "Label:", label);
            if (value) state.mappings[original] = value; else delete state.mappings[original];
            \$("#mapping-" + id).val(value); \$("#selected-" + id).text(label).show(); \$dropdown.hide(); \$(this).hide(); \$(".category-change-btn[data-categoryid='" + id + "']").show();
            console.log("[Wizard] Current category mappings:", JSON.stringify(state.mappings));
        });

        \$(document).off("click.importWizard", "#secondStep .page-btn").on("click.importWizard", "#secondStep .page-btn", function() {
            if (!this.disabled) {
                var targetPage = Number(\$(this).data("page")) || 1;
                var searchVal = \$("#searchServices").val() || "";
                console.log("[Wizard] Pagination button clicked. Target page:", targetPage, "Search:", searchVal);
                loadStep2(targetPage, searchVal);
            }
        });

        \$(document).off("click.importWizard", "#secondStep #refreshProviderServices").on("click.importWizard", "#secondStep #refreshProviderServices", function() {
            state.selections = {};
            state.mappings = {};
            loadStep2(1, \$("#searchServices").val() || "", true);
        });

        var searchTimer;
        \$(document).off("input.importWizard", "#secondStep #searchServices").on("input.importWizard", "#secondStep #searchServices", function() {
            var value = \$(this).val();
            console.log("[Wizard] Search input changed:", value);
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function() {
                console.log("[Wizard] Executing debounced search for:", value);
                loadStep2(1, value);
            }, 350);
        });

        \$(document).off("click.importWizard", "#import_prevStep").on("click.importWizard", "#import_prevStep", function() {
            console.log("[Wizard] Prev step button clicked. Current step:", state.step);
            if (state.step === "second") navigateToStep("first");
            else if (state.step === "third") {
                navigateToStep("second");
                loadStep2(1, "");
            }
        });

        \$(document).off("click.importWizard", "#import_nextStep").on("click.importWizard", "#import_nextStep", function() {
            var step = \$(this).attr("data-step");
            console.log("[Wizard] Next step button clicked. Step attribute:", step, "Current state:", JSON.stringify(state));
            if (step === "first") {
                if (!state.provider) {
                    console.warn("[Wizard] Cannot navigate: No provider selected.");
                    return;
                }
                navigateToStep("second");
                if (!state.servicesLoaded && !state.request) loadStep2(1, "");
            } else if (step === "second") {
                var services = selectedServices();
                console.log("[Wizard] Selected services list for Step 3:", JSON.stringify(services));
                if (!state.servicesLoaded || !services.length) {
                    console.warn("[Wizard] Cannot navigate: No services selected or not loaded.");
                    return;
                }

                navigateToStep("third");
                \$("#thirdStep").html('<div class="loader-icon"><i class="fa fa-spinner fa-spin"></i> Loading details...</div>');
                console.log("[Wizard] Triggering AJAX to load Step 3 pricing config view.");
                \$.ajax({
                    url: "admin/ajax_data",
                    type: "POST",
                    dataType: "html",
                    data: {
                        provider: state.provider,
                        action: "import_services_last",
                        services: JSON.stringify(services),
                        category_mapping: state.mappings,
                        csrf_token: csrfToken()
                    }
                }).done(function(data) {
                    console.log("[Wizard] Step 3 pricing config view loaded successfully.");
                    \$("#thirdStep").html(data);
                }).fail(function(xhr, status, error) {
                    console.error("[Wizard] Failed to load Step 3 pricing config view. Status:", status, "Error:", error);
                    \$("#thirdStep").html('<div class="alert alert-danger">Failed to load service details. Please go back and try again.</div>');
                });
            }
        });

        \$(document).off("click.importWizard", "#import_submitStep").on("click.importWizard", "#import_submitStep", function(e) {
            e.preventDefault();
            console.log("[Wizard] Submit button clicked. Checking submission prerequisites...");
            if (\$form.data('submitting')) {
                console.warn("[Wizard] Form is already in 'submitting' state. Action ignored.");
                return;
            }
            var serviceCountInDOM = \$("#thirdStep .service-item[id^='providerService-']").length;
            console.log("[Wizard] Found service items in Step 3 DOM:", serviceCountInDOM);
            if (!serviceCountInDOM) {
                console.warn("[Wizard] Cannot submit: No services in Step 3 DOM.");
                notify("There are no services left to import.");
                return;
            }

            console.log("[Wizard] Triggering submit event on the form.");
            \$form.trigger('submit');
        });
    }

    function initSelectize() {
        var providerSelect = \$('#import_provider');
        if (providerSelect.length && providerSelect[0].selectize) providerSelect[0].selectize.destroy();

        if (typeof \$.fn.selectize !== 'undefined') {
            providerSelect.selectize({
                placeholder: 'Choose provider',
                allowEmptyOption: true,
                onChange: function() { providerSelect.trigger("change"); }
            });
        }
    }

    // Initialize logic
    bindListeners();
    if (typeof \$.fn.selectize === 'undefined') {
        loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', initSelectize);
    } else {
        initSelectize();
    }

    // Re-run activation check
    window.importWithCategoriesWizard = { loadStep2: loadStep2 };
    setTimeout(updateNextButton, 0);

})();
</script>
HTML;

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

echo json_encode([
    'content' => $return,
    'title' => 'Import Services With Categories'
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
exit();
