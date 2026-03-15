<?php
// Custom modal width for this step
echo '<style>
    @media (min-width: 992px) {
        .modal-dialog { width: 90% !important; max-width: 1200px !important; }
    }
    @media (max-width: 991px) {
        .modal-dialog { width: 95% !important; margin: 10px auto !important; }
    }
</style>';

// Validate and obtain POST data
$provider_id = $_POST["provider"] ?? null;
if (!$provider_id) {
    exit("Provider ID not provided");
}

// Capture the category mapping from the form
$categoryMapping = $_POST["category_mapping"] ?? [];

// Fetch provider information
$smmapi = new SMMApi();
$stmt = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
$stmt->execute(["id" => $provider_id]);
$provider = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$provider) {
    exit("Provider not found");
}

// Get API services from provider
$apiServices = $smmapi->action(
    ["key" => $provider["api_key"], "action" => "services"],
    $provider["api_url"]
);

// Debug: Check if API services were retrieved
if (empty($apiServices)) {
    echo "<div style='color: red; padding: 20px; background: #ffeeee; border: 1px solid #ffcccc; margin-bottom: 20px;'>
            No services returned from API. Please check your API connection.
          </div>";
}

// Get services from POST
$services = $_POST["services"] ?? [];

// Debug: Check if services were selected
if (empty($services)) {
    echo "<div style='color: red; padding: 20px; background: #ffeeee; border: 1px solid #ffcccc; margin-bottom: 20px;'>
            No services selected. Please go back and select services to import.
          </div>";
}

// Process services to use the correct categories
$processedServices = [];
foreach ($services as $service) {
    $serviceItem = (object)$service;
    $originalCategoryName = "";
    foreach ($apiServices as $apiService) {
        if ($apiService->service == $serviceItem->id) {
            $originalCategoryName = $apiService->category;
            break;
        }
    }
    // Apply mapping if available
    if (!empty($originalCategoryName) && isset($categoryMapping[$originalCategoryName]) && !empty($categoryMapping[$originalCategoryName])) {
        $serviceItem->category = $categoryMapping[$originalCategoryName];
    }
    $processedServices[] = $serviceItem;
}

// Group by category (fallback grouping if array_group_by function is not available)
$grouped = [];
if (function_exists('array_group_by')) {
    $grouped = array_group_by($processedServices, "category");
} else {
    foreach ($processedServices as $item) {
        $cat = isset($item->category) ? $item->category : 'uncategorized';
        if (!isset($grouped[$cat])) {
            $grouped[$cat] = [];
        }
        $grouped[$cat][] = $item;
    }
}
?>


