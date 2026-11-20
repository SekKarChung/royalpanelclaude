<?php
declare(strict_types=1);

/**
 * Round 4 regression guards for /admin/services.
 * Usage: php tests/services/services_round4_contract_test.php
 */

$root = dirname(__DIR__, 2);
$controller = (string) file_get_contents($root . '/core/module/admin/services.php');
$row        = (string) file_get_contents($root . '/core/temp/admin/service_row.php');
$view       = (string) file_get_contents($root . '/core/temp/admin/services.php');
$sortable   = (string) file_get_contents($root . '/core/module/admin/ajax_handlers/service-sortable.php');
$failures = 0;

function t(string $name, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . ": $name\n";
    if (!$ok) {
        $failures++;
    }
}

t('no POST variable injection', strpos($controller, 'foreach ($_POST as $key => $value)') === false);
t('whitelist constant defined', strpos($controller, "define('SERVICES_FORM_FIELDS'") !== false);
t('api_servicetype never from POST', strpos($controller, 'api_servicetype ??') === false);
t('settingPrecision has 3 args', !preg_match("/settingPrecision\('rate',\s*4\)/", $controller));
t('del-price route handled', strpos($controller, 'elseif ($action == "del-price")') !== false);
t('dead del_price route removed', strpos($controller, 'elseif ($action == "del_price")') === false);

foreach (['edit-description', 'edit-subscription', 'bulk-edit-rates-data', 'provider-capabilities', 'get-services-add'] as $r) {
    t("mutation route gated: $r", (bool) preg_match('/\$mutationRoutes\s*=\s*\[[^\]]*"' . preg_quote($r, '/') . '"/s', $controller));
}

foreach (['svcConvertProviderRate', 'svcComputeAutoPrice', 'svcFetchProviderServiceInfo', 'svcRenumber', 'svcReindexCategory'] as $fn) {
    t("helper $fn exists", strpos($controller, "function $fn(") !== false);
}
t('new-service persists fix_amount_increment', (bool) preg_match('/instagram_private=:instagram_private,\s*fix_amount_increment=:fix_amount/', $controller));

t('not grouped by category name', strpos($controller, "array_group_by(\$services, 'category_name')") === false);
t('view uses category id loop', strpos($view, 'foreach($serviceList as $categoryId => $services)') !== false);
t('guard branch reports error', strpos($controller, 'Deletion blocked by the Guard security module.') !== false);
t('soft-disable flag in JSON', strpos($controller, "'disabled' => true") !== false);
t('category-deactive exits', (bool) preg_match('/header\("Location:" \. site_url\("admin\/services"\)\);\s*exit\(\);\s*elseif \(\$action == "multi-action"\)/', $controller));
t('upload has no extension fallback', strpos($controller, "preg_match('/\\.(png|jpe?g|gif)\$/'") === false);
t('upload has no HTTP_HOST url', strpos($controller, "\$_SERVER['HTTP_HOST'] ?? ''") === false);
t('row escapes api_detail min', strpos($row, 'htmlspecialchars((string) ($api_detail["min"]') !== false);
t('sortable emits JSON', strpos($sortable, 'json_encode') !== false);
t('sortable uses hash_equals', strpos($sortable, 'hash_equals') !== false);

// Pure-function behaviour (extracted from the controller, no DB needed)
if (preg_match("/if \(!function_exists\('svcConvertProviderRate'\)\) \{.*?\n\}\n/s", $controller, $m)) {
    eval($m[0]);
    t('convert: EUR 1.0 * inverse 1.1', abs(svcConvertProviderRate(1.0, 'EUR', ['EUR' => ['inverse' => 1.1]], ['name' => 'USD']) - 1.1) < 1e-9);
    t('convert: same currency unchanged', svcConvertProviderRate(2.5, 'USD', [], ['name' => 'USD']) === 2.5);
    t('convert: unknown currency unchanged', svcConvertProviderRate(2.5, 'XXX', [], ['name' => 'USD']) === 2.5);
} else {
    t('extract svcConvertProviderRate', false);
}

exit($failures > 0 ? 1 : 0);
