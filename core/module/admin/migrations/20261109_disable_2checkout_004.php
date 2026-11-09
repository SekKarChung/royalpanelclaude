<?php
function migration_20261109_disable_2checkout_004(PDO $conn): void
{
    $conn->exec("UPDATE payment_methods SET method_type=1, method_visible=0 WHERE method_get='2checkout'");
}
