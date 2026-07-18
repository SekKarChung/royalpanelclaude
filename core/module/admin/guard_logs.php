<?php

  if( empty($user["access"]["guard_logs"]) || !$user["access"]["guard_logs"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  $logs = $conn->prepare("SELECT * FROM guard_log INNER JOIN clients ON clients.client_id=guard_log.client_id ORDER BY guard_log.id DESC ");
  $logs->execute(array());
  $logs = $logs->fetchAll(PDO::FETCH_ASSOC);

  if( route(2) == "delete" ):
    $id     = route(3);
    $delete = $conn->prepare("DELETE FROM guard_log WHERE id=:id ");
    $delete->execute(array("id"=>$id));
    header("Location:".site_url("admin"));
  elseif( route(2) == "multi-action" ):
    $logs     = $_POST["log"];
    $action   = $_POST["bulkStatus"];
    if( !empty($logs) ):
      $ids = array_keys($logs);
      $in  = str_repeat('?,', count($ids) - 1) . '?';
      $delete = $conn->prepare("DELETE FROM guard_log WHERE id IN ($in)");
      $delete->execute($ids);
    endif;
    header("Location:".site_url("admin/guard_logs"));
  endif;

require admin_view('guard_logs');
