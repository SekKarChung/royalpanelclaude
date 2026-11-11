<?php
declare(strict_types=1);

class GuardStatement {
    public function __construct(private string $sql) {}
    public function execute(array $params = []): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT) {
        if (str_contains($this->sql, 'payment_methods WHERE id')) return ['method_extras' => '{"merchant_key":""}', 'method_type' => 1];
        return false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT): array {
        if (str_contains($this->sql, 'WHERE method_type=2')) return [[
            'id' => 43, 'method_type' => 2, 'method_visible' => 1, 'method_name' => 'Fixture',
            'method_extras' => '{"merchant_id":"fixture","secret_key":"fixture"}', 'method_min' => 5, 'method_max' => 100,
        ]];
        return [];
    }
}
class GuardConnection {
    public function prepare(string $sql): GuardStatement { return new GuardStatement($sql); }
    public function query(string $sql): GuardStatement { return new GuardStatement($sql); }
}
function paymentNormalizeAmount($value) { return is_numeric($value) ? (string)$value : null; }
function currencyConvertCodes($conn, $amount, $from, $to) {
    if ($GLOBALS['guardConversion'] === 'fail') throw new RuntimeException('rate unavailable');
    return (float)$GLOBALS['guardConversion'];
}
function siteCurrencyCode(): string { return 'USD'; }
function abcus(...$args): string { return '$'; }
function paymentCalculateAmounts(...$args) { throw new RuntimeException('GATEWAY_DISPATCH_REACHED'); }

function checkScenario($conversion, bool $shouldDispatch, string $expectedError = ''): void {
    $GLOBALS['guardConversion'] = $conversion;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SESSION = ['neira_userlogin' => 1, 'csrf_token' => 'fixture'];
    $_POST = ['csrf_token' => 'fixture', 'payment_type' => '43', 'payment_amount' => '10'];
    $user = ['client_type' => 2, 'sms_verify' => 2, 'mail_verify' => 2, 'client_id' => 1, 'access' => '{}'];
    $settings = ['sms_verify' => 1, 'mail_verify' => 1, 'site_currency' => 1];
    $languageArray = ['addfunds.title' => '', 'error.addfunds.online.min' => 'minimum {min}', 'error.addfunds.online.max' => 'maximum {max}'];
    $currency = ['name' => 'USD', 'symbol' => '$'];
    $conn = new GuardConnection(); $error = 0; $errorText = '';
    $dispatched = false;
    try { require __DIR__ . '/../../core/module/client/addfunds.php'; }
    catch (RuntimeException $e) {
        if ($e->getMessage() !== 'GATEWAY_DISPATCH_REACHED') throw $e;
        $dispatched = true;
    }
    if ($dispatched !== $shouldDispatch || (!$shouldDispatch && (!$error || !str_contains($errorText, $expectedError)))) {
        throw new RuntimeException('Unexpected initiation outcome for conversion ' . $conversion);
    }
}
checkScenario('fail', false, 'cannot be converted');
checkScenario(4, false, 'minimum');
checkScenario(101, false, 'maximum');
checkScenario(10, true);
echo "Payment initiation guard checks passed\n";
