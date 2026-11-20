<?php
declare(strict_types=1);
require_once __DIR__ . '/child_panels_page.php';

/** Cancel one panel and refund its exact stored price in a single transaction. */
function cancelChildPanel(PDO|LoggedPDO $conn, int $id, string $ip): string
{
    if ($id < 1) throw new DomainException('Invalid panel ID.');
    $conn->beginTransaction();
    try {
        $stmt=$conn->prepare('SELECT client_id,panel_status,panel_price FROM child_panels WHERE id=:id FOR UPDATE');
        $stmt->execute(['id'=>$id]); $panel=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$panel) throw new DomainException('Panel not found.');
        if (!childPanelsCanTransition((string)$panel['panel_status'],'canceled')) throw new DomainException('This panel cannot be canceled from its current status.');
        $refund=(string)$panel['panel_price'];
        if (!preg_match('/\A\d{1,11}(?:\.\d{1,4})?\z/', $refund)) throw new RuntimeException('Panel price is invalid.');
        $client=$conn->prepare('SELECT client_id FROM clients WHERE client_id=:id FOR UPDATE');
        $client->execute(['id'=>(int)$panel['client_id']]);
        if (!$client->fetchColumn()) throw new RuntimeException('Panel owner is unavailable.');
        $overflow=$conn->prepare("SELECT balance + CAST(:amount AS DECIMAL(20,8)) > CAST('999999999999.99999999' AS DECIMAL(20,8)) FROM clients WHERE client_id=:id");
        $overflow->execute(['amount'=>$refund,'id'=>(int)$panel['client_id']]);
        if ((int)$overflow->fetchColumn() !== 0) throw new RuntimeException('Refund exceeds the account balance limit.');
        $update=$conn->prepare("UPDATE child_panels SET panel_status='canceled',panel_domain_claim=NULL,panel_refund_amount=CAST(:amount AS DECIMAL(15,4)),panel_refunded_at=NOW() WHERE id=:id");
        $update->execute(['amount'=>$refund,'id'=>$id]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Panel cancellation failed.');
        $credit=$conn->prepare('UPDATE clients SET balance=balance+CAST(:balance_refund AS DECIMAL(20,8)), spent=GREATEST(0,spent-CAST(:spent_refund AS DECIMAL(20,8))) WHERE client_id=:id');
        $credit->execute(['balance_refund'=>$refund,'spent_refund'=>$refund,'id'=>(int)$panel['client_id']]);
        $report=$conn->prepare('INSERT INTO client_report (client_id,action,report_ip,report_date) VALUES (:id,:action,:ip,NOW())');
        $report->execute(['id'=>(int)$panel['client_id'],'action'=>"Child panel #{$id} canceled and {$refund} refunded.",'ip'=>$ip]);
        if ($report->rowCount() !== 1) throw new RuntimeException('Refund audit insert failed.');
        $conn->commit();
        return $refund;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $e;
    }
}
