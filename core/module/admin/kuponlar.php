<?php

  if( empty($user["access"]["kuponlar"]) || !$user["access"]["kuponlar"] ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  if( isset($_SESSION["client"]["data"]) ):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value) {
      $$key = $value;
    }
    unset($_SESSION["client"]);
  endif;

  if( !route(2) ):
    $page   = 1;
  elseif( is_numeric(route(2)) ):
    $page   = route(2);
  elseif( !is_numeric(route(2)) ):
    $action = route(2);
  endif;

  // Generate CSRF token if not exists
  if (!isset($_SESSION["csrf_token"])) {
      $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
  }

  if( empty($action) ):

    $kuponlar        = $conn->prepare("SELECT * FROM kuponlar ");
    $kuponlar        -> execute(array());
    $kuponlar        = $kuponlar->fetchAll(PDO::FETCH_ASSOC);

    try {
        $stmt = $conn->prepare("SELECT kupon_kullananlar.*,clients.first_name,clients.last_name,clients.email,clients.username FROM kupon_kullananlar JOIN clients ON kupon_kullananlar.uye_id = clients.client_id");
        $stmt->execute();
        $kupon_kullananlar = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(\Exception $e) {
        $kupon_kullananlar = [];
    }

    require admin_view('kuponlar');




	elseif( $action == "delete" ):

	if( $_POST ):
            // Validate CSRF token
            if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], (string)$_POST["csrf_token"])) {
                header("Location:".site_url("admin/kuponlar"));
                exit();
            }

		 $kupon_id = (int)($_POST['kupon_id'] ?? 0);
		 if ($kupon_id > 0) {
			 $delete = $conn->prepare("DELETE FROM kuponlar WHERE id=:id");
			 $delete->execute(array("id" => $kupon_id));
		 }
		 header("Location:".site_url("admin/kuponlar"));
		 exit();
	endif;


  elseif( $action == "new" ):
    if( $_POST ):
      // Validate CSRF token
      if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], (string)$_POST["csrf_token"])) {
          echo json_encode(["t"=>"error","m"=>"Invalid security token. Please refresh and try again.","s"=>"error","r"=>""]);
          exit();
      }

      $kuponadi = htmlspecialchars($_POST['kuponadi'] ?? '');
      $adet = $_POST['adet'] ?? '';
      $tutar = $_POST['tutar'] ?? '';

      $errorText = "";
      $icon = "";
      $referrer = "";

      if(empty($kuponadi) || empty($adet) || empty($tutar)) {
          $errorText = "All fields are required.";
          $icon = "error";
      } elseif (!filter_var($adet, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])) {
          $errorText = "Usage limit must be a positive whole number (1 or greater).";
          $icon = "error";
      } elseif (!is_numeric($tutar) || (float)$tutar <= 0 || (float)$tutar > 999999) {
          $errorText = "Amount must be a positive number (0.01 to 999,999).";
          $icon = "error";
      } else {
          $stmt = $conn->prepare("SELECT count(*) FROM kuponlar WHERE kuponadi = ?");
          $stmt->execute([$kuponadi]);
          $count = $stmt->fetchColumn();

          if($count > 0):
            $errorText = "This coupon name already exists.";
            $icon = "error";
          else:
              $conn->beginTransaction();
              $insert = $conn->prepare("INSERT INTO kuponlar SET kuponadi=:kuponadi, adet=:adet, tutar=:tutar");
              $insertResult = $insert->execute(array("kuponadi"=>$kuponadi, "adet"=>$adet, "tutar"=>$tutar));

              if( $insertResult ):
                $conn->commit();
                $referrer = site_url("admin/kuponlar");
                $errorText = "Success";
                $icon = "success";
              else:
                $conn->rollBack();
                $errorText = "Failed to create coupon.";
                $icon = "error";
              endif;
          endif;
      }

      echo json_encode(["t"=>"error","m"=>$errorText,"s"=>$icon,"r"=>$referrer]);
    endif;
  endif;
