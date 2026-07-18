<?php

  unset($_SESSION["neira_userid"]);
  unset($_SESSION["neira_userlogin"]);

  royalpanel_setcookie("u_id", "", time()-(60*60*24*7));
  // SECURITY: Clear stale u_password cookie if it exists
  if (isset($_COOKIE['u_password'])) {
      royalpanel_setcookie('u_password', '', time() - 3600);
  }
  royalpanel_setcookie("u_login", "", time()-(60*60*24*7));

  // Only delete admin cookies and destroy session if not logged into the admin side
  if (!isset($_SESSION["neira_adminlogin"]) || $_SESSION["neira_adminlogin"] != 1) {
      royalpanel_setcookie("a_login", "", time()-(60*60*24*7));
      session_destroy();
  }

  Header("Location:".site_url(''));
