<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@10.16.5/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@10.16.5/dist/sweetalert2.min.js"></script>

<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(0);
// My Code for orders.php

$title = "";
$title .= $languageArray["tickets.title"];

if( $_SESSION["neira_userlogin"] != 1  || $settings["ticket_system"] == 1  || $user["client_type"] == 1  ){
  Header("Location:".site_url('logout'));
}


if($_SESSION["neira_userlogin"] == 1 ):
    if($settings["sms_verify"] == 2 && $user["sms_verify"] != 2){
        header("Location:".site_url('verify/sms'));
    }
    if($settings["mail_verify"] == 2 && $user["mail_verify"] != 2 ){
        header("Location:".site_url('verify/mail')); 
    }
    endif;

if( $settings["ticket_system"] == 1 ){
  Header("Location:".site_url(''));
}

if( !route(1) ){
    

    $orders = $conn->prepare("SELECT * FROM ticket_subjects WHERE is_active=1 ORDER BY sort_order ASC, subject_id ASC");
    $orders-> execute(array( ));
    $orders = $orders->fetchAll(PDO::FETCH_ASSOC);
  
  $ordersList = [];
  
    foreach ($orders as $order) {
      $o["id"]         = $order["subject_id"];
      $o["subject"]    = $order["subject"];
      array_push($ordersList,$o);
    }
  // Provide template with simplified array containing id+subject fields expected by tickets.twig
  $orders = $ordersList;
  
  $tickets = $conn->prepare("SELECT * FROM tickets WHERE client_id=:c_id ORDER BY lastupdate_time DESC ");
  $tickets-> execute(array("c_id"=>$user["client_id"]));
  $tickets = $tickets->fetchAll(PDO::FETCH_ASSOC);
  $ticketList = [];
    foreach ($tickets as $ticket) {
      $normalizedTime = $ticket['time'];
      $normalizedLast = $ticket['lastupdate_time'];
      if (!empty($ticket['time'])) {
        $dt = DateTime::createFromFormat('Y.m.d H:i:s', $ticket['time']);
        if (!$dt) { $dt = DateTime::createFromFormat('Y-m-d H:i:s', $ticket['time']); }
        if (!$dt) { $dt = @new DateTime($ticket['time']); }
        if ($dt instanceof DateTime) {
          $normalizedTime = $dt->format('Y-m-d H:i:s');
        }
      }
      if (!empty($ticket['lastupdate_time'])) {
        $dtLast = DateTime::createFromFormat('Y.m.d H:i:s', $ticket['lastupdate_time']);
        if (!$dtLast) { $dtLast = DateTime::createFromFormat('Y-m-d H:i:s', $ticket['lastupdate_time']); }
        if (!$dtLast) { $dtLast = @new DateTime($ticket['lastupdate_time']); }
        if ($dtLast instanceof DateTime) {
          $normalizedLast = $dtLast->format('Y-m-d H:i:s');
        }
      }
      $t = [];
      foreach ($ticket as $key => $value) {
        if( $key == "status" ){
          $t[$key] = $languageArray["tickets.status.".$value];
        }else{
          $t[$key] = $value;
        }
      }
      $t['time'] = $normalizedTime;
      $t['lastupdate_time'] = $normalizedLast;
      array_push($ticketList,$t);
    }

  $unreadReplies = countRow([
    'table' => 'tickets',
    'where' => [
      'client_id' => $user['client_id'] ?? 0,
      'support_new' => 2
    ]
  ]);
  $sidebarTicketBadge = $unreadReplies;

  $ticketsUnreadCount = $unreadReplies;
  $ticketCount = $unreadReplies;

  // Expose controller data for Twig template rendering
  $GLOBALS['controllerData'] = ($GLOBALS['controllerData'] ?? []) + [
    'orders'            => $orders,
    'ticketList'        => $ticketList,
    'ticketsUnreadCount'=> $ticketsUnreadCount,
    'ticketCount'       => $ticketCount,
    'sidebarTicketBadge'=> $sidebarTicketBadge,
    'data'              => $_SESSION["data"] ?? [],
  ];

  $templateDir = 'tickets';

  if( $_POST ){
    foreach ($_POST as $key => $value) {
      $_SESSION["data"][$key]  = $value;
    }
    $subjectId  = (int)($_POST["subject"] ?? 0);
    // Normalize stored session values for reuse after validation errors
    $_SESSION["data"]["subject"] = (string)$subjectId;
    $_SESSION["data"]["message"] = $_POST["message"] ?? '';

    // Fetch subject by ID to avoid string mismatches and encoding issues
    $subjectRow = null;
    if ($subjectId > 0) {
      $stmt = $conn->prepare("SELECT subject, content, auto_reply FROM ticket_subjects WHERE subject_id=:id AND is_active=1");
      $stmt->execute(["id"=>$subjectId]);
      $subjectRow = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    $subject  = $subjectRow ? $subjectRow["subject"] : '';
    $message  = htmlentities($_POST["message"]);
      if( empty($subject) ){
        $error    = 1;
        $errorText= $languageArray["error.tickets.new.subject"];
      }elseif( strlen(str_replace(' ','',$message)) < 10 ){
        $error    = 1;
        $errorText= str_replace("{length}","10",$languageArray["error.tickets.new.message.length"]);
      }elseif( open_ticket($user["client_id"]) >= $settings["max_ticket"] ){
        $error    = 1;
        $errorText= str_replace("{limit}",$settings["max_ticket"],$languageArray["error.tickets.new.limit"]);
      }else{
        $conn->beginTransaction();
        $insert = $conn->prepare("INSERT INTO tickets SET client_id=:c_id, subject=:subject, time=:time, lastupdate_time=:last_time, support_new=:support_new, client_new=:client_new, status=:status");
        $insert = $insert->execute(array(
          "c_id"=>$user["client_id"],
          "subject"=>$subject,
          "time"=>date("Y-m-d H:i:s"),
          "last_time"=>date("Y-m-d H:i:s"),
          "support_new"=>2,
          "client_new"=>1,
          "status"=>"pending"
        ));
          if( $insert ){ $ticket_id = $conn->lastInsertId(); }
          
        $insert2= $conn->prepare("INSERT INTO ticket_reply SET ticket_id=:t_id, message=:message, time=:time ");
        $insert2= $insert2->execute(array("t_id"=>$ticket_id,"message"=>$message,"time"=>date("Y-m-d H:i:s")));
        
      
        // Use already-fetched subject row to decide auto-reply; support JSON array of messages
        $post = $subjectRow && (string)$subjectRow["auto_reply"] === '1' ? $subjectRow : null;

        $insert3= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
        $insert3= $insert3->execute(array("c_id"=>$user["client_id"],"action"=>"New support request created#".$ticket_id,"ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
       
      $autoOk = true;
      if($post){
        // Determine message: accept JSON array or single string
        $raw = (string)$post["content"];
        $msg = '';
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && !empty($decoded)) {
          $pick = $decoded[array_rand($decoded)];
          $msg = (string)$pick;
        } else {
          $msg = $raw;
        }
        // Replace placeholders
        $vars = [
          '{username}' => (string)$user['username'],
          '{ticket_id}' => (string)$ticket_id,
          '{subject}' => (string)$subject,
          '{date}' => date('Y-m-d H:i')
        ];
        $msg = strtr($msg, $vars);

        $insert4= $conn->prepare("INSERT INTO ticket_reply SET ticket_id=:t_id, support=:support, message=:message, time=:time ");
        $insert4= $insert4->execute(array("t_id"=>$ticket_id,"support"=>2,"message"=>$msg,"time"=>date("Y-m-d H:i:s")));
        $insert5= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
        $insert5= $insert5->execute(array("c_id"=>$user["client_id"],"action"=>"Support request <strong>Automatic</strong> answered as. ID:".$ticket_id,"ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
        $autoOk = ($insert4 && $insert5);
      }
        if( $insert && $insert2 && $insert3 && $autoOk ):
          unset($_SESSION["data"]);
          header('Location:'.site_url('tickets'));
          $conn->commit();
     if( $settings["alert_newticket"] == 2 ):
            if( $settings["alert_type"] == 3 ):   $sendmail = 1; $sendsms  = 1; elseif( $settings["alert_type"] == 2 ): $sendmail = 1; $sendsms=0; elseif( $settings["alert_type"] == 1 ): $sendmail=0; $sendsms  = 1; endif;
            if( $sendsms ):
              SMSUser($settings["admin_telephone"],"New support ticket created. Ticket ID #".$ticket_id.".");
            endif;
            if( $sendmail ):
              sendMail(["subject"=>"New Support Ticket","body"=>"A new support ticket has been created. Ticket ID #".$ticket_id.".","mail"=>$settings["admin_mail"]]);
            endif;
          endif;
        else:
          $error    = 1;
          $errorText= $languageArray["error.tickets.new.fail"];
          $conn->rollBack();
        endif;
      }
  }

  // Refresh controller data with latest form/session state and errors
  if (!empty($_SESSION["data"])) {
    $GLOBALS['controllerData']['data'] = $_SESSION["data"];
  }
  if (isset($error)) {
    $GLOBALS['controllerData']['error'] = $error;
    if (isset($errorText)) {
      $GLOBALS['controllerData']['errorText'] = $errorText;
    }
  }

}elseif( route(1) && preg_replace('/[^0-9]/', '', route(1)) && !preg_replace('/[^a-zA-Z]/', '', route(1))  ){
  $templateDir  = "viewticket";
  
  if(new_ticket($user['client_id'])){
    $ticketUpdate = $conn->prepare("UPDATE tickets SET support_new=:new WHERE client_id=:c_id && ticket_id=:t_id ");
    $ticketUpdate-> execute(array("c_id"=>$user["client_id"], "new"=>1, "t_id"=>route(1) ));
  }

  $messageList  = $conn->prepare("SELECT * FROM ticket_reply WHERE ticket_id=:t_id ");
  $messageList  -> execute(array("t_id"=>route(1)));
  $messageList  = $messageList->fetchAll(PDO::FETCH_ASSOC);
  $normalizedMessages = [];
  foreach ($messageList as $msg) {
    $msgTime = $msg['time'];
    if (!empty($msg['time'])) {
      $msgDt = DateTime::createFromFormat('Y.m.d H:i:s', $msg['time']);
      if (!$msgDt) { $msgDt = DateTime::createFromFormat('Y-m-d H:i:s', $msg['time']); }
      if (!$msgDt) { $msgDt = @new DateTime($msg['time']); }
      if ($msgDt instanceof DateTime) {
        $msgTime = $msgDt->format('Y-m-d H:i:s');
      }
    }
    $msg['time'] = $msgTime;
    $normalizedMessages[] = $msg;
  }
  $ticketList = $conn->prepare("SELECT * FROM tickets WHERE client_id=:c_id && ticket_id=:t_id ");
  $ticketList-> execute(array("c_id"=>$user["client_id"], "t_id"=>route(1) ));
  $ticketList = $ticketList->fetch(PDO::FETCH_ASSOC);
  if ($ticketList) {
    if (!empty($ticketList['time'])) {
      $ticketTime = DateTime::createFromFormat('Y.m.d H:i:s', $ticketList['time']);
      if (!$ticketTime) { $ticketTime = DateTime::createFromFormat('Y-m-d H:i:s', $ticketList['time']); }
      if (!$ticketTime) { $ticketTime = @new DateTime($ticketList['time']); }
      if ($ticketTime instanceof DateTime) {
        $ticketList['time'] = $ticketTime->format('Y-m-d H:i:s');
      }
    }
    if (!empty($ticketList['lastupdate_time'])) {
      $ticketLast = DateTime::createFromFormat('Y.m.d H:i:s', $ticketList['lastupdate_time']);
      if (!$ticketLast) { $ticketLast = DateTime::createFromFormat('Y-m-d H:i:s', $ticketList['lastupdate_time']); }
      if (!$ticketLast) { $ticketLast = @new DateTime($ticketList['lastupdate_time']); }
      if ($ticketLast instanceof DateTime) {
        $ticketList['lastupdate_time'] = $ticketLast->format('Y-m-d H:i:s');
      }
    }
  }
  $normalizedMessages["ticket"]  = $ticketList;
  $messageList = $normalizedMessages;
  
  // Expose detail data to Twig
  $GLOBALS['controllerData'] = ($GLOBALS['controllerData'] ?? []) + [
    'messageList' => $messageList,
    'ticketList'  => $ticketList,
  ];

  if ($ticketList <> true ){
  include 'themes/404.php';
			exit;
		}
  if( $_POST ){
    foreach ($_POST as $key => $value) {
      $_SESSION["data"][$key]  = $value;
    }
   $message  = htmlspecialchars($_POST["message"]);
      if( strlen(str_replace(' ','',$message)) < 5 ){
        $error    = 1;
        $errorText= str_replace("{length}","5",$languageArray["error.tickets.read.message.length"]);
      }elseif( $ticketList["canmessage"] == 1 ){
        $error    = 1;
        $errorText= $languageArray["error.tickets.read.message.cant"];
      }else{
        $conn->beginTransaction();
        $update = $conn->prepare("UPDATE tickets SET lastupdate_time=:last_time, status=:status, client_new=:new WHERE ticket_id=:t_id ");
        $update = $update->execute(array("last_time"=>date("Y-m-d H:i:s"),"t_id"=>route(1),"new"=>2,"status"=>"pending" ));
        $insert = $conn->prepare("INSERT INTO ticket_reply SET ticket_id=:t_id, message=:message, time=:time ");
        $insert = $insert->execute(array("t_id"=>route(1),"message"=>$message,"time"=>date("Y-m-d H:i:s")));
        $insert3= $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
        $insert3= $insert3->execute(array("c_id"=>$user["client_id"],"action"=>"Support request responded #".route(1),"ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
        if( $update && $insert && $insert3 ):
          unset($_SESSION["data"]);
          $conn->commit();
          header("Location:".site_url('tickets'));
        else:
          $error    = 1;
          $errorText= $languageArray["error.tickets.read.fail"];
          $conn->rollBack();
        endif;
      }
  }

}elseif( route(1) && preg_replace('/[^a-zA-Z]/', '', route(1))  ){
  include 'themes/404.php';
  die();
}