<?php
/** Admin debug dashboard: read-only logs and system status, same permission as Logs. */
if (empty($user["access"]["logs"])) {
    header("Location:" . site_url("admin"));
    exit();
}
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$titleAdmin = "Debug";
require admin_view("debug");
