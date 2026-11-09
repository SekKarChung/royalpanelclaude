<?php
declare(strict_types=1);

// Comprehensive audit Step 29: preview snapshot database and HTTP behavior.
//
// The database and endpoint checks require the dedicated fixture database
// (and, for endpoint checks, the dedicated fixture app). Without the fixture
// environment this suite prints SKIP and exits 0. In release-required mode
// (THEME_BUILDER_RELEASE_REQUIRED=1) a missing fixture setting fails.
//
// No check ever creates a customer order/payment/ticket in the user's app:
// every mutation happens on the dedicated *_builder_test database only.

$root = dirname(__DIR__, 2);

require_once $root . "/core/lib/theme_builder_preview_link.php";

$failures = [];

function check(string $name, bool $ok, array &$failures): void
{
    echo ($ok ? "PASS " : "FAIL ") . $name . PHP_EOL;
    if (!$ok) {
        $failures[] = $name;
    }
}

$releaseRequired = getenv("THEME_BUILDER_RELEASE_REQUIRED") === "1";
$dsn = (string) (getenv("THEME_BUILDER_TEST_DSN") ?: "");
$mutationFlag = getenv("THEME_BUILDER_MUTATION_TESTS") === "1";

if ($dsn === "") {
    if ($releaseRequired) {
        fwrite(STDERR, "FAIL: THEME_BUILDER_TEST_DSN is required in release mode." . PHP_EOL);
        exit(1);
    }
    echo "SKIP preview_snapshot_test: set THEME_BUILDER_TEST_DSN to the dedicated fixture database." . PHP_EOL;
    exit(0);
}

try {
    $conn = new PDO(
        $dsn,
        (string) (getenv("THEME_BUILDER_TEST_DB_USER") ?: ""),
        (string) (getenv("THEME_BUILDER_TEST_DB_PASS") ?: ""),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    );
} catch (Throwable $error) {
    fwrite(STDERR, "FAIL: cannot connect to THEME_BUILDER_TEST_DSN: " . $error->getMessage() . PHP_EOL);
    exit(1);
}

$databaseName = (string) $conn->query("SELECT DATABASE()")->fetchColumn();
if (!str_ends_with($databaseName, "_builder_test")) {
    fwrite(
        STDERR,
        "REFUSED: fixture database must end in _builder_test, got: " . $databaseName . PHP_EOL,
    );
    exit(1);
}
echo "Fixture database: " . $databaseName . PHP_EOL;

if (!$mutationFlag) {
    // Snapshot rows are fixture-owned and cleaned up below; still refuse the
    // write path unless the mutation flag explicitly allows it.
    if ($releaseRequired) {
        fwrite(STDERR, "FAIL: THEME_BUILDER_MUTATION_TESTS=1 is required in release mode." . PHP_EOL);
        exit(1);
    }
    echo "SKIP preview_snapshot_test database checks: set THEME_BUILDER_MUTATION_TESTS=1 to allow fixture mutations." . PHP_EOL;
    exit(0);
}

// Track every snapshot row this suite creates so cleanup touches only own rows.
$createdHashes = [];
$theme = "FixtureTest";

function fixtureCreate(PDO $conn, array $snapshot, int $ttl = 60, array &$createdHashes = []): string
{
    $token = themeBuilderPreviewSnapshotCreate($conn, $snapshot, $ttl);
    $createdHashes[] = hash("sha256", $token);
    return $token;
}

$expiredHash = null;

