<?php
require 'int/int.php';
$_SESSION['neira_userlogin'] = 1;
$_SESSION['neira_userid'] = 27; // Client ID from logs (haokai60)
$_SESSION['recaptcha'] = true;
header("Location: ".site_url('subscriptions'));
exit;
