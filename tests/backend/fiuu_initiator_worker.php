<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../../core/lib/payment_flow.php';
$conn = backend_test_connection();
$user = ['client_id'=>2, 'balance'=>0, 'first_name'=>'Fixture', 'last_name'=>'User', 'email'=>'payer@example.invalid', 'telephone'=>'0123456789'];
$method = ['id'=>46];
$extra = ['merchant_id'=>'merchant123', 'verify_key'=>'verify789', 'secret_key'=>'secret456', 'sandbox_mode'=>1];
$currency = ['name'=>'MYR'];
$amounts = paymentCalculateAmounts('10.00', 0);
require __DIR__ . '/../../core/module/client/payment_handlers/fiuu.php';
