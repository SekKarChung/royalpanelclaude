<?php
declare(strict_types=1);

/**
 * Frontend static & regression contract test suite.
 *
 * Implements Step 9 of FRONTEND_IMPLEMENTATION_PLAN.md. The assertions below
 * encode the *intent* of the audit fixes F-01..F-08 against the current code
 * base (the plan's literal search snippets were written against an older
 * snapshot and no longer match the files).
 *
 * Run from the project root:
 *   php tests/frontend/frontend_contract_test.php
 *
 * Exit code 0 when every contract holds, 1 otherwise.
 */

$root = dirname(__DIR__, 2);
$passed = 0;
$failed = 0;
$failures = [];

function fcAssert(bool $cond, string $label): void
{
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        $failures[] = $label;
        echo "FAIL: {$label}\n";
    }
}

function fcRead(string $root, string $rel): string
{
    $path = $root . "/" . $rel;
    return is_file($path) ? (string) file_get_contents($path) : "";
}

function fcExists(string $root, string $rel): bool
{
    return is_file($root . "/" . $rel);
}

/**
 * Detects double-encoded UTF-8 ("mojibake") byte sequences such as:
 *   Ã—  (C3 83 E2 80 94)   Â«  (C3 82 C2 AB)   â€  (C3 A2 E2 82 AC)
 *   ðŸ (C3 B0 C5 B8)       Ø  (C3 98)         Ù  (C3 99)
 * A file that contains only correctly encoded UTF-8 (or ASCII) is clean.
 */
