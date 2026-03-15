<?php
$provider_id = isset($_POST["provider"]) ? $_POST["provider"] : 0;
$category_id = isset($_POST["category"]) ? $_POST["category"] : 0;
$smmapi = new SMMApi();

// Fetch provider info.
$provider = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
$provider->execute(["id" => $provider_id]);
$provider = $provider->fetch(PDO::FETCH_ASSOC);

if (!$provider) {
    echo '<div class="alert alert-danger">Provider not found. Please select a valid provider.</div>';
    return;
}

// Fetch all available categories from the database.
$categoriesQuery = $conn->prepare("SELECT category_id, category_name FROM categories ORDER BY category_line ASC");
$categoriesQuery->execute();
$availableCategories = $categoriesQuery->fetchAll(PDO::FETCH_ASSOC);

if ($provider["api_type"] == 1) {
    // 1. Get all services already imported for this provider.
    $stmt = $conn->prepare("SELECT api_service FROM services WHERE service_api = :provider_id");
    $stmt->execute(["provider_id" => $provider_id]);
    // Build an array of service IDs already imported (as strings for safe comparison)
    $existingServices = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    
    // 2. Get services from API.
    try {
        $services = $smmapi->action(
            ["key" => $provider["api_key"], "action" => "services"],
            $provider["api_url"]
        );
        
        if (!$services) {
            throw new Exception("No services returned from provider API");
        }
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error fetching services from provider: ' . $e->getMessage() . '</div>';
        return;
    }
    
    if ($services) {
        // 3. Group services by category.
        $groupedServices = [];
        $allCategories = [];
        
        foreach ($services as $service) {
            $cat = $service->category;
            $allCategories[$cat] = true;
            
            if (!isset($groupedServices[$cat])) {
                $groupedServices[$cat] = [];
            }
            $groupedServices[$cat][] = $service;
        }
        
        // Check which categories don't exist in the database
        $newCategories = [];
        foreach (array_keys($allCategories) as $apiCategoryName) {
            $categoryExists = false;
            foreach ($availableCategories as $dbCategory) {
                if ($dbCategory['category_name'] === $apiCategoryName) {
                    $categoryExists = true;
                    break;
                }
            }
            
            if (!$categoryExists) {
                $newCategories[] = $apiCategoryName;
            }
        }
        
        // 4. Output the search box, toggle for existing services, and categorized service list.
        echo '<style>
                /* Global styles and font improvements */
                body {
                  font-family: Arial, sans-serif;
                  line-height: 1.6;
                  background: #f9f9f9;
                  color: #333;
                }

                .modal-dialog {
                  width: 90% !important;
                  max-width: 1200px !important;
                  margin: 30px auto;
                }
                
                @media (max-width: 991px) {
                  .modal-dialog {
                    width: 95% !important;
                    margin: 10px auto;
                  }
                }
                
                /* Search input improvements */
                #searchServices {
                  margin-bottom: 15px;
                  padding: 10px;
                  font-size: 16px;
                  border: 1px solid #ccc;
                  border-radius: 4px;
                  width: 100%;
                  box-sizing: border-box;
                }
                
                /* Toggle button for existing services */
                #toggleExistingContainer {
                  margin-bottom: 15px;
                  font-size: 14px;
                }
                
                #toggleExistingBtn {
                  cursor: pointer;
                  color: #007bff;
                  text-decoration: none;
                }
                
                #toggleExistingBtn:hover {
                  text-decoration: underline;
                }
                
                /* Category card styling */
                #servicesContainer .category-group {
                  margin-bottom: 20px;
                  border-radius: 4px;
                  overflow: hidden;
                  background: #fff;
                  box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                }
                
                /* Category header default style */
                #servicesContainer .category-header {
                  background: #007bff;
                  color: #fff;
                  padding: 12px 15px;
                  cursor: pointer;
                  display: flex;
                  flex-wrap: wrap;
                  justify-content: space-between;
                  align-items: center;
                }
                
                /* If all services exist, override header background to grey */
                #servicesContainer .category-header.all-existing-header {
                  background: #ccc;
                  color: #333;
                }
                
                /* New category indicator */
                .new-category-badge {
                  display: inline-block;
                  background: #ff7700;
                  color: white;
                  font-size: 11px;
                  padding: 2px 6px;
                  border-radius: 10px;
                  margin-left: 8px;
                  font-weight: normal;
                }
                
                /* Table styling improvements */
                #servicesContainer .category-services {
                  border-top: 1px solid #007bff;
                  display: none;
                }
                
                #servicesContainer .category-table {
                  width: 100%;
                  margin: 0;
                  border-collapse: collapse;
                }
                
                #servicesContainer .category-table th,
                #servicesContainer .category-table td {
                  padding: 12px 15px;
                  border: 1px solid #ddd;
                  vertical-align: middle;
                  text-align: left;
                }
                
                #servicesContainer .category-table th {
                  background: #f7f7f7;
                }
                
                .selectService {
                width:15px;
               height:15px;
               border-radius:2px;
                  margin-right: 8px;
                }
                
                .selectCategory {
               width:15px;
               height:15px;
               border-radius:2px;
                  margin-right: 8px;
                }
                
                
                #servicesContainer .selectCategory {
                  vertical-align: middle;
                  margin-top: 0;
                  margin-right: 8px;
                }


                /* Service box styling for refill and cancel options */
                .service-box {
                  display: inline-block;
                  padding: 4px 8px;
                  margin: 4px 4px 0 0;
                  border-radius: 4px;
                  font-size: 12px;
                  font-weight: bold;
                }
                
                .service-refill {
                  background-color: #d4edda;
                  color: #155724;
                  border: 1px solid #c3e6cb;
                }
                
                .service-cancel {
                  background-color: #f8d7da;
                  color: #721c24;
                  border: 1px solid #f5c6cb;
                }
                
                .service-count-badge {
                  background: #28a745;
                  color: white;
                  padding: 2px 8px;
                  border-radius: 10px;
                  font-size: 12px;
                  margin-left: 8px;
                }
                
                /* Horizontal alignment for service row items */
                .service-item {
                  display: flex;
                  align-items: center;
                  gap: 10px;
                  padding: 5px 0;
                }
                
                .service-item input.selectService {
                  flex-shrink: 0;
                  margin: 0;
                  margin-top: 3.2px;
                  align-self: flex-start;
                }
                

                /* Service text container split into name and options */
                .service-text {
                  display: flex;
                  flex-direction: column;
                  margin: 0;
                  padding: 0;
                }
                
                .service-options {
                  margin-top: 8px;
                }
                
                .badge {
                  margin-left: 8px;
                }
                
                /* Category assignment styles */
                .category-assignment {
                  display: flex;
                  align-items: center;
                  margin-top: 8px;
                  background: rgba(255, 255, 255, 0.2);
                  padding: 5px 10px;
                  border-radius: 4px;
                  font-size: 14px;
                  width: 100%;
                }
                
                .category-assignment-label {
                  font-weight: bold;
                  margin-right: 10px;
                }
                
                .category-selected {
                  margin-right: 10px;
                }
                
                .category-change-btn {
                  background: #fff;
                  color: #007bff;
                  border: none;
                  padding: 2px 8px;
                  border-radius: 3px;
                  cursor: pointer;
                  font-size: 12px;
                }
                
                .category-save-btn {
                  background: #28a745;
                  color: #fff;
                  border: none;
                  padding: 2px 8px;
                  border-radius: 3px;
                  cursor: pointer;
                  font-size: 12px;
                  margin-left: 5px;
                }
                
                .category-dropdown {
                  padding: 2px 5px;
                  border-radius: 3px;
                  border: 1px solid #ccc;
                  color:black;
                }
                


                /* Create new category option */
                .create-new-option {
                  background-color: #f0f8ff;
                  color: #0066cc;
                }
                
                /* Category info alert */
                .category-info-alert {
                  margin-bottom: 15px;
                  padding: 10px 15px;
                  border-radius: 4px;
                  background-color: #e7f3fe;
                  border-left: 5px solid #2196F3;
                  color: #0c5460;
                }
                
                /* Responsive improvements */
                @media (max-width: 768px) {
                  #servicesContainer .category-header, 
                  #servicesContainer .category-table th, 
                  #servicesContainer .category-table td {
                    font-size: 14px;
                    padding: 10px;
                  }
                  
                  .category-assignment {
                    flex-direction: column;
                    align-items: flex-start;
                  }
                  
                  .category-change-btn,
                  .category-save-btn {
                    margin-top: 5px;
                  }
                }
                
                #servicesContainer .selectCategory {
                  vertical-align: middle;
                  margin-top: -3px;
                }

                .dropdown-menu {
border:1px solid black;
}

              </style>';
        
        // Ensure Font Awesome is loaded.
        echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css" 
  integrity="sha256-AbA177XfpSnFEvgpYu1jMygiLabzPCJCRIBtR5jGc0k=" 
  crossorigin="anonymous" referrerpolicy="no-referrer" />';
        
        
        // Search input field.
        echo '<input type="text" id="searchServices" placeholder="Search services...">';
        
        // Service counter.
        echo '<div class="mb-3">
                <span>Selected: <span id="selectedCount" class="service-count-badge">0</span></span>
              </div>';
        
        echo '<div class="mb-3" style="padding-bottom: 10px; display: flex; align-items: center;">
                <input type="checkbox" id="selectAllCategories" style="margin-right: 5px; width: 15px; height: 15px;">
                <label for="selectAllCategories" style="font-weight: bold; cursor: pointer; margin-bottom: 0;">Select/Deselect All Categories</label>
              </div>';
        
        echo '<div id="servicesContainer">';
        
        foreach ($groupedServices as $categoryName => $categoryServices) {
            $count = count($categoryServices);
            $categoryId = 'cat-' . preg_replace('/[^a-zA-Z0-9]/', '', $categoryName);
            
            // Check if this is a new category
            $isNewCategory = in_array($categoryName, $newCategories);
            
            // Normalize service IDs.
            $categoryServiceIds = array_map(function($service) {
                return (string)$service->service;
            }, $categoryServices);
            
            // Count existing services.
            $existingCount = 0;
            foreach ($categoryServiceIds as $serviceId) {
                if (in_array($serviceId, $existingServices)) {
                    $existingCount++;
                }
            }
            $allExisting = ($existingCount == $count);
            
            echo '<div class="category-group" id="' . $categoryId . '" data-total="' . $count . '" data-existing="' . $existingCount . '">';
            
            // Set header class conditionally.
            $headerClass = "category-header";
            if ($allExisting) {
                $headerClass .= " all-existing-header";
            }
            
            // Category header.
            echo '<div class="' . $headerClass . '" data-catname="' . htmlspecialchars($categoryName) . '">';
            
            // First row with category name and checkbox.
            echo '<span class="cat-name">';
            if ($allExisting) {
                echo '<input type="checkbox" class="selectCategory" data-category="' . htmlspecialchars($categoryName) . '" disabled> ' 
                     . htmlspecialchars($categoryName) . ' <small class="text-muted">(All services exist)</small>';
            } else {
                echo '<input type="checkbox" class="selectCategory" data-category="' . htmlspecialchars($categoryName) . '"> ' 
                     . htmlspecialchars($categoryName);
                     
                
                echo ' <small class="text-muted">(' . ($count - $existingCount) . ' new)</small>';
            }
            echo '</span>';
            
            echo '<span class="toggle-text">Show services (' . $count . ') <i class="fa-solid fa-caret-down"></i></span>';
            
            // Category assignment section (inside header)
            echo '<div class="category-assignment" id="assignment-' . $categoryId . '">';
            echo '<span class="category-assignment-label">Assigned →</span>';
            
            // Default display of selected category (from provider)
            $displayValue = $isNewCategory ? $categoryName . '' : $categoryName;
            echo '<span class="category-selected" id="selected-' . $categoryId . '">' . htmlspecialchars($displayValue) . '</span>';
            
            // Change button
            echo '<button class="category-change-btn" data-category="' . htmlspecialchars($categoryName) . '" data-categoryid="' . $categoryId . '">Change</button>';
            
            // Hidden dropdown (shown when Change is clicked)
            echo '<select class="category-dropdown" id="dropdown-' . $categoryId . '" style="display: none;" data-original="' . htmlspecialchars($categoryName) . '">';
            
            // Option to keep original (or create new) category
            if ($isNewCategory) {
                echo '<option value="' . htmlspecialchars($categoryName) . '" class="create-new-option">' . htmlspecialchars($categoryName) . ' (Default)</option>';
            } else {
                echo '<option value="' . htmlspecialchars($categoryName) . '">' . htmlspecialchars($categoryName) . ' (Default)</option>';
            }
            
            // Add all available categories from database.
            foreach ($availableCategories as $category) {
                echo '<option value="' . $category['category_id'] . '">' . htmlspecialchars($category['category_name']) . '</option>';
            }
            
            echo '</select>';
            
            // Save button (hidden by default)
            echo '<button class="category-save-btn" id="save-' . $categoryId . '" style="display: none;">Save</button>';
            
            // Hidden input to store the category mapping.
            echo '<input type="hidden" name="category_mapping[' . htmlspecialchars($categoryName) . ']" id="mapping-' . $categoryId . '" value="">';
            
            echo '</div>'; // End category assignment.
            
            echo '</div>'; // End category header.
            
            // Category services container.
            echo '<div class="category-services">';
            echo '<table class="table category-table">';
            echo '<thead><tr><th>Services</th><th>Rate</th></tr></thead>';
            echo '<tbody>';
            foreach ($categoryServices as $service) {
                $isExisting = in_array((string)$service->service, $existingServices);
                $disabled = $isExisting ? ' disabled' : '';
                $disabledClass = $isExisting ? ' text-muted' : '';
                
                echo '<tr class="service-row' . $disabledClass . '">';
                echo '<td>';
                // Flex container for horizontal alignment.
                echo '<div class="service-item">';
                  // Modified to include the category name as a data attribute and persistent hidden input
                  $sid = htmlspecialchars($service->service);
                  echo '<input type="checkbox" class="selectService service-check" name="services[]" '
                       . 'data-provider="' . $provider["id"] . '" '
                       . 'data-category="' . htmlspecialchars($categoryName) . '" '
                       . 'data-existing="' . ($isExisting ? '1' : '0') . '" '
                       . 'data-id="' . $sid . '" '
                       . 'value="' . $sid . '"' . $disabled . '>';
                  // Hidden input to persist per-service category selection to backend
                  echo '<input type="hidden" name="service_category[' . $sid . ']" value="' . htmlspecialchars($category_id) . '" />';
                  echo '<div class="service-text">';
                    echo '<div class="service-name">';
                      echo '<strong>' . htmlspecialchars($service->service) . '</strong> - ' . htmlspecialchars($service->name);
                      if ($isExisting) {
                          echo ' <span class="badge badge-secondary">Already exists</span>';
                      }
                    echo '</div>';
                    echo '<div class="service-options">';
                      if (!empty($service->refill)) {
                          echo '<span class="service-box service-refill"><i class="fa-solid fa-recycle"></i> Refill</span>';
                      }
                      if (!empty($service->cancel)) {
                          echo '<span class="service-box service-cancel"><i class="fa-solid fa-ban"></i> Cancel</span>';
                      }
                    echo '</div>';
                  echo '</div>';
                echo '</div>'; // End .service-item.
                echo '</td>';
                echo '<td>' . priceFormat($service->rate) . '</td>';
                echo '</tr>';
            }
            echo '</tbody>';
            echo '</table>';
            echo '</div>'; // End .category-services.
            echo '</div>'; // End .category-group.
        }
        echo '</div>'; // End #servicesContainer.
        
        // Hidden input for category.
        echo '<input type="hidden" name="category" value="' . $category_id . '">';
        
        // Hidden input to track which categories are new and should be created
        echo '<input type="hidden" id="new_categories" name="new_categories" value="' . htmlspecialchars(json_encode($newCategories)) . '">';
        ?>
        
        <script>
       // Improved JavaScript without console.log statements

