<?php ob_start(); ?>
<!--orders.php (View Side)-->

<!-- Include Required CSS/JS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<link rel="stylesheet" href="/assets/css/admin/tables.css?v=20261112">
<style>
/* =========================
   ORDERS TABLE — CLEAN BASE
   ========================= */

#loading-overlay {
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(255, 255, 255, 0.7);
  z-index: 9999;
  display: none;
  justify-content: center;
  align-items: center;
}

#loading-overlay .fa-spinner {
  font-size: 40px;
  color: #337ab7;
}







@media (max-width: 1200px){
  .table.order-table { font-size: 12.5px; }
  .table.order-table th, .table.order-table td { padding: 7px 8px; }
  .table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { max-width: 150px; min-width: 120px; }
  .table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { max-width: 200px; min-width: 150px; }
}
@media (max-width: 992px){
  .table.order-table { font-size: 12px; }
  .table.order-table th, .table.order-table td { padding: 6px 8px; }
  .table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { max-width: 120px; min-width: 100px; }
  .table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { max-width: 180px; min-width: 120px; }
}

/* Keep the Actions column compact */
.service-block__action { white-space: nowrap; }

/* Monospace for numeric IDs for legibility */
.cell--mono { font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; }

/* Bottom subtext inside a cell, neatly anchored */
.table.order-table td.td-has-sub { position: relative; padding-bottom: 28px; }
.table.order-table td.td-has-sub .sub {
  position: absolute; left: 10px; right: 10px; bottom: 6px;
  color: #8b8b8b; font-size: 12px; margin: 0;
}

/* Long links wrap & show an "open" icon on hover */
.cell--link {
  position: relative;
  max-width: 0;
  width: 100%;
}
.cell--link .link-wrap {
  display: flex;
  align-items: center;
  gap: 6px;
  word-wrap: break-word;
  word-break: break-all;
  overflow-wrap: break-word;
  white-space: normal;
  line-height: 1.3;
}
.cell--link .link-text {
  word-wrap: break-word;
  word-break: break-all;
  overflow-wrap: break-word;
  white-space: normal;
  flex: 1;
  min-width: 0;
}
.cell--link .link-open-icon {
  opacity: 0;
  pointer-events: none;
  transition: opacity .15s ease-in-out;
  display: inline-flex;
  margin-left: 6px;
  line-height: 1;
  flex-shrink: 0;
}
.table.order-table tbody tr:hover td.cell--link .link-open-icon {
  opacity: 1;
  pointer-events: auto;
}

/* Service cell layout */
.service-cell {
  line-height: 1.3;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}
.service-cell .id-badge {
  display: inline-block; min-width: 40px; text-align: center;
  background: #f1f1f1; border-radius: 3px; padding: 2px 6px; margin-right: 6px;
  font-size: 12px; color: #555;
  flex-shrink: 0;
}
.service-cell .title {
  font-weight: 500;
  word-wrap: break-word;
  overflow-wrap: break-word;
  white-space: normal;
}

/* ======= TOOLBAR small tidy ======= */
.orders-toolbar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
.orders-toolbar__left { display: flex; flex-wrap: wrap; gap: 6px; }
.orders-toolbar__right { display: flex; align-items: center; gap: 12px; }
.orders-toolbar__right .orders-search-form { display: flex; align-items: center; gap: 0; font-size: 14px; }
#exportCsvLink:hover { text-decoration: underline !important; }
.orders-toolbar .input-group > .form-control { min-width: 220px; }
.orders-search__select, .orders-search__input, .orders-search__btn { height: 34px; margin: 0; }
.orders-search__select { border-radius: 0; }
.orders-search__input {
  border-radius: 0; min-width: 260px; border-right: 0;
  padding-left: 32px; /* room for icon */
}
.orders-search__btn { border-top-left-radius: 0; border-bottom-left-radius: 0; line-height: 1.42857143; padding: 6px 12px; }
.search-input-wrapper { position: relative; display: inline-block; }
.search-input-wrapper .search-icon {
  position: absolute; top: 50%; left: 10px; transform: translateY(-50%);
  color: #aaa; pointer-events: none; font-size: 14px;
}

/* ==============================
   SERVICE FILTER DROPDOWN (SCOPED)
   ============================== */

#serviceDropdown { position: relative; }
.table.order-table thead #serviceDropdown .dropdown-menu { z-index: 3000; } /* above table header */
#serviceDropdown .dropdown-toggle { text-align: left; }

/* Menu box */
#serviceDropdown .dropdown-menu {
  position: absolute; top: 100%; left: 0;
  min-width: 520px;
  max-width: min(680px, calc(100vw - 32px));
  margin: 4px 0 0;
  padding: 0;
  border: 1px solid #ddd; border-radius: 4px; background: #fff;
  box-shadow: 0 6px 18px rgba(0,0,0,.12);
  z-index: 2000; overflow: hidden;
  max-height: calc(100vh - 160px); /* safe on short screens */
}

/* Sticky search header */
#serviceDropdown .dropdown-search-wrapper {
  position: sticky; top: 0; z-index: 2;
  background: #fff; padding: 8px 12px; border-bottom: 1px solid #eee;
}
#serviceDropdown .gap-cover { display: none; } /* not needed with sticky header */

/* Service search input – subtle but clear */
#serviceDropdown .dropdown-search .form-control {
  border: 1px solid #b5b5b5;
  box-shadow: none;
  border-radius: 4px;
}
#serviceDropdown .dropdown-search .form-control:focus {
  border-color: #337ab7;
  box-shadow: 0 0 0 1px rgba(51,122,183,0.15);
}

/* Scrollable list only - Flexbox container for footer sticking */
#serviceDropdown #serviceListContent {
  display: flex;
  flex-direction: column;
  max-height: calc(100vh - 220px);
  overflow: hidden; /* flex children scroll */
  padding: 0;
}

#serviceDropdown .svc-list {
  flex: 1;
  overflow-y: auto;
  padding: 8px 12px;
}

/* Service rows */
#serviceDropdown .svc-row { display: block; width: 100%; padding: 0; border-bottom: 1px solid #f5f5f5; }
#serviceDropdown .svc-row:last-child { border-bottom: 0; }
#serviceDropdown .svc-check-label {
  display: flex; align-items: flex-start; gap: 10px;
  width: 100%; padding: 10px 12px; cursor: pointer; margin: 0;
}
#serviceDropdown .svc-check-label .label-id {
  display: inline-block; min-width: 40px; text-align: center;
  background: #f1f1f1; border-radius: 4px; padding: 2px 6px; font-size: 12px; color: #555;
}
#serviceDropdown .svc-row:hover .svc-check-label { background: #f8f9fa; }
#serviceDropdown .svc-check-label input[type="checkbox"] { margin-top: 2px; }

/* Sticky footer actions - Flex item */
#serviceDropdown .svc-footer {
  position: relative;
  z-index: 10;
  background: #fff;
  border-top: 1px solid #eee;
  padding: 10px 12px;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  flex-shrink: 0;
  bottom: auto;
}
#serviceDropdown .svc-footer .btn { height: 36px; line-height: 1; border-radius: 6px; font-weight: 500; }
#serviceDropdown .svc-footer #svc-clear.btn-default { background: #f7f7f7; border: 1px solid #e6e6e6; }

/* Hard isolation from any global dropdown rules */
#serviceDropdown .dropdown-menu > li,
#serviceDropdown .dropdown-menu > li > a {
  width: auto !important; white-space: normal !important;
  overflow: visible !important; text-overflow: clip !important; display: block;
}

/* Submenu handling consolidated below */

/* Submenus in bulkbar open to the right */
.bulkbar .dropdown-menu > li.submenu-right > .dropdown-menu,
.bulkbar__panel .dropdown-menu > li.submenu-right > .dropdown-menu { left: 100%; right: auto; }

/* ==============
   SMALL DEVICES
   ============== */
@media (max-width: 768px){
  /* Let the entire table scroll horizontally without breaking layout */
  .orders-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
  /* Slightly tighten columns */
  .table.order-table th, .table.order-table td { padding: 6px; }
  /* Service dropdown menu should fit the screen */
  #serviceDropdown .dropdown-menu { min-width: calc(100vw - 24px); }
  /* Adjust first column for mobile - still compact */
  .table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 50px !important; min-width: 50px !important; }
  .checkAll-flex-container { gap: 0; }
  .action-list { font-size: 11px; gap: 4px; padding: 6px 8px; }
  .btn-xs { font-size: 10px; padding: 3px 6px; }
  .checkAll-holder { padding: 6px; }
}

  .input-group-btn .btn {
    height: 100%;
    border-radius: 0;
  }
  /* Optional: if needed, adjust the select to match the height */
  .search-select {
    height: 50px; /* Or match your form-control height */
  }

/* Target only the bulk actions version of the Change Status dropdown */
.bulkbar .dropdown-submenu,
.bulkbar__panel .dropdown-submenu,
.bulk-actions .dropdown-submenu {
  position: relative;
}

.bulkbar .dropdown-submenu > .submenu_drop,
.bulkbar__panel .dropdown-submenu > .submenu_drop,
.bulk-actions .dropdown-submenu > .submenu_drop {
  position: absolute;
  top: 0;                     /* align tops exactly */
  left: 100%;                 /* stick directly to the right edge */
  margin: 0;                  /* kill vertical/horizontal gap */
  border-top-left-radius: 0;  /* optional: seamless corner */
  display: none;
  min-width: 180px;
}

.bulkbar .dropdown-submenu:hover > .submenu_drop,
.bulkbar__panel .dropdown-submenu:hover > .submenu_drop,
.bulk-actions .dropdown-submenu:hover > .submenu_drop {
  display: block;
}

/* Column widths */
.table.order-table th:nth-child(1), .table.order-table td:nth-child(1) { width: 60px !important; min-width: 60px !important; position: relative; z-index: 10; }
.table.order-table th:nth-child(2), .table.order-table td:nth-child(2) { width: 72px; }
.table.order-table th:nth-child(3), .table.order-table td:nth-child(3) { width: 110px; }
.table.order-table th:nth-child(4), .table.order-table td:nth-child(4) { width: 110px; }
.table.order-table th:nth-child(5), .table.order-table td:nth-child(5) { width: auto; }
.table.order-table th:nth-child(6), .table.order-table td:nth-child(6) { width: 88px; }
.table.order-table th:nth-child(7), .table.order-table td:nth-child(7) { width: 80px; }
.table.order-table th:nth-child(8), .table.order-table td:nth-child(8) { width: 260px; }
.table.order-table th:nth-child(9), .table.order-table td:nth-child(9) { width: 110px; }
.table.order-table th:nth-child(10), .table.order-table td:nth-child(10) { width: 90px; }
.table.order-table th:nth-child(11), .table.order-table td:nth-child(11) { width: 150px; }
.table.order-table th:nth-child(12), .table.order-table td:nth-child(12) { width: 110px; }
.table.order-table th:nth-child(13), .table.order-table td:nth-child(13) { width: 90px; }

/* Grouped bulk bar — checkbox + panel share a single border box */
.bulkbar {
  display: inline-flex;
  align-items: center;
  position: relative;
  z-index: 100;
}

/* Left chip (checkbox) */
.bulkbar__check {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 8px 12px;
  height: 40px;
  min-height: 40px;
  background: #fff;
  border: 1px solid #e9ecef;
  border-right: 0; /* fuse with panel */
  border-radius: 4px 0 0 4px;
  cursor: pointer;
  margin: 0; /* remove default label margin */
}

/* Right pill (count + actions) */
.bulkbar__panel {
  display: none; /* Hidden by default */
  align-items: center;
  gap: 8px;
  padding: 4px 12px;
  height: 40px;
  min-height: 40px;
  background: #fff;
  border: 1px solid #e9ecef;
  border-left: 0; /* fuse with checkbox chip */
  border-radius: 0 4px 4px 0;
  box-shadow: 0 2px 8px rgba(0,0,0,.1);
  white-space: nowrap;
  font-size: 12px;
  color: #495057;
}

/* When any rows are checked, show the panel */
.bulk-actions-visible .bulkbar__panel {
  display: inline-flex;
}

/* Ensure checkbox input aligns properly */
.bulkbar__check input[type="checkbox"] {
  margin: 0;
  vertical-align: middle;
  width: 18px;
  height: 16px;
}

.action-block .dropdown-menu {
  z-index: 3000;
  min-width: 180px;
}

.bulk-actions .dropdown-menu > li.dropdown-submenu > .dropdown-menu {
  z-index: 3001;
}

/* Ensure the first header cell has proper z-index and positioning */
.table.order-table thead th:nth-child(1) {
  position: relative;
  z-index: 50;
  overflow: visible;
}

/* Make sure dropdown menus appear above all other table content */
.checkAll-flex-container .dropdown {
  position: relative;
  z-index: 100;
}

.checkAll-flex-container .dropdown-menu {
  z-index: 3000;
}


      .input-group-btn .btn {
    height: 100%;
    border-radius: 0;
  }
  /* Optional: if needed, adjust the select to match the height */
  .search-select {
    height: 50px; /* Or match your form-control height */
  }

