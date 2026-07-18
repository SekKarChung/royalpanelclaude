<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/core/lib/provider_api_cache.php';

final class FakeProviderApi
{
    public int $calls = 0;

    public function action(array $data, string $url)
    {
        $this->calls++;
        if ($data['action'] === 'balance') {
            return (object) ['balance'=>'100.00', 'currency'=>'USD'];
        }
        return [
            (object) ['service'=>'101', 'name'=>'First', 'rate'=>'1.25', 'category'=>'Social'],
            (object) ['service'=>'102', 'name'=>'Second', 'rate'=>'2.50', 'category'=>'Social'],
        ];
    }
}

$provider = [
    'id' => 987654321,
    'api_url' => 'https://provider-cache-test.invalid/api',
    'api_key' => 'test-only-key',
];
$api = new FakeProviderApi();

$first = providerApiCachedAction($api, $provider, 'services', 180, true);
if ($api->calls !== 1 || count(providerServicesIndex($first)) !== 2) {
    throw new RuntimeException('Initial provider catalogue fetch or indexing failed.');
}
$second = providerApiCachedAction($api, $provider, 'services', 180, false);
if ($api->calls !== 1 || count(providerServicesIndex($second)) !== 2) {
    throw new RuntimeException('Provider catalogue was fetched again instead of using cache.');
}
providerApiCachedAction($api, $provider, 'services', 180, true);
if ($api->calls !== 2) {
    throw new RuntimeException('Forced provider refresh did not bypass cache.');
}

$list = file_get_contents($root . '/core/module/admin/ajax_handlers/import_services_list.php');
$last = file_get_contents($root . '/core/module/admin/ajax_handlers/import_services_last.php');
$wizard = file_get_contents($root . '/core/module/admin/ajax_handlers/import_service.php');
$controller = file_get_contents($root . '/core/module/admin/services.php');

if (strpos((string) $list, 'providerApiCachedAction(') === false ||
    strpos((string) $last, 'providerApiCachedAction(') === false ||
    strpos((string) $controller, 'providerApiCachedAction(') === false) {
    throw new RuntimeException('Every import stage must reuse the provider API cache.');
}
if (strpos((string) $last, 'foreach ($apiServices as $apiService)') !== false) {
    throw new RuntimeException('Step 3 still scans the entire provider catalogue per selected service.');
}
if (strpos((string) $last, 'price_currency') === false ||
    strpos((string) $last, 'currencyConvertAmount(') === false) {
    throw new RuntimeException('Step 3 does not convert editable rates to the Settings currency.');
}
if (strpos((string) $controller, '$calculatedPrice = $convertFromProvider') !== false) {
    throw new RuntimeException('Final import would convert an already converted price twice.');
}
if (strpos((string) $wizard, 'if (state.provider) loadStep2') === false) {
    throw new RuntimeException('Step 2 provider catalogue is not prefetched.');
}
if (strpos((string) $list, '$perPage = 100;') === false) {
    throw new RuntimeException('Step 2 response size is not bounded to the optimized page size.');
}

echo "import_performance_test: OK\n";
