<?php
require_once __DIR__ . '/../../core/lib/provider_transport.php';
// Compatibility entry point; transport, TLS and response decoding are shared.
class SMMApi extends \RoyalPanel\Provider\Api
{
    public function __construct() { parent::__construct([CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 5], false); }
}
class socialsmedia_api extends \RoyalPanel\Provider\JsonApi
{
    public function __construct() { parent::__construct([CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 5]); }
}
