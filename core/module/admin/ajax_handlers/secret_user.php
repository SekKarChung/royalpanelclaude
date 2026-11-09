<?php
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["status" => "error", "error" => "Invalid ID provided"]);
    exit;
}

$userStmt = $conn->prepare("SELECT client_id FROM clients WHERE client_id=:id LIMIT 1");
$userStmt->execute(["id" => $id]);
if (!$userStmt->fetchColumn()) {
    echo json_encode(["status" => "error", "error" => "User not found."]);
    exit;
}

$services = $conn->prepare("SELECT * FROM services RIGHT JOIN categories ON categories.category_id=services.category_id WHERE services.service_secret='1' || categories.category_secret='1' ORDER BY categories.category_id ASC, services.service_id ASC");
$services->execute();
$services = $services->fetchAll(PDO::FETCH_ASSOC);
$grouped = array_group_by($services, "category_id");

$token = htmlspecialchars($_SESSION["csrf_token"] ?? "", ENT_QUOTES, "UTF-8");
$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$return = '<div class="form">'
    . '<div class="modal-body">'
    . '<div class="majer">'
    . '<div>'
    . '<div class="services-import__list-wrap services-import__list-active">'
    . '<div class="services-import__scroll-wrap">';

$renderedGroups = 0;
foreach ($grouped as $category) {
    if (empty($category) || !isset($category[0]["category_id"])) {
        continue;
    }
    $renderedGroups++;
    $categoryId = (int)$category[0]["category_id"];
    $return .= '<span>'
        . '<div class="services-import__category">'
        . '<div class="services-import__category-title">'
        . '<label> ';
    if (isset($category[0]["category_secret"]) && (int)$category[0]["category_secret"] === 1) {
        $row = ["table" => "clients_category", "where" => ["client_id" => $id, "category_id" => $categoryId]];
        $checked = countRow($row) ? " checked" : "";
        $return .= '<small><i class="fa fa-lock"></i></small> '
            . '<input type="checkbox" class="tiny-toggle" data-tt-palette="blue"'
            . ' data-url="' . $h(site_url("admin/clients/secret_category/" . $id)) . '"'
            . ' data-id="' . $categoryId . '"'
            . ' data-token="' . $token . '"' . $checked . '> ';
    }
    $return .= $h($category[0]["category_name"] ?? "Unknown Category")
        . '</label>'
        . '</div>'
        . '</div>'
        . '<div class="services-import__packages">'
        . '<ul>';

    foreach ($category as $service) {
        if (empty($service["service_id"])) {
            continue;
        }
        $serviceId = (int)$service["service_id"];
        $return .= '<li id="service-' . $serviceId . '">'
            . '<label>';
        if (isset($service["service_secret"]) && (int)$service["service_secret"] === 1) {
            $return .= '<small><i class="fa fa-lock"></i></small> ';
        }
        $return .= $serviceId . ' - ' . $h($service["service_name"] ?? "Unknown Service")
            . '<span class="services-import__packages-price-edit">';
        if (isset($service["service_secret"]) && (int)$service["service_secret"] === 1) {
            $row = ["table" => "clients_service", "where" => ["client_id" => $id, "service_id" => $serviceId]];
            $checked = countRow($row) ? " checked" : "";
            $return .= '<input type="checkbox" class="tiny-toggle" data-tt-palette="blue"'
                . ' data-url="' . $h(site_url("admin/clients/secret_service/" . $id)) . '"'
                . ' data-id="' . $serviceId . '"'
                . ' data-token="' . $token . '"' . $checked . '>';
        }
        $return .= '</span>'
            . '</label>'
            . '</li>';
    }

    $return .= '</ul>'
        . '</div>'
        . '</span>';
}

if ($renderedGroups === 0) {
    $return .= '<div class="alert alert-info" style="margin:15px;">No secret categories or services are defined yet. Mark a category or service as secret first.</div>';
}

$return .= '</div>'
    . '</div>'
    . '</div>'
    . '</div>'
    . '</div>'
    . '<link rel="stylesheet" type="text/css" href="/assets/css/admin/tinytoggle.min.css">'
    . '<script>'
    . 'function loadScriptsAndInit() {'
    . '  if (typeof $.fn.tinyToggle === "undefined") {'
    . '    $.getScript("/assets/js/admin/jquery.tinytoggle.min.js", function () {'
    . '      $.getScript("/assets/js/admin/tinytoggle-fix.js", function () { window.initSecretToggle(); });'
    . '    });'
    . '  } else if (typeof window.initSecretToggle === "undefined") {'
    . '    $.getScript("/assets/js/admin/tinytoggle-fix.js", function () { window.initSecretToggle(); });'
    . '  } else {'
    . '    window.initSecretToggle();'
    . '  }'
    . '}'
    . 'loadScriptsAndInit();'
    . '</script>'
    . '</div>'
    . '<div class="modal-footer">'
    . '<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>'
    . '</div>'
    . '</div>';

echo json_encode(["content" => $return, "title" => "User specific services"]);
