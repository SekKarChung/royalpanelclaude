/* =================== functioning.js code=================== */
window.__functioningJsLoaded = true;

// Global AJAX prefilter to automatically inject CSRF token into all jQuery POST requests
$.ajaxPrefilter(function (options, originalOptions, jqXHR) {
  if (options.type === "POST" || options.type === "post") {
    if (typeof options.data === "string") {
      if (options.data.indexOf("csrf_token=") === -1) {
        options.data += (options.data ? "&" : "") + "csrf_token=" + encodeURIComponent(window.csrfTokenVal || "");
      }
    } else if (typeof options.data === "object" && options.data !== null) {
      if (!("csrf_token" in options.data)) {
        options.data.csrf_token = window.csrfTokenVal || "";
      }
    } else if (!options.data) {
      options.data = { csrf_token: window.csrfTokenVal || "" };
    }
  }
});

// -------------------------
// UI Toggles & Basic Events
// -------------------------

// Remove the first DOMContentLoaded handler to prevent conflicts
// This functionality is now handled in header.twig

// Add this in your JavaScript file or in a script tag
document.addEventListener("DOMContentLoaded", function () {
  // Get all tab buttons
  const tabButtons = document.querySelectorAll(".nav-tab-btn");

  // Add click event listeners to each button
  tabButtons.forEach((button) => {
    button.addEventListener("click", function () {
      // Remove active class from all buttons
      tabButtons.forEach((btn) => btn.classList.remove("active"));

      // Add active class to clicked button
      this.classList.add("active");

      // Get target tab content
      const target = this.getAttribute("data-target");

      // Hide all tab content
      document.querySelectorAll(".tab-pane").forEach((pane) => {
        pane.classList.remove("show", "active");
      });

      const targetPane = target ? document.querySelector(target) : null;
      if (targetPane) {
        targetPane.classList.add("show", "active");
      }
    });
  });
});

$(".orderToggle").click(function () {
  $(this).parents(".card-order").find(".co-hidden").slideToggle(200);
});

function homeMenuToggle() {
  $(".head-menu").slideToggle(200);
}

function mainDropdown() {
  $(".main-dd").toggleClass("hidden");
}

$(function () {
  // Only initialize tooltip if Bootstrap is loaded
  if (typeof $.fn.tooltip !== "undefined") {
    $('[data-toggle="tooltip"]').tooltip();
  } else {
    console.warn("Bootstrap tooltip not available yet");
  }
  if ($("#dc-body").length) {
    $("#dc2-body").height($("#dc-body").height());
  }
});

// Flag to track if we're in filtered mode
var isFilterActive = false;
var activeFilter = "";

// Helper function removed - no longer auto-detecting icons from category names

// Function to apply filter to categories - moved outside document.ready to be globally accessible
function applyFilter(selectedCategory) {
  // Clear the category dropdown menu before repopulating it
  $("#category-drop").empty();

  // If "All Categories" is clicked (empty data-category), repopulate with all options
  if (!selectedCategory) {
    isFilterActive = false;
    activeFilter = "";

    $("#neworder_category option").each(function () {
      var iconClass = $(this).data("icon") || "";
      var iconHtml = iconClass ? '<i class="' + iconClass + '"></i> ' : "";
      $("#category-drop").append(
        '<button class="dropdown-item" type="button" role="option" aria-selected="false" onclick="selectCategory(' +
          $(this).val() +
          ')">' +
          iconHtml +
          $(this).text() +
          "</button>",
      );
    });
    $("#neworder_category")
      .val($("#neworder_category option:first").val())
      .trigger("change");
    $("#category-drop .dropdown-item").removeClass("active");
    $("#category-drop .dropdown-item:first").addClass("active");
    return;
  }

  // Set filter as active
  isFilterActive = true;
  activeFilter = selectedCategory;

  // Filter for ONLY matching categories and add them to the dropdown
  var matchCount = 0;
  var firstMatchText = "";
  var firstMatchIconHtml = "";
  var firstMatchVal = "";

  $("#neworder_category option").each(function () {
    if (
      $(this).text().toLowerCase().indexOf(selectedCategory.toLowerCase()) > -1
    ) {
      var iconClass = $(this).data("icon") || "";
      var iconHtml = iconClass ? '<i class="' + iconClass + '"></i> ' : "";
      $("#category-drop").append(
        '<button class="dropdown-item" type="button" role="option" aria-selected="false" onclick="selectCategory(' +
          $(this).val() +
          ')">' +
          iconHtml +
          $(this).text() +
          "</button>",
      );

      // Save the first match for the dropdown title
      if (matchCount === 0) {
        firstMatchText = $(this).text();
        firstMatchIconHtml = iconHtml;
        firstMatchVal = $(this).val();
      }

      matchCount++;
    }
  });

  // If matches were found, update the dropdown title to show the first match
  if (matchCount > 0) {
    $("#categoryTitle").html(firstMatchIconHtml + firstMatchText);
    // Select the first matching category in the dropdown
    $("#neworder_category").val(firstMatchVal).trigger("change");
    $("#category-drop .dropdown-item").removeClass("active");
    $("#category-drop .dropdown-item:first").addClass("active");
  } else {
    // No matches found - show "Category unavailable" and clear services
    $("#categoryTitle").html(
      '<i class="fas fa-exclamation-circle"></i> Category unavailable',
    );
    $("#serviceTitle").html(
      '<i class="fas fa-exclamation-circle"></i> Service unavailable',
    );
    $("#orders-drop").empty();
  }
}

/// Initialize dropdown functionality
function initializeDropdowns() {
  if (window.__orderDropdownsInitialized) return;

  document.addEventListener("click", handleDropdownClick);
  document.addEventListener("click", handleOutsideClick);
  window.__orderDropdownsInitialized = true;
}

// Handle dropdown toggle clicks
function handleDropdownClick(e) {
  const toggle = e.target.closest("[data-order-dropdown-toggle]");
  if (!toggle) return;

  e.preventDefault();
  e.stopPropagation();

  const dropdown = toggle.closest(".dropdown");
  const menuId = toggle.getAttribute("aria-controls");
  const menu = menuId ? document.getElementById(menuId) : null;

  if (!dropdown || !menu) return;

  const isOpen = menu.classList.contains("show");

  document
    .querySelectorAll(".neworder .dropdown-menu.show")
    .forEach(function (openMenu) {
      if (openMenu === menu) return;

      openMenu.classList.remove("show");
      const openDropdown = openMenu.closest(".dropdown");
      if (openDropdown) {
        openDropdown.classList.remove("dropdown-open");
      }

      const openToggle = document.querySelector(
        '[data-order-dropdown-toggle][aria-controls="' + openMenu.id + '"]',
      );
      if (openToggle) {
        openToggle.setAttribute("aria-expanded", "false");
      }
    });

  if (isOpen) {
    menu.classList.remove("show");
    dropdown.classList.remove("dropdown-open");
    toggle.setAttribute("aria-expanded", "false");
    return;
  }

  menu.classList.add("show");
  dropdown.classList.add("dropdown-open");
  toggle.setAttribute("aria-expanded", "true");
  positionDropdown(dropdown, menu);
}

// Handle clicks outside dropdowns
function handleOutsideClick(e) {
  if (e.target.closest(".neworder .dropdown")) return;

  document
    .querySelectorAll(".neworder .dropdown-menu.show")
    .forEach(function (menu) {
      menu.classList.remove("show");

      const dropdown = menu.closest(".dropdown");
      if (dropdown) {
        dropdown.classList.remove("dropdown-open");
      }

      const toggle = document.querySelector(
        '[data-order-dropdown-toggle][aria-controls="' + menu.id + '"]',
      );
      if (toggle) {
        toggle.setAttribute("aria-expanded", "false");
      }
    });
}

// Position dropdown to prevent viewport overflow
function positionDropdown(dropdown, menu) {
  // CRITICAL: All dropdowns open downward ONLY — vertical direction is fixed by CSS
  // (neworder.css: .neworder .dropdown-menu { top: 100% !important; bottom: auto !important; })
  // This function ONLY handles horizontal overflow alignment.
  const rect = dropdown.getBoundingClientRect();
  const menuRect = menu.getBoundingClientRect();
  const viewportWidth = window.innerWidth;

  // Reset any inline positioning overrides (clears Bootstrap/Popper side effects)
  menu.style.left = "";
  menu.style.right = "";
  menu.style.top = "";
  menu.style.bottom = "";

  // If dropdown extends past the right edge of the viewport, align it to the right
  if (rect.left + menuRect.width > viewportWidth) {
    menu.classList.add("dropdown-menu-right");
  } else {
    menu.classList.remove("dropdown-menu-right");
  }
}

$(document).ready(function () {
  const hasLegacyOrderForm =
    document.getElementById("orderForm") &&
    document.getElementById("neworder_category") &&
    document.getElementById("neworder_services");

  if (
    (window.NewOrderPage && document.getElementById("neworder-page")) ||
    !hasLegacyOrderForm
  ) {
    return;
  }

  // Navigation arrows for category scrolling
  $(".nav-prev").click(function () {
    // Scroll left by 200px
    $("#categories-container").animate(
      {
        scrollLeft: $("#categories-container").scrollLeft() - 200,
      },
      300,
    );
  });

  $(".nav-next").click(function () {
    // Scroll right by 200px
    $("#categories-container").animate(
      {
        scrollLeft: $("#categories-container").scrollLeft() + 200,
      },
      300,
    );
  });

  // Initialize and bind the category filter buttons with proper event delegation
  $(document).on("click", ".services-list-filter", function () {
    var selectedCategory = $(this).data("category");

    // Highlight the selected filter button
    $(".services-list-filter").removeClass("active");
    $(this).addClass("active");

    // Apply the filter
    applyFilter(selectedCategory);
  });
});

$(".sss-tab").click(function () {
  if ($(this).hasClass("active")) {
    $(this).find(".sss-tcontent").slideToggle(200);
    $(this).toggleClass("active");
  } else {
    $(".sss-tab").removeClass("active");
    $(".sss-tab > .sss-tcontent").slideUp(200);
    $(this).find(".sss-tcontent").slideToggle(200);
    $(this).toggleClass("active");
  }
});

function copywalletid(element) {
  var $temp = $("<input>");
  $("body").append($temp);
  $temp.val($(element).text()).select();
  document.execCommand("copy");
  $temp.remove();
}

function change_mode() {
  var app = document.getElementsByTagName("BODY")[0];
  if (localStorage.lightMode === "dark") {
    localStorage.lightMode = "light";
    app.classList.remove("dark");
    app.classList.add("light");
  } else {
    localStorage.lightMode = "dark";
    app.classList.remove("light");
    app.classList.add("dark");
  }
}

$(".icon-details").click(function () {
  $("#detailsModalLabel").text(
    $(this).parent().parent().find("td:eq(0)").text(),
  );
  $("#detailsModal .modal-body").html($(this).data("details"));
  $("#detailsModal").modal("show");
});

$.expr[":"].icontains = function (a, i, m) {
  return $(a).text().toUpperCase().indexOf(m[3].toUpperCase()) >= 0;
};

$(document).ready(function () {
  // Only initialize tooltip if Bootstrap is loaded
  if (typeof $.fn.tooltip !== "undefined") {
    $('[data-toggle="tooltip"]').tooltip();
  } else {
    console.warn("Bootstrap tooltip not available in document ready");
  }
});

