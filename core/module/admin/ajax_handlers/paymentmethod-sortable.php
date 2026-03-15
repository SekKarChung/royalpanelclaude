<?php
$list = $_POST["methods"];
foreach ($list as $method) {
    $update = $conn->prepare("UPDATE payment_methods SET method_line=:line WHERE id=:id ");
    $update->execute(["id" => $method["id"], "line" => $method["line"]]);
}