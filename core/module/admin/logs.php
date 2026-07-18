<?php

  if( empty($user["access"]["logs"]) || !$user["access"]["logs"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  // Generate CSRF token if not exists
  if (!isset($_SESSION["csrf_token"])) {
      $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
  }


if( route(2) && is_numeric(route(2)) ):
  $page = route(2);
else:
  $page = 1;
endif;

$search_where = "";
$search_word  = "";
$search_link  = "";
$execute_arr  = [];

if( isset($_GET["search_type"]) && $_GET["search_type"] == "username" && $_GET["search"] ):
  $search_where = $_GET["search_type"];
  $search_word  = $_GET["search"];  // Already decoded by index.php (Task 1)
  $clients      = $conn->prepare("SELECT client_id FROM clients WHERE username LIKE :search");
  $clients     -> execute(['search' => "%$search_word%"]);
  $clients_res  = $clients->fetchAll(PDO::FETCH_ASSOC);
  $id_list      = [];
  foreach ($clients_res as $client) {
      $id_list[] = $client["client_id"];
  }
  if (empty($id_list)) {
      $id = "(0)";
  } else {
      $id = "(" . implode(",", $id_list) . ")";
  }
  $search       = " client_report.client_id IN ".$id;
  $count        = $conn->prepare("SELECT COUNT(client_report.id) FROM client_report INNER JOIN clients ON clients.client_id=client_report.client_id WHERE {$search} ");
  $count        -> execute(array());
  $count        = $count->fetchColumn();
  $search       = "WHERE {$search} ";
  $search_link  = "?search=".urlencode($search_word)."&search_type=".$search_where;
elseif( isset($_GET["search_type"]) && $_GET["search_type"] == "action" && $_GET["search"] ):
  $search_where = $_GET["search_type"];
  $search_word  = $_GET["search"];  // Already decoded by index.php (Task 1)
  $count        = $conn->prepare("SELECT COUNT(client_report.id) FROM client_report INNER JOIN clients ON clients.client_id=client_report.client_id WHERE client_report.action LIKE :search");
  $count        -> execute(['search' => "%$search_word%"]);
  $count        = $count->fetchColumn();
  $search       = "WHERE client_report.action LIKE :search ";
  $search_link  = "?search=".urlencode($search_word)."&search_type=".$search_where;
  $execute_arr  = ['search' => "%$search_word%"];
else:
  $count          = $conn->prepare("SELECT COUNT(client_report.id) FROM client_report INNER JOIN clients ON clients.client_id=client_report.client_id ");
  $count        ->execute(array());
  $count          = $count->fetchColumn();
  $search         = "";
endif;

  $to             = 50;
  $pageCount      = ceil($count/$to); if( $page > $pageCount ): $page = 1; endif;
  $where          = ($page*$to)-$to;
  if ($where < 0) { $where = 0; }
  $paginationArr  = ["count"=>$pageCount,"current"=>$page,"next"=>$page+1,"previous"=>$page-1];
  $logs = $conn->prepare("SELECT * FROM client_report INNER JOIN clients ON clients.client_id=client_report.client_id $search ORDER BY client_report.id DESC LIMIT $where,$to ");
  $logs->execute($execute_arr);
  $logs = $logs->fetchAll(PDO::FETCH_ASSOC);

  if( route(2) == "delete" ):
    // Require POST with CSRF token for delete operations
    if (!$_POST || !isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], (string)$_POST["csrf_token"])) {
        header("Location:".site_url("admin/logs"));
        exit();
    }
    $id     = $_POST["id"];
    if (!is_numeric($id)) {
        header("Location:".site_url("admin/logs"));
        exit();
    }
    $delete = $conn->prepare("DELETE FROM client_report WHERE id=:id ");
    $delete->execute(array("id"=>$id));
    header("Location:".site_url("admin/logs"));
    exit();
  elseif( route(2) == "multi-action" ):
    // Require CSRF token for bulk delete
    if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], (string)$_POST["csrf_token"])) {
        header("Location:".site_url("admin/logs"));
        exit();
    }
    $logs_arr = $_POST["log"];
    $action   = $_POST["bulkStatus"];
    if( !empty($logs_arr) ):
      $ids = array_keys($logs_arr);
      $in  = str_repeat('?,', count($ids) - 1) . '?';
      $delete = $conn->prepare("DELETE FROM client_report WHERE id IN ($in)");
      $delete->execute($ids);
    endif;
    header("Location:".site_url("admin/logs"));
    exit();
  endif;

require admin_view('logs');