<style>

    
    :root {
      --primary-color: #3B82F6;
      --secondary-color: #6366F1;
      --accent-color: #8B5CF6;
      --success-color: #10B981;
      --danger-color: #EF4444;
      --warning-color: #F59E0B;
      --background-light: #F8FAFC;
      --text-primary: #1E293B;
      --text-secondary: #64748B;
      --border-color: #E2E8F0;
      --radius-lg: 12px;
      --radius-md: 8px;
      --shadow-sm: 0 1px 3px rgba(0,0,0,0.1);
      --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    }

    
    .services-import * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
        font-family: 'Inter', sans-serif;
    }
    
    .services-import {
        display: flex;
        flex-direction: column;
        background: #fff;
        border-radius: var(--radius-md);
        overflow: hidden;
        box-shadow: var(--shadow-sm);
        margin: 20px;
    }
    
    .services-import__fields {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 1.5rem;
        padding: 2rem;
        background: var(--background-light);
        border-bottom: 1px solid var(--border-color);
    }
    
    .services-import__step3-field {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        max-width: 200px;
        width: 100%;
    }
    
    #raise-fixed,
    #raise-percent {
        width: 100%;
        padding-top: 2rem;
    }
    
    .services-import__step3-plus {
        font-size: 2rem;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0.5rem 1rem;
        min-width: 3rem;
        background: var(--background-light);
        border-radius: var(--radius-md);
    }
    
    .services-import__step3-actions {
        margin-left: auto;
        display: flex;
        align-items: flex-end;
        padding-bottom: 0.25rem;
    }
    
    .services-import__step3-actions .btn {
        white-space: nowrap;
        height: fit-content;
    }
    
    .services-import input[type="number"],
    .services-import input[type="text"] {
        padding: 1rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
    }
    
    .services-import input[type="number"]:focus,
    .services-import input[type="text"]:focus,
    .services-import textarea:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }
    
    .services-import__placeholder-title {
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--text-secondary);
        margin-bottom: 0.25rem;
    }
    
    .btn {
        padding: 0.75rem 1.5rem;
        border-radius: var(--radius-md);
        font-weight: 500;
        transition: all 0.2s ease;
        cursor: pointer;
    }
    
    .btn-primary {
        background: var(--primary-color);
        color: white;
        border: none;
    }
    
    .btn-primary:hover {
        background: var(--secondary-color);
    }
    
    .btn-secondary {
        background: var(--background-light);
        color: var(--text-primary);
        border: 1px solid var(--border-color);
    }
    
    .btn-secondary:hover {
        background: var(--border-color);
    }
    
    .services-import__scroll-wrap {
        flex: 1;
        overflow-y: auto;
        padding: 1.5rem;
        max-height: 70vh;
    }
    
    .providerCategory {
        margin-bottom: 2rem;
    }
    
    .services-import__category {
        background: var(--primary-color);
        color: white;
        padding: 1rem 1.5rem;
        border-radius: var(--radius-md);
        margin-bottom: 1rem;
    }
    
    .services-import__category-title {
        font-size: 1.125rem;
        font-weight: 600;
    }
    
    .services-import__packages ul {
        display: grid;
        gap: 0.75rem;
        list-style: none;
    }
    
    .services-import__packages li {
        display: grid;
        grid-template-columns: 1fr auto;
        align-items: center;
        gap: 1.5rem;
        padding: 1rem;
        background: #fff;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        transition: all 0.2s ease;
    }
    
    .service-item-info {
        display: grid;
        gap: 0.25rem;
    }
    
    .service-item-info span:first-child {
        font-size: 1rem;
        font-weight: 500;
        color: var(--text-primary);
    }
    
    .service-item-info span:last-child {
        font-size: 0.875rem;
        color: var(--text-secondary);
    }
    
    .services-import__price {
        width: 100%;
        max-width: 120px;
        padding: 0.5rem;
        text-align: right;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        font-family: monospace;
    }
    
    .service-item-actions {
        display: flex;
        gap: 0.5rem;
        align-items: center;
    }
    
    .services-import__packages-price-lock {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 3rem;
        height: 3rem;
        border-radius: 50%;
        cursor: pointer;
        transition: all 0.2s ease;
        padding: 0.5rem;
        box-shadow: var(--shadow-sm);
    }
    
    .services-import__packages-price-lock.delete {
        color: var(--danger);
        background: rgba(239, 68, 68, 0.1);
    }
    
    .services-import__packages-price-lock.delete:hover {
        background: rgba(239, 68, 68, 0.2);
    }
    
    .services-import__packages-price-lock.lock {
        color: var(--text-secondary);
        background: rgba(156, 163, 175, 0.1);
    }
    
    .services-import__packages-price-lock.lock:hover {
        background: rgba(156, 163, 175, 0.2);
    }
    
    .services-import__packages-price-lock.lock.locked {
        background: rgba(37, 99, 235, 0.1);
        color: var(--primary-color);
    }

    .service-edit-form {
        grid-column: 1 / -1;
        display: none;
        padding: 1.5rem;
        background: var(--background-light);
        border-radius: var(--radius-md);
        margin-top: 1rem;
        border: 1px solid var(--border-color);
    }
    
    .service-edit-form.active {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
    }
    
    .service-edit-form .form-group {
        margin-bottom: 1.5rem;
    }
    
    .service-edit-form label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: var(--text-primary);
    }
    
    .service-edit-form input[type="text"],
    .service-edit-form textarea {
        width: 100%;
        padding: 0.75rem;
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
    }
    
    .service-edit-form textarea {
        min-height: 120px;
        resize: vertical;
    }
    
    .service-edit-checkboxes {
        display: flex;
        flex-wrap: wrap;
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }
    
    .checkbox-wrapper {
        display: flex;
        align-items: center;
        gap: 0.2rem;
    }
    
    .service-info-row {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-top: 0.5rem;
    }
    
    .service-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.25rem 0.5rem;
        border-radius: var(--radius-md);
        font-size: 0.75rem;
        background: var(--background-light);
        border: 1px solid var(--border-color);
        transition: all 0.2s ease;
    }
    
    .service-edit-button {
        font-size: 0.875rem;
        padding: 0.5rem 0.75rem;
    }
    
    .service-edit-full-width {
        grid-column: 1 / -1;
    }
    
    .service-feature-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.5rem;
        height: 1.5rem;
        border-radius: 50%;
        font-size: 0.75rem;
    }
    
    .icon-refill {
        background: rgba(16, 185, 129, 0.1);
        color: var(--success);
    }
    
    .icon-cancel {
        background: rgba(239, 68, 68, 0.1);
        color: var(--danger);
    }
    
    .icon-drip {
        background: rgba(245, 158, 11, 0.1);
        color: var(--warning);
    }
    
    .feature-dripfeed,
    .feature-refill, 
    .feature-cancel {
        display: none;
    }
    
    .feature-dripfeed.active,
    .feature-refill.active, 
    .feature-cancel.active {
        display: inline-flex;
        animation: highlight-badge 1s ease;
    }
    
    @keyframes highlight-badge {
        0% { background-color: rgba(16, 185, 129, 0.2); }
        100% { background-color: var(--background-light); }
    }
    
    @media (max-width: 768px) {
        .services-import__fields {
            flex-direction: column;
            align-items: flex-start;
            gap: 1rem;
        }
        
        .services-import__step3-plus {
            width: auto;
            padding: 0.5rem;
        }
        
        .services-import__step3-actions {
            margin-left: 0;
            margin-top: 1rem;
            width: 100%;
        }
        
        .services-import__step3-actions .btn {
            width: 100%;
        }
        
        .services-import__step3-field {
            max-width: 100%;
        }
        
        .services-import__packages li {
            grid-template-columns: 1fr;
            gap: 1rem;
        }
        
        .service-item-actions {
            justify-content: flex-end;
        }
        
        .services-import__price {
            width: 100%;
            max-width: none;
        }
        
        .service-edit-form.active {
            grid-template-columns: 1fr;
        }
        
        .service-edit-checkboxes {
            flex-direction: column;
            gap: 1rem;
        }
        
        .service-save-button,
        .service-cancel-button {
            width: 100%;
            margin: 0.5rem 0;
        }
    }
    
    .highlight {
        background: rgba(37, 187, 128, 0.1);
        transition: background 0.2s ease;
    }
    
    .debug-info {
        padding: 1.5rem;
        background: var(--background-light);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        margin: 1.5rem;
        font-size: 0.875rem;
    }
    
    .services-import .fa {
font-family: 'Font Awesome 5 Free' !important;
/* If using Solid style, add: */
font-weight: 900;
}

