<?php
declare(strict_types=1);

require_once __DIR__ . '/../../lib/mass_order_formatter.php';

if (($_SESSION['neira_userlogin'] ?? 0) !== 1 || (int) ($user['client_type'] ?? 1) === 1) {
    header('Location:' . site_url('logout'));
    exit();
}

if ((int) ($settings['sms_verify'] ?? 1) === 2 && (int) ($user['sms_verify'] ?? 1) !== 2) {
    header('Location:' . site_url('verify/sms'));
    exit();
}

if ((int) ($settings['mail_verify'] ?? 1) === 2 && (int) ($user['mail_verify'] ?? 1) !== 2) {
    header('Location:' . site_url('verify/mail'));
    exit();
}

if (!massOrderFormatterModuleEnabled($conn)) {
    http_response_code(404);
    require PATH . '/core/temp/404.php';
    exit();
}

$GLOBALS['controllerData'] = [
    'title' => 'Mass Order Formatter',
];
