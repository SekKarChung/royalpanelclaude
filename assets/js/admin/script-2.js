"use strict";

$(document).ready(function () {
  var site_url = $("head base").attr("href");

  // minPriceCheckbox handler removed (was debug alert)

  // Global AJAX error handler
  $(document).ajaxError(function (event, jqXHR, settings, errorThrown) {
    console.error("Global AJAX error:", settings.url, errorThrown);
  });

  // For forms with data-xhr attribute
  $(document).on("submit", "form[data-xhr]", function (event) {
    event.preventDefault();
    var $form = $(this);

    // Prevent double submission
    if ($form.data("submitting")) {
      return false;
    }
    $form.data("submitting", true);

    // Trigger custom prepareImportData event if defined (for import services)
    if (
      $form.hasClass("import-form") ||
      $form.attr("id") === "importWithCategoriesForm_unique"
    ) {
      $form.triggerHandler("prepareImportData");
    }

    var formData = new FormData($form[0]);
    // S-ADM-03: forms loaded from AJAX modals may omit the hidden CSRF input
    // (module_balance/module_cache/module_child/module_ref). Fall back to the
    // page meta tag so those saves are not rejected with "Invalid security token".
    if (!formData.has("csrf_token")) {
      var csrfMeta = document.querySelector('meta[name="csrf-token"]');
      if (csrfMeta) formData.append("csrf_token", csrfMeta.getAttribute("content") || "");
    }
    var $modalContent = $("#modalContent");
    $modalContent.css("position", "relative");
    var $overlay = $(
      '<div id="loadingOverlay" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.8); z-index: 9999; display: flex; align-items: center; justify-content: center;"><i class="fa fa-spinner fa-spin fa-3x" aria-hidden="true"></i></div>',
    );
    $modalContent.prepend($overlay);
    var action = $form.attr("action");
    var method = $form.attr("method");
    $.ajax({
      url: action,
      type: method,
      data: formData,
      cache: false,
      contentType: false,
      processData: false,
      dataType: "text",
    })
      .done(function (rawResult) {
        let result;
        try {
          result = JSON.parse(rawResult);
        } catch (e) {
          // If parsing fails, check if it's a redirect or success response
          if (
            rawResult.includes("window.location") ||
            rawResult.includes("redirect")
          ) {
            // Handle redirect response
            eval(rawResult);
            return;
          }
          // For backward compatibility, treat non-JSON as success
          result = { s: "success", r: window.location.href };
        }

        var responseStatus = result.status || result.s;
        if (responseStatus === "error") {
          $.toast({
            heading: "Unsuccessful",
            text: result.m || "Operation failed",
            icon: "error",
            loader: true,
            loaderBg: "#9EC600",
          });
          // BUGFIX: Reset submitting flag so the user can retry after fixing validation errors
          $form.data("submitting", false);
          $overlay.remove();
        } else {
          $overlay.html(
            '<i class="fa fa-check fa-3x" style="color: green;"></i>',
          );
          setTimeout(function () {
            $("#modalDiv").modal("hide");
            if (result.new_provider) {
              var provider = result.new_provider;
              // Check if table exists, if not, we might need to refresh
              if ($("table.table tbody").length > 0) {
                var newRowHtml = `
                                <tr id="provider-row-${provider.id}">
                                    <td>${provider.id}</td>
                                    <td>${provider.api_name}</td>
                                    <td class="balance-cell">${provider.balance}</td>
                                    <td class="status-cell">
                                        <i class="fa fa-spinner fa-spin"></i> Checking...
                                    </td>
                                    <td class="text-center">
                                        <div class="dropdown">
                                            <button type="button" class="btn btn-default btn-xs dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" disabled>
                                                Actions <span class="caret"></span>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-right">
                                               <li><a href="#" data-toggle="modal" data-target="#modalDiv" data-action="edit_provider" data-id="${provider.id}">Edit</a></li>
                                               <li><a href="#" class="delete-provider" data-href="${site_url}admin/settings/providers/delete/${provider.id}">Delete</a></li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            `;
                $("table.table tbody").append(newRowHtml);
                // Now trigger the polling for this new row
                startPollingForRow(provider.id);
              } else {
                if (result.r) window.location.href = result.r;
              }
            } else if (result.edited_provider_id) {
              var providerId = result.edited_provider_id;
              var providerName = result.provider_name;
              var row = $("#provider-row-" + providerId);
              if (row.length) {
                // Update provider name in the table if changed
                row.find("td:nth-child(2)").text(providerName);
                // Show loading in status cell and disable actions while checking
                row
                  .find(".balance-cell")
                  .html('<i class="fa fa-spinner fa-spin"></i>');
                row
                  .find(".status-cell")
                  .html('<i class="fa fa-spinner fa-spin"></i> Checking...');
                row.find(".dropdown-toggle").prop("disabled", true);
                // Start polling again to refresh balance and last checked
                startPollingForRow(providerId);
              } else {
                if (result.r) window.location.href = result.r;
              }
            } else if (result.r && result.r !== "") {
              window.location.href = result.r;
            } else {
              window.location.reload();
            }
          }, 500);
        }
      })
      .fail(function () {
        // BUGFIX: Reset submitting flag so the user can retry
        $form.data("submitting", false);
        $overlay.remove();
        $.toast({
          heading: "Error",
          text: "An unexpected error occurred.",
          icon: "error",
          loader: true,
          loaderBg: "#9EC600",
        });
      });
  });

  // Delete-row handler
  $("#delete-row").click(function () {
    var action = $(this).attr("data-url");
    swal({
      title: "Are you sure you want to delete it?",
      text: "If you confirm, this content will be deleted and you may not be able to bring it back.",
      icon: "warning",
      buttons: ["Close", "Yes, I am sure!"],
      dangerMode: true,
    }).then((willDelete) => {
      if (willDelete) {
        $.ajax({
          url: action,
          type: "GET",
          dataType: "json",
          cache: false,
        })
          .done(function (result) {
            if (result && result.r && result.r !== "") {
              window.location.href = result.r;
            }
          })
          .fail(function () {
            $.toast({
              heading: "Unsuccessful",
              text: "Request failed",
              icon: "error",
              loader: true,
              loaderBg: "#9EC600",
            });
          });
      }
    });
  });
});
