// ── Category filter functions ──
function showCatDrop() {
  const catList = document.getElementById("catList");
  catList.classList.toggle("show_catgory");
}

function filterNow(id) {
  const filterId = "fliter" + id;
  const allTableBody = document.getElementsByClassName("table_body");
  const searchBox = document.getElementById("serv-inp");
  for (const tableBody of allTableBody) {
    tableBody.classList.add("hidden");
  }
  const allTableHead = document.getElementsByClassName("table_head");
  for (const tableHead of allTableHead) {
    tableHead.classList.add("hidden");
  }

  const getAllCatgory = document.getElementsByClassName(filterId);
  for (const allfilter of getAllCatgory) {
    allfilter.classList.remove("hidden");
  }
  const catList = document.getElementById("catList");
  catList.classList.toggle("show_catgory");
}

function allCat() {
  const searchBox = document.getElementById("serv-inp");
  const allTableBody = document.getElementsByClassName("table_body");
  for (const tableBody of allTableBody) {
    tableBody.classList.remove("hidden");
  }
  const allTableHead = document.getElementsByClassName("table_head");
  for (const tableHead of allTableHead) {
    tableHead.classList.remove("hidden");
  }
  const catList = document.getElementById("catList");
  catList.classList.toggle("show_catgory");
}

function allCat2() {
  const allTableBody = document.getElementsByClassName("table_body");
  for (const tableBody of allTableBody) {
    tableBody.classList.remove("hidden");
  }
  const allTableHead = document.getElementsByClassName("table_head");
  for (const tableHead of allTableHead) {
    tableHead.classList.remove("hidden");
  }
}

// ── Home services tab toggle ──
$(function() {
  $('.home-ss-tab').click(function(){
    if($(this).hasClass('active')){
        $(this).find('.ss-tab-content').slideToggle(200);
        $(this).toggleClass('active');
    } else {
        $('.home-ss-tab').removeClass('active');
        $('.home-ss-tab > .ss-tab-content').slideUp(200);
        $(this).find('.ss-tab-content').slideToggle(200);
        $(this).toggleClass('active');
    }
  });

  // Fix for dropdowns not closing on click
  $(document).on('click', '.dropdown-menu .dropdown-item', function() {
    $(this).closest('.dropdown-menu').removeClass('show');
    $(this).closest('.dropdown').find('.dropdown-toggle').attr('aria-expanded', 'false');
  });

  // Ensure category buttons trigger the filter properly if functioning.js misses it
  // Skip when NewOrderPage owns the neworder page to avoid duplicate filter handling
  $(document).on('click', '.services-list-filter', function() {
    if (window.NewOrderPage && document.getElementById("neworder-page")) {
      return;
    }
    var selectedCategory = $(this).data("category");
    $('.services-list-filter').removeClass('active');
    $(this).addClass('active');
    if (typeof applyFilter === 'function') {
      applyFilter(selectedCategory);
    } else {
      console.error('applyFilter function not found');
    }
  });
});

// ── New order category filter ──
(function() {
  const newOrderCats = document.getElementById('new-order-cats');
  if (!newOrderCats) return;

  const orderFormCats = document.getElementById('neworder_category');
  var realData = orderFormCats.innerHTML;

  const dCatBtns = document.querySelectorAll('.nwo-cat-btn');
  if (dCatBtns[0]) {
    [...dCatBtns].forEach(btn => {
      btn.addEventListener('click', e => {
        const val = btn.getAttribute('data-change-cat');
        const orderFormCats = document.getElementById('neworder_category');
        const options = document.querySelectorAll('#neworder_category-copy option');

        const dCatbtns = document.querySelectorAll('.nwo-cat-btn');
        [...dCatbtns].forEach(bt => {
          bt.classList.remove('active');
        });
        btn.classList.add('active');

        const newOptions = [];
        [...options].forEach(el => {
          if (el.innerText.toLowerCase().includes(val.toLowerCase())) {
            newOptions.push(el);
          }
        });
        const newOptionsHtml = [];
        [...newOptions].forEach(el => {
          newOptionsHtml.push(el.outerHTML);
        });
        orderFormCats.innerHTML = newOptionsHtml.join('');

        $('#neworder_category').trigger('change');
      });
    })
  }

  /**
   * copy order form data hidden
   */
  setTimeout(() => {
    const orderFormCopy = document.createElement('select');
    orderFormCopy.setAttribute('id', 'neworder_category-copy');
    orderFormCopy.style.display = 'none';
    orderFormCopy.innerHTML = realData;
    orderFormCats.parentNode.insertBefore(orderFormCopy, orderFormCats);
  }, 1000)

  const nocWrapper = document.getElementById('noc-wrapper');
  nocWrapper.style.display = 'none';
  setTimeout(() => {
    nocWrapper.style.display = 'block';
  }, 1001);
})();