/*.dropdown-submenu { position: relative; }*/
/*.dropdown-submenu > .dropdown-menu {*/
/*  position: absolute;*/
/*  top: 0;*/
/*  left: 100%;*/
/*  margin-top: -1px;*/
/*  margin-left: 0;*/
/*  z-index: 2000;*/
/*  display: none;*/
/*}*/

/*.dropdown-submenu:hover > .dropdown-menu { display: block; }*/


/* Ensure parent action menu can show nested menus */
.action-block .dropdown,
.action-block .dropdown .dropdown-menu {
  overflow: visible !important;
}

/* Legacy submenu right nudges removed */

/* ------------- PER-ROW OPTIONS (open to the LEFT) ------------- */
.service-block__action .dropdown-menu > li.dropdown-submenu {
  position: relative !important;
}
.service-block__action .dropdown-menu > li.dropdown-submenu > .dropdown-menu,
.service-block__action .dropdown-menu > li.dropdown-submenu > .submenu_drop {
  position: absolute !important;
  top: 0 !important;
  right: 100% !important;  /* Force open to the LEFT to avoid overlapping */
  left: auto !important;
  margin-top: -1px !important;
  margin-right: -1px !important;
  display: none;
  min-width: 220px;
  z-index: 4000 !important;
  box-shadow: -2px 2px 10px rgba(0,0,0,0.1) !important;
}
.service-block__action .dropdown-menu > li.dropdown-submenu:hover > .dropdown-menu,
.service-block__action .dropdown-menu > li.dropdown-submenu:hover > .submenu_drop {
  display: block !important;
}

/* Touch and keyboard users cannot hover, so the same submenus also open on
   click via the .open class toggled in assets/js/admin/script.js. */
.bulkbar__panel .dropdown-submenu.open > .dropdown-menu,
.bulkbar__panel .dropdown-submenu.open > .submenu_drop,
.service-block__action .dropdown-menu > li.dropdown-submenu.open > .dropdown-menu,
.service-block__action .dropdown-menu > li.dropdown-submenu.open > .submenu_drop {
  display: block !important;
}
.bulkbar__panel .dropdown-submenu > a.dropdown_menu,
.service-block__action .dropdown-submenu > a.dropdown_menu {
  cursor: pointer;
}

/* Consolidated submenu styles remain below */


/* Basic table styling */
.table.order-table {
  width: 100%;
  border-collapse: collapse; /* Removes double borders */
  margin-bottom: 1rem;
  margin-top: 1rem;
  color: #212529;
}

/* Header styling */
.table.order-table thead th {
  background-color: #f8f9fa;
  padding: 15px;
  border-bottom: 2px solid #dee2e6;
  text-align: left;
}


.table.order-table th:nth-child(2),
.table.order-table td:nth-child(2) {
  width: 72px;
}

/* Use a fixed layout so column widths are enforced */
.table.order-table {
  width: 100%;            /* Full width table */
  border-collapse: collapse;
  table-layout: fixed;    /* Ensures defined widths are applied */
}

/* General cell styling */
.table.order-table th,
.table.order-table td {

  padding: 10px;          /* Padding for content inside cells */

}

/* Column 1: Checkbox column - much more logical sizing */
.table.order-table th:nth-child(1),
.table.order-table td:nth-child(1) {
  width: 60px !important;             /* much smaller, logical width */
  min-width: 60px !important;
  position: relative;
  z-index: 10;
}

/* Column 2: ID column */
.table.order-table th:nth-child(2),
.table.order-table td:nth-child(2) {
  width: 72px;             /* ID */
}

/* Column 3: User column */
.table.order-table th:nth-child(3),
.table.order-table td:nth-child(3) {
  width: 110px;             /* User */
}

/* Column 4: Charge column */
.table.order-table th:nth-child(4),
.table.order-table td:nth-child(4) {
  width: 110px;             /* Charge */
}

/* Column 5: Link column */
.table.order-table th:nth-child(5),
.table.order-table td:nth-child(5) {
  width: auto;             /* Link (flex/remaining) */
  max-width: 200px;
  min-width: 150px;
  word-wrap: break-word;
  overflow-wrap: break-word;
}

/* Column 6: Start count column */
.table.order-table th:nth-child(6),
.table.order-table td:nth-child(6) {
  width: 88px;              /* Start count */
}

/* Column 7: Quantity column */
.table.order-table th:nth-child(7),
.table.order-table td:nth-child(7) {
  width: 80px;              /* Quantity */
}

/* Column 8: Service column */
.table.order-table th:nth-child(8),
.table.order-table td:nth-child(8) {
  width: 260px;             /* Service */
  max-width: 260px;
  min-width: 200px;
  word-wrap: break-word;
  overflow-wrap: break-word;
}

/* Column 9: Status column */
.table.order-table th:nth-child(9),
.table.order-table td:nth-child(9) {
  width: 110px;              /* Status */
}

/* Column 10: Remains column */
.table.order-table th:nth-child(10),
.table.order-table td:nth-child(10) {
  width: 90px;              /* Remains */
}

/* Column 11: Created column */
.table.order-table th:nth-child(11),
.table.order-table td:nth-child(11) {
  width: 150px;              /* Created */
}

/* Column 12: Mode column */
.table.order-table th:nth-child(12),
.table.order-table td:nth-child(12) {
  width: 110px;              /* Mode */
}

/* Column 13: Actions column */
.table.order-table th:nth-child(13),
.table.order-table td:nth-child(13) {
  width: 90px;              /* Actions */
}


/* Ensure the parent container is relatively positioned and has a defined height */
.service-block__provider {
  position: relative;      /* Establishes a positioning context for absolute children */
  min-height: 50px;        /* Set a minimum height to provide enough space for bottom alignment */
}

/* Target each element and position it at the bottom of the container */
.service-block__provider-value_name,
.service-block__provider-value_profit
 {
  position: absolute;          /* Remove from normal flow to position absolutely */
  bottom: 0;                   /* Align the element to the bottom of its parent */
  left: 0;                     /* Align to the left (adjust if needed) */
  width: 100%;                 /* Optionally take the full width of the container */
  color: rgba(0, 0, 0, 0.3);     /* Semi-transparent black text color */
  padding: 5px 10px;           /* Optional: add padding for spacing */
}
.service-block__provider-value_id{
    color: rgba(0, 0, 0, 0.3);
     bottom: 0;
}

/* Legacy styles removed - now using .bulkbar structure */

/* Grouped bulk bar — checkbox + panel share a single border box */
.bulkbar{
  display:inline-flex;
  align-items:center;
  position:relative;
  z-index:100;
}

/* Left chip (checkbox) */
.bulkbar__check{
  display:flex;
  align-items:center;
  padding:8px 12px;
  height:40px;
  min-height:40px;
  background:#fff;
  border:1px solid #e9ecef;
  border-right:0;                 /* fuse with panel */
  border-radius:4px 0 0 4px;
}

/* Right pill (count + actions) */
.bulkbar__panel{
  display:none;                   /* shown only when something is selected */
  align-items:center;
  gap:8px;
  padding:8px 12px;
  height:40px;
  min-height:40px;
  background:#fff;
  border:1px solid #e9ecef;
  border-left:0;                  /* fuse with checkbox chip */
  border-radius:0 4px 4px 0;
  box-shadow:0 2px 8px rgba(0,0,0,.1);
  white-space:nowrap;
}

/* When any rows are checked, show the panel */
.bulk-actions-visible .bulkbar__panel{ display:inline-flex; }

/* Legacy checkAll-holder styles removed */

/* Fix dropdown positioning for bulkbar panel */
.bulkbar__panel .dropdown {
  position: relative;
  z-index: 1000;
}

.bulkbar__panel .dropdown-menu {
  z-index: 3000;
  min-width: 180px;
}

/* Ensure proper overflow visibility */
.bulkbar__panel .dropdown,
.bulkbar__panel .dropdown .dropdown-menu {
  overflow: visible !important;
}

/* --- BULKBAR MASS ACTIONS: right arrow on the right side of options --- */

/* 1) Remove any theme-provided left caret on submenu labels */
.bulkbar .dropdown-submenu > a:before,
.bulkbar__panel .dropdown-submenu > a:before,
.bulkbar .dropdown-submenu > a.dropdown_menu:before,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu:before {
  content: none !important;
  display: none !important;
  border: 0 !important;
  margin: 0 !important;
  float: none !important;
}

/* 2) Add room on the right side of the option for the arrow */
.bulkbar .dropdown-submenu > a,
.bulkbar__panel .dropdown-submenu > a,
.bulkbar .dropdown-submenu > a.dropdown_menu,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu {
  position: relative !important;
  display: block !important;
  padding-left: 16px !important;
  padding-right: 28px !important;          /* space for right arrow */
}

/* 3) Add right arrow icon on the RIGHT side of the option */
.bulkbar .dropdown-submenu > a:after,
.bulkbar__panel .dropdown-submenu > a:after,
.bulkbar .dropdown-submenu > a::after,
.bulkbar__panel .dropdown-submenu > a::after,
.bulkbar .dropdown-submenu > a.dropdown_menu:after,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu:after,
.bulkbar .dropdown-submenu > a.dropdown_menu::after,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu::after {
  content: "" !important;
  display: block !important;
  position: absolute !important;
  right: 12px !important;                  /* positioned at right edge */
  left: auto !important;                   /* override theme left: 9px */
  top: 50% !important;                     /* vertical center */
  bottom: auto !important;
  transform: translateY(-50%) !important;  /* vertical center, override rotate(180deg) */
  width: 0 !important;
  height: 0 !important;
  border-top: 4px solid transparent !important;
  border-bottom: 4px solid transparent !important;
  border-right: 0 !important;
  border-left: 5px solid #555 !important;  /* ► right-pointing arrow */
  float: none !important;
  margin: 0 !important;
  pointer-events: none !important;
  opacity: .85 !important;
  z-index: 9999 !important;
}

/* Darken right arrow on hover / open state */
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

/* 4) Ensure submenus open on the right side */
.bulkbar .dropdown-submenu,
.bulkbar__panel .dropdown-submenu {
  position: relative !important;
}

.bulkbar .dropdown-submenu > .dropdown-menu,
.bulkbar .dropdown-submenu > .submenu_drop,
.bulkbar__panel .dropdown-submenu > .dropdown-menu,
.bulkbar__panel .dropdown-submenu > .submenu_drop {
  position: absolute !important;
  top: 0 !important;
  left: 100% !important;                  /* display submenu on right side */
  right: auto !important;
  margin-top: -1px !important;            /* overlap border slightly */
  margin-left: -1px !important;
  display: none;
  min-width: 180px;
  z-index: 3001 !important;
}

.bulkbar .dropdown-submenu:hover > .dropdown-menu,
.bulkbar .dropdown-submenu:hover > .submenu_drop,
.bulkbar__panel .dropdown-submenu:hover > .dropdown-menu,
.bulkbar__panel .dropdown-submenu:hover > .submenu_drop,
.bulkbar .dropdown-submenu.open > .dropdown-menu,
.bulkbar .dropdown-submenu.open > .submenu_drop,
.bulkbar__panel .dropdown-submenu.open > .dropdown-menu,
.bulkbar__panel .dropdown-submenu.open > .submenu_drop {
  display: block !important;
}

/* ensure nothing clips */
.bulkbar,
.bulkbar__panel,
.bulkbar__panel .dropdown,
.bulkbar__panel .dropdown .dropdown-menu {
  overflow: visible !important;
}



/* =========================
   FILTER CHIP BAR
   ========================= */
