<?php

  if( empty($_SESSION["csrf_token"]) ){
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
  }

  if( empty($user["access"]["provider_logs"]) || !$user["access"]["provider_logs"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;


  $logs = $conn->prepare("SELECT * FROM serviceapi_alert ORDER BY id DESC ");
  $logs->execute(array());
  $logs = $logs->fetchAll(PDO::FETCH_ASSOC);


  if( route(2) == "delete" ):
    // CSRF check
    if( !isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token'] ){
      header("Location:".site_url("admin/provider_logs"));
      exit();
    }
    $id = (int)route(3);
    if( $id > 0 ):
      $delete = $conn->prepare("DELETE FROM serviceapi_alert WHERE id=:id ");
      $delete->execute(array("id"=>$id));
    endif;
    header("Location:".site_url("admin/provider_logs"));
    exit();
  elseif( route(2) == "multi-action" ):
    // CSRF check
    if( !isset($_POST['csrf_token']) || $_SESSION['csrf_token'] !== $_POST['csrf_token'] ){
      header("Location:".site_url("admin/provider_logs"));
      exit();
    }
    $logs   = $_POST["log"];
    $action = $_POST["bulkStatus"];
    if( !empty($logs) && $action == "delete" ):
      $ids = array_keys($logs);
      $ids = array_map('intval', $ids);
      if( !empty($ids) ):
        $in  = str_repeat('?,', count($ids) - 1) . '?';
        $delete = $conn->prepare("DELETE FROM serviceapi_alert WHERE id IN ($in)");
        $delete->execute($ids);
      endif;
    endif;
    header("Location:".site_url("admin/provider_logs"));
    exit();
  endif;

require admin_view('provider_logs');
