<?php
/** Managed account guard: prepaid accounts cannot go negative; credit accounts stay within their limit. */
function walletGuardClause(PDO $conn, string $name): ?string
{
    $mysql = stripos((string)$conn->getAttribute(PDO::ATTR_SERVER_VERSION), 'MariaDB') === false;
    $clause = $mysql ? "IF(tc.ENFORCED='YES',cc.CHECK_CLAUSE,'disabled')" : 'cc.CHECK_CLAUSE';
    $q=$conn->prepare("SELECT $clause FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME='clients' AND tc.CONSTRAINT_TYPE='CHECK' AND tc.CONSTRAINT_NAME=:name");
    $q->execute(['name'=>$name]); $clause=$q->fetchColumn(); return $clause === false ? null : (string)$clause;
}
function walletGuardNormalized(string $clause): string
{
    // MySQL adds character-set introducers, quote escapes and parentheses.
    $sql = strtolower($clause);
    $sql = str_replace(["\\'2\\'", "\\'1\\'"], ["'2'", "'1'"], $sql);
    $sql = (string)preg_replace("/_utf8(?:mb[34])?(?='[12]')/", '', $sql);
    $sql = (string)preg_replace('/[\s`]+/', '', $sql);
    $sql = str_replace('-(debit_limit)', '-debit_limit', $sql);

    // Fold only redundant parentheses. The OR must stay grouped so the debit
    // limit applies to both account types.
    $prepaid = "balance_type='2'andbalance>=0";
    $credit = "balance_type='1'andbalance>=-debit_limit";
    $either = "({$prepaid}or{$credit})";
    $full = "debit_limit>=0and$either";
    $terms = ['debit_limit>=0', "balance_type='2'", 'balance>=0',
        "balance_type='1'", 'balance>=-debit_limit', $prepaid, $credit, $either, $full];
    do {
        $before = $sql;
        foreach ($terms as $term) $sql = str_replace("($term)", $term, $sql);
    } while ($before !== $sql);
    return $sql;
}

function walletGuardMatches(string $clause): bool
{
    return walletGuardNormalized($clause) ===
        "debit_limit>=0and(balance_type='2'andbalance>=0orbalance_type='1'andbalance>=-debit_limit)";
}

function walletGuardReady(PDO $conn): bool
{
    $guard=walletGuardClause($conn,'clients_balance_credit_guard');
    return $guard !== null && walletGuardMatches($guard) && walletGuardClause($conn,'clients_balance_non_negative') === null;
}
function migration_20261121_wallet_credit_guard(PDO $conn): void
{
    if (walletGuardReady($conn)) return;
    $existing=walletGuardClause($conn,'clients_balance_credit_guard');
    if ($existing !== null && !walletGuardMatches($existing)) throw new RuntimeException('Unexpected credit guard definition; inspect it before retrying.');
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