try {
    /* ----------------------------------------------------------------
     * 1. Token hash storage: only the SHA-256 hash is persisted.
     * ---------------------------------------------------------------- */
    $token = fixtureCreate($conn, [
        "theme" => $theme,
        "page" => "services",
        "audience" => "guest",
        "html" => "<!DOCTYPE html><html><body><p>fixture snapshot one</p></body></html>",
        "layout_checksum" => str_repeat("a", 64),
        "brand_checksum" => null,
    ], 300, $createdHashes);

    check("token is 48 lowercase hex chars", (bool) preg_match('/^[a-f0-9]{48}$/', $token), $failures);

    $row = $conn->prepare(
        "SELECT * FROM theme_builder_preview_snapshots WHERE token_hash = :hash LIMIT 1",
    );
    $row->execute(["hash" => hash("sha256", $token)]);
    $stored = $row->fetch(PDO::FETCH_ASSOC);
    check("row stored under token hash", is_array($stored), $failures);

    if (is_array($stored)) {
        $storesRawToken = false;
        foreach ($stored as $column => $value) {
            if (is_string($value) && $value === $token) {
                $storesRawToken = true;
                break;
            }
        }
        check("raw token never stored in any column", !$storesRawToken, $failures);
        check("page and audience are bound", $stored["page_slug"] === "services" && $stored["audience"] === "guest", $failures);
    }

    /* ----------------------------------------------------------------
     * 2. Malformed, unknown and expired tokens are rejected.
     * ---------------------------------------------------------------- */
    $malformedOk = true;
    foreach (["", "abc", str_repeat("g", 48), str_repeat("a", 47), str_repeat("A", 48), str_repeat("f", 48)] as $bad) {
        if (themeBuilderPreviewSnapshotFind($conn, $bad) !== null) {
            $malformedOk = false;
        }
    }
    check("malformed and unknown tokens resolve to null", $malformedOk, $failures);

    // Legacy tokens from the removed preview-links path never activate a draft.
    check(
        "legacy probe rejects legacy-shaped tokens",
        themeBuilderPreviewLinkIsValid($conn, $theme, $token) === true &&
            themeBuilderPreviewLinkIsValid($conn, $theme, str_repeat("b", 48)) === false,
        $failures,
    );

    $expiredToken = fixtureCreate($conn, [
        "theme" => $theme,
        "page" => "faq",
        "audience" => "auth",
        "html" => "<html><body>expired fixture</body></html>",
    ], 60, $createdHashes);
    $expiredHash = hash("sha256", $expiredToken);
    $expire = $conn->prepare(
        "UPDATE theme_builder_preview_snapshots
         SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE)
         WHERE token_hash = :hash",
    );
    $expire->execute(["hash" => $expiredHash]);
    check("expired snapshot is not findable", themeBuilderPreviewSnapshotFind($conn, $expiredToken) === null, $failures);

    /* ----------------------------------------------------------------
     * 3. Creation validation: page, audience, size guards.
     * ---------------------------------------------------------------- */
    $validationOk = true;
    foreach ([
        [["theme" => $theme, "page" => "not-a-real-page", "audience" => "guest", "html" => "<p>x</p>"], "SNAPSHOT_PAGE_UNSUPPORTED"],
        [["theme" => $theme, "page" => "faq", "audience" => "bogus", "html" => "<p>x</p>"], "SNAPSHOT_AUDIENCE_INVALID"],
        [["theme" => $theme, "page" => "faq", "audience" => "guest", "html" => ""], "SNAPSHOT_EMPTY_DOCUMENT"],
        [["theme" => "", "page" => "faq", "audience" => "guest", "html" => "<p>x</p>"], "SNAPSHOT_THEME_REQUIRED"],
    ] as [$badSnapshot, $expectedCode]) {
        try {
            themeBuilderPreviewSnapshotCreate($conn, $badSnapshot, 60);
            $validationOk = false;
        } catch (InvalidArgumentException $error) {
            if ($error->getMessage() !== $expectedCode) {
                $validationOk = false;
            }
        }
    }
    check("creation rejects unsupported page/audience/empty/theme", $validationOk, $failures);

    /* ----------------------------------------------------------------
     * 4. Immutability: a later draft change cannot alter the snapshot.
     * ---------------------------------------------------------------- */
    $immutableToken = fixtureCreate($conn, [
        "theme" => $theme,
        "page" => "dashboard",
        "audience" => "auth",
        "html" => "<html><body><p>IMMUTABLE_FIXTURE_MARKER</p></body></html>",
    ], 300, $createdHashes);
    // Simulate any later draft edit: an unrelated fixture row changes
    // (page "refill" has no seed row, so the unique key stays free).
    $conn->exec(
        "INSERT INTO theme_layouts
            (theme_name, page_slug, layout_json, layout_html, layout_css, checksum, validation_json, status, updated_at)
         VALUES
            ('" . $theme . "', 'refill', '{\"bld-schema-version\":7}', NULL, '', 'fixture-check', NULL, 'draft', NOW())",
    );
    $lastId = (int) $conn->lastInsertId();
    $found = themeBuilderPreviewSnapshotFind($conn, $immutableToken);
    check(
        "snapshot HTML is byte-identical after later edits",
        is_array($found) && $found["document_html"] === "<html><body><p>IMMUTABLE_FIXTURE_MARKER</p></body></html>",
        $failures,
    );
    $conn->exec("DELETE FROM theme_layouts WHERE id = " . $lastId);

    /* ----------------------------------------------------------------
     * 5. Retention cap keeps at most 20 snapshots per theme.
     * ---------------------------------------------------------------- */
    $firstToken = $token;
    for ($index = 0; $index < 22; $index++) {
        fixtureCreate($conn, [
            "theme" => $theme,
            "page" => "faq",
            "audience" => "guest",
            "html" => "<p>cap fixture " . $index . "</p>",
        ], 300, $createdHashes);
    }
    $countStmt = $conn->prepare(
        "SELECT COUNT(*) FROM theme_builder_preview_snapshots WHERE theme_name = :theme",
    );
    $countStmt->execute(["theme" => $theme]);
    $themeCount = (int) $countStmt->fetchColumn();
    check("retention cap holds at 20 per theme", $themeCount <= 20, $failures);
    check(
        "oldest snapshot beyond the cap was trimmed",
        themeBuilderPreviewSnapshotFind($conn, $firstToken) === null,
        $failures,
    );

    /* ----------------------------------------------------------------
     * 6. Missing table and transaction rollback (stub connection).
     * ---------------------------------------------------------------- */
    $stub = new class {
        public bool $rolledBack = false;
        public function beginTransaction(): bool
        {
            return true;
        }
        public function inTransaction(): bool
        {
            return true;
        }
        public function rollBack(): bool
        {
            $this->rolledBack = true;
            return true;
        }
        public function exec(string $sql): int
        {
            return 0;
        }
        public function prepare(string $sql, array $options = []): PDOStatement|false
        {
            throw new PDOException("Base table or view not found");
        }
    };
    $missingTableThrew = false;
    try {
        themeBuilderPreviewSnapshotCreate($stub, [
            "theme" => $theme,
            "page" => "faq",
            "audience" => "guest",
            "html" => "<p>stub</p>",
        ], 60);
    } catch (PDOException $error) {
        $missingTableThrew = true;
    }
    check("missing table surfaces a PDOException", $missingTableThrew, $failures);
    check("failed creation rolls the transaction back", $stub->rolledBack, $failures);
} finally {
    // Cleanup only rows this suite created.
    foreach ($createdHashes as $hash) {
        try {
            $delete = $conn->prepare(
                "DELETE FROM theme_builder_preview_snapshots WHERE token_hash = :hash",
            );
            $delete->execute(["hash" => $hash]);
        } catch (Throwable $error) {
            // Cleanup is best effort; leftover fixture rows stay attributable
            // to this suite's recorded hashes.
        }
    }
    if ($expiredHash !== null) {
        try {
            $delete = $conn->prepare(
                "DELETE FROM theme_builder_preview_snapshots WHERE token_hash = :hash",
            );
            $delete->execute(["hash" => $expiredHash]);
        } catch (Throwable $error) {
        }
    }
}

