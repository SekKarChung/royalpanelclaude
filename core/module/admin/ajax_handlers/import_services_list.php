<?php
require_once __DIR__ . '/../../../lib/provider_api_cache.php';

$provider_id = (int) ($_POST["provider"] ?? 0);
$category_id = isset($_POST["category"]) ? $_POST["category"] : 0;
// Server-side pagination and filtering params
$search = isset($_POST["search"]) ? trim((string)$_POST["search"]) : '';
$page = isset($_POST["page"]) ? max(1, (int)$_POST["page"]) : 1;
$perPage = 100;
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
$availableCategoryNames = [];
foreach ($availableCategories as $availableCategory) {
    $availableCategoryNames[(string) $availableCategory['category_name']] = true;
}

if ($provider["api_type"] == 1) {
    // 1. Get all services already imported for this provider.
    $stmt = $conn->prepare("SELECT api_service FROM services WHERE service_api = :provider_id");
    $stmt->execute(["provider_id" => $provider_id]);
    // Build an array of service IDs already imported (as strings for safe comparison)
    $existingServices = array_fill_keys(
        array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)),
        true
    );

    // 2. Get services from API.
    try {
        $services = providerApiCachedAction(
            $smmapi,
            $provider,
            'services',
            180,
            (int) ($_POST['fresh'] ?? 0) === 1
        );

        if (!$services) {
            throw new Exception("No services returned from provider API");
        }

        if (is_object($services) && isset($services->error)) {
            throw new Exception($services->error);
        }

        if (is_array($services) && isset($services['error'])) {
            throw new Exception($services['error']);
        }
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error fetching services from provider: ' . htmlspecialchars($e->getMessage()) . '</div>';
        return;
    }

    if ($services) {
        if (!is_array($services)) {
            echo '<div class="alert alert-danger">Invalid services list structure returned from provider.</div>';
            return;
        }
        $services = array_values(providerServicesIndex($services));

        // 3. Group services by category.
        $groupedServices = [];
        $allCategories = [];

        foreach ($services as $service) {
            $cat = isset($service->category) ? $service->category : 'Uncategorized';
            $allCategories[$cat] = true;

            if (!isset($groupedServices[$cat])) {
                $groupedServices[$cat] = [];
            }
            $groupedServices[$cat][] = $service;
        }

        // ---- server-side filtering
        $searchLower = mb_strtolower($search);
        if ($searchLower !== '') {
            foreach ($groupedServices as $catName => &$catServices) {
                $catServices = array_filter($catServices, function ($svc) use ($searchLower) {
                    $idMatch = mb_strpos((string)$svc->service, $searchLower) !== false;
                    $nameMatch = mb_strpos(mb_strtolower((string)($svc->name ?? '')), $searchLower) !== false;
                    return $idMatch || $nameMatch;
                });
                if (empty($catServices)) {
                    unset($groupedServices[$catName]);
                }
            }
            unset($catServices);
            // Update allCategories to reflect filtered state
            $allCategories = [];
            foreach ($groupedServices as $cat => $svcs) {
                $allCategories[$cat] = true;
            }
        }

        // ---- server-side pagination
        $totalServiceCount = 0;
        foreach ($groupedServices as $catServices) {
            $totalServiceCount += count($catServices);
        }
        $totalPages = max(1, (int)ceil($totalServiceCount / $perPage));
        $page = min($page, $totalPages);

        if ($totalServiceCount > $perPage) {
            $offset = ($page - 1) * $perPage;
            $sliced = [];
            $accum = 0;
            foreach ($groupedServices as $catName => $catServices) {
                $catCount = count($catServices);
                $catEnd = $accum + $catCount;
                if ($catEnd > $offset && $accum < $offset + $perPage) {
                    $startSlice = max(0, $offset - $accum);
                    $length = min($catCount - $startSlice, $perPage - ($accum + $startSlice - $offset));
                    $slice = array_slice($catServices, $startSlice, $length);
                    if (!empty($slice)) {
                        $sliced[$catName] = $slice;
                    }
                }
                $accum = $catEnd;
            }
            $groupedServices = $sliced;
        }

        // Check which categories don't exist in the database
        $newCategories = [];
        foreach (array_keys($allCategories) as $apiCategoryName) {
            if (!isset($availableCategoryNames[$apiCategoryName])) {
                $newCategories[$apiCategoryName] = true;
            }
        }

        // 4. Output the search box, toggle for existing services, and categorized service list.
?>
<style>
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
  --shadow-sm: 0 1px 3px rgba(0,0,0,0.05);
  --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.05);
}

