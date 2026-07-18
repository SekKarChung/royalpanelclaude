<?php
/** Adds the client-side Mass Order Formatter module. */

$module = $conn->prepare(
    "INSERT IGNORE INTO modules (id, name, description, ajax_name, status, mod_sec)
     VALUES (14, :name, :description, '', 1, 1)",
);
$module->execute([
    'name' => 'Mass Order Formatter',
    'description' => 'Lets customers turn a list of links into editable mass-order rows, then copy or export the formatted result.',
]);

echo "[OK] Mass Order Formatter module is available.\n";
