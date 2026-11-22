/* Admin › Broadcast create/edit: live preview, templates, helpers and validation. */
(function ($) {
  'use strict';
  if (!$) return;

  $(function () {
    var $form = $('.form-premium-layout');
    var $desc = $('#summernote');
    var EMPTY_DESC = 'Enter your message in the editor to see it render here.';
    var dirty = false;

    function val(selector) {
      var v = $(selector).val();
      return v == null ? '' : String(v);
    }

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function isoDate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function todayIso() { return isoDate(new Date()); }
    function addDays(days) { var d = new Date(); d.setDate(d.getDate() + days); return isoDate(d); }
    function prettyDate(iso, withTime) {
      if (!iso) return '';
      var d = new Date(withTime ? iso : iso + 'T00:00:00');
      if (isNaN(d.getTime())) return iso;
      var opts = { month: 'short', day: 'numeric', year: 'numeric' };
      if (withTime) { opts.hour = '2-digit'; opts.minute = '2-digit'; }
      return d.toLocaleString(undefined, opts);
    }
    function daysFromToday(iso) {
      var target = new Date(iso + 'T00:00:00');
      var now = new Date(); now.setHours(0, 0, 0, 0);
      return Math.round((target - now) / 86400000);
    }
    function summernoteReady() {
      return typeof $.fn.summernote === 'function' && $desc.next('.note-editor').length > 0;
    }
    function descriptionHtml() {
      return summernoteReady() ? String($desc.summernote('code') || '') : val('#summernote');
    }
    function descriptionIsEmpty(html) {
      // DOMParser documents are inert: no scripts run and no images load.
      var text = window.DOMParser
        ? new window.DOMParser().parseFromString(html, 'text/html').body.textContent || ''
        : html.replace(/<[^>]*>/g, '');
      return text.replace(/\s+/g, ' ').trim() === '';
    }

    /* ---------- Page targeting ---------- */
    function updatePagesCount() {
      var total = $('input[name="allPages[]"]').length;
      var checked = $('input[name="allPages[]"]:checked').length;
      $('#bfPagesCount').text(total ? '(' + checked + ' of ' + total + ' selected)' : '');
    }
    $('#isAllPage').on('change', function () {
      if ($(this).prop('checked')) { $('#allPages').slideUp(200); } else { $('#allPages').slideDown(200); }
    });
    $('[data-pages]').on('click', function () {
      var all = $(this).attr('data-pages') === 'all';
      $('.pages-list-item:visible input[name="allPages[]"]').prop('checked', all).trigger('change');
    });
    $('#bfPagesSearch').on('input', function () {
      var term = String($(this).val() || '').toLowerCase().trim();
      $('.pages-list-item').each(function () {
        var name = ($(this).attr('data-page-name') || '') + ' ' + ($(this).find('input').val() || '');
        $(this).toggle(!term || name.toLowerCase().indexOf(term) !== -1);
      });
    });

    /* ---------- Icon picker (drives the hidden select) ---------- */
    function syncIconPicker() {
      var current = val('#icon-select');
      $('.bf-icon-option').each(function () {
        var on = $(this).attr('data-bf-style') === current;
        $(this).toggleClass('is-active', on).attr('aria-checked', on ? 'true' : 'false');
      });
    }
    $('.bf-icon-option').on('click', function () {
      $('#icon-select').val($(this).attr('data-bf-style')).trigger('change');
    });

    /* ---------- Counters, suggestions, presets ---------- */
    function updateCounters() {
      $('[data-counter-for]').each(function () {
        var $input = $('#' + $(this).attr('data-counter-for'));
        var max = parseInt($input.attr('maxlength'), 10) || 0;
        var len = String($input.val() || '').length;
        $(this).find('span').text(len);
        $(this).toggleClass('is-near', max > 0 && len >= max * 0.85);
      });
    }
    $('.bf-suggestions[data-target]').on('click', '.bf-suggestion', function () {
      $('#' + $(this).closest('.bf-suggestions').attr('data-target')).val($(this).text().trim()).trigger('input');
    });
    $('#bfExpiryPresets').on('click', '.bf-suggestion', function () {
      $('#expiry-date-input').val(addDays(parseInt($(this).attr('data-days'), 10) || 7)).trigger('change');
    });
    $('#expiry-date-input').attr('min', todayIso());

    /* ---------- Live preview ---------- */
    var ICONS = {
      success: 'fa-circle-check preview-icon-success',
      error: 'fa-triangle-exclamation preview-icon-error',
      warning: 'fa-circle-exclamation preview-icon-warning',
      info: 'fa-circle-info preview-icon-info',
      question: 'fa-circle-question preview-icon-question'
    };
    var ANIMATIONS = 'bf-anim-fade bf-anim-slide bf-anim-zoom bf-anim-bounce';

    function replayAnimation() {
      var $popup = $('#preview-popup');
      var anim = val('#animation-select') || 'fade';
      $popup.removeClass(ANIMATIONS);
      if ($popup[0]) void $popup[0].offsetWidth; // restart CSS animation
      $popup.addClass('bf-anim-' + anim);
      var seconds = parseInt(val('#duration-select'), 10) || 0;
      var $timer = $('#bfTimer');
      if ($timer.length) {
        $timer.prop('hidden', seconds <= 0);
        var bar = $timer.find('span')[0];
        if (bar && seconds > 0) {
          bar.style.transition = 'none';
          bar.style.width = '100%';
          void bar.offsetWidth;
          bar.style.transition = 'width ' + seconds + 's linear';
          bar.style.width = '0%';
        }
      }
    }

    function updateLivePreview() {
      var title = val('input[name="title"]').trim();
      $('#preview-title-text').text(title === '' ? 'ANNOUNCEMENT' : title);

      $('#preview-icon-graphic').attr('class', 'fa-solid ' + (ICONS[val('#icon-select')] || 'fa-bell preview-icon-info'));
      syncIconPicker();

      var actionText = val('#action-text-input').trim();
      $('#preview-confirm-btn-el').text(actionText === '' ? 'PROCEED' : actionText);

      var urgent = val('#priority-select') === 'urgent';
      $('#preview-cancel-btn-el').toggle(!urgent);
      $('#preview-popup').toggleClass('is-urgent', urgent);
      $('#bfPriorityHint').text(urgent
        ? 'Urgent broadcasts have no dismiss button; users must press the main button.'
        : 'Higher priority broadcasts are shown before others.');

      var $popup = $('#preview-popup');
      $popup.removeClass('pos-center pos-top pos-top-right pos-top-left pos-bottom-right');
      $popup.addClass('pos-' + (val('#position-select') || 'center'));

      var $viewport = $('#viewport-backdrop');
      $viewport.removeClass('sim-backdrop-dimmed sim-backdrop-transparent sim-backdrop-none');
      $viewport.addClass('sim-backdrop-' + (val('#backdrop-select') || 'dimmed'));

      updateCounters();
      updateSummary();
    }

    var lastDesc = null;
    function updateDescriptionPreview() {
      var html = descriptionHtml();
      if (html === lastDesc) return;
      lastDesc = html;
      var $body = $('#preview-desc-body');
      if (html.trim() === '' || html === '<p><br></p>') {
        $body.text(EMPTY_DESC).addClass('is-placeholder');
        return;
      }
      $body.removeClass('is-placeholder');
      // Never insert unsanitized editor content into the admin DOM.
      if (window.DOMPurify && window.DOMPurify.isSupported) {
        $body.html(window.DOMPurify.sanitize(html, { USE_PROFILES: { html: true }, FORBID_TAGS: ['img', 'style', 'form', 'input'] }));
      } else {
        $body.text(html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim());
      }
      updateSummary();
    }

    /* ---------- Summary + checklist ---------- */
    function setSummary(key, icon, text) {
      var $li = $('#bfSummary li[data-key="' + key + '"]');
      $li.find('i').attr('class', icon);
      $li.find('span').text(text);
    }
    function updateSummary() {
      if (!$('#bfSummary').length) return;
      var members = $('input[name="isAllUser"]:checked').val() === '1';
      setSummary('audience', 'fa-solid ' + (members ? 'fa-user-lock' : 'fa-users'), members ? 'Signed-in members only' : 'Everyone, including guests');

      var allPages = $('#isAllPage').prop('checked');
      var picked = $('input[name="allPages[]"]:checked').map(function () {
        return $(this).closest('label').find('.checkbox-label-text').clone().children('code').remove().end().text().trim();
      }).get();
      setSummary('pages', 'fa-solid ' + (allPages ? 'fa-globe' : 'fa-file-lines'), allPages ? 'Every page'
        : (picked.length ? (picked.length <= 3 ? picked.join(', ') : picked.length + ' selected pages') : 'No pages selected yet'));

      var start = val('#start-date-input');
      setSummary('start', 'fa-solid fa-play', start ? 'Starts ' + prettyDate(start, true) : 'Goes live as soon as it is saved');

      var expiry = val('#expiry-date-input');
      if (expiry) {
        var days = daysFromToday(expiry);
        var rel = days === 0 ? 'today' : days === 1 ? 'tomorrow' : days > 1 ? 'in ' + days + ' days' : 'already passed';
        setSummary('expiry', 'fa-regular fa-calendar-xmark', 'Ends after ' + prettyDate(expiry, false) + ' (' + rel + ')');
      } else {
        setSummary('expiry', 'fa-regular fa-calendar-xmark', 'No expiry date set');
      }

      var seconds = parseInt(val('#duration-select'), 10) || 0;
      var urgent = val('#priority-select') === 'urgent';
      var behaviour = seconds > 0 ? 'Closes itself after ' + seconds + 's' : (urgent ? 'Must be acknowledged' : 'Closed by the user');
      if ($('#sound-alert-input').prop('checked')) behaviour += ' · plays a chime';
      setSummary('behaviour', 'fa-solid fa-hand-pointer', behaviour);

      renderChecklist(collectIssues(false));
    }

    function collectIssues(strict) {
      var issues = [];
      var add = function (level, text, field) { issues.push({ level: level, text: text, field: field }); };
      var title = val('input[name="title"]').trim();
      if (!title) add('error', 'Add a title.', 'bf-title');
      if (descriptionIsEmpty(descriptionHtml())) add('error', 'Write the message content.', 'summernote');
      var link = val('#action-link-input').trim();
      if (link && !/^https?:\/\/[^\s]+\.[^\s]+/i.test(link)) add('error', 'The button link must be a full http:// or https:// URL.', 'action-link-input');
      if (!$('#isAllPage').prop('checked') && $('input[name="allPages[]"]:checked').length === 0) add('error', 'Pick at least one page, or show it on every page.', 'isAllPage');
      var expiry = val('#expiry-date-input');
      if (!expiry) add('error', 'Choose an expiry date.', 'expiry-date-input');
      else if (expiry < todayIso()) add('error', 'The expiry date is in the past.', 'expiry-date-input');
      var start = val('#start-date-input');
      if (start && expiry && start.slice(0, 10) > expiry) add('error', 'The start date is after the expiry date.', 'start-date-input');
      if (!strict) {
        if (val('#action-text-input').trim() && !link) add('warn', 'The button has custom text but no link; it will only close the popup.', 'action-link-input');
        if (val('#priority-select') === 'urgent' && (parseInt(val('#duration-select'), 10) || 0) > 0) add('warn', 'Urgent broadcasts that auto-close can be missed. Consider "Never".', 'duration-select');
        if (val('#status-select') === '0') add('info', 'Status is Paused: users will not see it until you activate it.', 'status-select');
      }
      return issues;
    }

    function renderChecklist(issues) {
      var $list = $('#bfChecklist');
      if (!$list.length) return;
      $list.empty();
      if (!issues.length) {
        $list.append($('<div class="bf-check ok">').append('<i class="fa-solid fa-circle-check"></i>', $('<span>').text('Ready to publish.')));
        return;
      }
      issues.forEach(function (issue) {
        var icon = issue.level === 'error' ? 'fa-circle-xmark' : issue.level === 'warn' ? 'fa-triangle-exclamation' : 'fa-circle-info';
        $list.append($('<div class="bf-check">').addClass(issue.level).append('<i class="fa-solid ' + icon + '"></i>', $('<span>').text(issue.text)));
      });
    }

    /* ---------- Templates ---------- */
    $('.bf-template').on('click', function () {
      var data;
      try { data = JSON.parse($(this).attr('data-template') || '{}'); } catch (e) { return; }
      if (dirty && !window.confirm('Replace what you have typed with this template?')) return;
      $('input[name="title"]').val(data.title || '');
      $('#icon-select').val(data.icon || 'info');
      $('#priority-select').val(data.priority || 'normal');
      $('#action-text-input').val(data.action_text || '');
      $('#action-link-input').val(data.action_link || '');
      if (data.days) $('#expiry-date-input').val(addDays(data.days));
      if (summernoteReady()) { $desc.summernote('code', data.description || ''); } else { $desc.val(data.description || ''); }
      $('.bf-template').removeClass('is-active');
      $(this).addClass('is-active');
      dirty = true;
      updateLivePreview();
      updateDescriptionPreview();
      replayAnimation();
      $('html, body').animate({ scrollTop: $form.offset().top - 90 }, 250);
      $('input[name="title"]').trigger('focus');
    });

    /* ---------- Device toggle + replay ---------- */
    $('.bf-device-toggle').on('click', 'button', function () {
      var device = $(this).attr('data-device');
      $(this).addClass('is-active').attr('aria-pressed', 'true').siblings().removeClass('is-active').attr('aria-pressed', 'false');
      $('#viewport-backdrop').toggleClass('is-mobile', device === 'mobile');
      replayAnimation();
    });
    $('#bfReplay').on('click', replayAnimation);

    /* ---------- Wiring ---------- */
    $('input[name="title"], #icon-select, #priority-select, #action-text-input, #action-link-input, #position-select, #backdrop-select, #duration-select, #animation-select, #status-select, #sound-alert-input, #start-date-input, #expiry-date-input, input[name="isAllUser"], #isAllPage')
      .on('input change', updateLivePreview);
    $('#animation-select, #duration-select, #position-select').on('change', replayAnimation);
    $(document).on('change', 'input[name="allPages[]"]', function () { updatePagesCount(); updateSummary(); });
    $desc.on('summernote.change input', updateDescriptionPreview);
    // Fallback poll: covers editors/paths that do not fire change events.
    setInterval(updateDescriptionPreview, 400);

    $form.on('input change', function () { dirty = true; });
    $(window).on('beforeunload', function () {
      if (dirty) return 'You have unsaved changes.';
      return undefined;
    });

    /* ---------- Submit validation ---------- */
    $form.on('submit', function (e) {
      var errors = collectIssues(true);
      var $summary = $('#bfErrorSummary');
      $('.bf-field-error').removeClass('bf-field-error');
      if (errors.length) {
        e.preventDefault();
        if ($summary.length) {
          var $ul = $('<ul>');
          errors.forEach(function (err) {
            $ul.append($('<li>').text(err.text));
            var $field = $('#' + err.field);
            ($field.is('#summernote') && summernoteReady() ? $field.next('.note-editor') : $field).addClass('bf-field-error');
          });
          $summary.empty().append($('<strong>').text('Please fix the following before saving:'), $ul).prop('hidden', false);
          $('html, body').animate({ scrollTop: $summary.offset().top - 100 }, 250);
        } else {
          window.alert(errors.map(function (x) { return x.text; }).join('\n'));
        }
        return false;
      }
      dirty = false;
      $summary.prop('hidden', true);
      $form.find('button[type="submit"]').prop('disabled', true).addClass('is-busy');
      // Keep the clicked button's value (disabled buttons are not submitted).
      var submitter = e.originalEvent && e.originalEvent.submitter;
      if (submitter && submitter.name) {
        $('<input type="hidden">').attr('name', submitter.name).val(submitter.value).appendTo($form);
      }
      return true;
    });

    updatePagesCount();
    updateLivePreview();
    updateDescriptionPreview();
    replayAnimation();
  });
})(window.jQuery);
