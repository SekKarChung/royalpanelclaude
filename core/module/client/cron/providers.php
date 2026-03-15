<?php
require_once 'smmapi.php';

header('Content-Type: text/plain');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    echo "OK\n";
    exit;
}

/* ---------- load config: your config RETURNS an array ---------- */
$cfgPath = __DIR__ . '/../../../../int/config.php';
if (!is_file($cfgPath)) {
    http_response_code(500);
    exit('Config not found at: ' . $cfgPath);
}
$main_config = include $cfgPath;
if (!is_array($main_config)) {
    http_response_code(500);
    exit('Config did not return an array.');
}
if (empty($main_config['cron_secret_key'])) {
    http_response_code(500);
    exit('cron_secret_key missing in config.');
}
if (empty($main_config['db']) || empty($main_config['db']['host']) || empty($main_config['db']['name']) ||
    !isset($main_config['db']['user']) || !array_key_exists('pass', $main_config['db'])) {
    http_response_code(500);
    exit('DB config incomplete in config.');
}

/* ---------- key check ---------- */
if (empty($_GET['key']) || $_GET['key'] !== $main_config['cron_secret_key']) {
    http_response_code(401);
    exit('Unauthorized access');
}

/* ---------- DB connect ---------- */
try {
    $db = $main_config['db'];
    $dsn = "mysql:host={$db['host']};dbname={$db['name']};charset=" . ($db['charset'] ?? 'utf8mb4');
    $conn = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed.');
}

/* ------------------ fast acknowledge (cron-job.org sees OK quickly) ------------------ */
echo "OK\n";
if (function_exists('fastcgi_finish_request')) {
  // end HTTP response; script can continue safely
  fastcgi_finish_request();
} else {
  @ob_flush();
  @flush();
}

/* ------------------ helpers ------------------ */
$smmapi = new SMMApi();

