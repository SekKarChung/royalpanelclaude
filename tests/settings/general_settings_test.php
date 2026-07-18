<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$settings = [
    "user_balance_precision" => 2,
    "rate_rounding_precision" => 4,
];
$currency = ["symbol" => "$", "value" => 1.0];

require_once $root . "/int/scriptFunc/controller.php";

function generalAssertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

generalAssertSame("1.24", balanceFormat(1.235), "hundredth balance default");
generalAssertSame("1.2346", rateFormat(1.23456), "ten-thousandth rate default");

$settings["user_balance_precision"] = 0;
$settings["rate_rounding_precision"] = 1;
generalAssertSame("2", balanceFormat(1.6), "ones balance format");
generalAssertSame("1.2", priceFormat(1.24), "tenths rate format");
generalAssertSame("$2", conrate(1.6, "balance"), "converted balance format");

$settings["user_balance_precision"] = 99;
$settings["rate_rounding_precision"] = -1;
generalAssertSame("1.24", balanceFormat(1.235), "invalid balance precision falls back safely");
generalAssertSame("1.2346", rateFormat(1.23456), "invalid rate precision falls back safely");

$controller = file_get_contents($root . "/core/module/admin/settings.php");
$view = file_get_contents($root . "/core/temp/admin/settings/general.php");
$api = file_get_contents($root . "/core/module/client/api.php");
$migration = file_get_contents($root . "/core/module/admin/migrations/20260713_rounding_and_dripfeed_settings_001.php");

foreach (["user_balance_precision", "rate_rounding_precision", "minimum_dripfeed_interval"] as $key) {
    generalAssertSame(true, str_contains($controller, $key), "controller persists {$key}");
    generalAssertSame(true, str_contains($view, $key), "view renders {$key}");
    generalAssertSame(true, str_contains($migration, $key), "migration creates {$key}");
}
generalAssertSame(true, str_contains($api, "minimumDripfeedInterval"), "API enforces drip-feed minimum");
generalAssertSame(1, substr_count($view, 'name="scraper_proxy"'), "scraper proxy field is not duplicated");

echo "general_settings_test: PASS\n";
