<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$api = file_get_contents($root . "/core/module/client/api.php");
$htaccess = file_get_contents($root . "/.htaccess");
$template = file_get_contents($root . "/core/temp/client/Perfect/api.twig");

$checks = [
    "API source is readable" => $api !== false,
    "API accepts POST only" => str_contains($api, "REQUEST_METHOD'] !== 'POST'"),
    "API does not HTML-escape request data" => !str_contains($api, 'htmlspecialchars((string)($_POST'),
    "Single and multi status requests are unambiguous" => str_contains($api, '$action == "status" && $ordersRaw === ""') && str_contains($api, '$action == "orders" || $action == "status"'),
    "Multi-status requests are bounded" => str_contains($api, 'count($orderIds) > 100'),
    "Unknown actions return a JSON error" => str_contains($api, '"error" => "Invalid action."'),
    "Missing services are handled before category lookup" => str_contains($api, 'if (!$serviceDetail):'),
    "Service responses include refill availability" => str_contains($api, '$s["refill"]'),
    "API refills use the live refill table" => str_contains($api, "INSERT INTO refill_status") && !str_contains($api, "INSERT INTO refill SET"),
    "Refill status uses the client-facing refill ID" => str_contains($api, "SELECT id, refill_status FROM refill_status"),
    "API clients using curl are not blocked by Apache" => $htaccess !== false && str_contains($htaccess, '!^/api/v2/?$ [NC]'),
    "Documentation advertises JSON responses" => $template !== false && str_contains($template, "Response format") && str_contains($template, "JSON"),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? "PASS" : "FAIL") . ": {$label}\n";
    $failed += $passed ? 0 : 1;
}

exit($failed === 0 ? 0 : 1);
