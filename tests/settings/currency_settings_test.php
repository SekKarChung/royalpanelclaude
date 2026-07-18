<?php

putenv('APP_ENV=development');
$root = dirname(__DIR__, 2);
require_once $root . '/core/lib/currency.php';

function currencyAssert($condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

currencyAssert(currencyNormaliseCode(' usd ') === 'USD', 'currency codes are normalised');
currencyAssert(currencyNormaliseCode('US') === '', 'invalid currency code is rejected');
currencyAssert(currencyValidRate('0.00000296'), 'small positive rates are valid');
currencyAssert(!currencyValidRate(0), 'zero rate is rejected');
currencyAssert(abs(currencyConvertAmount(10, 2, 4) - 20) < 1e-12, 'cross-rate formula is correct');
currencyAssert(currencyFormatExchangeRate(0.00000296) === '0.00000296', 'small rates do not round to zero');

$config = require $root . '/int/config.php';
$db = $config['db'];
$conn = new PDO(
    "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4'),
    $db['user'],
    $db['pass'],
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
);

$settings = $conn->query('SELECT site_currency FROM settings WHERE id=1')->fetch();
$currencies = $conn->query("SELECT * FROM currency WHERE nouse='2' ORDER BY id")->fetchAll();
currencyAssert(count($currencies) >= 140, 'complete provider currency catalogue is installed');
currencyAssert(count($currencies) === count(array_unique(array_column($currencies, 'name'))), 'currency codes are unique');

$defaults = array_values(array_filter($currencies, static fn($row) => (int)$row['default'] === 1));
currencyAssert(count($defaults) === 1, 'exactly one default currency exists');
currencyAssert((int)$defaults[0]['id'] === (int)$settings['site_currency'], 'default currency matches settings.site_currency');
currencyAssert((float)$defaults[0]['value'] === 1.0 && (float)$defaults[0]['inverse_value'] === 1.0, 'base rate and inverse are one');
currencyAssert((int)$defaults[0]['rate'] === 1, 'base currency cannot auto-update');

foreach ($currencies as $row) {
    currencyAssert(currencyNormaliseCode($row['name']) === $row['name'], 'stored code is valid: ' . $row['name']);
    currencyAssert(currencyValidRate($row['value']), 'stored rate is positive: ' . $row['name']);
    currencyAssert(currencyValidRate($row['inverse_value']), 'stored inverse is positive: ' . $row['name']);
    currencyAssert(abs(((float)$row['value'] * (float)$row['inverse_value']) - 1.0) < 1e-8, 'rate/inverse invariant: ' . $row['name']);
}
foreach (['USD','EUR','GBP','JPY','CNY','INR','SGD','THB','AED','ZAR','IRR','XOF'] as $code) {
    currencyAssert(in_array($code, array_column($currencies, 'name'), true), $code . ' exists in catalogue');
}
$irr = array_values(array_filter($currencies, static fn($row) => $row['name'] === 'IRR'))[0];
currencyAssert((float)$irr['inverse_value'] < 0.001, 'very small inverse rate is not replaced with one');
$usdRate = currencyRateByCode($conn, 'USD');
currencyAssert(abs(currencyConvertCodes($conn, 100, $defaults[0]['name'], 'USD') - (100 * $usdRate)) < 1e-8, 'base-to-client conversion is correct');
currencyAssert(abs(currencyConvertCodes($conn, 100 * $usdRate, 'USD', $defaults[0]['name']) - 100) < 1e-8, 'client-to-base conversion is reversible');

$baseId = (int)$settings['site_currency'];
$other = $conn->query("SELECT id, value FROM currency WHERE id<>" . $baseId . " AND nouse='2' ORDER BY id LIMIT 1")->fetch();
$beforeBase = $defaults[0];
$beforeOtherValue = (float)$other['value'];
$beforeBalanceTotal = (float)$conn->query('SELECT COALESCE(SUM(balance),0) FROM clients')->fetchColumn();
$beforeServiceTotal = (float)$conn->query('SELECT COALESCE(SUM(service_price),0) FROM services')->fetchColumn();
$beforeApiCurrencyChargeTotal = (float)$conn->query('SELECT COALESCE(SUM(api_currencycharge),0) FROM orders')->fetchColumn();
$manual = $conn->query("SELECT id FROM currency WHERE id NOT IN (".$baseId.",".(int)$other['id'].") AND nouse='2' ORDER BY id LIMIT 1")->fetch();
$conn->beginTransaction();
$conn->prepare('UPDATE currency SET rate=1 WHERE id=:id')->execute(['id'=>(int)$manual['id']]);
currencyRebase($conn, (int)$other['id']);
$rebased = $conn->query('SELECT id, value, inverse_value, `default` FROM currency WHERE id IN ('.$baseId.','.(int)$other['id'].') ORDER BY id')->fetchAll();
$byId = [];
foreach ($rebased as $row) $byId[(int)$row['id']] = $row;
currencyAssert(abs((float)$byId[(int)$other['id']]['value'] - 1.0) < 1e-12, 'new base is one');
currencyAssert(abs((float)$byId[$baseId]['value'] - (1.0 / $beforeOtherValue)) < 1e-10, 'old base is correctly rebased');
currencyAssert((int)$byId[(int)$other['id']]['default'] === 1, 'new base becomes default');
currencyAssert((int)$conn->query('SELECT rate FROM currency WHERE id='.(int)$manual['id'])->fetchColumn() === 1, 'unrelated manual-rate preference survives rebase');
$oldBaseRate = (int)$conn->query('SELECT rate FROM currency WHERE id='.$baseId)->fetchColumn();
currencyAssert($oldBaseRate === 2, 'old base becomes eligible for automatic rates');
currencyAssert(abs((float)$conn->query('SELECT COALESCE(SUM(balance),0) FROM clients')->fetchColumn() - ($beforeBalanceTotal * $beforeOtherValue)) < max(0.001, abs($beforeBalanceTotal * $beforeOtherValue) * 1e-10), 'client balances preserve value during rebase');
currencyAssert(abs((float)$conn->query('SELECT COALESCE(SUM(service_price),0) FROM services')->fetchColumn() - ($beforeServiceTotal * $beforeOtherValue)) < max(0.001, abs($beforeServiceTotal * $beforeOtherValue) * 1e-10), 'service prices preserve value during rebase');
currencyAssert(abs((float)$conn->query('SELECT COALESCE(SUM(api_currencycharge),0) FROM orders')->fetchColumn() - ($beforeApiCurrencyChargeTotal * $beforeOtherValue)) < max(0.001, abs($beforeApiCurrencyChargeTotal * $beforeOtherValue) * 1e-10), 'stored provider-to-base factors follow the new base');
$conn->rollBack();
currencyAssert((int)$conn->query('SELECT site_currency FROM settings WHERE id=1')->fetchColumn() === $baseId, 'rebase test rolls back settings');
currencyAssert(abs((float)$conn->query('SELECT COALESCE(SUM(balance),0) FROM clients')->fetchColumn() - $beforeBalanceTotal) < 0.001, 'rebase rollback restores balances');

$settingsSource = file_get_contents($root . '/core/module/admin/settings.php');
$cronSource = file_get_contents($root . '/core/module/client/cron/currency_update.php');
$templateSource = file_get_contents($root . '/core/temp/admin/settings/currency.php');
$paymentSource = file_get_contents($root . '/core/module/client/payment.php');
$stripeSource = file_get_contents($root . '/core/module/client/payment_handlers/stripe.php');
currencyAssert(strpos($settingsSource, 'currencyRebase(') !== false, 'admin default changes use atomic rebase');
$rebasePosition = strpos($settingsSource, 'currencyRebase($conn, (int)$siteCurrency);');
$settingsUpdatePosition = strpos($settingsSource, '$update = $conn->prepare("UPDATE settings SET');
currencyAssert($rebasePosition !== false && $settingsUpdatePosition !== false && $rebasePosition < $settingsUpdatePosition, 'general settings rebases before replacing the old site currency');
currencyAssert(strpos($settingsSource, 'currencyApplyFloatrates(') !== false, 'admin bulk update uses shared synchroniser');
currencyAssert(strpos($cronSource, 'currencyApplyFloatrates(') !== false, 'cron uses shared synchroniser');
currencyAssert(strpos($cronSource, 'http://www.floatrates.com') === false, 'cron has no insecure provider URL');
currencyAssert(strpos($templateSource, 'floatrates.com') === false, 'browser does not fetch rates directly');
currencyAssert(strpos($paymentSource, '$settings["site_currency"]') === false, 'legacy payment route does not send a database id as an ISO code');
currencyAssert(strpos($paymentSource, 'paymentComplete(') !== false, 'Stripe callback uses the shared atomic payment completion flow');
currencyAssert(strpos($paymentSource, '$session->amount_total') !== false, 'Stripe callback verifies the charged gateway amount');
currencyAssert(strpos($paymentSource, '$session->currency') !== false, 'Stripe callback verifies the charged gateway currency');
currencyAssert(strpos($stripeSource, 'payment_gateway_amount=:amount') !== false, 'Stripe stores its exact minor-unit-rounded gateway amount');
currencyAssert(strpos($stripeSource, '$unitAmount < 1') !== false, 'Stripe rejects amounts below one gateway minor unit');

echo "currency_settings_test: OK (" . count($currencies) . " currencies)\n";
