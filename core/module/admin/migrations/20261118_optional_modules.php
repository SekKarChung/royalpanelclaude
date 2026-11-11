<?php
/** Restore missing optional-module definitions without enabling features or changing existing rows. */
function optionalModuleDefinitions(): array
{
    return [
        7 => ['User level system', 'Offers customer benefits according to spending.', 'module_level'],
        8 => ['Updates', 'Publishes service updates for customers.', 'module_updates'],
        9 => ['Assignment', 'Allows tickets to be assigned to staff.', ''],
        10 => ['Google sign in', 'Allows configured Google sign in.', 'module_google_signin'],
        11 => ['Payment invoices', 'Makes payment invoices available to customers.', 'module_invoices'],
        12 => ['Completed Orders', 'Displays completed orders for customers.', 'module_completed_orders'],
        13 => ['Scheduled Orders', 'Allows customers to schedule orders.', ''],
        14 => ['Mass Order Formatter', 'Formats links into mass-order rows.', ''],
    ];
}
function optionalModulesReady(PDO $conn): bool
{
    $rows = $conn->query('SELECT id, name, ajax_name FROM modules WHERE id BETWEEN 7 AND 14')->fetchAll(PDO::FETCH_ASSOC);
    $expected = optionalModuleDefinitions();
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        if (!isset($expected[$id]) || strcasecmp(trim($row['name']), $expected[$id][0]) !== 0 || $row['ajax_name'] !== $expected[$id][2]) return false;
        unset($expected[$id]);
    }
    return $expected === [];
}
function migration_20261118_optional_modules(PDO $conn): void
{
    $existing = $conn->query('SELECT id, name, ajax_name FROM modules WHERE id BETWEEN 7 AND 14')->fetchAll(PDO::FETCH_ASSOC);
    $definitions = optionalModuleDefinitions();
    foreach ($existing as $row) {
        $id = (int)$row['id'];
        if (strcasecmp(trim($row['name']), $definitions[$id][0]) !== 0 || $row['ajax_name'] !== $definitions[$id][2]) throw new RuntimeException('Module ID ' . $id . ' has a conflicting definition; inspect it before retrying.');
    }
    $insert = $conn->prepare('INSERT INTO modules (id,name,description,ajax_name,status,mod_sec) VALUES (:id,:name,:description,:ajax,1,1)');
    $existingIds = array_column($existing, 'id');
    foreach ($definitions as $id => [$name, $description, $ajax]) {
        if (!in_array($id, array_map('intval', $existingIds), true)) $insert->execute(['id'=>$id, 'name'=>$name, 'description'=>$description, 'ajax'=>$ajax]);
    }
    if (!optionalModulesReady($conn)) throw new RuntimeException('Optional module definitions are incomplete.');
}
