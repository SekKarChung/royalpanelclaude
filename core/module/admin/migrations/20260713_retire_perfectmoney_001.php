<?php
/**
 * Retire Perfect Money without deleting historical payment records.
 */
function migration_20260713_retire_perfectmoney_001(PDO $conn): void
{
    $statement = $conn->prepare(
        "UPDATE payment_methods
         SET method_type = 1, method_visible = 0
         WHERE LOWER(method_get) = 'perfectmoney'",
    );
    $statement->execute();
}
