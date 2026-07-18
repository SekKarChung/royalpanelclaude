<?php
declare(strict_types=1);

/** Whether the optional Mass Order Formatter module is enabled. */
function massOrderFormatterModuleEnabled($conn): bool
{
    $statement = $conn->prepare('SELECT status FROM modules WHERE id = 14 LIMIT 1');
    $statement->execute();

    return (int) $statement->fetchColumn() === 2;
}
