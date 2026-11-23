/* Admin › Activity logs */
(function (window, document) {
  'use strict';

  var page = document.getElementById('logsPage');
  if (!page) {
    return;
  }

  // Rows-per-page select submits its filter form straight away.
  Array.prototype.forEach.call(page.querySelectorAll('select[data-autosubmit]'), function (select) {
    select.addEventListener('change', function () {
      if (select.form) {
        select.form.submit();
      }
    });
  });

  // Keep "to" >= "from".
  var from = page.querySelector('input[name="from"]');
  var to = page.querySelector('input[name="to"]');
  if (from && to) {
    from.addEventListener('change', function () {
      to.min = from.value || '';
    });
    to.min = from.value || '';
  }

  var table = document.getElementById('logTable');
  var bulk = document.getElementById('logBulk');
  if (!table || !bulk) {
    return;
  }
  var checkAll = document.getElementById('logCheckAll');
  var count = document.getElementById('logBulkCount');

  function boxes() {
    return Array.prototype.slice.call(table.querySelectorAll('.log-check'));
  }

  function sync() {
    var all = boxes();
    var picked = all.filter(function (b) { return b.checked; });
    bulk.hidden = picked.length === 0;
    count.textContent = String(picked.length);
    checkAll.checked = all.length > 0 && picked.length === all.length;
    checkAll.indeterminate = picked.length > 0 && picked.length < all.length;
    all.forEach(function (b) {
      b.closest('tr').classList.toggle('is-selected', b.checked);
    });
  }

  var lastClicked = null;
  table.addEventListener('click', function (event) {
    var box = event.target.closest('.log-check');
    if (!box) {
      return;
    }
    // Shift-click selects a range.
    if (event.shiftKey && lastClicked && lastClicked !== box) {
      var all = boxes();
      var a = all.indexOf(lastClicked);
      var b = all.indexOf(box);
      all.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (el) {
        el.checked = box.checked;
      });
    }
    lastClicked = box;
    sync();
  });

  checkAll.addEventListener('change', function () {
    boxes().forEach(function (b) {
      b.checked = checkAll.checked;
    });
    sync();
  });

  document.getElementById('logBulkClear').addEventListener('click', function () {
    boxes().forEach(function (b) {
      b.checked = false;
    });
    sync();
  });

  bulk.addEventListener('submit', function () {
    Array.prototype.forEach.call(bulk.querySelectorAll('input[name="ids[]"]'), function (el) {
      el.remove();
    });
    boxes().filter(function (b) { return b.checked; }).forEach(function (b) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'ids[]';
      input.value = b.value;
      bulk.appendChild(input);
    });
  });

  sync();
})(window, document);