/* Loading Animation */
@keyframes loading-pulse {
0%, 100% { opacity: 1; }
50% { opacity: 0.5; }
}

.loading {
animation: loading-pulse 1.5s infinite;
}

/* Enhanced Feature Icons */
.service-feature-icon {
width: 24px;
height: 24px;
border-radius: 6px;
display: flex;
align-items: center;
justify-content: center;
}

.icon-refill {
background: rgba(16, 185, 129, 0.1);
color: var(--success-color);
}

.icon-cancel {
background: rgba(239, 68, 68, 0.1);
color: var(--danger-color);
}

.icon-drip {
background: rgba(245, 158, 11, 0.1);
color: var(--warning-color);
}

/* Hover Effects */
.services-import__packages-price-lock {
transition: all 0.2s ease;
cursor: pointer;
}

.services-import__packages-price-lock:hover {
transform: scale(1.1);
}

.service-edit-controls {
display: flex;
justify-content: space-between;
align-items: center;
width: 100%;
margin-top: 1.5rem;
}

.checkbox-container {
display: flex;
gap: 1.5rem;
flex-wrap: nowrap;
}

.button-container {
display: flex;
gap: 0.5rem;
}

/* For mobile responsiveness */
@media (max-width: 768px) {
.service-edit-controls {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
}

.checkbox-container {
    flex-wrap: wrap;
}

.button-container {
    width: 100%;
    justify-content: flex-end;
    margin-top: 1rem;
}
}


.checkbox-wrapper {
display: flex;
align-items: center;
margin-right: 0.8rem;
}

.checkbox-wrapper input[type="checkbox"] {
margin: 0;
margin-right: 2px;
position: relative;
top: -1.3px; /* Slight adjustment to align with text/icon */
vertical-align: middle;
}

.checkbox-wrapper label {
display: flex;
align-items: center;
margin: 0;
cursor: pointer;
}

.service-feature-icon {
display: inline-flex;
align-items: center;
justify-content: center;
width: 20px;
height: 20px;
border-radius: 4px;
margin-right: 5px;
}

/* Keep your existing icon styles */
.icon-refill {
background: rgba(16, 185, 129, 0.1);
color: var(--success-color);
}

.icon-cancel {
background: rgba(239, 68, 68, 0.1);
color: var(--danger-color);
}

.icon-drip {
background: rgba(245, 158, 11, 0.1);
color: var(--warning-color);
}

/* Container for all checkboxes */
.checkbox-container {
display: flex;
flex-wrap: nowrap;
align-items: center;
}

/* Modified from previous solution */
.service-edit-controls {
display: flex;
flex-wrap: wrap;
justify-content: space-between;
align-items: center;
width: 100%;
margin-top: 1.5rem;
gap: 1rem;
}

.button-container {
display: flex;
gap: 0.5rem;
}

/* For mobile responsiveness */
@media (max-width: 768px) {
.service-edit-controls {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
}

.checkbox-container {
    flex-wrap: wrap;
}

.button-container {
    width: 100%;
    justify-content: flex-end;
    margin-top: 1rem;
}
}

.dripfeed-checkbox{

width:17px;
height:17px;
}
.refill-checkbox{

width:17px;
height:17px;
}

input[class="cancel-checkbox"]{

width:17px;
height:17px;
}


.dropdown-menu {
border:1px solid black;
}
    
</style>


