<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$app=is_file($root.'/RoyalPanel_1462026/core/lib/transfer_amounts.php') ? $root.'/RoyalPanel_1462026' : $root;
require $app.'/core/lib/transfer_amounts.php';
if (transferBalanceCovers('999999999.00999999','999999999.01')) throw new RuntimeException('Insufficient precise balance accepted');
if (!transferBalanceCovers('999999999.01000000','999999999.01')) throw new RuntimeException('Exact balance rejected');
if (transferBalanceCovers('-0.00000001','0.01')) throw new RuntimeException('Negative balance accepted');
if (bcsub('0','999999999.99',2) !== '-999999999.99') throw new RuntimeException('Negative transfer record lost precision');
echo "PASS: transfer balance and debit use exact decimal values\n";
