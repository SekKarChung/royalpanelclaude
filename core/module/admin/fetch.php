<?php
// S-RT-06: admin-only metadata endpoint. Require POST + CSRF, validate input,
// and read the provider-metadata base URL from the environment (the previous
// `SCRIPTAPI` constant was never defined, so every call died with a fatal).
// It rewrites service descriptions, so it needs the Services permission.
if (empty($user["access"]["services"])) {
    http_response_code(403);
    exit;
}
$idse = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
if ($idse <= 0) {
    http_response_code(400);
    exit;
}
if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST") {
    http_response_code(405);
    exit;
}
if (empty($_POST["csrf_token"]) || empty($_SESSION["csrf_token"])
    || !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])) {
    http_response_code(403);
    exit;
}
$scriptApiBase = getenv("SCRIPTAPI_URL") ?: "";
if ($scriptApiBase === "") {
    http_response_code(503);
    exit("Provider metadata endpoint is not configured.");
}

$stmt = $conn->prepare("SELECT * FROM service_api WHERE id = :id");
$stmt->execute(array(':id' => $idse));
$api_details = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!$api_details || empty($api_details[0]["api_url"])) {
    http_response_code(404);
    exit("Provider not found.");
}

$api_url_base = explode("/api", $api_details[0]["api_url"]);
$api_url = $api_url_base[0] . "/services";

$curl = curl_init();
curl_setopt_array($curl, array(
    CURLOPT_URL => $scriptApiBase . "?url=" . urlencode($api_url),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_ENCODING => "",
    CURLOPT_MAXREDIRS => 10,
    CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
    CURLOPT_CUSTOMREQUEST => "GET",
));
$jdata = curl_exec($curl);
$err = curl_error($curl);
curl_close($curl);

$decoded_data = json_decode($jdata, true, 512, JSON_UNESCAPED_UNICODE);
$updated = false;

$update_stmt = $conn->prepare("UPDATE services SET service_description = :description WHERE api_service = :api_service AND service_api = :service_api");

if (is_array($decoded_data)) {
    foreach ($decoded_data as $service) {
        if (!is_array($service) || !isset($service["id"])) {
            continue;
        }
        $id = $service["id"];
        $description = htmlspecialchars_decode((string) ($service["description"] ?? ""));

        $update_stmt->execute(array(
            ':description' => $description,
            ':api_service' => $id,
            ':service_api' => $idse
        ));

        if ($update_stmt->rowCount() > 0) {
            $updated = true;
        }
    }
}

echo $updated ? 'success' : 'No data to update.';
