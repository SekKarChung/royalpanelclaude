<?php
/** Restore missing core controls from existing settings without altering existing modules. */
require_once __DIR__ . '/../../../lib/core_module_definitions.php';
function coreModulesReady(PDO $conn): bool
{
    $settingsCount = (int)$conn->query('SELECT COUNT(*) FROM settings')->fetchColumn();
    if ($settingsCount === 0) return (int)$conn->query('SELECT COUNT(*) FROM clients')->fetchColumn() === 0;
    if ($settingsCount !== 1 || !(int)$conn->query('SELECT COUNT(*) FROM settings WHERE id=1')->fetchColumn()) return false;
    return (int)$conn->query('SELECT COUNT(*) FROM modules WHERE id BETWEEN 1 AND 6')->fetchColumn() === 6;
}
function migration_20261119_core_modules(PDO $conn): void
{
    if (coreModulesReady($conn)) return;
    $conn->beginTransaction();
    try {
        $settings = $conn->query('SELECT referral,panel_selling,free_balance,ticket_system,guard_system_status,cache FROM settings WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
        if (!$settings || (int)$conn->query('SELECT COUNT(*) FROM settings')->fetchColumn() !== 1) throw new RuntimeException('Panel settings are not suitable for core module recovery.');
        $existing = array_map('intval', $conn->query('SELECT id FROM modules WHERE id BETWEEN 1 AND 6 FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
        $insert = $conn->prepare('INSERT INTO modules (id,name,description,ajax_name,status,mod_sec) VALUES (:id,:name,:description,:ajax,:status,1)');
        foreach (coreModuleDefinitions() as $id => [$name,$description,$ajax,$column]) {
            if (in_array($id, $existing, true)) continue;
            $rawStatus = (string)$settings[$column];
            if (!in_array($rawStatus, ['1','2'], true)) throw new RuntimeException('Invalid setting for missing core module ' . $id . '; inspect it before retrying.');
            $insert->execute(['id'=>$id,'name'=>$name,'description'=>$description,'ajax'=>$ajax,'status'=>(int)$rawStatus]);
        }
        if (!coreModulesReady($conn)) throw new RuntimeException('Core module recovery did not complete.');
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $e;
    }
}
