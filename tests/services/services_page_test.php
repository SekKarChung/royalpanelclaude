<?php
declare(strict_types=1);

/**
 * Unit tests for functions in core/lib/services_page.php
 *
 * Usage: php tests/services/services_page_test.php
 */

require_once __DIR__ . "/../../core/lib/services_page.php";

$failures = 0;

function runTest(string $name, callable $test): void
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

function assertEqual(mixed $expected, mixed $actual, string $message = ""): void
{
    if ($expected !== $actual) {
        $msg = $message ?: "expected " . var_export($expected, true) . " but got " . var_export($actual, true);
        throw new RuntimeException($msg);
    }
}

// ---------------------------------------------------------------------------
// servicesPageLocalizedText tests
// ---------------------------------------------------------------------------

runTest("servicesPageLocalizedText returns requested language", function () {
    $json = json_encode(["en" => "English", "ar" => "Arabic"]);
    $result = servicesPageLocalizedText($json, "en", "Fallback");
    assertEqual("English", $result);
});

runTest("servicesPageLocalizedText falls back when JSON is invalid", function () {
    $result = servicesPageLocalizedText("not-json", "en", "Fallback");
    assertEqual("Fallback", $result);
});

runTest("servicesPageLocalizedText falls back when the requested key is absent", function () {
    $json = json_encode(["en" => "English"]);
    $result = servicesPageLocalizedText($json, "fr", "Fallback");
    assertEqual("Fallback", $result);
});

runTest("servicesPageLocalizedText falls back for null input", function () {
    $result = servicesPageLocalizedText(null, "en", "Fallback");
    assertEqual("Fallback", $result);
});

runTest("servicesPageLocalizedText falls back for empty string value", function () {
    $json = json_encode(["en" => "   "]);
    $result = servicesPageLocalizedText($json, "en", "Fallback");
    assertEqual("Fallback", $result);
});

// ---------------------------------------------------------------------------
// servicesPageFormatRate tests
// ---------------------------------------------------------------------------

runTest("servicesPageFormatRate: 1 becomes 1.00", function () {
    assertEqual("1.00", servicesPageFormatRate(1.0));
});

runTest("servicesPageFormatRate: 1.2 becomes 1.20", function () {
    assertEqual("1.20", servicesPageFormatRate(1.2));
});

runTest("servicesPageFormatRate: 0.00012340 becomes 0.0001234", function () {
    assertEqual("0.0001234", servicesPageFormatRate(0.0001234));
});

runTest("servicesPageFormatRate: 12.345678999 rounds to 12.345679", function () {
    assertEqual("12.345679", servicesPageFormatRate(12.345678999));
});

// ---------------------------------------------------------------------------
// servicesPageFormatDuration tests
// ---------------------------------------------------------------------------

runTest("servicesPageFormatDuration: 30 becomes '< 1 minute'", function () {
    assertEqual("< 1 minute", servicesPageFormatDuration(30));
});

runTest("servicesPageFormatDuration: 60 becomes '1 minute'", function () {
    assertEqual("1 minute", servicesPageFormatDuration(60));
});

runTest("servicesPageFormatDuration: 3660 becomes '1 hour 1 minute'", function () {
    assertEqual("1 hour 1 minute", servicesPageFormatDuration(3660));
});

runTest("servicesPageFormatDuration: 90000 becomes '1 day 1 hour'", function () {
    assertEqual("1 day 1 hour", servicesPageFormatDuration(90000));
});

// ---------------------------------------------------------------------------
// servicesPageDetectPlatform tests
// ---------------------------------------------------------------------------

runTest("servicesPageDetectPlatform: Instagram Followers becomes instagram", function () {
    assertEqual("instagram", servicesPageDetectPlatform("Social Media", "Instagram Followers"));
});

runTest("servicesPageDetectPlatform: X.com Retweets becomes twitter", function () {
    assertEqual("twitter", servicesPageDetectPlatform("Social Media", "X.com Retweets"));
});

runTest("servicesPageDetectPlatform: YouTube Views becomes youtube", function () {
    assertEqual("youtube", servicesPageDetectPlatform("Video", "YouTube Views"));
});

runTest("servicesPageDetectPlatform: Website Traffic becomes other", function () {
    assertEqual("other", servicesPageDetectPlatform("SEO", "Website Traffic"));
});

// ---------------------------------------------------------------------------
// servicesPageSafeIconClass tests
// ---------------------------------------------------------------------------

runTest("servicesPageSafeIconClass: 'fab fa-instagram' is preserved", function () {
    assertEqual("fab fa-instagram", servicesPageSafeIconClass("fab fa-instagram"));
});

runTest("servicesPageSafeIconClass: XSS attempt becomes empty string", function () {
    assertEqual("", servicesPageSafeIconClass('fa-x" onclick="alert(1)'));
});

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------

echo "\n" . ($failures === 0 ? "All tests passed." : "$failures test(s) failed.") . "\n";
exit($failures);
