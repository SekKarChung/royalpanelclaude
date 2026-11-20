<?php
//Services.php (View)
$success = $success ?? false;
$error = $error ?? false;
?>


<?php include 'header.php';

?>

<style>
/* ===== CLEAN & TIDY SERVICES TABLE ===== */

/* Category icon styling */
.category-icon {
  display: inline-block;
  vertical-align: middle;
  margin-right: 8px;
  line-height: 1;
}
.category-icon i {
  font-size: 16px;
  color: #666;
}
.category-icon img {
  border-radius: 3px;
}

/* Main table layout and structure */
.service-block__header,
.service-block__packages {
  width: 100%;
  border-collapse: separate !important;
  border-spacing: 0;
  table-layout: fixed;
}

/* Table header styling */
.service-block__header thead th {
  border-bottom: 2px solid #ddd;
  white-space: nowrap;
  vertical-align: middle;
  font-weight: 600;
  padding: 8px 4px;
  background-color: #f8f9fa;
  position: sticky;
  top: 0;
  z-index: 10;
  font-size: 11px;
}

/* Constrain filter buttons to prevent overlap */
.service-block__header thead th .btn {
    font-size: 13px !important;
    padding: 2px 6px !important;
    width: auto;
    /* Removed max-width and ellipsis to ensure full text display */
    overflow: visible;
    text-overflow: clip;
    white-space: nowrap;
}
.service-block__header thead th .filter-wrapper {
    width: auto;
    display: inline-block;
    max-width: 100%;
    vertical-align: middle;
}

/* Specific smaller font size for ID, Price, Min, Max headers */
.service-block__header thead th.service-block__id,
.service-block__header thead th.service-block__rate,
.service-block__header thead th.service-block__minorder {
    font-size: 13px !important;
    padding: 8px 4px; /* Ensure compact padding */
}

.filter-wrapper {
    position: relative;
    display: inline-block;
}

.filter-wrapper .dropdown-menu {
    padding: 10px;
    min-width: 200px;
}

#provider-search {
    margin-bottom: 10px;
}

.input-group-btn > .btn{
    width:150px;
    height:33px;
}
input#priceService{
     height:33px;
}

.input-group-btn .dropdown-menu {
    min-width: 150px;
}

.input-group-btn .btn-default:focus,
.input-group-btn .btn-default:active,
.input-group-btn .open > .dropdown-toggle.btn-default {
    background-color: #fff !important;
    border-color: #ccc !important;
    box-shadow: none !important;
}

.filter-wrapper.open {
    z-index: 100;
}

.service-block__header thead th {
    overflow: visible;
}th.th-dropdown-open {
    z-index: 60 !important;
}

/* Table body styling */
.service-block__packages td {
  padding: 10px 8px;
  vertical-align: middle;
  border-bottom: 1px solid #eee;
}

/* ===== COLUMN WIDTHS & ALIGNMENT ===== */

/* Checkbox column - center aligned */
.service-block__checker,
.service-block__packages .service-block__checker {
  width: 50px;
  text-align: center !important;
  padding: 12px 8px !important;
}
div.checkAll-holder{
     width:30px;
    height:30px;
}

input[id="checkAll"]
{
    width:18px;
    height:18px;
}

ul.action-list{
    height:30px;
}

.service-block__checkbox {
  display: flex;
  justify-content: flex-start; /* Aligns handle to the left */
  align-items: center;
  padding-left: 7px; /* Adjust for alignment with category handle */
}

/* ID column - center aligned */
.service-block__id,
.service-block__packages .service-block__id {
  width: 60px !important;
  min-width: 60px !important;
  text-align: center !important;
  font-weight: 500;
  color: #666;
}

thead .service-block__id{
    text-align: left !important;
}

/* Service Name column - controlled width with proper text handling */

.service-block__service,
.service-block__packages .service-block__service {
  width: 560px;        /* was 600px */
  min-width: 520px;
  max-width: 600px;
    word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
  line-height: 1.3;

}

thead .service-block__service{
    width: 560px;   /* match body base width */
   text-align: left;
}

/* When bulk Actions is visible, hide Service Name header button (keep height) */
#servicesPageRoot.bulk-mode .service-block__header thead th.service-block__service .filter-wrapper .btn {
  visibility: hidden;
  pointer-events: none;
}

/* If you ever add buttons inside body Service cells, they'll hide too */
#servicesPageRoot.bulk-mode .service-block__packages td.service-block__service .btn {
  visibility: hidden;
  pointer-events: none;
}

/* Service Type column */
.service-block__type,
.service-block__packages .service-block__type {
  width: 100% !important;
  min-width: 100px !important;
  max-width: 100px !important;
  text-align: left;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}


/* ... */

@media (max-width: 992px) {
  .service-block__type,
  .service-block__packages .service-block__type {
    width: 100px !important;
  }

  }


thead .service-block__type{
    text-align: center;
}


