<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);

function rateFormat($value): string
{
    return number_format((float) $value, 4, '.', '');
}

function servicePackageType($package): string
{
    return 'Default';
}

function site_url($path = ''): string
{
    return '/' . ltrim((string) $path, '/');
}

function renderAdminServiceRow(array $displayCurrency): string
{
    global $root;
    $service = [
        'service_id' => 42,
        'service_type' => 2,
        'service_name' => 'Currency regression service',
        'service_secret' => 0,
        'service_package' => 1,
        'service_dripfeed' => 1,
        'cancel_type' => 1,
        'refill_type' => 1,
        'service_api' => 7,
        'api_name' => 'Test provider',
        'api_service' => 'ABC-42',
        'api_servicetype' => 0,
        'api_detail' => json_encode(['rate' => 2.0, 'currency' => 'EUR']),
        'service_price' => 10.0,
        'sync_min' => 0,
        'service_min' => 10,
        'sync_max' => 0,
        'service_max' => 1000,
    ];
    $c = 1;
    $category = 'Test';
    $csrf_token = 'test-token';
    $currencyMap = [
        'MYR' => ['name'=>'MYR', 'symbol'=>'RM', 'rate'=>1.0, 'inverse'=>1.0, 'default'=>true, 'status'=>1],
        'USD' => ['name'=>'USD', 'symbol'=>'$', 'rate'=>0.25, 'inverse'=>4.0, 'default'=>false, 'status'=>1],
        'EUR' => ['name'=>'EUR', 'symbol'=>'€', 'rate'=>0.20, 'inverse'=>5.0, 'default'=>false, 'status'=>1],
    ];
    $defaultCurrency = $currencyMap['MYR'];
    $serviceDisplayCurrency = $displayCurrency;

    ob_start();
    include $root . '/core/temp/admin/service_row.php';
    return (string) ob_get_clean();
}

$usd = renderAdminServiceRow([
    'name'=>'USD', 'symbol'=>'$', 'rate'=>0.25, 'inverse'=>4.0,
    'default'=>false, 'status'=>1,
]);
if (strpos($usd, 'data-currency="USD"') === false || strpos($usd, '2.5000') === false) {
    throw new RuntimeException('Service base price was not converted to the selected USD display currency.');
}
if (strpos($usd, '≈ 2.5000') === false) {
    throw new RuntimeException('Provider price was not converted through base currency into selected USD.');
}

$myr = renderAdminServiceRow([
    'name'=>'MYR', 'symbol'=>'RM', 'rate'=>1.0, 'inverse'=>1.0,
    'default'=>true, 'status'=>1,
]);
if (strpos($myr, 'data-currency="MYR"') === false || strpos($myr, '10.0000') === false) {
    throw new RuntimeException('Base-currency service display is incorrect.');
}

$controller = file_get_contents($root . '/core/module/admin/services.php');
$header = file_get_contents($root . '/core/temp/admin/header.php');
$entrypoint = file_get_contents($root . '/index.php');
$ordersController = file_get_contents($root . '/core/module/admin/orders.php');
$ordersCron = file_get_contents($root . '/core/module/client/cron/api_orders.php');
$newBonus = file_get_contents($root . '/core/module/admin/ajax_handlers/new_paymentbonus.php');
$editBonus = file_get_contents($root . '/core/module/admin/ajax_handlers/edit_paymentbonus.php');
if (substr_count((string) $controller, 'adminServiceCurrencyContext(') < 5) {
    throw new RuntimeException('Not every services row-render path uses the selected-currency context.');
}
if (strpos((string) $controller, 'adminServiceCurrencyContext($conn, $settings, $currency') !== false) {
    throw new RuntimeException('Admin services must not consume the client display-currency selection.');
}
if (strpos((string) $controller, "'serviceDisplayCurrency' => \$base") === false) {
    throw new RuntimeException('Admin service prices must use the Settings base currency.');
}
if (strpos((string) $header, '/cur?cur=') !== false) {
    throw new RuntimeException('Admin header must not expose the client display-currency selector.');
}
if (strpos((string) $entrypoint, "if ((\$route[0] ?? '') === 'admin')") === false ||
    strpos((string) $entrypoint, "\$currency = \$adminBaseCurrency;") === false) {
    throw new RuntimeException('Every admin request must override the client session currency with the Settings base currency.');
}
if (strpos((string) $ordersController, 'adminOrderProviderCurrencyFactor') === false ||
    strpos((string) $ordersController, '$settings["dolar_charge"]') !== false ||
    strpos((string) $ordersController, '$settings["euro_charge"]') !== false) {
    throw new RuntimeException('Admin order provider costs must use the all-currency cross-rate converter.');
}
if (strpos((string) $ordersCron, 'currencyConvertCodes(') === false ||
    strpos((string) $ordersCron, "providerDetail['currency']") === false) {
    throw new RuntimeException('Queued orders must convert provider costs from the detected provider currency.');
}
foreach ([$newBonus, $editBonus] as $bonusHandler) {
    if (strpos((string)$bonusHandler, "`default` = '1'") === false) {
        throw new RuntimeException('Currency ENUM comparisons must quote the actual default value.');
    }
}

echo "admin_currency_conversion_test: OK\n";
