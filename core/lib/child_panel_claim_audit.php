<?php
declare(strict_types=1);
require_once __DIR__ . '/child_panels_page.php';

/** Review legacy claims without disclosing domains or modifying customer records. */
function childPanelClaimAudit(PDO $conn): array
{
    $result = ['invalid_domain'=>0, 'invalid_status'=>0, 'active_claim_mismatch'=>0, 'canceled_claim_present'=>0, 'orphan_client'=>0, 'duplicate_active_domains'=>0, 'sample_ids'=>[]];
    $duplicates = $conn->query("SELECT COUNT(*) FROM (SELECT LOWER(TRIM(TRAILING '.' FROM TRIM(panel_domain))) AS normalized_domain FROM child_panels WHERE panel_status <> 'canceled' GROUP BY normalized_domain HAVING COUNT(*) > 1) duplicates");
    $result['duplicate_active_domains'] = (int)$duplicates->fetchColumn();
    $rows = $conn->prepare('SELECT cp.id,cp.panel_domain,cp.panel_domain_claim,cp.panel_status,c.client_id AS owner FROM child_panels cp LEFT JOIN clients c ON c.client_id=cp.client_id WHERE cp.id > :after_id ORDER BY cp.id LIMIT 500');
    $after = 0;
    do {
        $rows->execute(['after_id'=>$after]);
        $batch = $rows->fetchAll(PDO::FETCH_ASSOC);
        foreach ($batch as $row) {
        $id=(int)$row['id']; $after=$id; $invalid=[];
        $normalized=childPanelsNormalizeDomain((string)$row['panel_domain']);
        if ($normalized === '') $invalid[]='invalid_domain';
        if (!in_array($row['panel_status'], childPanelsMutableStatuses(), true)) $invalid[]='invalid_status';
        if ($row['panel_status'] === 'canceled') {
            if ($row['panel_domain_claim'] !== null) $invalid[]='canceled_claim_present';
        } elseif ($normalized === '' || $row['panel_domain_claim'] !== $normalized) $invalid[]='active_claim_mismatch';
        if ($row['owner'] === null) $invalid[]='orphan_client';
        foreach ($invalid as $key) $result[$key]++;
        if ($invalid && count($result['sample_ids']) < 20) $result['sample_ids'][]=$id;
        }
    } while (count($batch) === 500);
    return $result;
}
function childPanelClaimAuditClean(array $audit): bool
{
    foreach ($audit as $key => $value) if ($key !== 'sample_ids' && $value !== 0) return false;
    return true;
}
