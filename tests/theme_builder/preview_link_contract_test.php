<?php
declare(strict_types=1);

// Contract checks for the preview snapshot library (comprehensive audit Step 4).
// The old preview-links table/creation path is gone on purpose: legacy tokens
// must never activate draft storefront rendering.

$root = dirname(__DIR__, 2);
$lib = (string) file_get_contents($root . "/core/lib/theme_builder_preview_link.php");
$failures = [];

function check(string $name, bool $ok, array &$failures): void
{
    echo ($ok ? "PASS " : "FAIL ") . $name . PHP_EOL;
    if (!$ok) {
        $failures[] = $name;
    }
}

require_once $root . "/core/lib/theme_builder_preview_link.php";

check("snapshot find function defined", function_exists("themeBuilderPreviewSnapshotFind"), $failures);
check("snapshot create function defined", function_exists("themeBuilderPreviewSnapshotCreate"), $failures);
check("legacy probe kept for backward compatibility", function_exists("themeBuilderPreviewLinkIsValid"), $failures);
check("legacy create function removed", !function_exists("themeBuilderPreviewLinkCreate"), $failures);
check("no CREATE TABLE in the request path", !str_contains($lib, "CREATE TABLE"), $failures);
check("snapshots table name is used", str_contains($lib, "theme_builder_preview_snapshots"), $failures);
check("only hashes are stored", str_contains($lib, "hash('sha256', \$token)"), $failures);
check("expiry is checked in SQL", str_contains($lib, "expires_at > NOW()"), $failures);
check("token is 48 hex chars", str_contains($lib, "bin2hex(random_bytes(24))"), $failures);
check("ttl is clamped", str_contains($lib, "max(60, min(3600, \$ttlSeconds))"), $failures);
check("retention cap keeps 20 per theme", str_contains($lib, "array_slice(\$ids, 20)"), $failures);
check("snapshot creation runs in a transaction", str_contains($lib, "beginTransaction()"), $failures);

// A malformed token must be rejected BEFORE any database access (null connection would fatal otherwise).
$rejected = true;
foreach (["", "abc", str_repeat("g", 48), str_repeat("a", 47), str_repeat("A", 48)] as $bad) {
    if (themeBuilderPreviewLinkIsValid(null, "Perfect", $bad) !== false) {
        $rejected = false;
    }
}
check("malformed tokens are rejected without a database", $rejected, $failures);

if ($failures) {
    fwrite(STDERR, count($failures) . " check(s) failed." . PHP_EOL);
    exit(1);
}
echo "preview_link_contract_test: all checks passed." . PHP_EOL;
