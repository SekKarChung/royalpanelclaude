"use strict";

(function () {
  function sanitizeOrderIds(value) {
    const compact = String(value || "")
      .replace(/\s+/g, "")
      .replace(/[^0-9,]/g, "")
      .replace(/,+/g, ",")
      .replace(/^,|,$/g, "");

    if (!compact) {
      return "";
    }

    return Array.from(
      new Set(compact.split(",").filter(Boolean)),
    ).join(",");
  }

  function resizeTextarea(textarea) {
    textarea.style.height = "auto";
    textarea.style.height = textarea.scrollHeight + "px";
  }

  function validateOrderIds(textarea) {
    const value = textarea.value.trim();
    if (!value) {
      textarea.setCustomValidity("Enter at least one Order ID.");
      return false;
    }
    if (!/^[0-9]+(?:,[0-9]+)*$/.test(value)) {
      textarea.setCustomValidity(
        "Use numeric Order IDs separated by commas.",
      );
      return false;
    }

    textarea.setCustomValidity("");
    return true;
  }

  function initTicketForm() {
    const form = document.querySelector("[data-ticket-form]");
    if (!form) {
      return;
    }

    const subject = form.querySelector("#subject");
    const subcategoryGroup = form.querySelector("#subcategory_group");
    const orderIdsGroup = form.querySelector("#order_ids_group");
    const subcategory = form.querySelector("#subcategory");
    const orderIds = form.querySelector("#order_ids");
    const submitButton = form.querySelector('button[type="submit"]');
    const orderSubjectId = String(
      subject ? subject.dataset.orderSubjectId || "0" : "0",
    );

    if (
      !subject
      || !subcategoryGroup
      || !orderIdsGroup
      || !subcategory
      || !orderIds
    ) {
      return;
    }

    function toggleOrderFields() {
      const isOrder = orderSubjectId !== "0"
        && subject.value === orderSubjectId;

      subcategoryGroup.classList.toggle("is-hidden", !isOrder);
      orderIdsGroup.classList.toggle("is-hidden", !isOrder);
      subcategory.required = isOrder;
      orderIds.required = isOrder;
      if (!isOrder) {
        orderIds.setCustomValidity("");
      } else {
        resizeTextarea(orderIds);
      }
    }

    subject.addEventListener("change", toggleOrderFields);
    window.addEventListener("pageshow", function (event) {
      if (event.persisted && submitButton) {
        submitButton.disabled = false;
        submitButton.removeAttribute("aria-busy");
      }
    });
    orderIds.addEventListener("input", function () {
      const original = orderIds.value;
      const cleaned = original.replace(/[^0-9,\s]/g, "");
      if (original !== cleaned) {
        const start = Math.max(0, orderIds.selectionStart - 1);
        orderIds.value = cleaned;
        orderIds.setSelectionRange(start, start);
      }
      resizeTextarea(orderIds);
      validateOrderIds(orderIds);
    });
    orderIds.addEventListener("blur", function () {
      orderIds.value = sanitizeOrderIds(orderIds.value);
      resizeTextarea(orderIds);
      if (orderIds.required) {
        validateOrderIds(orderIds);
      }
    });

    form.addEventListener("submit", function (event) {
      if (orderSubjectId !== "0" && subject.value === orderSubjectId) {
        orderIds.value = sanitizeOrderIds(orderIds.value);
        if (!validateOrderIds(orderIds)) {
          event.preventDefault();
          orderIds.reportValidity();
          return;
        }
      }

      if (!form.checkValidity()) {
        event.preventDefault();
        form.reportValidity();
        return;
      }

      if (submitButton) {
        submitButton.disabled = true;
        submitButton.setAttribute("aria-busy", "true");
      }
    });

    toggleOrderFields();
  }

  function initAttachments() {
    const fileInput = document.getElementById("attachments");
    const trigger = document.getElementById("attach-trigger");
    const previewContainer = document.getElementById("attachments-preview");

    if (!fileInput || !trigger || !previewContainer) {
      return;
    }

    const selectedFiles = new DataTransfer();

    function syncFiles() {
      fileInput.files = selectedFiles.files;
      previewContainer.replaceChildren();

      Array.from(selectedFiles.files).forEach(function (file, index) {
        const item = document.createElement("div");
        item.className = "preview-item";

        const icon = document.createElement("i");
        icon.className = "ri-file-image-line";

        const name = document.createElement("span");
        name.className = "file-name";
        name.textContent = file.name;

        const size = document.createElement("span");
        size.className = "file-size";
        size.textContent = "(" + (file.size / 1024).toFixed(1) + " KB)";

        const remove = document.createElement("button");
        remove.type = "button";
        remove.className = "remove-file-btn";
        remove.title = "Remove file";
        remove.dataset.index = String(index);

        const removeIcon = document.createElement("i");
        removeIcon.className = "ri-close-line";
        remove.appendChild(removeIcon);

        item.append(icon, " ", name, " ", size, remove);
        previewContainer.appendChild(item);
      });
    }

    trigger.addEventListener("click", function (event) {
      event.preventDefault();
      fileInput.click();
    });

    fileInput.addEventListener("change", function () {
      if (selectedFiles.files.length + fileInput.files.length > 6) {
        window.alert("You can attach a maximum of 6 files.");
        fileInput.value = "";
        return;
      }

      Array.from(fileInput.files).forEach(function (file) {
        selectedFiles.items.add(file);
      });
      syncFiles();
    });

    previewContainer.addEventListener("click", function (event) {
      const button = event.target.closest(".remove-file-btn");
      if (!button || !previewContainer.contains(button)) {
        return;
      }

      const index = Number.parseInt(button.dataset.index || "", 10);
      if (!Number.isInteger(index)) {
        return;
      }
      selectedFiles.items.remove(index);
      syncFiles();
    });
  }

  function init() {
    initTicketForm();
    initAttachments();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }

  window.TicketsPage = {
    sanitizeOrderIds,
  };
})();
