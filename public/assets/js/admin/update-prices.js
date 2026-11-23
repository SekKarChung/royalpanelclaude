/* Admin › Bulk price update */
(function (window, document) {
  'use strict';

  var form = document.getElementById('priceForm');
  if (!form) {
    return;
  }

  var precision = parseInt(form.getAttribute('data-precision'), 10);
  if (isNaN(precision)) {
    precision = 4;
  }
  var valueInput = document.getElementById('priceValue');
  var unit = document.getElementById('priceUnit');
  var example = document.getElementById('priceExample');
  var providerField = document.getElementById('providerField');
  var catList = document.getElementById('catList');
  var catSearch = document.getElementById('catSearch');
  var catCount = document.getElementById('catCount');
  var applyBtn = document.getElementById('priceApplyBtn');
  var preview = {
    card: document.getElementById('pricePreview'),
    summary: document.getElementById('pvSummary'),
    body: document.getElementById('pvBody'),
    count: document.getElementById('pvCount'),
    before: document.getElementById('pvAvgBefore'),
    after: document.getElementById('pvAvgAfter'),
    custom: document.getElementById('pvCustom'),
    floored: document.getElementById('pvFloored'),
    rows: document.getElementById('pvRows'),
    error: document.getElementById('pvError')
  };
  var lastPreview = null;
  var timer = null;
  var requestSeq = 0;

  function checked(name) {
    var el = form.querySelector('input[name="' + name + '"]:checked');
    return el ? el.value : '';
  }

  function parseAmount(raw) {
    var value = String(raw || '').replace(/\s/g, '');
    if (value.indexOf(',') !== -1 && value.indexOf('.') === -1) {
      value = value.replace(',', '.');
    } else {
      value = value.replace(/,/g, '');
    }
    if (!/^\d*\.?\d+$/.test(value)) {
      return null;
    }
    return parseFloat(value);
  }

  function compute(price, direction, method, amount) {
    if (method === 'percent' && price <= 0) {
      return 0;
    }
    var delta = method === 'percent' ? price * amount / 100 : amount;
    var next = direction === 'decrease' ? price - delta : price + delta;
    var floor = precision > 0 ? 1 / Math.pow(10, precision) : 1;
    return Math.max(floor, next);
  }

  function localError() {
    var amount = parseAmount(valueInput.value);
    if (valueInput.value.trim() === '') {
      return 'empty';
    }
    if (amount === null || amount <= 0) {
      return 'Enter a number greater than zero.';
    }
    if (checked('method') === 'percent') {
      if (checked('direction') === 'decrease' && amount >= 100) {
        return 'A decrease must be less than 100% (100% would make services free).';
      }
      if (amount > 1000) {
        return 'Percentage must be 1000% or less.';
      }
    }
    return '';
  }

  function syncForm() {
    var method = checked('method');
    var direction = checked('direction');
    unit.textContent = method === 'fixed' ? unit.getAttribute('data-currency-label') : '%';
    providerField.hidden = checked('scope') !== 'api';

    var amount = parseAmount(valueInput.value);
    if (amount && amount > 0) {
      var after = compute(1, direction, method, amount);
      example.textContent = 'Example: a service priced ' + (1).toFixed(precision) + ' becomes ' + after.toFixed(precision) + '.';
    } else {
      example.textContent = 'Example: enter an amount to see how a price of ' + (1).toFixed(precision) + ' changes.';
    }

    applyBtn.classList.toggle('at-btn-danger', direction === 'decrease');
    applyBtn.classList.toggle('at-btn-primary', direction !== 'decrease');

    var chips = document.querySelectorAll('#priceQuick .at-chip');
    Array.prototype.forEach.call(chips, function (chip) {
      chip.classList.toggle('is-active', amount !== null && parseFloat(chip.getAttribute('data-quick')) === amount);
    });

    if (catList) {
      var n = catList.querySelectorAll('input:checked').length;
      catCount.textContent = n ? n + ' selected' : 'All categories';
    }
  }

  function setError(message) {
    preview.error.hidden = !message;
    preview.error.querySelector('span').textContent = message || '';
  }

  function render(data) {
    lastPreview = data;
    setError('');
    preview.summary.textContent = data.summary;
    preview.body.hidden = false;
    preview.count.textContent = String(data.changed);
    preview.before.textContent = data.avg_before;
    preview.after.textContent = data.avg_after;
    preview.after.className = parseFloat(data.avg_after) >= parseFloat(data.avg_before) ? 'at-up' : 'at-down';
    preview.custom.hidden = !data.custom;
    preview.custom.textContent = data.custom ? 'Plus ' + data.custom + ' custom client price' + (data.custom === 1 ? '' : 's') + '.' : '';
    preview.floored.hidden = !data.floored;
    preview.floored.querySelector('span').textContent = data.floored
      ? data.floored + ' service' + (data.floored === 1 ? '' : 's') + ' would drop to the minimum price.'
      : '';

    preview.rows.innerHTML = '';
    if (!data.samples.length) {
      var tr = document.createElement('tr');
      var td = document.createElement('td');
      td.colSpan = 3;
      td.className = 'at-muted';
      td.textContent = data.services ? 'None of the matching services change (free services stay free).' : 'No services match these filters.';
      tr.appendChild(td);
      preview.rows.appendChild(tr);
    }
    data.samples.forEach(function (row) {
      var tr = document.createElement('tr');
      var name = document.createElement('td');
      name.innerHTML = '<span class="at-cell-title"></span><span class="at-cell-sub"></span>';
      name.firstChild.textContent = row.name;
      name.lastChild.textContent = '#' + row.id;
      var before = document.createElement('td');
      before.className = 'at-num at-muted';
      before.textContent = row.old;
      var after = document.createElement('td');
      after.className = 'at-num ' + (parseFloat(row.new) >= parseFloat(row.old) ? 'at-up' : 'at-down');
      after.textContent = row.new;
      tr.appendChild(name);
      tr.appendChild(before);
      tr.appendChild(after);
      preview.rows.appendChild(tr);
    });
    if (data.changed > data.samples.length) {
      var more = document.createElement('tr');
      var cell = document.createElement('td');
      cell.colSpan = 3;
      cell.className = 'at-muted';
      cell.textContent = '…and ' + (data.changed - data.samples.length) + ' more';
      more.appendChild(cell);
      preview.rows.appendChild(more);
    }
  }

  function requestPreview() {
    var problem = localError();
    lastPreview = null;
    if (problem) {
      preview.body.hidden = true;
      preview.summary.textContent = 'Enter an amount to see which services change.';
      setError(problem === 'empty' ? '' : problem);
      valueInput.classList.toggle('is-invalid', problem !== 'empty');
      return;
    }
    valueInput.classList.remove('is-invalid');
    var seq = ++requestSeq;
    preview.card.classList.add('at-loading');
    fetch(form.getAttribute('data-preview-url'), {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (res) {
      return res.json().catch(function () {
        throw new Error('The server returned an unexpected response.');
      });
    }).then(function (data) {
      if (seq !== requestSeq) {
        return;
      }
      if (!data.ok) {
        preview.body.hidden = true;
        setError((data.errors || ['Preview failed.']).join(' '));
        return;
      }
      render(data);
    }).catch(function (err) {
      if (seq === requestSeq) {
        setError(err.message || 'Preview failed.');
      }
    }).then(function () {
      if (seq === requestSeq) {
        preview.card.classList.remove('at-loading');
      }
    });
  }

  function schedulePreview() {
    syncForm();
    window.clearTimeout(timer);
    timer = window.setTimeout(requestPreview, 350);
  }

  form.addEventListener('input', schedulePreview);
  form.addEventListener('change', schedulePreview);
  document.getElementById('pricePreviewBtn').addEventListener('click', requestPreview);

  document.getElementById('priceQuick').addEventListener('click', function (event) {
    var chip = event.target.closest('[data-quick]');
    if (!chip) {
      return;
    }
    valueInput.value = chip.getAttribute('data-quick');
    schedulePreview();
  });

  if (catList) {
    catSearch.addEventListener('input', function () {
      var q = catSearch.value.trim().toLowerCase();
      Array.prototype.forEach.call(catList.querySelectorAll('.at-check'), function (row) {
        row.hidden = q !== '' && row.getAttribute('data-name').indexOf(q) === -1;
      });
    });
    form.addEventListener('click', function (event) {
      var btn = event.target.closest('[data-cat]');
      if (!btn) {
        return;
      }
      var select = btn.getAttribute('data-cat') === 'all';
      Array.prototype.forEach.call(catList.querySelectorAll('.at-check'), function (row) {
        if (!select || !row.hidden) {
          row.querySelector('input').checked = select;
        }
      });
      schedulePreview();
    });
  }

  form.addEventListener('submit', function (event) {
    if (form.dataset.confirmed === '1') {
      return;
    }
    event.preventDefault();
    var problem = localError();
    if (problem) {
      setError(problem === 'empty' ? 'Enter an amount first.' : problem);
      valueInput.classList.add('is-invalid');
      valueInput.focus();
      return;
    }
    var text = lastPreview
      ? lastPreview.summary + '. ' + lastPreview.changed + ' service price' + (lastPreview.changed === 1 ? '' : 's') +
        (lastPreview.custom ? ' and ' + lastPreview.custom + ' custom price' + (lastPreview.custom === 1 ? '' : 's') : '') +
        ' will change. You can undo this from Recent changes.'
      : 'Apply this price change now? You can undo it from Recent changes.';
    window.AdminTools.confirm(text, 'Apply change', checked('direction') === 'decrease').then(function (ok) {
      if (!ok) {
        return;
      }
      form.dataset.confirmed = '1';
      applyBtn.disabled = true;
      applyBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Applying…';
      form.submit();
    });
  });

  syncForm();
  if (valueInput.value.trim() !== '') {
    requestPreview();
  }
})(window, document);