// Global initialization function for dropdowns and icons (can be called from any page)
function initializeOrderFormDropdowns() {
  if (window.NewOrderPage && document.getElementById("neworder-page")) {
    return;
  }

  if (
    !document.getElementById("neworder_category") &&
    !document.getElementById("neworder_services")
  ) {
    return;
  }

  // Initialize dropdowns
  if (typeof initializeDropdowns === "function") {
    initializeDropdowns();
  }

  // Rebuild category dropdown with icons if category select exists
  if (document.getElementById("neworder_category")) {
    setList(1); // rebuild category dropdown with icons
  }

  // Rebuild service dropdown if service select exists
  if (document.getElementById("neworder_services")) {
    console.log("Service select found, rebuilding dropdown...");
    setList(0); // rebuild service dropdown
    console.log(
      "[initOrderFormDropdowns] Service dropdown items after setList(0):",
      document.querySelectorAll("#orders-drop .dropdown-item").length,
    );
  } else {
    console.warn(
      "[initOrderFormDropdowns] #neworder_services NOT found in DOM",
    );
  }

  // Set up category and service change handlers if they don't exist
  // Skip when NewOrderPage is active on the neworder page
  if (window.NewOrderPage && document.getElementById("neworder-page")) {
    console.log(
      "[initOrderFormDropdowns] NewOrderPage active, skipping legacy handler setup",
    );
  } else if (
    typeof category_detail === "function" &&
    !window._categoryHandlerAdded
  ) {
    $("#neworder_category")
      .off("change.orderform")
      .on("change.orderform", function () {
        category_detail();
      });
    window._categoryHandlerAdded = true;
  }

  if (typeof service_detail === "function" && !window._serviceHandlerAdded) {
    $("#neworder_services")
      .off("change.orderform")
      .on("change.orderform", function () {
        service_detail();
        // Update active state in dropdown when service changes
        var selectedVal = $(this).val();
        $("#orders-drop .dropdown-item").removeClass("active");
        $(
          "#orders-drop .dropdown-item[data-service-id='" + selectedVal + "']",
        ).addClass("active");
      });
    window._serviceHandlerAdded = true;
  }

  console.log("Order form dropdowns initialized successfully");
}

// Make the function globally available
window.initializeOrderFormDropdowns = initializeOrderFormDropdowns;

// -------------------------
// Icon & Dropdown Helpers
// -------------------------

// function ikon(opt) {
//   var lowerOpt = opt.toLowerCase();
//   var ikon = "";

//   if (lowerOpt.indexOf("instagram") >= 0) {
//     ikon = '<span class="fs-ig"><i class="fab fa-instagram" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("youtube") >= 0) {
//     ikon = '<span class="fs-yt"><i class="fab fa-youtube" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("facebook") >= 0) {
//     ikon = '<span class="fs-fb"><i class="fab fa-facebook-square" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("twitter") >= 0) {
//     ikon = '<span class="fs-tw"><i class="fab fa-twitter" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("google") >= 0) {
//     ikon = '<span class="fs-gp"><i class="fab fa-google-plus" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("swarm") >= 0) {
//     ikon = '<span class="fs-fsq"><i class="fab fa-forumbee" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("dailymotion") >= 0) {
//     ikon = '<span class="fs-dm"><i class="fab fa-hospital-o" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("periscope") >= 0) {
//     ikon = '<span class="fs-pc"><i class="fab fa-map-marker" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("soundcloud") >= 0) {
//     ikon = '<span class="fs-sc"><i class="fab fa-soundcloud" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("vine") >= 0) {
//     ikon = '<span class="fs-vn"><i class="fab fa-vine" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("spotify") >= 0) {
//     ikon = '<span class="fs-sp"><i class="fab fa-spotify" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("snapchat") >= 0) {
//     ikon = '<span class="fs-snap"><i class="fab fa-snapchat-square" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("pinterest") >= 0) {
//     ikon = '<span class="fs-pt"><i class="fab fa-pinterest-p" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("itunes") >= 0) {
//     ikon = '<span class="fs-apple"><i class="fab fa-apple" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("müzik") >= 0) {
//     ikon = '<span class="fs-music"><i class="fab fa-music" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("vimeo") >= 0) {
//     ikon = '<span class="fs-videmo"><i class="fab fa-vimeo" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("ekşi") >= 0) {
//     ikon = '<span class="fs-eksi"><i class="fab fa-tint" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("telegram") >= 0) {
//     ikon = '<span class="fs-telegram"><i class="fab fa-telegram" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("twitch") >= 0) {
//     ikon = '<span class="fs-twc"><i class="fab fa-twitch" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("zomato") >= 0) {
//     ikon = '<span class="fs-zom"><i class="fab fa-cutlery" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("amazon") >= 0) {
//     ikon = '<span class="fs-amaz"><i class="fab fa-amazon" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("tumblr") >= 0) {
//     ikon = '<span class="fs-tumb"><i class="fab fa-tumblr-square" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("yandex") >= 0) {
//     ikon = '<span class="fs-yndx"><i class="fab fa-yoast" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("linkedin") >= 0) {
//     ikon = '<span class="fs-lnk"><i class="fab fa-linkedin" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("yahoo") >= 0) {
//     ikon = '<span class="fs-yahoo"><i class="fab fa-yahoo" aria-hidden="true"></i> </span>';
//   } else if (lowerOpt.indexOf("tiktok") >= 0) {
//     ikon = '<span class="fs-tiktok"><i class="fab fa-tiktok" aria-hidden="true"></i> </span>';
//   } else {
//     ikon = '<span class=""><i class="far fa-star" aria-hidden="true"></i> </span>';
//   }

//   return ikon;
// }

function setList(val) {
  if (val == 0) {
    $("#orders-drop").empty();
    $("#neworder_services option").each(function () {
      var text = $(this).text();
      var parts = text.split(" - ");
      var id = (parts[0] || "").trim();
      var name = (parts.slice(1, parts.length - 1).join(" - ") || "").trim();
      var price = (parts[parts.length - 1] || "").trim();
      var currencyPart = "";
      var amountPart = "";
      var m = price.match(/^([^\d\-+,.]+)\s*(.*)$/);
      if (m) {
        currencyPart = m[1].trim();
        amountPart = m[2].trim();
      } else {
        amountPart = price;
      }
      $("#orders-drop").append(
        '<button class="dropdown-item result-item" type="button" role="option" aria-selected="false" data-service-id="' +
          $(this).val() +
          '" onclick="selectOrder(' +
          $(this).val() +
          ')">' +
          '<span class="result-id">' +
          id +
          "</span>" +
          '<span class="result-sep"> - </span>' +
          '<span class="result-name">' +
          $("<div>").text(name).html() +
          "</span>" +
          (price
            ? '<span class="result-sep"> - </span><span class="result-price" aria-label="Price">' +
              (currencyPart
                ? '<span class="currency">' +
                  $("<div>").text(currencyPart).html() +
                  "</span>"
                : "") +
              '<span class="amount">' +
              $("<div>").text(amountPart).html() +
              "</span></span>"
            : "") +
          "</button>",
      );
    });
    var selected = $("#neworder_services option:selected").text();
    $("#serviceTitle").text(selected);
    // Sync active state in the service dropdown
    var selectedVal = $("#neworder_services").val();
    $("#orders-drop .dropdown-item").removeClass("active");
    $(
      "#orders-drop .dropdown-item[data-service-id='" + selectedVal + "']",
    ).addClass("active");
  } else if (val == 1) {
    // Only populate with all categories if filter is not active
    if (!isFilterActive) {
      $("#category-drop").empty();
      var catOptionCount = $("#neworder_category option").length;
      console.log(
        "[setList(1)] Populating categories, select option count:",
        catOptionCount,
      );
      $("#neworder_category option").each(function () {
        var iconClass = $(this).data("icon") || "";
        var iconHtml = iconClass ? '<i class="' + iconClass + '"></i> ' : "";

        $("#category-drop").append(
          '<button class="dropdown-item" type="button" role="option" aria-selected="false" onclick="selectCategory(' +
            $(this).val() +
            ')">' +
            iconHtml +
            $(this).text() +
            "</button>",
        );
      });
      var selected = $("#neworder_category option:selected").text();
      $("#categoryTitle").text(selected);
      // Mark the currently selected category as active in the dropdown
      $("#category-drop .dropdown-item").removeClass("active");
      var selectedIndex = $("#neworder_category option:selected").index();
      if (selectedIndex >= 0) {
        $("#category-drop .dropdown-item").eq(selectedIndex).addClass("active");
      }
      console.log(
        "[setList(1)] Category items in dropdown:",
        $("#category-drop .dropdown-item").length,
      );
    } else if (activeFilter) {
      // If filter is active, we want to reapply the filter
      applyFilter(activeFilter);
    }
  }
}

$(function () {
  if (window.NewOrderPage && document.getElementById("neworder-page")) {
    return;
  }
  $("#neworder_services").change(function () {
    setList(0);
  });
  $("#neworder_category").change(function () {
    if (!isFilterActive) {
      setList(1);
    }
  });
});

function selectOrder(val) {
  $("#neworder_services").val(val).trigger("change");
  $("#serviceTitle").text(
    $("#neworder_services option[value='" + val + "']").text(),
  );
  // The active class will be set by the change event handler
}

function selectCategory(val) {
  $("#neworder_category").val(val).trigger("change");
  var $opt = $("#neworder_category option[value='" + val + "']");
  $("#categoryTitle").text($opt.text());
}

function fAqactive() {
  $(".ms-steps .card").on("click", function () {
    $(".ms-steps .card").removeClass("active");
    $(this).addClass("active");
  });
}
fAqactive();

$(".pnd-notify").click(function () {
  console.log("toggling sidebar");
  $(".pnd-notify-box").toggleClass("active");
});

$(window).scroll(function () {
  $(".pnd-notify-box").removeClass("active");
});

// Global event delegation handler for star buttons
$(document).on('click', '.btn-toggle-favorite', function(e) {
    e.preventDefault();
    e.stopPropagation();
    var btn = $(this);
    var serviceId = btn.data('id');
    $.post('ajax_data', {
        action: 'toggle_favorite',
        service: serviceId,
        csrf_token: window.csrfTokenVal || ''
    }, function(res) {
        if(res.ok) {
            if(res.favorited) {
                btn.find('i').removeClass('far fa-star text-neon-cyan fa-star-o').addClass('fas fa-star text-neon-cyan');
                if (window.favoriteServices && !window.favoriteServices.includes(Number(serviceId))) {
                    window.favoriteServices.push(Number(serviceId));
                }
            } else {
                btn.find('i').removeClass('fas fa-star text-neon-cyan').addClass('far fa-star');
                if (window.favoriteServices) {
                    window.favoriteServices = window.favoriteServices.filter(function(id) {
                        return Number(id) !== Number(serviceId);
                    });
                }
            }
        }
    }, 'json');
});

// -------------------------
// Order Form Functions
// -------------------------