/* Provider column */
.service-block__provider,
.service-block__packages .service-block__provider {
  width: 120px !important;
  min-width: 120px !important;
  text-align: left;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

thead .service-block__provider{
    text-align: center;
}

.service-block__provider-value {
  font-size: 13px;
  color: #999;
  font-style: italic;
  margin-top: 2px;

}

/* Price column - right aligned */
.service-block__rate,
.service-block__packages .service-block__rate {
  width: 130px;
  min-width: 130px;
  text-align: center!important;
  white-space: nowrap;
  font-weight: 500;
  color: #2c3e50;


}


.price-main {
  font-size: 14px;
  font-weight: 600;

}

.api-price {
  font-size: 12px;
  color: #95a5a6 !important;
  margin-top: 1px;

}

/* Min/Max columns - center aligned */
.service-block__minorder,
.service-block__packages .service-block__minorder {
  width: 80px;
  min-width: 80px;
  text-align: left !important;
  white-space: nowrap;

}

/* Status column - center aligned */
.service-block__visibility,
.service-block__packages .service-block__visibility {
  width: 60px;
  min-width: 60px;
  text-align: center !important;
  white-space: nowrap;
  font-weight: 500;
   padding-left:20px;
}

/* Actions column - right aligned with fixed width */
.service-block__action,
.service-block__packages .service-block__action {
  width: 80px;
  min-width: 80px;
  text-align: right !important;
  white-space: nowrap;
   padding-right:20px;
}

/* ===== SERVICE SYNC INDICATORS ===== */
.service-sync__wrap {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
}



/* ===== CATEGORY STYLING ===== */
.service-block__category {
  margin-bottom: 5px;
  border: 1px solid #ddd;
  border-radius: 4px;
  overflow: hidden;
}

.service-block__category-title {
  background-color: #f8f9fa;
  padding: 10px 15px;
  border-bottom: 1px solid #dee2e6;
  font-weight: 600;
}

/* ===== RESPONSIVE ADJUSTMENTS ===== */
@media (max-width: 1200px) {
  .service-block__service,
  .service-block__packages .service-block__service,
  thead .service-block__service {
    width: 150px;
    min-width: 120px;
    max-width: 180px;
  }

  .service-block__provider,
  .service-block__packages .service-block__provider {
    width: 120px;
    min-width: 100px;
  }
}

@media (max-width: 992px) {
  .service-block__type,
  .service-block__packages .service-block__type {
    width: 80px !important;
  }

  .service-block__rate,
  .service-block__packages .service-block__rate {
    width: 90px;
    min-width: 70px;
  }

  .service-block__action,
  .service-block__packages .service-block__action {
    width: 100px;
    min-width: 80px;
  }
}

/* ===== HOVER & VISUAL EFFECTS ===== */
.service-block__packages tr:hover {
  background-color: #f5f5f5;
}

/* Ensure only hovered row is highlighted, including cells */
.service-block__packages tr:hover > td {
  background-color: #f5f5f5;
}

/* Remove hover indentation animation on service rows */
.service-block__packages .ui-state-default:hover .service-block__checkbox {
  margin-left: 0 !important;
}

/* Disable transition that causes slide/indent effect */
.service-block__packages .service-block__checkbox {
  transition: none !important;
}

/* ===== DROPDOWN MENU FIXES ===== */

/* Fix bulk Actions dropdown being covered by sticky ID header */

/* 1) Let the header table allow overflow (prevent clipping) */
.service-block__header {
  overflow: visible !important;
  position: relative;
  z-index: 10;
}

/* 2) Keep a base z-index on all sticky <th> */
.service-block__header thead th {
  position: sticky;   /* already set above, re-asserting for clarity */
  z-index: 10;        /* base layer for all header cells */
}

/* 3) Raise the first header cell (with the Actions dropdown) above its siblings */
.service-block__header thead .checkAll-th {
  z-index: 50;        /* higher than the base so its dropdown sits on top */
}

/* 4) Ensure dropdown can stack above page content */
.action-list .dropdown-menu {
  z-index: 1051;      /* higher than default Bootstrap */
  position: absolute; /* ensure absolute positioning */
  top: 100%;          /* position below the button */
  left: 0;             /* align to left edge */
  margin-top: 0;
  box-shadow: 0 6px 12px rgba(0,0,0,0.175); /* enhanced shadow */
}

/* 5) Ensure parent containers don't clip the dropdown */
.service-block__packages {
  overflow: visible !important;
}

/* 6) Fix the action-block container */
.action-block {
  overflow: visible !important;
  z-index: 100;
}

/* 7) Higher z-index for dropdown toggle button */
.action-list .dropdown-toggle {
  position: relative;
  z-index: 1055;
}

/* Bulk bar */
.bulkbar {
  display: inline-flex;
  align-items: center;
  position: relative;
  z-index: 100;
}
.bulkbar__check {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 8px 12px;
  height: 34px;
  min-height: 34px;
  background: #fff;
  border: 1px solid #ccc;
  border-right: 0;
  border-radius: 4px 0 0 4px;
  cursor: pointer;
  margin: 0;
}
.bulkbar__panel {
  display: none;
  align-items: center;
  gap: 8px;
  padding: 4px 12px;
  height: 34px;
  min-height: 34px;
  background: #fff;
  border: 1px solid #ccc;
  border-left: 0;
  border-radius: 0 4px 4px 0;
  box-shadow: 0 2px 8px rgba(0,0,0,.1);
  white-space: nowrap;
  font-size: 12px;
  color: #495057;
}
.checkAll-th.show-action-menu .bulkbar__panel {
  display: inline-flex;
}
.bulkbar__check input[type="checkbox"] {
  margin: 0;
  vertical-align: middle;
  width: 18px;
  height: 16px;
}
.bulkbar__panel .dropdown { position: relative; z-index: 1000; }
.bulkbar__panel .dropdown-menu { z-index: 3000; min-width: 180px; }
.bulkbar__panel .dropdown-menu > li > a { cursor: pointer; }

/* Empty/Disabled category styles */
.service-block__category.category-empty {
  background-color: #fafafa !important;
  border-color: #e9ecef !important;
}
.service-block__category.category-empty .category-name {
  color: #6c757d;
  opacity: 0.6;
}
.service-block__category.category-empty .category-icon {
  opacity: 0.6;
}
.service-block__category.category-empty .fa-lock {
  opacity: 0.6;
}
.service-block__category.category-empty .dropdown-inline {
  opacity: 0.8;
}
.empty-category-table {
  display: none !important;
}

.service-block__packages tr.grey {
  background-color: #f5f5f5;
}

.service-block__packages tr.grey:hover {
  background-color: #e9ecef;
}

/* ===== DROPDOWN MENU POSITIONING ===== */
/* Bootstrap's dropdown-menu-right class support */
.dropdown-menu-right {
  right: 0;
  left: auto;
}

/* Specific positioning for action dropdowns */
.service-block__action .dropdown-right-align {
  position: relative;
  display: inline-block;
}

.service-block__action .dropdown-menu {
  position: absolute;
  top: 100%;
  right: 0;
  left: auto;
  margin-top: 2px;
  min-width: 160px;
  border: 1px solid rgba(0,0,0,.15);
  border-radius: 4px;
  box-shadow: 0 6px 12px rgba(0,0,0,.175);
  background-color: #fff;
  z-index: 1000;
}

/* Override any conflicting styles */
.service-block__action .dropdown-menu.dropdown-menu-right {
  right: 0 !important;
  left: auto !important;
}

/* ===== SCROLLING & OVERFLOW ===== */
.service-block__body-scroll {
  overflow-x: auto;
  max-height: calc(100vh - 200px);
  overflow-y: auto;
  padding-bottom: 260px; /* <--- ADD THIS LINE */
}

/* ===== STATUS INDICATORS ===== */
.service-block__visibility .fa-exclamation-circle {
  color: #e74c3c;
  margin-left: 5px;
}

.service-block__type .fa {
  margin-right: 3px;
  width: 12px;
}

/* ===== ENHANCED CHECKBOX STYLING ===== */
.checkAll-holder {
  margin: 0 auto;
  display: flex;
  justify-content: center;
}

.service-block__packages .service-block__checker input[type="checkbox"] {
  margin: 0;
  transform: scale(1.1);
}

div[class="checkAll-holder"] {
  margin-top: -3px;
}

/* === FIX: category title should never sit above an open dropdown === */
.service-block__category-title.categorySortable {
  /* keep it low so it can't overlay menus */
  z-index: 0 !important;
}

/* While a dropdown is open, ignore pointer events on the title under it */
.service-block__category-title.categorySortable.is-blocking {
  pointer-events: none !important;
}



/* ===== PRICE HIGHLIGHTING ===== */
.price--mismatch {
  color: #e67e22 !important;
  font-weight: 700;
}

/* ===== DROPDOWN MENU STYLING ===== */

/* Optional: visual hook when we flip upward */
.dropdown-menu.dropup { transform-origin: bottom left; }

/* Fix category title Actions dropdown being blocked by category div when collapsed */
.service-block__category-title .dropdown-menu {
  z-index: 1200 !important; /* Higher than category containers */
  position: absolute; /* Use absolute positioning with high z-index */
  box-shadow: 0 6px 12px rgba(0,0,0,0.175);
}

/* Ensure category container doesn't clip dropdowns */
.service-block__category {
  position: relative;
  z-index: 1;
  overflow: visible !important; /* Allow dropdowns to extend beyond container */
}

/* When a category Options menu is portaled to <body> */
.dropdown-menu.dropdown-portal {
  position: fixed !important;
  z-index: 2147483000 !important; /* max-ish */
}

/* Fix dropdown positioning relative to category buttons */
.dropdown-inline {
  position: relative;
  z-index: 1201 !important; /* Higher than category titles and dropdowns */
}

/* Enhanced fix for Options dropdown blocking issue (only for category titles) */
.service-block__category-title .dropdown-inline .dropdown-menu {
  z-index: 99999 !important; /* Extremely high z-index to ensure it appears on top */
  position: absolute;
  box-shadow: 0 6px 12px rgba(0,0,0,0.175);
  background-color: #fff;
  border: 1px solid #ccc;
}

/* NEW FIX: Ensure dropdown appears above collapsed categories */
.service-block__category-title .dropdown.open {
  z-index: 99999; /* Much higher than title bar when dropdown is open */
  position: relative;
}

/* Portal script handles fixed positioning when needed */

.dropdown-menu {
  z-index: 9999 !important; /* Always keep dropdowns in front */
  position: absolute;
}

/* Bootstrap 3 submenu support */
.dropdown-submenu {
  position: relative;
  z-index: 9998 !important; /* Always keep dropdowns in front */
}

.dropdown-submenu>.dropdown-menu {
  top: 0;
  left: 100%;
  margin-top: -1px;
  margin-left: -1px !important; /* Eliminate gap between parent and submenu */
}

.dropdown-submenu>a:after {
  display: block;
  content: " ";
  float: right;
  border-left: 5px solid transparent;
  border-right: 0;
  border-top: 5px solid transparent;
  border-bottom: 5px solid transparent;
  margin-top: 5px;
  margin-right: -10px;
}

/* --- BULKBAR MASS ACTIONS: Right arrow icon & gapless submenus --- */
.bulkbar .dropdown-submenu > a:before,
.bulkbar__panel .dropdown-submenu > a:before {
  content: none !important;
  display: none !important;
  border: 0 !important;
  margin: 0 !important;
  float: none !important;
}

.bulkbar .dropdown-submenu > a,
.bulkbar__panel .dropdown-submenu > a {
  position: relative !important;
  display: block !important;
  padding-left: 16px !important;
  padding-right: 28px !important;
  cursor: pointer !important;
}

.bulkbar .dropdown-submenu > a:after,
.bulkbar__panel .dropdown-submenu > a:after,
.bulkbar .dropdown-submenu > a::after,
.bulkbar__panel .dropdown-submenu > a::after {
  content: "" !important;
  display: block !important;
  position: absolute !important;
  right: 12px !important;                  /* Display on right side */
  left: auto !important;                   /* Clear theme left: 9px */
  top: 50% !important;                     /* Center vertically */
  bottom: auto !important;
  transform: translateY(-50%) !important;  /* Center vertically, remove rotate(180deg) */
  width: 0 !important;
  height: 0 !important;
  border-top: 4px solid transparent !important;
  border-bottom: 4px solid transparent !important;
  border-right: 0 !important;
  border-left: 5px solid #555 !important;  /* ► Right arrow */
  float: none !important;
  margin: 0 !important;
  pointer-events: none !important;
  opacity: .85 !important;
  z-index: 9999 !important;
}

.bulkbar .dropdown-submenu:hover > a:after,
.bulkbar__panel .dropdown-submenu:hover > a:after,
.bulkbar .dropdown-submenu:hover > a::after,
.bulkbar__panel .dropdown-submenu:hover > a::after,
.bulkbar .dropdown-submenu.open > a:after,
.bulkbar__panel .dropdown-submenu.open > a:after,
.bulkbar .dropdown-submenu.open > a::after,
.bulkbar__panel .dropdown-submenu.open > a::after,
.bulkbar .dropdown-submenu > a:hover:after,
.bulkbar__panel .dropdown-submenu > a:hover:after,
.bulkbar .dropdown-submenu > a:hover::after,
.bulkbar__panel .dropdown-submenu > a:hover::after {
  border-left-color: #262626 !important;
  opacity: 1 !important;
}

/* Submenu positioning: flush to right, NO GAP, with hover bridge */
.bulkbar .dropdown-submenu > .dropdown-menu,
.bulkbar__panel .dropdown-submenu > .dropdown-menu {
  position: absolute !important;
  top: 0 !important;
  left: 100% !important;
  right: auto !important;
  margin-top: -1px !important;
  margin-left: -1px !important;            /* Flush with parent: removes the gap */
  border-radius: 0 4px 4px 4px !important;
  display: none;
  min-width: 160px;
  z-index: 3001 !important;
}

/* Invisible hover bridge to prevent hover loss when mouse moves between menu and submenu */
.bulkbar .dropdown-submenu > .dropdown-menu::before,
.bulkbar__panel .dropdown-submenu > .dropdown-menu::before {
  content: "";
  position: absolute;
  top: -6px;
  bottom: -6px;
  left: -10px;
  width: 12px;
  display: block;
}

.bulkbar .dropdown-submenu:hover > .dropdown-menu,
.bulkbar__panel .dropdown-submenu:hover > .dropdown-menu,
.bulkbar .dropdown-submenu.open > .dropdown-menu,
.bulkbar__panel .dropdown-submenu.open > .dropdown-menu {
  display: block !important;
}

.bulkbar,
.bulkbar__panel,
.bulkbar__panel .dropdown,
.bulkbar__panel .dropdown .dropdown-menu {
  overflow: visible !important;
}

/* Fix submenus inside .action-list dropdown */
.action-list .dropdown-submenu {
  position: relative;
}

.action-list .dropdown-submenu>.dropdown-menu {
  top: 0;
  left: 100%;
  margin-top: 0;
  margin-left: -1px;
  border-top-left-radius: 0.25rem;
}

/* ===== DRAG HANDLE STYLING ===== */
.service-block__drag {
  position: static !important;
  z-index: 1;
  margin-right: 0;
}

.service-block__packages .service-block__drag {
    opacity: 1;
    margin-right: 5px; /* Add space between handle and checkbox */
}

/* ===== TABLE BORDERS & SHADOWS ===== */
.service-block__packages {
  border: 1px solid #ddd;
  border-radius: 4px;
  box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

/* Hide services until JS applies user prefs to avoid flicker */
#servicesPageRoot.prefs-pending .collapse { display: none !important; }

.service-block__header {
  border-radius: 4px 4px 0 0;
  overflow: hidden;
}

div.categories:last-of-type{
    padding-bottom:250px;
}

/* Sortable Placeholders */
.service-sortable-placeholder {
    visibility: visible !important;
    background: #f0f0f0 !important;
    border: 1px dashed #ccc !important;
    height: 50px !important;
}
.category-sortable-placeholder {
    visibility: visible !important;
    background: #f9f9f9 !important;
    border: 2px dashed #bbb !important;
    border-radius: 4px !important;
    margin-bottom: 5px !important;
    height: 60px !important; /* Approximate height of a category header */
}

</style>



<style>
  /* Bulk Edit Rates modal: wider, scrollable body, no overflow issues */
  #bulkEditRatesTableModal .modal-dialog {
    width: 90%;
    max-width: 960px;   /* reduced for a tighter layout */
  }
  #bulkEditRatesTableModal .modal-content {
    max-height: 90vh;    /* cap total height */
    display: flex;
    flex-direction: column;
  }
  #bulkEditRatesTableModal .modal-body {
    overflow: auto;                     /* scroll INSIDE the modal body */
    max-height: calc(90vh - 150px);     /* leave room for header & footer */
    padding-bottom: 12px;
  }
  #bulkEditRatesTableModal .table > thead > tr > th,
  #bulkEditRatesTableModal .table > tbody > tr > td {
    vertical-align: middle;
  }
  /* Lock pill style (optional) */
  .rate-lock {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    user-select: none;
    font-size: 12px;
  }


