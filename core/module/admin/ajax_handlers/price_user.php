<?php
$id = (int) ($_POST["id"] ?? 0);

$userStmt = $conn->prepare("SELECT client_id, username FROM clients WHERE client_id=:id LIMIT 1");
$userStmt->execute(["id" => $id]);
$client = $userStmt->fetch(PDO::FETCH_ASSOC);
if (!$client) {
    echo json_encode([
        "content" => '<div class="alert alert-danger">User not found.</div>',
        "title" => "Special Pricing",
    ]);
    exit;
}

$price = $conn->prepare("SELECT services.service_id AS serviceid, services.service_name, services.service_price AS price, categories.category_name AS category, clients_price.service_price AS clientprice FROM services LEFT JOIN categories ON categories.category_id=services.category_id LEFT JOIN clients_price ON clients_price.service_id=services.service_id AND clients_price.client_id=:id ORDER BY categories.category_name ASC, services.service_id ASC");
$price->execute(["id" => $id]);
$price = $price->fetchAll(PDO::FETCH_ASSOC);

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$return = '<form class="form" action="' . $h(site_url("admin/clients/price/" . $id)) . '" method="post" data-xhr="true">'
    . '<input type="hidden" name="csrf_token" value="' . $h($_SESSION["csrf_token"] ?? "") . '">'
    . '<div class="modal-body">'
    . '<div class="pp-toolbar" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:0 0 10px 0;">'
    . '<input type="text" id="ppSearch" class="form-control" placeholder="Search service ID, name or category" style="flex:1 1 220px;max-width:320px" autocomplete="off">'
    . '<label style="margin:0;font-weight:500;cursor:pointer"><input type="checkbox" id="ppCustomOnly"> Customised only (<span id="ppCustomCount">0</span>)</label>'
    . '<label style="margin:0;font-weight:500">Show</label>'
    . '<select id="ppPerPage" class="form-control" style="width:auto">'
    . '<option value="50">50 / page</option>'
    . '<option value="100" selected>100 / page</option>'
    . '<option value="250">250 / page</option>'
    . '<option value="0">All</option>'
    . '</select>'
    . '<span class="pp-nav" style="display:inline-flex;align-items:center;gap:6px">'
    . '<button type="button" class="btn btn-default btn-xs" id="ppPrev">&lsaquo;</button>'
    . '<span id="ppPageInfo"></span>'
    . '<button type="button" class="btn btn-default btn-xs" id="ppNext">&rsaquo;</button>'
    . '</span>'
    . '<span id="ppTotal" style="color:#6c757d">' . count($price) . ' services</span>'
    . '</div>'
    . '<div class="majer">'
    . '<div>'
    . '<div class="services-import__list-wrap services-import__list-active">'
    . '<div class="services-import__scroll-wrap">'
    . '<span>'
    . '<div class="services-import__packages">'
    . '<ul>';

foreach ($price as $row) {
    $serviceId = (int)$row["serviceid"];
    $clientPrice = $row["clientprice"] ?? "";
    $searchHay = mb_strtolower($serviceId . ' ' . $row["service_name"] . ' ' . ($row["category"] ?? ""));
    $return .= '<li class="pp-row" id="service-' . $serviceId . '"'
        . ' data-search="' . $h($searchHay) . '">'
        . '<label class="row" style="margin:0">'
        . '<p class="col-md-8 col-xs-10" style="margin-top:5px;padding:0px;">'
        . '<span class="label-id" style="margin-right:7px">' . $serviceId . '</span>'
        . '<span style="color:#6c757d;font-size:11px;display:block">' . $h($row["category"] ?? "") . '</span>'
        . $h($row["service_name"]) . '</p>'
        . '<span class="col-md-1 col-xs-2" style="margin-top:5px">' . $h($row["price"]) . '</span>'
        . '<span class="col-md-2 col-xs-10">'
        . '<div class="input-group" style="width:100%">'
        . '<input type="number" step="0.00001" min="0" style="border-radius:5px" class="form_field field_price form-control" name="price[' . $serviceId . ']" value="' . $h($clientPrice) . '" placeholder="Default">'
        . '</div>'
        . '</span>'
        . '<div class="col-md-1 col-xs-2 js-price-delete" style="text-align:right;font-size:17px;top:5;right:17px;cursor:pointer;" title="Reset to default price" data-service="' . $serviceId . '">'
        . '<span class="fa fa-trash"></span>'
        . '</div>'
        . '</label>'
        . '</li>';
}

