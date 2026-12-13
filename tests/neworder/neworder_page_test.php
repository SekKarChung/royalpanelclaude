<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . "/core/lib/neworder_page.php";

function assertSameValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(
            STDERR,
            "FAIL: {$message}\nExpected: " .
                var_export($expected, true) .
                "\nActual: " .
                var_export($actual, true) .
                "\n",
        );
        exit(1);
    }
}

assertSameValue(
    300,
    neworderFirstValidQuantity(250, 100),
    "first valid quantity",
);
assertSameValue(
    250,
    neworderFirstValidQuantity(250, 0),
    "zero step keeps minimum",
);

$today = new DateTimeImmutable("2026-06-10");
assertSameValue(
    "2026-06-30",
    neworderParseExpiry("30/06/2026", $today),
    "DD/MM/YYYY expiry",
);
assertSameValue(
    "2026-06-30",
    neworderParseExpiry("2026-06-30", $today),
    "ISO expiry",
);
assertSameValue(
    null,
    neworderParseExpiry("not-a-date", $today),
    "invalid expiry",
);
assertSameValue(null, neworderParseExpiry("09/06/2026", $today), "past expiry");

$baseService = [
    "service_package" => 1,
    "service_min" => 250,
    "service_max" => 10000,
    "qty_increment" => 100,
    "service_dripfeed" => 2,
    "api_servicetype" => "",
];

$validKey = str_repeat("a", 64);
$valid = neworderNormalizeInput([
    "services" => "10",
    "categories" => "2",
    "link" => " https://example.com/post/ ",
    "quantity" => "300",
    "neworder_check" => "on",
    "order_request_key" => $validKey,
]);
assertSameValue(
    [],
    neworderValidateInput($valid, $baseService, true),
    "valid package 1 order",
);

$invalidZero = neworderNormalizeInput([
    "services" => "10",
    "link" => "https://example.com/post",
    "quantity" => "0",
    "order_request_key" => $validKey,
]);
assertSameValue(
    "quantity_positive",
    neworderValidateInput($invalidZero, $baseService, false)[0]["code"],
    "zero quantity is rejected instead of coerced",
);

$invalidStep = neworderNormalizeInput([
    "services" => "10",
    "link" => "https://example.com/post",
    "quantity" => "350",
    "order_request_key" => $validKey,
]);
assertSameValue(
    "quantity_increment",
    neworderValidateInput($invalidStep, $baseService, false)[0]["code"],
    "quantity must be an absolute multiple of the step",
);

$shortDripfeed = neworderNormalizeInput([
    "services" => "10",
    "link" => "https://example.com/post",
    "quantity" => "300",
    "drip-feed" => "on",
    "runs" => "2",
    "interval" => "10",
    "order_request_key" => $validKey,
]);
assertSameValue(
    "interval_minimum",
    neworderValidateInput($shortDripfeed, $baseService, false, 30)[0]["code"],
    "global minimum drip-feed interval is enforced",
);

$validDripfeed = $shortDripfeed;
$validDripfeed["interval"] = 30;
assertSameValue(
    [],
    neworderValidateInput($validDripfeed, $baseService, false, 30),
    "drip-feed interval equal to the configured minimum is accepted",
);

$manyRuns = $validDripfeed;
$manyRuns["runs"] = 50;
assertSameValue(
    [],
    neworderValidateInput($manyRuns, $baseService, false, 30),
    "drip-feed total (quantity x runs) may exceed the per-run maximum",
);

$tooManyRuns = $validDripfeed;
$tooManyRuns["runs"] = 1001;
assertSameValue(
    "runs_too_large",
    neworderValidateInput($tooManyRuns, $baseService, false, 30)[0]["code"],
    "runs above 1000 are rejected",
);

$longLink = $validDripfeed;
$longLink["dripfeed"] = false;
$longLink["link"] = "https://example.com/" . str_repeat("a", 800);
assertSameValue(
    "link_too_long",
    neworderValidateInput($longLink, $baseService, false, 30)[0]["code"],
    "links longer than 700 characters are rejected",
);

assertSameValue(
    "https://youtube.com/watch?v=AbC&utm_source=x",
    neworderNormalizeLink(" https://youtube.com/watch?v=AbC&utm_source=x/ "),
    "normalized link keeps the exact link (case, query) and ignores only spaces and trailing slash",
);
assertSameValue(
    true,
    neworderNormalizeLink("https://youtube.com/watch?v=AAA") !==
        neworderNormalizeLink("https://youtube.com/watch?v=BBB"),
    "different videos never normalize to the same link",
);
assertSameValue(
    neworderNormalizeLink("https://instagram.com/user"),
    neworderNormalizeLink("https://instagram.com/user/"),
    "trailing slash is ignored",
);

