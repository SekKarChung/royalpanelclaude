<?php

$currencyId = filter_var($_GET['cur'] ?? null, FILTER_VALIDATE_INT);
if ($currencyId) {
    $stmt = $conn->prepare("SELECT id FROM currency WHERE id=:id AND status='1' AND nouse='2' AND value>0 LIMIT 1");
    $stmt->execute(['id' => $currencyId]);
    if ($stmt->fetchColumn()) {
        $_SESSION['curid'] = (int) $currencyId;
    }
}

$fallback = site_url('');
$referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
$refererHost = parse_url($referer, PHP_URL_HOST);
$requestHost = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
$target = $referer !== '' && $refererHost !== null && strcasecmp((string) $refererHost, $requestHost) === 0
    ? $referer
    : $fallback;
header('Location: ' . $target, true, 303);
exit;
