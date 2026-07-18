(function () {
  "use strict";

  document.addEventListener("click", function (event) {
    var button = event.target.closest("[data-password-target]");
    if (!button) {
      return;
    }
    var selector = button.getAttribute("data-password-target");
    var input = selector ? document.querySelector(selector) : null;
    var icon = button.querySelector("i");
    if (!input) {
      return;
    }
    var show = input.type === "password";
    input.type = show ? "text" : "password";
    button.setAttribute(
      "aria-label",
      show ? "Hide password" : "Show password"
    );
    if (icon) {
      icon.classList.toggle("fa-eye", !show);
      icon.classList.toggle("fa-eye-slash", show);
    }
  });

  document.addEventListener("submit", function (event) {
    var form = event.target.closest("[data-child-panels-form]");
    if (!form) {
      return;
    }
    var password = form.querySelector("#admin_password");
    var confirmation = form.querySelector("#confirm_password");
    if (
      password &&
      confirmation &&
      password.value !== confirmation.value
    ) {
      event.preventDefault();
      confirmation.setCustomValidity("Passwords do not match.");
      confirmation.reportValidity();
      return;
    }
    if (confirmation) {
      confirmation.setCustomValidity("");
    }
    var submit = form.querySelector('button[type="submit"]');
    if (submit) {
      submit.disabled = true;
      submit.textContent = "Submitting...";
    }
  });

  document.addEventListener("input", function (event) {
    if (event.target.id === "confirm_password") {
      event.target.setCustomValidity("");
    }
  });
})();
