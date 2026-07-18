<?php
// CSRF validation for state-changing AJAX request
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postedToken = $_POST["csrf_token"] ?? ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "");
    if ($postedToken !== ($_SESSION["csrf_token"] ?? "")) {
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["success" => false, "message" => "Invalid security token. Please refresh the page."]);
        exit();
    }
}

$list = $_POST["services"] ?? null;

if (is_array($list)) {
    $conn->beginTransaction();
    try {
        foreach ($list as $service) {
            if (isset($service["id"], $service["line"]) && is_numeric($service["line"])) {
                $id = explode("-", $service["id"]);
                if (count($id) >= 2 && is_numeric($id[1])) {
                    $update = $conn->prepare("UPDATE services SET service_line=:line WHERE service_id=:id ");
                    $update->execute(["id" => (int)$id[1], "line" => (int)$service["line"]]);
                }
            }
        }
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollBack();
    }
}
