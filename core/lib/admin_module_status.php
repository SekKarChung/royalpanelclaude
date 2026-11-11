<?php
declare(strict_types=1);

/** Atomically change a module and its related settings, with an accurate audit entry. */
function updateAdminModuleStatus(PDO $conn, int $moduleId, int $status, int $adminId, ?string $ip): void
{
    if ($moduleId < 1 || !in_array($status, [1, 2], true)) throw new InvalidArgumentException('Invalid module action.');
    $settingsColumns = [1 => 'referral', 2 => 'panel_selling', 3 => 'free_balance', 4 => 'ticket_system', 5 => 'guard_system_status', 6 => 'cache', 10 => 'google'];
    $conn->beginTransaction();
    try {
        $module = $conn->prepare('SELECT name, status FROM modules WHERE id=:id FOR UPDATE');
        $module->execute(['id' => $moduleId]);
        $row = $module->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new InvalidArgumentException('Unknown module.');
        if (isset($settingsColumns[$moduleId])) {
            $settings = $conn->query('SELECT id FROM settings WHERE id=1 FOR UPDATE');
            if (!$settings->fetchColumn()) throw new RuntimeException('Panel settings are unavailable.');
            $column = $settingsColumns[$moduleId];
            $updateSettings = $conn->prepare('UPDATE settings SET `' . $column . '`=:status WHERE id=1');
            $updateSettings->execute(['status' => $status]);
        }
        $update = $conn->prepare('UPDATE modules SET status=:status WHERE id=:id');
        $update->execute(['status' => $status, 'id' => $moduleId]);
        $audit = $conn->prepare('INSERT INTO module_audit (module_id,module_name,action,admin_id,ip_address,old_status,new_status) VALUES (:id,:name,:action,:admin,:ip,:old,:new)');
        $audit->execute(['id'=>$moduleId, 'name'=>$row['name'], 'action'=>$status === 2 ? 'enabled' : 'disabled', 'admin'=>$adminId, 'ip'=>$ip, 'old'=>(int)$row['status'], 'new'=>$status]);
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $e;
    }
}
