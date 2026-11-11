
(function($) {
$(document).ready(function() {

  // Toggle Page display panel
  $('#isAllPage').change(function() {
    if ($(this).prop('checked')) {
      $('#allPages').slideUp(250);
    } else {
      $('#allPages').slideDown(250);
    }
  });

  // Sync Input Elements with Live Preview
  function updateLivePreview() {
    // 1. Sync Title
    var titleVal = $('input[name="title"]').val().trim();
    if(titleVal === "") {
      $('#preview-title-text').text("ANNOUNCEMENT");
    } else {
      $('#preview-title-text').text(titleVal);
    }

    // 2. Sync Icon
    var selectedIcon = $('#icon-select').val();
    var iconGraphic = $('#preview-icon-graphic');

    // Clear existing classes
    iconGraphic.attr('class', 'fa-solid');

    switch(selectedIcon) {
      case 'success':
        iconGraphic.addClass('fa-circle-check preview-icon-success');
        break;
      case 'error':
        iconGraphic.addClass('fa-triangle-exclamation preview-icon-error');
        break;
      case 'warning':
        iconGraphic.addClass('fa-circle-exclamation preview-icon-warning');
        break;
      case 'info':
        iconGraphic.addClass('fa-circle-info preview-icon-info');
        break;
      case 'question':
        iconGraphic.addClass('fa-circle-question preview-icon-question');
        break;
      default:
        iconGraphic.addClass('fa-bell preview-icon-info');
    }

    // 3. Sync Buttons
    var actionText = $('#action-text-input').val().trim();
    if(actionText === "") {
      $('#preview-confirm-btn-el').text("PROCEED");
    } else {
      $('#preview-confirm-btn-el').text(actionText);
    }

    // Check if Urgent -> urgent priority has non-dismissible cancel button
    var priorityVal = $('#priority-select').val();
    if (priorityVal === 'urgent') {
      $('#preview-cancel-btn-el').hide();
      $('#preview-popup').css('border-color', '#FF0055');
      $('.preview-corner-accent').css('border-color', '#FF0055');
      $('#preview-title-text').css('text-shadow', '1px 1px 0px #00F0FF, -1px -1px 0px #FCEE0A');
    } else {
      $('#preview-cancel-btn-el').show();
      $('#preview-popup').css('border-color', '#FCEE0A');
      $('.preview-corner-accent').css('border-color', '#FCEE0A');
      $('#preview-title-text').css('text-shadow', '1px 1px 0px #FF0055, -1px -1px 0px #00F0FF');
    }

    // 4. Sync Position
    var positionVal = $('#position-select').val();
    var popupEl = $('#preview-popup');
    popupEl.removeClass('pos-center pos-top pos-top-right pos-top-left pos-bottom-right');
    popupEl.addClass('pos-' + positionVal);

    // 5. Sync Backdrop Style
    var backdropVal = $('#backdrop-select').val();
    var viewportEl = $('#viewport-backdrop');
    viewportEl.removeClass('sim-backdrop-dimmed sim-backdrop-transparent sim-backdrop-none');
    viewportEl.addClass('sim-backdrop-' + backdropVal);
  }

  // Trigger sync on input changes
  $('input[name="title"], #icon-select, #priority-select, #action-text-input, #position-select, #backdrop-select').on('input change', function() {
    updateLivePreview();
  });

  // Handle Summernote / Textarea Description update
  setInterval(function() {
    var descVal = $('#summernote').val();
    if (descVal.trim() === "" || descVal === "<p><br></p>") {
      $('#preview-desc-body').html("Enter your description text in the editor on the left to see it render here.");
    } else {
      // Never insert unsanitized editor content into the admin DOM.
      if (window.DOMPurify && window.DOMPurify.isSupported) {
        $('#preview-desc-body').html(window.DOMPurify.sanitize(descVal, { USE_PROFILES: { html: true } }));
      } else {
        $('#preview-desc-body').text(descVal);
      }
    }
  }, 400);

  // Initialize preview on load
  updateLivePreview();

  // Validate date logic before submit
  $('.form-premium-layout').on('submit', function(e) {
    var expiryDate = new Date($('input[name="expiry_date"]').val());
    var today = new Date();
    today.setHours(0,0,0,0);

    if (expiryDate < today) {
      e.preventDefault();
      alert('Error: Expiry date must be in the future!');
      return false;
    }
  });

});
})(window.jQuery);
