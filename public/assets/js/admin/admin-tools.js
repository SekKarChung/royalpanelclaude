/* Shared behaviour for admin tools pages (update-prices, coupons, logs). */
(function (window, document) {
  'use strict';

  if (window.AdminTools) {
    return;
  }

  function toast(message) {
    var old = document.querySelector('.at-toast');
    if (old) {
      old.remove();
    }
    var el = document.createElement('div');
    el.className = 'at-toast';
    el.setAttribute('role', 'status');
    el.textContent = message;
    document.body.appendChild(el);
    window.setTimeout(function () {
      el.remove();
    }, 2600);
  }

  /** Resolves true when the admin confirms. Uses SweetAlert when loaded. */
  function confirmAction(text, okLabel, danger) {
    if (typeof window.swal === 'function') {
      try {
        var result = window.swal({
          title: 'Are you sure?',
          text: text,
          icon: danger ? 'warning' : 'info',
          buttons: ['Cancel', okLabel || 'Continue'],
          dangerMode: !!danger
        });
        if (result && typeof result.then === 'function') {
          return result.then(function (value) {
            return !!value;
          });
        }
      } catch (err) {
        // fall through to the native dialog
      }
    }
    return Promise.resolve(window.confirm(text));
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      try {
        if (document.execCommand('copy')) {
          resolve();
        } else {
          reject(new Error('copy failed'));
        }
      } catch (err) {
        reject(err);
      } finally {
        area.remove();
      }
    });
  }

  function openDialog(dialog) {
    if (!dialog) {
      return;
    }
    if (typeof dialog.showModal === 'function') {
      if (!dialog.open) {
        dialog.showModal();
      }
    } else {
      dialog.setAttribute('open', '');
    }
    var focusTarget = dialog.querySelector('[autofocus], input:not([type=hidden]), select, textarea');
    if (focusTarget) {
      window.setTimeout(function () {
        focusTarget.focus();
      }, 30);
    }
  }

  function closeDialog(dialog) {
    if (!dialog) {
      return;
    }
    if (typeof dialog.close === 'function') {
      dialog.close();
    } else {
      dialog.removeAttribute('open');
    }
  }

  // Confirmation for submit buttons: <button data-at-confirm="text" data-at-confirm-ok="Delete">
  document.addEventListener('click', function (event) {
    var button = event.target.closest('button[data-at-confirm]');
    if (!button || button.dataset.atConfirmed === '1') {
      return;
    }
    var form = button.form;
    if (!form) {
      return;
    }
    event.preventDefault();
    event.stopPropagation();
    var danger = button.classList.contains('at-btn-danger') || button.classList.contains('at-btn-danger-ghost') || button.hasAttribute('data-at-danger');
    confirmAction(button.getAttribute('data-at-confirm'), button.getAttribute('data-at-confirm-ok'), danger).then(function (ok) {
      if (!ok) {
        return;
      }
      button.dataset.atConfirmed = '1';
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(button);
      } else {
        button.click();
      }
      window.setTimeout(function () {
        delete button.dataset.atConfirmed;
      }, 500);
    });
  }, true);

  document.addEventListener('click', function (event) {
    var dismiss = event.target.closest('[data-at-dismiss]');
    if (dismiss) {
      var alert = dismiss.closest('.at-alert');
      if (alert) {
        alert.remove();
      }
      return;
    }

    var copy = event.target.closest('[data-at-copy]');
    if (copy) {
      event.preventDefault();
      copyText(copy.getAttribute('data-at-copy')).then(function () {
        copy.classList.add('is-copied');
        toast('Copied “' + copy.getAttribute('data-at-copy') + '”');
        window.setTimeout(function () {
          copy.classList.remove('is-copied');
        }, 1500);
      }, function () {
        toast('Copy failed. Select the text and copy it manually.');
      });
      return;
    }

    var opener = event.target.closest('[data-at-open]');
    if (opener) {
      event.preventDefault();
      openDialog(document.querySelector(opener.getAttribute('data-at-open')));
      return;
    }

    var closer = event.target.closest('[data-at-close]');
    if (closer) {
      event.preventDefault();
      closeDialog(closer.closest('dialog'));
      return;
    }

    // Click on the backdrop closes a dialog.
    if (event.target.tagName === 'DIALOG' && event.target.classList.contains('at-dialog')) {
      var rect = event.target.getBoundingClientRect();
      var inside = event.clientX >= rect.left && event.clientX <= rect.right && event.clientY >= rect.top && event.clientY <= rect.bottom;
      if (!inside) {
        closeDialog(event.target);
      }
    }
  });

  // Prevent double submits on any tools form.
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.closest || !form.closest('.at-page, .at-dialog') || event.defaultPrevented) {
      return;
    }
    if (form.dataset.atSubmitting === '1') {
      event.preventDefault();
      return;
    }
    form.dataset.atSubmitting = '1';
    window.setTimeout(function () {
      delete form.dataset.atSubmitting;
    }, 4000);
  });

  window.AdminTools = {
    toast: toast,
    confirm: confirmAction,
    copy: copyText,
    openDialog: openDialog,
    closeDialog: closeDialog
  };
})(window, document);
