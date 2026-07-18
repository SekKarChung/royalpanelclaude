<?php
declare(strict_types=1);

require_once __DIR__ . "/../../core/lib/theme_builder_html_sanitizer.php";

$passCount = 0;
$failCount = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
    } else {
        $failCount++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function assertContains(string $needle, string $haystack, string $label): void
{
    assertTrue(str_contains($haystack, $needle), $label);
}

function assertNotContains(string $needle, string $haystack, string $label): void
{
    assertTrue(!str_contains($haystack, $needle), $label);
}

// 1. Trusted preview preserves form subtree
$preview = themeBuilderPrepareTrustedPreviewHtml(
    '<form id="orderForm"><input name="qty"><select><option>1</option></select><button>Submit</button></form>',
);
assertContains("<form", $preview, "1. Trusted preview preserves form tag");
assertContains("<input", $preview, "1. Trusted preview preserves input");
assertContains("<select", $preview, "1. Trusted preview preserves select");
assertContains("<button", $preview, "1. Trusted preview preserves button");
assertContains("orderForm", $preview, "1. Form id is preserved");
assertContains('data-bld-preview-inert="1"', $preview, "1. Form has preview inert attribute");

// 2. Trusted preview preserves input/select/textarea/button visual attributes
$preview = themeBuilderPrepareTrustedPreviewHtml(
    '<input type="text" class="form-control" placeholder="Search..." readonly><select class="custom-select"><option>X</option></select><textarea class="form-control" rows="3"></textarea><button type="button" class="btn" disabled>Click</button>',
);
assertContains('class="form-control"', $preview, "2. Input class preserved");
assertContains('placeholder="Search..."', $preview, "2. Placeholder preserved");
assertContains("readonly", $preview, "2. Readonly preserved");
assertContains('class="custom-select"', $preview, "2. Select class preserved");
assertContains('class="form-control"', $preview, "2. Textarea class preserved");
assertContains('rows="3"', $preview, "2. Textarea rows preserved");
assertContains('class="btn"', $preview, "2. Button class preserved");
assertContains("disabled", $preview, "2. Disabled preserved");
assertContains('type="button"', $preview, "2. Button type preserved");

// 3. Trusted preview removes form action/method/target
$preview = themeBuilderPrepareTrustedPreviewHtml(
    '<form action="/neworder" method="post" target="_blank"><input name="x"></form>',
);
assertNotContains('action="', $preview, "3. Form action removed");
assertNotContains('method="', $preview, "3. Form method removed");
assertNotContains('target="', $preview, "3. Form target removed");

// 4. Trusted preview rewrites anchors to #bld-preview
$preview = themeBuilderPrepareTrustedPreviewHtml(
    '<a href="/some-page" class="nav-link">Link</a>',
);
assertContains('href="#bld-preview"', $preview, "4. Anchor rewritten to #bld-preview");
assertContains('data-bld-preview-href="/some-page"', $preview, "4. Original href preserved as data attribute");
assertContains('class="nav-link"', $preview, "4. Anchor class preserved");

// 5. Trusted preview removes hidden CSRF values and fields
$preview = themeBuilderPrepareTrustedPreviewHtml(
    '<input type="hidden" name="csrf_token" value="abc123"><input type="password" name="pass" value="secret"><input type="file" name="upload">',
);
assertNotContains('name="csrf_token"', $preview, "5. Hidden input name removed");
assertNotContains('value="abc123"', $preview, "5. Hidden input value removed");
assertNotContains('name="pass"', $preview, "5. Password input name removed");
assertNotContains('value="secret"', $preview, "5. Password value removed");
assertNotContains('name="upload"', $preview, "5. File input name removed");

// 6. Both modes remove script/style/link/iframe
$customHtml = themeBuilderSanitizeCustomHtmlFragment(
    '<p>Hello</p><script>alert(1)</script><style>.x{color:red}</style><link rel="stylesheet" href="x.css"><iframe src="https://example.com"></iframe>',
);
assertNotContains("<script", $customHtml, "6. Custom mode removes script");
assertNotContains("<style", $customHtml, "6. Custom mode removes style");
assertNotContains("<link", $customHtml, "6. Custom mode removes link");
assertNotContains("<iframe", $customHtml, "6. Custom mode removes iframe");
assertContains("<p>Hello</p>", $customHtml, "6. Custom mode preserves safe content");

$previewHtml = themeBuilderPrepareTrustedPreviewHtml(
    '<p>World</p><script>alert(1)</script><style>.x{}</style>',
);
assertNotContains("<script", $previewHtml, "6. Preview mode removes script");
assertNotContains("<style", $previewHtml, "6. Preview mode removes style");
assertContains("<p>World</p>", $previewHtml, "6. Preview mode preserves safe content");

// 7. Both modes remove on* attributes
$customHtml = themeBuilderSanitizeCustomHtmlFragment(
    '<button onclick="alert(1)" onmouseover="evil()">Click</button>',
);
assertNotContains("onclick", $customHtml, "7. Custom mode removes onclick");
assertNotContains("onmouseover", $customHtml, "7. Custom mode removes onmouseover");
assertContains(">Click</button>", $customHtml, "7. Custom mode preserves button");

$previewHtml = themeBuilderPrepareTrustedPreviewHtml(
    '<div onerror="imgFail()" onload="evil()">Content</div>',
);
assertNotContains("onerror", $previewHtml, "7. Preview mode removes onerror");
assertNotContains("onload", $previewHtml, "7. Preview mode removes onload");

// 8. Both modes reject javascript:, vbscript:, and data: URLs
$customHtml = themeBuilderSanitizeCustomHtmlFragment(
    '<a href="javascript:alert(1)">X</a><img src="vbscript:msgbox(1)"><object data="data:text/html;base64,...">Y</object>',
);
assertNotContains('href="javascript', $customHtml, "8. Custom mode removes javascript: href");
assertNotContains('src="vbscript', $customHtml, "8. Custom mode removes vbscript: src");
assertNotContains('data="data:', $customHtml, "8. Custom mode removes data: URLs");
assertContains("X</a>", $customHtml, "8. Custom mode preserves link text");

// 9. Custom HTML reports HTML_TAG_FORBIDDEN for form
$audit = themeBuilderAuditCustomHtmlFragment('<form><input></form>');
$hasFormViolation = false;
foreach ($audit["violations"] as $v) {
    if ($v["code"] === "HTML_TAG_FORBIDDEN" && str_contains($v["path"], "form")) {
        $hasFormViolation = true;
        break;
    }
}
assertTrue($hasFormViolation, "9. Custom HTML audit reports HTML_TAG_FORBIDDEN for form");

$sanitized = themeBuilderSanitizeCustomHtmlFragment('<form><input></form>');
assertNotContains("<form", $sanitized, "9. Custom HTML sanitizer removes form");
assertNotContains("<input", $sanitized, "9. Custom HTML sanitizer removes input inside form");

// 10. Custom HTML accepts harmless quote/whitespace normalization
$audit = themeBuilderAuditCustomHtmlFragment("<p class='x'>Hello</p>");
$hasViolation = false;
foreach ($audit["violations"] as $v) {
    if ($v["code"] !== "") {
        $hasViolation = true;
        break;
    }
}
assertTrue(!$hasViolation, "10. Custom HTML accepts single-quoted attributes without violation");
$result = themeBuilderSanitizeCustomHtmlFragment("<p class='x'>Hello</p>");
assertContains("<p", $result, "10. Custom HTML preserves element after single-quote input");

// 11. Style sanitizer keeps allowed declarations and removes unsafe declarations
$safeStyle = themeBuilderValidateStyleValue("color: red; display: flex; width: 100%;");
assertContains("color: red", $safeStyle, "11. Style keeps color: red");
assertContains("display: flex", $safeStyle, "11. Style keeps display: flex");
assertContains("width: 100%", $safeStyle, "11. Style keeps width: 100%");

$unsafeStyle = themeBuilderValidateStyleValue("color: red; background: url(http://evil.com); width: 100%; expression(foo);");
assertContains("color: red", $unsafeStyle, "11. Unsafe style keeps safe color");
assertContains("width: 100%", $unsafeStyle, "11. Unsafe style keeps safe width");
assertNotContains("url", $unsafeStyle, "11. Unsafe style removes url()");
assertNotContains("expression", $unsafeStyle, "11. Unsafe style removes expression()");

// 12. Input larger than 100000 bytes throws InvalidArgumentException
$large = str_repeat("<p>x</p>\n", 20000);
$threw = false;
try {
    themeBuilderSanitizeCustomHtmlFragment($large);
} catch (InvalidArgumentException $e) {
    $threw = true;
}
assertTrue($threw, "12. Large input throws InvalidArgumentException");

$largePreview = str_repeat("<p>x</p>\n", 20000);
$threwPreview = false;
try {
    themeBuilderPrepareTrustedPreviewHtml($largePreview);
} catch (InvalidArgumentException $e) {
    $threwPreview = true;
}
assertTrue($threwPreview, "12. Large preview input throws InvalidArgumentException");

// Summary
$total = $passCount + $failCount;
echo "html_sanitizer_test: " . ($failCount === 0 ? "PASS" : "FAIL") . " ({$passCount}/{$total} passed, {$failCount} failed)\n";
exit($failCount > 0 ? 1 : 0);