function fcHasMojibake(string $content): bool
{
    $patterns = [
        "\xC3\x83",            // "Ã" - double-encoded UTF-8 lead byte
        "\xC3\x82",            // "Â" - double-encoded Latin-1 lead byte
        "\xC3\xA2\xE2\x82\xAC", // "â€" - double-encoded em dash / quote prefix
        "\xC3\xB0\xC5\xB8",    // "ðŸ" - double-encoded emoji prefix
        "\xC3\x98",            // "Ø" - double-encoded Arabic lead byte
        "\xC3\x99",            // "Ù" - double-encoded Arabic lead byte
    ];
    foreach ($patterns as $pattern) {
        if (strpos($content, $pattern) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Verifies a Twig `matches '<regex>'` literal is a *usable* PHP regex.
 *
 * Twig 2.5 applies stripcslashes() to single-quoted literals, so a source
 * literal such as '/^https?:\/\//i' decodes to the invalid regex
 * '/^https?://i' (unknown modifier '/') and silently evaluates to false.
 * The correct source form is '/^https?:\\/\\//i'. This helper proves the
 * decoded pattern both accepts real http(s) URLs and rejects unsafe links.
 */
function fcTwigGuardWorks(string $templateContent, string $urlSample): bool
{
    if (!preg_match_all("/matches\\s+'([^']*)'/", $templateContent, $matches)) {
        return false;
    }
    foreach ($matches[1] as $literal) {
        $pattern = stripcslashes($literal);
        if (@preg_match($pattern, $urlSample) !== 1) {
            return false;
        }
        if (@preg_match($pattern, "javascript:alert(1)") !== 0) {
            return false;
        }
        if (@preg_match($pattern, "instagram.com/someuser") !== 0) {
            return false;
        }
        if (@preg_match($pattern, "data:text/html;base64,AAAA") !== 0) {
            return false;
        }
    }
    return true;
}

$perfect = "core/temp/client/Perfect";
$jsPerfect = "assets/js/panel/perfect";
$jsPublic = "public/assets/js/panel/perfect";

echo "============================================================\n";
echo " Frontend contract test suite (FRONTEND_IMPLEMENTATION_PLAN)\n";
echo "============================================================\n\n";

// ---------------------------------------------------------------------------
// 0. Every file named by the plan exists.
// ---------------------------------------------------------------------------
$requiredFiles = [
    "{$perfect}/transferfunds.twig",
    "{$perfect}/verify.twig",
    "core/module/client/verify.php",
    "{$perfect}/account.twig",
    "core/module/client/account.php",
    "core/module/client/neworder.php",
    "core/module/client/services.php",
    "core/module/client/ajax_data.php",
    "{$jsPerfect}/neworder-page.js",
    "{$jsPerfect}/services-page.js",
    "{$jsPublic}/neworder-page.js",
    "{$jsPublic}/services-page.js",
    "{$perfect}/dripfeeds.twig",
    "{$perfect}/subscriptions.twig",
    "{$perfect}/refill.twig",
    "{$perfect}/scheduled-orders.twig",
    "{$perfect}/viewticket.twig",
    "{$perfect}/blogpost.twig",
    "{$perfect}/footer.twig",
    "{$perfect}/header.twig",
    "{$perfect}/addfunds.twig",
    "core/module/client/updates.php",
    "{$perfect}/updates.twig",
    "{$perfect}/resetpassword.twig",
    "{$perfect}/kupon.twig",
    "{$perfect}/massorder.twig",
];
$missing = [];
foreach ($requiredFiles as $rel) {
    if (!fcExists($root, $rel)) {
        $missing[] = $rel;
    }
}
fcAssert($missing === [], "all plan target files exist" . ($missing ? " (missing: " . implode(", ", $missing) . ")" : ""));

// ---------------------------------------------------------------------------
// 1. F-01 transferfunds.twig - CSRF, native validation, mojibake, DOM.
// ---------------------------------------------------------------------------
$transferTwig = fcRead($root, "{$perfect}/transferfunds.twig");
fcAssert(
    strpos($transferTwig, 'name="csrf_token"') !== false
        && strpos($transferTwig, 'value="{{ csrf_token }}"') !== false,
    "transferfunds.twig form carries hidden csrf_token",
);
fcAssert(
    strpos($transferTwig, "this.form.submit()") === false,
    "transferfunds.twig submit button no longer bypasses HTML5 validation via this.form.submit()",
);
fcAssert(
    strpos($transferTwig, "onsubmit=") !== false,
    "transferfunds.twig disables the submit button after native validation (form onsubmit handler)",
);
fcAssert(!fcHasMojibake($transferTwig), "transferfunds.twig has no mojibake");

// ---------------------------------------------------------------------------
// 2. F-02 verify.twig + verify.php - 4 CSRF forms, unconditional CSS,
//    recipient variable, legacy password fallback.
// ---------------------------------------------------------------------------
$verifyTwig = fcRead($root, "{$perfect}/verify.twig");
$verifyPhp = fcRead($root, "core/module/client/verify.php");
$verifyCsrfCount = substr_count($verifyTwig, 'name="csrf_token"');
fcAssert($verifyCsrfCount >= 4, "verify.twig includes csrf_token in all 4 forms (found {$verifyCsrfCount})");
$cssPos = strpos($verifyTwig, "assets/Perfect/css/verify.css");
$authIfPos = strpos($verifyTwig, "{% if user['auth'] %}");
fcAssert(
    $cssPos !== false && ($authIfPos === false || $cssPos < $authIfPos),
    "verify.twig loads verify.css unconditionally (outside the auth/guest branch)",
);
fcAssert(!fcHasMojibake($verifyTwig), "verify.twig has no mojibake");
fcAssert(
    strpos($verifyPhp, '$user["email"]') !== false && strpos($verifyPhp, '$row["email"]') === false,
    'verify.php sends verification mail to $user["email"] (not the undefined $row)',
);
fcAssert(
    strpos($verifyPhp, '$verifyCsrfValid') !== false
        && substr_count($verifyPhp, "hash_equals") >= 2,
    "verify.php validates the CSRF token for every POST action (mail, sms, edit)",
);
fcAssert(
    strpos($verifyPhp, "md5(sha1(md5(") !== false,
    "verify.php accepts legacy md5(sha1(md5())) password hashes next to password_verify()",
);

// ---------------------------------------------------------------------------
// 3. F-03 account.twig + account.php - 5 CSRF forms, safe tab hash,
//    POST-only API key regeneration, plain success text.
// ---------------------------------------------------------------------------
$accountTwig = fcRead($root, "{$perfect}/account.twig");
$accountPhp = fcRead($root, "core/module/client/account.php");
$accountCsrfCount = substr_count($accountTwig, 'name="csrf_token"');
fcAssert($accountCsrfCount >= 5, "account.twig includes csrf_token in all 5 forms (found {$accountCsrfCount})");
fcAssert(!fcHasMojibake($accountTwig), "account.twig has no mojibake");
fcAssert(
    strpos($accountTwig, "allowedTabs") !== false
        && strpos($accountTwig, "querySelector(hash)") === false
        && strpos($accountTwig, "document.getElementById(targetId)") !== false,
    "account.twig whitelists tab ids and resolves panes with getElementById (no DOMException on odd hashes)",
);
fcAssert(
    strpos($accountPhp, '$accountCsrfValid') !== false && strpos($accountPhp, "hash_equals") !== false,
    "account.php validates the CSRF token on every POST branch",
);
fcAssert(
    preg_match('/route\(1\)\s*==\s*"newapikey"[\s\S]{0,400}?REQUEST_METHOD["\s\S]{0,120}?POST/', $accountPhp) === 1,
    "account.php requires POST + CSRF before regenerating the API key",
);
fcAssert(
    strpos($accountPhp, "generated: <br>") === false,
    "account.php no longer renders a literal <br> inside the escaped success text",
);

// ---------------------------------------------------------------------------
// 4. F-04 neworder.php / services.php / ajax_data.php - favorites custom
//    pricing, secret filtering, preselect, guest public detail, no debug log.
// ---------------------------------------------------------------------------
$neworderPhp = fcRead($root, "core/module/client/neworder.php");
$servicesPhp = fcRead($root, "core/module/client/services.php");
$ajaxPhp = fcRead($root, "core/module/client/ajax_data.php");

fcAssert(
    strpos($neworderPhp, '$favoritesClientId') !== false
        && strpos($neworderPhp, 'filter_var(') !== false,
    "neworder.php favorites/preselect use a defined, validated client id and int-validated GET params",
);
fcAssert(
    strpos($neworderPhp, 'neworderApplyClientDiscounts(') !== false
        && substr_count($neworderPhp, 'neworderApplyClientDiscounts(') >= 2,
    "neworder.php applies client-level discounts to favorite services (matching the checkout price)",
);
fcAssert(
    strpos($neworderPhp, 'service_secret = 2') !== false
        && strpos($neworderPhp, 'category_secret = 2') !== false
        && strpos($neworderPhp, 'category_type = 2') !== false
        && strpos($neworderPhp, 'clients_category') !== false,
    "neworder.php favorites query hides secret services/categories and inactive categories",
);
fcAssert(
    strpos($neworderPhp, 'favorite_debug.log') === false
        && strpos($servicesPhp, 'favorite_debug.log') === false
        && strpos($ajaxPhp, 'favorite_debug.log') === false,
    "no favorite_debug.log debug writes remain in neworder.php/services.php/ajax_data.php",
);
fcAssert(
    strpos($ajaxPhp, '$allowGuestPublicDetail') !== false
        && strpos($ajaxPhp, 'services_public_detail') !== false
        && strpos($ajaxPhp, 'service_list') !== false,
    "ajax_data.php allows the public service-detail modal for guests when the public list is enabled",
);

// ---------------------------------------------------------------------------
// 5. F-04 client JavaScript - category filter, discount banner, CSRF fallback,
//    no debug beacons, byte parity with public/assets.
// ---------------------------------------------------------------------------
$neworderJs = fcRead($root, "{$jsPerfect}/neworder-page.js");
$servicesJs = fcRead($root, "{$jsPerfect}/services-page.js");
$pubNeworderJs = fcRead($root, "{$jsPublic}/neworder-page.js");
$pubServicesJs = fcRead($root, "{$jsPublic}/services-page.js");

fcAssert(
    substr_count($neworderJs, "state.categoryFilter") >= 2
        && strpos($neworderJs, "activeFilter") !== false,
    "neworder-page.js filters the category dropdown by state.categoryFilter",
);
fcAssert(
    strpos($neworderJs, "levelDiscountFeedback") !== false
        && strpos($neworderJs, "discountText") !== false
        && strpos($neworderJs, "payload.discountPercent") !== false,
    "neworder-page.js populates the level-discount feedback banner from service_price payload",
);
fcAssert(
    strpos($neworderJs, "[FAV-NEWORDER]") === false,
    "neworder-page.js has no [FAV-NEWORDER] debug logging",
);
fcAssert(
    strpos($servicesJs, "log_favorite_client_debug") === false
        && strpos($servicesJs, "elog(") === false,
    "services-page.js no longer posts log_favorite_client_debug debug beacons",
);
fcAssert(
    strpos($servicesJs, 'root.dataset.csrfToken || window.csrfTokenVal || ""') !== false
        && strpos($servicesJs, ".services-category[data-category-id]") !== false
        && strpos($servicesJs, "&category_id=") !== false,
    "services-page.js reads the CSRF fallback chain and forwards category_id on the Buy Service link",
);
fcAssert(
    $neworderJs === $pubNeworderJs && $servicesJs === $pubServicesJs,
    "assets/js/panel/perfect and public/assets/js/panel/perfect copies are byte-identical",
);

// ---------------------------------------------------------------------------
// 6. F-05 external order links - no |e('url') on full URLs, working protocol
//    guards, case-correct script paths.
// ---------------------------------------------------------------------------
$linkTemplates = [
    "{$perfect}/dripfeeds.twig",
    "{$perfect}/subscriptions.twig",
    "{$perfect}/refill.twig",
    "{$perfect}/scheduled-orders.twig",
];
foreach ($linkTemplates as $rel) {
    $content = fcRead($root, $rel);
    fcAssert(strpos($content, "|e('url')") === false, "{$rel} does not use |e('url') on external URLs");
}
$dripfeedsTwig = fcRead($root, "{$perfect}/dripfeeds.twig");
$subscriptionsTwig = fcRead($root, "{$perfect}/subscriptions.twig");
$refillTwig = fcRead($root, "{$perfect}/refill.twig");
$scheduledTwig = fcRead($root, "{$perfect}/scheduled-orders.twig");
fcAssert(
    fcTwigGuardWorks($dripfeedsTwig, "https://instagram.com/p/ABC")
        && fcTwigGuardWorks($subscriptionsTwig, "https://instagram.com/p/ABC")
        && fcTwigGuardWorks($refillTwig, "https://instagram.com/p/ABC")
        && fcTwigGuardWorks($scheduledTwig, "https://instagram.com/p/ABC"),
    "order-link protocol guards are valid Twig/PHP regexes (accept http(s), reject javascript:/data:/bare handles)",
);
foreach (["dripfeeds.twig", "subscriptions.twig", "refill.twig", "scheduled-orders.twig", "orders.twig"] as $name) {
    fcAssert(
        strpos(fcRead($root, "{$perfect}/{$name}"), "panel/Perfect/") === false,
        "{$name} references the lowercase panel/perfect asset path",
    );
}
fcAssert(
    strpos($subscriptionsTwig, "\xC3\x82\xC2\xAB") === false
        && strpos($subscriptionsTwig, "\xC3\x82\xC2\xBB") === false,
    "subscriptions.twig pagination uses &laquo;/&raquo; instead of mojibake",
);

// ---------------------------------------------------------------------------
// 7. F-06 DOM XSS - no unescaped innerHTML sinks, guarded localStorage parse.
// ---------------------------------------------------------------------------
$viewticketTwig = fcRead($root, "{$perfect}/viewticket.twig");
$blogpostTwig = fcRead($root, "{$perfect}/blogpost.twig");
$footerTwig = fcRead($root, "{$perfect}/footer.twig");
$headerTwig = fcRead($root, "{$perfect}/header.twig");

fcAssert(
    strpos($viewticketTwig, "item.innerHTML") === false
        && strpos($viewticketTwig, "nameSpan.textContent = file.name") !== false,
    "viewticket.twig builds attachment previews with textContent (no filename innerHTML sink)",
);
fcAssert(
    strpos($blogpostTwig, "tocHTML") === false
        && strpos($blogpostTwig, "link.textContent = heading.textContent") !== false,
    "blogpost.twig builds the table of contents with DOM nodes (no heading innerHTML sink)",
);
fcAssert(
    strpos($footerTwig, "escapeBroadcastHtml") !== false
        && preg_match('/try\s*\{[\s\S]{0,400}?JSON\.parse\(localStorage\.getItem\(\x27dismissedBroadcasts\x27\)/', $footerTwig) === 1,
    "footer.twig escapes broadcast titles and guards the localStorage JSON.parse",
);
fcAssert(
    strpos($headerTwig, "client_error_logger.php") === false
        && strpos($headerTwig, "t.click()") === false,
    "header.twig has no 404 error-logger beacon and no auto-click header self-test",
);

// ---------------------------------------------------------------------------
// 8. F-07/F-08 misc - debug.js, admin header, addfunds footer order,
//    updates.php secret filtering, dead login modal, toast mojibake.
// ---------------------------------------------------------------------------
$debugJs = fcRead($root, "assets/js/debug.js");
$adminHeaderPhp = fcRead($root, "core/temp/admin/header.php");
$addfundsTwig = fcRead($root, "{$perfect}/addfunds.twig");
$updatesPhp = fcRead($root, "core/module/client/updates.php");
$updatesTwig = fcRead($root, "{$perfect}/updates.twig");
$resetpasswordTwig = fcRead($root, "{$perfect}/resetpassword.twig");
$kuponTwig = fcRead($root, "{$perfect}/kupon.twig");
$massorderTwig = fcRead($root, "{$perfect}/massorder.twig");

fcAssert(
    strpos($debugJs, "navigator.sendBeacon(CONFIG.errorEndpoint") === false
        || strpos($debugJs, "CONFIG.remoteReporting") !== false,
    "debug.js no longer sends unsupported client_side_error beacons by default",
);
fcAssert(
    strpos($adminHeaderPhp, "href='' >User") === false
        && strpos($adminHeaderPhp, "href=''>User") === false,
    "admin header.php no longer renders the dead empty-href User link",
);
$addfundsFooterPos = strpos($addfundsTwig, "{% include 'footer.twig' %}");
$addfundsScriptPos = strrpos($addfundsTwig, "</script>");
fcAssert(
    $addfundsFooterPos !== false
        && $addfundsScriptPos !== false
        && $addfundsFooterPos > $addfundsScriptPos,
    "addfunds.twig includes footer.twig after the final inline </script>",
);
fcAssert(
    strpos($updatesPhp, "service_secret") !== false
        && strpos($updatesPhp, "category_type") !== false,
    "updates.php filters out secret services and inactive categories",
);
fcAssert(
    strpos($resetpasswordTwig, "loginModal") === false,
    "resetpassword.twig dead #loginModal block removed",
);
fcAssert(
    strpos($massorderTwig, "Cancel Button") !== false
        && strpos($massorderTwig, "\xC3\xB0\xC5\xB8\xC3\x85\xC2\xA1") === false,
    "massorder.twig example no longer contains mojibake text",
);

// ---------------------------------------------------------------------------
// 9. Mojibake sweep over every template the plan requires to be clean.
// ---------------------------------------------------------------------------
$mojibakeFiles = [
    "{$perfect}/transferfunds.twig",
    "{$perfect}/verify.twig",
    "{$perfect}/account.twig",
    "{$perfect}/subscriptions.twig",
    "{$perfect}/updates.twig",
    "{$perfect}/resetpassword.twig",
    "{$perfect}/kupon.twig",
    "{$perfect}/massorder.twig",
    "{$perfect}/addfunds.twig",
];
$dirtyMojibake = [];
foreach ($mojibakeFiles as $rel) {
    if (fcHasMojibake(fcRead($root, $rel))) {
        $dirtyMojibake[] = $rel;
    }
}
fcAssert(
    $dirtyMojibake === [],
    "no double-encoded UTF-8 mojibake left in fixed templates" . ($dirtyMojibake ? " (dirty: " . implode(", ", $dirtyMojibake) . ")" : ""),
);

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------
echo "\n------------------------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    fwrite(STDERR, "\nFailed contracts:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    fwrite(STDERR, "frontend_contract_test: FAIL\n");
    exit(1);
}
echo "frontend_contract_test: PASS\n";
exit(0);
