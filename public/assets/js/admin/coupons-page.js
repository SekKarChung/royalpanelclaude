/* Admin › Coupons */
(function (window, document) {
  'use strict';

  var page = document.getElementById('couponPage');
  if (!page) {
    return;
  }

  var FILTER_KEY = 'adminCouponFilter';
  var table = document.getElementById('couponTable');
  var search = document.getElementById('couponSearch');
  var noMatch = document.getElementById('couponNoMatch');
  var bulk = document.getElementById('couponBulk');
  var bulkCount = document.getElementById('couponBulkCount');
  var checkAll = document.getElementById('couponCheckAll');
  var activeFilter = 'all';

  /* ---------------------------------------------------------- filtering */
  function rows() {
    return table ? Array.prototype.slice.call(table.tBodies[0].rows) : [];
  }

  function applyFilter() {
    if (!table) {
      return;
    }
    var q = search.value.trim().toLowerCase();
    var shown = 0;
    rows().forEach(function (row) {
      var visible = (activeFilter === 'all' || row.getAttribute('data-state') === activeFilter) &&
        (q === '' || row.getAttribute('data-code').indexOf(q) !== -1);
      row.hidden = !visible;
      if (!visible) {
        var box = row.querySelector('.coupon-check');
        if (box && box.checked) {
          box.checked = false;
          row.classList.remove('is-selected');
        }
      }
      if (visible) {
        shown++;
      }
    });
    noMatch.hidden = shown !== 0;
    syncBulk();
  }

  page.addEventListener('click', function (event) {
    var tab = event.target.closest('[data-coupon-filter]');
    if (!tab) {
      return;
    }
    activeFilter = tab.getAttribute('data-coupon-filter');
    Array.prototype.forEach.call(page.querySelectorAll('[data-coupon-filter]'), function (el) {
      var on = el === tab;
      el.classList.toggle('is-active', on);
      el.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    try {
      window.sessionStorage.setItem(FILTER_KEY, activeFilter);
    } catch (err) {
      // storage unavailable
    }
    applyFilter();
  });

  if (search) {
    search.addEventListener('input', applyFilter);
  }

  try {
    var saved = window.sessionStorage.getItem(FILTER_KEY);
    var savedTab = saved && page.querySelector('[data-coupon-filter="' + saved + '"]');
    if (savedTab) {
      savedTab.click();
    }
  } catch (err) {
    // storage unavailable
  }

  /* ---------------------------------------------------------- selection */
  function selected() {
    return rows().filter(function (row) {
      var box = row.querySelector('.coupon-check');
      return box && box.checked && !row.hidden;
    });
  }

  function syncBulk() {
    if (!table) {
      return;
    }
    var visible = rows().filter(function (r) { return !r.hidden; });
    var picked = selected();
    bulk.hidden = picked.length === 0;
    bulkCount.textContent = String(picked.length);
    checkAll.checked = visible.length > 0 && picked.length === visible.length;
    checkAll.indeterminate = picked.length > 0 && picked.length < visible.length;
  }

  if (table) {
    table.addEventListener('change', function (event) {
      if (event.target === checkAll) {
        rows().forEach(function (row) {
          if (!row.hidden) {
            row.querySelector('.coupon-check').checked = checkAll.checked;
            row.classList.toggle('is-selected', checkAll.checked);
          }
        });
      } else if (event.target.classList.contains('coupon-check')) {
        event.target.closest('tr').classList.toggle('is-selected', event.target.checked);
      }
      syncBulk();
    });

    bulk.addEventListener('submit', function () {
      Array.prototype.forEach.call(bulk.querySelectorAll('input[name="ids[]"]'), function (el) {
        el.remove();
      });
      selected().forEach(function (row) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'ids[]';
        input.value = row.querySelector('.coupon-check').value;
        bulk.appendChild(input);
      });
    });

    document.getElementById('couponBulkClear').addEventListener('click', function () {
      checkAll.checked = false;
      rows().forEach(function (row) {
        row.querySelector('.coupon-check').checked = false;
        row.classList.remove('is-selected');
      });
      syncBulk();
    });
  }

  /* -------------------------------------------------------- create/edit */
  var dialog = document.getElementById('couponDialog');
  var form = document.getElementById('couponForm');
  var f = {
    id: document.getElementById('couponId'),
    code: document.getElementById('couponCode'),
    generate: document.getElementById('couponGenerate'),
    codeHelp: document.getElementById('couponCodeHelp'),
    amount: document.getElementById('couponAmount'),
    uses: document.getElementById('couponUses'),
    usesLabel: document.getElementById('couponUsesLabel'),
    usesHelp: document.getElementById('couponUsesHelp'),
    expires: document.getElementById('couponExpires'),
    active: document.getElementById('couponActive'),
    summary: document.getElementById('couponSummary'),
    error: document.getElementById('couponFormError'),
    title: document.getElementById('couponDialogTitle'),
    submit: document.getElementById('couponSubmit')
  };
  var currency = (form.querySelector('.at-addon') || {}).textContent || '';
  var mode = 'new';
  var CODE_RE = /^[A-Za-z0-9][A-Za-z0-9_-]{2,63}$/;
  var ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

  function randomCode() {
    var out = '';
    var bytes = new Uint32Array(8);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(bytes);
    } else {
      for (var j = 0; j < 8; j++) {
        bytes[j] = Math.floor(Math.random() * 4294967296);
      }
    }
    for (var i = 0; i < 8; i++) {
      out += ALPHABET.charAt(bytes[i] % ALPHABET.length);
    }
    return out;
  }

  function parseAmount(raw) {
    var value = String(raw || '').replace(/\s/g, '');
    if (value.indexOf(',') !== -1 && value.indexOf('.') === -1) {
      value = value.replace(',', '.');
    } else {
      value = value.replace(/,/g, '');
    }
    return /^\d*\.?\d+$/.test(value) ? parseFloat(value) : null;
  }

  function fmt(n) {
    return (Math.round(n * 10000) / 10000).toLocaleString(undefined, { maximumFractionDigits: 4 });
  }

  function dateIn(days) {
    var d = new Date();
    d.setDate(d.getDate() + days);
    var m = String(d.getMonth() + 1).padStart(2, '0');
    var day = String(d.getDate()).padStart(2, '0');
    return d.getFullYear() + '-' + m + '-' + day;
  }

  function updateSummary() {
    var amount = parseAmount(f.amount.value);
    var uses = parseInt(f.uses.value, 10);
    if (!amount || isNaN(uses)) {
      f.summary.textContent = 'Fill in the amount and number of uses.';
      return;
    }
    var parts = [];
    if (mode === 'new') {
      parts.push('Up to ' + uses + ' client' + (uses === 1 ? '' : 's') + ' each get ' + fmt(amount) + ' ' + currency + '.');
      parts.push('Maximum cost: ' + fmt(amount * uses) + ' ' + currency + '.');
    } else {
      parts.push(uses + ' more client' + (uses === 1 ? '' : 's') + ' can redeem ' + fmt(amount) + ' ' + currency + ' each (up to ' + fmt(amount * uses) + ' ' + currency + ').');
    }
    if (f.expires && f.expires.value) {
      parts.push('Expires at the end of ' + f.expires.value + '.');
    }
    if (f.active && !f.active.checked) {
      parts.push('Saved as paused.');
    }
    f.summary.textContent = parts.join(' ');
  }

  function showError(message) {
    f.error.hidden = !message;
    f.error.textContent = message || '';
  }

  function open(newMode, data) {
    mode = newMode;
    data = data || {};
    showError('');
    form.reset();
    delete form.dataset.atSubmitting;
    f.submit.disabled = false;
    form.action = form.getAttribute(mode === 'edit' ? 'data-edit-action' : 'data-new-action');
    f.id.value = data.id || '';
    f.title.textContent = mode === 'edit' ? 'Edit coupon' : 'New coupon';
    f.submit.querySelector('span').textContent = mode === 'edit' ? 'Save changes' : 'Create coupon';
    f.code.readOnly = mode === 'edit';
    f.code.disabled = mode === 'edit';
    f.generate.hidden = mode === 'edit';
    f.codeHelp.textContent = mode === 'edit'
      ? 'Codes can\'t be changed after creation because redemptions are linked to the code.'
      : '3–64 characters: letters, numbers, dashes and underscores. Codes can\'t be changed later.';
    f.code.value = data.code || (mode === 'new' ? dialog.getAttribute('data-suggested') || randomCode() : '');
    f.amount.value = data.amount || '';
    f.uses.value = data.uses !== undefined ? data.uses : '';
    f.uses.min = mode === 'edit' ? '0' : '1';
    f.usesLabel.textContent = mode === 'edit' ? 'Uses left' : 'Number of uses';
    f.usesHelp.textContent = mode === 'edit'
      ? 'Already redeemed ' + (data.used || 0) + ' time' + (data.used === 1 ? '' : 's') + '. Set to 0 to stop new redemptions.'
      : 'How many clients can redeem it.';
    if (f.expires) {
      f.expires.value = data.expires || '';
      if (mode === 'edit') {
        f.expires.removeAttribute('min');
      } else {
        f.expires.min = dateIn(0);
      }
    }
    if (f.active) {
      f.active.checked = data.active !== undefined ? !!data.active : true;
    }
    updateSummary();
    window.AdminTools.openDialog(dialog);
    window.setTimeout(function () {
      (mode === 'edit' ? f.amount : f.code).focus();
      if (mode === 'new') {
        f.code.select();
      }
    }, 40);
  }

  page.addEventListener('click', function (event) {
    var create = event.target.closest('[data-coupon-new]');
    if (create) {
      open('new');
      return;
    }
    var edit = event.target.closest('[data-coupon-edit]');
    if (edit) {
      try {
        open('edit', JSON.parse(edit.getAttribute('data-coupon-edit')));
      } catch (err) {
        window.AdminTools.toast('Could not open this coupon.');
      }
    }
  });

  f.generate.addEventListener('click', function () {
    f.code.value = randomCode();
    f.code.focus();
  });

  f.code.addEventListener('input', function () {
    var cleaned = f.code.value.replace(/\s+/g, '');
    if (cleaned !== f.code.value) {
      f.code.value = cleaned;
    }
  });

  var quick = document.getElementById('couponExpiryQuick');
  if (quick) {
    quick.addEventListener('click', function (event) {
      var chip = event.target.closest('[data-days]');
      if (!chip) {
        return;
      }
      var days = chip.getAttribute('data-days');
      f.expires.value = days === '' ? '' : dateIn(parseInt(days, 10));
      updateSummary();
    });
  }

  form.addEventListener('input', updateSummary);
  form.addEventListener('change', updateSummary);

  form.addEventListener('submit', function (event) {
    var problems = [];
    if (mode === 'new' && !CODE_RE.test(f.code.value.trim())) {
      problems.push('Coupon codes are 3–64 characters: letters, numbers, dashes and underscores.');
    }
    var amount = parseAmount(f.amount.value);
    if (!amount || amount <= 0) {
      problems.push('Enter the balance amount.');
    }
    var uses = f.uses.value.trim();
    var min = mode === 'edit' ? 0 : 1;
    if (!/^\d+$/.test(uses) || parseInt(uses, 10) < min) {
      problems.push(mode === 'edit' ? 'Uses left must be 0 or more.' : 'Number of uses must be 1 or more.');
    }
    if (problems.length) {
      event.preventDefault();
      showError(problems.join(' '));
      return;
    }
    f.submit.disabled = true;
  });

  // Re-open the dialog with the admin's input after a server-side validation error.
  var old = dialog.getAttribute('data-old');
  if (old) {
    try {
      var data = JSON.parse(old);
      var editRow = data.mode === 'edit' ? page.querySelector('[data-coupon-edit*="\\"id\\":' + parseInt(data.id, 10) + ',"]') : null;
      var base = editRow ? JSON.parse(editRow.getAttribute('data-coupon-edit')) : {};
      open(data.mode === 'edit' ? 'edit' : 'new', {
        id: data.id,
        code: data.mode === 'edit' ? base.code : data.kuponadi,
        amount: data.tutar,
        uses: data.adet,
        used: base.used,
        expires: data.expires_at,
        active: !!data.is_active
      });
      var flash = page.querySelector('.at-alert-error');
      if (flash) {
        showError(flash.querySelector('span').textContent);
        flash.remove();
      }
    } catch (err) {
      // ignore malformed old input
    }
  }
})(window, document);
