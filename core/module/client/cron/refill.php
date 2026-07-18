<?php
// /core/module/client/cron/refill.php
header("Content-Type: text/plain");

require_once __DIR__ . "/smmapi.php";

/* ---------- load config ---------- */
$cfgPath = __DIR__ . "/../../../../int/config.php";
$cfg = include $cfgPath; // must return array like ['db'=>..., 'cron_secret_key'=>...]
if (!is_array($cfg) || empty($cfg["db"])) {
    http_response_code(500);
    exit("Config invalid");
}

/* ---------- key check ---------- */
if (empty($_GET["key"]) || $_GET["key"] !== ($cfg["cron_secret_key"] ?? null)) {
    http_response_code(401);
    exit("Unauthorized access");
}

/* ---------- DB connect ---------- */
$db = $cfg["db"];
try {
    $dsn =
        "mysql:host={$db["host"]};dbname={$db["name"]};charset=" .
        ($db["charset"] ?? "utf8mb4");
    $conn = new PDO($dsn, $db["user"], $db["pass"], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit("DB error");
}

/* ---------- fast ACK so cron-job.org returns immediately ---------- */
echo "OK\n";
if (function_exists("fastcgi_finish_request")) {
    fastcgi_finish_request();
} else {
    @ob_flush();
    @flush();
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/debug.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting refill");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

/* ---------- knobs ---------- */
$BATCH_LIMIT = max(1, min(100, (int) ($_GET["limit"] ?? 30))); // ?limit=... if you want
$HARD_RUNTIME = 12; // stop early if long
$deadline = microtime(true) + $HARD_RUNTIME;

/* ---------- SMM API (ensure timeouts set inside SMMApi) ---------- */
$smmapi = new SMMApi();

/* ---------- fetch a small batch due for check ----------

We join everything up front to avoid per-row queries.
We claim individual refill_status rows to prevent starvation
when multiple refills share the same parent order.
------------------------------------------------------------------- */
$sql = "
  SELECT
    rs.id AS refill_row_id,
    rs.order_id,
    rs.refill_apiid,
    rs.refill_status AS current_refill_status,
    o.last_check,
    sa.api_url,
    sa.api_key
  FROM refill_status rs
  JOIN orders      o  ON o.order_id   = rs.order_id
  JOIN service_api sa ON sa.id        = o.order_api
  WHERE LOWER(rs.refill_status) IN ('pending', 'refilling', 'inprogress')
    AND rs.refill_apiid IS NOT NULL
    AND rs.refill_apiid > 0
  ORDER BY COALESCE(rs.status_updated, rs.creation_date) ASC
  LIMIT :lim
";
$list = $conn->prepare($sql);
$list->bindValue(":lim", $BATCH_LIMIT, PDO::PARAM_INT);
$list->execute();
$rows = $list->fetchAll();
if (!$rows) {
    exit();
}

/* ---------- prepared statements we'll reuse ---------- */
$claimRefill = $conn->prepare("
  UPDATE refill_status
     SET status_updated = NOW()
   WHERE id = :refill_row_id
     AND (status_updated IS NULL OR status_updated < (NOW() - INTERVAL 5 SECOND))
");
$updRefill = $conn->prepare("
  UPDATE refill_status
     SET refill_status = :status,
         status_updated = NOW()
   WHERE id = :refill_row_id
");

/* ---------- simple status normalizer ---------- */
function normalize_refill_status($raw)
{
    if (!$raw) {
        return "Refilling";
    }
    $raw = strtolower(trim($raw));
    // strip vendor prefix if present
    $raw = preg_replace("~^tasks\.status\.~", "", $raw);
    if (in_array($raw, ["completed", "complete", "done", "success"], true)) {
        return "Completed";
    }
    if (
        in_array(
            $raw,
            ["refilling", "processing", "inprogress", "pending"],
            true,
        )
    ) {
        return "Refilling";
    }
    if (in_array($raw, ["failed", "error", "canceled", "cancel"], true)) {
        return ucfirst($raw);
    }
    return ucfirst($raw); // default: first-letter upper
}

/* ---------- main loop ---------- */
foreach ($rows as $row) {
    if (microtime(true) > $deadline) {
        break;
    }

    $orderId = (int) $row["order_id"];
    $refillId = $row["refill_apiid"];
    $apiKey = $row["api_key"];
    $apiUrl = $row["api_url"];

    // cheap concurrency guard: claim the individual refill row, not the parent order
    if (
        !$claimRefill->execute(["refill_row_id" => (int) $row["refill_row_id"]]) ||
        $claimRefill->rowCount() === 0
    ) {
        continue;
    }

    // call provider
    $providerStatus = null;
    try {
        $resp = $smmapi->action(
            [
                "key" => $apiKey,
                "action" => "refill_status",
                "refill" => $refillId,
            ],
            $apiUrl,
        );
        if (is_object($resp)) {
            $resp = json_decode(json_encode($resp), true);
        }
        if (is_array($resp)) {
            $providerStatus = $resp["status"] ?? null;
        }
    } catch (Throwable $e) {
        // keep current status; will retry next run
        continue;
    }

    $new = normalize_refill_status($providerStatus);
    if ($new !== $row["current_refill_status"]) {
        $updRefill->execute([
            "status" => $new,
            "refill_row_id" => (int) $row["refill_row_id"],
        ]);
    }
}

Logger::cron("Refill completed", ["orders_checked" => count($rows)]);