#modalDiv .modal-content {
  font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
  line-height: 1.6;
  background: #f9f9f9;
  color: #333;
}

#modalDiv .modal-dialog {
  width: 90% !important;
  max-width: 1200px !important;
  margin: 30px auto;
}

@media (max-width: 991px) {
  #modalDiv .modal-dialog {
    width: 95% !important;
    margin: 10px auto;
  }
}

/* Search input improvements */
.search-container {
  position: relative;
  margin-bottom: 1.5rem;
}
.search-icon {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--text-secondary);
  font-size: 14px;
}
#searchServices {
  width: 100%;
  padding: 10px 14px 10px 38px !important;
  font-size: 14px;
  border: 1px solid var(--border-color);
  border-radius: var(--radius-md);
  outline: none;
  transition: all 0.2s ease;
  background: #fff;
  box-sizing: border-box;
  height: auto;
}
#searchServices:focus {
  border-color: var(--primary-color);
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

/* Header Bar for selection and actions */
.import-list-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.5rem;
  background: var(--background-light);
  padding: 12px 20px;
  border-radius: var(--radius-md);
  border: 1px solid var(--border-color);
}
.selected-badge-wrapper {
  display: flex;
  align-items: center;
  gap: 8px;
}
.selected-text {
  font-size: 13.0px;
  font-weight: 600;
  color: var(--text-secondary);
}
.selected-count-pill {
  background: var(--primary-color);
  color: #fff;
  padding: 2px 10px;
  border-radius: 12px;
  font-size: 12px;
  font-weight: 700;
}
.select-all-wrapper {
  display: flex;
  align-items: center;
  gap: 8px;
}
.select-all-wrapper label {
  font-size: 13.0px;
  font-weight: 600;
  color: var(--text-primary);
  cursor: pointer;
  margin-bottom: 0;
}
.custom-checkbox {
  width: 16px;
  height: 16px;
  border-radius: 4px;
  cursor: pointer;
}

/* Toggle button for existing services */
#toggleExistingContainer {
  margin-bottom: 15px;
  font-size: 14px;
}
#toggleExistingBtn {
  cursor: pointer;
  color: var(--primary-color);
  text-decoration: none;
}
#toggleExistingBtn:hover {
  text-decoration: underline;
}

/* Category card styling */
#servicesContainer .category-group {
  margin-bottom: 20px;
  border-radius: var(--radius-lg);
  overflow: hidden;
  background: #fff;
  border: 1px solid var(--border-color);
  box-shadow: var(--shadow-sm);
  transition: all 0.2s ease;
}
#servicesContainer .category-group:hover {
  box-shadow: var(--shadow-md);
}

/* Category header styling */
#servicesContainer .category-header {
  background: #fff;
  color: var(--text-primary);
  padding: 16px 20px;
  cursor: pointer;
  display: flex;
  flex-direction: column;
  gap: 12px;
  align-items: stretch;
  border-bottom: 1px solid var(--border-color);
}

.category-header-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  width: 100%;
}

.category-header-bottom {
  display: flex;
  justify-content: flex-start;
  align-items: center;
  padding-left: 28px;
}

@media (max-width: 768px) {
  .category-header-bottom {
    padding-left: 0;
  }
}

/* If all services exist, override header background */
#servicesContainer .category-header.all-existing-header {
  background: #f8fafc;
  color: var(--text-secondary);
}

.category-title-wrapper {
  display: flex;
  align-items: center;
  gap: 12px;
}
.category-name {
  font-weight: 700;
  font-size: 15px;
}

.toggle-text {
  font-size: 13px;
  color: var(--text-secondary);
  font-weight: 500;
}

/* Category assignment styles */
.category-assignment {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--background-light);
  padding: 6px 12px;
  border-radius: var(--radius-md);
  font-size: 13px;
  border: 1px solid var(--border-color);
}
.category-assignment-label {
  font-weight: 600;
  color: var(--text-secondary);
}
.category-selected {
  font-weight: 700;
  color: var(--primary-color);
  background: rgba(59, 130, 246, 0.08);
  padding: 2px 8px;
  border-radius: 4px;
}
.category-change-btn {
  background: #fff;
  color: var(--text-secondary);
  border: 1px solid var(--border-color);
  padding: 3px 8px;
  border-radius: 4px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}
.category-change-btn:hover {
  background: var(--primary-color);
  color: #fff;
  border-color: var(--primary-color);
}
.category-save-btn {
  background: var(--success-color);
  color: #fff;
  border: none;
  padding: 3px 8px;
  border-radius: 4px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}