<div class="services-import">
    <!-- Debug information -->
    <?php if (empty($services) || empty($apiServices) || empty($grouped)): ?>
        <div class="debug-info">
            <p><strong>Debug Information:</strong></p>
            <p>Selected services: <?php echo count($services); ?></p>
            <p>API services: <?php echo count($apiServices); ?></p>
            <p>Grouped categories: <?php echo count($grouped); ?></p>
            <p>If these numbers are 0, please go back and select services to import.</p>
        </div>
    <?php endif; ?>
    
    
    <div style="padding: 2rem; background: var(--background-light); border-bottom: 1px solid var(--border-color);">
        <div style="display: grid; grid-template-columns: auto auto auto; gap: 1.5rem; align-items: end; max-width: 800px; margin-bottom: 1.5rem;">
            <div>
                <div style="font-size: 0.875rem; font-weight: 500; color: var(--text-secondary); margin-bottom: 0.5rem;">Fixed Amount (1.00)</div>
                <input type="number" placeholder="0" id="raise-fixed" name="fixed" step="0.01" style="width: 100%; padding: 1rem; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            </div>
            <div style="font-size: 2rem; font-weight: bold; text-align: center; padding-top: 1.5rem;">+</div>
            <div>
                <div style="font-size: 0.875rem; font-weight: 500; color: var(--text-secondary); margin-bottom: 0.5rem;">Percent (%)</div>
                <input type="number" placeholder="0" id="raise-percent" name="percent" step="0.01" style="width: 100%; padding: 1rem; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
            </div>
        </div>
        <div style="max-width: 800px;">
            <button type="button" class="btn btn-default" style="padding: 0.75rem 1.5rem; border-radius: var(--radius-md); font-weight: 500; background: var(--background-light); color: var(--text-primary); border: 1px solid black; cursor: pointer;">Reset Calculations</button>
        </div>
    </div>
    
    <div class="services-import__list-wrap">
        <div class="services-import__scroll-wrap">
            <!-- Hidden inputs for category mappings -->
            <div style="display:none;">
                <?php 
                foreach ($categoryMapping as $originalCatName => $targetCatId) {
                    if (!empty($targetCatId)) {
                        echo '<input type="hidden" name="category_mapping[' . htmlspecialchars($originalCatName) . ']" value="' . htmlspecialchars($targetCatId) . '">';
                    }
                } 
                ?>
            </div>
            
            <?php
            if (empty($grouped)) {
                echo '<div style="padding: 30px; text-align: center; color: #6c757d;">
                    <p><strong>No services found to display.</strong></p>
                    <p>Please check that you have selected services to import.</p>
                </div>';
            }
            
            $categoryCount = 0;
            foreach ($grouped as $category => $categoryGroup) {
                if (empty($categoryGroup)) continue;
                
                // Determine display name for category
                $displayCategoryName = "";
                if (is_numeric($category)) {
                    $catStmt = $conn->prepare("SELECT category_name FROM categories WHERE category_id = :id");
                    $catStmt->execute(["id" => $category]);
                    $catResult = $catStmt->fetch(PDO::FETCH_ASSOC);
                    if ($catResult) {
                        $displayCategoryName = $catResult['category_name'];
                    }
                }
                if (empty($displayCategoryName)) {
                    $firstService = $categoryGroup[0];
                    foreach ($apiServices as $apiService) {
                        if ($firstService->id == $apiService->service) {
                            $displayCategoryName = $apiService->category;
                            break;
                        }
                    }
                }
                if (empty($displayCategoryName)) {
                    $displayCategoryName = "Category #{$category}";
                }
                
                $categoryCount++;
                ?>
                <span class="providerCategory" id="providerCategory-<?php echo $categoryCount; ?>">
                    <div class="services-import__category">
                        <div class="services-import__category-title">
                            <label style="font-size:19px;"><?php echo htmlspecialchars($displayCategoryName); ?></label>
                        </div>
                    </div>
                    <div class="services-import__packages">
                        <ul>
                            <?php 
                            $serviceCount = 0;
                            foreach ($categoryGroup as $serviceItem) {
                                foreach ($apiServices as $apiService) {
                                    if ($apiService->service == $serviceItem->id) { 
                                        $serviceCount++;
                                        
                                        // Check if the service has refill/cancel capabilities
                                        $hasRefill = isset($apiService->refill) && $apiService->refill == true;
                                        $hasCancel = isset($apiService->cancel) && $apiService->cancel == true;
                                        
                                        // Get the min/max values
                                        $minAmount = $apiService->min ?? 0;
                                        $maxAmount = $apiService->max ?? 0;
                                        
                                        // Get service name and description
                                        $serviceName = htmlspecialchars($apiService->name);
                                        $serviceDescription = isset($apiService->description) ? htmlspecialchars($apiService->description) : '';
                                        ?>
                                        <li id="providerService-<?php echo $apiService->service; ?>" data-category="<?php echo htmlspecialchars($category); ?>" class="service-item">
                                            <div class="service-item-info">
                                                <span style="font-size:15px;" class="service-name"><?php echo htmlspecialchars($apiService->service); ?> - <?php echo $serviceName; ?></span>
                                                <div class="service-info-row">
                                                    <span class="service-badge">Min: <?php echo $minAmount; ?> - Max: <?php echo $maxAmount; ?></span>
                                                  
                                                    <div class="service-features">
                                                        <?php if ($hasRefill): ?>
                                                            <span class="service-badge feature-refill active" style="font-size:10px;font-weight:500;">
                                                                <span class="service-feature-icon icon-refill"><i class="fa fa-refresh"></i></span>
                                                                Refill
                                                            </span>
                                                        <?php endif; ?>
                                                        
                                                        <?php if ($hasCancel): ?>
                                                            <span class="service-badge feature-cancel active" style="font-size:10px;font-weight:500;">
                                                                <span class="service-feature-icon icon-cancel"><i class="fa fa-times"></i></span>
                                                                Cancel
                                                            </span>
                                                        <?php endif; ?>
                                                        
                                                        <span class="service-badge feature-dripfeed" style="font-size:10px;font-weight:500;">
                                                            <span class="service-feature-icon icon-drip"><i class="fa fa-tint"></i></span>
                                                            Drip-feed
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="service-item-actions">
                                                <input 
                                                    id="servicePriceCal<?php echo $apiService->service; ?>" 
                                                    type="text" 
                                                    class="services-import__price" 
                                                    data-rate="<?php echo priceFormat($apiService->rate); ?>" 
                                                    data-service="<?php echo $apiService->service; ?>" 
                                                    name="servicesList[<?php echo $apiService->service; ?>][price]" 
                                                    value="<?php echo priceFormat($apiService->rate); ?>"
                                                >
                                                <div class="services-import__packages-price-lock delete" 
                                                     data-category="<?php echo $categoryCount; ?>" 
                                                     data-id="servicedelete-<?php echo $apiService->service; ?>" 
                                                     data-service="<?php echo $apiService->service; ?>">
                                                    <i class="fa fa-trash"></i>
                                                </div>
                                                <div class="services-import__packages-price-lock lock" 
                                                     data-id="servicelock-<?php echo $apiService->service; ?>" 
                                                     data-service="<?php echo $apiService->service; ?>">
                                                    <i class="fa fa-unlock"></i>
                                                </div>
                                                <button type="button" class="btn btn-secondary service-edit-button"   style="font-size:12px;font-weight:600px;min-width:50px;"
                                                        data-id="serviceedit-<?php echo $apiService->service; ?>" 
                                                        data-service="<?php echo $apiService->service; ?>">
                                                        <i class="fa fa-pencil"></i> Edit
                                                </button>
                                            </div>
                                            
                                            <!-- Edit Form (Hidden by default) -->
                                            <div class="service-edit-form" id="serviceEditForm-<?php echo $apiService->service; ?>">
                                                <div class="form-group service-edit-full-width">
                                                    <div class="service-edit-controls service-edit-full-width">
<div class="checkbox-container">
    <!-- Drip-feed checkbox -->
    <div class="checkbox-wrapper">
        <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][dripfeed]" value="0">
        <input type="checkbox" id="dripfeed-<?php echo $apiService->service; ?>" 
               class="dripfeed-checkbox"
               name="servicesList[<?php echo $apiService->service; ?>][dripfeed]" value="1">
        <label for="dripfeed-<?php echo $apiService->service; ?>">
            <span class="service-feature-icon icon-drip"><i class="fa fa-tint"></i></span>
            Drip-feed
        </label>
    </div>
    
    <?php if ($hasRefill): ?>
    <!-- Refill checkbox -->
    <div class="checkbox-wrapper">
        <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][refill]" value="0">
        <input type="checkbox" id="refill-<?php echo $apiService->service; ?>" 
               class="refill-checkbox"
               name="servicesList[<?php echo $apiService->service; ?>][refill]" value="1"
               <?php echo $hasRefill ? 'checked' : ''; ?>>
        <label for="refill-<?php echo $apiService->service; ?>">
            <span class="service-feature-icon icon-refill"><i class="fa fa-refresh"></i></span>
            Refill
        </label>
    </div>
    <?php endif; ?>
    
    <?php if ($hasCancel): ?>
    <!-- Cancel checkbox -->
    <div class="checkbox-wrapper">
        <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][cancel]" value="0">
        <input type="checkbox" id="cancel-<?php echo $apiService->service; ?>" 
               class="cancel-checkbox"
               name="servicesList[<?php echo $apiService->service; ?>][cancel]" value="1"
               <?php echo $hasCancel ? 'checked' : ''; ?>>
        <label for="cancel-<?php echo $apiService->service; ?>">
            <span class="service-feature-icon icon-cancel"><i class="fa fa-times"></i></span>
            Cancel
        </label>
    </div>
    <?php endif; ?>
</div>

<div class="button-container">
    <button type="button" class="btn btn-primary service-save-button" 
            data-service="<?php echo $apiService->service; ?>">
        <i class="fa fa-floppy-o" aria-hidden="true"></i> Save Changes
    </button>
    <button type="button" class="btn btn-secondary service-cancel-button" 
            data-service="<?php echo $apiService->service; ?>">
        Cancel
    </button>
</div>
</div>
                                                    
                                                    
                                                    
                                                    <label style="margin-top:20px;" for="name-<?php echo $apiService->service; ?>">Service Name:</label>
                                                    <input type="text" id="name-<?php echo $apiService->service; ?>" 
                                                           class="service-name-input"
                                                           name="servicesList[<?php echo $apiService->service; ?>][name]" 
                                                           value="<?php echo $serviceName; ?>">
                                                </div>
                                                
                                                <div class="form-group service-edit-full-width">
                                                    <label for="description-<?php echo $apiService->service; ?>">Description:</label>
                                                    <textarea id="description-<?php echo $apiService->service; ?>" 
                                                              class="service-description-input"
                                                              name="servicesList[<?php echo $apiService->service; ?>][description]"><?php echo $serviceDescription; ?></textarea>
                                                </div>
                                                

                                                
                                                <!-- Hidden fields to store original values -->
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][min]" value="<?php echo $minAmount; ?>">
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][max]" value="<?php echo $maxAmount; ?>">
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][service_id]" value="<?php echo $apiService->service; ?>">
                                                <input type="hidden" name="servicesList[<?php echo $apiService->service; ?>][category]" value="<?php echo htmlspecialchars($category); ?>">
                                                
                                                <!-- Hidden fields to track if editing is complete -->
                                                <input type="hidden" class="edit-completed" name="servicesList[<?php echo $apiService->service; ?>][edit_completed]" value="0">
                                                <input type="hidden" class="original-name" value="<?php echo $serviceName; ?>">
                                                <input type="hidden" class="original-description" value="<?php echo $serviceDescription; ?>">
                                                <input type="hidden" class="original-refill" value="<?php echo $hasRefill ? '1' : '0'; ?>">
                                                <input type="hidden" class="original-cancel" value="<?php echo $hasCancel ? '1' : '0'; ?>">
                                                <input type="hidden" class="original-dripfeed" value="0">
                                            </div>
                                        </li>
                                    <?php 
                                    }
                                }
                            }
                            
                            if ($serviceCount == 0) {
                                echo '<li style="padding: 15px; text-align: center; color: #6c757d;">No services found in this category.</li>';
                            }
                            ?>
                        </ul>
                    </div>
                </span>
            <?php } ?>
        </div>
    </div>
