<?php
declare(strict_types=1);

$source = (string) file_get_contents(
    __DIR__ . "/../../core/module/admin/appearance_builder.php",
);
$pass = 0;
$fail = 0;

function recheckHas(string $needle, string $haystack, string $label): void
{
    global $pass, $fail;
    if (strpos($haystack, $needle) !== false) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function recheckLacks(string $needle, string $haystack, string $label): void
{
    global $pass, $fail;
    if (strpos($haystack, $needle) === false) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

recheckHas('function themeBuilderCustomPageExtraData', $source, "custom page helper defined");
recheckHas('$cmpExtra,', $source, "compare-pages passes custom page data");
recheckHas('themeBuilderCustomPageExtraData($conn, $previewLinkPage)', $source, "preview-link passes custom page data");
recheckHas('$pvExtra = themeBuilderCustomPageExtraData($conn, $builderPageSlug);', $source, "version-preview loads custom page data");
recheckHas('$pvExtra,', $source, "version-preview passes enriched custom page data");
recheckHas('!is_string($expectedChecksum) ||', $source, "settings publish validates checksum type");
recheckHas('Already live - nothing to publish', $source, "settings publish has unchanged short-circuit");
recheckHas('$brandingWritten[] =', $source, "branding tracks written files");
recheckHas('$brandingCommitted = true;', $source, "branding marks commit");
recheckHas('$allLayoutsStmt', $source, "pages-status uses one query");
recheckHas('rtrim(site_url(), "/") . "/?bld_preview="', $source, "preview link uses site_url");
recheckLacks('"url" => "/?bld_preview="', $source, "old root-relative preview url removed");

echo "recheck_contract_test: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