.category-dropdown {
  padding: 3px 8px;
  border-radius: 4px;
  border: 1px solid var(--border-color);
  color: var(--text-primary);
  font-size: 12px;
  background: #fff;
  outline: none;
}

/* Table styling improvements */
#servicesContainer .category-services {
  display: none;
}
#servicesContainer .category-table {
  width: 100%;
  margin: 0;
  border-collapse: collapse;
}
#servicesContainer .category-table th,
#servicesContainer .category-table td {
  padding: 14px 20px;
  border-bottom: 1px solid var(--border-color);
  vertical-align: middle;
  text-align: left;
}
#servicesContainer .category-table th {
  background: var(--background-light);
  color: var(--text-secondary);
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  border-bottom: 1px solid var(--border-color);
}

.selectService, .selectCategory {
  width: 16px;
  height: 16px;
  border-radius: 4px;
  margin-right: 6px;
  cursor: pointer;
}

/* Service Row design */
.service-row {
  transition: all 0.2s ease;
}
.service-row:hover {
  background-color: rgba(248, 250, 252, 0.5);
}
.service-row.text-muted {
  background-color: #fcfcfc;
  opacity: 0.75;
}

.service-item {
  display: flex;
  align-items: center;
  gap: 12px;
}
.service-item input.selectService {
  flex-shrink: 0;
  margin: 0;
}
.service-text {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.service-id-badge {
  background: #f1f5f9;
  color: var(--text-secondary);
  padding: 2px 6px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 700;
  margin-right: 6px;
}
.service-name-text {
  font-weight: 600;
  color: var(--text-primary);
}
.service-badge-exists {
  background: #e2e8f0;
  color: var(--text-secondary);
  font-size: 11px;
  padding: 2px 6px;
  border-radius: 4px;
  font-weight: 600;
  margin-left: 8px;
}

/* Service box styling for refill and cancel options */
.service-options {
  display: flex;
  gap: 6px;
}
.service-box {
  padding: 2px 8px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.service-refill {
  background-color: rgba(16, 185, 129, 0.08);
  color: var(--success-color);
  border: 1px solid rgba(16, 185, 129, 0.15);
}
.service-cancel {
  background-color: rgba(239, 68, 68, 0.08);
  color: var(--danger-color);
  border: 1px solid rgba(239, 68, 68, 0.15);
}

/* Responsive improvements */
@media (max-width: 768px) {
  #servicesContainer .category-header,
  #servicesContainer .category-table th,
  #servicesContainer .category-table td {
    font-size: 13px;
    padding: 12px;
  }
  .category-assignment {
    flex-direction: column;
    align-items: flex-start;
  }
  .category-change-btn, .category-save-btn {
    margin-top: 5px;
  }
}

.dropdown-menu {
  border: 1px solid var(--border-color);
  box-shadow: var(--shadow-md);
  border-radius: var(--radius-md);
}
</style>

<!-- Font Awesome loaded by parent modal -->

<!-- Search input field. -->
<div class="search-container">
  <i class="fa fa-search search-icon"></i>
  <input type="text" id="searchServices" placeholder="Search services by name or ID...">
</div>

<!-- Header Bar for selection and actions -->
<div class="import-list-header">
  <div class="selected-badge-wrapper">
    <span class="selected-text">Selected Services:</span>
    <span id="selectedCount" class="selected-count-pill">0</span>
  </div>
  <div class="select-all-wrapper">
    <button type="button" class="btn btn-default btn-sm" id="refreshProviderServices" title="Fetch the latest catalogue from this provider">
      <i class="fa fa-refresh"></i> Refresh provider
    </button>
    <input type="checkbox" id="selectAllCategories" class="custom-checkbox">
    <label for="selectAllCategories">Select All Categories</label>
  </div>
</div>

<div id="servicesContainer">
<?php
foreach ($groupedServices as $categoryName => $categoryServices) {
    $count = count($categoryServices);
    // Category names are provider-controlled and can normalize to the same value
    // (for example, "A-B" and "AB").  A stable hash keeps DOM IDs unique.
    $categoryId = 'cat-' . substr(hash('sha256', $categoryName), 0, 16);

    // Check if this is a new category
    $isNewCategory = isset($newCategories[$categoryName]);

    // Normalize service IDs.
    $categoryServiceIds = array_map(function($service) {
        return (string)$service->service;
    }, $categoryServices);

    // Count existing services.
    $existingCount = 0;
    foreach ($categoryServiceIds as $serviceId) {
        if (isset($existingServices[$serviceId])) {
            $existingCount++;
        }
    }
    $allExisting = ($existingCount == $count);

    // Set header class conditionally.
    $headerClass = "category-header";
    if ($allExisting) {
        $headerClass .= " all-existing-header";
    }
    ?>
    <div class="category-group" id="<?php echo $categoryId; ?>" data-total="<?php echo $count; ?>" data-existing="<?php echo $existingCount; ?>">
      <div class="<?php echo $headerClass; ?>" data-catname="<?php echo htmlspecialchars($categoryName); ?>">
        <!-- Row 1: Category Name (Left) and Show Services Toggle (Right) -->
        <div class="category-header-top">
          <div class="category-title-wrapper">
            <?php if ($allExisting): ?>
              <input type="checkbox" class="selectCategory" data-category="<?php echo htmlspecialchars($categoryName); ?>" disabled>
              <span class="category-name"><?php echo htmlspecialchars($categoryName); ?></span>
              <span class="badge badge-secondary" style="font-size: 11px; padding: 2px 6px;">All exist</span>
            <?php else: ?>
              <input type="checkbox" class="selectCategory" data-category="<?php echo htmlspecialchars($categoryName); ?>">
              <span class="category-name"><?php echo htmlspecialchars($categoryName); ?></span>
              <span class="badge badge-primary" style="font-size: 11px; padding: 2px 6px; background: var(--primary-color);"><?php echo ($count - $existingCount); ?> new</span>
            <?php endif; ?>
          </div>

          <span class="toggle-text">Show services (<?php echo $count; ?>) <i class="fa-solid fa-caret-down"></i></span>
        </div>

        <!-- Row 2: Category assignment section (Below the title) -->
        <div class="category-header-bottom">
          <div class="category-assignment" id="assignment-<?php echo $categoryId; ?>">
            <span class="category-assignment-label">Assigned to:</span>
            <?php $displayValue = $isNewCategory ? $categoryName : $categoryName; ?>
            <span class="category-selected" id="selected-<?php echo $categoryId; ?>"><?php echo htmlspecialchars($displayValue); ?></span>

            <!-- Change button -->
            <button class="category-change-btn" data-category="<?php echo htmlspecialchars($categoryName); ?>" data-categoryid="<?php echo $categoryId; ?>">
              <i class="fa fa-pencil"></i> Change
            </button>

            <!-- Hidden dropdown (shown when Change is clicked) -->
            <select class="category-dropdown" id="dropdown-<?php echo $categoryId; ?>" style="display: none;" data-original="<?php echo htmlspecialchars($categoryName); ?>">
              <?php if ($isNewCategory): ?>
                <option value="<?php echo htmlspecialchars($categoryName); ?>" class="create-new-option"><?php echo htmlspecialchars($categoryName); ?> (Default)</option>
              <?php else: ?>
                <option value="<?php echo htmlspecialchars($categoryName); ?>"><?php echo htmlspecialchars($categoryName); ?> (Default)</option>
              <?php endif; ?>

              <?php foreach ($availableCategories as $category): ?>
                <option value="<?php echo $category['category_id']; ?>"><?php echo htmlspecialchars($category['category_name']); ?></option>
              <?php endforeach; ?>
            </select>

            <!-- Save button (hidden by default) -->
            <button class="category-save-btn" id="save-<?php echo $categoryId; ?>" style="display: none;">Save</button>

            <!-- Hidden input to store the category mapping. -->
            <input type="hidden" name="category_mapping[<?php echo htmlspecialchars($categoryName); ?>]" id="mapping-<?php echo $categoryId; ?>" value="">
          </div>
        </div>
      </div>

      <!-- Category services container. -->
      <div class="category-services">
        <table class="table category-table">
          <thead>
            <tr>
              <th>Services</th>
              <th style="width: 120px; text-align: right; padding-right: 24px;">Rate</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categoryServices as $service):
              $isExisting = isset($existingServices[(string)$service->service]);
              $disabled = $isExisting ? ' disabled' : '';
              $disabledClass = $isExisting ? ' text-muted' : '';
              $sid = htmlspecialchars($service->service);
            ?>
              <tr class="service-row<?php echo $disabledClass; ?>">
                <td>
                  <div class="service-item">
                    <input type="checkbox" class="selectService service-check" name="services[]"
                           data-provider="<?php echo $provider_id; ?>"
                           data-category="<?php echo htmlspecialchars($categoryName); ?>"
                           data-existing="<?php echo ($isExisting ? '1' : '0'); ?>"
                           data-id="<?php echo $sid; ?>"
                           value="<?php echo $sid; ?>"<?php echo $disabled; ?>>

                    <input type="hidden" name="service_category[<?php echo $sid; ?>]" value="<?php echo htmlspecialchars($category_id); ?>" />

                    <div class="service-text">
                      <div class="service-name">
                        <span class="service-id-badge"><?php echo $sid; ?></span>
                        <span class="service-name-text"><?php echo htmlspecialchars($service->name); ?></span>
                        <?php if ($isExisting): ?>
                          <span class="service-badge-exists">Already exists</span>
                        <?php endif; ?>
                      </div>

                      <div class="service-options">
                        <?php if (!empty($service->refill)): ?>
                          <span class="service-box service-refill"><i class="fa-solid fa-recycle"></i> Refill</span>
                        <?php endif; ?>
                        <?php if (!empty($service->cancel)): ?>
                          <span class="service-box service-cancel"><i class="fa-solid fa-ban"></i> Cancel</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </td>
                <td style="text-align: right; font-weight: 600; padding-right: 24px; color: var(--text-primary);">
                  <?php echo priceFormat($service->rate); ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
<?php
}
?>
</div>