$return .= '</ul>'
    . '</div>'
    . '</span>'
    . '</div>'
    . '</div>'
    . '</div>'
    . '<div class="alert alert-info pp-empty" style="display:none;margin:15px 0 0 0">No service matches this search.</div>'
    . '</div>'
    . '<script>'
    . '$(document).off("click.clientsPriceDelete").on("click.clientsPriceDelete", ".js-price-delete", function () {'
    . '  var serviceId = $(this).attr("data-service");'
    . "  $(\"[name='price[\" + serviceId + \"]']\").val(\"\").trigger(\"change.ppModal\");"
    . '});'
    . '$(function () {'
    . '  var $modal = $("#modalDiv");'
    . '  var $rows = $modal.find(".pp-row");'
    . '  var rows = [];'
    . '  $rows.each(function () {'
    . '    rows.push({ node: this, hay: (this.getAttribute("data-search") || "").toLowerCase(),'
    . "      input: this.querySelector('input[name^=\"price[\"]')"
    . '    });'
    . '  });'
    . '  var page = 1;'
    . '  function perPage() {'
    . '    return parseInt($modal.find("#ppPerPage").val(), 10) || 0;'
    . '  }'
    . '  function isCustom(row) {'
    . '    return !!row.input && $.trim(row.input.value) !== "";'
    . '  }'
    . '  function render() {'
    . '    var term = $.trim(($modal.find("#ppSearch").val() || "").toLowerCase());'
    . '    var customOnly = $modal.find("#ppCustomOnly").is(":checked");'
    . '    var matched = [];'
    . '    var customTotal = 0;'
    . '    var i;'
    . '    for (i = 0; i < rows.length; i++) {'
    . '      var row = rows[i];'
    . '      if (isCustom(row)) { customTotal++; }'
    . '      if ((!term || row.hay.indexOf(term) !== -1) && (!customOnly || isCustom(row))) { matched.push(row.node); }'
    . '    }'
    . '    for (i = 0; i < rows.length; i++) { rows[i].node.style.display = "none"; }'
    . '    var limit = perPage();'
    . '    var pages = limit ? Math.max(1, Math.ceil(matched.length / limit)) : 1;'
    . '    if (page > pages) { page = pages; }'
    . '    if (page < 1) { page = 1; }'
    . '    var start = limit ? (page - 1) * limit : 0;'
    . '    var stop = Math.min(limit ? start + limit : matched.length, matched.length);'
    . '    for (i = start; i < stop; i++) { matched[i].style.display = ""; }'
    . '    $modal.find("#ppPageInfo").text(pages > 1 ? ("page " + page + " of " + pages) : "");'
    . '    $modal.find("#ppPrev, #ppNext").prop("disabled", pages <= 1);'
    . '    $modal.find(".pp-empty").toggle(matched.length === 0);'
    . '    $modal.find("#ppTotal").text(matched.length + " of " + rows.length + " services");'
    . '    $modal.find("#ppCustomCount").text(customTotal);'
    . '  }'
    . '  $modal.off(".ppModal");'
    . '  $modal.on("input.ppModal keyup.ppModal change.ppModal", "#ppSearch", function () { page = 1; render(); });'
    . '  $modal.on("change.ppModal", "#ppCustomOnly, #ppPerPage", function () { page = 1; render(); });'
    . '  $modal.on("input.ppModal change.ppModal", ".field_price", render);'
    . '  $modal.on("click.ppModal", "#ppPrev", function () { page -= 1; render(); });'
    . '  $modal.on("click.ppModal", "#ppNext", function () { page += 1; render(); });'
    . '  render();'
    . '});'
    . '</script>'
    . '</div>'
    . '<div class="modal-footer">'
    . '<button type="submit" class="btn btn-primary">Update Settings</button>'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>'
    . '</div>'
    . '</form>';

echo json_encode(["content" => $return, "title" => "Special Pricing: " . $h($client["username"])]);
