/* Admin › Broadcasts list: filtering, search, bulk selection, row menus and confirmations. */
(function () {
  'use strict';

  var page = document.getElementById('broadcastsPage');
  if (!page) return;

  var rows = Array.prototype.slice.call(page.querySelectorAll('.bc-row'));
  var tabs = Array.prototype.slice.call(page.querySelectorAll('.bc-tab'));
  var search = document.getElementById('bcSearch');
  var priority = document.getElementById('bcPriorityFilter');
  var noMatch = document.getElementById('bcNoMatch');
  var bulkForm = document.getElementById('bcBulkForm');
  var selectAll = document.getElementById('bcSelectAll');
  var selectedCount = document.getElementById('bcSelectedCount');
  var activeFilter = 'all';

  var STORAGE_KEY = 'adminBroadcastsFilter';
  try {
    var saved = window.sessionStorage.getItem(STORAGE_KEY);
    if (saved && page.querySelector('.bc-tab[data-filter="' + saved + '"]')) activeFilter = saved;
  } catch (e) {}

  function visibleRows() {
    return rows.filter(function (row) { return !row.hidden; });
  }

  function applyFilters() {
    var term = search ? search.value.trim().toLowerCase() : '';
    var prio = priority ? priority.value : '';
    var shown = 0;
    rows.forEach(function (row) {
      var ok = (activeFilter === 'all' || row.getAttribute('data-state') === activeFilter) &&
        (!prio || row.getAttribute('data-priority') === prio) &&
        (!term || (row.getAttribute('data-search') || '').indexOf(term) !== -1);
      row.hidden = !ok;
      if (!ok) {
        var check = row.querySelector('.bc-row-check');
        if (check) check.checked = false;
      }
      if (ok) shown++;
    });
    tabs.forEach(function (tab) {
      var on = tab.getAttribute('data-filter') === activeFilter;
      tab.classList.toggle('is-active', on);
      tab.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    if (noMatch) noMatch.hidden = rows.length === 0 || shown > 0;
    updateSelection();
  }

  function selectedChecks() {
    return rows.map(function (row) { return row.querySelector('.bc-row-check'); })
      .filter(function (check) { return check && check.checked; });
  }

  function updateSelection() {
    var checks = selectedChecks();
    rows.forEach(function (row) {
      var c = row.querySelector('.bc-row-check');
      row.classList.toggle('is-selected', !!(c && c.checked));
    });
    if (bulkForm) bulkForm.hidden = checks.length === 0;
    if (selectedCount) selectedCount.textContent = String(checks.length);
    if (selectAll) {
      var vis = visibleRows();
      var visChecked = vis.filter(function (row) { var c = row.querySelector('.bc-row-check'); return c && c.checked; }).length;
      selectAll.checked = vis.length > 0 && visChecked === vis.length;
      selectAll.indeterminate = visChecked > 0 && visChecked < vis.length;
    }
  }

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      activeFilter = tab.getAttribute('data-filter') || 'all';
      try { window.sessionStorage.setItem(STORAGE_KEY, activeFilter); } catch (e) {}
      applyFilters();
    });
  });
  if (search) search.addEventListener('input', applyFilters);
  if (priority) priority.addEventListener('change', applyFilters);

  var reset = document.getElementById('bcResetFilters');
  if (reset) {
    reset.addEventListener('click', function () {
      activeFilter = 'all';
      if (search) search.value = '';
      if (priority) priority.value = '';
      try { window.sessionStorage.removeItem(STORAGE_KEY); } catch (e) {}
      applyFilters();
    });
  }

  page.addEventListener('change', function (event) {
    if (event.target.classList && event.target.classList.contains('bc-row-check')) updateSelection();
  });
  if (selectAll) {
    selectAll.addEventListener('change', function () {
      visibleRows().forEach(function (row) {
        var c = row.querySelector('.bc-row-check');
        if (c) c.checked = selectAll.checked;
      });
      updateSelection();
    });
  }
  var clear = document.getElementById('bcClearSelection');
  if (clear) {
    clear.addEventListener('click', function () {
      rows.forEach(function (row) { var c = row.querySelector('.bc-row-check'); if (c) c.checked = false; });
      updateSelection();
    });
  }

  // Bulk form: copy the selected ids in as hidden inputs right before submit.
  if (bulkForm) {
    bulkForm.addEventListener('submit', function () {
      Array.prototype.slice.call(bulkForm.querySelectorAll('input[name="ids[]"]')).forEach(function (el) { el.remove(); });
      selectedChecks().forEach(function (check) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'ids[]';
        input.value = check.value;
        bulkForm.appendChild(input);
      });
    });
  }

  // Row "more" menus.
  function closeMenus(except) {
    Array.prototype.slice.call(page.querySelectorAll('.bc-menu.is-open')).forEach(function (menu) {
      if (menu === except) return;
      menu.classList.remove('is-open');
      var t = menu.querySelector('.bc-menu-toggle');
      if (t) t.setAttribute('aria-expanded', 'false');
    });
  }
  page.addEventListener('click', function (event) {
    var toggle = event.target.closest ? event.target.closest('.bc-menu-toggle') : null;
    if (toggle) {
      var menu = toggle.parentNode;
      var open = !menu.classList.contains('is-open');
      closeMenus(menu);
      menu.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        var rect = toggle.getBoundingClientRect();
        menu.classList.toggle('drop-up', window.innerHeight - rect.bottom < 170);
      }
      return;
    }
    if (!event.target.closest || !event.target.closest('.bc-menu')) closeMenus(null);
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') closeMenus(null);
  });

  // Confirmation for destructive buttons (SweetAlert when present, native confirm otherwise).
  page.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('button[data-confirm]') : null;
    if (!button || button.getAttribute('data-confirmed') === '1') return;
    event.preventDefault();
    var message = button.getAttribute('data-confirm');
    var proceed = function () {
      button.setAttribute('data-confirmed', '1');
      var form = button.form;
      if (!form) return;
      if (form.requestSubmit) {
        form.requestSubmit(button);
      } else {
        if (button.name) {
          var hidden = document.createElement('input');
          hidden.type = 'hidden';
          hidden.name = button.name;
          hidden.value = button.value;
          form.appendChild(hidden);
        }
        form.submit();
      }
    };
    if (typeof window.swal === 'function') {
      var result = window.swal({ title: 'Are you sure?', text: message, icon: 'warning', buttons: ['Cancel', 'Yes, continue'], dangerMode: true });
      if (result && typeof result.then === 'function') {
        result.then(function (ok) { if (ok) proceed(); });
        return;
      }
    }
    if (window.confirm(message)) proceed();
  }, true);

  // Flash message close.
  Array.prototype.slice.call(page.querySelectorAll('.bc-alert-close')).forEach(function (btn) {
    btn.addEventListener('click', function () { btn.parentNode.remove(); });
  });

  applyFilters();
})();