<?php if ($totalPages > 1): ?>
<div class="import-pagination" style="display:flex;align-items:center;justify-content:center;gap:10px;padding:16px 20px;background:#fff;border-top:1px solid var(--border-color);margin-top:8px;">
    <button type="button" class="btn btn-sm btn-default page-btn" data-page="1" <?php echo $page <= 1 ? 'disabled' : ''; ?>><i class="fa-solid fa-angles-left"></i></button>
    <button type="button" class="btn btn-sm btn-default page-btn" data-page="<?php echo $page - 1; ?>" <?php echo $page <= 1 ? 'disabled' : ''; ?>><i class="fa-solid fa-angle-left"></i></button>
    <span style="font-size:13px;font-weight:600;color:var(--text-secondary);padding:0 10px;">
        Page <strong style="color:var(--text-primary);"><?php echo $page; ?></strong> of <strong><?php echo $totalPages; ?></strong>
        (<?php echo $totalServiceCount; ?> services<?php echo $search !== '' ? ' matching' : ''; ?>)
    </span>
    <button type="button" class="btn btn-sm btn-default page-btn" data-page="<?php echo $page + 1; ?>" <?php echo $page >= $totalPages ? 'disabled' : ''; ?>><i class="fa-solid fa-angle-right"></i></button>
    <button type="button" class="btn btn-sm btn-default page-btn" data-page="<?php echo $totalPages; ?>" <?php echo $page >= $totalPages ? 'disabled' : ''; ?>><i class="fa-solid fa-angles-right"></i></button>