function category_detail() {
  // This script also runs on public pages without an order form.
  if (!document.getElementById("neworder_category") || !document.getElementById("neworder_services")) return;
  var catId = $("#neworder_category").val();
  $("#orders-drop, #category-drop").addClass("is-loading");
  $.post(
    "ajax_data",
    { action: "services_list", category: catId },
    function (data) {
      var html = "";
      if (data.services_html) {
        html = data.services_html;
      } else if (Array.isArray(data.services)) {
        $.each(data.services, function (index, s) {
          html += '<option value="' + s.id + '">' + s.id + ' - ' + s.name + ' - ' + s.price_formatted + '</option>';
        });
      } else {
        html = data.services;
      }
      $("#neworder_services").html(html);
      service_detail();
      $(
        "#neworder_services > option[value=" +
          $("#neworder_services").val() +
          "]",
      ).attr("selected", true);
      setList(0);
      // Only reset category dropdown if no filter is active
      if (!isFilterActive) {
        setList(1);
      }
      $("#orderform-service").html(
        $("#orderform-service").attr("data-label") +
          ": " +
          $("#neworder_services").val(),
      );
      $("#orders-drop, #category-drop").removeClass("is-loading");
    },
    "json",
  ).fail(function (xhr, status, error) {
    $("#orders-drop, #category-drop").removeClass("is-loading");
    $("#neworder_services").empty();
    $("#orders-drop").html(
      '<div class="dropdown-empty" role="status">Unable to load services. Reload the page and try again.</div>',
    );
    $("#serviceTitle").html(
      '<i class="fas fa-exclamation-circle icon"></i>Unable to load services',
    );
    console.error("services_list request failed", {
      status: xhr.status,
      statusText: status,
      error: error,
      responseText: xhr.responseText,
    });
  });
}

function service_detail() {
  var serviceId = $("#neworder_services").val();
  var $featuresBox = $("#service-features");
  if (window.allServicesInfo && window.allServicesInfo[serviceId]) {
    var info = window.allServicesInfo[serviceId];

    var dripfeed_enabled = !!info.dripfeed;
    var $dripfeed = $featuresBox.find("#feature-dripfeed");
    $dripfeed
      .find(".status")
      .html(
        dripfeed_enabled
          ? '<i class="fa-solid fa-square-check fa-xl" style="color: #1eff00;"></i>'
          : '<i class="fa-solid fa-square-xmark fa-xl" style="color: #ff0000;"></i>',
      )
      .removeClass("enabled disabled")
      .addClass(dripfeed_enabled ? "enabled" : "disabled");

    var refill_enabled = !!info.refill;
    var $refill = $featuresBox.find("#feature-refill");
    $refill
      .find(".status")
      .html(
        refill_enabled
          ? '<i class="fa-solid fa-square-check fa-xl" style="color: #1eff00;"></i>'
          : '<i class="fa-solid fa-square-xmark fa-xl" style="color: #ff0000;"></i>',
      )
      .removeClass("enabled disabled")
      .addClass(refill_enabled ? "enabled" : "disabled");

    var cancel_enabled = !!info.cancel;
    var $cancel = $featuresBox.find("#feature-cancel");
    $cancel
      .find(".status")
      .html(
        cancel_enabled
          ? '<i class="fa-solid fa-square-check fa-xl" style="color: #1eff00;"></i>'
          : '<i class="fa-solid fa-square-xmark fa-xl" style="color: #ff0000;"></i>',
      )
      .removeClass("enabled disabled")
      .addClass(cancel_enabled ? "enabled" : "disabled");

    $featuresBox.show();
  } else {
    $featuresBox.hide();
  }
  $.post(
    "ajax_data",
    { action: "service_detail", service: serviceId },
    function (data) {
      if (data.avarageTime) {
        $("#tamamlanmaSuresiDiv").show();
        $("#tamamlanmaSuresi").text(data.avarageTime);
      } else {
        $("#tamamlanmaSuresiDiv").hide();
      }
      if (data.empty == 1) {
        $("#charge_div").hide();
      } else {
        $("#charge_div").show();
        // Save current field values BEFORE replacing HTML
        var savedFieldValues = {};
        $(
          "#neworder_fields input, #neworder_fields textarea, #neworder_fields select",
        ).each(function () {
          var $el = $(this);
          var name = $el.attr("name") || $el.attr("id");
          if (name) {
            savedFieldValues[name] = $el.is(":checkbox")
              ? $el.prop("checked")
              : $el.val();
          }
        });

        $("#neworder_fields").html(data.details);

        // Restore saved values AFTER replacement
        $.each(savedFieldValues, function (name, val) {
          var $el = $(
            "#neworder_fields [name='" + name + "'], #neworder_fields #" + name,
          );
          if ($el.length) {
            if ($el.is(":checkbox")) {
              $el.prop("checked", !!val);
            } else {
              $el.val(val);
            }
          }
        });

        // Recalculate charge with restored quantity
        var quantity = $.trim($("#neworder_quantity").val());
        if (quantity === "" || isNaN(quantity)) {
          $("#chargeField")
            .val("")
            .attr("placeholder", "Enter quantity to calculate");
          $("#levelDiscountFeedback").hide();
        } else {
          updateChargeField(data);
        }
      }
      // Initialize datepicker with error handling
      try {
        if (typeof $.fn.datepicker !== "undefined") {
          $(".datetime")
            .datepicker({
              format: "dd/mm/yyyy",
              language: "tr",
              startDate: new Date(window.serverTime),
            })
            .on("change", function () {
              $(".datetime").datepicker("hide");
            });
        } else {
          console.warn(
            "DatePicker not available, will be loaded asynchronously",
          );
        }
      } catch (error) {
        console.error("Error initializing datepicker:", error);
      }
      $("#clearExpiry")
        .off("click.clearExpiry")
        .on("click.clearExpiry", function () {
          $("#expiryDate").val("");
        });
      // Persist dripfeed checkbox state via AJAX
      var dripChecked = $("#dripfeedcheckbox").prop("checked") ? "1" : "0";
      $.post("ajax_data", {
        action: "save_dripfeed_state",
        checked: dripChecked,
      });
      if ($("#dripfeedcheckbox").prop("checked")) {
        $("#dripfeed-options").removeClass();
      }
      comment_charge();
      if ($("#dripfeedcheckbox").prop("checked")) {
        dripfeed_charge();
      }
      data.sub ? $("#charge_div").hide() : $("#charge_div").show();
      $("#orderform-service").html(
        $("#orderform-service").attr("data-label") +
          ": " +
          $("#neworder_services").val(),
      );
      var favList =
        typeof favoriServiceList !== "undefined" ? favoriServiceList : [];
      if ($.inArray($("#neworder_services").val(), favList) >= 0) {
        $(".favoriAddBtn")
          .html('<span class="fa fa-star"></span> Favorilerden Çıkar')
          .attr("data-id", $("#neworder_services").val());
      } else {
        $(".favoriAddBtn")
          .html('<span class="fa fa-star"></span> Favorilere Ekle')
          .attr("data-id", $("#neworder_services").val());
      }
    },
    "json",
  );
}

function updateChargeField(data) {
  if (data && data.price !== undefined) {
    $("#chargeField").val(data.price);
    if (data.discountPercent && parseFloat(data.discountPercent) > 0) {
      $("#discountText").html(
        "<strong>" + data.levelName + " Tier (" + data.discountPercent + "% discount)</strong> applied! Saved <strong>" + data.discountAmount + "</strong>"
      );
      $("#levelDiscountFeedback").show();
    } else {
      $("#levelDiscountFeedback").hide();
    }
  } else {
    $("#chargeField").val("");
    $("#levelDiscountFeedback").hide();
  }
}

function comment_charge() {
  var serviceId = $("#neworder_services").val(),
    comments = $("#neworder_comment").val();
  if (comments) {
    $.post(
      "ajax_data",
      { action: "service_price", service: serviceId, comments: comments },
      function (data) {
        $("#neworder_quantity").val(data.commentsCount);
        updateChargeField(data);
      },
      "json",
    );
  }
}

function dripfeed_charge() {
  var serviceId = $("#neworder_services").val(),
    quantity = $("#neworder_quantity").val(),
    runs = $("#dripfeed-runs").val() || 1,
    dripfeedStatus = $("#dripfeedcheckbox").prop("checked") ? "var" : "bos";
  $.post(
    "ajax_data",
    {
      action: "service_price",
      service: serviceId,
      quantity: quantity,
      dripfeed: dripfeedStatus,
      runs: runs,
    },
    function (data) {
      updateChargeField(data);
      $("#dripfeed-totalquantity").val(data.totalQuantity);
    },
    "json",
  );
}

function updateServiceList() {
  var sessionService = window.sessionStorage.getItem("postservices"),
    catId = $("#neworder_category").val(),
    count = 0;
  $("#neworder_services").html("");
  $.each(serviceArray.services, function (index, service) {
    if (service.cid == catId) {
      count++;
      var option = $("<option></option>")
        .attr("value", service.id)
        .text(service.name + " - " + priceFormat(service.price))
        .attr("data-type", service.type)
        .attr("data-array", index);
      if (sessionService == service.id) {
        option.attr("selected", true);
      }
      $("#neworder_services").append(option);
    }
  });
  if (count === 0) {
    var opt = $("<option></option>")
      .attr("value", 0)
      .text(generalList.label_list.no_service);
    $("#neworder_services").append(opt);
  } else {
    updateDetail();
  }
}

function deleteSession() {
  Object.keys(window.sessionStorage).forEach(function (key) {
    if (key.indexOf("post") === 0 || key === "orderFormSubmitted") {
      window.sessionStorage.removeItem(key);
    }
  });
}

function getSession(key) {
  return window.sessionStorage.getItem("post" + key);
}

function clearFields() {
  $("#field-orderform-fields-link").val("");
  $("#order_username input[name='username']").val("");
  $("#neworder_quantity").val("");
  $("#neworder_comment").val("");
  $("#chargeField").val("");
  $("#username").val("");
  $("#field-orderform-fields-posts").val("");
  $('[name="min"]').val("");
  $('[name="max"]').val("");
  $("#field-orderform-fields-delay").val("0");
  $("#expiryDate").val("");
  $("#order_link").addClass("hidden");
  $("#order_quantity").addClass("hidden");
  $(".min-max").addClass("hidden");
  $("#order_comment").addClass("hidden");
  $("#order_username").addClass("hidden");
  $("#order_auto").addClass("hidden");
  $("#dripfeed").addClass("hidden");
}