</div>

<script>
// Fixed JavaScript in import_services_last
// Fixed JavaScript in import_services_last
$(document).ready(function() {
// Format currency function
function formatCurrency(total) {
    var neg = total < 0;
    total = Math.abs(total);
    return (neg ? '-' : '') + total.toFixed(2).replace(/(\d)(?=(\d{3})+\.)/g, "$1,");
}

// Format fixed amount to remove trailing zeros after decimal
function formatFixedAmount(value) {
    // First ensure we have at most 4 decimal places
    let formattedValue = parseFloat(parseFloat(value).toFixed(4));
    return formattedValue.toString();
}

// Sum function for an array of numbers
function sum(input) {
    if (!Array.isArray(input)) return 0;
    return input.reduce(function(total, num) {
        var n = parseFloat(num);
        return !isNaN(n) ? total + n : total;
    }, 0);
}

// Prevent decimal input in percent field
$("#raise-percent").on("keypress", function(e) {
    // Prevent decimal point (.) from being entered
    if (e.key === '.') {
        e.preventDefault();
        return false;
    }
});

// Additional validation to ensure only integers in percent field
$("#raise-percent").on("input", function() {
    // Remove any non-digit characters
    let value = $(this).val().replace(/[^\d]/g, '');
    // Update the field with digits only
    $(this).val(value);
});

// Charge service function with visual feedback
function chargeService() {
    var add_fixed = parseFloat($("#raise-fixed").val()) || 0;
    var add_percent = parseInt($("#raise-percent").val()) || 0;
    
    $(".services-import__price").each(function() {
        if (!$(this).prop("readonly")) {
            var rate_string = ($(this).attr("data-rate") || "0").replace(/,/g, "");
            var rate = parseFloat(rate_string) || 0;
            var service = $(this).attr("data-service");
            var total = sum([rate, (rate * add_percent / 100), add_fixed]);
            
            // Store the original rate and applied increases for later retrieval
            $(this).attr("data-original-rate", rate);
            $(this).attr("data-applied-percent", add_percent);
            $(this).attr("data-applied-fixed", add_fixed);
            
            var $input = $("#servicePriceCal" + service);
            $input.val(formatCurrency(total));
            $input.addClass("highlight");
            
            setTimeout(function() {
                $input.removeClass("highlight");
            }, 1000);
        }
    });
}

// Validation for Fixed Amount input (max 4 decimal places)
$("#raise-fixed").on("change", function() {
    let value = parseFloat($(this).val()) || 0;
    
    // Format to max 4 decimal places and remove trailing zeros
    let formattedValue = formatFixedAmount(value);
    
    // Set the formatted value back to the input
    $(this).val(formattedValue);
    
    // Update prices with the new value
    chargeService();
});

// Validation for Percent input (integers only)
$("#raise-percent").on("change", function() {
    let value = parseInt($(this).val()) || 0;
    $(this).val(value);
    
    // Update prices with the new value
    chargeService();
});

// Delete service
$("[data-id^='servicedelete-']").click(function() {
    var id = $(this).attr("data-service");
    var category = $(this).attr("data-category");
    $("#providerService-" + id).remove();
    
    if ($("#providerCategory-" + category + " .services-import__packages ul li").length === 0) {
        $("#providerCategory-" + category).remove();
    }
});

// Lock service price
$("[data-id^='servicelock-']").click(function() {
    var service_id = $(this).attr("data-service");
    var $input = $("#servicePriceCal" + service_id);
    var $icon = $(this).find("i");
    
    if ($input.prop("readonly")) {
        $input.prop("readonly", false);
        $icon.removeClass("fa-lock").addClass("fa-unlock");
        $(this).removeClass('locked');
    } else {
        $input.prop("readonly", true);
        $icon.removeClass("fa-unlock").addClass("fa-lock");
        $(this).addClass('locked');
    }
});

// Edit Service Details
$("[data-id^='serviceedit-']").click(function() {
    var service_id = $(this).attr("data-service");
    var $form = $("#serviceEditForm-" + service_id);
    var $button = $(this);
    
    $form.addClass("active");
    $button.html('<i class="fa fa-pencil"></i> Editing...');
    
    if ($form.find(".edit-completed").val() === "0") {
        var originalName = $form.find(".original-name").val();
        var originalDesc = $form.find(".original-description").val();
        var originalRefill = $form.find(".original-refill").val() === "1";
        var originalCancel = $form.find(".original-cancel").val() === "1";
        var originalDripfeed = $form.find(".original-dripfeed").val() === "1";
        
        $form.find(".service-name-input").val(originalName);
        $form.find(".service-description-input").val(originalDesc);
        
        if ($form.find(".refill-checkbox").length) {
            $form.find(".refill-checkbox").prop("checked", originalRefill);
        }
        
        if ($form.find(".cancel-checkbox").length) {
            $form.find(".cancel-checkbox").prop("checked", originalCancel);
        }
        
        $form.find(".dripfeed-checkbox").prop("checked", originalDripfeed);
    }
});

// Save edited service
$(".service-save-button").click(function() {
    var service_id = $(this).data("service");
    var $form = $("#serviceEditForm-" + service_id);
    var $serviceItem = $("#providerService-" + service_id);
    
    var editedName = $form.find(".service-name-input").val();
    var editedDesc = $form.find(".service-description-input").val();
    var editedDripfeed = $form.find(".dripfeed-checkbox").is(":checked");
    var editedRefill = $form.find(".refill-checkbox").length ? $form.find(".refill-checkbox").is(":checked") : false;
    var editedCancel = $form.find(".cancel-checkbox").length ? $form.find(".cancel-checkbox").is(":checked") : false;
    
    var serviceIdText = $serviceItem.find(".service-name").text().split(" - ")[0];
    $serviceItem.find(".service-name").text(serviceIdText + " - " + editedName);
    
    $serviceItem.find(".feature-refill").toggleClass("active", editedRefill);
    $serviceItem.find(".feature-cancel").toggleClass("active", editedCancel);
    $serviceItem.find(".feature-dripfeed").toggleClass("active", editedDripfeed);
    
    $form.find(".edit-completed").val("1");
    
    $form.find(".original-name").val(editedName);
    $form.find(".original-description").val(editedDesc);
    $form.find(".original-refill").val(editedRefill ? "1" : "0");
    $form.find(".original-cancel").val(editedCancel ? "1" : "0");
    $form.find(".original-dripfeed").val(editedDripfeed ? "1" : "0");
    
    $form.removeClass("active");
    $serviceItem.find(".service-edit-button").html('<i class="fa fa-pencil"></i> Edit');
});

// Cancel editing
$(".service-cancel-button").click(function() {
    var service_id = $(this).data("service");
    var $form = $("#serviceEditForm-" + service_id);
    var $serviceItem = $("#providerService-" + service_id);
    $form.removeClass("active");
    $serviceItem.find(".service-edit-button").html('<i class="fa fa-pencil"></i> Edit');
});

// Reset calculations with visual feedback
$(".btn.btn-default").click(function() {
    $("#raise-fixed").val("");
    $("#raise-percent").val("");
    
    $(".services-import__price").each(function() {
        if (!$(this).prop("readonly")) {
            var rate = ($(this).attr("data-rate") || "0").replace(/,/g, "");
            var service = $(this).attr("data-service");
            var $input = $("#servicePriceCal" + service);
            
            // Clear the applied increases
            $(this).attr("data-applied-percent", "0");
            $(this).attr("data-applied-fixed", "0");
            
            $input.val(formatCurrency(parseFloat(rate)));
            $input.addClass("highlight");
            
            setTimeout(function() {
                $input.removeClass("highlight");
            }, 1000);
        }
    });
});

// Real-time calculation
$("#raise-fixed, #raise-percent").on("input", function() {
    chargeService();
});

// Form submission handler - IMPROVED for large imports
$("form").on("submit", function(e) {
    // Close any open edit forms without saving
    $(".service-edit-form.active").each(function() {
        var service_id = $(this).attr("id").replace("serviceEditForm-", "");
        var $editButton = $("[data-id='serviceedit-" + service_id + "']");
        var $form = $(this);
        
        if ($form.find(".edit-completed").val() === "0") {
            var originalName = $form.find(".original-name").val();
            var originalDesc = $form.find(".original-description").val();
            var originalRefill = $form.find(".original-refill").val() === "1";
            var originalCancel = $form.find(".original-cancel").val() === "1";
            var originalDripfeed = $form.find(".original-dripfeed").val() === "1";
            
            $form.find(".service-name-input").val(originalName);
            $form.find(".service-description-input").val(originalDesc);
            
            if ($form.find(".refill-checkbox").length) {
                $form.find(".refill-checkbox").prop("checked", originalRefill);
            }
            
            if ($form.find(".cancel-checkbox").length) {
                $form.find(".cancel-checkbox").prop("checked", originalCancel);
            }
            
            $form.find(".dripfeed-checkbox").prop("checked", originalDripfeed);
        }
        
        $form.removeClass("active");
        $editButton.html('<i class="fa fa-pencil"></i> Edit');
    });
    
    // Build compact services data object
    var servicesData = {};
    var serviceCount = 0;
    
    $('.service-item').each(function() {
        var serviceId = $(this).attr('id').replace('providerService-', '');
        if (!serviceId) return;
        serviceCount++;

        var serviceDataObject = {};
        
        // Only collect essential fields to minimize payload size
        var $priceInput = $("#servicePriceCal" + serviceId);
        if ($priceInput.length > 0) {
            var price = parseFloat($priceInput.val().replace(/,/g, ''));
            if (!isNaN(price)) {
                serviceDataObject['price'] = price.toFixed(2);
            }
        }
        
        // Get name (only if edited)
        var $nameInput = $('[name="servicesList[' + serviceId + '][name]"]');
        if ($nameInput.length) {
            serviceDataObject['name'] = $nameInput.val();
        }
        
        // Get description (only if edited)
        var $descInput = $('[name="servicesList[' + serviceId + '][description]"]');
        if ($descInput.length) {
            serviceDataObject['description'] = $descInput.val();
        }
        
        // Get checkbox values (compact: only if checked)
        var $dripfeed = $('[name="servicesList[' + serviceId + '][dripfeed]"]:checked');
        if ($dripfeed.length && $dripfeed.val() === "1") {
            serviceDataObject['dripfeed'] = "1";
        }
        
        var $refill = $('[name="servicesList[' + serviceId + '][refill]"]:checked');
        if ($refill.length && $refill.val() === "1") {
            serviceDataObject['refill'] = "1";
        }
        
        var $cancel = $('[name="servicesList[' + serviceId + '][cancel]"]:checked');
        if ($cancel.length && $cancel.val() === "1") {
            serviceDataObject['cancel'] = "1";
        }
        
        // Get category
        var $categoryInput = $('[name="servicesList[' + serviceId + '][category]"]');
        if ($categoryInput.length) {
            serviceDataObject['category'] = $categoryInput.val();
        }
        
        // Get min/max
        var $minInput = $('[name="servicesList[' + serviceId + '][min]"]');
        if ($minInput.length) {
            serviceDataObject['min'] = $minInput.val();
        }
        
        var $maxInput = $('[name="servicesList[' + serviceId + '][max]"]');
        if ($maxInput.length) {
            serviceDataObject['max'] = $maxInput.val();
        }
        
        servicesData[serviceId] = serviceDataObject;
    });

    // Remove all individual servicesList inputs to reduce POST size
    $(this).find('[name^="servicesList"]').remove();

    // Add single JSON field with all services data
    $('<input>').attr({
        type: 'hidden',
        name: 'services_data_json',
        value: JSON.stringify(servicesData)
    }).appendTo(this);
    
    // Format and clean the values before adding to hidden fields
    var fixedAmount = formatFixedAmount($("#raise-fixed").val() || "0");
    var percentValue = parseInt($("#raise-percent").val() || "0");
    
    // Create hidden fields for the global percentage and fixed amount
    $('<input>').attr({
        type: 'hidden',
        name: 'global_percent',
        value: percentValue
    }).appendTo(this);
    
    $('<input>').attr({
        type: 'hidden',
        name: 'global_fixed',
        value: fixedAmount
    }).appendTo(this);
    
    // Add service count for debugging
    $('<input>').attr({
        type: 'hidden',
        name: 'expected_service_count',
        value: serviceCount
    }).appendTo(this);
    
    // Log for debugging (can be removed in production)
    console.log('[Import] Submitting ' + serviceCount + ' services');
    console.log('[Import] JSON payload size: ' + JSON.stringify(servicesData).length + ' bytes');
    
    return true;
});
});
</script>
<?php