</style>



<?php

ini_set('display_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

?>
<!--// services.php view file-->



<div id="servicesPageRoot" class="container-fluid prefs-pending">
            <?php if(isset($success) && $success): ?>
  <div class="alert alert-success alert-dismissible" style="position: relative; padding-right: 40px;">
    <span style="position: absolute; top: 50%; right: 15px; transform: translateY(-50%); cursor: pointer; font-size: 18px; font-weight: bold; color: inherit; opacity: 0.6;" data-dismiss="alert" aria-label="Close" title="Close">&times;</span>
    <?php echo $successText; ?>
  </div>
<?php endif; ?>
<?php if(isset($error) && $error): ?>
  <div class="alert alert-danger alert-dismissible" style="position: relative; padding-right: 40px;">
    <span style="position: absolute; top: 50%; right: 15px; transform: translateY(-50%); cursor: pointer; font-size: 18px; font-weight: bold; color: inherit; opacity: 0.6;" data-dismiss="alert" aria-label="Close" title="Close">&times;</span>
    <?php echo $errorText; ?>
  </div>
<?php endif; ?>

   <ul class="nav nav-tabs nav-tabs__service">
      <li class="p-b"><button class="btn btn-default" data-toggle="modal" data-target="#modalDiv" data-action="new_service">Add Service</button></li>
      <li class="p-b"><button class="btn btn-default m-l" data-toggle="modal" data-target="#modalDiv" data-action="new_subscriptions">Add Subscription</button></li>
      <li class="p-b"><button class="btn btn-default m-l" data-toggle="modal" data-target="#modalDiv" data-action="new_category">Create Category</button></li>
      <li class="p-b"><span style="border-left: 1px solid #ccc; height: 34px; margin: 0 18px; display: inline-block; vertical-align: middle;"></span></li>
      <li class="p-b"><button class="btn btn-default" style="margin-left: 3px;" data-toggle="modal" data-target="#modalDiv" data-action="import_service"><i class="fas fa-plus-circle"></i> Import Services</button></li>


      <li class="pull-right">
         <div class="form-inline">
             <div class="input-group">
                 <span class="input-group-addon"><i class="fa fa-search"></i></span>
                 <input class="form-control" placeholder="Search for service..." id="priceService" type="text" value="">
                 <div class="input-group-btn">
                     <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                         <span id="search-filter-label">All</span> <span class="caret"></span>
                     </button>
                     <ul class="dropdown-menu">
                         <li><a href="#" class="search-filter-option" data-filter="all">All</a></li>
                         <li><a href="#" class="search-filter-option" data-filter="service_name">Service Name</a></li>
                         <li><a href="#" class="search-filter-option" data-filter="service_id">Service ID</a></li>
                         <li><a href="#" class="search-filter-option" data-filter="api_service">External ID</a></li>
                         <li><a href="#" class="search-filter-option" data-filter="category_name">Category Name</a></li>
                     </ul>
                 </div>
             </div>
         </div>
      </li>

      <input type="hidden" id="selected-services-json" name="selected_services_json" value="[]">

   </ul>

   <div class="sticker-head">
      <table class="service-block__header" id="sticker">
         <thead>
           <tr>
             <th class="checkAll-th service-block__checker null">
              <div class="bulkbar">
                <label class="bulkbar__check">
                  <input type="checkbox" id="checkAll">
                  <input type="hidden" id="checkAllText" value="order">
                </label>
                <div class="bulkbar__panel">
                  <span class="countOrders"></span>&nbsp;service selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu">
                      <li><a class="bulkorder" data-type="active">Activate All</a></li>
                      <li><a class="bulkorder" data-type="deactive">Disable All</a></li>
                      <li><a class="bulkorder" data-type="del_price">Reset All Discounts</a></li>
                      <li><a class="bulkorder" data-type="del_service">Delete All</a></li>

                      <li><a class="bulk-assign-category" style="cursor:pointer">Assign Category…</a></li>

                      <li class="dropdown-submenu">
                        <a tabindex="-1" class="dropdown_menu" role="button" aria-haspopup="true" aria-expanded="false">Drip-feed</a>
                        <ul class="dropdown-menu">
                          <li><a class="bulk-drip" data-value="2">Enable for all</a></li>
                          <li><a class="bulk-drip" data-value="1">Disable for all</a></li>
                        </ul>
                      </li>

                      <li class="dropdown-submenu">
                        <a tabindex="-1" class="dropdown_menu" role="button" aria-haspopup="true" aria-expanded="false">Sort by</a>
                        <ul class="dropdown-menu">
                          <li><a class="bulk-sort" data-order="asc">Rate (low to high)</a></li>
                          <li><a class="bulk-sort" data-order="desc">Rate (high to low)</a></li>
                        </ul>
                      </li>

                      <li><a class="bulk-edit-rates" style="cursor:pointer">Bulk Edit Rates…</a></li>
                    </ul>
                  </div>
                </div>
              </div>
            </th>

               <th class="service-block__id">ID</th>
               <th class="service-block__service">
                    <div class="filter-wrapper">
                       <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown">Service Name <span class="caret"></span></button>
                       <ul class="dropdown-menu">
                           <li><a href="#" class="filter-option" data-filter="service_name" data-value="all">All (<?php echo $totalServices; ?>)</a></li>
                           <li role="separator" class="divider"></li>
                           <?php foreach ($platformCounts as $platform => $count): ?>
                               <li><a href="#" class="filter-option" data-filter="service_name" data-value="<?php echo $platform; ?>"><?php echo $platform; ?> (<?php echo $count; ?>)</a></li>
                           <?php endforeach; ?>
                       </ul>
                   </div>
               </th>
               <th class="service-block__type">
                   <div class="filter-wrapper">
                       <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown">Service Type <span class="caret"></span></button>
                       <ul class="dropdown-menu">
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="all">All (<?php echo $totalServices; ?>)</a></li>
                           <li role="separator" class="divider"></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="1">Default (<?php echo $serviceTypeCounts[1] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="2">Package (<?php echo $serviceTypeCounts[2] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="3">Custom Comments (<?php echo $serviceTypeCounts[3] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="4">Custom Comments Package (<?php echo $serviceTypeCounts[4] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="5">Mentions (<?php echo $serviceTypeCounts[5] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="6">Mentions with Hashtags (<?php echo $serviceTypeCounts[6] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="7">Mentions Custom List (<?php echo $serviceTypeCounts[7] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="8">Mentions User Likers (<?php echo $serviceTypeCounts[8] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="9">Mentions User Followers (<?php echo $serviceTypeCounts[9] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="10">Mentions Media Likers (<?php echo $serviceTypeCounts[10] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="service_type" data-value="subs">Subscriptions (<?php echo $serviceTypeCounts['subs'] ?? 0; ?>)</a></li>
                       </ul>
                   </div>
               </th>
               <th class="service-block__provider">
                   <div class="filter-wrapper">
                       <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown">Provider <span class="caret"></span></button>
                       <ul class="dropdown-menu">
                           <li><input type="text" id="provider-search" class="form-control" placeholder="Search..."></li>
                           <li><a href="#" class="filter-option" data-filter="provider" data-value="all">All (<?php echo $totalServices; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="provider" data-value="manual">Manual (<?php echo $providerCounts['manual'] ?? 0; ?>)</a></li>
                           <li role="separator" class="divider"></li>
                           <?php foreach ($providers as $provider): ?>
                               <li><a href="#" class="filter-option" data-filter="provider" data-value="<?php echo $provider['id']; ?>"><?php echo $provider['api_name']; ?> (<?php echo $providerCounts[$provider['id']] ?? 0; ?>)</a></li>
                           <?php endforeach; ?>
                       </ul>
                   </div>
               </th>
               <th class="service-block__rate">Price <small>(<?= htmlspecialchars((string) ($serviceDisplayCurrency['name'] ?? $defaultCurrency['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)</small></th>
               <th class="service-block__minorder">Min</th>
               <th class="service-block__minorder">Max</th>
               <th class="service-block__visibility">
                   <div class="filter-wrapper">
                       <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown">Status <span class="caret"></span></button>
                       <ul class="dropdown-menu">
                           <li><a href="#" class="filter-option" data-filter="status" data-value="all">All (<?php echo $totalServices; ?>)</a></li>
                           <li role="separator" class="divider"></li>
                           <li><a href="#" class="filter-option" data-filter="status" data-value="2">Enabled (<?php echo $statusCounts[2] ?? 0; ?>)</a></li>
                           <li><a href="#" class="filter-option" data-filter="status" data-value="1">Disabled (<?php echo $statusCounts[1] ?? 0; ?>)</a></li>
                       </ul>
                   </div>
               </th>
               <th class="service-block__action text-right"><span id="allServices" class="service-block__hide-all fa fa-compress"></span></th>
            </tr>
         </thead>
      </table>
   </div>

   <div class="service-block__body">
      <div class="service-block__body-scroll">
            <div style="width: 100%; height: 0px;"></div>
            <form action="<?php echo site_url("admin/services/multi-action") ?>" method="post" id="changebulkForm">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <div style="" class="category-sortable">
              <?php
// The controller supplies both the base currency and the administrator's
// selected display currency. Keep a defensive fallback for direct view renders.
if (!isset($currencyMap, $defaultCurrency, $serviceDisplayCurrency) &&
    function_exists('adminServiceCurrencyContext')) {
    $currencyContext = adminServiceCurrencyContext($conn, $settings);
    $currencies = $currencyContext['currencies'];
    $currencyMap = $currencyContext['currencyMap'];
    $defaultCurrency = $currencyContext['defaultCurrency'];
    $serviceDisplayCurrency = $currencyContext['serviceDisplayCurrency'];
}

$c = 0;
foreach($serviceList as $categoryId => $services):
    $category = (string) ($services[0]["category_name"] ?? "");
    $c++;
?>
                <div class="categories" data-id="<?=$services[0]["category_id"]?>">
                  <div class="<?php if( $services[0]["category_type"] == 1 ): echo 'grey'; endif;?> service-block__category <?php if( empty($services[0]["service_id"]) ): echo 'category-empty'; endif; ?>">
                     <div class="service-block__category-title categorySortable" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" id="category-<?=$c?>">
                        <div class="service-block__drag handle">
                           <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                              <title>Drag-Handle</title>
                              <path d="M7 2c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm6-8c1.104 0 2-.896 2-2s-.896-2-2-2-2 .896-2 2 .896 2 2 2zm0 2c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2z"></path>
                           </svg>
                        </div>
                        <?php if( $services[0]["category_secret"] == 1 ): echo '<small data-toggle="tooltip" data-placement="top" title="" data-original-title="gizli kategori"><i class="fa fa-lock"></i></small> '; endif; ?>

                        <?php
                        // Display category icon if available
                        $categoryIcon = $services[0]["category_icon"] ?? null;
                        if (!empty($categoryIcon)) {
                            echo '<span class="category-icon" style="margin-right: 8px;">';
                            // Check if it's a FontAwesome class (contains 'fa-' and space)
                            if (strpos($categoryIcon, 'fa-') !== false && strpos($categoryIcon, ' ') !== false) {
                                // FontAwesome icon class - ensure it renders properly
                                echo '<i class="' . htmlspecialchars($categoryIcon) . '" style="font-size: 16px; font-family: \'Font Awesome 6 Free\', \'Font Awesome 6 Brands\'; font-weight: normal;"></i>';
                            } elseif (filter_var($categoryIcon, FILTER_VALIDATE_URL)) {
                                // Image URL
                                echo '<img src="' . htmlspecialchars($categoryIcon) . '" alt="" style="width: 20px; height: 20px; object-fit: contain; vertical-align: middle;">';
                            } else {
                                // Emoji or other text
                                echo htmlspecialchars($categoryIcon);
                            }
                            echo '</span>';
                        } elseif (!empty($categoryIcon)) {
                            // Debug: if icon exists but is not being rendered, show what it contains
                            echo '<span class="category-icon-debug" style="margin-right: 8px; color: red; font-size: 10px;">[' . htmlspecialchars(substr($categoryIcon, 0, 20)) . ']</span>';
                        }
                        ?>

                        <span class="category-name"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></span>
                        <div class="dropdown-inline">
                          <div class="dropdown">
                            <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Options <span class="caret"></span></button>
                           <ul class="dropdown-menu">
                      <li>
                        <a style="cursor:pointer;" data-toggle="modal" data-target="#modalDiv" data-action="edit_category" data-id="<?=$services[0]["category_id"]?>">
                          Edit Category
                        </a>
                      </li>
                      <?php if( $services[0]["category_type"] == 1 ): $type = "category-active"; else: $type = "category-deactive"; endif; ?>
                      <li>
                        <a href="<?php echo site_url("admin/services/".$type."/".$services[0]["category_id"]) ?>">
                          <?php if( $services[0]["category_type"] == 1 ): echo "Activate Category"; else: echo "Disable Category"; endif; ?>
                        </a>
                      </li>

                      <?php if (empty($services[0]["service_id"])): ?>
  <li>
    <a href="#" data-toggle="modal" data-target="#confirmChange" data-href="<?php echo site_url("admin/services/del_cate/" . $services[0]["category_id"]) ?>">
      Delete Category
    </a>
  </li>
<?php endif; ?>

                      <li>
                        <a style="cursor:pointer;" class="sort-services" data-sort="rate-asc" data-category="<?=$services[0]["category_id"]?>">
                          Sort by: Rate (low to high)
                        </a>
                      </li>
                      <li>
                        <a style="cursor:pointer;" class="sort-services" data-sort="rate-desc" data-category="<?=$services[0]["category_id"]?>">
                          Sort by: Rate (high to low)
                        </a>
                      </li>
                      <li>
                        <a style="cursor:pointer;" class="select-all-services" data-category="<?=$services[0]["category_id"]?>">
                          Select all services
                        </a>
                      </li>
                    </ul>

                          </div>
                          </div>

  <div class="service-block__collapse-block" <?php if( empty($services[0]["service_id"]) ): echo 'style="display:none;"'; endif; ?>>
    <div id="collapedAdd-<?=$c?>"
         class="service-block__collapse-button"
         data-category="category-<?=$c?>"
         data-count="<?= empty($services[0]["service_id"]) ? 0 : count($services) ?>">
    </div>
  </div>

                     </div>
                     <div class="collapse <?php if( !empty($services[0]["service_id"]) ): echo 'in'; endif; ?>">
                        <div class="service-block__packages">
                           <table id="servicesTableList-<?=$c?>" class="servicesTableList Servicecategory-<?=$c?> <?php if( empty($services[0]["service_id"]) ): echo 'empty-category-table'; endif; ?>">
                              <tbody class="service-sortable">
                                    <?php for($i=0;$i<count($services);$i++):
                                        $service = $services[$i];
                                        include 'service_row.php';
                                    endfor; ?>

                              </tbody>
                           </table>
                        </div>
                     </div>
                  </div>
                </div>
              <?php endforeach; ?>



              <input type="hidden" name="bulkStatus" id="bulkStatus" value="-1">
              <!-- additional bulk params -->
              <input type="hidden" name="target_category" id="bulkTargetCategoryInput" value="">
              <input type="hidden" name="drip_value" id="bulkDripValueInput" value="">
              <input type="hidden" name="sort_order" id="bulkSortOrderInput" value="">
              <input type="hidden" name="rate_op" id="bulkRateOpInput" value="">
              <input type="hidden" name="rate_value" id="bulkRateValueInput" value="">
              <input type="hidden" name="rate_round" id="bulkRateRoundInput" value="">

            </form>
         </div>
      </div>
   </div>

</div>

<!-- Bulk Edit Rates Table UI -->
<div class="modal fade" id="bulkEditRatesTableModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" style="max-width:760px">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        <h4 class="modal-title">Bulk Edit Rates</h4>
      </div>
      <form id="bulkRatesSaveForm" action="<?php echo site_url('admin/services/multi-action'); ?>" method="post" style="display:block; margin:0;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="bulkStatus" value="bulk_edit_rates_commit">

        <div class="modal-body">
          <div class="alert alert-info alert-dismissible" style="position: relative; padding-right: 40px; margin-bottom:12px;">
            <span style="position: absolute; top: 50%; right: 15px; transform: translateY(-50%); cursor: pointer; font-size: 18px; font-weight: bold; color: inherit; opacity: 0.6;" data-dismiss="alert" aria-label="Close" title="Close">&times;</span>
            Edit individual prices below or use a rule to fill all visible inputs, then save.
          </div>

          <!-- New toolbar: fixed + percent (auto-applies on input), includes Apply + Clear -->
          <div class="row" style="margin-bottom:10px">
            <div class="col-sm-4">
              <label style="margin-bottom:6px;">Fixed amount increment</label>
              <input id="rateFixedInc" type="number" step="0.0001" class="form-control" placeholder="e.g. 0.05">
            </div>
            <div class="col-sm-4">
              <label style="margin-bottom:6px;">Percentage increment (%)</label>
              <input id="ratePercentInc" type="number" step="0.0001" class="form-control" placeholder="e.g. 10">
            </div>
            <div class="col-sm-4">
              <label style="margin-bottom:6px; visibility:hidden;">Actions</label>
              <div class="btn-group" style="width:100%;">
                <button id="rateApplyNow" class="btn btn-primary">Apply</button>
                <button id="rateClearAll" class="btn btn-default">Clear increments</button>
              </div>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-striped table-condensed" id="bulkRatesTable">
              <thead>
                <tr>
                  <th style="width:90px">ID</th>
                  <th>Service Name</th>
                  <th style="width:160px">Current</th>
                  <th style="width:180px">New Price</th>
                  <th style="width:90px">Lock</th>
                </tr>
              </thead>
              <tbody><!-- rows inserted by JS --></tbody>
            </table>
          </div>
        </div>

        <div class="modal-footer">
          <button type="submit" class="btn btn-primary">Save changes</button>
          <button class="btn btn-default" data-dismiss="modal" type="button">Cancel</button>
        </div>
      </form>
    </div>
  </div>
</div>




<!-- Bulk Assign Category Modal -->
<div class="modal fade" id="bulkAssignCategoryModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" style="max-width: 420px;">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        <h4 class="modal-title">Assign Category to Selected Services</h4>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="bulkTargetCategory">Select Target Category:</label>
          <select class="form-control" id="bulkTargetCategory" name="bulkTargetCategory">
            <option value="">Choose a category...</option>
          </select>
        </div>
        <div class="alert alert-info alert-dismissible" style="position: relative; padding-right: 40px;">
          <span style="position: absolute; top: 50%; right: 15px; transform: translateY(-50%); cursor: pointer; font-size: 18px; font-weight: bold; color: inherit; opacity: 0.6;" data-dismiss="alert" aria-label="Close" title="Close">&times;</span>
          <i class="fa fa-info-circle"></i> This will assign the selected category to all currently selected services.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="bulkAssignCategorySubmit">Assign Category</button>
      </div>
    </div>
  </div>
</div>

<!-- Confirm Change Modal -->
<div class="modal fade" id="confirmChange" tabindex="-1" role="dialog" aria-labelledby="confirmModalLabel" data-backdrop="static">
  <div class="modal-dialog modal-dialog-centered" role="document" style="max-width: 380px;">
    <div class="modal-content" style="border: 1px solid #e1e5e9; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1); border-radius: 8px;">
      <div class="modal-header" style="border-bottom: 1px solid #e1e5e9; padding: 1.5rem 1.75rem; background-color: #f8f9fa;">
        <h5 class="modal-title" id="confirmModalLabel" style="font-size: 1.125rem; font-weight: 600; color: #2c3e50; margin: 0;">
          <i class="fa fa-exclamation-triangle" style="color: #f39c12; margin-right: 0.5rem;"></i>
          Confirmation Required
        </h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="font-size: 1.25rem; color: #6c757d; opacity: 0.7;">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body" style="padding: 2rem 1.75rem; text-align: center;">
        <p style="font-size: 1rem; color: #495057; line-height: 1.6; margin: 0 0 2rem 0;">
          Are you sure you want to proceed with this action? This cannot be undone.
        </p>
        <div style="display: flex; gap: 1rem; justify-content: center;">
          <button type="button" class="btn" data-dismiss="modal" style="padding: 0.625rem 1.5rem; border: 1px solid #dee2e6; background-color: #fff; color: #6c757d; font-weight: 500; border-radius: 4px; transition: all 0.2s ease;">
            Cancel
          </button>
          <a class="btn" href="#" id="confirmYes" style="padding: 0.625rem 1.5rem; background-color: #007bff; border-color: #007bff; color: #fff; font-weight: 500; border-radius: 4px; transition: all 0.2s ease;">
            Confirm
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Warning Modal -->
<div class="modal fade" id="warningModal" tabindex="-1" role="dialog" aria-labelledby="warningModalLabel" data-backdrop="static">
  <div class="modal-dialog modal-dialog-centered" role="document" style="max-width: 450px;">
    <div class="modal-content" style="border: 1px solid #e1e5e9; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1); border-radius: 8px;">
      <div class="modal-header" style="border-bottom: 1px solid #e1e5e9; padding: 1.5rem 1.75rem; background-color: #f8f9fa;">
        <h5 class="modal-title" id="warningModalLabel" style="font-size: 1.125rem; font-weight: 600; color: #e74c3c; margin: 0;">
          <i class="fa fa-exclamation-circle" style="color: #e74c3c; margin-right: 0.5rem;"></i>
          Service Unavailable
        </h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="font-size: 1.25rem; color: #6c757d; opacity: 0.7;">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body" style="padding: 2rem 1.75rem; text-align: center;">
        <p id="warningModalBody" style="font-size: 1rem; color: #495057; line-height: 1.6; margin: 0 0 2rem 0;">
          This service no longer exists on the provider side. Activation blocked.
        </p>
        <div style="display: flex; gap: 1rem; justify-content: center;">
          <button type="button" class="btn" data-dismiss="modal" style="padding: 0.625rem 1.5rem; background-color: #6c757d; border-color: #6c757d; color: #fff; font-weight: 500; border-radius: 4px; transition: all 0.2s ease;">
            Close
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Loading Overlay -->
<div id="serviceActionLoading" class="service-action-loading hidden">
  <div class="spinner"></div>
  <div class="spinner-text">Checking provider status…</div>
</div>




<!-- Import/General Modal -->
<div class="modal fade in" id="modalDiv" data-backdrop="static" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true" style="background: rgba(0, 0, 0, 0.2); backdrop-filter: blur(1px);">
  <div class="modal-dialog modal-dialog__import" role="document" id="modalSize" style="max-height:95%; width:40%; max-width:1100px; margin:2rem auto; border-radius:16px; ">
    <div class="modal-content" style="padding:0.1rem; border:none; box-shadow:0 12px 48px rgba(0, 0, 0, 0.15); background:#fff; position:relative;">
      <div class="modal-header" style="padding-bottom:1rem; margin-bottom:1rem; border-bottom:1px solid #eee;">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="padding:0.5rem; background:transparent; border:none; font-size:1.75rem; color:#999; transition:color 0.3s ease;">
          <span aria-hidden="true">&times;</span>
        </button>
        <h4 class="modal-title" id="modalTitle" style="font-size:1.75rem; font-weight:700; color:#222;"></h4>
      </div>
      <div id="modalContent" style="padding:1rem 0; color:#444; line-height:1.8;">
        <!-- Your modal content goes here -->
      </div>
    </div>
  </div>
</div>



<?php $deferAdminDocumentClose = true; include 'footer.php'; ?>






<script>

    $(document).ready(function(){

        function updateCategoryStates() {
            $('.categories').each(function() {
                var $catBlock = $(this);
                var $categoryRow = $catBlock.find('.service-block__category');
                var $tbody = $catBlock.find('tbody.service-sortable');
                var $table = $catBlock.find('table');
                var $collapseContainer = $catBlock.find('.collapse');

                var serviceCount = $tbody.find('tr').not('.empty-category-row').length;

                if (serviceCount === 0) {
                    $categoryRow.addClass('category-empty');
                    $table.addClass('empty-category-table');
                    $collapseContainer.removeClass('in').hide();
                    $catBlock.find('.service-block__collapse-block').hide();

                    if ($tbody.find('.empty-category-row').length === 0) {
                        $tbody.html('<tr class="empty-category-row"><td colspan="9"></td></tr>');
                    }
                } else {
                    $categoryRow.removeClass('category-empty');
                    $table.removeClass('empty-category-table');
                    $tbody.find('.empty-category-row').remove();

                    var $collapseBlock = $catBlock.find('.service-block__collapse-block');
                    $collapseBlock.show();
                    var $collapseBtn = $collapseBlock.find('.service-block__collapse-button');
                    if ($collapseBtn.length) {
                        $collapseBtn.attr('data-count', serviceCount);
                    }

                    if ($collapseContainer.hasClass('in')) {
                        $collapseContainer.show();
                    }
                }
            });
        }
        window.updateCategoryStates = updateCategoryStates;
        updateCategoryStates();

    $('.sort-services').click(function(){
        var sortType   = $(this).data('sort');      // "rate-asc" or "rate-desc"
        var categoryId = $(this).data('category');    // Current category ID
        $.ajax({
            url: "<?php echo site_url('admin/services/sort-services'); ?>",
            type: "POST",
            data: { sort: sortType, category: categoryId, csrf_token: $('meta[name="csrf-token"]').attr('content') || '' },
            dataType: "json",
            success: function(response) {
                if(response.success) {
                    if (response.html) {
                         var $catBlock = $('.categories[data-id="' + categoryId + '"]');
                         var $tbody = $catBlock.find('tbody.service-sortable');

                         var tableClass = $catBlock.find('table').attr('class') || '';
                         var match = tableClass.match(/Servicecategory-(\d+)/);
                         var c = match ? match[1] : categoryId;

                         var rowHtml = response.html.replace(/\{C\}/g, c);
                         $tbody.html(rowHtml);

                         if (typeof $.toast === 'function') {
                            $.toast({heading: 'Success', text: 'Sorted successfully', icon: 'success', loader: true, loaderBg: '#9EC600'});
                         }
                    } else {
                    location.reload();
                    }
                } else {
                    alert("Sort failed: " + response.message);
                }
            },
            error: function(){
                alert("Error performing sort.");
            }
        });
    });


    // Handler for "Select all services" click within a category
$('.select-all-services').click(function(){
    var categoryId = $(this).data('category');

    // Find all checkboxes for services in the category container
    var $checkboxes = $('div.categories[data-id="'+ categoryId +'"] input.selectOrder');

    // Check all checkboxes
    $checkboxes.prop('checked', true);

    // Make sure the main checkbox is checked too
    if ($checkboxes.length > 0) {
        $('#checkAll').prop('checked', true);
    }

    // Count checked items and update the counter
    var count = $('.selectOrder').filter(':checked').length;
    $('.countOrders').html(count);

    // Add the show-action-menu class
    $('.checkAll-th').addClass("show-action-menu");

    // **Call updateBatchOperations() to reveal the batch operations dropdown**
    updateBatchOperations();
});



// Function to update the batch operations dropdown visibility and count
function updateBatchOperations(){
        // Count all checked service checkboxes
        var count = $('input.selectOrder:checked').length;

        // Update the display count (in the .countOrders span)
        $('.countOrders').text(count);

        // Toggle bulk mode class on page root
        if(count > 0){
            $('.checkAll-th').addClass("show-action-menu");
            $('#servicesPageRoot').addClass('bulk-mode');
        } else {
            $('.checkAll-th').removeClass("show-action-menu");
            $('#servicesPageRoot').removeClass('bulk-mode');
        }
    }

    // Update batch operations when individual checkboxes change
    $(document).on('change', 'input.selectOrder', function(){
        updateBatchOperations();
    });

    // Handle the checkAll checkbox
    $('#checkAll').change(function(){
        var isChecked = $(this).prop('checked');
        $('input.selectOrder').prop('checked', isChecked);
        updateBatchOperations();
    });

    // Initialize the batch operations on page load
    updateBatchOperations();
});

</script>
<!-- Removed duplicate collapse persistence (now centralized in js/admin/script.js) -->

<script>
(function () {
  function positionMenu($toggle, $menu) {
    var r = $toggle[0].getBoundingClientRect();
    var menuW = $menu.outerWidth();
    var menuH = $menu.outerHeight();

    var left = Math.min(Math.max(8, r.left), window.innerWidth - menuW - 8);
    var topDown = r.bottom;
    var topUp = r.top - menuH;
    var shouldOpenUp = (topDown + menuH > window.innerHeight - 8) && (topUp >= 8);
    var top = shouldOpenUp ? topUp : topDown;

    $menu.toggleClass('dropup', shouldOpenUp)
         .css({ top: top + 'px', left: left + 'px' });
  }

  // Apply to BOTH: category title dropdown + each row's Actions dropdown
  var selector = '.service-block__category-title .dropdown, .service-block__packages .service-block__action .dropdown';

  $(document).on('show.bs.dropdown', selector, function () {
    var $dd     = $(this);
    var $menu   = $dd.find('> .dropdown-menu');
    var $toggle = $dd.find('> .dropdown-toggle');

    // Disable pointer events on the title bar above while open
    var $catTitle = $dd.closest('.categories')
                       .find('.service-block__category-title')
                       .first();
    $dd.data('$catTitle', $catTitle);
    $catTitle.addClass('is-blocking'); // you already have CSS for this

    // Portal the menu to <body> so it escapes stacking/overflow
    $dd.data('origParent', $menu.parent());
    $dd.data('$portalMenu', $menu);

    $menu.css({ visibility: 'hidden', display: 'block' })
         .appendTo('body')
         .addClass('dropdown-portal'); // you already style this as position:fixed

    positionMenu($toggle, $menu);
    requestAnimationFrame(function(){ $menu.css({ visibility: 'visible' }); });

    var $scrollers = $(window).add($('.service-block__body-scroll'));
    $dd.data('ddScrollers', $scrollers);
    $scrollers.on('scroll.ddpos resize.ddpos', function () { positionMenu($toggle, $menu); });
  });

  $(document).on('hidden.bs.dropdown', selector, function () {
    var $dd        = $(this);
    var $orig      = $dd.data('origParent');
    var $portal    = $dd.data('$portalMenu');
    var $scrollers = $dd.data('ddScrollers');
    var $catTitle  = $dd.data('$catTitle');

    if ($portal && $orig && $portal.length) {
      $portal.removeClass('dropdown-portal').removeAttr('style').appendTo($orig);
    }
    if ($catTitle && $catTitle.length) $catTitle.removeClass('is-blocking');
    if ($scrollers) $scrollers.off('scroll.ddpos resize.ddpos');

    $dd.removeData('origParent ddScrollers $portalMenu $catTitle');
  });
})();
</script>

<style>
/* Anchor menu to the button and align its right edge perfectly */
.service-block__action .dropdown {
  position: relative;
  display: inline-block;
  vertical-align: top;
}

.service-block__action .dropdown > .dropdown-menu {
  position: absolute !important; /* ensure it beats the fixed rule */
  left: auto !important;
  right: 0 !important;
  transform: translateX(-1px);
}
</style>


<style>
/* ===== Readability/spacing tweaks (non-design) ===== */

/* Slightly smaller base text + more line height for easier scanning */
.service-block__header,
.service-block__packages {
  font-size: 13px;          /* down a touch */
  line-height: 1.4;         /* better wraps */
}

/* Header: a hair smaller and consistent padding */
.service-block__header thead th {
  padding: 10px 10px;
  font-size: 17px;
}

/* Header dropdown buttons: match header font size */
.service-block__header thead th .filter-wrapper .dropdown-toggle {
  font-size: 17px;
}

/* Ensure Service Type dropdown button is always on top */
.service-block__type .filter-wrapper .dropdown-toggle,
.service-block__type .filter-wrapper.open {
  z-index: 70 !important;
}

/* Body cells: a bit taller rows */
.service-block__packages td {
  padding: 12px 10px;
}

/* Balance desktop column widths (no visual change, just space usage) */
.service-block__id {
  width: 64px !important; min-width: 64px !important;
}
.service-block__type {
  width: 90px !important; min-width: 90px !important; max-width: 100px !important;
}
.service-block__provider {
  width: 150px !important; min-width: 140px !important;
}
.service-block__rate {
  width: 120px !important; min-width: 110px !important;
}
.service-block__minorder {
  width: 90px; min-width: 90px;
}
.service-block__visibility {
  width: 80px; min-width: 80px;
}
.service-block__action {
  width: 90px; min-width: 90px;
}

/* Service name cell: gentle inner spacing + slightly taller lines */
.service-block__service,
.service-block__packages .service-block__service {
  padding-right: 12px;
  line-height: 1.35;
}

/* Prices: subtle size tuning to separate primary/secondary values */
.price-main  { font-size: 13.5px; font-weight: 700; }
.api-price   { font-size: 11.5px; opacity: 0.85; }

/* Category title bar: tiny padding bump for clarity */
.service-block__category-title { padding: 12px 16px; }

/* Medium screens: keep things airy without crowding */
@media (max-width: 1200px){
  .service-block__service,
  .service-block__packages .service-block__service,
  thead .service-block__service {
    width: 360px;      /* was 150px earlier */
    min-width: 320px;
    max-width: 420px;
  }
  .service-block__provider { width: 130px !important; min-width: 120px !important; }
  .service-block__rate     { width: 110px !important; min-width: 100px !important; }
}

/* Narrower desktops/tablets: let service names breathe a bit more */
@media (max-width: 992px){
  .service-block__service,
  .service-block__packages .service-block__service,
  thead .service-block__service {
    max-width: 200px;
  }
  .service-block__id { width: 56px !important; }
}
</style>


<script>
(function(){
  // Utilities
  function round4(n) {
    var x = parseFloat(n);
    if (!isFinite(x)) x = 0;
    x = Math.max(0.01, x);
    return parseFloat(x.toFixed(4));
  }
  function parseNum(s) {
    if (typeof s === 'number') return s;
    return parseFloat(String(s).replace(',', '.')) || 0;
  }

  // Open modal and build table on click
  $(document).off('click.bulkRates', '.bulk-edit-rates').on('click.bulkRates', '.bulk-edit-rates', function(e){
    e.preventDefault();

    // collect selected IDs from checkboxes in the list
    var ids = [];
    $('input.selectOrder:checked').each(function(){
      var id = $(this).attr('id') || ''; // id="svc-<ID>"
      var sid = id.replace('svc-', '');
      if (/^\d+$/.test(sid)) ids.push(parseInt(sid, 10));
    });

    if (ids.length === 0) {
      alert('Please select at least one service first.');
      return;
    }

    // Fetch data
    $.ajax({
      url: "<?php echo site_url('admin/services/bulk-edit-rates-data'); ?>",
      type: "POST",
      dataType: "json",
      data: { ids: ids, csrf_token: $('meta[name="csrf-token"]').attr('content') || '' },
      success: function(res){
        if (!res || !res.success) {
          alert(res && res.message ? res.message : 'Failed to load rates.');
          return;
        }

        // Build rows
        var $tbody = $('#bulkRatesTable tbody').empty();
        (res.items || []).forEach(function(item){
          var id   = item.service_id;
          var name = item.service_name;
          var cur  = parseNum(item.service_price);

          var $tr = $('<tr/>').attr('data-id', id).append(
            $('<td/>',{ text: id }),
            $('<td/>',{ text: name }),
            $('<td/>',{ 'class':'cur-price', text: cur.toFixed(6) }), // keep 6 in view if you like; logic uses 4 later
            $('<td/>').append(
              $('<input/>', {
                type: 'number',
                step: '0.0001',
                class: 'form-control new-price',
                name: 'rates['+id+']',
                value: round4(cur)  // start equal to current, rounded to 4
              })
            ),
            $('<td/>').append(
              $('<label/>', {'class':'rate-lock'}).append(
                $('<input/>', { type:'checkbox', 'class':'lock-row', 'checked': false }),
                $('<span/>', { text:'Unlock' })
              )
            )
          );
          $tbody.append($tr);
        });

        // Reset increments
        $('#rateFixedInc').val('');
        $('#ratePercentInc').val('');

        // Show the modal
        $('#bulkEditRatesTableModal').modal('show');
      },
      error: function(){
        alert('Error loading rates.');
      }
    });
  });

  // Apply increments to all UNLOCKED rows
  function applyIncrementsToRows() {
    var fixed   = parseNum($('#rateFixedInc').val());
    var percent = parseNum($('#ratePercentInc').val());

    $('#bulkRatesTable tbody tr').each(function(){
      var $tr = $(this);
      var locked = $tr.find('.lock-row').prop('checked');
      if (locked) return; // skip locked rows

      var cur = parseNum($tr.find('.cur-price').text());
      var newPrice = cur + fixed + (cur * (percent / 100));
      $tr.find('.new-price').val(round4(newPrice));
    });
  }

  // Lock label text toggle
  $(document).on('change', '.lock-row', function(){
    var $lbl = $(this).closest('.rate-lock').find('span');
    $lbl.text(this.checked ? 'Locked' : 'Unlock');
  });

  // Auto-apply on input of fixed/percent
  // basic binding (kept for safety) — main binding re-attaches on shown.bs.modal below
  $(document).on('input', '#rateFixedInc, #ratePercentInc', applyIncrementsToRows);

  // Manual edits should auto-round on blur
  $(document).on('blur', '#bulkRatesTable .new-price', function(){
    var v = parseNum($(this).val());
    $(this).val(round4(v));
  });

  // Clear increments & reset to current price (rounded)
  $('#rateClearAll').on('click', function(e){
    e.preventDefault();
    $('#rateFixedInc').val('');
    $('#ratePercentInc').val('');
    $('#bulkRatesTable tbody tr').each(function(){
      var cur = parseNum($(this).find('.cur-price').text());
      $(this).find('.new-price').val(round4(cur));
    });
  });

})();
</script>
<script>
(function(){
  // Reuse helpers if already defined
  function round4(n){ var x=parseFloat(n); if(!isFinite(x)) x=0; x=Math.max(0.01,x); return parseFloat(x.toFixed(4)); }
  function parseNum(s){ if(typeof s==='number') return s; return parseFloat(String(s).replace(',', '.'))||0; }

  // Rebind handlers when modal is shown to make auto-apply bulletproof
  $('#bulkEditRatesTableModal').off('shown.bs.modal.rebind').on('shown.bs.modal.rebind', function(){
    // reattach multi-event binding
    $('#rateFixedInc, #ratePercentInc')
      .off('.livecalc')
      .on('input.livecalc keyup.livecalc change.livecalc', function(){
        var fixed   = parseNum($('#rateFixedInc').val());
        var percent = parseNum($('#ratePercentInc').val());
        $('#bulkRatesTable tbody tr').each(function(){
          var $tr = $(this);
          if ($tr.find('.lock-row').prop('checked')) return;
          var cur = parseNum($tr.find('.cur-price').text());
          var newPrice = cur + fixed + (cur * (percent/100));
          $tr.find('.new-price').val(round4(newPrice));
        });
      });

    // First pass apply
    $('#rateFixedInc').trigger('input');
  });

  // Apply now button
  $(document).off('click.rateApplyNow').on('click.rateApplyNow', '#rateApplyNow', function(e){ e.preventDefault(); $('#rateFixedInc').trigger('input'); });

  // Keep manual rounding on blur
  $(document).off('blur.round4', '#bulkRatesTable .new-price')
             .on('blur.round4', '#bulkRatesTable .new-price', function(){ var v = parseNum($(this).val()); $(this).val(round4(v)); });

})();
</script>
<script>
  // NOTE: Assign Category logic is centralized in js/admin/script.js to avoid duplication.
  // The old inline handler was removed to keep a single source of truth. The global
  // handler will populate #bulkTargetCategory and show the modal.

  // To maintain compatibility for pages that directly call this inline code, keep
  // a no-op fallback: if user clicks the assign button without the centralized
  // script loaded, provide a simple behavior that opens the modal and populates
  // categories using .category-name only.


  if (typeof App === 'undefined' || !App) {
    $('.bulk-assign-category').on('click', function(){
      var $sel = $('#bulkTargetCategory').empty();
      $('div.categories').each(function(){
        var cid = $(this).data('id');
        var name = $(this).find('.category-name').first().text().trim();
        if (cid) $sel.append($('<option/>',{value: cid, text: name}));
      });
      $('#bulkAssignCategoryModal').modal('show');
    });

    $('#bulkAssignCategorySubmit').on('click', function(){
      var target = $('#bulkTargetCategory').val();
      if (!target) return;
      $('#bulkStatus').val('assign_category');
      $('#bulkTargetCategoryInput').val(target);
      $('#bulkAssignCategoryModal').modal('hide');
      // Use confirm modal instead of immediate submit
      $('#confirmYes').removeAttr('href');
      $('#confirmChange').modal('show');
    });
  }

  // Drip enable/disable (use modal confirm flow)
  $('.bulk-drip').off('click').on('click', function(e){
    e.preventDefault();
    $('#bulkStatus').val('bulk_drip');
    $('#bulkDripValueInput').val($(this).data('value'));
    $('#confirmYes').removeAttr('href');
    $('#confirmChange').modal('show');
  });

  // Sort by asc/desc (by price) — use modal confirm flow
  $('.bulk-sort').off('click').on('click', function(e){
    e.preventDefault();
    $('#bulkStatus').val('bulk_sort');
    $('#bulkSortOrderInput').val($(this).data('order'));
    $('#confirmYes').removeAttr('href');
    $('#confirmChange').modal('show');
  });

  // legacy bulk edit rates handler removed. New handler appended after this script.

  // Basic bulk order actions (activate/deactivate/reset/delete)
  $('.bulkorder').on('click', function(e){
    e.preventDefault();
    $('#bulkStatus').val($(this).data('type'));
    // Show confirmation modal to allow user to confirm bulk action
    $('#confirmYes').removeAttr('href');
    $('#confirmChange').modal('show');
  });

  // Ensure confirm modal copies href when opened from links
  $('#confirmChange').on('show.bs.modal', function(e){
    var href = (e.relatedTarget && $(e.relatedTarget).data('href')) ? $(e.relatedTarget).data('href') : '';
    $('#confirmYes').attr('href', href);

    // Ensure modal is properly displayed
    setTimeout(function() {
      $('#confirmChange').css('display', 'block');
      $('.modal-backdrop').css('opacity', '0.5');
    }, 100);
  });

</script>

<script>
$(document).ready(function() {
    // Prevent dropdown from closing on search click
    $('#provider-search').on('click', function(e) {
        e.stopPropagation();
    });

    // Provider search functionality
    $('#provider-search').on('keyup', function() {
        var value = $(this).val().toLowerCase();
        $(this).closest('.dropdown-menu').find('li').not(':first-child').filter(function() {
            $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
        });
    });

    // Filtering logic
    $('.filter-option').on('click', function(e) {
        e.preventDefault();
        var filter = $(this).data('filter');
        var value = $(this).data('value');
        var url = new URL(window.location.href);
        url.searchParams.set(filter, value);
        window.location.href = url.toString();
    });

    // z-index fix for header dropdowns
    $('.filter-wrapper').on('show.bs.dropdown', function () {
      $(this).closest('th').addClass('th-dropdown-open');
    }).on('hidden.bs.dropdown', function () {
      $(this).closest('th').removeClass('th-dropdown-open');
    });

    // AJAX handler for service actions (Activate/Disable/Reset Discounts)
    $(document).on('click', '.ajax-service-action', function(e) {
        e.preventDefault();
        var $btn = $(this);

        // Use .attr() to get the initial value from the DOM to ensure consistency
        var url = $btn.attr('data-url');
        var action = $btn.attr('data-action');
        var id = $btn.attr('data-id');
        var isActivationAction = (action === 'service-active');

        // IMPORTANT: The dropdown menu may be portaled to <body>, so $btn.closest('tr') won't work.
        // Instead, find the row by the service ID stored in data-id attribute.
        var $row = $('tr[data-id="service-' + id + '"]');

        if (!url) return;
        if (!$row.length) {
            console.error('Could not find row for service ID:', id);
            return;
        }

        var $loadingOverlay = $('#serviceActionLoading');
        if (isActivationAction && $loadingOverlay.length) {
            $loadingOverlay.removeClass('hidden');
        }

        $.ajax({
            url: url,
            type: 'POST',
            dataType: 'json',
            data: { ajax: 1, csrf_token: $('meta[name="csrf-token"]').attr('content') || '' }, // Identify as AJAX request
            success: function(res) {
                if(res.success) {
                    // Find the button inside the actual row (not the portaled one)
                    var $rowBtn = $row.find('.ajax-service-action[data-id="' + id + '"][data-action="' + action + '"], .ajax-service-action[data-id="' + id + '"][data-action="service-active"], .ajax-service-action[data-id="' + id + '"][data-action="service-deactive"]').first();

                    // Update UI based on action
                    if(action === 'service-active') {
                        // Was inactive, now active
                        var $statusCell = $row.find('.service-block__visibility .service-block__status-text');
                        $statusCell.html('<span>Enabled</span>');
                        $row.removeClass('grey');

                        // Update button text and attributes (both the clicked one and the one in the row)
                        $btn.text('Disable Service');
                        $btn.attr('data-action', 'service-deactive');
                        $btn.data('action', 'service-deactive');
                        var newUrl = url.replace('service-active', 'service-deactive');
                        $btn.attr('data-url', newUrl);
                        $btn.data('url', newUrl);

                        // Also update the button in the row if different
                        if ($rowBtn.length && $rowBtn[0] !== $btn[0]) {
                            $rowBtn.text('Disable Service');
                            $rowBtn.attr('data-action', 'service-deactive');
                            $rowBtn.data('action', 'service-deactive');
                            $rowBtn.attr('data-url', newUrl);
                            $rowBtn.data('url', newUrl);
                        }

                    } else if(action === 'service-deactive') {
                        // Was active, now inactive
                        var $statusCell = $row.find('.service-block__visibility .service-block__status-text');
                        $statusCell.html('<span>Disabled</span>');
                        $row.addClass('grey');

                        // Update button text and attributes
                        $btn.text('Activate Service');
                        $btn.attr('data-action', 'service-active');
                        $btn.data('action', 'service-active');
                        var newUrl = url.replace('service-deactive', 'service-active');
                        $btn.attr('data-url', newUrl);
                        $btn.data('url', newUrl);

                        // Also update the button in the row if different
                        if ($rowBtn.length && $rowBtn[0] !== $btn[0]) {
                            $rowBtn.text('Activate Service');
                            $rowBtn.attr('data-action', 'service-active');
                            $rowBtn.data('action', 'service-active');
                            $rowBtn.attr('data-url', newUrl);
                            $rowBtn.data('url', newUrl);
                        }
                    } else if(action === 'del_price') {
                        // Just show success toast
                    }

                    // Show success toast
                    if (typeof $.toast === 'function') {
                        $.toast({
                            heading: 'Success',
                            text: res.message || 'Action completed successfully',
                            icon: 'success',
                            loader: true,
                            loaderBg: '#9EC600'
                        });
                    } else {
                        // Fallback: show a simple alert or console log
                        console.log('Success:', res.message || 'Action completed successfully');
                    }
                } else {
                    if (res.warning_modal) {
                        $('#warningModalBody').text(res.message);
                        $('#warningModal').modal('show');
                    } else {
                        alert(res.message || 'Action failed');
                    }
                }
            },
            error: function(xhr, status, err) {
                console.error("Action failed", err);
                alert("An error occurred while processing the request.");
            },
            complete: function() {
                if (isActivationAction && $loadingOverlay.length) {
                    $loadingOverlay.addClass('hidden');
                }
            }
        });
    });

    // AJAX handler for Bulk Actions (Form Submit)
    // Intercepts the form submit triggered by script.js when "Yes" is clicked
    $(document).on('submit', '#changebulkForm', function(e) {
        e.preventDefault();
        var form = $(this);
        var action = $('#bulkStatus').val();
        var formData = form.serialize() + '&ajax=1';

        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(res) {
               $('#confirmChange').modal('hide');
               if (res.success) {
                   // Handle UI updates based on action
                   var selected = [];
                   $('input.selectOrder:checked').each(function() {
                       selected.push($(this).attr('id').replace('svc-', ''));
                   });

                   if (action === 'del_service') {
                        var removedCount = 0;
                        var disabledSet = {};
                        $.each(res.disabled_ids || [], function(i, did) { disabledSet[String(did)] = true; });
                        selected = $.grep(selected, function(id) {
                            if (disabledSet[String(id)]) {
                                var $dr = $('tr[data-id="service-' + id + '"]');
                                $dr.addClass('grey');
                                $dr.find('.service-block__visibility .service-block__status-text').html('<span>Disabled</span>');
                                return false;
                            }
                            return true;
                        });
                        $.each(selected, function(i, id) {
                            $('tr[data-id="service-' + id + '"]').fadeOut(300, function(){
                                $(this).remove();
                                removedCount++;
                                if (removedCount === selected.length) {
                                    updateCategoryStates();
                                }
                            });
                        });
                   } else if (action === 'active') {
                       $.each(selected, function(i, id) {
                           var $row = $('tr[data-id="service-' + id + '"]');
                           $row.removeClass('grey');
                           $row.find('.service-block__visibility .service-block__status-text').html('<span>Enabled</span>');

                           var $btn = $row.find('.ajax-service-action[data-action="service-active"]');
                           if ($btn.length) {
                               $btn.text('Disable Service');
                               $btn.attr('data-action', 'service-deactive');
                               $btn.data('action', 'service-deactive');
                               var newUrl = $btn.attr('data-url').replace('service-active', 'service-deactive');
                               $btn.attr('data-url', newUrl);
                               $btn.data('url', newUrl);
                           }
                       });
                   } else if (action === 'deactive') {
                       $.each(selected, function(i, id) {
                           var $row = $('tr[data-id="service-' + id + '"]');
                           $row.addClass('grey');
                           $row.find('.service-block__visibility .service-block__status-text').html('<span>Disabled</span>');

                           var $btn = $row.find('.ajax-service-action[data-action="service-deactive"]');
                           if ($btn.length) {
                               $btn.text('Activate Service');
                               $btn.attr('data-action', 'service-active');
                               $btn.data('action', 'service-active');
                               var newUrl = $btn.attr('data-url').replace('service-deactive', 'service-active');
                               $btn.attr('data-url', newUrl);
                               $btn.data('url', newUrl);
                           }
                       });
                   } else if (action === 'assign_category') {
                       var targetCatId = $('#bulkTargetCategoryInput').val();
                       var $targetBlock = $('.categories[data-id="' + targetCatId + '"]');
                       var $targetTbody = $targetBlock.find('tbody.service-sortable');

                       if ($targetTbody.length) {
                           var targetTableClass = $targetBlock.find('table').attr('class') || '';
                           var match = targetTableClass.match(/Servicecategory-(\d+)/);
                           var targetC = match ? match[1] : targetCatId;

                           var movedCount = 0;
                           $.each(selected, function(i, id) {
                               var $row = $('tr[data-id="service-' + id + '"]');
                               var oldId = $row.attr('id');
                               if (oldId && oldId.indexOf('serviceshowcategory-') === 0) {
                                   var parts = oldId.split('-');
                                   if (parts.length >= 3) {
                                       parts[1] = targetC;
                                       $row.attr('id', parts.join('-'));
                                   }
                               }
                               $row.attr('data-category', 'category-' + targetC);
                               $row.fadeOut(300, function() {
                                   $(this).appendTo($targetTbody).fadeIn(300);
                                   movedCount++;
                                   if (movedCount === selected.length) {
                                       updateCategoryStates();
                                   }
                               });
                           });
                       } else {
                           location.reload();
                           return;
                       }
                   } else if (action === 'bulk_drip') {
                       var val = $('#bulkDripValueInput').val();
                       $.each(selected, function(i, id) {
                           var $row = $('tr[data-id="service-' + id + '"]');
                           var $typeCell = $row.find('.service-block__type');
                           var $icon = $typeCell.find('.fa-tint');
                           if (val === "2") {
                               if ($icon.length === 0) {
                                   $typeCell.append(' <i class="fa fa-tint" title="Drip-feed enabled"></i>');
                               }
                           } else {
                               $icon.remove();
                           }
                       });
                   } else if (action === 'bulk_sort') {
                       if (res.updates && res.updates.length > 0) {
                           $.each(res.updates, function(i, item) {
                               var $catBlock = $('.categories[data-id="' + item.id + '"]');
                               var $tbody = $catBlock.find('tbody.service-sortable');

                               if ($tbody.length) {
                                   var tableClass = $catBlock.find('table').attr('class') || '';
                                   var match = tableClass.match(/Servicecategory-(\d+)/);
                                   var c = match ? match[1] : item.id;

                                   var rowHtml = item.html.replace(/\{C\}/g, c);
                                   $tbody.html(rowHtml);
                               }
                           });
                           if (typeof $.toast === 'function') {
                                $.toast({
                                    heading: 'Success',
                                    text: res.message || 'Bulk sort completed',
                                    icon: 'success',
                                    loader: true,
                                    loaderBg: '#9EC600'
                                });
                            }
                       } else {
                           location.reload();
                       }
                       return;
                   }

                   if (typeof $.toast === 'function') {
                        $.toast({
                            heading: 'Success',
                            text: res.message || 'Bulk action completed',
                            icon: 'success',
                            loader: true,
                            loaderBg: '#9EC600'
                        });
                    }
               } else {
                   alert(res.message || 'Bulk action failed');
               }
            },
            error: function() {
                $('#confirmChange').modal('hide');
                alert('An error occurred during bulk action.');
            }
        });
    });

    // AJAX handler for confirm modal (Single Delete Only)
    $(document).on('click', '#confirmYes', function(e) {
        var href = $(this).attr('href');

        // Only handle if it's a single action (href is present)
        // Bulk actions have no href and are handled by script.js triggering form submit (handled above)
        if (href && href !== '#' && href !== '') {
            // Single Action (Delete Service OR Delete Category)
            if (href.indexOf('services/delete') !== -1 || href.indexOf('services/del_cate') !== -1) {
                e.preventDefault();
                $.ajax({
                    url: href,
                    type: 'POST',
                    data: { ajax: 1, csrf_token: $('meta[name="csrf-token"]').attr('content') || '' },
                    dataType: 'json',
                    success: function(res) {
                        $('#confirmChange').modal('hide');
                        if (res.success && res.disabled && href.indexOf('services/delete') !== -1) {
                            var dm = href.match(/delete\/(\d+)/);
                            if (dm) {
                                var $dr = $('tr[data-id="service-' + dm[1] + '"]');
                                $dr.addClass('grey');
                                $dr.find('.service-block__visibility .service-block__status-text').html('<span>Disabled</span>');
                            }
                            if (typeof $.toast === 'function') {
                                $.toast({heading: 'Notice', text: res.message, icon: 'info', loader: true, loaderBg: '#9EC600'});
                            }
                        } else if (res.success) {
                            if (href.indexOf('services/delete') !== -1) {
                                // Service delete
                                var parts = href.split('/');
                                var id = parts[parts.length - 1];
                                if (!id || isNaN(id)) {
                                    var match = href.match(/delete\/(\d+)/);
                                    if (match) id = match[1];
                                }
                                if (id) {
                                    $('tr[data-id="service-' + id + '"]').fadeOut(300, function(){
                                        $(this).remove();
                                        updateCategoryStates();
                                    });
                                }
                            } else {
                                // Category delete
                                var parts = href.split('/');
                                var id = parts[parts.length - 1];
                                if (id && !isNaN(id)) {
                                    $('.categories[data-id="' + id + '"]').fadeOut(300, function(){ $(this).remove(); });
                                } else {
                                    location.reload();
                                }
                            }

                            if (typeof $.toast === 'function') {
                                $.toast({
                                    heading: 'Success',
                                    text: res.message || 'Deleted successfully',
                                    icon: 'success',
                                    loader: true,
                                    loaderBg: '#9EC600'
                                });
                            }
                        } else {
                            alert(res.message || 'Delete failed');
                        }
                    },
                    error: function() {
                        $('#confirmChange').modal('hide');
                        alert('An error occurred during deletion.');
                    }
                });
            }
        }
    });

    // Generic AJAX handler for Duplicate and Category Active/Deactive
    $(document).on('click', 'a[href*="services/duplicate/"], a[href*="services/category-active/"], a[href*="services/category-deactive/"]', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var href = $btn.attr('href');

        $.ajax({
            url: href,
            type: 'POST',
            data: { ajax: 1, csrf_token: $('meta[name="csrf-token"]').attr('content') || '' },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    if (href.indexOf('duplicate') !== -1) {
                        if (res.html && res.category_id) {
                           // Find the category table
                           // We need to find the table inside .categories[data-id="catId"]
                           var $catBlock = $('.categories[data-id="' + res.category_id + '"]');
                           var $tbody = $catBlock.find('tbody.service-sortable');

                           if ($tbody.length) {
                               // We need to replace {C} with the category index used in that block
                               // The table usually has class Servicecategory-N
                               var tableClass = $catBlock.find('table').attr('class') || '';
                               var match = tableClass.match(/Servicecategory-(\d+)/);
                               var c = match ? match[1] : res.category_id;

                               var rowHtml = res.html.replace(/\{C\}/g, c);

                               // Append and highlight
                               var $newRow = $(rowHtml).hide();
                               $tbody.append($newRow);
                               $newRow.fadeIn(500);

                               // Update collapse count if present
                               var $collapseBtn = $catBlock.find('[id^="collapedAdd-"]');
                               if ($collapseBtn.length) {
                                   var count = parseInt($collapseBtn.attr('data-count') || 0) + 1;
                                   $collapseBtn.attr('data-count', count);
                               }
                               updateCategoryStates();
                           } else {
                               // Fallback if table not found (shouldn't happen usually)
                               location.reload();
                           }
                        } else {
                             // Fallback if no HTML returned
                             location.reload();
                        }
                    } else if (href.indexOf('category-active') !== -1) {
                        var $catContainer = $btn.closest('.categories').find('.service-block__category');
                        $catContainer.removeClass('grey');
                        $btn.text('Disable Category');
                        $btn.attr('href', href.replace('category-active', 'category-deactive'));
                    } else if (href.indexOf('category-deactive') !== -1) {
                        var $catContainer = $btn.closest('.categories').find('.service-block__category');
                        $catContainer.addClass('grey');
                        $btn.text('Activate Category');
                        $btn.attr('href', href.replace('category-deactive', 'category-active'));
                    }

                    if (typeof $.toast === 'function') {
                        $.toast({
                            heading: 'Success',
                            text: res.message || 'Action completed successfully',
                            icon: 'success',
                            loader: true,
                            loaderBg: '#9EC600'
                        });
                    }
                } else {
                    alert(res.message || 'Action failed');
                }
            },
            error: function() {
                alert('An error occurred.');
            }
        });
    });

    // ========================================
    // AJAX FORM HANDLER FOR ALL MODAL FORMS
    // Handles: Add Service, Edit Service, Add Category, Edit Category, Edit Description, Add Subscription, Import Services
    // ========================================
    $(document).on('submit', '#modalDiv form', function(e) {
        e.preventDefault();
        var $form = $(this);
        var actionUrl = $form.attr('action');
        var $submitBtn = $form.find('button[type="submit"], input[type="submit"]');
        var originalBtnText = $submitBtn.html();

        // Show loading state
        $submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Processing...');

        // Clear previous alerts
        $form.find('.alert').remove();

        // Serialize form data
        var formData = $form.serialize();

        // Add ajax flag
        if (formData.indexOf('ajax=') === -1) {
            formData += '&ajax=1';
        }

        $.ajax({
            url: actionUrl,
            type: $form.attr('method') || 'POST',
            data: formData,
            dataType: 'json',
            success: function(res) {
                $submitBtn.prop('disabled', false).html(originalBtnText);

                // Normalize response keys
                var status = res.s || res.t || res.status || '';
                var message = res.m || res.message || '';
                var redirect = res.r || res.redirect || '';

                if (status === 'success') {
                    // UI Update for Edit Category
                    if (actionUrl.indexOf('edit-category') !== -1 && res.id && res.name) {
                         var $catBlock = $('.categories[data-id="' + res.id + '"]');
                         var $title = $catBlock.find('.service-block__category-title');
                         $title.find('.category-name').text(res.name);

                         var $iconSpan = $title.find('.category-icon');
                         if ($iconSpan.length) $iconSpan.remove();

                         if (res.icon) {
                             var iconHtml = '<span class="category-icon" style="margin-right: 8px;">';
                             if (res.icon.indexOf('fa-') !== -1) {
                                 iconHtml += '<i class="' + res.icon + '" style="font-size: 16px; font-family: \'Font Awesome 6 Free\', \'Font Awesome 6 Brands\'; font-weight: normal;"></i>';
                             } else if (res.icon.match(/\.(jpeg|jpg|gif|png)$/)) {
                                 iconHtml += '<img src="' + res.icon + '" style="width: 20px; height: 20px; object-fit: contain; vertical-align: middle;">';
                             } else {
                                 iconHtml += res.icon;
                             }
                             iconHtml += '</span>';

                             var $lock = $title.find('.fa-lock').parent();
                             if ($lock.length) { $lock.after(iconHtml); }
                             else {
                                 var $handle = $title.find('.service-block__drag');
                                 if ($handle.length) { $handle.after(iconHtml); }
                                 else { $title.prepend(iconHtml); }
                             }
                         }

                         $('#modalDiv').modal('hide');
                         if (typeof $.toast === 'function') $.toast({heading:'Success', text:'Category updated', icon:'success', loader:true, loaderBg:'#9EC600'});
                         return;
                    }

                    // Show success message
                    if (typeof $.toast === 'function') {
                        $.toast({
                            heading: 'Success',
                            text: message || 'Operation completed successfully',
                            icon: 'success',
                            loader: true,
                            loaderBg: '#9EC600'
                        });
                    }

                    // Close modal
                    $('#modalDiv').modal('hide');

                    // Reload page to show changes (for Create/Update operations, we need to refresh to see new data)
                    // In future, this could be enhanced to update specific rows without full reload
                    setTimeout(function() {
                        if (redirect) {
                            window.location.href = redirect;
                        } else {
                            window.location.reload();
                        }
                    }, 500);

                } else {
                    // Show error message in form
                    var errorMsg = '<div class="alert alert-danger dismissible">' + message + '</div>';
                    $form.prepend(errorMsg);
                }
            },
            error: function() {
                $submitBtn.prop('disabled', false).html(originalBtnText);
                $form.prepend('<div class="alert alert-danger">An error occurred while communicating with the server.</div>');
            }
        });
    });

    // ========================================
    // HEADER DROPDOWN Z-INDEX FIX
    // ========================================
    // When a dropdown in the sticky header is opened, we must elevate the z-index of the PARENT <th>
    // so that the menu is not hidden behind subsequent sticky <th> elements.
    $('.service-block__header thead th .dropdown, .service-block__header thead th .filter-wrapper').on('show.bs.dropdown', function () {
        $(this).closest('th').addClass('th-dropdown-open');
    });

    $('.service-block__header thead th .dropdown, .service-block__header thead th .filter-wrapper').on('hide.bs.dropdown', function () {
        $(this).closest('th').removeClass('th-dropdown-open');
    });

}); // End document.ready

</script>


<style>
/* Keep the Service Type header (and its button) above adjacent headers */
.service-block__header thead th.service-block__type {
  z-index: 60 !important;     /* higher than the default 10 and provider */
}

/* Extra safety: raise while hovered/focused/open */
.service-block__header thead th.service-block__type:hover,
.service-block__header thead th.service-block__type:focus-within,
.service-block__header thead th.service-block__type.th-dropdown-open {
  z-index: 70 !important;
}

/* (Optional) to avoid any chance the Provider header wins during its own dropdown */
.service-block__header thead th.service-block__provider { z-index: 50; }
</style>

<style>
.service-action-loading {
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(255, 255, 255, 0.7);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  z-index: 2147483001; /* higher than dropdown portals */
}
.service-action-loading.hidden {
  display: none !important;
}
.service-action-loading .spinner {
  width: 60px;
  height: 60px;
  border: 6px solid #f2f2f2;
  border-top-color: #3498db;
  border-radius: 50%;
  animation: service-action-spin 0.9s linear infinite;
  margin-bottom: 12px;
}
.service-action-loading .spinner-text {
  font-size: 15px;
  color: #34495e;
  font-weight: 500;
}
@keyframes service-action-spin {
  from { transform: rotate(0deg); }
  to { transform: rotate(360deg); }
}
</style>

</body>
</html>
