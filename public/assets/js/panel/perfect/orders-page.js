(function (global) {
  "use strict";

  function actionSelector(action, orderId) {
    var className = action === "refill" ? "refill-order-btn" : "cancel-order-btn";
    return "." + className + '[data-order-id="' + String(orderId).replace(/"/g, '\\"') + '"]';
  }

  function buildActionUrl(siteUrl, action, orderId) {
    return String(siteUrl || "").replace(/\/$/, "") +
      "/orders/" + action + "/" + encodeURIComponent(orderId);
  }

  function cleanScrollParameter(url) {
    var parsed = new URL(url, "http://local.invalid");
    parsed.searchParams.delete("scroll");
    return parsed.pathname + (parsed.search ? parsed.search : "");
  }

  var api = { actionSelector: actionSelector, buildActionUrl: buildActionUrl, cleanScrollParameter: cleanScrollParameter };
  if (typeof module !== "undefined" && module.exports) {
    module.exports = api;
  }
  global.OrdersPage = api;
})(typeof window !== "undefined" ? window : globalThis);

// DOM initialization
(function () {
  "use strict";

  if (typeof document === "undefined") return;

  function getConfig() {
    var root = document.getElementById("ordersPage");
    if (!root) return {};
    return {
      siteUrl: root.getAttribute("data-site-url") || "",
      csrfToken: root.getAttribute("data-csrf-token") || "",
      cancelRequested: root.getAttribute("data-cancel-requested") || "Cancel Requested",
      refillRequested: root.getAttribute("data-refill-requested") || "Refill Requested",
      confirmCancel: root.getAttribute("data-confirm-cancel") || "Submit a cancellation request for this order?",
      confirmRefill: root.getAttribute("data-confirm-refill") || "Submit a refill request for this order?",
      networkError: root.getAttribute("data-network-error") || "The request could not be completed. Try again.",
      invalidResponseTitle: root.getAttribute("data-invalid-response-title") || "Invalid response",
      invalidResponseMessage: root.getAttribute("data-invalid-response-message") || "The server returned an invalid response."
    };
  }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var temp = document.createElement('textarea');
      temp.value = text;
      temp.setAttribute('readonly', '');
      temp.style.position = 'absolute';
      temp.style.left = '-9999px';
      document.body.appendChild(temp);
      temp.select();
      try {
        var ok = document.execCommand('copy');
        if (ok) resolve(); else reject(new Error('Copy failed'));
      } catch (err) {
        reject(err);
      }
      document.body.removeChild(temp);
    });
  }

  function updateLiveRegion(message) {
    var region = document.getElementById("ordersActionStatus");
    if (region) {
      region.textContent = "";
      requestAnimationFrame(function () {
        region.textContent = message;
      });
    }
  }

  function swapToText(btn, text) {
    var span = document.createElement('span');
    span.className = 'action-text';
    span.textContent = text;
    if (btn.classList.contains('table-action')) {
      span.style.display = 'inline-block';
      span.style.fontSize = '0.875rem';
      span.style.color = '#6b7280';
      span.style.fontWeight = '500';
    }
    if (btn.replaceWith) btn.replaceWith(span);
    else if (btn.parentNode) btn.parentNode.replaceChild(span, btn);
  }

  async function submitAction(action, button) {
    var config = getConfig();
    var orderId = button.getAttribute('data-order-id');
    if (!orderId) return;

    var confirmText = action === 'cancel' ? config.confirmCancel : config.confirmRefill;
    var labelText = action === 'cancel' ? config.cancelRequested : config.refillRequested;

    // Confirmation
    var confirmed = false;
    if (typeof Swal !== 'undefined' && Swal.fire) {
      var result = await Swal.fire({
        icon: 'warning',
        title: config[action === 'cancel' ? 'confirmCancel' : 'confirmRefill'],
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'No'
      });
      confirmed = result.isConfirmed;
    } else {
      confirmed = window.confirm(confirmText);
    }
    if (!confirmed) {
      button.disabled = false;
      return;
    }

    var url = OrdersPage.buildActionUrl(config.siteUrl, action, orderId);

    try {
      var response = await fetch(url, {
        method: "POST",
        headers: {
          "X-Requested-With": "XMLHttpRequest",
          "X-CSRF-Token": config.csrfToken,
          "Accept": "application/json"
        },
        credentials: "same-origin",
        cache: "no-store"
      });
      var data = await response.json().catch(function () {
        return { status: "error", title: config.invalidResponseTitle, message: config.invalidResponseMessage };
      });
      if (!response.ok || !data || !["success", "info"].includes(data.status)) {
        throw new Error((data && data.message) || config.networkError);
      }

      // Success: replace only matching buttons for this action/order
      var selector = OrdersPage.actionSelector(action, orderId);
      document.querySelectorAll(selector).forEach(function (matchingBtn) {
        swapToText(matchingBtn, labelText);
      });
      updateLiveRegion(labelText);
    } catch (err) {
      // Re-enable matching buttons
      var selector = OrdersPage.actionSelector(action, orderId);
      document.querySelectorAll(selector).forEach(function (matchingBtn) {
        matchingBtn.disabled = false;
      });
      updateLiveRegion(err.message || config.networkError);
      if (typeof Swal !== 'undefined' && Swal.fire) {
        Swal.fire({ icon: 'error', title: 'Error', text: err.message || config.networkError });
      }
    }
  }

  function updateBulkUI() {
    var checks = document.querySelectorAll('#ordersTableView .orders-checkbox-row:checked');
    var bar = document.getElementById('ordersBulkActions');
    var cnt = document.getElementById('bulkSelectedCount');
    if (!bar || !cnt) return;
    cnt.textContent = checks.length;
    bar.style.display = checks.length ? '' : 'none';
    var all = document.getElementById('selectAllOrders');
    if (all) {
      var rows = document.querySelectorAll('#ordersTableView .orders-checkbox-row');
      all.checked = (rows.length && checks.length === rows.length);
      all.indeterminate = (checks.length > 0 && checks.length < rows.length);
    }
  }

  function applyView(view) {
    var card = document.getElementById('ordersCardView');
    var table = document.getElementById('ordersTableView');
    if (!card || !table) return;
    if (view === 'table') {
      card.style.display = 'none';
      table.style.display = '';
    } else {
      card.style.display = '';
      table.style.display = 'none';
    }
    try { localStorage.setItem('ordersView', view); } catch(e) {}
    var btns = document.querySelectorAll('.orders-view-toggle .view-btn');
    btns.forEach(function(b) {
      b.classList.toggle('active', b.getAttribute('data-view') === view);
      b.setAttribute('aria-pressed', b.getAttribute('data-view') === view ? 'true' : 'false');
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var config = getConfig();

    // Restore scroll position
    try {
      var params = new URLSearchParams(window.location.search);
      var scrollParam = params.get('scroll');
      if (scrollParam) {
        window.scrollTo(0, parseInt(scrollParam));
        var cleanUrl = OrdersPage.cleanScrollParameter(window.location.href);
        window.history.replaceState({}, document.title, cleanUrl);
      }
    } catch (e) {}

    // Initialize search filter select
    try {
      var f = (new URLSearchParams(window.location.search)).get('filter') || 'all';
      var sel = document.querySelector('.search-input-group select[name="filter"]');
      if (sel) sel.value = f;
      var wrapper = document.querySelector('.search-filter-wrapper');
      if (sel && wrapper) {
        sel.addEventListener('mousedown', function() { wrapper.classList.add('is-open'); });
        sel.addEventListener('focus', function() { wrapper.classList.add('is-open'); });
        sel.addEventListener('change', function() { wrapper.classList.remove('is-open'); });
        sel.addEventListener('blur', function() { wrapper.classList.remove('is-open'); });
        sel.addEventListener('keydown', function(e) {
          if (e.key === 'Escape' || e.key === 'Enter' || e.key === 'Tab') {
            wrapper.classList.remove('is-open');
          }
        });
      }
    } catch(e) {}

    // Initialize card/table view
    var saved = null;
    try { saved = localStorage.getItem('ordersView'); } catch(e) {}
    var defaultView = 'table';
    if (!saved && window.matchMedia && window.matchMedia('(max-width: 767px)').matches) {
      defaultView = 'card';
    }
    applyView(saved || defaultView);
    var viewBtns = document.querySelectorAll('.orders-view-toggle .view-btn');
    viewBtns.forEach(function(btn) {
      btn.addEventListener('click', function() { applyView(btn.getAttribute('data-view')); });
    });

    // Copy order ID (single)
    document.body.addEventListener('click', function (e) {
      var target = e.target.closest('.copy-order-id');
      if (!target) return;
      var value = target.getAttribute('data-order-id');
      if (!value) return;
      var successMsg = target.getAttribute('data-copy-success') || 'Copied!';
      var failureMsg = target.getAttribute('data-copy-failure') || 'Copy failed';
      var applyFeedback = function(ok) {
        target.classList.remove('copied');
        target.setAttribute('data-copy-feedback', ok ? successMsg : failureMsg);
        requestAnimationFrame(function() { target.classList.add('copied'); });
        setTimeout(function() {
          target.classList.remove('copied');
          target.removeAttribute('data-copy-feedback');
        }, 1600);
      };
      copyText(value).then(
        function() { applyFeedback(true); updateLiveRegion(successMsg); },
        function() { applyFeedback(false); updateLiveRegion(failureMsg); }
      );
    });

    document.body.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      var target = e.target.closest('.copy-order-id');
      if (!target) return;
      e.preventDefault();
      target.click();
    });

    // Bulk selection
    var table = document.getElementById('ordersTableView');
    if (table) {
      var selectAll = document.getElementById('selectAllOrders');
      if (selectAll) {
        selectAll.addEventListener('change', function() {
          var rows = document.querySelectorAll('#ordersTableView .orders-checkbox-row');
          rows.forEach(function(cb) { cb.checked = selectAll.checked; });
          updateBulkUI();
        });
      }
      table.addEventListener('change', function(e) {
        if (e.target && e.target.classList.contains('orders-checkbox-row')) {
          updateBulkUI();
        }
      });
    }

    // Checkbox cell click area
    if (table) {
      table.addEventListener('click', function(e) {
        var cell = e.target.closest('th.col-check, td.col-check');
        if (!cell) return;
        var cb = cell.querySelector('input[type="checkbox"]');
        if (cb && e.target !== cb) cb.click();
      });
    }

    // Bulk actions (copy IDs / copy links)
    var bar = document.getElementById('ordersBulkActions');
    if (bar) {
      bar.addEventListener('click', function(e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var action = btn.getAttribute('data-action');
        var selectedRows = Array.from(document.querySelectorAll('#ordersTableView tbody tr')).filter(function(tr) {
          var cb = tr.querySelector('.orders-checkbox-row');
          return cb && cb.checked;
        });
        if (!selectedRows.length) return;
        var text = '';
        if (action === 'copy-ids') {
          text = selectedRows.map(function(tr) { return tr.getAttribute('data-order-id'); }).join(',');
        } else if (action === 'copy-links') {
          text = selectedRows.map(function(tr) { return tr.getAttribute('data-order-link') || ''; }).filter(Boolean).join('\n');
        }
        if (text) {
          copyText(text).then(
            function() { updateLiveRegion('Copied!'); },
            function() { updateLiveRegion('Copy failed'); }
          );
        }
      });
    }

    updateBulkUI();

    // Cancel and refill actions
    document.body.addEventListener('click', async function (e) {
      var cancelBtn = e.target.closest('.cancel-order-btn');
      if (cancelBtn && !cancelBtn.disabled) {
        e.preventDefault();
        cancelBtn.disabled = true;
        await submitAction('cancel', cancelBtn);
        return;
      }

      var refillBtn = e.target.closest('.refill-order-btn');
      if (refillBtn && !refillBtn.disabled) {
        e.preventDefault();
        refillBtn.disabled = true;
        await submitAction('refill', refillBtn);
      }
    });
  });
})();
