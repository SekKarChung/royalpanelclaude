(function () {
  "use strict";

  document.addEventListener("click", function (event) {
    var action = event.target.closest(".panel-action");
    if (action) {
      event.preventDefault();
      var form = document.getElementById("panelActionForm");
      var status = document.getElementById("panelActionStatus");
      var message = document.getElementById("panelActionMessage");
      if (!form || !status || !message) {
        return;
      }
      form.action = action.getAttribute("data-action") || "";
      status.value = action.getAttribute("data-status") || "";
      message.textContent =
        action.getAttribute("data-message") || "Confirm this action?";
      return;
    }

    var toggle = event.target.closest(".credential-toggle");
    if (!toggle) {
      return;
    }
    var wrapper = toggle.closest(".credential-field");
    var input = wrapper
      ? wrapper.querySelector(".credential-input")
      : null;
    var icon = toggle.querySelector("i");
    if (!input) {
      return;
    }
    var show = input.type === "password";
    input.type = show ? "text" : "password";
    toggle.setAttribute(
      "aria-label",
      show ? "Hide password" : "Show password"
    );
    if (icon) {
      icon.classList.toggle("fa-eye", !show);
      icon.classList.toggle("fa-eye-slash", show);
    }
  });

  document.addEventListener("submit", function (event) {
    if (event.target.id !== "panelActionForm") {
      return;
    }
    var submit = document.getElementById("panelActionSubmit");
    if (submit) {
      submit.disabled = true;
      submit.textContent = "Working...";
    }
  });
})();
