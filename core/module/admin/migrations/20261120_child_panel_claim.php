<?php
/** Widen the exact unique claim to match the validated DNS hostname limit. */
require_once __DIR__ . '/index_cleanup_helpers.php';
function childPanelClaimDefinition(PDO $conn): ?array
{
    $row = $conn->query("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='child_panels' AND COLUMN_NAME='panel_domain_claim'")->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
function childPanelClaimReady(PDO $conn): bool
{
    $c = childPanelClaimDefinition($conn);
    return $c !== null && strtolower($c['DATA_TYPE']) === 'varchar' && (int)$c['CHARACTER_MAXIMUM_LENGTH'] === 253 && $c['IS_NULLABLE'] === 'YES'
        && indexMatches($conn, 'child_panels', 'uq_child_panels_domain_claim', ['panel_domain_claim'], true);
}
function migration_20261120_child_panel_claim(PDO $conn): void
{
    if (childPanelClaimReady($conn)) return;
    $c = childPanelClaimDefinition($conn);
    if ($c === null || strtolower($c['DATA_TYPE']) !== 'varchar' || (int)$c['CHARACTER_MAXIMUM_LENGTH'] !== 191 || $c['IS_NULLABLE'] !== 'YES' || !in_array($c['COLUMN_DEFAULT'], [null, 'NULL'], true) || $c['EXTRA'] !== '' || $c['COLUMN_COMMENT'] !== '' || !indexMatches($conn, 'child_panels', 'uq_child_panels_domain_claim', ['panel_domain_claim'], true)) throw new RuntimeException('Unexpected child-panel claim definition; inspect it before retrying.');
    $charset = (string)$c['CHARACTER_SET_NAME']; $collation = (string)$c['COLLATION_NAME'];
    if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $charset) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $collation)) throw new RuntimeException('Invalid child-panel claim collation.');
    $conn->exec("ALTER TABLE child_panels ROW_FORMAT=DYNAMIC, MODIFY panel_domain_claim VARCHAR(253) CHARACTER SET `{$charset}` COLLATE `{$collation}` NULL DEFAULT NULL");
    if (!childPanelClaimReady($conn)) throw new RuntimeException('Child-panel claim migration postcondition failed.');
}
