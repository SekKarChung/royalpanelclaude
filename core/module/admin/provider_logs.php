<?php

  if( empty($_SESSION["csrf_token"]) ){
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
  }

  if( empty($user["access"]["provider_logs"]) || !$user["access"]["provider_logs"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;


  // S-RT-01: paginate. serviceapi_alert holds ~407k rows / ~93 MB, and loading
  // the whole table with fetchAll() exceeded the PHP memory limit on every view
  // (HTTP 200 with a fatal body). Render 100 rows per page instead.
  $page      = max(1, (int) ($_GET["page"] ?? 1));
  $perPage   = 100;
  $countLogs = (int) $conn->query("SELECT COUNT(*) FROM serviceapi_alert")->fetchColumn();
  $pageCount = max(1, (int) ceil($countLogs / $perPage));
  if ($page > $pageCount) {
      $page = $pageCount;
  }
  $offset = ($page - 1) * $perPage;

  $logs = $conn->prepare("SELECT * FROM serviceapi_alert ORDER BY id DESC LIMIT :lim OFFSET :off");
  $logs->bindValue(":lim", $perPage, PDO::PARAM_INT);
  $logs->bindValue(":off", $offset, PDO::PARAM_INT);
  $logs->execute();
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
