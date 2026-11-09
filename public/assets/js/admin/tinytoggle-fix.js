// Fix for tinytoggle multiple toggle issue
(function($) {
    window.initSecretToggle = function() {
        $(".tiny-toggle").off('change').each(function() {
            var $toggle = $(this);
            var isProcessing = false;

            // Remove existing instance if any
            if ($toggle.data('tt')) {
                try { $toggle.data('tt').destroy(); } catch(e) {}
            }

            $toggle.tinyToggle({
                onCheck: function() {
                    if (isProcessing) return false;
                    isProcessing = true;

                    var id = $toggle.attr("data-id");
                    var action = $toggle.attr("data-url");
                    var token = $toggle.attr("data-token");

                    // Store original state in case we need to revert
                    var originalState = $toggle.prop('checked');

                    $.ajax({
                        url: action,
                        type: 'POST',
                        data: {
                            id: id,
                            type: 'on',
                            csrf_token: token
                        },
                        dataType: 'text'
                    }).done(function(result) {
                        var ok = (typeof result === 'string' ? result.trim() : result) == '1';
                        // Only update visual state if server confirms success
                        if (ok) {
                            $toggle.prop('checked', true);
                            updateToggleVisuals($toggle, true);
                            $('[data-toggle="' + id + '"]').removeClass("grey");
                        } else {
                            // Revert if server failed
                            $toggle.prop('checked', !originalState);
                            updateToggleVisuals($toggle, !originalState);
                            showErrorToast();
                        }
                    }).fail(function() {
                        // Revert on request failure
                        $toggle.prop('checked', originalState);
                        updateToggleVisuals($toggle, originalState);
                        showErrorToast();
                    }).always(function() {
                        isProcessing = false;
                    });

                    return false; // Prevent immediate visual change
                },
                onUncheck: function() {
                    if (isProcessing) return false;
                    isProcessing = true;

                    var id = $toggle.attr("data-id");
                    var action = $toggle.attr("data-url");
                    var token = $toggle.attr("data-token");

                    // Store original state in case we need to revert
                    var originalState = $toggle.prop('checked');

                    $.ajax({
                        url: action,
                        type: 'POST',
                        data: {
                            id: id,
                            type: 'off',
                            csrf_token: token
                        },
                        dataType: 'text'
                    }).done(function(result) {
                        var ok = (typeof result === 'string' ? result.trim() : result) == '1';
                        if (ok) {
                            $toggle.prop('checked', false);
                            updateToggleVisuals($toggle, false);
                             $('[data-toggle="' + id + '"]').addClass("grey");
                        } else {
                            $toggle.prop('checked', !originalState);
                            updateToggleVisuals($toggle, !originalState);
                            showErrorToast();
                        }
                    }).fail(function() {
                        $toggle.prop('checked', originalState);
                        updateToggleVisuals($toggle, originalState);
                        showErrorToast();
                    }).always(function() {
                        isProcessing = false;
                    });

                    return false; // Prevent immediate visual change
                }
            });

            // The plugin only binds the inner <i>; make the whole icon area clickable.
            var $icon = $toggle.parent(".tt").find(".tt-icon");
            $icon.off("click.secretToggle").on("click.secretToggle", function (e) {
                if ($(e.target).closest("i").length) return;
                e.preventDefault();
                e.stopPropagation();
                $toggle.tinyToggle("toggle");
            });
        });
    };

    function updateToggleVisuals($toggle, state) {
        if (state) {
            $toggle.parent().find('.toggle').addClass('toggle-on').removeClass('toggle-off');
        } else {
            $toggle.parent().find('.toggle').addClass('toggle-off').removeClass('toggle-on');
        }
    }

    function showErrorToast() {
        $.toast({
            heading: "Operation Failed",
            text: "Please try again",
            icon: "error",
            loader: true,
            loaderBg: "#9EC600"
        });
    }
})(jQuery);
