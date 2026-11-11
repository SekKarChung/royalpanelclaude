<?php
declare(strict_types=1);
/** Compare an exact wallet balance with a validated transfer amount. */
function transferBalanceCovers(string $balance, string $amount): bool
{
    return bccomp($balance, $amount, 8) >= 0;
}
