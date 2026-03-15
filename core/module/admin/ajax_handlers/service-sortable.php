<?php
$list = $_POST["services"] ?? null;

if (is_array($list)) {
    $conn->beginTransaction();
    try {
        foreach ($list as $service) {
            if (isset($service["id"], $service["line"]) && is_numeric($service["line"])) {
                $id = explode("-", $service["id"]);
                if (count($id) >= 2 && is_numeric($id[1])) {
                    $update = $conn->prepare("UPDATE services SET service_line=:line WHERE service_id=:id ");
                    $update->execute(["id" => $id[1], "line" => $service["line"]]);
                }
            }
        }
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollBack();
    }
}
