<?php
declare(strict_types=1);

require_once __DIR__ . "/../../core/lib/child_panels_page.php";

$passes = 0;
$fails = 0;

function check(bool $condition, string $message): void
{
    global $passes, $fails;
    if ($condition) {
        $passes++;
        echo "PASS: {$message}\n";
    } else {
        $fails++;
        echo "FAIL: {$message}\n";
    }
}

check(childPanelsPositivePage(null) === 1, "missing page becomes 1");
check(childPanelsPositivePage("0") === 1, "zero page becomes 1");
check(childPanelsPositivePage("-2") === 1, "negative page becomes 1");
check(childPanelsPositivePage("3") === 3, "positive page is retained");

check(
    childPanelsNormalizeDomain(" Example.COM. ") === "example.com",
    "domain is lowercased and trailing dot removed",
);
check(
    childPanelsNormalizeDomain("https://example.com") === "",
    "scheme is rejected",
);
check(
    childPanelsNormalizeDomain("example") === "",
    "single-label domain is rejected",
);
check(
    childPanelsNormalizeDomain("-bad.example.com") === "",
    "label cannot begin with hyphen",
);

$username = childPanelsBuildAdminFilter("active", [
    "search_type" => "username",
    "search" => "john_%",
]);
check(
    strpos($username["sql"], "c.username LIKE :search_like") !== false,
    "username search uses joined clients column",
);
check(
    $username["params"]["search_like"] === "%john\\_\\%%",
    "LIKE metacharacters are escaped",
);
check(
    $username["params"]["panel_status"] === "active",
    "status remains parameterized",
);

$badType = childPanelsBuildAdminFilter("all", [
    "search_type" => "unknown",
    "search" => "x",
]);
check(
    strpos($badType["sql"], "1 = 0") !== false,
    "unknown search type returns zero rows",
);

check(
    childPanelsBuildPaginationQuery([
        "search" => "a & b",
        "search_type" => "domain",
        "ignored" => "x",
    ]) === "search=a%20%26%20b&search_type=domain",
    "pagination query is allowlisted and RFC3986 encoded",
);

check(
    childPanelsCanTransition("pending", "active"),
    "pending can become active",
);
check(!childPanelsCanTransition("canceled", "active"), "canceled is terminal");
check(
    !childPanelsCanTransition("pending", "expired"),
    "pending cannot become expired directly",
);

// Encryption round-trip test (requires sodium extension)
if (extension_loaded("sodium")) {
    $testKey = base64_encode(str_repeat("K", 32));
    putenv("CHILD_PANEL_CREDENTIAL_KEY=" . $testKey);
    $ciphertext = childPanelsEncryptCredential("StrongPassword123!");
    check(substr($ciphertext, 0, 3) === "v1:", "ciphertext has version prefix");
    check($ciphertext !== "StrongPassword123!", "password is not plaintext");
    check(
        childPanelsDecryptCredential($ciphertext) === "StrongPassword123!",
        "credential decrypts to original value",
    );
} else {
    echo "SKIP: sodium extension not loaded, skipping encryption tests\n";
}

echo "\n{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
