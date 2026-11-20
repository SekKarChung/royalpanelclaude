<?php
header("Content-Type: application/json; charset=utf-8");

if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") {
    echo json_encode(["success" => false, "message" => "POST required"]);
    exit();
}
$postedToken = (string) ($_POST["csrf_token"] ?? ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? ""));
if ($postedToken === "" || !hash_equals((string) ($_SESSION["csrf_token"] ?? ""), $postedToken)) {
    echo json_encode(["success" => false, "message" => "Invalid security token. Please refresh the page."]);
    exit();
}

$list = $_POST["services"] ?? null;
if (!is_array($list) || count($list) > 5000) {
    echo json_encode(["success" => false, "message" => "Invalid payload"]);
    exit();
}

try {
    $conn->beginTransaction();
    $update = $conn->prepare("UPDATE services SET service_line = :line WHERE service_id = :id");
    $count = 0;
    foreach ($list as $service) {
        if (!isset($service["id"], $service["line"]) || !is_numeric($service["line"])) {
            continue;
        }
        $parts = explode("-", (string) $service["id"]);
        if (count($parts) >= 2 && ctype_digit($parts[1])) {
            $update->execute(["id" => (int) $parts[1], "line" => (float) $service["line"]]);
            $count++;
        }
    }
    $conn->commit();
    echo json_encode(["success" => true, "updated" => $count]);
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("[service-sortable] " . $e->getMessage());
    echo json_encode(["success" => false, "message" => "Could not save the new order."]);
}
exit();
