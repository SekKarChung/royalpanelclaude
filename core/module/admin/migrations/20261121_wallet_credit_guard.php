<?php
/** Managed account guard: prepaid accounts cannot go negative; credit accounts stay within their limit. */
function walletGuardClause(PDO $conn, string $name): ?string
{
    $q=$conn->prepare("SELECT cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME='clients' AND tc.CONSTRAINT_TYPE='CHECK' AND tc.CONSTRAINT_NAME=:name");
    $q->execute(['name'=>$name]); $clause=$q->fetchColumn(); return $clause === false ? null : (string)$clause;
}
function walletGuardNormalized(string $clause): string
{
    // Parentheses and whitespace vary between MySQL and MariaDB renderings.
    return strtolower((string)preg_replace('/[\\s`()]+/', '', $clause));
}
function walletGuardReady(PDO $conn): bool
{
    $guard=walletGuardClause($conn,'clients_balance_credit_guard');
    $expected="debit_limit>=0andbalance_type='2'andbalance>=0orbalance_type='1'andbalance>=-debit_limit";
    return $guard !== null && walletGuardNormalized($guard) === $expected && walletGuardClause($conn,'clients_balance_non_negative') === null;
}
function migration_20261121_wallet_credit_guard(PDO $conn): void
{
    if (walletGuardReady($conn)) return;
    $existing=walletGuardClause($conn,'clients_balance_credit_guard');
    $expected="debit_limit>=0andbalance_type='2'andbalance>=0orbalance_type='1'andbalance>=-debit_limit";
    if ($existing !== null && walletGuardNormalized($existing) !== $expected) throw new RuntimeException('Unexpected credit guard definition; inspect it before retrying.');
    $legacy=walletGuardClause($conn,'clients_balance_non_negative');
    if ($legacy !== null && walletGuardNormalized($legacy) !== 'balance>=0') throw new RuntimeException('Unexpected legacy balance guard; inspect it before retrying.');
    $invalid=(int)$conn->query("SELECT COUNT(*) FROM clients WHERE debit_limit < 0 OR balance_type NOT IN ('1','2') OR (balance_type='2' AND balance < 0) OR (balance_type='1' AND balance < -debit_limit)")->fetchColumn();
    if ($invalid !== 0) throw new RuntimeException('Existing account balances or credit limits require reconciliation before migration.');
    if ($existing === null) $conn->exec("ALTER TABLE clients ADD CONSTRAINT clients_balance_credit_guard CHECK (debit_limit >= 0 AND ((balance_type = '2' AND balance >= 0) OR (balance_type = '1' AND balance >= -debit_limit)))");
    if ($legacy !== null) {
        $version=(string)$conn->getAttribute(PDO::ATTR_SERVER_VERSION);
        $drop=stripos($version,'mariadb') !== false ? 'DROP CONSTRAINT' : 'DROP CHECK';
        $conn->exec('ALTER TABLE clients ' . $drop . ' `clients_balance_non_negative`');
    }
    if (!walletGuardReady($conn)) throw new RuntimeException('Wallet credit guard postcondition failed.');
}
