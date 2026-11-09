<?php
// Retired: this legacy callback credited balances without verifying the gateway.
http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
exit('Gone');