function updateDetail() {
  var idx = $("#neworder_services").find(":selected").attr("data-array"),
    serviceType = serviceArray.services[idx].type,
    maxVal = serviceArray.services[idx].max,
    minVal = serviceArray.services[idx].min,
    linkType = serviceArray.services[idx].link_type,
    dripfeedEnabled = serviceArray.services[idx].dripfeed;
  linkType = linkType == 1 ? "link_url" : "link_username";
  updateDescription();
  if (serviceType == 1) {
    $("#order_link > label").text(generalList.label_list[linkType]);
    $("#order_link").removeClass("hidden");
    $("#order_quantity").removeClass("hidden");
    $(".min-max")
      .removeClass("hidden")
      .text("Min: " + minVal + " Max: " + maxVal);
    $("#neworder_quantity").attr("disabled", false);
  } else if (serviceType == 2) {
    $("#order_link > label").text(generalList.label_list[linkType]);
    $("#order_link").removeClass("hidden");
  } else if (serviceType == 3) {
    $("#order_link > label").text(generalList.label_list[linkType]);
    $("#order_link").removeClass("hidden");
    $("#order_quantity").removeClass("hidden");
    $("#order_comment").removeClass("hidden");
    $("#neworder_quantity").attr("disabled", true);
  } else if (serviceType == 4) {
    $("#order_link > label").text(generalList.label_list[linkType]);
    $("#order_link").removeClass("hidden");
    $("#order_comment").removeClass("hidden");
  } else if (serviceType == 5) {
    $("#order_link > label").text(generalList.label_list[linkType]);
    $("#order_link").removeClass("hidden");
    $("#order_username").removeClass("hidden");
    $("#order_quantity").removeClass("hidden");
    $("#neworder_quantity").attr("disabled", false);
  } else if (serviceType == 11 || serviceType == 12) {
    $("#order_username").removeClass("hidden");
    $("#order_auto").removeClass("hidden");
    $("#order_min > .min-max")
      .removeClass("hidden")
      .text("Min: " + minVal + " Max: " + maxVal);
  } else if (serviceType == 14 || serviceType == 15) {
    $("#order_username").removeClass("hidden");
  }
  if (dripfeedEnabled) {
    $("#dripfeed").removeClass("hidden");
  }
  // Initialize datepicker with error handling
  try {
    if (typeof $.fn.datepicker !== "undefined") {
      $(".datetime")
        .datepicker({
          format: "dd/mm/yyyy",
          language: "tr",
          startDate: new Date(window.serverTime),
        })
        .on("change", function () {
          $(".datetime").datepicker("hide");
        });
    } else {
      console.warn(
        "DatePicker not available in updateDetail, will be loaded asynchronously",
      );
    }
  } catch (error) {
    console.error("Error initializing datepicker in updateDetail:", error);
  }
  $("#clearExpiry").click(function () {
    $("#expiryDate").val("");
  });
  if (getSession("link")) {
    $("#field-orderform-fields-link").val(getSession("link"));
  }
  if (getSession("quantity")) {
    $("#neworder_quantity").val(getSession("quantity"));
  }
  if (getSession("username")) {
    $('[name="username"]').val(getSession("username"));
  }
  if (getSession("posts")) {
    $("#field-orderform-fields-posts").val(getSession("posts"));
  }
  if (getSession("expiry")) {
    $("#expiryDate").val(getSession("expiry"));
  }
  if (getSession("min")) {
    $('[name="min"]').val(getSession("min"));
  }
  if (getSession("max")) {
    $('[name="max"]').val(getSession("max"));
  }
  if (getSession("delay")) {
    $('[name="delay"]').val(getSession("delay"));
  }
  if (getSession("comments")) {
    $("#neworder_comment").val(
      getSession("comments").replace(new RegExp("<br>", "g"), "\r\n"),
    );
  }
  updateRate();
}

function updateDescription() {
  var idx = $("#neworder_services").find(":selected").attr("data-array"),
    desc = serviceArray.services[idx].description;
  if (desc.length > 0) {
    $("#neworder_fields").append(
      generalList.descriptionTemplate.replace("{{description}}", desc),
    );
    $("#description").css("display", "");
  } else {
    $("#description").css("display", "none");
  }
}

function updateRate() {
  var idx = $("#neworder_services").find(":selected").attr("data-array"),
    price = serviceArray.services[idx].price,
    quantity = $("#neworder_quantity").val(),
    comments = $("#neworder_comment").val(),
    dripfeedEnabled = $("#dripfeedcheckbox").prop("checked"),
    runs = $("#dripfeed-runs").val();
  if (!$.isNumeric(quantity)) {
    quantity = 0;
  }
  if (!dripfeedEnabled) {
    runs = 1;
  }
  runs = runs || 1;
  comments = comments || "";
  if (
    serviceArray.services[idx].type == 1 ||
    (serviceArray.services[idx].type == 5 && quantity)
  ) {
    price = (price * quantity * runs) / 1000;
  } else if (
    serviceArray.services[idx].type == 11 ||
    serviceArray.services[idx].type == 12
  ) {
    $("#charge_div").hide();
    return;
  } else if (serviceArray.services[idx].type == 3) {
    if (comments.length == 0) {
      quantity = 0;
      price = null;
      $("#neworder_quantity").val("");
    } else {
      var lineCount = comments.split("\n").length;
      price = (price * lineCount) / 1000;
      $("#neworder_quantity").val(lineCount);
    }
  }
  if (price != null && price != 0) {
    $("#charge_div").show();
    $("#chargeField").val(priceFormat(price));
  } else {
    $("#charge_div").show();
    $("#chargeField").val("");
  }
  if (dripfeedEnabled) {
    var totalQty = quantity * runs;
    if (totalQty == 0) {
      totalQty = "";
    }
    $("#dripfeed-totalquantity").val(totalQty);
  }
}

function priceFormat(val) {
  const num = Number(val);
  if (isNaN(num)) return "";
  const page = document.getElementById("neworder-page");
  const configured = page ? Number(page.dataset.ratePrecision) : 4;
  const precision = Number.isInteger(configured) && configured >= 0 && configured <= 4
    ? configured
    : 4;
  return num.toFixed(precision);
}

// -------------------------
// Event Bindings on Document Ready
// -------------------------

// Function to display error message above category select
function showErrorAboveCategory(errorHtml) {
  var $form = $("#orderForm");
  if ($form.length) {
    // Remove any existing error messages first
    $form.find(".alert.alert-danger").remove();

    // Find the category form group and insert error before it
    var $target = $form.find('[name="categories"]').closest(".form-group");
    if ($target.length) {
      $target.before(errorHtml);
    } else {
      $form.prepend(errorHtml);
    }

    // Initialize Bootstrap alert dismissal if available
    if (typeof $ !== "undefined" && $.fn.alert) {
      $form.find(".alert.alert-danger").alert();
    }

    // Custom close button handler as fallback
    $form.find(".alert.alert-danger .close").on("click", function () {
      $(this)
        .closest(".alert")
        .fadeOut("fast", function () {
          $(this).remove();
        });
    });

    // Add CSS for better close button styling if needed
    if (!$("#neworder-alert-styles").length) {
      $('<style id="neworder-alert-styles">')
        .html(
          `
          .alert.alert-danger .close {
            padding: 0;
            background: transparent;
            border: 0;
            font-size: 1.2em;
            line-height: 1;
            opacity: 0.8;
            transition: opacity 0.2s ease;
          }
          .alert.alert-danger .close:hover {
            opacity: 1;
          }
          .alert.alert-danger .close:focus {
            outline: 2px solid rgba(255, 255, 255, 0.5);
            opacity: 1;
          }
        `,
        )
        .appendTo("head");
    }
  }
}

