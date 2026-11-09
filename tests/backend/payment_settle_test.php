<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../core/lib/payment_gateway_verify.php';

$db = backend_test_connection();
foreach (['referral_awards', 'client_report', 'payments_bonus', 'payments', 'payment_methods', 'clients'] as $t) {
    $db->exec("DROP TABLE IF EXISTS $t");
}
$db->exec('CREATE TABLE clients (client_id INT AUTO_INCREMENT PRIMARY KEY, balance DECIMAL(20,8) NOT NULL DEFAULT 0, referral VARCHAR(32) NULL, referral_code VARCHAR(32) NULL, client_type INT NOT NULL DEFAULT 2) ENGINE=InnoDB');
$db->exec('CREATE TABLE payment_methods (id INT PRIMARY KEY, method_name VARCHAR(64) NOT NULL, method_extras TEXT NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE payments (payment_id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, client_balance DECIMAL(20,8) NOT NULL DEFAULT 0,
  payment_gateway_txn_id VARCHAR(255) NULL, payment_amount DECIMAL(20,8) NOT NULL DEFAULT 0, payment_requested_amount DECIMAL(20,8) NULL,
  payment_fee_amount DECIMAL(20,8) NULL, payment_charged_amount DECIMAL(20,8) NULL, payment_gateway_amount DECIMAL(20,8) NULL,
  payment_currency CHAR(3) NULL, payment_gateway_currency CHAR(3) NULL, payment_exchange_rate DECIMAL(20,8) NULL,
  payment_bonus_amount DECIMAL(20,8) NOT NULL DEFAULT 0, payment_privatecode VARCHAR(64) NULL, payment_method INT NOT NULL,
  payment_status INT NOT NULL DEFAULT 1, payment_delivery INT NOT NULL DEFAULT 1, payment_note TEXT NULL, payment_mode VARCHAR(16) NULL,
  payment_create_date DATETIME NULL, payment_update_date DATETIME NULL, payment_ip VARCHAR(64) NULL, payment_extra VARCHAR(255) NULL,
  payment_bank INT NOT NULL DEFAULT 0, payment_gateway_object_id VARCHAR(255) NULL,
  UNIQUE KEY uq_obj (payment_method, payment_gateway_object_id), UNIQUE KEY uq_txn (payment_method, payment_gateway_txn_id)) ENGINE=InnoDB');
$db->exec('CREATE TABLE payments_bonus (id INT AUTO_INCREMENT PRIMARY KEY, bonus_method INT NOT NULL, bonus_from DECIMAL(20,8) NOT NULL, bonus_amount DECIMAL(20,8) NOT NULL, bonus_type INT NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE client_report (id INT AUTO_INCREMENT PRIMARY KEY, client_id INT NOT NULL, action VARCHAR(255) NOT NULL, report_ip VARCHAR(64) NOT NULL, report_date DATETIME NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE referral_awards (source_payment_id INT NOT NULL PRIMARY KEY, referrer_id INT NOT NULL, referred_id INT NOT NULL, amount DECIMAL(20,8) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');

$db->exec("INSERT INTO clients (client_id, balance, referral_code) VALUES (1, 0, 'REFCODE1')");
$db->exec("INSERT INTO clients (client_id, balance, referral) VALUES (2, 0, 'REFCODE1')");
$db->exec("INSERT INTO payment_methods VALUES (44, 'Billplz', '{\"api_key\":\"k\",\"collection_id\":\"c1\"}')");
$db->exec("INSERT INTO payment_methods VALUES (40, 'ToyyibPay', '{\"secret_key\":\"s\",\"sandbox_mode\":1}')");
$settings = ['currency' => 'MYR', 'referral' => 2, 'ref_bonus' => 10];

