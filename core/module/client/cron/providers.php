<?php
require_once "smmapi.php";

header("Content-Type: text/plain");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "HEAD") {
    echo "OK\n";
    exit();
}

/* ---------- load config: your config RETURNS an array ---------- */
$cfgPath = __DIR__ . "/../../../../int/config.php";
if (!is_file($cfgPath)) {
    http_response_code(500);
    exit("Config not found at: " . $cfgPath);
}
$main_config = include $cfgPath;
if (!is_array($main_config)) {
    http_response_code(500);
    exit("Config did not return an array.");
}
if (empty($main_config["cron_secret_key"])) {
    http_response_code(500);
    exit("cron_secret_key missing in config.");
}
if (
    empty($main_config["db"]) ||
    empty($main_config["db"]["host"]) ||
    empty($main_config["db"]["name"]) ||
    !isset($main_config["db"]["user"]) ||
    !array_key_exists("pass", $main_config["db"])
) {
    http_response_code(500);
    exit("DB config incomplete in config.");
}

/* ---------- key check ---------- */
if (empty($_GET["key"]) || $_GET["key"] !== $main_config["cron_secret_key"]) {
    http_response_code(401);
    exit("Unauthorized access");
}

/* ---------- DB connect ---------- */
try {
    $db = $main_config["db"];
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
    exit("Database connection failed.");
}

/* ------------------ fast acknowledge (cron-job.org sees OK quickly) ------------------ */
echo "OK\n";
if (function_exists("fastcgi_finish_request")) {
    // end HTTP response; script can continue safely
    fastcgi_finish_request();
} else {
    @ob_flush();
    @flush();
}

// Initialize logging
require_once __DIR__ . "/../../../../core/lib/autoload.php";
require_once __DIR__ . "/../../../../int/classes/otp.php";
Logger::init(["enabled" => true, "log_level" => "DEBUG"]);
Logger::cron("Starting providers");

require_once __DIR__ . "/cron_lock.php";
$cronLock = new CronLock(basename(__FILE__));
if (!$cronLock->acquire()) {
    exit();
}

/* ------------------ helpers ------------------ */
$smmapi = new SMMApi();

/** call SMM API with strict timeouts; always return array|null */
function smm_call_safe($smmapi, array $payload, string $url): ?array
{
    try {
        // If your SMMApi->action supports timeouts, set them there.
        // Otherwise, ensure inside SMMApi you use: CONNECTTIMEOUT 5, TIMEOUT 12, IPRESOLVE V4.
        $res = $smmapi->action($payload, $url);
        if ($res === false || $res === null) {
            return null;
        }
        if (is_string($res)) {
            $arr = json_decode($res, true);
            return json_last_error() === JSON_ERROR_NONE ? $arr : null;
        }
        if (is_object($res)) {
            $res = json_decode(json_encode($res), true);
        }
        if (is_array($res)) {
            return $res;
        }
        return null;
    } catch (Throwable $e) {
        return null;
    }
}

/* ------------------ batching (optional): ?batch=1/4  ------------------ */
$batchTotal = 1;
$batchIndex = 0;
if (!empty($_GET["batch"])) {
    // formats supported: "1/4" or "1-4"
    if (preg_match('~^(\d+)[/-](\d+)$~', $_GET["batch"], $m)) {
        $batchIndex = max(1, (int) $m[1]) - 1;
        $batchTotal = max(1, (int) $m[2]);
        if ($batchIndex >= $batchTotal) {
            $batchIndex = 0;
        }
    }
}

/* ------------------ provider set ------------------ */
$sql = "SELECT id, api_url, api_key, api_name, last_balance_check, min_balance, api_alert
        FROM service_api
        WHERE api_type = 1";
$providers = $conn->query($sql)->fetchAll();

/* settings (loaded early for balance threshold notifications) */
$settingsRow = $conn
    ->query(
        "SELECT * FROM settings WHERE id=1",
    )
    ->fetch();
global $settings;
$settings = $settingsRow;

