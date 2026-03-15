<?php
$list = $_POST["categories"] ?? null;

if (is_array($list)) {
    $conn->beginTransaction();
    try {
        foreach ($list as $category) {
            if (isset($category["id"], $category["line"]) && is_numeric($category["line"])) {
                $update = $conn->prepare("UPDATE categories SET category_line=:line WHERE category_id=:id ");
                $update->execute(["id" => $category["id"], "line" => $category["line"]]);
            }
        }
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollBack();
    }
}