/* ------------------------------------------------------------------
 * 7. Endpoint-level checks on the dedicated fixture app.
 * ------------------------------------------------------------------ */
$fixtureBase = (string) (getenv("THEME_BUILDER_FIXTURE_BASE_URL") ?: "");
$fixtureCookie = (string) (getenv("THEME_BUILDER_FIXTURE_COOKIE") ?: "");
$fixtureCsrf = (string) (getenv("THEME_BUILDER_FIXTURE_CSRF") ?: "");

if ($fixtureBase === "" || $fixtureCookie === "" || $fixtureCsrf === "") {
    if ($releaseRequired) {
        fwrite(
            STDERR,
            "FAIL: THEME_BUILDER_FIXTURE_BASE_URL/COOKIE/CSRF are required in release mode." . PHP_EOL,
        );
        exit(1);
    }
    echo "SKIP preview_snapshot_test endpoint checks: set THEME_BUILDER_FIXTURE_BASE_URL, THEME_BUILDER_FIXTURE_COOKIE and THEME_BUILDER_FIXTURE_CSRF." . PHP_EOL;
} else {
    function httpRequest(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $context = stream_context_create([
            "http" => [
                "method" => $method,
                "header" => implode("\r\n", $headers),
                "content" => $body ?? "",
                "ignore_errors" => true,
                "timeout" => 20,
            ],
        ]);
        $responseBody = file_get_contents($url, false, $context);
        $statusLine = $http_response_header[0] ?? "";
        preg_match('/\s(\d{3})\s/', $statusLine, $matches);
        return [
            "status" => (int) ($matches[1] ?? 0),
            "headers" => $http_response_header ?? [],
            "body" => $responseBody === false ? "" : $responseBody,
        ];
    }

    $themeSlug = urlencode($theme);
    $createResponse = httpRequest(
        "POST",
        $fixtureBase . "/admin/appearance/themes/" . $themeSlug . "/builder/preview-link?page=services",
        [
            "Content-Type: application/json",
            "X-CSRF-Token: " . $fixtureCsrf,
            "Cookie: " . $fixtureCookie,
        ],
        json_encode(["page" => "services", "audience" => "guest"]),
    );
    $createBody = json_decode($createResponse["body"], true);
    $createdToken = is_array($createBody) ? (string) ($createBody["token"] ?? "") : "";

    check(
        "fixture app creates a services/guest snapshot",
        $createResponse["status"] === 200 && (bool) preg_match('/^[a-f0-9]{48}$/', $createdToken),
        $failures,
    );

    if ($createdToken !== "") {
        $previewUrl = $fixtureBase . "/?bld_preview=" . rawurlencode($createdToken);
        $getResponse = httpRequest("GET", $previewUrl);
        check("snapshot URL returns 200 without cookies", $getResponse["status"] === 200, $failures);

        $csp = "";
        foreach ($getResponse["headers"] as $header) {
            if (stripos($header, "Content-Security-Policy:") === 0) {
                $csp = $header;
            }
        }
        check(
            "CSP locks script/form/connect to none",
            $csp !== "" &&
                stripos($csp, "script-src 'none'") !== false &&
                stripos($csp, "form-action 'none'") !== false &&
                stripos($csp, "connect-src 'none'") !== false,
            $failures,
        );

        $html = $getResponse["body"];
        check(
            "document carries no scripts or event attributes",
            stripos($html, "<script") === false &&
                !preg_match('/\son[a-z]+\s*=/i', $html),
            $failures,
        );
        // Controls may exist but must be neutralized: every control is
        // disabled and no link keeps an href destination.
        $hasEnabledControl = false;
        if (preg_match_all('/<(input|select|textarea|button)\b[^>]*>/i', $html, $controlTags)) {
            foreach ($controlTags[0] as $controlTag) {
                if (!preg_match('/\bdisabled\b/i', $controlTag)) {
                    $hasEnabledControl = true;
                    break;
                }
            }
        }
        $hasNavHref = (bool) preg_match('/<(a|area)\b[^>]*\bhref\s*=/i', $html);
        check(
            "document has no enabled form controls or href navigation",
            !$hasEnabledControl && !$hasNavHref,
            $failures,
        );

        $headResponse = httpRequest("HEAD", $previewUrl);
        check("HEAD returns same status with an empty body", $headResponse["status"] === 200 && trim($headResponse["body"]) === "", $failures);

        $rowCounts = function () use ($conn): array {
            $counts = [];
            foreach (["orders", "tickets"] as $table) {
                try {
                    $counts[$table] = (int) $conn->query("SELECT COUNT(*) FROM " . $table)->fetchColumn();
                } catch (Throwable $error) {
                    $counts[$table] = -1;
                }
            }
            return $counts;
        };
        $countsBefore = $rowCounts();
        $postResponse = httpRequest(
            "POST",
            $previewUrl,
            ["Content-Type: application/x-www-form-urlencoded"],
            "action=create&amount=1",
        );
        check("POST to a snapshot URL is method-not-allowed", $postResponse["status"] === 405, $failures);
        $countsAfter = $rowCounts();
        check("no order/ticket rows were created by the snapshot URL", $countsBefore === $countsAfter, $failures);

        // Immutability over HTTP: change the fixture draft, snapshot body must not move.
        $conn->exec(
            "UPDATE theme_layouts SET updated_at = NOW()
             WHERE theme_name = '" . $theme . "' AND page_slug = 'services'",
        );
        $secondGet = httpRequest("GET", $previewUrl);
        check("snapshot body is byte-identical after fixture edits", $secondGet["body"] === $html, $failures);

        // The preview token on a normal public route must never show draft-only content.
        $normalRoute = httpRequest(
            "GET",
            $fixtureBase . "/services?bld_preview=" . rawurlencode($createdToken),
            ["Cookie: bld_preview=" . $createdToken],
        );
        check(
            "normal route shows only the published version",
            $normalRoute["status"] === 200 &&
                stripos($normalRoute["body"], "FIXTURE_DRAFT_MARKER") === false,
            $failures,
        );
    }
}

if ($failures) {
    fwrite(STDERR, count($failures) . " check(s) failed." . PHP_EOL);
    exit(1);
}
echo "preview_snapshot_test: all checks passed." . PHP_EOL;