/* S-RT-02: consume a queued manual sync request. Reset the flag BEFORE the sync
   work so a crash later in this run cannot leave the admin page "queued" forever.
   The normal catalogue loop below already runs on every 30-minute pass. */
if (isset($settingsRow["ser_sync_request"]) && (int) $settingsRow["ser_sync_request"] === 1) {
    try {
        $conn->prepare("UPDATE settings SET ser_sync_request=0 WHERE id=1")->execute();
        $settingsRow["ser_sync_request"] = 0;
        $settings["ser_sync_request"] = 0;
        Logger::cron("Manual provider sync request consumed");
    } catch (Throwable $e) {
        Logger::warn(
            "Could not reset settings.ser_sync_request",
            ["error" => $e->getMessage()],
            "cron",
        );
    }
}

/* split providers by batch to reduce per-run load */
if ($batchTotal > 1) {
    $providers = array_values(
        array_filter($providers, function ($p) use ($batchIndex, $batchTotal) {
            return (int) $p["id"] % $batchTotal === $batchIndex;
        }),
    );
}

/* limits */
$GLOBAL_SERVICE_LIMIT = 200; // total services to touch per run
$perProviderLimit = max(
    10,
    (int) ceil($GLOBAL_SERVICE_LIMIT / max(1, count($providers))),
);

/* ------------------ update balances (1 call/provider) ------------------ */
$updBal = $conn->prepare(
    "UPDATE service_api SET balance=:b, last_balance_check=:t, balance_error=NULL WHERE id=:id",
);
$updErr = $conn->prepare(
    "UPDATE service_api SET balance_error=:e WHERE id=:id",
);
$updAlertToSent = $conn->prepare(
    "UPDATE service_api SET api_alert = 1 WHERE id = :id AND api_alert = 2",
);
$updAlertEnable = $conn->prepare(
    "UPDATE service_api SET api_alert = 2 WHERE id = :id AND api_alert <> 2",
);

$alertEnabled = (int) ($settingsRow["alert_apibalance"] ?? 0) === 2;

foreach ($providers as $p) {
    $r = smm_call_safe(
        $smmapi,
        ["key" => $p["api_key"], "action" => "balance"],
        $p["api_url"],
    );
    $balance = $r["balance"] ?? null;
    if ($balance !== null && is_numeric($balance)) {
        $updBal->execute([
            "b" => $balance,
            "t" => date("Y-m-d H:i:s"),
            "id" => $p["id"],
        ]);

        // Verify low-balance threshold alert
        $balance = (float)$balance;
        $minBalance = (float)($p["min_balance"] ?? 0);
        if ($balance < $minBalance) {
            @file_put_contents(__DIR__ . "/../../../../logs/provider_alert_debug.log", date('[Y-m-d H:i:s]') . " PROVIDER-ALERT: provider={$p['api_name']} id={$p['id']} balance={$balance} < min={$minBalance} alert_enabled=" . ($alertEnabled ? 'YES' : 'NO') . " api_alert=" . ($p["api_alert"] ?? '?') . "\n", FILE_APPEND);
            if ($alertEnabled && (int)($p["api_alert"] ?? 2) === 2) {
                $updAlertToSent->execute(["id" => $p["id"]]);
                if ($updAlertToSent->rowCount() === 1) {
                    Logger::cron("Provider {$p['api_name']} has low balance: {$balance}");
                    @file_put_contents(__DIR__ . "/../../../../logs/provider_alert_debug.log", date('[Y-m-d H:i:s]') . " PROVIDER-ALERT: SENT alert for provider={$p['api_name']} balance={$balance}\n", FILE_APPEND);

                    $type = (int) ($settingsRow["alert_type"] ?? 0);
                    $sendMail = $type === 2 || $type === 3;
                    $sendSms = $type === 1 || $type === 3;

                    if (
                        $sendSms &&
                        function_exists("SMSUser") &&
                        !empty($settingsRow["admin_telephone"])
                    ) {
                        SMSUser(
                            $settingsRow["admin_telephone"],
                            "Provider '" .
                                $p["api_name"] .
                                "' balance is low: " .
                                $balance,
                        );
                    }
                    if (
                        $sendMail &&
                        function_exists("sendMail") &&
                        !empty($settingsRow["admin_mail"])
                    ) {
                        sendMail([
                            "subject" => "SMM Provider Low Balance Alert",
                            "body" => "Provider {$p['api_name']} balance is currently {$balance}, which is below threshold {$minBalance}.",
                            "mail" => $settingsRow["admin_mail"]
                        ]);
                    }
                }
            }
        } else {
            // Above limit -> re-enable future alerts if needed
            if ((int)($p["api_alert"] ?? 2) !== 2) {
                $updAlertEnable->execute(["id" => $p["id"]]);
            }
        }
    } else {
        $msg =
            "Balance failed for provider " .
            $p["id"] .
            " - " .
            $p["api_name"] .
            (isset($r["error"]) ? " | " . $r["error"] : "");
        try {
            $updErr->execute(["e" => substr($msg, 0, 255), "id" => $p["id"]]);
        } catch (Throwable $e) {
        }
    }
}

