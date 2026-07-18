<?php
require_once "smmapi.php";

/* ---------- 1) Load config robustly ---------- */
$cfgPath = __DIR__ . "/../../../../int/config.php";
$loaded = @include $cfgPath; // capture return value if present

$cron_secret = null;
$db_config = null;

if (is_array($loaded)) {
    // config.php returns an array
    $cron_secret = $loaded["cron_secret_key"] ?? null;
    $db_config = $loaded["db"] ?? null;
} else {
    // legacy style: config defines $settings (or DB_* constants)
    if (isset($settings) && is_array($settings)) {
        $cron_secret = $settings["cron_secret_key"] ?? null;
        $db_config = $settings["db"] ?? null;
    }
    if (!$db_config) {
        $db_config = [
            "host" => defined("DB_HOST") ? DB_HOST : "localhost",
            "name" => defined("DB_NAME") ? DB_NAME : "",
            "user" => defined("DB_USER") ? DB_USER : "",
            "pass" => defined("DB_PASS") ? DB_PASS : "",
            "charset" => "utf8mb4",
        ];
    }
}

if (empty($_GET["key"]) || $_GET["key"] !== $cron_secret) {
    http_response_code(401);
    exit("Unauthorized access");
}

/* ---------- 2) DB connect ---------- */
try {
    $dsn =
        "mysql:host={$db_config["host"]};dbname={$db_config["name"]};charset=" .
        ($db_config["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db_config["user"], $db_config["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    error_log("sync.php DB connect failed: " . $e->getMessage());
    http_response_code(500);
    exit(1);
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/debug.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting sync");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

/* ---------- 3) Helpers ---------- */
$smmapi = new SMMApi();

/** Normalize mixed array/object responses */
function val($src, $key, $default = null)
{
    if (is_array($src)) {
        return $src[$key] ?? $default;
    }
    if (is_object($src)) {
        return $src->$key ?? $default;
    }
    return $default;
}

/**
 * Wrapper around SMMApi->action with timeouts + error handling.
 * If your SMMApi already supports timeouts, set them there; otherwise,
 * catch/skip slow providers here.
 */
function smm_call_safe($smmapi, array $payload, string $url)
{
    try {
        // If your SMMApi has a way to set timeouts, do it there.
        // Otherwise ensure its curl has: CONNECTTIMEOUT 5, TIMEOUT 12, IPRESOLVE V4.
        $res = $smmapi->action($payload, $url);
        // Auto-decode to array
        if (is_string($res)) {
            $decoded = json_decode($res, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        if (is_object($res)) {
            $res = json_decode(json_encode($res), true);
        }
        return is_array($res) ? $res : null;
    } catch (Throwable $e) {
        error_log(
            "SMM API call failed (" .
                ($payload["action"] ?? "") .
                "): " .
                $e->getMessage(),
        );
        return null;
    }
}

/* ---------- 4) Update provider balances (1 call per provider) ---------- */
$providers = $conn
    ->query("SELECT id, api_url, api_key FROM service_api WHERE api_type = 1")
    ->fetchAll();

foreach ($providers as $p) {
    $r = smm_call_safe(
        $smmapi,
        ["key" => $p["api_key"], "action" => "balance"],
        $p["api_url"],
    );
    $balance = is_array($r) ? $r["balance"] ?? null : val($r, "balance", null);
    if ($balance !== null && is_numeric($balance)) {
        $stmt = $conn->prepare(
            "UPDATE service_api SET balance=:b, last_balance_check=:t WHERE id=:id",
        );
        $stmt->execute([
            "b" => $balance,
            "t" => date("Y-m-d H:i:s"),
            "id" => $p["id"],
        ]);
    }
}

/* ---------- 5) Fetch services in batches & group by provider ---------- */
$services = $conn
    ->query(
        "
    SELECT s.service_id, s.api_service, s.api_servicetype, s.service_api, sa.api_key, sa.api_url
    FROM services s
    JOIN service_api sa ON sa.id = s.service_api
    WHERE s.service_api != 0
    ORDER BY s.sync_lastcheck ASC
    LIMIT 200
",
    )
    ->fetchAll();

$byProvider = [];
foreach ($services as $s) {
    $byProvider[$s["service_api"]][] = $s;
}

/* ---------- 6) For each provider, call /services ONCE, then check all its local services ---------- */
foreach ($byProvider as $providerId => $list) {
    // Use the first item to get key/url (all in same provider)
    $first = $list[0];
    $catalog = smm_call_safe(
        $smmapi,
        ["key" => $first["api_key"], "action" => "services"],
        $first["api_url"],
    );
    if (!is_array($catalog) || empty($catalog)) {
        // provider unavailable or invalid response; skip this provider this run
        continue;
    }

    // Build a fast lookup set of provider service IDs
    $remoteIds = [];
    foreach ($catalog as $row) {
        $id = is_array($row)
            ? $row["service"] ?? null
            : val($row, "service", null);
        if ($id !== null) {
            $remoteIds[(string) $id] = true;
        }
    }

    // Now walk local services for this provider
    $upd = $conn->prepare(
        "UPDATE services SET api_servicetype = 1, service_type = 1, sync_lastcheck=:now WHERE service_id=:id",
    );
    $touch = $conn->prepare(
        "UPDATE services SET sync_lastcheck=:now WHERE service_id=:id",
    );

    foreach ($list as $svc) {
        $inCatalog = isset($remoteIds[(string) $svc["api_service"]]);
        // Always update the last check time
        $touch->execute([
            "now" => date("Y-m-d H:i:s"),
            "id" => $svc["service_id"],
        ]);

        // If the service was previously active (2) and is not in the provider’s catalog, deactivate it (1)
        if (!$inCatalog && (int) $svc["api_servicetype"] === 2) {
            $upd->execute([
                "now" => date("Y-m-d H:i:s"),
                "id" => $svc["service_id"],
            ]);
        }
    }
}

/* ---------- 7) Finish quickly ---------- */
echo "OK";

Logger::cron("Sync completed", [
    "providers_checked" => count($providers),
    "services_touched" => count($services),
]);
