<?php

  if( empty($user["access"]["guard_logs"]) || !$user["access"]["guard_logs"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  $logs = $conn->prepare("SELECT * FROM guard_log INNER JOIN clients ON clients.client_id=guard_log.client_id ORDER BY guard_log.id DESC ");
  $logs->execute(array());
  $logs = $logs->fetchAll(PDO::FETCH_ASSOC);

  // S-ADM-04: deleting protection-log rows is a state change and must be a
  // CSRF-protected POST (previously a plain GET link erased audit rows).
  if( route(2) == "delete" || route(2) == "multi-action" ):
    if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
        || empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
        || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
      header("Location:" . site_url("admin/guard_logs"));
      exit();
    }
  endif;

  if( route(2) == "delete" ):
    $id     = (int) route(3);
    $delete = $conn->prepare("DELETE FROM guard_log WHERE id=:id ");
    $delete->execute(array("id"=>$id));
    error_log("[AUDIT] guard_log delete: id=" . $id
        . " admin=" . ((int) ($user["client_id"] ?? 0))
        . " ip=" . GetIP());
    header("Location:".site_url("admin/guard_logs"));
    exit();
  elseif( route(2) == "multi-action" ):
    $logs     = isset($_POST["log"]) && is_array($_POST["log"]) ? $_POST["log"] : array();
    $action   = (string) ($_POST["bulkStatus"] ?? "");
    if( !empty($logs) && $action === "delete" ):
      $ids = array_values(array_filter(array_map('intval', array_keys($logs)), function ($v) { return $v > 0; }));
      if( !empty($ids) ):
        $in  = str_repeat('?,', count($ids) - 1) . '?';
        $delete = $conn->prepare("DELETE FROM guard_log WHERE id IN ($in)");
        $delete->execute($ids);
        error_log("[AUDIT] guard_log bulk delete: ids=" . implode(",", $ids)
            . " admin=" . ((int) ($user["client_id"] ?? 0))
            . " ip=" . GetIP());
      endif;
    endif;
    header("Location:".site_url("admin/guard_logs"));
    exit();
  endif;

require admin_view('guard_logs');