$(document).ready(function () {
  if (window.NewOrderPage && document.getElementById("neworder-page")) {
    return;
  }

  // Check for and display any session errors on page load
  var $errContainer = $("#neworder_error_html");
  if ($errContainer.length) {
    var html = $errContainer.html();
    if (html && html.trim() !== "") {
      showErrorAboveCategory(html);
    }
    // If the container is still visible (no JS hiding), fade it out quickly
    // after repositioning since JS will show the error in the right place.
    $errContainer.remove();
  }

  // Check if form was submitted and trigger smooth scroll after page refresh
  if (sessionStorage.getItem("orderFormSubmitted") === "true") {
    // Clear the flag
    sessionStorage.removeItem("orderFormSubmitted");

    // Wait for page to fully load, then scroll to serviceSearchInput
    setTimeout(function () {
      const $searchInput = $("#serviceSearchInput");
      if ($searchInput.length) {
        $("html, body").animate(
          {
            scrollTop: $searchInput.offset().top - 100,
          },
          {
            duration: 800,
            easing: "swing",
            complete: function () {
              // Ensure the input is visible after scrolling
              $searchInput.focus().blur();
            },
          },
        );
      }
    }, 200); // Small delay to ensure everything is rendered
  }

  // Initialize order form dropdowns and icons
  initializeOrderFormDropdowns();

  // Initialize order form details if category_detail function exists
  // Skip when NewOrderPage is active on the neworder page
  if (window.NewOrderPage && document.getElementById("neworder-page")) {
    console.log(
      "[DOMContentLoaded] NewOrderPage active, skipping legacy category_detail()",
    );
  } else if (typeof category_detail === "function") {
    category_detail();
  }

  // ... existing code ...

  // Handle form submission with comprehensive client-side validation
  $("#orderForm").on("submit", function (e) {
    if (window.NewOrderPage && document.getElementById("neworder-page")) {
      return;
    }
    console.log("[orderForm] Submit handler fired!");
    const $form = $(this);
    const $submitBtn = $form.find('button[type="submit"]');
    const originalBtnText = $submitBtn.html();

    try {
      // ================================================================
      // PHASE 1: CLIENT-SIDE VALIDATION
      // ================================================================
      $form.find(".alert.alert-danger").remove();
      $form.find(".is-invalid").removeClass("is-invalid");
      $form.find(".invalid-feedback").remove();

      var validationErrors = [];

      // -- 1a. Check: Is a service selected? --
      var selectedServiceId = $("#neworder_services").val();
      var serviceIdx = $("#neworder_services")
        .find(":selected")
        .attr("data-array");
      var serviceType = null;
      var serviceMin = null;
      var serviceMax = null;
      var servicePackage = null;

      console.log("[orderForm] Validation check:", {
        selectedServiceId: selectedServiceId,
        serviceIdx: serviceIdx,
        serviceArrayDefined: typeof serviceArray !== "undefined",
        optionCount: $("#neworder_services option").length,
      });

      if (
        typeof serviceArray !== "undefined" &&
        serviceArray &&
        serviceArray.services &&
        serviceIdx !== undefined &&
        serviceArray.services[serviceIdx]
      ) {
        serviceType = parseInt(serviceArray.services[serviceIdx].type, 10);
        serviceMin = parseInt(serviceArray.services[serviceIdx].min, 10);
        serviceMax = parseInt(serviceArray.services[serviceIdx].max, 10);
        servicePackage = parseInt(
          serviceArray.services[serviceIdx].package,
          10,
        );
      }

      if (
        !selectedServiceId ||
        selectedServiceId === "0" ||
        selectedServiceId === ""
      ) {
        validationErrors.push({
          field: "#serviceSearchInput",
          message: "Please select a service before placing an order.",
        });
      }

      // -- 1b. Terms checkbox --
      var $termsCheck = $("#terms_check");
      if ($termsCheck.length && !$termsCheck.prop("checked")) {
        validationErrors.push({
          field: "#terms_check",
          message: "You must agree to the Terms of Service.",
        });
      }

      // -- 1c. Required fields by service type --
      if (serviceType !== null && !isNaN(serviceType)) {
        if (serviceType === 1) {
          var linkVal = ($("#field-orderform-fields-link").val() || "").trim();
          var qtyVal = ($("#neworder_quantity").val() || "").trim();
          if (!linkVal)
            validationErrors.push({
              field: "#field-orderform-fields-link",
              message: "Link is required.",
            });
          if (!qtyVal || isNaN(parseFloat(qtyVal)) || parseFloat(qtyVal) <= 0) {
            validationErrors.push({
              field: "#neworder_quantity",
              message: "Quantity must be a positive number.",
            });
          } else {
            var qtyNum = parseInt(qtyVal, 10);
            if (serviceMin && qtyNum < serviceMin)
              validationErrors.push({
                field: "#neworder_quantity",
                message: "Quantity less than minimum (" + serviceMin + ").",
              });
            if (serviceMax && qtyNum > serviceMax)
              validationErrors.push({
                field: "#neworder_quantity",
                message: "Quantity more than maximum (" + serviceMax + ").",
              });
          }
        } else if (serviceType === 2) {
          var linkVal2 = ($("#field-orderform-fields-link").val() || "").trim();
          if (!linkVal2)
            validationErrors.push({
              field: "#field-orderform-fields-link",
              message: "Link is required.",
            });
        } else if (serviceType === 3 || serviceType === 4) {
          var linkVal34 = (
            $("#field-orderform-fields-link").val() || ""
          ).trim();
          var cmtVal34 = ($("#neworder_comment").val() || "").trim();
          if (!linkVal34)
            validationErrors.push({
              field: "#field-orderform-fields-link",
              message: "Link is required.",
            });
          if (!cmtVal34)
            validationErrors.push({
              field: "#neworder_comment",
              message: "Comments are required.",
            });
        } else if (serviceType === 11 || serviceType === 12) {
          var userVal = ($("input[name='username']").val() || "").trim();
          var minVal = ($('[name="min"]').val() || "").trim();
          var maxVal = ($('[name="max"]').val() || "").trim();
          var oldPostsVal = ($('[name="old_posts"]').val() || "").trim();
          var newPostsVal = ($('[name="posts"]').val() || "").trim();
          if (!userVal)
            validationErrors.push({
              field: "input[name='username']",
              message: "Username is required.",
            });
          if (!minVal || isNaN(parseFloat(minVal)))
            validationErrors.push({
              field: '[name="min"]',
              message: "Minimum quantity is required.",
            });
          if (!maxVal || isNaN(parseFloat(maxVal)))
            validationErrors.push({
              field: '[name="max"]',
              message: "Maximum quantity is required.",
            });
          if (
            (!newPostsVal || newPostsVal === "") &&
            (!oldPostsVal || oldPostsVal === "")
          ) {
            validationErrors.push({
              field: '[name="posts"]',
              message:
                "New Posts and Old Posts cannot both be empty. Enter 0 if not needed.",
            });
          }
          if (minVal && maxVal && parseFloat(minVal) > parseFloat(maxVal)) {
            validationErrors.push({
              field: '[name="min"]',
              message: "Minimum cannot be greater than maximum.",
            });
          }
          if (minVal && serviceMin && parseFloat(minVal) < serviceMin) {
            validationErrors.push({
              field: '[name="min"]',
              message: "Min below service minimum (" + serviceMin + ").",
            });
          }
          if (maxVal && serviceMax && parseFloat(maxVal) > serviceMax) {
            validationErrors.push({
              field: '[name="max"]',
              message: "Max above service maximum (" + serviceMax + ").",
            });
          }
        } else if (serviceType >= 14 && serviceType <= 19) {
          var userValSub = ($("input[name='username']").val() || "").trim();
          if (!userValSub)
            validationErrors.push({
              field: "input[name='username']",
              message: "Username is required.",
            });
        }
      }

      // -- 1d. Dripfeed validation --
      if ($("#dripfeedcheckbox").prop("checked")) {
        var runsVal = ($("#dripfeed-runs").val() || "").trim();
        var intervalVal = ($("#dripfeed-interval").val() || "").trim();
        var pageMinimumInterval = parseInt(
          $("#neworder-page").attr("data-minimum-dripfeed-interval") || "1",
          10,
        );
        if (isNaN(pageMinimumInterval) || pageMinimumInterval < 1) {
          pageMinimumInterval = 1;
        }
        if (
          !runsVal ||
          isNaN(parseInt(runsVal, 10)) ||
          parseInt(runsVal, 10) < 1
        ) {
          validationErrors.push({
            field: "#dripfeed-runs",
            message: "Drip-feed runs must be at least 1.",
          });
        }
        if (
          !intervalVal ||
          isNaN(parseInt(intervalVal, 10)) ||
          parseInt(intervalVal, 10) < pageMinimumInterval
        ) {
          validationErrors.push({
            field: "#dripfeed-interval",
            message:
              "Drip-feed interval must be at least " +
              pageMinimumInterval +
              " minute(s).",
          });
        }
      }

      // --- IF VALIDATION ERRORS: show first error, prevent submission ---
      if (validationErrors.length > 0) {
        e.preventDefault();
        var firstErr = validationErrors[0];
        console.log(
          "[orderForm] Validation FAILED:",
          firstErr.message,
          "Field:",
          firstErr.field,
        );
        var errHtml =
          '<div class="alert alert-danger alert-dismissible fade show" role="alert">' +
          '<i class="fas fa-exclamation-circle alert-icon"></i> ' +
          "<strong>" +
          firstErr.message +
          "</strong>" +
          '<button type="button" class="close" data-dismiss="alert" aria-label="Close">' +
          '<span aria-hidden="true">&times;</span></button></div>';
        showErrorAboveCategory(errHtml);

        // ALSO show via SweetAlert2 for guaranteed visibility
        if (typeof Swal !== "undefined") {
          Swal.fire({
            icon: "error",
            title: "Validation Error",
            text: firstErr.message,
            toast: true,
            position: "top-end",
            showConfirmButton: false,
            timer: 5000,
            timerProgressBar: true,
          });
        }

        // Highlight + scroll to field (skip hidden selects)
        var $field = $(firstErr.field);
        if ($field.length && $field.is(":visible")) {
          $field.addClass("is-invalid");
          $("html, body").animate(
            { scrollTop: $field.offset().top - 120 },
            400,
          );
          setTimeout(function () {
            $field.focus();
          }, 450);
        } else {
          // For hidden fields (e.g., #neworder_services), scroll to the visible dropdown toggle
          var $visibleTarget = $("#serviceDropdown").length
            ? $("#serviceDropdown")
            : $field;
          if ($visibleTarget.length && $visibleTarget.is(":visible")) {
            $("html, body").animate(
              { scrollTop: $visibleTarget.offset().top - 120 },
              400,
            );
          }
        }

        // For subscription fields, scroll to the visible field wrapper
        if (firstErr.field.indexOf("username") > -1) {
          var $usernameWrapper = $("#order_username");
          if ($usernameWrapper.length && $usernameWrapper.is(":visible")) {
            $("html, body").animate(
              { scrollTop: $usernameWrapper.offset().top - 120 },
              400,
            );
          }
        }
        $submitBtn.prop("disabled", false).html(originalBtnText);
        try {
          sessionStorage.removeItem("orderFormSubmitted");
        } catch (_) {}
        return false;
      }

      // ================================================================
      // PHASE 2: INSTAGRAM USERNAME VALIDATION
      // ================================================================
      try {
        // Trim username and auto-detect YouTube handles (moved from twig for single source of truth)
        var $usernameInput = $form.find('input[name="username"]');
        if ($usernameInput.length) {
          var utVal = ($usernameInput.val() || "").trim();
          var ytMatch = utVal.match(/youtube\.com\/@([^\/?\s]+)/i);
          if (ytMatch) utVal = ytMatch[1];
          $usernameInput.val(utVal);
        }

        var $svcSel = $("#neworder_services");
        if (
          $svcSel.length &&
          typeof serviceArray !== "undefined" &&
          serviceArray &&
          serviceArray.services
        ) {
          var idxIg = $svcSel.find(":selected").attr("data-array");
          if (idxIg !== undefined && serviceArray.services[idxIg]) {
            var svcTypeIg = serviceArray.services[idxIg].type;
            if (svcTypeIg == 11 || svcTypeIg == 12) {
              var $userIg = $form.find('input[name="username"]');
              var igRaw = String($userIg.val() || "").trim();
              var igHandle = null;
              var reserved = [
                "p",
                "reel",
                "reels",
                "tv",
                "explore",
                "accounts",
                "tagged",
                "stories",
                "direct",
              ];
              if (igRaw) {
                if (/^https?:\/\//i.test(igRaw)) {
                  var mIg = igRaw.match(
                    /^https?:\/\/(?:[a-z0-9-]+\.)*instagram\.com\/+@?([A-Za-z0-9._]{1,30})(?:[\/?#]|$)/i,
                  );
                  if (mIg) igHandle = mIg[1];
                } else {
                  var s = igRaw.replace(/^[@\/]+/, "").split(/[\/?#]/)[0];
                  if (/^[A-Za-z0-9._]{1,30}$/.test(s)) igHandle = s;
                }
              }
              if (igHandle && reserved.indexOf(igHandle.toLowerCase()) !== -1)
                igHandle = null;
              if (!igHandle) {
                e.preventDefault();
                var igErrHtml =
                  '<div class="alert alert-danger alert-dismissible fade show" role="alert">' +
                  '<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>' +
                  "<strong>Incorrect username</strong></div>";
                showErrorAboveCategory(igErrHtml);
                $submitBtn.prop("disabled", false).html(originalBtnText);
                try {
                  sessionStorage.removeItem("orderFormSubmitted");
                } catch (_) {}
                return false;
              }
              $userIg.val(igHandle);
            }
          }
        }
      } catch (igErr) {
        if (window.console && console.warn)
          console.warn("IG username validation failed:", igErr);
      }

      // ================================================================
      // PHASE 3: ALL VALIDATIONS PASSED — proceed with submission
      // ================================================================
      console.log(
        "[orderForm] All validations PASSED. Submitting form to:",
        $form.attr("action"),
      );
      $submitBtn
        .prop("disabled", true)
        .html('<i class="fas fa-spinner fa-spin"></i> Processing...');
      sessionStorage.setItem("orderFormSubmitted", "true");
      sessionStorage.removeItem("formSubmitted");
      $form.data("submitted", true);
      sessionStorage.setItem("formSubmitted", "true");

      // Do NOT call e.preventDefault() here — allow native form POST to proceed.
      // Safety timeout: re-enable button if server doesn't respond within 12s
      setTimeout(function () {
        if (document.body.contains($form[0])) {
          $submitBtn.prop("disabled", false).html(originalBtnText);
        }
      }, 12000);
    } catch (submitHandlerError) {
      // CRITICAL SAFETY NET: If anything in this handler throws unexpectedly,
      // log the error and ALLOW the form to submit natively.
      // This prevents the "button does nothing" bug from silent JS failures.
      if (window.__logClientError) {
        window.__logClientError({
          type: "orderForm_submit_error",
          message: submitHandlerError.message || String(submitHandlerError),
          stack: submitHandlerError.stack || "",
          url: location.href,
        });
      }
      console.error(
        "[orderForm] Submit handler error — allowing native submit:",
        submitHandlerError,
      );

      // Re-enable button and let form submit naturally
      $submitBtn.prop("disabled", false).html(originalBtnText);
      // Do NOT call e.preventDefault() — form will POST normally
    }
  });

  // Update charge field when quantity input changes
  $(document).on("input", "#neworder_quantity", function () {
    var quantity = $.trim($("#neworder_quantity").val());
    if (quantity === "" || isNaN(quantity) || parseFloat(quantity) <= 0) {
      $("#chargeField").val("");
      $("#levelDiscountFeedback").hide();
      return;
    }

    var serviceId = $("#neworder_services").val(),
      runs = $("#dripfeed-runs").val() || 1,
      dripfeedStatus = $("#dripfeedcheckbox").prop("checked") ? "var" : "bos";
    $.post(
      "ajax_data",
      {
        action: "service_price",
        service: serviceId,
        quantity: quantity,
        dripfeed: dripfeedStatus,
        runs: runs,
      },
      function (data) {
        updateChargeField(data);
        $("#dripfeed-totalquantity").val(data.totalQuantity);
      },
      "json",
    );
  });

  // Update charge field when dripfeed runs input changes
  $(document).on("input", "#dripfeed-runs", function () {
    var quantity = $.trim($("#neworder_quantity").val());
    if (quantity === "" || isNaN(quantity) || parseFloat(quantity) <= 0) {
      $("#chargeField").val("");
      $("#levelDiscountFeedback").hide();
      return;
    }
    var serviceId = $("#neworder_services").val(),
      runs = $("#dripfeed-runs").val() || 1,
      dripfeedStatus = $("#dripfeedcheckbox").prop("checked") ? "var" : "bos";
    $.post(
      "ajax_data",
      {
        action: "service_price",
        service: serviceId,
        quantity: quantity,
        dripfeed: dripfeedStatus,
        runs: runs,
      },
      function (data) {
        updateChargeField(data);
        $("#dripfeed-totalquantity").val(data.totalQuantity);
      },
      "json",
    );
  });

  // Update charge field when comments change
  $(document).on("input", "#neworder_comment", function () {
    comment_charge();
  });

  // Update dripfeed options and charge when checkbox changes
  $(document).on("change", "#dripfeedcheckbox", function () {
    if ($(this).prop("checked")) {
      $("#dripfeed-options").removeClass();
    } else {
      $("#dripfeed-options").addClass("hidden");
    }
    dripfeed_charge();
  });

  if (typeof $.fn.tooltip === "function") {
    $('[data-toggle="tooltip"]').tooltip();
  } else {
    console.warn(
      "Bootstrap tooltip plugin is unavailable; tooltip setup skipped",
    );
  }

  // Additional initialization for dynamic form fields and payment (if defined)
  if (typeof paymentMethods !== "undefined") {
    var pm = $('[name="payment_type"]');
    if (paymentMethods[pm.val()]) {
      $.each(paymentMethods[pm.val()].fields, function (n, a) {
        if (n === "bank_template" && a == 1) {
          pm.parent().after(generalList.bank_list);
          $("form button").before(
            generalList.bank_template.replace(
              "{{sender}}",
              generalList.label_list.addfunds_sender,
            ),
          );
        }
        if (n === "coupon_code" && a == 1) {
          $("form button").before(generalList.coupon_template);
          $('[name="payment_amount"]').parent().addClass("hidden");
        }
      });
    }
    if (getSession("payment_gonderen")) {
      $('[name="payment_gonderen"]').val(getSession("payment_gonderen"));
    }
    pm.change(function () {
      $(".payment_field").remove();
      $(".coupon_field").remove();
      $('[name="payment_amount"]').parent().removeClass("hidden");
      if (paymentMethods[pm.val()]) {
        $.each(paymentMethods[pm.val()].fields, function (n, a) {
          if (n === "bank_template" && a == 1) {
            pm.parent().after(generalList.bank_list);
            $("form button").before(
              generalList.bank_template.replace(
                "{{sender}}",
                generalList.label_list.addfunds_sender,
              ),
            );
          }
          if (n === "coupon_code" && a == 1) {
            $("form button").before(generalList.coupon_template);
            $('[name="payment_amount"]').parent().addClass("hidden");
          }
        });
      }
    });
  }

  if (typeof serviceArray !== "undefined") {
    if (window.NewOrderPage && document.getElementById("neworder-page")) {
      return;
    }
    updateServiceList();
    $("#neworder_category").on("change", function () {
      clearFields();
      updateServiceList();
      $("#chargeField").val("");
    });
    $("#neworder_services").on("change", function () {
      clearFields();
      updateDetail();
      $("#chargeField").val("");
    });
    $("#neworder_quantity").on("input", function () {
      updateRate();
    });
    $("#dripfeed-runs").on("input", function () {
      updateRate();
    });
    $("#neworder_comment").on("input", function () {
      updateRate();
    });
    $("#dripfeedcheckbox").on("input", function () {
      if ($(this).prop("checked")) {
        $("#dripfeed-options").removeClass();
      } else {
        $("#dripfeed-options").addClass("hidden");
      }
      updateRate();
    });
  }

  // Global AJAX handler to catch neworder errors
  $(document).ajaxComplete(function (event, xhr, settings) {
    // Check if this is a neworder request that returned an error
    if (
      settings.url &&
      (settings.url.indexOf("neworder") !== -1 ||
        settings.url.indexOf("new-order") !== -1)
    ) {
      try {
        var response = xhr.responseText;
        if (response) {
          // Try to parse as JSON
          var jsonResponse = JSON.parse(response);
          if (
            jsonResponse &&
            jsonResponse.success === 0 &&
            jsonResponse.message_html
          ) {
            // This is an error response with HTML - display it
            showErrorAboveCategory(jsonResponse.message_html);
            return;
          }
        }
      } catch (e) {
        // Not JSON, check if it contains error indicators
        if (
          response &&
          (response.indexOf("neworder_error") !== -1 ||
            response.indexOf("error") !== -1)
        ) {
          // The response might be HTML with session error - reload the page to show it
          setTimeout(function () {
            window.location.reload();
          }, 100);
        }
      }
    }
  });

  // --- Clear field-level validation styling on user correction ---
  $(document).on("focus input change", "#orderForm .is-invalid", function () {
    $(this).removeClass("is-invalid");
    // Also remove the adjacent error alert if the user starts typing
    var $alert = $("#orderForm").find(".alert.alert-danger");
    if ($alert.length && $(this).val() && $(this).val().trim() !== "") {
      $alert.fadeOut("fast", function () {
        $(this).remove();
      });
    }
  });

  deleteSession();
});

// -------------------------
// Service Search (AJAX + Debounce)
// -------------------------

let serviceSearchTimer = null;
const SERVICE_SEARCH_DEBOUNCE_MS = 220;

function renderServiceSearchResults(items) {
  const $list = $("#serviceSearchResults");
  $list.empty();
  if (!items || items.length === 0) {
    $list.hide();
    return;
  }
  items.forEach(function (item) {
    const btn = $('<button class="result-item" type="button" role="option" />');
    btn.attr("data-service-id", item.service_id);
    btn.attr("data-category-id", item.category_id);
    const safeName = $("<div>").text(item.name).html();
    const priceRaw = item.price || "";
    let currencyPart = "";
    let amountPart = "";
    const priceMatch = String(priceRaw).match(/^([^\d\-+,.]+)\s*(.*)$/);
    if (priceMatch) {
      currencyPart = priceMatch[1].trim();
      amountPart = priceMatch[2].trim();
    } else if (priceRaw) {
      amountPart = String(priceRaw);
    }

    btn.append(
      '<span class="result-id">' +
        item.service_id +
        "</span>" +
        '<span class="result-sep"> - </span>' +
        '<span class="result-name">' +
        safeName +
        "</span>" +
        (priceRaw
          ? '<span class="result-sep"> - </span>' +
            '<span class="result-price" aria-label="Price">' +
            (currencyPart
              ? '<span class="currency">' +
                $("<div>").text(currencyPart).html() +
                "</span>"
              : "") +
            '<span class="amount">' +
            $("<div>").text(amountPart).html() +
            "</span>" +
            "</span>"
          : ""),
    );
    $list.append(btn);
  });
  $list.show();
}

$(document).on("input", "#serviceSearchInput", function () {
  if (window.NewOrderPage && document.getElementById("neworder-page")) return; // handled by neworder-page.js
  const q = $.trim($(this).val());
  clearTimeout(serviceSearchTimer);
  if (q.length === 0) {
    renderServiceSearchResults([]);
    return;
  }
  $("#serviceSearchResults").addClass("is-loading").show();
  serviceSearchTimer = setTimeout(function () {
    $.post(
      "ajax_data",
      { action: "service_search", query: q },
      function (resp) {
        $("#serviceSearchResults").removeClass("is-loading");
        if (!resp || !Array.isArray(resp.results)) {
          renderServiceSearchResults([]);
          return;
        }
        renderServiceSearchResults(resp.results);
      },
      "json",
    ).fail(function () {
      $("#serviceSearchResults").removeClass("is-loading");
      renderServiceSearchResults([]);
    });
  }, SERVICE_SEARCH_DEBOUNCE_MS);
});

// Select result → auto-select category and service, update UI
$(document).on("click", "#serviceSearchResults .result-item", function () {
  if (window.NewOrderPage && document.getElementById("neworder-page")) return; // handled by neworder-page.js
  const serviceId = $(this).data("service-id");
  const categoryId = $(this).data("category-id");

  if (categoryId) {
    // Set category, then load services and select
    $("#neworder_category").val(String(categoryId)).trigger("change");
    // Wait a bit for category_detail AJAX to populate services
    setTimeout(function () {
      if ($('#neworder_services option[value="' + serviceId + '"]').length) {
        selectOrder(serviceId);
        service_detail();
      } else {
        // Fallback: ensure list is fetched, then try again shortly
        setTimeout(function () {
          if (
            $('#neworder_services option[value="' + serviceId + '"]').length
          ) {
            selectOrder(serviceId);
            service_detail();
          }
        }, 200);
      }
    }, 200);
  } else {
    // If category missing, just try selecting service
    if ($('#neworder_services option[value="' + serviceId + '"]').length) {
      selectOrder(serviceId);
      service_detail();
    }
  }

  // Close results and clear input
  $("#serviceSearchResults").hide();
  $("#serviceSearchInput").val("");
});

// Hide results when clicking outside
$(document).on("click", function (e) {
  if (window.NewOrderPage && document.getElementById("neworder-page")) return; // handled by neworder-page.js
  if (!$(e.target).closest(".service-search-group").length) {
    $("#serviceSearchResults").hide();
  }
});

// Global variables with clear naming
const DEVICE = {
  mobile: window.innerWidth < 992,
  touchEnabled: "ontouchstart" in window,
};

const SIDEBAR = {
  isAnimating: false,
  lastToggleTime: 0,
  animationDuration: 300, // ms
};

// Define the toggle handler function globally so it can be properly removed
function toggleHomeMenuHandler(event) {
  if (event) {
    event.stopPropagation();
  }
  toggleHomeMenu();
}

document.addEventListener("DOMContentLoaded", function () {
  setupAccessibility();
  setupEventDelegation();
  setupNonAuthMenu();

  // Set up home menu toggle for non-authenticated users
  const homeMenuBtn = document.getElementById("homeMenuBtn");
  if (homeMenuBtn) {
    // Use the named handler function
    homeMenuBtn.addEventListener("click", toggleHomeMenuHandler);
  }

  loadExternalScripts();

  // Make sure header menu is visible on desktop
  const headerMenu = document.querySelector(".header-menu");
  if (headerMenu && window.innerWidth >= 992) {
    headerMenu.style.display = "block";
  }

  // Add a bit of CSS to make transitions smoother
  const style = document.createElement("style");
  style.textContent = `
    @media (max-width: 991px) {
      .header .header-menu {
        transition: opacity 0.3s ease, transform 0.3s ease;
      }
    }
  `;
  document.head.appendChild(style);
});

function loadExternalScripts() {
  if (typeof jQuery === "undefined") {
    const jqueryScript = document.createElement("script");
    jqueryScript.src = "https://code.jquery.com/jquery-3.6.0.min.js";
    jqueryScript.onload = function () {
      loadSecondaryScripts();
    };
    jqueryScript.onerror = function () {
      console.error(
        "Failed to load jQuery. Some functionality may be limited.",
      );
    };
    document.body.appendChild(jqueryScript);
  } else {
    loadSecondaryScripts();
  }
}

function loadSecondaryScripts() {
  if (typeof $.fn.popover === "undefined") {
    loadScript(
      "https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.16.0/umd/popper.min.js",
    )
      .then(() =>
        loadScript(
          "https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.min.js",
        ),
      )
      .then(() => {
        // Wait a bit for Bootstrap to initialize
        setTimeout(() => {
          if (
            typeof $.fn.tooltip !== "undefined" &&
            $('[data-toggle="tooltip"]').length
          ) {
            $('[data-toggle="tooltip"]').tooltip();
          }
          if (
            typeof $.fn.popover !== "undefined" &&
            $('[data-toggle="popover"]').length
          ) {
            $('[data-toggle="popover"]').popover();
          }

          // Initialize the dropdowns after Bootstrap is loaded
          initializeDropdowns();
        }, 100);
      })
      .catch((error) => {
        console.error("Error loading Bootstrap scripts:", error);
        // Fallback - still initialize dropdowns even if Bootstrap fails
        initializeDropdowns();
      });
  } else {
    // Bootstrap already loaded
    if (
      typeof $.fn.tooltip !== "undefined" &&
      $('[data-toggle="tooltip"]').length
    ) {
      $('[data-toggle="tooltip"]').tooltip();
    }
    if (
      typeof $.fn.popover !== "undefined" &&
      $('[data-toggle="popover"]').length
    ) {
      $('[data-toggle="popover"]').popover();
    }
    initializeDropdowns();
  }

  if (document.getElementById("waveform")) {
    loadScript("https://unpkg.com/wavesurfer.js")
      .then(() => {
        initializeAudioPlayer();
      })
      .catch((error) => {
        console.error("Error loading WaveSurfer:", error);
      });
  }

  if (document.querySelector(".swiper-container")) {
    loadScript("https://unpkg.com/swiper@8/swiper-bundle.min.js")
      .then(() => {
        if (
          typeof Swiper !== "undefined" &&
          document.querySelector(".swiper-container")
        ) {
          new Swiper(".swiper-container", {
            loop: true,
            pagination: {
              el: ".swiper-pagination",
              clickable: true,
            },
            navigation: {
              nextEl: ".swiper-button-next",
              prevEl: ".swiper-button-prev",
            },
          });
        }
      })
      .catch((error) => {
        console.error("Error loading Swiper:", error);
      });
  }

  // Load Bootstrap DatePicker if needed
  if (
    document.querySelector(".datetime") ||
    document.querySelector('[data-provide="datepicker"]')
  ) {
    loadScript("js/datepicker/js/bootstrap-datepicker.min.js")
      .then(() => {
        console.log("DatePicker loaded successfully");
        // Initialize datepickers after script loads
        if (typeof $.fn.datepicker !== "undefined") {
          $(".datetime")
            .datepicker({
              format: "dd/mm/yyyy",
              language: "en",
              startDate: new Date(window.serverTime),
            })
            .on("change", function () {
              $(".datetime").datepicker("hide");
            });
        }
      })
      .catch((error) => {
        console.error("Error loading DatePicker:", error);
      });
  }
}

function loadScript(src) {
  return new Promise((resolve, reject) => {
    if (document.querySelector(`script[src="${src}"]`)) {
      resolve();
      return;
    }

    const script = document.createElement("script");
    script.src = src;
    script.async = true;
    script.onload = resolve;
    script.onerror = reject;
    document.body.appendChild(script);
  });
}

function setupAccessibility() {
  // Handle keyboard shortcuts and focus management
  document.addEventListener("keydown", function (e) {
    // Close sidebar and dropdowns when ESC is pressed
    if (e.key === "Escape") {
      const appContainer = document.getElementById("appContainer");
      if (appContainer && appContainer.classList.contains("sidebar-open")) {
        // toggleSidebar(); // This function is removed, so this line is removed.
      }

      // Close home menu if it's open
      const headerMenu = document.querySelector(".header-menu.show-menu");
      if (headerMenu) {
        toggleHomeMenu();
      }

      // Close any open dropdowns
      const openDropdowns = document.querySelectorAll(".dropdown-menu.show");
      if (openDropdowns.length > 0 && typeof $ !== "undefined") {
        $(openDropdowns).removeClass("show");
      }
    }

    // Alt+S to toggle sidebar
    if (e.key === "s" && e.altKey) {
      if (!DEVICE.mobile) {
        // collapseSidebar(); // This function is removed, so this line is removed.
      } else {
        // toggleSidebar(); // This function is removed, so this line is removed.
      }
      e.preventDefault();
    }
  });

  // Keyboard trap for sidebar
  const focusableElements =
    'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
  const sidebarFocusableElements = document.querySelectorAll(
    ".app-sidebar " + focusableElements,
  );

  if (DEVICE.mobile && sidebarFocusableElements.length > 0) {
    const firstFocusableElement = sidebarFocusableElements[0];
    const lastFocusableElement =
      sidebarFocusableElements[sidebarFocusableElements.length - 1];

    if (firstFocusableElement && lastFocusableElement) {
      lastFocusableElement.addEventListener("keydown", function (e) {
        if (e.key === "Tab" && !e.shiftKey) {
          e.preventDefault();
          firstFocusableElement.focus();
        }
      });

      firstFocusableElement.addEventListener("keydown", function (e) {
        if (e.key === "Tab" && e.shiftKey) {
          e.preventDefault();
          lastFocusableElement.focus();
        }
      });
    }
  }

  // Add keyboard shortcut info to UI
  document
    .querySelectorAll(".dash-menu-btn, .sidebar-toggle-btn")
    .forEach((btn) => {
      btn.setAttribute("aria-keyshortcuts", "Alt+S");
    });
}

function setupEventDelegation() {
  // Handle clicks outside of sidebar to close it on mobile
  document.addEventListener("click", function (e) {
    if (e.target.closest("form") || e.target.closest(".dropdown-menu")) {
      return;
    }

    const appContainer = document.getElementById("appContainer");
    const appSidebar = document.querySelector(".app-sidebar");
    const sidebarToggleBtn = document.getElementById("sidebarToggle");

    if (
      DEVICE.mobile &&
      appContainer &&
      appContainer.classList.contains("sidebar-open") &&
      appSidebar &&
      !appSidebar.contains(e.target) &&
      sidebarToggleBtn &&
      e.target !== sidebarToggleBtn &&
      !sidebarToggleBtn.contains(e.target)
    ) {
      // toggleSidebar(); // This function is removed, so this line is removed.
    }

    // Close header menu if clicking outside
    const headerMenu = document.querySelector(".header-menu.show-menu");
    const homeMenuBtn = document.getElementById("homeMenuBtn");

    if (
      headerMenu &&
      !headerMenu.contains(e.target) &&
      homeMenuBtn &&
      e.target !== homeMenuBtn &&
      !homeMenuBtn.contains(e.target)
    ) {
      toggleHomeMenu();
    }
  });

  // Handle sidebar menu item clicks
  const sidebarContent = document.querySelector(".sidebar-content");
  if (sidebarContent) {
    sidebarContent.addEventListener("click", function (e) {
      const link = e.target.closest("a");
      if (link && !link.closest(".dropdown")) {
        handleMenuItemClick(e, link);
      }
    });
  }
}

function handleMenuItemClick(e, link) {
  // Skip for special links
  if (
    link.getAttribute("href") === "#" ||
    link.hasAttribute("data-toggle") ||
    link.getAttribute("href").startsWith("javascript:")
  ) {
    return;
  }

  if (DEVICE.mobile) {
    const now = Date.now();
    if (SIDEBAR.isAnimating || now - SIDEBAR.lastToggleTime < 300) {
      e.preventDefault();
      return;
    }

    SIDEBAR.lastToggleTime = now;

    const appContainer = document.getElementById("appContainer");
    if (appContainer && appContainer.classList.contains("sidebar-open")) {
      e.preventDefault();
      SIDEBAR.isAnimating = true;

      const url = link.getAttribute("href");

      appContainer.classList.remove("sidebar-open");
      document.documentElement.classList.add("mobile-sidebar-hidden");

      document.body.classList.add("navigation-in-progress");

      setTimeout(() => {
        window.location.href = url;
      }, SIDEBAR.animationDuration);
    }
  }
}

// Improved toggle function for home menu
function toggleHomeMenu() {
  const headerMenu = document.querySelector(".header-menu");
  const homeMenuBtn = document.getElementById("homeMenuBtn");

  if (!headerMenu || !homeMenuBtn) return;

  // Log the current state for debugging
  console.log(
    "Menu toggle - Current state:",
    headerMenu.classList.contains("show-menu") ? "open" : "closed",
  );

  // Clear any existing timeouts
  if (window.homeMenuToggleTimeout) {
    clearTimeout(window.homeMenuToggleTimeout);
  }

  if (!headerMenu.classList.contains("show-menu")) {
    // OPENING MENU
    // Add class to track animation state
    headerMenu.classList.add("animating-in");

    // First, make sure the menu is in the DOM
    headerMenu.style.display = "block";
    headerMenu.style.opacity = "0";
    headerMenu.style.transform = "translateY(-20px)";

    // Add close button if needed
    if (!headerMenu.querySelector(".mobile-menu-close")) {
      const closeBtn = document.createElement("button");
      closeBtn.className = "mobile-menu-close";
      closeBtn.innerHTML = '<i class="fas fa-times" aria-hidden="true"></i>';
      closeBtn.setAttribute("aria-label", "Close menu");
      closeBtn.onclick = function (e) {
        e.stopPropagation();
        toggleHomeMenu();
      };
      headerMenu.prepend(closeBtn);
    }

    // Add menu-open class to body for styling
    document.body.classList.add("menu-open");

    // Use requestAnimationFrame to ensure DOM updates before animation
    requestAnimationFrame(() => {
      // Small delay to ensure the transition works
      setTimeout(() => {
        headerMenu.style.opacity = "1";
        headerMenu.style.transform = "translateY(0)";

        // Add show-menu class after transition starts
        headerMenu.classList.add("show-menu");
        headerMenu.classList.remove("animating-in");

        // Focus the first menu item for accessibility
        window.homeMenuToggleTimeout = setTimeout(() => {
          const firstItem = headerMenu.querySelector("a");
          if (firstItem) {
            firstItem.focus();
          }
        }, 300);
      }, 10);
    });

    // Update ARIA attributes
    homeMenuBtn.setAttribute("aria-expanded", "true");
    homeMenuBtn.classList.add("active");
    console.log("Menu opened");
  } else {
    // CLOSING MENU
    console.log("Closing menu...");
    headerMenu.classList.remove("show-menu");
    headerMenu.classList.add("animating-out");
    document.body.classList.remove("menu-open");

    // Animate out
    headerMenu.style.opacity = "0";
    headerMenu.style.transform = "translateY(-20px)";

    // Return focus to the menu button
    homeMenuBtn.setAttribute("aria-expanded", "false");
    homeMenuBtn.classList.remove("active");
    homeMenuBtn.focus();

    window.homeMenuToggleTimeout = setTimeout(() => {
      if (window.innerWidth < 992) {
        headerMenu.style.display = "none";
      }

      // Remove animation class
      headerMenu.classList.remove("animating-out");

      // Remove the close button
      const closeBtn = headerMenu.querySelector(".mobile-menu-close");
      if (closeBtn) {
        closeBtn.remove();
      }
      console.log("Menu closed completely");
    }, 300);
  }
}

function setupNonAuthMenu() {
  const headerMenu = document.querySelector(".header-menu");
  const forMobile = document.querySelector(".for-mobile");
  const menuList = headerMenu
    ? headerMenu.querySelector(".main-menu-list")
    : null;
  const homeMenuBtn = document.getElementById("homeMenuBtn");

  if (!headerMenu || !forMobile || !homeMenuBtn) return;

  const isMobile = window.innerWidth < 992;

  // Important: Remove old event listener before adding a new one
  // to prevent duplicate handlers - we use a named function now
  homeMenuBtn.removeEventListener("click", toggleHomeMenuHandler);
  homeMenuBtn.addEventListener("click", toggleHomeMenuHandler);

  if (isMobile) {
    // Mobile setup
    forMobile.style.display = "flex";

    // Only hide if not showing and not actively transitioning
    if (
      !headerMenu.classList.contains("show-menu") &&
      !headerMenu.classList.contains("animating-in")
    ) {
      headerMenu.style.display = "none";
    }

    // Set ARIA attributes
    homeMenuBtn.setAttribute("aria-controls", "header-menu");
    homeMenuBtn.setAttribute(
      "aria-expanded",
      headerMenu.classList.contains("show-menu") ? "true" : "false",
    );
    homeMenuBtn.setAttribute("aria-label", "Toggle navigation menu");
  } else {
    // Desktop setup
    headerMenu.style.display = "block";
    headerMenu.classList.remove("show-menu");
    headerMenu.classList.remove("animating-in");
    headerMenu.style.opacity = "";
    headerMenu.style.transform = "";
    forMobile.style.display = "none";

    // Remove mobile-specific elements
    const closeBtn = headerMenu.querySelector(".mobile-menu-close");
    if (closeBtn) {
      closeBtn.remove();
    }
  }

  if (menuList) {
    menuList.style.display = "";
  }
}

function changeLang(newLang) {
  try {
    if (typeof $ === "undefined") {
      console.error("jQuery is not loaded. Cannot change language.");
      return;
    }

    const body = document.body;
    body.classList.add("language-changing");

    $.ajax({
      url: "/account/change_lang",
      data: { lang: newLang },
      type: "post",
      timeout: 10000,
      success: function (result) {
        location.href = "";
      },
      error: function (xhr, status, error) {
        console.error("Error changing language:", error);
        body.classList.remove("language-changing");

        const errorMsg = document.createElement("div");
        errorMsg.className = "alert alert-danger language-error";
        errorMsg.textContent = "Could not change language. Please try again.";
        errorMsg.style.position = "fixed";
        errorMsg.style.top = "20px";
        errorMsg.style.right = "20px";
        errorMsg.style.zIndex = "9999";

        document.body.appendChild(errorMsg);

        setTimeout(() => {
          errorMsg.style.opacity = "0";
          setTimeout(() => errorMsg.remove(), 500);
        }, 5000);
      },
    });
  } catch (err) {
    console.error("Error in changeLang function:", err);
  }
}

function initializeAudioPlayer() {
  const waveformContainer = document.getElementById("waveform");
  if (!waveformContainer) return;

  try {
    if (typeof WaveSurfer === "undefined") {
      console.error("WaveSurfer not loaded");
      return;
    }

    const wavesurfer = WaveSurfer.create({
      container: "#waveform",
      waveColor: getComputedStyle(document.documentElement)
        .getPropertyValue("--highlight")
        .trim(),
      progressColor: getComputedStyle(document.documentElement)
        .getPropertyValue("--highlight-hover")
        .trim(),
      mediaControls: true,
      responsive: true,
      height: 80,
    });

    const audioUrl =
      window.musicUrl || waveformContainer.getAttribute("data-audio-url");
    if (audioUrl) {
      const loadingIndicator = document.createElement("div");
      loadingIndicator.className = "audio-loading";
      loadingIndicator.innerHTML = "<span>Loading audio...</span>";
      waveformContainer.appendChild(loadingIndicator);

      wavesurfer.load(audioUrl);

      wavesurfer.on("ready", function () {
        const loading = waveformContainer.querySelector(".audio-loading");
        if (loading) loading.remove();

        if (waveformContainer.getAttribute("data-autoplay") === "true") {
          wavesurfer.play();
        }
      });

      wavesurfer.on("error", function (err) {
        console.error("WaveSurfer error:", err);

        const errorMsg = document.createElement("div");
        errorMsg.className = "alert alert-danger";
        errorMsg.textContent = "Could not load audio. Please try again later.";
        waveformContainer.innerHTML = "";
        waveformContainer.appendChild(errorMsg);
      });
    }
  } catch (error) {
    console.error("Audio player initialization failed:", error);
    waveformContainer.innerHTML =
      '<div class="alert alert-warning">Audio player failed to initialize. Please ensure JavaScript is enabled.</div>';
  }
}

// Improved resize handler with debounce
let resizeTimeout;
window.addEventListener("resize", function () {
  clearTimeout(resizeTimeout);

  // Use a longer timeout for zoom actions
  resizeTimeout = setTimeout(function () {
    const wasMobile = DEVICE.mobile;
    DEVICE.mobile = window.innerWidth < 992;

    // If transitioning between mobile and desktop
    if (wasMobile !== DEVICE.mobile) {
      // Clean up any transitional states
      const headerMenu = document.querySelector(".header-menu");
      if (headerMenu) {
        headerMenu.classList.remove("animating-in");
        headerMenu.classList.remove("animating-out");

        if (!DEVICE.mobile) {
          // Going to desktop
          headerMenu.style.opacity = "";
          headerMenu.style.transform = "";
        }
      }
    }

    const appContainer = document.getElementById("appContainer");
    if (appContainer) {
      if (DEVICE.mobile) {
        appContainer.classList.remove("sidebar-collapsed");
        if (!appContainer.classList.contains("sidebar-open")) {
          document.documentElement.classList.add("mobile-sidebar-hidden");
        }
      } else {
        appContainer.classList.remove("sidebar-open");
        document.documentElement.classList.remove("mobile-sidebar-hidden");

        const savedState = localStorage.getItem("sidebarState");
        if (savedState === "collapsed") {
          appContainer.classList.add("sidebar-collapsed");
        } else {
          appContainer.classList.remove("sidebar-collapsed");
        }
      }
    }

    // Always reinitialize the menu
    setupNonAuthMenu();

    // Ensure header menu is visible on desktop
    const headerMenu = document.querySelector(".header-menu");
    if (headerMenu && window.innerWidth >= 992) {
      headerMenu.style.display = "block";
      headerMenu.style.opacity = "";
      headerMenu.style.transform = "";
    }
  }, 250); // Longer timeout for zooming
});

// Handle Bootstrap conflicts - ensure our dropdowns open on first click
(function () {
  try {
    document.addEventListener(
      "click",
      function (e) {
        // Intercept any Bootstrap-driven dropdown toggles and prevent default
        if (
          e.target.matches(
            '[data-bs-toggle="dropdown"], [data-toggle="dropdown"]',
          ) ||
          e.target.closest(
            '[data-bs-toggle="dropdown"], [data-toggle="dropdown"]',
          )
        ) {
          e.preventDefault();
          e.stopPropagation();
          var toggle = e.target.closest(
            '[data-bs-toggle="dropdown"], [data-toggle="dropdown"], .dropdown-toggle',
          );
          if (!toggle) return;
          var dropdown = toggle.closest(".dropdown");
          if (!dropdown) return;
          var menu = dropdown.querySelector(".dropdown-menu");
          if (!menu) return;
          var isOpen = menu.classList.contains("show");
          // Close others
          document
            .querySelectorAll(".dropdown-menu.show")
            .forEach(function (openMenu) {
              if (openMenu !== menu) {
                openMenu.classList.remove("show");
                var openToggle =
                  openMenu.closest(".dropdown") &&
                  openMenu
                    .closest(".dropdown")
                    .querySelector(".dropdown-toggle");
                if (openToggle)
                  openToggle.setAttribute("aria-expanded", "false");
              }
            });
          // Toggle this one
          if (isOpen) {
            menu.classList.remove("show");
            toggle.setAttribute("aria-expanded", "false");
          } else {
            menu.classList.add("show");
            toggle.setAttribute("aria-expanded", "true");
          }
        }
      },
      true,
    ); // capture early to beat Bootstrap
  } catch (err) {
    console.error("Dropdown bootstrap intercept error:", err);
  }
})();

window.selectCategory = selectCategory;
window.selectOrder = selectOrder;

// --- Client-Side Session warning & Keep-alive handler ---
(function() {
  var sessionTimeoutMs = 7200 * 1000; // 2 Hours (matching PHP session.cookie_lifetime)
  var warningThresholdMs = 300 * 1000; // Warning shown 5 minutes before expiration
  var lastActivityTime = Date.now();
  var warningTimer = null;
  var keepAliveIntervalMs = 600 * 1000; // Keep-alive ping sent every 10 minutes upon activity
  var lastPingTime = Date.now();

  function resetSessionTimers() {
    lastActivityTime = Date.now();

    // Throttle keep-alive requests to avoid server spam
    if (Date.now() - lastPingTime > keepAliveIntervalMs) {
      lastPingTime = Date.now();
      fetch(window.location.origin + "/health")
        .then(function(r) { return r.json(); })
        .catch(function(e) { console.warn("Session keep-alive ping failed:", e); });
    }

    if (warningTimer) {
      clearTimeout(warningTimer);
    }

    warningTimer = setTimeout(showSessionWarningModal, sessionTimeoutMs - warningThresholdMs);
  }

  function showSessionWarningModal() {
    var warningDiv = document.createElement("div");
    warningDiv.id = "session-warning-banner";
    warningDiv.innerHTML = '<div style="position: fixed; bottom: 20px; right: 20px; background-color: #ff9800; color: #fff; padding: 15px; border-radius: 5px; z-index: 10000; box-shadow: 0 4px 6px rgba(0,0,0,0.1); font-family: sans-serif; font-size: 14px;">' +
      '<strong>Session Alert:</strong> Your session will expire in 5 minutes due to inactivity. Please interact with the page to remain logged in.' +
      '</div>';
    document.body.appendChild(warningDiv);

    // Auto-remove warning after user interaction
    var removeAlert = function() {
      var el = document.getElementById("session-warning-banner");
      if (el) el.parentNode.removeChild(el);
      document.removeEventListener("mousemove", removeAlert);
      document.removeEventListener("keydown", removeAlert);
      resetSessionTimers();
    };

    document.addEventListener("mousemove", removeAlert);
    document.addEventListener("keydown", removeAlert);
  }

  // Bind activity listeners
  document.addEventListener("click", resetSessionTimers);
  document.addEventListener("keypress", resetSessionTimers);
  document.addEventListener("scroll", resetSessionTimers);

  // Initialize first timer
  warningTimer = setTimeout(showSessionWarningModal, sessionTimeoutMs - warningThresholdMs);
})();
