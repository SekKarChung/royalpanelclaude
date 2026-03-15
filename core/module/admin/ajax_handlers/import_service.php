<?php
$providers = $conn->prepare("SELECT * FROM service_api ORDER BY api_name");
$providers->execute();
$providers = $providers->fetchAll(PDO::FETCH_ASSOC);

$return = <<<HTML
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/css/selectize.bootstrap3.min.css" integrity="sha256-ze/OEYGcFbPRmvCnrSeKbRTtjG4vGLHXgOqsyLFTRjg=" crossorigin="anonymous" />
<style>
/* Loader Icon */
.loader-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  color: #555;
  padding: 20px;
  margin: 20px 0;
}
.loader-icon i {
  margin-right: 10px;
  font-size: 24px;
  color: #9EC600;
}
/* Fixed modal footer using sticky positioning */
.modal-footer {
  position: sticky;
  bottom: 0;
  left: 0;
  right: 0;
  background: #fff;
  border-top: 1px solid #e5e5e5;
  padding: 10px 20px;
  z-index: 1;
}
/* Ensure the modal body has enough bottom padding so content isn't hidden behind the sticky footer */
.modal-body { 
padding-bottom: 30px; 


}


.selectize-dropdown-content{
  z-index:9999;
}

/* Step indicators */
.steps-indicator { display: flex; margin-bottom: 20px; }
.step {
  flex: 1;
  text-align: center;
  padding: 10px;
  background: #f8f9fa;
  border: 1px solid #e9ecef;
  position: relative;
}
.step.active {
  background: #e9f5ff;
  border-color: #007bff;
  font-weight: bold;
}
.step.completed { background: #d4edda; border-color: #28a745; }
.step:not(:last-child):after {
  content: '';
  position: absolute;
  right: -10px;
  top: 50%;
  transform: translateY(-50%);
  width: 20px;
  height: 2px;
  background: #dee2e6;
  z-index: 1;
}


.dropdown-menu {
border:1px solid black;
}

</style>
<form class="form" action="
HTML;
$return .= site_url("admin/services/get_service_add/");
$return .= <<<HTML
" method="post" data-xhr="true">
<div class="modal-body">
<!-- Step indicators -->
<div class="steps-indicator">
  <div class="step active"><span>1. Select Provider</span></div>
  <div class="step"><span>2. Choose Services</span></div>
  <div class="step"><span>3. Configure Pricing</span></div>
</div>
<div id="firstStep">
  <div class="service-mode__block">
    <div class="form-group">
      <label>Service Provider</label>
      <select class="form-control" name="provider" id="provider">
        
HTML;
foreach ($providers as $provider) {
    $return .= '<option value="' . $provider["id"] . '">' . htmlspecialchars($provider["api_name"]) . '</option>';
}
$return .= <<<HTML
      </select>
    </div>
  </div>
</div>
<div id="secondStep"></div>
<div id="thirdStep"></div>
</div>
<div class="modal-footer">
<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
<button type="button" class="btn btn-secondary" id="prevStep" style="display:none;">Previous</button>
<button type="button" class="btn btn-primary" id="nextStep" data-step="first" disabled>Next step</button>
<button type="submit" class="btn btn-success" id="submitStep" style="display:none;">Add services</button>
</div>
</form>

<!-- Inline scripts to avoid external dependency -->
<script>
(function() {
// Load script dynamically
function loadScript(url, callback) {
    var script = document.createElement('script');
    script.type = 'text/javascript';
    script.src = url;
    
    script.onload = function() {
        if (callback) callback(true);
    };
    
    script.onerror = function() {
        if (callback) callback(false);
    };
    
    document.head.appendChild(script);
}

// Initialize selectize
function initializeSelectize() {
    if (typeof jQuery === 'undefined') {
        loadScript('https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js', function(success) {
            if (success) {
                loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
                    if (success) initializeSelectize();
                });
            }
        });
        return;
    }
    
    if (typeof jQuery.fn.selectize === 'undefined') {
        loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
            if (success) initializeSelectize();
        });
        return;
    }
    
    var $ = jQuery;
    var providerSelect = $('#provider');
    
    if (providerSelect.length === 0) {
        return;
    }
    
    // Check if it's already selectized
    if (providerSelect[0].selectize) {
        providerSelect[0].selectize.destroy();
    }
    
    try {
        var selectize = providerSelect.selectize({
            placeholder: 'Choose provider',
            allowEmptyOption: true,
            create: false,
            sortField: 'text',
            selectOnTab: true,
            onInitialize: function() {
                this.setValue('', false);
            },
            onChange: function(value) {
                $("#nextStep").prop('disabled', !value);
            }
        });
    } catch (e) {
        console.error('Error initializing Selectize:', e);
    }
}

