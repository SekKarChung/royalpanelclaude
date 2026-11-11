<?php
require_once __DIR__ . "/currency.php";

/** Resolve configuration identically in web requests and standalone workers. */
function paymentBaseCurrency($conn): string
{
    $code = $conn->query('SELECT c.name FROM settings s JOIN currency c ON c.id=s.site_currency WHERE s.id=1')->fetchColumn();
    $code = currencyNormaliseCode($code);
    if ($code === '') throw new RuntimeException('The configured base currency is unavailable.');
    return $code;
}

function paymentMinorUnits(float $amount, string $currency): int
{
    $zero = ['BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'];
    $scale = in_array(strtoupper($currency), $zero, true) ? 1 : (in_array(strtoupper($currency), ['BHD','JOD','KWD','OMR','TND'], true) ? 1000 : 100);
    if (!is_finite($amount) || $amount < 0) throw new InvalidArgumentException('Invalid gateway amount.');
    return (int) round($amount * $scale);
}

/** Stripe charges use hundredths for ISK/UGX but require whole currency units. */
function paymentStripeMinorUnits(float $amount, string $currency): int
{
    if (!is_finite($amount) || $amount < 0) throw new InvalidArgumentException('Invalid Stripe amount.');
    $currency = strtoupper($currency);
    if (in_array($currency, ['ISK', 'UGX'], true)) return (int) round($amount) * 100;
    $zero = ['BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','VND','VUV','XAF','XOF','XPF'];
    return (int) round($amount * (in_array($currency, $zero, true) ? 1 : 100));
}

function paymentStripeVerifiedAmount(string $currency, int $minor): float
{
    $currency = strtoupper($currency);
    if ($minor < 0 || (in_array($currency, ['ISK', 'UGX'], true) && $minor % 100 !== 0)) {
        throw new InvalidArgumentException('Invalid Stripe minor-unit amount.');
    }
    $zero = ['BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','VND','VUV','XAF','XOF','XPF'];
    return in_array($currency, $zero, true) ? (float) $minor : $minor / 100;
}


