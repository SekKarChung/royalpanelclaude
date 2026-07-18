<?php
declare(strict_types=1);

/**
 * Contract tests: verify that source files meet structural requirements.
 *
 * Usage: php tests/services/services_contract_test.php
 */

$failures = 0;

function runContractTest(string $name, callable $test): void
{
    global $failures;
    try {
        $test();
        echo "PASS: $name\n";
    } catch (RuntimeException $e) {
        echo "FAIL: $name - " . $e->getMessage() . "\n";
        $failures++;
    }
}

function assertContract(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertFileContains(string $file, string $needle): void
{
    $contents = file_get_contents($file);
    assertContract(
        $contents !== false && strpos($contents, $needle) !== false,
        "$file should contain \"$needle\"",
    );
}

function assertFileNotContains(string $file, string $needle): void
{
    $contents = file_get_contents($file);
    assertContract(
        $contents === false || strpos($contents, $needle) === false,
        "$file should NOT contain \"$needle\"",
    );
}

$root = __DIR__ . "/../..";

// ---------------------------------------------------------------------------
// services.php contracts
// ---------------------------------------------------------------------------

runContractTest("services.php requires services_page.php", function () use (
    $root,
) {
    assertFileContains(
        "$root/core/module/client/services.php",
        'require_once __DIR__ . "/../../lib/services_page.php"',
    );
});

runContractTest(
    "services.php does not contain service_price(",
    function () use ($root) {
        assertFileNotContains(
            "$root/core/module/client/services.php",
            "service_price(",
        );
    },
);

runContractTest(
    "services.php does not contain SELECT * FROM languages",
    function () use ($root) {
        assertFileNotContains(
            "$root/core/module/client/services.php",
            "SELECT * FROM languages",
        );
    },
);

// ---------------------------------------------------------------------------
// services.twig contracts
// ---------------------------------------------------------------------------

runContractTest(
    "services.twig contains one services-details-modal declaration",
    function () use ($root) {
        $contents = file_get_contents(
            "$root/core/temp/client/Perfect/services.twig",
        );
        $count = preg_match_all(
            '/class="[^"]*services-details-modal[^"]*"/',
            $contents,
        );
        assertContract(
            $count === 1,
            "Expected 1 services-details-modal class, found $count",
        );
    },
);

runContractTest("services.twig does not contain serModal", function () use (
    $root,
) {
    assertFileNotContains(
        "$root/core/temp/client/Perfect/services.twig",
        "serModal",
    );
});

runContractTest("services.twig does not load jquery from CDN", function () use (
    $root,
) {
    assertFileNotContains(
        "$root/core/temp/client/Perfect/services.twig",
        "jquery",
    );
});

runContractTest(
    "services.twig does not render service_description raw",
    function () use ($root) {
        assertFileNotContains(
            "$root/core/temp/client/Perfect/services.twig",
            "service_description",
        );
    },
);

runContractTest("services.twig escapes service_name", function () use ($root) {
    assertFileContains(
        "$root/core/temp/client/Perfect/services.twig",
        "service['service_name']|e",
    );
});

// ---------------------------------------------------------------------------
// services-page.js contracts
// ---------------------------------------------------------------------------

runContractTest(
    "services-page.js contains logical AND filter checks",
    function () use ($root) {
        $contents = file_get_contents(
            "$root/assets/js/panel/perfect/services-page.js",
        );
        assertContract(
            strpos(
                $contents,
                "platformMatch && categoryMatch && searchMatch",
            ) !== false,
            "services-page.js should use logical AND for combined filters",
        );
    },
);

// ---------------------------------------------------------------------------
// functioning.js contracts
// ---------------------------------------------------------------------------

runContractTest("functioning.js contains hasLegacyOrderForm", function () use (
    $root,
) {
    assertFileContains("$root/assets/js/functioning.js", "hasLegacyOrderForm");
});

// ---------------------------------------------------------------------------
// footer.twig contracts
// ---------------------------------------------------------------------------

runContractTest(
    "footer.twig does not include services in the Swiper condition",
    function () use ($root) {
        $contents = file_get_contents(
            "$root/core/temp/client/Perfect/footer.twig",
        );
        // Should have only 'massorder' in the condition, not 'services'
        $swiperLines = [];
        foreach (explode("\n", $contents) as $line) {
            if (strpos($line, "active_menu") !== false) {
                $swiperLines[] = $line;
            }
        }
        foreach ($swiperLines as $line) {
            assertContract(
                strpos($line, "'services'") === false,
                "footer.twig Swiper condition should not reference 'services'",
            );
        }
    },
);

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------

echo "\n" .
    ($failures === 0
        ? "All contract tests passed."
        : "$failures contract test(s) failed.") .
    "\n";
exit($failures);

// ---- M6: Extended Services Checks ----
echo "\n--- Extended Services Checks ---\n";

$servicesPageLib = __DIR__ . "/../../core/lib/services_page.php";
if (file_exists($servicesPageLib)) {
    $libContent = file_get_contents($servicesPageLib);

    $extendedFailures = 0;
    $extendedTest = function (string $name, callable $fn) use (
        &$extendedFailures
    ) {
        try {
            $fn();
            echo "PASS: $name\n";
        } catch (RuntimeException $e) {
            echo "FAIL: $name - " . $e->getMessage() . "\n";
            $extendedFailures++;
        }
    };

    $extendedTest(
        "services_page.php defines servicesPageLocalizedText()",
        function () use ($libContent) {
            assertContract(
                strpos($libContent, "servicesPageLocalizedText") !== false ||
                    strpos($libContent, "localizedText") !== false,
                "services_page.php should define localized text function",
            );
        },
    );

    $extendedTest(
        "services_page.php handles service search/filter",
        function () use ($libContent) {
            assertContract(
                strpos($libContent, "search") !== false ||
                    strpos($libContent, "filter") !== false,
                "services_page.php should have search/filter logic",
            );
        },
    );

    $extendedTest(
        "services_page.php formats price with currency",
        function () use ($libContent) {
            assertContract(
                strpos($libContent, "price") !== false &&
                    (strpos($libContent, "currency") !== false ||
                        strpos($libContent, "symbol") !== false),
                "services_page.php should format price with currency",
            );
        },
    );

    echo "\n" .
        ($extendedFailures === 0
            ? "All extended services checks passed."
            : "$extendedFailures extended service check(s) failed.") .
        "\n";
    $failures += $extendedFailures;
}

exit($failures);