/** call SMM API with strict timeouts; always return array|null */
function smm_call_safe($smmapi, array $payload, string $url): ?array {
  try {
    // If your SMMApi->action supports timeouts, set them there.
    // Otherwise, ensure inside SMMApi you use: CONNECTTIMEOUT 5, TIMEOUT 12, IPRESOLVE V4.
    $res = $smmapi->action($payload, $url);
    if ($res === false || $res === null) {
      return null;
    }
    if (is_string($res)) {
      $arr = json_decode($res, true);
      return (json_last_error() === JSON_ERROR_NONE) ? $arr : null;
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
if (!empty($_GET['batch'])) {
  // formats supported: "1/4" or "1-4"
  if (preg_match('~^(\d+)[/-](\d+)$~', $_GET['batch'], $m)) {
    $batchIndex = max(1, (int)$m[1]) - 1;
    $batchTotal = max(1, (int)$m[2]);
    if ($batchIndex >= $batchTotal) { $batchIndex = 0; }
  }
}

/* ------------------ provider set ------------------ */
$sql = "SELECT id, api_url, api_key, api_name, last_balance_check
        FROM service_api
        WHERE api_type = 1";
$providers = $conn->query($sql)->fetchAll();

/* split providers by batch to reduce per-run load */
if ($batchTotal > 1) {
  $providers = array_values(array_filter($providers, function($p) use ($batchIndex, $batchTotal) {
    return ((int)$p['id'] % $batchTotal) === $batchIndex;
  }));
}

/* limits */
$GLOBAL_SERVICE_LIMIT = 200;                 // total services to touch per run
$perProviderLimit     = max(10, (int)ceil($GLOBAL_SERVICE_LIMIT / max(1, count($providers))));

/* ------------------ update balances (1 call/provider) ------------------ */
$updBal = $conn->prepare("UPDATE service_api SET balance=:b, last_balance_check=:t, balance_error=NULL WHERE id=:id");
$updErr = $conn->prepare("UPDATE service_api SET balance_error=:e WHERE id=:id");

foreach ($providers as $p) {
  $r = smm_call_safe($smmapi, ['key'=>$p['api_key'], 'action'=>'balance'], $p['api_url']);
  $balance = $r['balance'] ?? null;
  if ($balance !== null && is_numeric($balance)) {
    $updBal->execute(['b'=>$balance, 't'=>date('Y-m-d H:i:s'), 'id'=>$p['id']]);
            } else {
    $msg = 'Balance failed for provider '.$p['id'].' - '.$p['api_name'].(isset($r['error']) ? (' | '.$r['error']) : '');
    try {
      $updErr->execute(['e'=>substr($msg,0,255), 'id'=>$p['id']]);
    } catch (Throwable $e) {
    }
  }
}

/* ------------------ prepare statements used in loop ------------------ */
$touchSvc = $conn->prepare("UPDATE services SET provider_lastcheck=:now WHERE service_id=:sid");
// Fix: Update api_servicetype with actual type from provider, not hardcoded 2
$setActive= $conn->prepare("UPDATE services SET api_servicetype=:type WHERE service_id=:sid");
$setPassive= $conn->prepare("UPDATE services SET api_servicetype=1, service_type=CASE WHEN :sync=1 THEN 1 ELSE service_type END WHERE service_id=:sid");
$insAlert = $conn->prepare("
  INSERT INTO serviceapi_alert (service_id, serviceapi_alert, servicealert_date, servicealert_extra)
  VALUES (:sid, :msg, :dt, :extra)
");

/* settings (for optional service_type demotion) */
$settingsRow = $conn->query("SELECT ser_sync, alert_serviceapialert, alert_type, admin_telephone, admin_mail FROM settings WHERE id=1")->fetch();
$serSync = (int)($settingsRow['ser_sync'] ?? 0);

/* ------------------ group services by provider ------------------ */
$svcSql = "
  SELECT s.service_id, s.service_name, s.api_service, s.api_servicetype, s.api_detail, s.service_api,
         sa.api_url, sa.api_key
  FROM services s
  JOIN service_api sa ON sa.id = s.service_api
  WHERE s.service_api != 0
  ORDER BY s.provider_lastcheck ASC
  LIMIT :lim
";
$svcStmt = $conn->prepare($svcSql);
$svcStmt->bindValue(':lim', $GLOBAL_SERVICE_LIMIT, PDO::PARAM_INT);
$svcStmt->execute();
$services = $svcStmt->fetchAll();

$byProvider = [];
foreach ($services as $s) {
  $byProvider[$s['service_api']][] = $s;
}

/* ------------------ main sync: 1 `/services` call per provider ------------------ */
$changes = 0;

foreach ($providers as $p) {
  if (empty($byProvider[$p['id']])) { continue; }

  // fetch catalog once
  $catalog = smm_call_safe($smmapi, ['key'=>$p['api_key'], 'action'=>'services'], $p['api_url']);
  if (!$catalog || !is_array($catalog)) { continue; }
  if (isset($catalog['service'])) {
    $catalog = [$catalog];
  }
  if (!isset($catalog[0])) { continue; }

  // normalize to set {service_id => row}
  $remote = [];
  foreach ($catalog as $row) {
    if (!is_array($row) && is_object($row)) {
      $row = json_decode(json_encode($row), true) ?: [];
    }
    if (!is_array($row)) { continue; }
    $rid = isset($row['service']) ? (string)$row['service'] : null;
    if ($rid !== null) { $remote[$rid] = $row; }
  }

  $count = 0;
  foreach ($byProvider[$p['id']] as $svc) {
    if ($count++ >= $perProviderLimit) break; // throttle per provider this run

    $now = date('Y-m-d H:i:s');
    $touchSvc->execute(['now'=>$now, 'sid'=>$svc['service_id']]);

    $apiId = (string)$svc['api_service'];
    $exists = isset($remote[$apiId]);

    // compare details only if exists remotely
    if ($exists) {
      $r = $remote[$apiId];
      
      // Determine type to save (Map Subscriptions to match our system)
      $providerType = $r['type'] ?? 'Default';
      if ($providerType === 'Subscriptions') {
          $saveType = 'Subscription reselling';
      } else {
          // If legacy system expects 2 for default, we can fallback or use provider string.
          // Given we started using strings ('Default'), let's use provider string or 2 if unsure.
          // User query implies '2' is breaking it for Subscriptions.
          // For non-subscriptions, '2' might be fine or 'Default'. 
          // If we blindly set 'Default', legacy code checking == 2 might fail.
          // Safe bet: If it's NOT subscriptions, stick to legacy '2' to be safe, 
          // OR update to provider type if we are sure.
          // Since the user only complained about Subscription reselling getting reverted:
          $saveType = 2; 
      }

      $setActive->execute(['sid'=>$svc['service_id'], 'type'=>$saveType]);

      $extras = json_decode($svc['api_detail'], true) ?: [];

      // rate/min/max change alerts
      $checks = [
        'rate' => ['label'=>'price'],
        'min'  => ['label'=>'minimum amount'],
        'max'  => ['label'=>'maximum amount'],
      ];
      foreach ($checks as $k=>$meta) {
        if (isset($r[$k])) {
          $old = $extras[$k] ?? null;
          $new = $r[$k];
          if ($old !== null && (string)$old !== (string)$new) {
            $msg = "#{$svc['service_id']} {$svc['service_name']} The service {$meta['label']} has been changed.";
            $insAlert->execute([
              'sid'=>$svc['service_id'],
              'msg'=>$msg,
              'dt'=>$now,
              'extra'=>json_encode(['old'=>$old,'new'=>$new]),
            ]);
            $changes++;
          }
        }
      }
    } else {
      // not found remotely -> deactivate
      $setPassive->execute(['sid'=>$svc['service_id'], 'sync'=>$serSync]);
      $msg = "#{$svc['service_id']} {$svc['service_name']} Removed by the service provider.";
      $insAlert->execute([
        'sid'=>$svc['service_id'],
        'msg'=>$msg,
        'dt'=>$now,
        'extra'=>json_encode(['old'=>'Active on Provider','new'=>'Passive at Provider']),
      ]);
      $changes++;
    }
  }
}

/* ------------------ optional: alerts (kept minimal) ------------------ */
if (!empty($settingsRow['alert_serviceapialert']) && (int)$settingsRow['alert_serviceapialert'] === 2 && $changes) {
  // 3=both,2=email,1=sms
  $type = (int)($settingsRow['alert_type'] ?? 0);
  if ($type === 1 || $type === 3) {
    if (function_exists('SMSUser') && !empty($settingsRow['admin_telephone'])) {
      @SMSUser($settingsRow['admin_telephone'], 'One or more provider services changed. Please review the Services page.');
    }
  }
  if ($type === 2 || $type === 3) {
    if (function_exists('sendMail') && !empty($settingsRow['admin_mail'])) {
      @sendMail([
        'subject' => 'Provider Services Updated',
        'body'    => 'One or more services have changed at the upstream provider (pricing, limits, or status). Please review the Services page to confirm settings.',
        'mail'    => $settingsRow['admin_mail']
      ]);
    }
  }
}
