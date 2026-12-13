<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !getenv('CUSTOMER_FIXTURE_URL')) exit(1);
require __DIR__ . '/../backend/bootstrap.php';
$db = backend_test_connection();
if (($argv[1] ?? '') === 'seed') {
    if ((int)$db->query('SELECT COUNT(*) FROM clients')->fetchColumn() !== 1 ||
        (int)$db->query("SELECT COUNT(*) FROM menu WHERE tag='login' AND unique_id=0")->fetchColumn() !== 1) {
        throw new RuntimeException('Expected a freshly installed panel with system menus');
    }
    $db->exec("UPDATE settings SET register_page=2, admin_mail='', free_balance=2, free_amount=10 WHERE id=1");
    $db->exec("INSERT INTO payment_methods
        (id,method_name,method_get,method_min,method_max,method_extras,method_line) VALUES
        (43,'Fixture checkout','senangpay',5,50,'{\"merchant_id\":\"fixture\",\"secret_key\":\"fixture\"}',1),
        (26,'Incomplete checkout','stripe',5,50,'{}',2)");
    $db->exec("INSERT INTO categories (category_id,category_name,name_lang,category_line)
        VALUES (1,'Instagram Test','{}',1)");
    $db->exec("INSERT INTO services SET service_id=1, category_id=1, api_detail='{}', service_line=1,
        service_name='Local test service', service_description='Fixture description', service_package='1',
        service_price=2, sync_price=0, sync_rate=0, service_min=1, service_max=1000, service_speed='1',
        price_cal='', start_count='none', instagram_private='1', name_lang='{}', refill_time=0");
    exit;
}
if (($argv[1] ?? '') !== 'verify') exit(1);
$row = $db->query("SELECT * FROM clients WHERE username='fixturecustomer'")->fetch();
if (!$row || !$row['register_ip'] || !$row['login_ip'] || (float)$row['debit_limit'] !== 0.0 ||
    $row['balance'] !== '9.80000000' || $row['spent'] !== '0.20000000') {
    throw new RuntimeException('Expected a new prepaid customer with a single 0.20 debit');
}
$id = (int)$row['client_id'];
$payments = $db->query("SELECT * FROM payments WHERE client_id=$id")->fetchAll();
if (count($payments) !== 1 || (int)$payments[0]['payment_method'] !== -1 ||
    (float)$payments[0]['payment_amount'] !== 10.0 || (int)$payments[0]['payment_status'] !== 3) {
    throw new RuntimeException('Only the signup credit should have been recorded');
}
$orders = $db->query("SELECT * FROM orders WHERE client_id=$id")->fetchAll();
if (count($orders) !== 1 || $orders[0]['order_charge'] !== '0.20000000' ||
    (int)$orders[0]['order_api'] !== 0 || (int)$orders[0]['order_quantity'] !== 100) {
    throw new RuntimeException('Expected exactly one local order');
}
echo "PASS customer registration, promotional credit, payment validation and local order\n";