function newPayment(PDO $db, int $method, string $extra, string $object): int
{
    $q = $db->prepare("INSERT INTO payments SET client_id=2, payment_amount=10, payment_requested_amount=10, payment_fee_amount=0,
        payment_charged_amount=10, payment_gateway_amount=10, payment_currency='MYR', payment_gateway_currency='MYR',
        payment_exchange_rate=1, payment_method=:m, payment_status=1, payment_delivery=1, payment_extra=:e, payment_gateway_object_id=:o");
    $q->execute(['m' => $method, 'e' => $extra, 'o' => $object]);
    return (int) $db->lastInsertId();
}
function balance(PDO $db, int $id): float
{
    $q = $db->prepare('SELECT balance FROM clients WHERE client_id=:id');
    $q->execute(['id' => $id]);
    return (float) $q->fetchColumn();
}
function expect($cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    echo "PASS: $label\n";
}

$paidBill = static fn($key, $id) => ['id' => 'bill1', 'collection_id' => 'c1', 'reference_1' => 'BP-abc', 'paid' => true, 'state' => 'paid', 'paid_amount' => 1000, 'paid_at' => 'now'];
$p1 = newPayment($db, 44, 'BP-abc', 'bill1');
expect(paymentSettleBillplz($db, 'bill1', $settings, $paidBill) === 'completed', 'billplz paid bill completes');
expect(abs(balance($db, 2) - 10.0) < 0.0001, 'payer credited 10.00');
expect(abs(balance($db, 1) - 1.0) < 0.0001, 'referrer credited 10 percent');
expect(paymentSettleBillplz($db, 'bill1', $settings, $paidBill) === 'duplicate', 'second settlement is a duplicate');
expect(abs(balance($db, 2) - 10.0) < 0.0001 && abs(balance($db, 1) - 1.0) < 0.0001, 'balances unchanged by duplicate');
expect((int) $db->query('SELECT COUNT(*) FROM referral_awards')->fetchColumn() === 1, 'one referral award row');

newPayment($db, 44, 'BP-def', 'bill2');
$wrongCollection = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'OTHER', 'reference_1' => 'BP-def', 'paid' => true, 'state' => 'paid', 'paid_amount' => 1000];
expect(paymentSettleBillplz($db, 'bill2', $settings, $wrongCollection) === 'error', 'wrong collection is rejected');
$unpaid = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'c1', 'reference_1' => 'BP-def', 'paid' => false, 'state' => 'due', 'paid_amount' => 0];
expect(paymentSettleBillplz($db, 'bill2', $settings, $unpaid) === 'unpaid', 'unpaid bill stays pending');
$wrongAmount = static fn($key, $id) => ['id' => 'bill2', 'collection_id' => 'c1', 'reference_1' => 'BP-def', 'paid' => true, 'state' => 'paid', 'paid_amount' => 500];
expect(paymentSettleBillplz($db, 'bill2', $settings, $wrongAmount) === 'error', 'underpaid bill is rejected');
expect(abs(balance($db, 2) - 10.0) < 0.0001, 'payer balance unchanged after rejections');
expect(paymentSettleBillplz($db, 'nope1234', $settings, $paidBill) === 'unknown_bill', 'unknown bill id');

newPayment($db, 40, 'TYP-1', 'CODE1');
$toyyibPaid = static fn($s, $c, $sb) => [['billCode' => 'CODE1', 'billpaymentStatus' => '1', 'billExternalReferenceNo' => 'TYP-1', 'billpaymentAmount' => '10.00', 'billpaymentInvoiceNo' => 'INV1']];
expect(paymentSettleToyyib($db, 'TYP-1', 'CODE1', $settings, $toyyibPaid) === 'completed', 'toyyib paid bill completes');
expect(paymentSettleToyyib($db, 'TYP-1', 'CODE1', $settings, $toyyibPaid) === 'duplicate', 'toyyib second settlement is a duplicate');
newPayment($db, 40, 'TYP-2', 'CODE2');
expect(paymentSettleToyyib($db, 'TYP-2', 'CODE9', $settings, $toyyibPaid) === 'error', 'toyyib bill code bound to another bill is rejected');
$toyyibOther = static fn($s, $c, $sb) => [['billCode' => 'CODE2', 'billpaymentStatus' => '1', 'billExternalReferenceNo' => 'TYP-OTHER', 'billpaymentAmount' => '10.00', 'billpaymentInvoiceNo' => 'INV2']];
expect(paymentSettleToyyib($db, 'TYP-2', 'CODE2', $settings, $toyyibOther) === 'unpaid', 'toyyib row for a different order reference is ignored');
echo "payment_settle_test: all checks passed\n";
