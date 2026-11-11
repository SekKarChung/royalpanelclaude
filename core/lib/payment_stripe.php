<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Older integration used the account version. Do not silently adopt the SDK's new default.
\Stripe\Stripe::setApiVersion(null);

/** Preserve the account API version unless the owner explicitly pins one. */
function paymentStripeClient(array $extras): \Stripe\StripeClient
{
    $key = trim((string)($extras['stripe_secret_key'] ?? ''));
    if ($key === '') throw new RuntimeException('Stripe secret key is missing.');
    $version = trim((string)($extras['stripe_api_version'] ?? ''));
    return new \Stripe\StripeClient([
        'api_key'=>$key,
        'stripe_version'=>$version === '' ? null : $version,
        'max_network_retries'=>0,
    ]);
}