$resellingService = [
    "service_package" => 11,
    "service_min" => 10,
    "service_max" => 100,
    "qty_increment" => 0,
    "service_dripfeed" => 1,
    "api_servicetype" => "Subscription reselling",
];
$resellingInput = neworderNormalizeInput([
    "services" => "11",
    "username" => "@example",
    "old_posts" => "5",
    "min" => "10",
    "max" => "50",
    "order_request_key" => $validKey,
]);
assertSameValue(
    [],
    neworderValidateInput($resellingInput, $resellingService, false),
    "reselling requires old_posts but not posts",
);

$regularSubscription = $resellingService;
$regularSubscription["api_servicetype"] = "Default";
$regularSubscriptionInput = neworderNormalizeInput([
    "services" => "12",
    "username" => "example",
    "posts" => "0",
    "old_posts" => "0",
    "min" => "10",
    "max" => "50",
    "order_request_key" => $validKey,
]);
assertSameValue(
    "subscription_posts_zero",
    neworderValidateInput(
        $regularSubscriptionInput,
        $regularSubscription,
        false,
    )[0]["code"],
    "regular subscription cannot set both post counts to zero",
);

// --- Step 1 additional assertions ---

// Package 4 comment count validation
$commentService = [
    "service_package" => 4,
    "service_min" => 2,
    "service_max" => 3,
    "qty_increment" => 0,
    "service_dripfeed" => 1,
    "api_servicetype" => "",
];
$tooManyComments = neworderNormalizeInput([
    "services" => "20",
    "categories" => "2",
    "link" => "https://example.com/post",
    "comments" => "one\ntwo\nthree\nfour",
    "order_request_key" => $validKey,
]);
assertSameValue(
    "quantity_max",
    neworderValidateInput($tooManyComments, $commentService, false)[0]["code"],
    "package 4 comment count obeys service_max",
);

// Package 2 stores service_min as quantity
$packageTwo = $baseService;
$packageTwo["service_package"] = 2;
assertSameValue(
    250,
    neworderEffectiveQuantity(
        neworderNormalizeInput([
            "services" => "21",
            "link" => "https://example.com/post",
            "order_request_key" => $validKey,
        ]),
        $packageTwo,
    ),
    "package 2 stores service_min as quantity",
);

// Comment lines normalization
assertSameValue(
    ["first", "second"],
    neworderCommentLines(" first \r\n\r\n second \n"),
    "comments are trimmed and empty lines are removed",
);

// Charge calculations
assertSameValue(
    "2.50000000",
    neworderCalculateCharge(2.5, 2, 250, 1),
    "package 2 uses a flat charge",
);
assertSameValue(
    "1.00000000",
    neworderCalculateCharge(2.5, 3, 400, 1),
    "comment package charge uses comment quantity",
);
assertSameValue(
    "3.00000000",
    neworderCalculateCharge(2.5, 1, 400, 3),
    "drip-feed charge multiplies by runs",
);
assertSameValue(
    "0.00000000",
    neworderCalculateCharge(2.5, 11, 0, 1),
    "subscription parent is not charged at creation",
);

// Overflow quantity
$overflowService = $baseService + [
    "service_api" => 1,
    "overflow_pct" => 10,
];
assertSameValue(
    400,
    neworderProviderQuantity($overflowService, 300),
    "overflow quantity rounds up to qty_increment",
);

// Build order extras
$extras = json_decode(
    neworderBuildOrderExtras(3, ["one", "two"], 240, 200),
    true,
);
assertSameValue(["one", "two"], $extras["comments"], "comments extras");
assertSameValue(240, $extras["provider_quantity"], "provider quantity extras");

// Queue routing
assertSameValue(
    [
        "is_api" => true,
        "is_subscription" => false,
        "subscriptions_type" => 1,
        "order_detail" => "cronpending",
    ],
    neworderOrderRouting([
        "service_api" => 1,
        "service_package" => 1,
        "api_servicetype" => "",
    ]),
    "normal API orders enter api_orders queue",
);

assertSameValue(
    [
        "is_api" => true,
        "is_subscription" => true,
        "subscriptions_type" => 2,
        "order_detail" => "cronpending",
    ],
    neworderOrderRouting([
        "service_api" => 1,
        "service_package" => 11,
        "api_servicetype" => "Subscription reselling",
    ]),
    "provider-native subscription enters api_subscriptions queue",
);

assertSameValue(
    [
        "is_api" => true,
        "is_subscription" => true,
        "subscriptions_type" => 2,
        "order_detail" => "",
    ],
    neworderOrderRouting([
        "service_api" => 1,
        "service_package" => 19,
        "api_servicetype" => "Default",
    ]),
    "default subscription enters local_auto_orders queue",
);

echo "neworder_page_test: PASS\n";