// Global variables to track state
var currentStep = "first";
var servicesLoaded = false;

// Initialize the form functionalities
function initializeForm() {
    if (typeof jQuery === 'undefined') {
        return;
    }
    
    var $ = jQuery;
    
    $("#submitStep, #prevStep").hide();
    
    function navigateToStep(step) {
        if (step === "first") {
            $(".steps-indicator .step").removeClass("active completed");
            $(".steps-indicator .step:nth-child(1)").addClass("active");
            $("#firstStep").show(); $("#secondStep, #thirdStep").hide();
            $("#prevStep").hide(); $("#nextStep").show().attr("data-step", "first"); $("#submitStep").hide();
            servicesLoaded = false;
        } else if (step === "second") {
            $(".steps-indicator .step").removeClass("active completed");
            $(".steps-indicator .step:nth-child(1)").addClass("completed");
            $(".steps-indicator .step:nth-child(2)").addClass("active");
            $("#firstStep").hide(); $("#secondStep").show(); $("#thirdStep").hide();
            $("#prevStep").show(); $("#nextStep").show().attr("data-step", "second"); $("#submitStep").hide();
            // Initially disable next button until services are loaded and selected
            $("#nextStep").prop("disabled", true);
            // If we navigated back into step 2, re-evaluate the next button in case selections persisted
            setTimeout(function(){ if (typeof updateNextStepButton === 'function') updateNextStepButton(); }, 0);
        } else if (step === "third") {
            $(".steps-indicator .step").removeClass("active completed");
            $(".steps-indicator .step:nth-child(1), .steps-indicator .step:nth-child(2)").addClass("completed");
            $(".steps-indicator .step:nth-child(3)").addClass("active");
            $("#firstStep, #secondStep").hide(); $("#thirdStep").show();
            $("#prevStep").show(); $("#nextStep").hide(); $("#submitStep").show();
        }
        
        currentStep = step;
    }
    
    // Remove any existing event listeners to prevent duplicates
    $(document).off("click", "#prevStep");
    $(document).off("click", "#nextStep");
    $(document).off("change", ".selectService");
    
    // Add event listeners with delegation
    $(document).on("click", "#prevStep", function() {
        if (currentStep === "second") {
            navigateToStep("first");
            // rehydrate Step 1 after navigation completes
            setTimeout(function(){ try { initStep1AfterLoad(); } catch(e){} }, 0);
            // Ensure Next button is enabled shortly after rehydration (fallback for race conditions)
            setTimeout(function(){ try { if (readProviderId()) { $('#nextStep').prop('disabled', false); if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', false); } } catch(e){} }, 50);
            setTimeout(function(){ try { if (readProviderId()) { $('#nextStep').prop('disabled', false); if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', false); } } catch(e){} }, 250);
        }
        else if (currentStep === "third") {
            navigateToStep("second");
            // rehydrate Step 2 after navigation completes
            setTimeout(function(){ try { initStep2AfterLoad(); } catch(e){} }, 0);
        }
    });
    
    function updateNextStepButton() {
        if (currentStep === "second") {
            var count = $(".selectService:checked:not(:disabled)").length;
            $("#nextStep").prop("disabled", count === 0);
        }
    }
    
    // Delegate the change event for service checkboxes
    $(document).on("change", ".selectService", function() {
        updateNextStepButton();
    });
    
    $(document).on("click", "#nextStep", function() {
        var now_step = $(this).attr("data-step");
        var provider = $("#provider").val();
        
        if (now_step === "first") {
            if (!provider) {
                if (typeof $.toast !== 'undefined') {
                    $.toast({ 
                        heading: "Unsuccessful", 
                        text: "Please select service provider", 
                        icon: "error", 
                        loader: true, 
                        loaderBg: "#9EC600" 
                    });
                } else {
                    alert("Please select service provider");
                }
            } else {
                // Navigate to second step first
                navigateToStep("second");
                servicesLoaded = false;
                
                // Show loading indicator
                $("#secondStep").html('<div class="loader-icon"><i class="fa fa-spinner fa-spin"></i> Loading services...</div>');
                
                // Load services
                $.ajax({
                    url: "admin/ajax_data",
                    type: "POST",
                    data: { 
                        provider: provider, 
                        category: "",
                        action: "import_services_list" 
                    },
                    success: function(data) {
                        $("#secondStep").html(data);
                        servicesLoaded = true;
                        updateNextStepButton();
                    },
                    error: function(xhr, status, error) {
                        console.error('Error loading services:', error);
                        $("#secondStep").html('<div class="alert alert-danger">Failed to load services. Please try again later.</div>');
                        servicesLoaded = false;
                        $("#nextStep").prop("disabled", true);
                    }
                });
            }
        } else if (now_step === "second") {
            // Only proceed if services have been loaded
            if (!servicesLoaded) {
                if (typeof $.toast !== 'undefined') {
                    $.toast({ 
                        heading: "Unsuccessful", 
                        text: "Please wait for services to load", 
                        icon: "error", 
                        loader: true, 
                        loaderBg: "#9EC600" 
                    });
                } else {
                    alert("Please wait for services to load");
                }
                return;
            }
            
            var services = [];
            $(".selectService:checked:not(:disabled)").each(function() {
                services.push({ 
                    id: $(this).val(), 
                    category: $(this).attr("data-category") 
                });
            });
            
            if (services.length === 0) {
                if (typeof $.toast !== 'undefined') {
                    $.toast({ 
                        heading: "Unsuccessful", 
                        text: "Please select at least 1 service you want to add", 
                        icon: "error", 
                        loader: true, 
                        loaderBg: "#9EC600" 
                    });
                } else {
                    alert("Please select at least 1 service you want to add");
                }
                return;
            }
            
            navigateToStep("third");
            $("#thirdStep").html('<div class="loader-icon"><i class="fa fa-spinner fa-spin"></i> Loading pricing details...</div>');
            
            $.ajax({
                url: "admin/ajax_data",
                type: "POST",
                data: { 
                    provider: provider, 
                    action: "import_services_last", 
                    services: services 
                },
                success: function(data) {
                    $("#thirdStep").html(data);
                },
                error: function(xhr, status, error) {
                    console.error('Error loading pricing details:', error);
                    $("#thirdStep").html('<div class="alert alert-danger">Failed to load service details. Please try again later.</div>');
                }
            });
        }
    });
}

// Main initialization function
function initialize() {
    if (typeof jQuery === 'undefined') {
        loadScript('https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js', function(success) {
            if (success) {
                loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
                    if (success) {
                        initializeForm();
                        initializeSelectize();
                    }
                });
            }
        });
    } else if (typeof jQuery.fn.selectize === 'undefined') {
        loadScript('https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.12.6/js/standalone/selectize.min.js', function(success) {
            if (success) {
                initializeForm();
                initializeSelectize();
            }
        });
    } else {
        initializeForm();
        initializeSelectize();
    }
    
    // Setup observer to reinitialize if modal is shown/hidden
    if (typeof MutationObserver !== 'undefined') {
        var targetNode = document.querySelector('.modal');
        if (targetNode) {
            var observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.attributeName === 'class' && targetNode.classList.contains('show')) {
                        // Modal is shown, initialize selectize with delay
                        setTimeout(function() {
                            initializeSelectize();
                            initializeForm(); // Reinitialize form to reset state
                        }, 300);
                    }
                });
            });
            
            observer.observe(targetNode, { attributes: true });
        }
    }
}

// Start initialization
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
} else {
    setTimeout(initialize, 100); // Short delay to ensure DOM is ready
}

// Try again after a longer delay as a fallback
setTimeout(initialize, 500);
})();
</script>
HTML;

echo json_encode(["content" => $return, "title" => "Import Services With Categories"]);