$(document).ready(function(){

// Get new categories from hidden input
var newCategories = [];
try {
    newCategories = JSON.parse($('#new_categories').val());
} catch (e) {
    // Silent error handling
}

function updateSelectAllCategoriesCheckboxState() {
    // Only consider categories that have at least one NEW service (i.e. checkbox is not disabled)
    var allCats = $('.selectCategory').not(':disabled');
    var totalCats = allCats.length;
    
    // If there are no categories with any new services, disable the master checkbox
    if (totalCats === 0) {
        $('#selectAllCategories').prop('checked', false).prop('indeterminate', false).prop('disabled', true);
        return;
    } else {
        $('#selectAllCategories').prop('disabled', false);
    }

    var checkedCats = allCats.filter(':checked').length;

    if (checkedCats === 0) {
        $('#selectAllCategories').prop('checked', false).prop('indeterminate', false);
    } else if (checkedCats === totalCats) {
        $('#selectAllCategories').prop('checked', true).prop('indeterminate', false);
    } else {
        $('#selectAllCategories').prop('indeterminate', true);
    }
}

function filterRows() {
    var query = $('#searchServices').val().toLowerCase().trim();
    
    $('.category-group').each(function(){
        var $group = $(this);
        var visibleCount = 0;
        
        $group.find('.service-row').each(function(){
            var $row = $(this);
            var rowText = $row.text().toLowerCase();
            var match = query === '' || rowText.includes(query);
            $row.toggle(match);
            if (match) { visibleCount++; }
        });
        
        if (visibleCount > 0) {
            $group.show();
            // Update the toggle text based on current visibility state
            if ($group.find('.category-services').is(':visible')) {
                $group.find('.toggle-text').html('Hide services (' + visibleCount + ') <i class="fa-solid fa-caret-up"></i>');
            } else {
                $group.find('.toggle-text').html('Show services (' + visibleCount + ') <i class="fa-solid fa-caret-down"></i>');
            }
        } else {
            $group.hide();
        }
    });
    // We don't necessarily need to update checkbox state on search filter, 
    // but we should ensure the master checkbox reflects the total state
    updateSelectAllCategoriesCheckboxState();
}

$('#searchServices').on('keyup', filterRows);

$('.category-header').click(function(e){
    if ($(e.target).hasClass('selectCategory') || $(e.target).is('label')) return;
    
    var $header = $(this);
    var $servicesDiv = $header.next('.category-services');
    var totalCount = $servicesDiv.find('tbody tr').length;
    
    if ($servicesDiv.is(':visible')) {
        $servicesDiv.slideUp();
        $header.find('.toggle-text').html('Show services (' + totalCount + ') <i class="fa-solid fa-caret-down"></i>');
    } else {
        $servicesDiv.slideDown();
        $header.find('.toggle-text').html('Hide services (' + totalCount + ') <i class="fa-solid fa-caret-up"></i>');
    }
});

function updateSelectedCount() {
    var count = $('.selectService:checked:not(:disabled)').length;
    $('#selectedCount').text(count);
    if (window.parent && window.parent.document.getElementById('nextStep')) {
        window.parent.document.getElementById('nextStep').disabled = count === 0;
    }
}

// Client-side persistent selection state for import wizard
var importState = { selected: new Set() };

function persistSelections() {
    var arr = Array.from(importState.selected);
    try { sessionStorage.setItem('importSelectedServices', JSON.stringify(arr)); } catch (e) {}
    if (!$('#selected-services-json').length) {
        $('<input>').attr({type:'hidden', id:'selected-services-json', name:'selected_services_json', value: JSON.stringify(arr)}).appendTo('form');
    } else {
        $('#selected-services-json').val(JSON.stringify(arr));
    }
}

function hydrateSelectionsFromStorage() {
    var raw = null;
    try { raw = sessionStorage.getItem('importSelectedServices'); } catch (e) { raw = null; }
    if (!raw) return;
    try {
        var arr = JSON.parse(raw) || [];
        importState.selected = new Set(arr.map(String));
        arr.forEach(function(id){ $('input.service-check[data-id="'+id+'"]').prop('checked', true); });
    } catch (e) {}
    updateNextButton();
}

function updateNextButton() {
    var enabled = importState.selected.size > 0;
    if (window.parent && window.parent.document.getElementById('nextStep')) {
        window.parent.document.getElementById('nextStep').disabled = !enabled;
    }
    // Also update modal-specific next button if present
    var hasAny = $('#secondStep').find('input.selectService:checked').length > 0;
    $('#nextStep').prop('disabled', !hasAny);
}

// Utility: ensure hidden input exists/updated inside the modal form
function setOrUpdateHidden(name, value) {
    var $f = $('#importWithCategoriesForm');
    if (!$f.length) $f = $('form');
    var selector = 'input[type="hidden"][name="' + name.replace(/([\[\]])/g, '\\$1') + '"]';
    var $h = $f.find(selector);
    if ($h.length) $h.val(value);
    else $f.append('<input type="hidden" name="' + name + '" value="' + value + '">');
}

function buildAllMappingsJson() {
    var mappings = {};
    $('#importWithCategoriesForm').find('input[name^="category_mapping["]').each(function () {
        var match = this.name.match(/^category_mapping\[(.*)\]$/);
        if (match) mappings[match[1]] = this.value;
    });
    setOrUpdateHidden('all_category_mappings', JSON.stringify(mappings));
}

// Ensure persistent wizard-level hidden inputs (provider id, selected services JSON)
function ensureWizardStateInputs() {
    // modal container that persists between step loads
    var $modal = $('#modalDiv');
    if (!$modal.length) $modal = $('body');

    if (!$('#selected-provider-id').length) {
        $('<input>', { type: 'hidden', id: 'selected-provider-id', name: 'selected_provider_id', value: '' }).appendTo($modal);
    }
    if (!$('#selected-services-json').length) {
        $('<input>', { type: 'hidden', id: 'selected-services-json', name: 'selected_services_json', value: '[]' }).appendTo($modal);
    }
}

function readProviderId() {
    return ($('#selected-provider-id').val() || '').trim();
}
function writeProviderId(v) {
    $('#selected-provider-id').val((v || '').trim());
}

function updateStep1NextButton() {
    // Use the main next button (#nextStep) for Step 1; button id btnGoToStep2 may not exist.
    var enabled = !!readProviderId();
    $('#nextStep').prop('disabled', !enabled);
    // Also update optional stable id if present
    if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', !enabled);
}

function initStep1AfterLoad() {
    // restore provider select value into the Step 1 select with id #provider
    var saved = readProviderId();
    if (saved) {
        try { $('#provider').val(saved).trigger('change'); } catch (e) {}
    }
    updateStep1NextButton();
    // As a fallback, if we have a saved provider ensure Next is enabled
    if (saved) {
        try { $('#nextStep').prop('disabled', false); } catch (e) {}
        if ($('#btnGoToStep2').length) $('#btnGoToStep2').prop('disabled', false);
    }
}

// when provider select changes, persist and toggle button
$(document).on('change', '#provider', function() {
    var v = $(this).val();
    writeProviderId(v);
    updateStep1NextButton();
});

// Call ensureWizardStateInputs at script init so hidden inputs exist outside step content
try { ensureWizardStateInputs(); } catch(e){}

// 1) When a service checkbox changes, update state
$(document).on('change', 'input.service-check', function() {
  var id = String($(this).data('id'));
  if (this.checked) importState.selected.add(id); else importState.selected.delete(id);
  persistSelections();
  updateNextButton();
});

// 2) Mirror per-service category dropdown changes into hidden inputs
$(document).on('change', '.service-category-select', function() {
  var sid = $(this).data('service-id');
  var val = $(this).val();
  $('input[name="service_category['+sid+']"]').val(val);
});

// 3) When entering step 2 (re-showing panel) rehydrate selections
function onEnterStep2() {
  hydrateSelectionsFromStorage();
  $('.service-category-select').each(function(){ var sid = $(this).data('service-id'); var val = $(this).val(); $('input[name="service_category['+sid+']"]').val(val); });
}

// Hook common back/prev buttons to rehydrate when returning to step2
$(document).on('click', '#prevToStep2Btn, #goBackToChooseServices, .btn-prev-step-2', function(){ setTimeout(onEnterStep2, 0); });

// Ensure we persist before going forward
$(document).on('click', '#nextStep, #nextStepBtn', function(){ persistSelections(); });

$('#selectAllCategories').on('change', function() {
    var isChecked = $(this).prop('checked');
    $('.selectCategory:visible:not(:disabled)').prop('checked', isChecked).trigger('change');
});

$('.selectCategory').on('change', function(){
    var isChecked = $(this).prop('checked');
    $(this).closest('.category-group').find('.selectService:not([data-existing="1"]):not(:disabled)').prop('checked', isChecked);
    updateSelectedCount();
    updateSelectAllCategoriesCheckboxState();
});

$('.selectService').on('change', function() {
    var $categoryGroup = $(this).closest('.category-group');
    var $categoryCheckbox = $categoryGroup.find('.selectCategory');
    if ($categoryCheckbox.prop('disabled')) return;
    
    var availableServices = $categoryGroup.find('.selectService:not([data-existing="1"]):not(:disabled)');
    var totalAvailable = availableServices.length;
    var selectedAvailable = availableServices.filter(':checked').length;
    
    if (selectedAvailable === 0) {
        $categoryCheckbox.prop('checked', false).prop('indeterminate', false);
    } else if (selectedAvailable === totalAvailable) {
        $categoryCheckbox.prop('checked', true).prop('indeterminate', false);
    } else {
        $categoryCheckbox.prop('indeterminate', true);
    }
    updateSelectedCount();
    updateSelectAllCategoriesCheckboxState();
});

// Category assignment functionality
$('.category-change-btn').click(function(e) {
    e.preventDefault();
    e.stopPropagation();
    
    var categoryId = $(this).data('categoryid');
    // Hide the selected text and Change button
    $('#selected-' + categoryId).hide();
    $(this).hide();
    
    // Show the dropdown and Save button
    $('#dropdown-' + categoryId).show();
    $('#save-' + categoryId).show();
});

// Improved category save button handler
$('.category-save-btn').click(function(e) {
    e.preventDefault();
    e.stopPropagation();
    
    var categoryId = $(this).attr('id').replace('save-', '');
    var $dropdown = $('#dropdown-' + categoryId);
    var selectedValue = $dropdown.val();
    var selectedText = $dropdown.find('option:selected').text();
    var originalCategory = $dropdown.data('original');
    var isNewCategory = newCategories.includes(originalCategory);
    
    // If "Create new" option is selected (value is the original category name)
    if (isNewCategory && selectedValue === originalCategory) {
        // Leave the value as a string (category name) to signal that a new category should be created
        selectedText = originalCategory + '';
    } else {
        // Otherwise it's an existing category ID, which is numeric
        
        // Remove any explanatory text
        if (selectedText.includes(' (Default)')) {
            selectedText = selectedText.replace(' (Default)', '');
        } else if (selectedText.includes(' (Create new)')) {
            selectedText = selectedText.replace(' (Create new)', '');
        }
    }
    
    // Update the selected category display
    $('#selected-' + categoryId).text(selectedText);
    
    // Update the hidden input for form submission
    var $hiddenInput = $('#mapping-' + categoryId);
    $hiddenInput.val(selectedValue);
    
    // Hide the dropdown and Save button
    $dropdown.hide();
    $(this).hide();
    
    // Show the selected text and Change button
    $('#selected-' + categoryId).show();
    $('.category-change-btn[data-categoryid="' + categoryId + '"]').show();
    
    // Update all service checkboxes in this category group
    $('#' + categoryId).find('.selectService').each(function() {
        // Update data-category attribute 
        $(this).attr('data-category', selectedValue);
    });
});

// Add validation before form submission
if (window.parent && window.parent.document.getElementById('nextStep')) {
    $(window.parent.document.getElementById('nextStep')).on('click', function() {
        if ($(this).attr('data-step') === 'second') {
            // Process category mappings
            var mappings = {};
            $('input[name^="category_mapping"]').each(function() {
                var name = $(this).attr('name');
                var catName = name.match(/category_mapping\[(.*?)\]/)[1];
                var value = $(this).val();
                
                mappings[catName] = value;
            });
            
            // Store mappings in a hidden field
            if (!$('#all_category_mappings').length) {
                $('<input>').attr({
                    type: 'hidden',
                    id: 'all_category_mappings',
                    name: 'all_category_mappings',
                    value: JSON.stringify(mappings)
                }).appendTo('form');
            } else {
                $('#all_category_mappings').val(JSON.stringify(mappings));
            }
            
            // Prepare selected services data
            var selectedServices = [];
            $('.selectService:checked:not(:disabled)').each(function() {
                var serviceId = $(this).val();
                var categoryInfo = $(this).attr('data-target-category') || $(this).attr('data-category');
                
                selectedServices.push({
                    id: serviceId,
                    price: $(this).closest('tr').find('td:last').text().trim(),
                    category: categoryInfo
                });
            });
            
            // Store this in a hidden input for the next step
            if (!$('#selected_services_data').length) {
                $('<input>').attr({
                    type: 'hidden',
                    id: 'selected_services_data',
                    name: 'selected_services_data',
                    value: JSON.stringify(selectedServices)
                }).appendTo('form');
            } else {
                $('#selected_services_data').val(JSON.stringify(selectedServices));
            }
        }
    });
}

// Prevent clicks in the category assignment area (and its children) from triggering the header click.
$('.category-assignment, .category-assignment *, .category-change-btn, .category-save-btn, .category-dropdown').click(function(e) {
    e.stopPropagation();
});

updateSelectedCount();
updateSelectAllCategoriesCheckboxState();
});
        </script>
        
        <?php
    } else {
        echo '<div class="alert alert-danger">Failed to retrieve services from provider API. Please check your connection and try again later.</div>';
    }
} else {
    echo '<div class="alert alert-warning">This provider type is not supported for importing services.</div>';
}

