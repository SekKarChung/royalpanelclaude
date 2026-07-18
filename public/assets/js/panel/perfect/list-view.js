(function () {
  "use strict";

  if (typeof document === "undefined") return;

  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-view-toggle]").forEach(function (toggle) {
      var cardId = toggle.getAttribute("data-card-view");
      var tableId = toggle.getAttribute("data-table-view");
      var storageKey = toggle.getAttribute("data-view-storage") || "pageView";
      var card = document.getElementById(cardId);
      var table = document.getElementById(tableId);
      if (!card || !table) return;

      function applyView(view, persist) {
        var tableView = view === "table";
        card.style.display = tableView ? "none" : "";
        table.style.display = tableView ? "" : "none";

        toggle.querySelectorAll(".view-btn").forEach(function (button) {
          var isActive = button.getAttribute("data-view") === view;
          button.classList.toggle("active", isActive);
          button.setAttribute("aria-pressed", isActive ? "true" : "false");
        });

        if (persist) {
          try { localStorage.setItem(storageKey, view); } catch (error) {}
        }
      }

      var savedView = null;
      try { savedView = localStorage.getItem(storageKey); } catch (error) {}
      applyView(savedView === "card" ? "card" : "table", false);

      toggle.querySelectorAll(".view-btn").forEach(function (button) {
        button.addEventListener("click", function () {
          applyView(button.getAttribute("data-view"), true);
        });
      });
    });
  });
})();
