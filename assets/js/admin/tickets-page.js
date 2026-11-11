"use strict";

(function ($) {
  function updateSelection() {
    const count = $(".selectOrder:checked").length;
    $(".countOrders").text(count);
    $(".bulkbar").toggleClass("bulk-actions-visible", count > 0);
    $("#checkAll").prop(
      "checked",
      count > 0 && count === $(".selectOrder").length,
    );
  }

  $(document)
    .off("change.tickets", "#checkAll")
    .on("change.tickets", "#checkAll", function () {
      $(".selectOrder").prop("checked", this.checked);
      updateSelection();
    })
    .off("change.tickets", ".selectOrder")
    .on("change.tickets", ".selectOrder", updateSelection)
    .off("click.tickets", ".bulkorder")
    .on("click.tickets", ".bulkorder", function (event) {
      event.preventDefault();
      if ($(".selectOrder:checked").length === 0) {
        window.alert("Select at least one ticket.");
        return;
      }
      $("#bulkStatus").val(String($(this).data("type") || ""));
      $("#confirmYes").removeAttr("href");
      $("#confirmChange").modal("show");
    });

  $("#confirmYes")
    .off("click.tickets")
    .on("click.tickets", function (event) {
      if (!$("#bulkStatus").val()) {
        return;
      }
      event.preventDefault();
      event.stopImmediatePropagation();
      $("#confirmChange").modal("hide");
      $("#changebulkForm").trigger("submit");
    });

  updateSelection();
})(window.jQuery);
