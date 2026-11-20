<?php
declare(strict_types=1);
/** Lock a wallet and evaluate a child-panel price using exact decimal arithmetic. */
function childPanelPurchaseWallet(PDO|LoggedPDO $conn, int $clientId, string $price): array
{
    if (!$conn->inTransaction() || $clientId < 1 || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $price) || (int)$price > 2147483647) throw new InvalidArgumentException('Invalid child-panel price or transaction.');
    $query=$conn->prepare("SELECT CASE WHEN balance_type=2 THEN balance >= CAST(:price1 AS DECIMAL(20,8)) WHEN balance_type=1 THEN balance - CAST(:price2 AS DECIMAL(20,8)) >= -debit_limit ELSE 0 END AS affordable, balance - CAST(:price3 AS DECIMAL(20,8)) >= CAST('-999999999999.99999999' AS DECIMAL(20,8)) AND spent + CAST(:price4 AS DECIMAL(20,8)) <= CAST('999999999999.99999999' AS DECIMAL(20,8)) AS within_limits FROM clients WHERE client_id=:id FOR UPDATE");
    $query->execute(['price1'=>$price,'price2'=>$price,'price3'=>$price,'price4'=>$price,'id'=>$clientId]);
    $wallet=$query->fetch(PDO::FETCH_ASSOC);
    if (!$wallet) throw new RuntimeException('Client account not found.');
    return ['affordable'=>(int)$wallet['affordable'] === 1, 'within_limits'=>(int)$wallet['within_limits'] === 1];
}
function childPanelDebitPurchase(PDO|LoggedPDO $conn, int $clientId, string $price): void
{
    if (!$conn->inTransaction() || $clientId < 1 || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $price) || (int)$price > 2147483647) throw new InvalidArgumentException('Invalid child-panel price or transaction.');
    $update=$conn->prepare('UPDATE clients SET balance = balance - :balance_price, spent = spent + :spent_price WHERE client_id = :client_id');
    $update->execute(['balance_price'=>$price,'spent_price'=>$price,'client_id'=>$clientId]);
    if ($price !== '0' && $update->rowCount() !== 1) throw new RuntimeException('Balance update failed.');
}