.orders-filterbar { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 14px 0 4px; }
.ofb-item { position: relative; display: inline-block; }
.ofb-chip {
  display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 14px;
  border: 1px solid #ccc; border-radius: 17px; background: #fff; color: #555;
  font-size: 14px; line-height: 1; cursor: pointer; white-space: nowrap;
}
.ofb-chip:hover { background: #f7f7f7; }
.ofb-chip .ofb-plus { color: #6b6b6b; font-size: 16px; }
.ofb-chip.is-active { background: #e6e6e6; border-color: #e6e6e6; color: #444; }
.ofb-chip.is-active b { font-weight: 500; color: #222; }
.ofb-x { display: inline-flex; align-items: center; color: #777; font-size: 18px; line-height: 1; margin-right: -2px; }
.ofb-x:hover { color: #c0392b; }
.ofb-clear { background: none; border: 0; color: #b5b5b5; font-size: 14px; padding: 0 6px; cursor: default; }
.ofb-clear.is-enabled { color: #337ab7; cursor: pointer; }
.ofb-clear.is-enabled:hover { text-decoration: underline; }
.ofb-panel {
  display: none; position: absolute; top: 100%; left: 0; margin-top: 6px; z-index: 3500;
  width: 300px; max-width: calc(100vw - 24px); padding: 16px; background: #fff;
  border: 1px solid #ddd; border-radius: 6px; box-shadow: 0 6px 18px rgba(0,0,0,.14);
}
.ofb-panel.is-wide { width: 440px; }
.ofb-item.is-open > .ofb-panel { display: block; }
.ofb-panel h5 { margin: 0 0 14px; font-size: 14px; font-weight: 700; color: #333; }
.ofb-panel label.ofb-lbl { display: block; font-size: 15px; font-weight: 700; margin: 0 0 6px; color: #333; }
.ofb-panel .form-control { height: 40px; font-size: 15px; }
.ofb-panel .ofb-field { margin-bottom: 14px; }
.ofb-panel .ofb-apply { width: 100%; height: 40px; font-size: 16px; margin-top: 4px; }
.ofb-search-row { display: flex; align-items: center; gap: 12px; margin-bottom: 10px; }
.ofb-search-row .form-control { flex: 1; }
.ofb-sort { background: none; border: 0; font-size: 20px; color: #333; padding: 0 4px; cursor: pointer; }
.ofb-spin { display: none; color: #999; }
.ofb-loading .ofb-spin { display: inline-block; }
.ofb-list { max-height: 270px; overflow-y: auto; margin: 0 -4px 12px; padding: 0 4px; }
.ofb-opt { display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 8px 2px; font-weight: 400; font-size: 15px; cursor: pointer; line-height: 1.35; }
.ofb-opt input { margin-top: 4px; flex-shrink: 0; }
.ofb-opt.is-disabled { color: #aaa; }
.ofb-opt .ofb-id { display: inline-block; flex-shrink: 0; min-width: 40px; text-align: center; background: #f1f1f1; border: 1px solid #e2e2e2; border-radius: 4px; padding: 0 6px; font-size: 12px; color: #555; line-height: 20px; }
.ofb-empty { color: #999; padding: 10px 2px; font-size: 14px; }
.ofb-custom-range { display: none; margin-top: 10px; }


/* Row "Change status" submenu: always show the left-pointing arrow */
.service-block__action .dropdown-menu > li.dropdown-submenu > a { position: relative; padding-left: 28px; }
.service-block__action .dropdown-menu > li.dropdown-submenu > a:after {
  content: "" !important; display: block !important; position: absolute !important;
  left: 11px !important; top: 50% !important; transform: translateY(-50%) !important;
  width: 0 !important; height: 0 !important; margin: 0 !important; float: none !important;
  border-style: solid !important; border-width: 5px 6px 5px 0 !important;
  border-color: transparent #8a8a8a transparent transparent !important;
}
.service-block__action .dropdown-menu > li.dropdown-submenu:hover > a:after { border-right-color: #333 !important; }
/* Selection totals shown beside the bulk Actions button */
.bulk-totals { display: inline-flex; align-items: center; gap: 14px; margin-left: 12px; padding-left: 14px; border-left: 1px solid #e9ecef; font-size: 12px; color: #333; }
.bulk-totals span b { font-weight: 600; margin-left: 2px; }
.bulkbar__panel .dropdown { margin-left: 4px; }

/* While rows are selected the column header is replaced by the bulk bar */
.table.order-table.has-selection thead th:not(.checkAll-th) { display: none; }
.table.order-table.has-selection thead th.checkAll-th { width: auto !important; }
.table.order-table thead th.plain-th { font-weight: 700; }
</style>







<?php $adminPageHead = ob_get_clean(); include 'header.php'; unset($adminPageHead); ?>
<div id="loading-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(255,255,255,0.7); z-index:9999; justify-content:center; align-items:center;">
  <i class="fa fa-spinner fa-spin" style="font-size:40px; color:#337ab7;"></i>
  <span style="margin-left:12px; font-size:16px; color:#337ab7;">Processing…</span>
</div>
<script>var csrfToken = '<?php echo isset($_SESSION["csrf_token"]) ? $_SESSION["csrf_token"] : ""; ?>';</script>
<style>
.toast-notification {
  position: fixed; top: 20px; right: 20px; z-index: 99999;
  padding: 12px 24px; border-radius: 6px; color: #fff; font-size: 14px;
  opacity: 0; transition: opacity 0.3s ease;
  box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
.toast-notification.show { opacity: 1; }
.toast-notification.toast-success { background: #28a745; }
.toast-notification.toast-error { background: #dc3545; }
.toast-notification.toast-info { background: #17a2b8; }

/* In-body reinforcement: Mass actions right-arrow caret on right side */
.bulkbar .dropdown-submenu > a:before,
.bulkbar__panel .dropdown-submenu > a:before,
.bulkbar .dropdown-submenu > a.dropdown_menu:before,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu:before {
  content: none !important;
  display: none !important;
}
.bulkbar .dropdown-submenu > a,
.bulkbar__panel .dropdown-submenu > a,
.bulkbar .dropdown-submenu > a.dropdown_menu,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu {
  position: relative !important;
  display: block !important;
  padding-left: 16px !important;
  padding-right: 28px !important;
}
.bulkbar .dropdown-submenu > a:after,
.bulkbar__panel .dropdown-submenu > a:after,
.bulkbar .dropdown-submenu > a::after,
.bulkbar__panel .dropdown-submenu > a::after,
.bulkbar .dropdown-submenu > a.dropdown_menu:after,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu:after,
.bulkbar .dropdown-submenu > a.dropdown_menu::after,
.bulkbar__panel .dropdown-submenu > a.dropdown_menu::after {
  content: "" !important;
  display: block !important;
  position: absolute !important;
  right: 12px !important;
  left: auto !important;
  top: 50% !important;
  bottom: auto !important;
  transform: translateY(-50%) !important;
  width: 0 !important;
  height: 0 !important;
  border-top: 4px solid transparent !important;
  border-bottom: 4px solid transparent !important;
  border-right: 0 !important;
  border-left: 5px solid #555 !important;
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
.bulkbar__panel .dropdown-submenu.open > a::after {
  border-left-color: #262626 !important;
  opacity: 1 !important;
}
</style>
<script>
function showToast(message, type, duration) {
    type = type || 'info';
    duration = duration || 3000;
    var toast = document.createElement('div');
    toast.className = 'toast-notification toast-' + type;
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(function() { toast.classList.add('show'); }, 10);
    setTimeout(function() {
        toast.classList.remove('show');
        setTimeout(function() { toast.remove(); }, 300);
    }, duration);
}
</script>
<!--//My code orders.php-->
<!--<php-->

<!-- error_reporting(E_ALL);-->
<!--ini_set('display_errors', 1);-->
<!--echo site_url("admin/orders/1/".$status)."?type=site";-->
<!--?>-->



<div class="container-fluid">
            <?php if ($success): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if ($error): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>

        <!-- Orders toolbar: status buttons (left) + search form (right) -->
        <style>
        .orders-toolbar {
          display: flex;
          align-items: center;
          justify-content: space-between;
          flex-wrap: wrap;
          gap: 12px;
        }
        .orders-toolbar__left { display: flex; flex-wrap: wrap; gap: 6px; }
        .orders-toolbar__right { margin-left: auto; display: flex; align-items: center; gap: 12px; }
        .orders-toolbar .input-group > .form-control {
          min-width: 220px;
        }
        /* Ensure inline alignment for Bootstrap 3 */
        .orders-toolbar__right .orders-search-form .form-group {
          display: inline-block;
          vertical-align: middle;
        }


        /* Keep search controls flush/touching with no gaps */
        .orders-search-form .form-group {
          margin: 0;               /* remove default inline-form gaps */
        }

        /* Use flex layout to eliminate inline-block whitespace gaps */
        .orders-search-form {
          display: flex;
          align-items: center;
          gap: 0;                  /* ensure no gap between children */
          font-size: 14px;        /* stable control sizing */
        }

        .orders-search__select,
        .orders-search__input,
        .orders-search__btn {
          height: 34px;            /* Bootstrap 3 default control height */
          vertical-align: middle;
          margin: 0;
        }

        /* Remove rounded corners between neighbors to look like one piece */
        .orders-search__select-wrapper {
          position: relative;
          display: inline-block;
          vertical-align: middle;
        }
        .orders-search__select-wrapper::after {
          content: '\f0d7';
          font-family: "Font Awesome 5 Pro", "FontAwesome", sans-serif;
          font-weight: 900;
          position: absolute;
          right: 12px;
          top: 50%;
          transform: translateY(-50%);
          pointer-events: none;
          color: #555;
        }

        .orders-search__select {
          border-radius:0px;
          -webkit-appearance: none;
          -moz-appearance: none;
          appearance: none;
          padding-right: 28px;
        }

        .orders-search__input {
          border-radius: 0;
          min-width: 260px;        /* your previous width */
           border-top-left-radius: 6px;
          border-bottom-left-radius: 6px;
          border-right: 0;         /* avoid double border between input & button */
        }

        .orders-search__btn {
          border-top-left-radius: 0;
          border-bottom-left-radius: 0;
          line-height: 1.42857143; /* match BS3 */
          padding: 6px 12px;       /* match BS3 */
        }

        /* Style for status count badges */
        .status-badge {
          display: inline-block;
          padding: 2px 8px;
          font-size: 10px;
          font-weight: 600;
          line-height: 1;
          text-align: center;
          white-space: nowrap;
          vertical-align: baseline;
          border-radius: 10px;
          margin-left: 4px;
          box-shadow: 0 1px 2px rgba(0,0,0,0.1);
          transition: all 0.2s ease;
        }

        /* Error status badge - red */
        .status-badge-error {
          background-color: #dc3545;
          color: white;
          border: 1px solid #c82333;
        }

        /* Fail status badge - orange/amber */
        .status-badge-fail {
          background-color: #fd7e14;
          color: white;
          border: 1px solid #e8590c;
        }

        /* Hover effects for badges */
        .status-badge:hover {
          transform: translateY(-1px);
          box-shadow: 0 2px 4px rgba(0,0,0,0.15);
        }

        /* Wrap to position the icon */
        .search-input-wrapper {
          position: relative;
          display: inline-block;
        }

        /* Icon inside input */
        .search-input-wrapper .search-icon {
          position: absolute;
          top: 50%;
          left: 10px;
          transform: translateY(-50%);
          color: #aaa;
          pointer-events: none;   /* don't block clicks inside input */
          font-size: 14px;
        }

        /* Push text to the right so it doesn't overlap the icon */
        .orders-search__input {
          padding-left: 32px; /* space for icon */
        }
        </style>

        <div class="orders-toolbar">
          <div class="orders-toolbar__left">
            <div class="btn-group mb-3" role="group" aria-label="Status filter">
            <?php
            // Keep this list in sync with controller's $statusList
            $opts = [
                "" => "All",
                "cronpending" => "Awaiting",
                "pending" => "Pending",
                "processing" => "Processing",
                "inprogress" => "In Progress",
                "partial" => "Partial",
                "completed" => "Completed",
                "canceled" => "Canceled",
                "error" => "Error",
                "fail" => "Fail",
            ];

            $current = strtolower($status ?? "");

            // Preserve current query params when switching status
            $qs = $_GET;
            foreach ($opts as $val => $label) {
                $statusPath = $val === "" ? "all" : $val;
                $qsCopy = $qs;
                // keep existing filters
                $qsCopy["order_type"] = $_GET["order_type"] ?? null;
                $qsCopy["date_range_select"] =
                    $_GET["date_range_select"] ?? null;
                $qsCopy["custom_date_range"] =
                    $_GET["custom_date_range"] ?? null;
                $qsCopy["mode"] = $_GET["mode"] ?? null;
                $qsCopy["service_id"] = $_GET["service_id"] ?? null;
                $qsCopy["search"] = $_GET["search"] ?? null;
                $qsCopy["search_type"] = $_GET["search_type"] ?? null;
                $query = http_build_query(
                    array_filter($qsCopy, function ($v) {
                        return $v !== null && $v !== "";
                    }),
                );
                $url =
                    site_url("admin/orders/1/" . $statusPath) .
                    ($query ? "?" . $query : "");
                // Fix active state for the "All" button
                $isActive =
                    $val === "" ? $current === "all" : $current === $val;
                $active = $isActive
                    ? "btn btn-primary"
                    : "btn btn-outline-primary";

                // Get count for Error, Fail, and Awaiting statuses
                $countDisplay = "";
                if (
                    $val === "error" &&
                    isset($errorCount) &&
                    (int) $errorCount > 0
                ) {
                    $countDisplay =
                        ' <span class="status-badge status-badge-error">(' .
                        (int) $errorCount .
                        ")</span>";
                } elseif (
                    $val === "fail" &&
                    isset($failCount) &&
                    (int) $failCount > 0
                ) {
                    $countDisplay =
                        ' <span class="status-badge status-badge-fail">(' .
                        (int) $failCount .
                        ")</span>";
                } elseif (
                    $val === "cronpending" &&
                    isset($cronpendingcount) &&
                    (int) $cronpendingcount > 0
                ) {
                    $countDisplay =
                        ' <span class="status-badge status-badge-error">(' .
                        (int) $cronpendingcount .
                        ")</span>";
                }

                echo '<a href="' .
                    $url .
                    '" class="' .
                    $active .
                    '" style="margin-right:5px">' .
                    htmlspecialchars($label) .
                    $countDisplay .
                    "</a>";
            }
            ?>
            </div>
          </div>
          <div class="orders-toolbar__right">
      <a id="exportCsvLink" style="color: #337ab7; cursor: pointer;margin-right: 12px; text-decoration: none; font-size: 16px; font-weight: 530; line-height: 34px; display: inline-block;">Export</a>
  <form id="ordersSearchForm" method="get"
        action="<?= site_url("admin/orders/1/" . $status) ?>"
        class="form-inline orders-search-form">

        <div class="form-group search-input-wrapper">
      <span class="search-icon">
        <i class="fa fa-search"></i>
      </span>
      <input type="text" name="search" class="form-control orders-search__input"
             value="<?= htmlspecialchars(
                 $_GET["search"] ?? "",
                 ENT_QUOTES,
             ) ?>"
             placeholder="Search">
    </div>


    <div class="form-group orders-search__select-wrapper">
      <select name="search_type" class="form-control orders-search__select">
        <option value="order_id"     <?= ($_GET["search_type"] ?? "") ==
        "order_id"
            ? "selected"
            : "" ?>>Order ID</option>
        <option value="api_orderid"  <?= ($_GET["search_type"] ?? "") ==
        "api_orderid"
            ? "selected"
            : "" ?>>External ID</option>
        <option value="username"     <?= ($_GET["search_type"] ?? "") ==
        "username"
            ? "selected"
            : "" ?>>User</option>
        <option value="order_url"    <?= ($_GET["search_type"] ?? "") ==
        "order_url"
            ? "selected"
            : "" ?>>Link</option>
        <option value="service_id"   <?= ($_GET["search_type"] ?? "") ==
        "service_id"
            ? "selected"
            : "" ?>>Service ID</option>
        <option value="provider"     <?= ($_GET["search_type"] ?? "") ==
        "provider"
            ? "selected"
            : "" ?>>Provider</option>
        <option value="ip_address"   <?= ($_GET["search_type"] ?? "") ==
        "ip_address"
            ? "selected"
            : "" ?>>IP Address</option>
      </select>
    </div>



    <div class="form-group">
      <button class="btn btn-primary orders-search__btn" type="submit"><i class="fa fa-search"></i></button>
    </div>

    <?php
    // Preserve other filters
    foreach (
        [
            "mode",
            "date_range_select",
            "custom_date_range",
            "order_type",
            "user_type",
        ]
        as $k
    ) {
        if (isset($_GET[$k]) && $_GET[$k] !== "") {
            echo '<input type="hidden" name="' .
                htmlspecialchars($k) .
                '" value="' .
                htmlspecialchars($_GET[$k]) .
                '">';
        }
    }
    if (isset($_GET["per_page"]) && !is_array($_GET["per_page"])) {
        echo '<input type="hidden" name="per_page" value="' . htmlspecialchars($_GET["per_page"]) . '">';
    }
    foreach (["provider", "source", "fail"] as $arrKey) {
        foreach (adminOrdersListParam($arrKey) as $arrVal) {
            echo '<input type="hidden" name="' . $arrKey . '[]" value="' .
                htmlspecialchars($arrVal) . '">';
        }
    }
    foreach (["profit_min", "profit_max", "profit_neg", "charge_min", "charge_max", "qty_min", "qty_max"] as $numKey) {
        if (isset($_GET[$numKey]) && !is_array($_GET[$numKey]) && $_GET[$numKey] !== "") {
            echo '<input type="hidden" name="' . $numKey . '" value="' .
                htmlspecialchars($_GET[$numKey]) . '">';
        }
    }
    if (isset($_GET["service_id"])) {
        if (is_array($_GET["service_id"])) {
            foreach ($_GET["service_id"] as $sid) {
                echo '<input type="hidden" name="service_id[]" value="' .
                    htmlspecialchars($sid) .
                    '">';
            }
        } else {
            echo '<input type="hidden" name="service_id" value="' .
                htmlspecialchars($_GET["service_id"]) .
                '">';
        }
    }
    ?>
  </form>
</div>
        </div>

<!-- Filter chips: Created / Provider / Service / Mode / Profit / Charge / Source / Quantity / Fail reason -->
<div class="orders-filterbar" id="ordersFilterBar"
     data-base="<?= htmlspecialchars(site_url("admin/orders/1/" . $status), ENT_QUOTES) ?>"
     data-date-default="<?= htmlspecialchars((string) ($_GET["date_range_select"] ?? ""), ENT_QUOTES) ?>"
     data-options-url="<?= htmlspecialchars(site_url("admin/orders/filter_options"), ENT_QUOTES) ?>"></div>

<div class="table-responsive orders-table-wrap">
        <table class="table order-table table-grey">
          <colgroup>
            <col style="width:60px;">       <!-- checkbox only -->
            <col style="width:72px;">      <!-- ID -->
            <col style="width:110px;">     <!-- User -->
            <col style="width:110px;">     <!-- Charge -->
            <col style="width:auto; max-width:200px; min-width:150px;"> <!-- Link -->
            <col style="width:123px;">      <!-- Start count -->
            <col style="width:85px;">      <!-- Quantity -->
            <col style="width:260px; max-width:260px; min-width:200px;">     <!-- Service -->
            <col style="width:110px;">     <!-- Status -->
            <col style="width:90px;">      <!-- Remains -->
            <col style="width:110px;">     <!-- Created -->
            <col style="width:110px;">     <!-- Mode -->
            <col style="width:90px;">      <!-- Actions -->
          </colgroup>
      <thead>
         <tr>
            <th class="checkAll-th" colspan="1">
              <div class="bulkbar">
                <label class="bulkbar__check">
                  <input type="checkbox" id="checkAll">
                  <input type="hidden" id="checkAllText" value="order">
                </label>

                <div class="bulkbar__panel">
                  <span class="countOrders"></span>&nbsp;orders selected
                  <div class="dropdown">
                    <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">
                      Actions <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu">
                      <?php if ($status != "canceled"): ?>
                      <li class="dropdown-submenu">
                        <a class="dropdown_menu" href="#" role="button" aria-haspopup="true" aria-expanded="false">Change status</a>
                        <ul class="dropdown-menu submenu_drop">
                          <li><a href="#" class="bulk-change-status" data-status="pending">Pending</a></li>
                          <li><a href="#" class="bulk-change-status" data-status="inprogress">In Progress</a></li>
                          <li><a href="#" class="bulk-change-status" data-status="processing">Processing</a></li>
                          <li><a href="#" class="bulk-change-status" data-status="completed">Completed</a></li>
                          <li><a href="#" class="bulk-change-status" data-status="partial">Partial</a></li>
                          <li role="separator" class="divider"></li>
                          <li><a href="#" class="bulk-change-status" data-status="error">Error</a></li>
                          <li><a href="#" class="bulk-change-status" data-status="fail">Fail</a></li>
                        </ul>
                      </li>
                      <li><a href="#" class="bulk-cancel-refund">Cancel and refund</a></li>
                      <?php endif; ?>
                      <li class="dropdown-submenu submenu-right">
                        <a class="dropdown_menu" href="#" role="button" aria-haspopup="true" aria-expanded="false">Copy to clipboard</a>
                        <ul class="dropdown-menu submenu_drop">
                          <li><a href="#" class="bulk-copy" data-copy="order_id">Order ID</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="external_id">External ID</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="link">Link</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="user">User names</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="service_id">Service IDs</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="service_name">Service names</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="charge">Charges</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="status">Statuses</a></li>
                          <li role="separator" class="divider"></li>
                          <li><a href="#" class="bulk-copy" data-copy="all">All column data</a></li>
                          <li><a href="#" class="bulk-copy" data-copy="all_with_provider">All column with provider</a></li>
                        </ul>
                      </li>
                      <li><a href="#" class="bulk-request" data-request="refill">Request refill</a></li>
                      <li><a href="#" class="bulk-request" data-request="cancel">Request cancel</a></li>
                      <li id="bulk-resend-item" style="display: none;"><a href="#" class="bulk-resend">Resend</a></li>
                    </ul>
                  </div>
                  <div class="bulk-totals" id="bulkTotals" aria-live="polite">
                    <span>Charge: <b data-total="charge">0</b></span>
                    <span>Cost: <b data-total="cost">0</b></span>
                    <span>Profit: <b data-total="profit">0</b></span>
                    <span>Quantity: <b data-total="qty">0</b></span>
                    <span>Remains: <b data-total="remains">0</b></span>
                  </div>
                </div>
              </div>
            </th>
            <th>ID</th>
            <th>User</th>
            <th>Charge</th>
            <th>Link</th>
            <th>Start count</th>
            <th>Quantity</th>
            <th>Service</th>
            <th>Status</th>
            <th>Remains</th>
            <th>Created</th>
            <th>Mode</th>
            <th></th>
         </tr>
      </thead>
      <form id="changebulkForm" action="<?php echo site_url(
          "admin/orders/multi-action",
      ); ?>" method="post">
        <input type="hidden" name="redirect_url" value="<?= htmlspecialchars(
            $_SERVER["REQUEST_URI"],
        ) ?>">
        <tbody>
          <?php foreach ($orders as $order): ?>
              <tr
                data-order-id="<?= (int) $order["order_id"] ?>"
                data-external-id="<?= htmlspecialchars(
                    $order["api_orderid"],
                ) ?>"
                data-link="<?= htmlspecialchars($order["order_url"]) ?>"
                data-user="<?= htmlspecialchars($order["username"]) ?>"
                data-charge="<?= htmlspecialchars(
                    conrate($order["order_charge"]),
                ) ?>"
                data-start="<?= htmlspecialchars($order["order_start"]) ?>"
                data-qty="<?= htmlspecialchars($order["order_quantity"]) ?>"
                data-service-id="<?= (int) $order["service_id"] ?>"
                data-service-name="<?= htmlspecialchars(
                    $order["service_name"],
                ) ?>"
                data-charge-raw="<?= htmlspecialchars((string) ($order["order_charge"] ?? 0)) ?>"
                data-cost-raw="<?= htmlspecialchars((string) ($order["order_profit"] ?? 0)) ?>"
                data-status="<?= htmlspecialchars(
                    strtolower(
                        $order["effective_status"] ?? $order["order_status"],
                    ),
                ) ?>"
                data-remains="<?= htmlspecialchars($order["order_remains"]) ?>"
                data-created="<?= htmlspecialchars($order["order_create"]) ?>"
                data-mode="<?= ($order["order_api"] == 0 && $order["api_serviceid"] == 0)
                    ? "Manual"
                    : "Automatic" ?>"
                data-provider="<?= $order["service_api"] != 0
                    ? htmlspecialchars($order["api_name"])
                    : "" ?>"
              >
                 <!-- BUG 11 NOTE: When viewing a non-canceled status filter, canceled orders have checkbox disabled.
                      When viewing the "canceled" filter, canceled orders CAN be selected (for bulk resend or re-processing).
                      This is intentional business logic. -->
                 <td><input type="checkbox" <?php if (
                     $status != "canceled" &&
                     $order["order_status"] == "canceled"
                 ):
                     echo "disabled";
                 else:
                     echo 'class="selectOrder"';
                 endif; ?> name="order[<?php echo $order[
     "order_id"
 ]; ?>]" value="1" style="border:1px solid #fff"></td>
                 <td class="td-has-sub">
                    <div><?php echo $order["order_id"]; ?></div>
                    <?php if ($order["api_orderid"] != 0): ?>
                      <small class="sub"><?php echo htmlspecialchars(
                          $order["api_orderid"],
                      ); ?></small>
                    <?php endif; ?>
                  </td>


                 <td><?php
                 echo htmlspecialchars($order["username"]);
                 if ($order["order_where"] == "api"):
                     echo ' <span class="label label-api">API</span>';
                 endif;
                 ?> </td>
                 <td class="td-has-sub">
                    <div><?php echo conrate($order["order_charge"]); ?></div>
                    <?php if ($order["service_api"] != 0): ?>
                      <small class="sub">≈ <?php echo $order[
                          "order_profit"
                      ]; ?></small>
                    <?php endif; ?>
                  </td>
                  <td class="cell--link">
                    <?php
                    // Avoid percent-encoding the displayed link: decode any encoded characters
                    $urlRaw = $order["order_url"] ?? "";
                    $urlText = htmlspecialchars(urldecode($urlRaw), ENT_QUOTES);
                    $isHttp = preg_match("#^https?://#i", $urlRaw);
                    ?>

                    <div class="link-wrap">
                      <?php if ($isHttp): ?>
                        <span class="link-text"><?= $urlText ?></span>
                        <a class="link-open-icon"
                           href="<?= htmlspecialchars($urlRaw, ENT_QUOTES) ?>"
                           target="_blank"
                           rel="noopener noreferrer"
                           title="Open in new tab">
                          <i class="fas fa-external-link-alt" aria-hidden="true"></i>
                          <span class="sr-only">Open link in new tab</span>
                        </a>
                      <?php else: ?>
                        <span class="link-text"><?= $urlText ?></span>
                      <?php endif; ?>
                    </div>

                    <?php
                    // Only offer the viewer when the order actually carries comments;
                    // order_extras may hold other keys (e.g. provider_quantity) only.
                    $extrasArr = json_decode((string) $order["order_extras"], true);
                    $hasComments = is_array($extrasArr) && !empty($extrasArr["comments"]);
                    if ($hasComments) {
                        echo ' <a href="#" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="order_comment" data-id="' .
                            $order["order_id"] .
                            '">Comments</a>';
                    } ?>
                  </td>



<td class="start-count-cell"><?php echo $order["order_start"]; ?></td>
<td class="quantity-cell"><?php echo $order["order_quantity"]; ?></td>
<td class="service-cell td-has-sub">
  <?php if ($order["service_id"]): ?>
    <span class="id-badge"><?php echo (int) $order["service_id"]; ?></span>
  <?php endif; ?>
  <span class="title"><?php echo htmlspecialchars(
      $order["service_name"],
  ); ?></span>
  <?php if ($order["service_api"] != 0): ?>
    <small class="sub"><?php echo htmlspecialchars(
        $order["api_name"],
    ); ?></small>
  <?php endif; ?>
</td>




                  <td class="status-cell">
                    <?php
                    $eff =
                        isset($order["effective_status"]) &&
                        $order["effective_status"]
                            ? strtolower($order["effective_status"])
                            : strtolower(
                                orderStatu(
                                    $order["order_status"],
                                    $order["order_error"],
                                    $order["order_detail"],
                                ),
                            );

                    $isDanger = in_array($eff, ["error", "fail"], true);

                    // Only color red for error/fail. Everything else is plain text.
                    if ($isDanger) {
                        echo '<span class="label label-danger">' .
                            ucfirst(htmlspecialchars($eff)) .
                            "</span>";
                    } else {
                        echo ucfirst(htmlspecialchars($eff)); // no label wrapper = no color
                    }
                    ?>
                  </td>
                 <td class="remains-cell"><?php if (
                     $order["order_status"] == "completed" &&
                     substr($order["order_remains"], 0, 1) == "-"
                 ):
                     echo "+" . substr($order["order_remains"], 1);
                 else:
                     echo $order["order_remains"];
                 endif; ?></td>
                 <td><?php $oc_parts = explode(' ', $order["order_create"]); echo $oc_parts[0]; ?><br><small style="font-size:12px;"><?php echo $oc_parts[1] ?? ''; ?></small></td>
                 <td class="mode-cell"><?php if ($order["order_api"] == 0 && $order["api_serviceid"] == 0):
                     echo "Manual";
                 else:
                     echo "Automatic";
                 endif; ?></td>
                 <td class="service-block__action">
                   <div class="dropdown pull-right">
                     <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
                     <?php echo adminOrderRowMenuHtml($order, $eff); ?>
                   </div>
                 </td>
              </tr>
            <?php endforeach; ?>
        </tbody>
        <input type="hidden" name="bulkStatus" id="bulkStatus" value="0">
      </form>
   </table>
</div>
   <?php $search_link .= isset($_GET["user_type"])
       ? "&user_type=" . $_GET["user_type"]
       : ""; ?>
     <div class="row">
        <div class="col-sm-8">
           <?php if ($paginationArr["count"] > 1): ?><nav>
              <ul class="pagination">
                <?php
                if ($paginationArr["current"] != 1): ?>
                 <li class="prev"><a href="<?php echo site_url(
                     "admin/orders/1/" . $status . $search_link,
                 ); ?>">&laquo;</a></li>
                 <li class="prev"><a href="<?php echo site_url(
                     "admin/orders/" .
                         $paginationArr["previous"] .
                         "/" .
                         $status .
                         $search_link,
                 ); ?>">&lsaquo;</a></li>
                 <?php endif;
                for ($page = 1; $page <= $pageCount; $page++):
                    if (
                        $page >= $paginationArr["current"] - 9 and
                        $page <= $paginationArr["current"] + 9
                    ): ?>
                 <li class="<?php if ($page == $paginationArr["current"]):
                     echo "active";
                 endif; ?> "><a href="<?php echo site_url(
     "admin/orders/" . $page . "/" . $status . $search_link,
 ); ?>"><?= $page ?></a></li>
                 <?php endif;
                endfor;
                if ($paginationArr["current"] != $paginationArr["count"]): ?>
                 <li class="next"><a href="<?php echo site_url(
                     "admin/orders/" .
                         $paginationArr["next"] .
                         "/" .
                         $status .
                         $search_link,
                 ); ?>" data-page="1">&rsaquo;</a></li>
                 <li class="next"><a href="<?php echo site_url(
                     "admin/orders/" .
                         $paginationArr["count"] .
                         "/" .
                         $status .
                         $search_link,
                 ); ?>" data-page="1">&raquo;</a></li>
                 <?php endif;
                ?>
              </ul>
           </nav><?php endif; ?>
        </div>
        <div class="col-sm-4 pagination-counters" style="display:flex; align-items:center; justify-content:flex-end; gap:8px; min-height:34px; line-height:1;">
          <?php
          $from = $count ? $where + 1 : 0;
          $toNum = min($where + $to, $count);
          ?>
          <?php
          $ppBase = $_GET;
          unset($ppBase["page"], $ppBase["per_page"]);
          ?>
          <?php echo $from; ?> to <?php echo $toNum; ?> of <?php echo $count; ?>. Records per page
          <div class="btn-group dropup" style="display:inline-flex; align-items:center;">
            <button type="button" class="btn btn-default btn-xs dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><?php echo (int) $to; ?> <span class="caret"></span></button>
            <ul class="dropdown-menu dropdown-menu-right" style="min-width:90px">
              <?php foreach ([100, 200, 500, 1000] as $pp): ?>
                <li class="<?php echo $pp === (int) $to ? "active" : ""; ?>"><a href="<?php echo htmlspecialchars(site_url("admin/orders/1/" . $status) . "?" . http_build_query($ppBase + ["per_page" => $pp]), ENT_QUOTES); ?>"><?php echo $pp; ?></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
         </div>
     </div>
</div>
<?php if (
    !empty($_GET["search"]) &&
    isset($isSearchActive) &&
    $isSearchActive &&
    isset($count) &&
    $count === 0
): ?>
  <div class="container-fluid">
    <div class="alert alert-info" style="margin-top:10px">
      No results. (Tip: search ignores dripfeed/subscription defaults, but other filters like date or service may still narrow results.)
    </div>
  </div>
<?php endif; ?>

<div class="modal modal-center fade" id="resendConfirmModal" tabindex="-1" role="dialog" aria-labelledby="resendConfirmLabel" data-backdrop="static">
    <div class="modal-dialog modal-dialog-center" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="resendConfirmLabel">Confirm Resend</h4>
            </div>
            <div class="modal-body">
                <p>You are about to resend <strong id="resendOrderCount"></strong> order(s) with 'Error' or 'Fail' status.</p>
                <p>Do you want to proceed?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal" id="cancelResendBtn">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmResendBtn">
                    <span class="btn-text">Yes, Resend</span>
                    <i class="fa fa-spinner fa-spin" style="display: none;"></i>
                </button>
            </div>
        </div>
    </div>
</div>


<div class="modal modal-center fade" id="actionConfirmModal" tabindex="-1" role="dialog" aria-labelledby="actionConfirmLabel" data-backdrop="static">
    <div class="modal-dialog modal-dialog-center" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="actionConfirmLabel">Confirm Action</h4>
            </div>
            <div class="modal-body">
                <p id="actionConfirmText">Are you sure you want to perform this action?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmActionBtn">
                    <span class="btn-text">Confirm</span>
                    <i class="fa fa-spinner fa-spin" style="display: none;"></i>
                </button>
            </div>
        </div>
    </div>
</div>


<div class="modal modal-center fade" id="bulkStatusConfirmModal" tabindex="-1" role="dialog" aria-labelledby="bulkStatusConfirmLabel" data-backdrop="static">
    <div class="modal-dialog modal-dialog-center" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="bulkStatusConfirmLabel">Change Status</h4>
            </div>
            <div class="modal-body">
                <p id="bulkStatusConfirmText"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmBulkStatusBtn">
                    <span class="btn-text">Confirm</span>
                    <i class="fa fa-spinner fa-spin" style="display: none;"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-center fade" id="bulkCancelConfirmModal" tabindex="-1" role="dialog" aria-labelledby="bulkCancelConfirmLabel" data-backdrop="static">
    <div class="modal-dialog modal-dialog-center" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="bulkCancelConfirmLabel">Cancel and Refund</h4>
            </div>
            <div class="modal-body">
                <p id="bulkCancelConfirmText"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
                <button type="button" class="btn btn-primary" id="confirmBulkCancelBtn">
                    <span class="btn-text">Yes, Cancel and Refund</span>
                    <i class="fa fa-spinner fa-spin" style="display: none;"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-center fade" id="bulkRequestModal" tabindex="-1" role="dialog" aria-labelledby="bulkRequestLabel" data-backdrop="static">
    <div class="modal-dialog modal-dialog-center" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="bulkRequestLabel">Request</h4>
            </div>
            <div class="modal-body">
                <p id="bulkRequestText"></p>
                <div id="bulkRequestResult" style="display:none; max-height:220px; overflow:auto; font-size:13px;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal" id="bulkRequestCancelBtn">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmBulkRequestBtn">
                    <span class="btn-text">Send request</span>
                    <i class="fa fa-spinner fa-spin" style="display: none;"></i>
                </button>
            </div>
        </div>
    </div>
</div>


<?php $deferAdminDocumentClose = true; include 'footer.php'; ?>

<script>
(function () {
  function blurAllLinkIcons() {
    document.querySelectorAll('.link-open-icon').forEach(function(a){ a.blur(); });
  }

  // When coming back with browser history, clear focus
  window.addEventListener('pageshow', blurAllLinkIcons);

  // Blur right after clicking so icon doesn't stay focused
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.link-open-icon').forEach(function (a) {
      a.addEventListener('click', function () {
        setTimeout(function(){ a.blur(); }, 0);
      });
    });
  });
})();

// Simple bulk actions visibility logic
$(document).ready(function() {
  // Totals of every ticked order: Charge / Cost / Profit / Quantity / Remains.
  // Cost is the provider charge (orders.order_profit); Profit = Charge - Cost.
  function fmtMoney(n) {
    return String(parseFloat(n.toFixed(7)));
  }
  function updateBulkTotals() {
    var charge = 0, cost = 0, qty = 0, remains = 0;
    $('.selectOrder:checked').each(function() {
      var $r = $(this).closest('tr');
      charge  += parseFloat($r.data('charge-raw')) || 0;
      cost    += parseFloat($r.data('cost-raw')) || 0;
      qty     += parseInt($r.data('qty'), 10) || 0;
      remains += parseInt($r.data('remains'), 10) || 0;
    });
    var $t = $('#bulkTotals');
    $t.find('[data-total="charge"]').text(fmtMoney(charge));
    $t.find('[data-total="cost"]').text(fmtMoney(cost));
    $t.find('[data-total="profit"]').text(fmtMoney(charge - cost));
    $t.find('[data-total="qty"]').text(qty);
    $t.find('[data-total="remains"]').text(remains);
  }

  function updateBulkActions() {
    var checkedCount = $('.selectOrder:checked').length;
    var $container = $('.bulkbar').closest('th');

    var $table = $('.table.order-table');
    if (checkedCount > 0) {
      $container.addClass('bulk-actions-visible');
      $('.countOrders').text(checkedCount);
      // Selected: the column header is replaced by the bulk bar spanning the whole row.
      $table.addClass('has-selection');
      $container.attr('colspan', $table.find('colgroup col').length || 13);
    } else {
      $container.removeClass('bulk-actions-visible');
      $table.removeClass('has-selection');
      $container.attr('colspan', 1);
    }
    updateBulkTotals();

    var showResend = false;
    if (checkedCount > 0) {
      $('.selectOrder:checked').each(function() {
        var status = $(this).closest('tr').data('status');
        if (status === 'error' || status === 'fail') {
          showResend = true;
          return false; // break the loop
        }
      });
    }

    if (showResend) {
      $('#bulk-resend-item').show();
    } else {
      $('#bulk-resend-item').hide();
    }
  }

  // Update on individual checkbox change
  $(document).on('change', '.selectOrder', updateBulkActions);

  // Update on check all
  $(document).on('change', '#checkAll', function() {
    $('.selectOrder').prop('checked', this.checked);
    updateBulkActions();
  });

  // Initial update
  updateBulkActions();

  var resendOrderIds = [];
  $(document).on('click', '.bulk-resend', function(e) {
    e.preventDefault();
    resendOrderIds = [];
    $('.selectOrder:checked').each(function() {
      var $row = $(this).closest('tr');
      var status = $row.data('status');
      if (status === 'error' || status === 'fail') {
          resendOrderIds.push($row.data('order-id'));
      }
    });

    if (resendOrderIds.length > 0) {
        $('#resendOrderCount').text(resendOrderIds.length);
        $('#resendConfirmModal').modal('show');
    } else {
      showToast('No orders with Error or Fail status are selected for resend.', 'error');
    }
  });

  $('#confirmResendBtn').on('click', function() {
      var $btn = $(this);
      $btn.prop('disabled', true);
      $btn.find('.btn-text').hide();
      $btn.find('.fa-spinner').show();
      $('#cancelResendBtn').prop('disabled', true);

      $.ajax({
        url: '<?= site_url("admin/orders/bulk_resend") ?>',
        type: 'POST',
        data: {
          ids: resendOrderIds,
          csrf_token: csrfToken
        },
        dataType: 'json'
      }).done(function(response) {
        if (response.success) {
          $('#resendConfirmModal').modal('hide');
          location.reload();
        } else {
          alert(response.message || 'Resend failed for some orders.');
          $('#resendConfirmModal').modal('hide');
          location.reload();
        }
      }).fail(function(xhr) {
        alert('Server error: ' + (xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Unknown error'));
        $('#resendConfirmModal').modal('hide');
      }).always(function() {
        $('#loading-overlay').hide();
      });
  });

  $('#resendConfirmModal').on('hidden.bs.modal', function () {
      var $btn = $('#confirmResendBtn');
      $btn.prop('disabled', false);
      $btn.find('.btn-text').show();
      $btn.find('.fa-spinner').hide();
      $('#cancelResendBtn').prop('disabled', false);
  });

  var actionUrlToConfirm = null;
  var $rowToUpdate = null;
  $(document).on('click', '.ajax-action', function(e) {
      e.preventDefault();
      // BUG 7 FIX: Clear both state vars before setting the correct one
      individualResendOrderId = null;
      actionUrlToConfirm = $(this).data('action-url');
      $rowToUpdate = $(this).closest('tr');
      var orderId = $rowToUpdate.data('order-id');
      var newStatus = $(this).text();

      $('#actionConfirmLabel').text('Change Order Status');
      $('#actionConfirmText').html('Order ID: <strong>' + orderId + '</strong><br><br>Are you sure you want to change the status to <strong>' + newStatus + '</strong>?');

      $('#actionConfirmModal').modal('show');
  });

  // UNIFIED handler for both status-change and individual-resend
  $('#confirmActionBtn').off('click').on('click', function() {
      var $btn = $(this);
      $btn.prop('disabled', true).find('.btn-text').hide();
      $btn.find('.fa-spinner').show();

      $('#actionConfirmModal').modal('hide');
      $('#loading-overlay').css('display', 'flex');

      // Determine which action to perform
      if (individualResendOrderId) {
          // --- Individual Resend ---
          $.ajax({
              // S-ADM-06: POST + body CSRF token (never in the URL).
              url: '<?= site_url("admin/orders/order_resend") ?>/' + individualResendOrderId,
              type: 'POST',
              data: { csrf_token: csrfToken },
              dataType: 'json',
              success: function(response) {
                  if (response.success) {
                      location.reload();
                  } else {
                      alert('An error occurred during resend.');
                  }
              },
              error: function() {
                  alert('A server error occurred while attempting to resend.');
              },
              complete: function() {
                  $('#loading-overlay').hide();
                  $btn.prop('disabled', false).find('.btn-text').show();
                  $btn.find('.fa-spinner').hide();
                  individualResendOrderId = null;
              }
          });
      } else if (actionUrlToConfirm) {
          // --- Status Change ---
          var orderId = $rowToUpdate ? $rowToUpdate.data('order-id') : null;
          $.ajax({
              // S-ADM-06: POST + body CSRF token (never in the URL).
              url: actionUrlToConfirm,
              type: 'POST',
              data: { csrf_token: csrfToken },
              dataType: 'json',
              success: function(response) {
                  if (response && response.success && response.order_id == orderId) {
                      // BUG 5 FIX: Check each property before using
                      if (response.new_status !== undefined) {
                          var statusText = response.new_status;
                          var statusHtml = (statusText.toLowerCase() === 'error' || statusText.toLowerCase() === 'fail')
                              ? '<span class="label label-danger">' + statusText + '</span>'
                              : statusText;
                          $rowToUpdate.find('.status-cell').html(statusHtml);
                      }
                      if (response.new_mode !== undefined) {
                          $rowToUpdate.find('.mode-cell').text(response.new_mode);
                      }
                      if (response.new_dropdown_html) {
                          // BUG 4 NOTE: new_dropdown_html is server-generated trusted HTML
                          $rowToUpdate.find('.service-block__action .dropdown').html('<button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>' + response.new_dropdown_html);
                      }
                  } else if (response && response.message) {
                      alert(response.message);
                  }
              },
              error: function(xhr) {
                  alert('Error: ' + (xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Server error'));
              },
              complete: function() {
                  $('#loading-overlay').hide();
                  $btn.prop('disabled', false).find('.btn-text').show();
                  $btn.find('.fa-spinner').hide();
                  actionUrlToConfirm = null;
              }
          });
      }
  });

  $('#actionConfirmModal').on('hidden.bs.modal', function () {
      var $btn = $('#confirmActionBtn');
      $btn.prop('disabled', false).find('.btn-text').show();
      $btn.find('.fa-spinner').hide();
  });

  // Universal handler for modal form submissions
  $(document).on('submit', '#modalDiv form', function(e) {
      e.preventDefault();
      var $form = $(this);
      var actionUrl = $form.attr('action');
      // Some modal partials (errors, comment) render a form with no action; without this
      // guard the split below throws and the submit appears to do nothing at all.
      if (!actionUrl) {
          $('#modalDiv').modal('hide');
          showToast('This form has no save target and cannot be submitted from here.', 'error');
          return;
      }
      var orderId = ($form.find('input[name="id"]').val() || '').toString() || actionUrl.split('/').pop();

      $('#loading-overlay').css('display', 'flex');
      $('#modalDiv').modal('hide');

      $.ajax({
          url: actionUrl,
          type: 'POST',
          data: $form.serialize() + '&csrf_token=' + encodeURIComponent(csrfToken),
          dataType: 'json',
          success: function(response) {
              if (response.success && response.order_id) {
                  var $row = $('tr[data-order-id="' + response.order_id + '"]');

                  if (response.new_link) {
                      $row.find('.link-text').text(response.new_link);
                  }
                  if (response.new_start_count !== undefined) {
                      $row.find('.start-count-cell').text(response.new_start_count);
                  }
                  if (response.new_status) {
                      var statusText = response.new_status;
                      var statusHtml = (statusText.toLowerCase() === 'error' || statusText.toLowerCase() === 'fail')
                          ? '<span class="label label-danger">' + statusText + '</span>'
                          : statusText;
                      $row.find('.status-cell').html(statusHtml);
                  }
                  if (response.new_remains) {
                      $row.find('.remains-cell').text(response.new_remains);
                  }
                  if (response.new_quantity) {
                      $row.find('.quantity-cell').text(response.new_quantity);
                  }
                  if (response.new_mode) {
                      $row.find('.mode-cell').text(response.new_mode);
                  }
                  if (response.new_dropdown_html) {
                      $row.find('.service-block__action .dropdown').html('<button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>' + response.new_dropdown_html);
                  }
              } else if (response.m) {
                  // Fallback for generic error messages from backend
                  alert(response.m);
              }
          },
          error: function() {
              alert('An unexpected error occurred. Please try again.');
          },
          complete: function() {
              $('#loading-overlay').hide();
          }
      });
  });
});

  // Individual resend handler
  var individualResendOrderId = null;
  $(document).on('click', '.individual-resend', function(e) {
      e.preventDefault();
      // BUG 7 FIX: Clear status-change state before setting resend state
      actionUrlToConfirm = null;
      $rowToUpdate = null;
      individualResendOrderId = $(this).data('order-id');

      $('#actionConfirmLabel').text('Resend Order');
      $('#actionConfirmText').html('Order ID: <strong>' + individualResendOrderId + '</strong><br><br>Are you sure you want to resend the order?');

      $('#actionConfirmModal').modal('show');
  });



  var bulkStatusToSet;
  var bulkOrderIds = [];
  $(document).on('click', '.bulk-change-status', function(e) {
    e.preventDefault();
    bulkStatusToSet = $(this).data('status');
    bulkOrderIds = [];
    $('.selectOrder:checked').each(function() {
      bulkOrderIds.push($(this).closest('tr').data('order-id'));
    });

    if (bulkOrderIds.length > 0) {
      $('#bulkStatusConfirmText').html('Are you sure you want to change the status of <strong>' + bulkOrderIds.length + '</strong> selected orders to <strong>' + bulkStatusToSet + '</strong>?');
      $('#bulkStatusConfirmModal').modal('show');
    } else {
      showToast('Please select at least one order.', 'error');
    }
  });

  $('#confirmBulkStatusBtn').on('click', function() {
    var $btn = $(this);
    $btn.prop('disabled', true).find('.btn-text').hide();
    $btn.find('.fa-spinner').show();

    $('#bulkStatusConfirmModal').modal('hide');
    $('#loading-overlay').css('display', 'flex');

    $.ajax({
      url: '<?= site_url("admin/orders/bulk_status") ?>',
      type: 'POST',
      data: {
        ids: bulkOrderIds,
        status: bulkStatusToSet,
        csrf_token: csrfToken
      },
      dataType: 'json',
      success: function(response) {
        if (response.success) {
          location.reload(); // Reload to see changes
        } else {
          alert(response.message || 'An error occurred.');
        }
      },
      error: function() {
          alert('A server error occurred.');
      },
      complete: function() {
        // This will be hidden by reload, but good practice
        $('#loading-overlay').hide();
        $btn.prop('disabled', false).find('.btn-text').show();
        $btn.find('.fa-spinner').hide();
      }
    });
  });

  // BUG 2 FIX: Clear stale bulk status variables when modal is dismissed
  $('#bulkStatusConfirmModal').on('hidden.bs.modal', function () {
      bulkStatusToSet = null;
      bulkOrderIds = [];
      var $btn = $('#confirmBulkStatusBtn');
      $btn.prop('disabled', false).find('.btn-text').show();
      $btn.find('.fa-spinner').hide();
  });

  // Bulk Cancel & Refund Handler
  var bulkCancelOrderIds = [];
  $(document).on('click', '.bulk-cancel-refund', function(e) {
    e.preventDefault();
    bulkCancelOrderIds = [];
    $('.selectOrder:checked').each(function() {
      bulkCancelOrderIds.push($(this).closest('tr').data('order-id'));
    });

    if (bulkCancelOrderIds.length > 0) {
      $('#bulkCancelConfirmText').html('Are you sure you want to CANCEL and REFUND <strong>' + bulkCancelOrderIds.length + '</strong> selected orders?');
      $('#bulkCancelConfirmModal').modal('show');
    } else {
      showToast('Please select at least one order.', 'error');
    }
  });

  $('#confirmBulkCancelBtn').on('click', function() {
    var $btn = $(this);
    $btn.prop('disabled', true).find('.btn-text').hide();
    $btn.find('.fa-spinner').show();

    $('#bulkCancelConfirmModal').modal('hide');
    $('#loading-overlay').css('display', 'flex');

    $.ajax({
      url: '<?= site_url("admin/orders/bulk_cancel") ?>',
      type: 'POST',
      data: { ids: bulkCancelOrderIds, csrf_token: csrfToken },
      dataType: 'json',
      success: function(response) {
        if (response.success) {
          location.reload();
        } else {
          alert(response.message || 'An error occurred.');
        }
      },
      error: function() {
          alert('A server error occurred.');
      },
      complete: function() {
        $('#loading-overlay').hide();
        $btn.prop('disabled', false).find('.btn-text').show();
        $btn.find('.fa-spinner').hide();
      }
    });
  });


</script>





<script>
// Keep the Services filter dropdown open when clicking inside it
$(function () {
  // Stop clicks inside the services dropdown menu from bubbling up to Bootstrap's auto-close
  $(document).on('click', '#serviceDropdown .dropdown-menu', function (e) {
    e.stopPropagation();
  });

  // Make the ENTIRE service row (and label) toggle the checkbox consistently
  $(document).on('click', '#serviceDropdown .svc-row, #serviceDropdown .svc-check-label', function (e) {
    // Let direct clicks on the checkbox itself do their own thing
    if ($(e.target).is('input[type="checkbox"]')) return;

    // Prevent the label's native toggle so we don't double-tap the checkbox
    e.preventDefault();

    const $row = $(this).closest('.svc-row');
    const $cb  = $row.find('input[type="checkbox"]');

    $cb.prop('checked', !$cb.prop('checked')).trigger('change');

    // Keep dropdown open
    e.stopPropagation();
  });

  // Optional: allow Apply/Clear to close the dropdown after doing their work
  $(document).on('click', '#serviceDropdown #svc-apply, #serviceDropdown #svc-clear', function () {
    // If you want it to close explicitly:
    $('#serviceDropdown .dropdown-toggle').dropdown('toggle');
  });

  // 1. Fix Z-Index for Header Dropdowns (Service & Mode)
  $(document).on('show.bs.dropdown', '.table.order-table thead .dropdown', function () {
    // Ensure the header cell is above other sticky headers/content
    $(this).closest('th').css('z-index', 1001);
  });
  $(document).on('hide.bs.dropdown', '.table.order-table thead .dropdown', function () {
    $(this).closest('th').css('z-index', '');
  });

  // 2. Fix "Options" Dropdown in Rows (Escape .table-responsive clipping)
  // We use position:fixed so the menu "pops out" of the scrolling container
  $(document).on('show.bs.dropdown', '.service-block__action .dropdown', function () {
    var $dropdown = $(this);
    var $menu = $dropdown.find('.dropdown-menu');
    var $btn = $dropdown.find('.dropdown-toggle');

    // Calculate geometry
    var rect = $btn[0].getBoundingClientRect();

    // Measure menu width (must be visible to measure)
    // We use a temporary class or style to measure without keeping display:block
    $menu.css({ visibility: 'hidden', display: 'block' });
    var menuWidth = $menu.outerWidth();
    // IMPORTANT: Remove inline display/visibility so CSS .open class can work
    $menu.css({ visibility: '', display: '' });

    // Calculate alignment (Right aligned to button)
    var top = rect.bottom;
    var left = rect.right - menuWidth;

    // Apply fixed positioning
    $menu.css({
        'position': 'fixed',
        'top': top + 'px',
        'left': left + 'px',
        'right': 'auto',
        'bottom': 'auto',
        'z-index': '99999' // Always on top
    });
  });

  $(document).on('hide.bs.dropdown', '.service-block__action .dropdown', function () {
     // Clear inline styles so next open recalculates correctly
     $(this).find('.dropdown-menu').css({
        'position': '',
        'top': '',
        'left': '',
        'right': '',
        'bottom': '',
        'z-index': ''
     });
  });

  // IMPROVEMENT 2: Close fixed dropdowns only on vertical scroll
  var lastScrollTop = 0;
  $(window).add('.orders-table-wrap').on('scroll', function() {
      var currentScrollTop = $(this).scrollTop();
      if (currentScrollTop !== lastScrollTop) {
          $('.service-block__action .dropdown.open .dropdown-toggle').dropdown('toggle');
          lastScrollTop = currentScrollTop;
      }
  });

  // === EXPORT CSV ===
  function csvEscape(val) {
    val = String(val == null ? '' : val);
    // If value contains comma, double-quote, or newline, wrap in quotes and escape internal quotes
    if (val.indexOf(',') !== -1 || val.indexOf('"') !== -1 || val.indexOf('\n') !== -1 || val.indexOf('\r') !== -1) {
      return '"' + val.replace(/"/g, '""') + '"';
    }
    return val;
  }

  $('#exportCsvLink').on('click', function() {
    var rows = [];
    var headers = ['Order ID','External ID','User','Charge','Link','Start','Qty','Service ID','Service Name','Status','Remains','Created','Mode','Provider'];
    rows.push(headers.join(','));

    $('.table.order-table tbody tr').each(function() {
      var $tr = $(this);
      var cols = [
        csvEscape($tr.data('order-id')),
        csvEscape($tr.data('external-id')),
        csvEscape($tr.data('user')),
        csvEscape($tr.data('charge')),
        csvEscape($tr.data('link')),
        csvEscape($tr.data('start')),
        csvEscape($tr.data('qty')),
        csvEscape($tr.data('service-id')),
        csvEscape($tr.data('service-name')),
        csvEscape($tr.data('status')),
        csvEscape($tr.data('remains')),
        csvEscape($tr.data('created')),
        csvEscape($tr.data('mode')),
        csvEscape($tr.data('provider'))
      ];
      rows.push(cols.join(','));
    });

    var csvContent = rows.join('\n');
    var blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'orders_export_' + new Date().toISOString().slice(0,10) + '.csv';
    link.click();
    showToast('CSV exported successfully (' + (rows.length - 1) + ' orders)', 'success');
  });


});
</script>

<script>
// ===== Bulk "Request refill" / "Request cancel" (sent to the provider API) =====
$(function () {
  var requestIds = [];
  var requestType = null;
  var requestDidSend = false;
  var requestUrls = {
    refill: '<?= site_url("admin/orders/bulk_request_refill") ?>',
    cancel: '<?= site_url("admin/orders/bulk_request_cancel") ?>'
  };

  $(document).on('click', '.bulk-request', function (e) {
    e.preventDefault();
    requestType = $(this).data('request');
    requestIds = [];
    var rowId = $(this).data('order-id');
    if (rowId) {
      requestIds.push(rowId);
    } else {
      $('.selectOrder:checked').each(function () {
        requestIds.push($(this).closest('tr').data('order-id'));
      });
    }
    if (!requestIds.length) {
      showToast('Please select at least one order.', 'error');
      return;
    }
    var noun = requestType === 'refill' ? 'refill' : 'cancellation';
    $('#bulkRequestLabel').text(requestType === 'refill' ? 'Request refill' : 'Request cancel');
    $('#bulkRequestText').html(
      'Send a <strong>' + noun + '</strong> request to the provider for <strong>' + requestIds.length +
      '</strong> selected order(s)?<br><small class="text-muted">Only orders whose service has ' +
      (requestType === 'refill' ? 'refill' : 'cancel') +
      ' enabled and that were sent to a provider are submitted; the rest are skipped.</small>'
    );
    $('#bulkRequestResult').hide().empty();
    $('#confirmBulkRequestBtn').show().prop('disabled', false).find('.btn-text').show().end().find('.fa-spinner').hide();
    $('#bulkRequestCancelBtn').text('Cancel').prop('disabled', false);
    requestDidSend = false;
    $('#bulkRequestModal').modal('show');
  });

  $('#confirmBulkRequestBtn').on('click', function () {
    var $btn = $(this);
    $btn.prop('disabled', true).find('.btn-text').hide().end().find('.fa-spinner').show();
    $('#bulkRequestCancelBtn').prop('disabled', true);
    $.ajax({
      url: requestUrls[requestType],
      type: 'POST',
      data: { ids: requestIds, csrf_token: csrfToken },
      dataType: 'json'
    }).done(function (res) {
      var $out = $('#bulkRequestResult').empty();
      $('<p/>').append($('<strong/>').text(res.message || 'Done.')).appendTo($out);
      if (res.details && res.details.length) {
        var $ul = $('<ul/>').css({ paddingLeft: '18px', marginBottom: 0 });
        $.each(res.details, function (_, line) { $('<li/>').text(line).appendTo($ul); });
        $out.append($ul);
      }
      if ((res.sent || 0) > 0 && !res.failed && !res.skipped) {
        // Everything was sent: no result dialog, just confirm and refresh the list.
        requestDidSend = false;
        $('#bulkRequestModal').modal('hide');
        showToast(res.message || 'Request sent.', 'success');
        setTimeout(function () { location.reload(); }, 900);
        return;
      }
      $out.show();
      requestDidSend = (res.sent || 0) > 0;
      $btn.hide();
      $('#bulkRequestCancelBtn').text('Close').prop('disabled', false);
    }).fail(function (xhr) {
      showToast((xhr.responseJSON && xhr.responseJSON.message) || 'A server error occurred.', 'error');
      $btn.prop('disabled', false).find('.btn-text').show().end().find('.fa-spinner').hide();
      $('#bulkRequestCancelBtn').prop('disabled', false);
    });
  });

  $('#bulkRequestModal').on('hidden.bs.modal', function () {
    if (requestDidSend) { location.reload(); }
  });
});
</script>

<script>
// ===== Row actions: Disable/Enable refill and Update from provider =====
$(function () {
  function applyRowResult(res) {
    var $row = $('tr[data-order-id="' + res.order_id + '"]');
    if (res.new_status) { $row.find('.status-cell').text(res.new_status); }
    if (res.new_start_count !== undefined) { $row.find('.start-count-cell').text(res.new_start_count); }
    if (res.new_remains !== undefined) { $row.find('.remains-cell').text(res.new_remains); }
    if (res.new_dropdown_html) {
      $row.find('.service-block__action .dropdown').html(
        '<button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>' +
        res.new_dropdown_html
      );
    }
  }
  function postRowAction(url) {
    $('#loading-overlay').css('display', 'flex');
    $.ajax({ url: url, type: 'POST', data: { csrf_token: csrfToken }, dataType: 'json' })
      .done(function (res) {
        if (res && res.success) {
          applyRowResult(res);
          showToast(res.message || 'Done.', 'success');
        } else {
          showToast((res && res.message) || 'The action failed.', 'error');
        }
      })
      .fail(function (xhr) {
        showToast((xhr.responseJSON && xhr.responseJSON.message) || 'A server error occurred.', 'error');
      })
      .always(function () { $('#loading-overlay').hide(); });
  }
  $(document).on('click', '.row-refill-toggle', function (e) {
    e.preventDefault();
    if (window.confirm($(this).data('confirm') || 'Are you sure?')) { postRowAction($(this).data('url')); }
  });
  $(document).on('click', '.row-order-sync', function (e) {
    e.preventDefault();
    postRowAction($(this).data('url'));
  });
});
</script>

<script>
// ===== Filter chip bar =====
(function ($) {
  var $bar = $('#ordersFilterBar');
  if (!$bar.length) return;

  var base = $bar.data('base');
  var optionsUrl = $bar.data('options-url');
  var params = new URLSearchParams(window.location.search);
  var serverRange = String($bar.data('date-default') || '');
  function effectiveRange() { return params.get('date_range_select') || serverRange || 'all'; }

  var DATE_LABELS = {
    all: 'All time', last7: 'Last 7 days', last30: 'Last 30 days', last90: 'Last 90 days',
    lastYear: 'Last year', custom: 'Custom range'
  };
  var ALL_KEYS = [
    'date_range_select', 'custom_date_range', 'provider[]', 'provider', 'service_id[]', 'service_id',
    'mode', 'profit_min', 'profit_max', 'profit_neg', 'charge_min', 'charge_max', 'source[]', 'source',
    'qty_min', 'qty_max', 'fail[]', 'fail'
  ];

  var optionsPromise = null;
  var options = null;
  function loadOptions() {
    if (!optionsPromise) {
      var q = new URLSearchParams();
      ['date_range_select', 'custom_date_range'].forEach(function (k) {
        if (params.get(k)) q.set(k, params.get(k));
      });
      if (!q.get('date_range_select') && serverRange) q.set('date_range_select', serverRange);
      optionsPromise = $.getJSON(optionsUrl + (q.toString() ? '?' + q.toString() : '')).done(function (data) {
        options = data;
      });
    }
    return optionsPromise;
  }

  function getList(name) {
    var vals = params.getAll(name + '[]').concat(params.getAll(name));
    var out = [];
    vals.forEach(function (v) {
      String(v).split(',').forEach(function (p) { p = p.trim(); if (p) out.push(p); });
    });
    return out;
  }
  function getNum(name) {
    var v = params.get(name);
    return v === null ? '' : v;
  }

  // Rebuild the URL: drop the given keys, add the given pairs, always return to page 1.
  function applyFilter(dropKeys, pairs) {
    var next = new URLSearchParams(window.location.search);
    dropKeys.forEach(function (k) { next.delete(k); });
    pairs.forEach(function (kv) {
      if (kv[1] !== '' && kv[1] !== null && kv[1] !== undefined) next.append(kv[0], kv[1]);
    });
    next.delete('page');
    var qs = next.toString();
    window.location.assign(base + (qs ? '?' + qs : ''));
  }

  function rangeText(min, max) {
    if (min !== '' && max !== '') return min + ' – ' + max;
    if (min !== '') return '≥ ' + min;
    if (max !== '') return '≤ ' + max;
    return '';
  }

  function nameFor(listKey, id) {
    if (!options) return null;
    var arr = options[listKey] || [];
    for (var i = 0; i < arr.length; i++) { if (String(arr[i].id) === String(id)) return arr[i].name; }
    return null;
  }
  function labelFor(listKey, key) {
    if (!options) return null;
    var arr = options[listKey] || [];
    for (var i = 0; i < arr.length; i++) { if (arr[i].key === key) return arr[i].label; }
    return null;
  }
  function listSummary(values, resolver) {
    if (!values.length) return '';
    if (values.length === 1) return resolver(values[0]) || '1 selected';
    return values.length + ' selected';
  }

  // ---------- chip definitions ----------
  var chips = [
    { key: 'created', label: 'Created', always: true,
      summary: function () {
        var r = effectiveRange();
        if (r === 'custom' && params.get('custom_date_range')) return params.get('custom_date_range');
        return DATE_LABELS[r] || DATE_LABELS.all;
      },
      active: function () { return !!params.get('date_range_select'); } },
    { key: 'provider', label: 'Provider',
      summary: function () { return listSummary(getList('provider'), function (id) { return nameFor('providers', id); }); },
      active: function () { return getList('provider').length > 0; } },
    { key: 'service', label: 'Service',
      summary: function () { return listSummary(getList('service_id'), function (id) { return nameFor('services', id) ? '#' + id : null; }); },
      active: function () { return getList('service_id').length > 0; } },
    { key: 'mode', label: 'Mode',
      summary: function () { var m = params.get('mode'); return m === 'auto' ? 'Auto' : (m === 'manuel' ? 'Manual' : ''); },
      active: function () { return params.get('mode') === 'auto' || params.get('mode') === 'manuel'; } },
    { key: 'profit', label: 'Profit',
      summary: function () {
        var t = rangeText(getNum('profit_min'), getNum('profit_max'));
        if (params.get('profit_neg')) t = (t ? t + ', ' : '') + 'negative';
        return t;
      },
      active: function () { return getNum('profit_min') !== '' || getNum('profit_max') !== '' || !!params.get('profit_neg'); } },
    { key: 'charge', label: 'Charge',
      summary: function () { return rangeText(getNum('charge_min'), getNum('charge_max')); },
      active: function () { return getNum('charge_min') !== '' || getNum('charge_max') !== ''; } },
    { key: 'source', label: 'Source',
      summary: function () { return listSummary(getList('source'), function (k) { return labelFor('sources', k); }); },
      active: function () { return getList('source').length > 0; } },
    { key: 'qty', label: 'Quantity',
      summary: function () { return rangeText(getNum('qty_min'), getNum('qty_max')); },
      active: function () { return getNum('qty_min') !== '' || getNum('qty_max') !== ''; } },
    { key: 'fail', label: 'Fail reason',
      summary: function () { return listSummary(getList('fail'), function (k) { return labelFor('fail', k); }); },
      active: function () { return getList('fail').length > 0; } }
  ];

  var DROP = {
    provider: ['provider[]', 'provider'], service: ['service_id[]', 'service_id'], mode: ['mode'],
    profit: ['profit_min', 'profit_max', 'profit_neg'], charge: ['charge_min', 'charge_max'],
    source: ['source[]', 'source'], qty: ['qty_min', 'qty_max'], fail: ['fail[]', 'fail']
  };
  chips.forEach(function (c) {
    if (c.key === 'created') {
      c.removable = function () { return effectiveRange() !== 'all'; };
      c.remove = function () { applyFilter(['date_range_select', 'custom_date_range'], [['date_range_select', 'all']]); };
    } else {
      c.removable = c.active;
      c.remove = function () { applyFilter(DROP[c.key], []); };
    }
  });

  // ---------- panel builders ----------
  function field(label, $input) {
    return $('<div class="ofb-field"/>').append($('<label class="ofb-lbl"/>').text(label), $input);
  }
  function applyBtn() {
    return $('<button type="button" class="btn btn-primary ofb-apply"/>').text('Apply');
  }

  function buildCreated($panel) {
    $panel.append($('<h5/>').text('Filter by Created'));
    var $sel = $('<select class="form-control"/>');
    $.each(DATE_LABELS, function (val, text) { $sel.append($('<option/>').val(val).text(text)); });
    $sel.val(effectiveRange());
    var $custom = $('<input type="text" class="form-control" placeholder="Select date range" readonly/>')
      .val(params.get('custom_date_range') || '');
    var $customWrap = $('<div class="ofb-custom-range"/>').append($custom);
    function toggleCustom() { $customWrap.toggle($sel.val() === 'custom'); }
    $sel.on('change', toggleCustom);
    toggleCustom();
    var $apply = applyBtn().on('click', function () {
      var v = $sel.val();
      var pairs = [];
      if (v) pairs.push(['date_range_select', v]);
      if (v === 'custom') {
        if (!$custom.val()) { showToast('Pick a date range first.', 'error'); return; }
        pairs.push(['custom_date_range', $custom.val()]);
      }
      applyFilter(['date_range_select', 'custom_date_range'], pairs);
    });
    $panel.append($sel, $customWrap, $('<div style="height:14px"/>'), $apply);
    if (window.flatpickr) {
      window.flatpickr($custom[0], { mode: 'range', dateFormat: 'Y-m-d', allowInput: false, appendTo: $panel[0] });
    }
  }

  function buildNumberRange($panel, title, minKey, maxKey, minPh, withNegative) {
    $panel.append($('<h5/>').text(title));
    var $min = $('<input type="number" step="any" class="form-control"/>').attr('placeholder', minPh).val(getNum(minKey));
    var $max = $('<input type="number" step="any" class="form-control" placeholder="Max"/>').val(getNum(maxKey));
    $panel.append(field('From', $min), field('To', $max));
    var $neg = null;
    if (withNegative) {
      $neg = $('<input type="checkbox"/>').prop('checked', !!params.get('profit_neg'));
      $panel.append($('<label class="ofb-opt" style="padding-top:0"/>').append($neg, document.createTextNode(' Negative profit only')));
    }
    var $apply = applyBtn().on('click', function () {
      var drop = [minKey, maxKey];
      var pairs = [[minKey, $.trim($min.val())], [maxKey, $.trim($max.val())]];
      if (withNegative) {
        drop.push('profit_neg');
        if ($neg.prop('checked')) pairs.push(['profit_neg', '1']);
      }
      applyFilter(drop, pairs);
    });
    $panel.append($apply);
    $min.add($max).on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $apply.trigger('click'); } });
  }

  // Generic checkbox list. items: [{value,label,count,badge,disabled}]
  function buildList($panel, cfg) {
    $panel.append($('<h5/>').text(cfg.title));
    var $list = $('<div class="ofb-list"/>');
    var $search = null, $sort = null;
    var sortMode = 'count';
    var selected = {};
    cfg.selected.forEach(function (v) { selected[String(v)] = true; });

    function render() {
      var items = cfg.items.slice();
      if (cfg.sortable) {
        items.sort(sortMode === 'count'
          ? function (a, b) { return (b.count - a.count) || a.label.localeCompare(b.label); }
          : function (a, b) { return a.label.localeCompare(b.label); });
      }
      $list.empty();
      var q = $search ? $.trim($search.val()).toLowerCase() : '';
      var shown = 0;
      items.forEach(function (it) {
        var hay = (it.label + ' ' + (it.badge || '')).toLowerCase();
        if (q && hay.indexOf(q) === -1) return;
        var $cb = $('<input type="checkbox"/>').val(it.value).prop('checked', !!selected[String(it.value)])
          .on('change', function () { if (this.checked) selected[String(it.value)] = true; else delete selected[String(it.value)]; });
        var $lab = $('<label class="ofb-opt"/>').toggleClass('is-disabled', !!it.disabled).append($cb);
        if (it.badge) $lab.append($('<span class="ofb-id"/>').text(it.badge));
        $lab.append($('<span/>').text(it.label + (typeof it.count === 'number' ? ' (' + it.count + ')' : '')));
        $list.append($lab);
        shown++;
      });
      if (!shown) $list.append($('<div class="ofb-empty"/>').text('No matches'));
    }

    if (cfg.searchable) {
      $search = $('<input type="text" class="form-control" placeholder="Search"/>').on('input', render);
      var $row = $('<div class="ofb-search-row"/>').append($search, $('<i class="fa fa-spinner fa-spin ofb-spin"/>'));
      if (cfg.sortable) {
        $sort = $('<button type="button" class="ofb-sort" title="Toggle sort (count / name)"><i class="fa fa-sort-amount-down"></i></button>')
          .on('click', function () { sortMode = sortMode === 'count' ? 'name' : 'count'; render(); });
        $row.append($sort);
      }
      $panel.append($row);
    }
    $panel.append($list);
    render();

    var $apply = applyBtn().on('click', function () {
      var vals = Object.keys(selected);
      cfg.onApply(vals);
    });
    $panel.append($apply);
    if ($search) setTimeout(function () { $search.trigger('focus'); }, 0);
  }

  function withOptions($panel, builder) {
    if (options) { builder(); return; }
    $panel.addClass('ofb-loading').append($('<div class="ofb-empty"/>').html('<i class="fa fa-spinner fa-spin"></i> Loading…'));
    loadOptions().done(function () {
      $panel.removeClass('ofb-loading').empty();
      builder();
      renderChips();
    }).fail(function () {
      $panel.empty().append($('<div class="ofb-empty"/>').text('Could not load the filter options.'));
    });
  }

  var builders = {
    created: function ($p) { buildCreated($p); },
    provider: function ($p) {
      withOptions($p, function () {
        buildList($p, {
          title: 'Filter by Provider', searchable: true, sortable: true,
          items: options.providers.map(function (x) { return { value: x.id, label: x.name, count: x.count }; }),
          selected: getList('provider'),
          onApply: function (vals) { applyFilter(['provider[]', 'provider'], vals.map(function (v) { return ['provider[]', v]; })); }
        });
      });
    },
    service: function ($p) {
      $p.addClass('is-wide');
      withOptions($p, function () {
        buildList($p, {
          title: 'Filter by Service', searchable: true,
          items: options.services.map(function (x) { return { value: x.id, label: x.name, badge: String(x.id), disabled: x.disabled }; }),
          selected: getList('service_id'),
          onApply: function (vals) { applyFilter(['service_id[]', 'service_id'], vals.map(function (v) { return ['service_id[]', v]; })); }
        });
      });
    },
    mode: function ($p) {
      withOptions($p, function () {
        var cur = params.get('mode');
        buildList($p, {
          title: 'Filter by Mode',
          items: options.modes.map(function (x) { return { value: x.key, label: x.label, count: x.count }; }),
          selected: cur ? [cur] : [],
          onApply: function (vals) { applyFilter(['mode'], vals.length === 1 ? [['mode', vals[0]]] : []); }
        });
      });
    },
    profit: function ($p) { buildNumberRange($p, 'Filter by Profit', 'profit_min', 'profit_max', 'Min', true); },
    charge: function ($p) { buildNumberRange($p, 'Filter by Charge', 'charge_min', 'charge_max', '0', false); },
    qty: function ($p) { buildNumberRange($p, 'Filter by Quantity', 'qty_min', 'qty_max', '0', false); },
    source: function ($p) {
      withOptions($p, function () {
        buildList($p, {
          title: 'Filter by Source',
          items: options.sources.map(function (x) { return { value: x.key, label: x.label, count: x.count }; }),
          selected: getList('source'),
          onApply: function (vals) { applyFilter(['source[]', 'source'], vals.map(function (v) { return ['source[]', v]; })); }
        });
      });
    },
    fail: function ($p) {
      withOptions($p, function () {
        buildList($p, {
          title: 'Filter by Fail reason',
          items: options.fail.map(function (x) { return { value: x.key, label: x.label, count: x.count }; }),
          selected: getList('fail'),
          onApply: function (vals) { applyFilter(['fail[]', 'fail'], vals.map(function (v) { return ['fail[]', v]; })); }
        });
      });
    }
  };

  // ---------- chip rendering ----------
  var openKey = null;

  function closeAll() {
    openKey = null;
    $bar.find('.ofb-item').removeClass('is-open').find('.ofb-panel').empty();
  }

  function renderChips() {
    var anyActive = false;
    chips.forEach(function (c) {
      var $item = $bar.find('.ofb-item[data-key="' + c.key + '"]');
      if (!$item.length) {
        $item = $('<div class="ofb-item"/>').attr('data-key', c.key)
          .append($('<button type="button" class="ofb-chip"/>'), $('<div class="ofb-panel"/>'));
        $bar.append($item);
      }
      var active = c.active();
      if (c.key === 'created' ? effectiveRange() !== 'last90' : active) anyActive = true;
      var sum = c.summary();
      var $chip = $item.find('.ofb-chip').empty().toggleClass('is-active', c.removable());
      if (c.removable()) {
        $chip.append($('<span class="ofb-x" role="button" tabindex="0" title="Remove filter"><i class="fa fa-times-circle"></i></span>'));
      } else {
        $chip.append($('<i class="fa fa-plus-circle ofb-plus"/>'));
      }
      $chip.append(document.createTextNode(c.label + (sum && (active || c.always) ? ': ' : '')));
      if (sum && (active || c.always)) $chip.append($('<b/>').text(sum));

    });
    var $clear = $bar.find('.ofb-clear');
    if (!$clear.length) {
      $clear = $('<button type="button" class="ofb-clear"/>').text('Clear filters');
      $bar.append($clear);
    }
    $clear.toggleClass('is-enabled', anyActive);
  }

  $bar.on('click', '.ofb-chip', function (e) {
    e.stopPropagation();
    var key = $(this).closest('.ofb-item').data('key');
    var wasOpen = openKey === key;
    closeAll();
    if (wasOpen) return;
    openKey = key;
    var $item = $bar.find('.ofb-item[data-key="' + key + '"]').addClass('is-open');
    var $panel = $item.find('.ofb-panel').empty().removeClass('is-wide');
    builders[key]($panel);
    // keep the panel on screen when the chip sits near the right edge
    var r = $panel[0].getBoundingClientRect();
    if (r.right > window.innerWidth - 8) {
      $panel.css({ left: 'auto', right: 0 });
    } else {
      $panel.css({ left: 0, right: 'auto' });
    }
  });
  $bar.on('click', '.ofb-panel', function (e) { e.stopPropagation(); });
  // "X" on an active chip removes just that filter (Created goes back to All time).
  $bar.on('click keydown', '.ofb-x', function (e) {
    if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
    e.preventDefault();
    e.stopPropagation();
    var key = $(this).closest('.ofb-item').data('key');
    for (var i = 0; i < chips.length; i++) {
      if (chips[i].key === key) { chips[i].remove(); return; }
    }
  });
  $bar.on('click', '.ofb-clear.is-enabled', function () { applyFilter(ALL_KEYS, []); });
  $(document).on('click', function (e) {
    if (!$(e.target).closest('.flatpickr-calendar').length) closeAll();
  });
  $(document).on('keydown', function (e) { if (e.key === 'Escape') closeAll(); });

  renderChips();

  // Resolve provider / service / source names for the active chips.
  if (['provider', 'service_id', 'source', 'fail'].some(function (k) { return getList(k).length; })) {
    loadOptions().done(renderChips);
  }
})(jQuery);
</script>

</body>
</html>