/* ------------------ prepare statements used in loop ------------------ */
$touchSvc = $conn->prepare(
    "UPDATE services SET provider_lastcheck=:now WHERE service_id=:sid",
);
// Fix: Update api_servicetype with actual type from provider, not hardcoded 2
$setActive = $conn->prepare(
    "UPDATE services SET api_servicetype=:type WHERE service_id=:sid",
);
$setPassive = $conn->prepare(
    "UPDATE services SET api_servicetype=1, service_type=CASE WHEN :sync=1 THEN 1 ELSE service_type END WHERE service_id=:sid",
);
$insAlert = $conn->prepare("
  INSERT INTO serviceapi_alert (service_id, serviceapi_alert, servicealert_date, servicealert_extra)
  VALUES (:sid, :msg, :dt, :extra)
");

/* settings (for optional service_type demotion) */
$serSync = (int) ($settingsRow["ser_sync"] ?? 0);

/* ------------------ group services by provider ------------------ */
$svcSql = "
  SELECT s.service_id, s.service_name, s.service_price, s.api_service, s.api_servicetype, s.api_detail, s.service_api,
         sa.api_url, sa.api_key
  FROM services s
  JOIN service_api sa ON sa.id = s.service_api
  WHERE s.service_api != 0
  ORDER BY s.provider_lastcheck ASC
  LIMIT :lim
";
$svcStmt = $conn->prepare($svcSql);
$svcStmt->bindValue(":lim", $GLOBAL_SERVICE_LIMIT, PDO::PARAM_INT);
$svcStmt->execute();
$services = $svcStmt->fetchAll();

$byProvider = [];
foreach ($services as $s) {
    $byProvider[$s["service_api"]][] = $s;
}

/* ------------------ main sync: 1 `/services` call per provider ------------------ */
$changes = 0;

foreach ($providers as $p) {
    if (empty($byProvider[$p["id"]])) {
        continue;
    }

    // fetch catalog once
    $catalog = smm_call_safe(
        $smmapi,
        ["key" => $p["api_key"], "action" => "services"],
        $p["api_url"],
    );
    if (!$catalog || !is_array($catalog)) {
        continue;
    }
    if (isset($catalog["service"])) {
        $catalog = [$catalog];
    }
    if (!isset($catalog[0])) {
        continue;
    }

    // normalize to set {service_id => row}
    $remote = [];
    foreach ($catalog as $row) {
        if (!is_array($row) && is_object($row)) {
            $row = json_decode(json_encode($row), true) ?: [];
        }
        if (!is_array($row)) {
            continue;
        }
        $rid = isset($row["service"]) ? (string) $row["service"] : null;
        if ($rid !== null) {
            $remote[$rid] = $row;
        }
    }

    // name index used by the service-ID renumber fallback below
    $remoteByName = [];
    foreach ($remote as $row) {
        $name = trim((string) ($row["name"] ?? ""));
        if ($name !== "") {
            $remoteByName[$name] = $row;
        }
    }

    $count = 0;
    foreach ($byProvider[$p["id"]] as $svc) {
        if ($count++ >= $perProviderLimit) {
            break;
        } // throttle per provider this run

        $now = date("Y-m-d H:i:s");
        $touchSvc->execute(["now" => $now, "sid" => $svc["service_id"]]);

        $apiId = (string) $svc["api_service"];
        $exists = isset($remote[$apiId]);

        // --- SERVICE ID CHANGE DETECTION: If not found by ID, try matching by name ---
        if (!$exists && isset($remoteByName)) {
            $svcName = trim($svc["service_name"] ?? "");
            $uniqueNameMatch =
                $svcName !== "" &&
                isset($remoteByName[$svcName]) &&
                count(
                    array_filter(
                        $remote,
                        static fn($candidate): bool => trim((string) ($candidate["name"] ?? "")) === $svcName,
                    ),
                ) === 1;
            if ($uniqueNameMatch) {
                $newId = $remoteByName[$svcName]["service"];
                // Update the mapping so the service stays active with the new ID
                $updMapping = $conn->prepare(
                    "UPDATE services SET api_service = :new_id, api_servicetype = 2 WHERE service_id = :id",
                );
                $updMapping->execute([
                    "new_id" => $newId,
                    "id" => $svc["service_id"],
                ]);
                $exists = true;
                $apiId = (string) $newId;
                $msg = "#{$svc["service_id"]} {$svc["service_name"]} Service ID changed from {$svc["api_service"]} to {$newId}. Auto-remapped.";
                $insAlert->execute([
                    "sid" => $svc["service_id"],
                    "msg" => $msg,
                    "dt" => $now,
                    "extra" => json_encode([
                        "old_id" => $svc["api_service"],
                        "new_id" => $newId,
                    ]),
                ]);
                $changes++;
                \file_put_contents(
                    __DIR__ . "/../../../../logs/cron_type_changes.log",
                    date("Y-m-d H:i:s") .
                        " - Service {$svc["service_id"]} ID remapped: {$svc["api_service"]} -> {$newId}\n",
                    FILE_APPEND,
                );
            }
        }

        // compare details only if exists remotely
        if ($exists) {
            $r = $remote[$apiId];

            // Determine type to save
            $providerType = $r["type"] ?? "Default";
            $saveType = $providerType; // Preserve original type

            // Only map 'Subscriptions' to our internal representation
            if ($providerType === "Subscriptions") {
                $saveType = "Subscription reselling";
            }

            // Update with preserved type
            $setActive->execute([
                "sid" => $svc["service_id"],
                "type" => $saveType,
            ]);

            // Log type changes for debugging
            if (
                $providerType !== "Default" &&
                $providerType !== $svc["api_servicetype"]
            ) {
                $logEntry =
                    date("Y-m-d H:i:s") .
                    " - Service {$svc["service_id"]} type changed: {$svc["api_servicetype"]} -> {$providerType}\n";
                @file_put_contents(
                    __DIR__ . "/../../../../logs/cron_type_changes.log",
                    $logEntry,
                    FILE_APPEND,
                );
            }

            $extras = json_decode($svc["api_detail"], true) ?: [];
            $oldProviderValues = $extras; // snapshot before auto-update

            // --- AUTO-UPDATE api_detail with latest provider data ---
            $detailChanged = false;
            foreach (["rate", "min", "max"] as $k) {
                if (isset($r[$k])) {
                    $old = $extras[$k] ?? null;
                    $new = $r[$k];
                    $extras[$k] = $new; // always update to latest
                    if ($old !== null && (string) $old !== (string) $new) {
                        $detailChanged = true;
                    }
                }
            }
            // Write updated api_detail back to DB
            if ($detailChanged) {
                $newApiDetail = json_encode($extras, JSON_UNESCAPED_UNICODE);
                $updDetail = $conn->prepare(
                    "UPDATE services SET api_detail = :detail WHERE service_id = :id",
                );
                $updDetail->execute([
                    "detail" => $newApiDetail,
                    "id" => $svc["service_id"],
                ]);
            }

            // rate/min/max change alerts (only if actually changed from previous value)
            $checks = [
                "rate" => ["label" => "price"],
                "min" => ["label" => "minimum amount"],
                "max" => ["label" => "maximum amount"],
            ];
            foreach ($checks as $k => $meta) {
                if (isset($r[$k])) {
                    $old = $oldProviderValues[$k] ?? null;
                    $new = $r[$k];
                    if ($old !== null && (string) $old !== (string) $new) {
                        $msg = "#{$svc["service_id"]} {$svc["service_name"]} The service {$meta["label"]} has been changed.";
                        $insAlert->execute([
                            "sid" => $svc["service_id"],
                            "msg" => $msg,
                            "dt" => $now,
                            "extra" => json_encode([
                                "old" => $old,
                                "new" => $new,
                            ]),
                        ]);
                        $changes++;

                        // --- LOSS DETECTION: Check if selling price is below provider cost ---
                        if ($k === "rate") {
                            $providerRate = (float) $new;
                            $sellingPrice =
                                (float) ($svc["service_price"] ?? 0);
                            if (
                                $sellingPrice > 0 &&
                                $sellingPrice < $providerRate
                            ) {
                                $lossMsg = "#{$svc["service_id"]} {$svc["service_name"]} SELLING AT A LOSS! Provider rate: \${$providerRate}, Selling price: \${$sellingPrice}";
                                $insAlert->execute([
                                    "sid" => $svc["service_id"],
                                    "msg" => $lossMsg,
                                    "dt" => $now,
                                    "extra" => json_encode([
                                        "provider_rate" => $providerRate,
                                        "selling_price" => $sellingPrice,
                                        "loss" => $sellingPrice - $providerRate,
                                    ]),
                                ]);
                                $changes++;
                            }
                        }
                    }
                }
            }
        } else {
            // not found remotely (even after name-based fallback) -> deactivate once
            if ((int) ($svc["api_servicetype"] ?? 0) !== 1) {
                $setPassive->execute([
                    "sid" => $svc["service_id"],
                    "sync" => $serSync,
                ]);
                $msg = "#{$svc["service_id"]} {$svc["service_name"]} Removed by the service provider.";
                $insAlert->execute([
                    "sid" => $svc["service_id"],
                    "msg" => $msg,
                    "dt" => $now,
                    "extra" => json_encode([
                        "old" => "Active on Provider",
                        "new" => "Passive at Provider",
                    ]),
                ]);
                $changes++;
            }
        }
    }
}

/* ------------------ optional: alerts (kept minimal) ------------------ */
if (
    !empty($settingsRow["alert_serviceapialert"]) &&
    (int) $settingsRow["alert_serviceapialert"] === 2 &&
    $changes
) {
    // 3=both,2=email,1=sms
    $type = (int) ($settingsRow["alert_type"] ?? 0);
    if ($type === 1 || $type === 3) {
        if (
            function_exists("SMSUser") &&
            !empty($settingsRow["admin_telephone"])
        ) {
            @SMSUser(
                $settingsRow["admin_telephone"],
                "One or more provider services changed. Please review the Services page.",
            );
        }
    }
    if ($type === 2 || $type === 3) {
        if (function_exists("sendMail") && !empty($settingsRow["admin_mail"])) {
            @sendMail([
                "subject" => "Provider Services Updated",
                "body" =>
                    "One or more services have changed at the upstream provider (pricing, limits, or status). Please review the Services page to confirm settings.",
                "mail" => $settingsRow["admin_mail"],
            ]);
        }
    }
}

Logger::cron("Providers sync completed", [
    "providers" => count($providers),
    "changes" => $changes,
]);