</div>
<?php endif; ?>

<input type="hidden" name="category" value="<?php echo $category_id; ?>">
<input type="hidden" id="new_categories" name="new_categories" value="<?php echo htmlspecialchars(json_encode($newCategories)); ?>">
<input type="hidden" id="import_current_page" value="<?php echo $page; ?>">
<input type="hidden" id="import_total_pages" value="<?php echo $totalPages; ?>">

        <!-- Legacy Step 2 script intentionally disabled. The parent import modal owns
             selection, pagination and category mapping state so it survives refreshes.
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
$('.category-header-bottom, .category-assignment, .category-assignment *, .category-change-btn, .category-save-btn, .category-dropdown').click(function(e) {
    e.stopPropagation();
});

updateSelectedCount();
updateSelectAllCategoriesCheckboxState();

// ---- pagination: reload Step 2 content with new page/search params
$('.page-btn').on('click', function() {
    var btn = $(this);
    if (btn.prop('disabled')) return;
    var newPage = parseInt(btn.data('page')) || 1;
    var searchVal = $('#searchServices').val() || '';
    // Re-trigger Step 2 load via the parent modal's loadStep2 function
    if (typeof window.parent !== 'undefined' && window.parent.loadStep2) {
        window.parent.loadStep2(newPage, searchVal);
    }
});

// Wire search to trigger page-1 reload on Enter/change with debounce
(function(){
    var searchTimer = null;
    var lastSearch = '';
    $('#searchServices').off('keyup.importSearch').on('keyup.importSearch', function() {
        var val = $.trim($(this).val() || '');
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function() {
            if (val !== lastSearch) {
                lastSearch = val;
                if (typeof window.parent !== 'undefined' && window.parent.loadStep2) {
                    window.parent.loadStep2(1, val);
                }
            }
        }, 400);
    });
})();
});
        -->

        <?php
    } else {
        echo '<div class="alert alert-danger">Failed to retrieve services from provider API. Please check your connection and try again later.</div>';
    }
} else {
    echo '<div class="alert alert-warning">This provider type is not supported for importing services.</div>';
}
