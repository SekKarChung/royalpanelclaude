<?php
declare(strict_types=1);
if (!defined('PATH')) define('PATH', realpath(__DIR__ . '/../..'));
function route($part) { return ''; }
function site_url($part = '') { return '/' . ltrim((string)$part, '/'); }
$user = ['admin_theme'=>1, 'access'=>['admin_access'=>false]];
$settings = ['site_name'=>'Fixture </title><script>alert(1)</script>'];
$_SESSION = ['csrf_token'=>'test', 'neira_adminlogin'=>0];
$dir = realpath(__DIR__ . '/../../core/temp/admin');
chdir($dir);
foreach (['orders', 'dripfeeds', 'subscriptions'] as $name) {
    $source = file_get_contents($dir . '/' . $name . '.php');
    $end = strpos($source, "unset(\$adminPageHead); ?>");
    if ($end === false) throw new RuntimeException('Missing header handoff for ' . $name);
    $prefix = substr($source, 0, $end + strlen("unset(\$adminPageHead); ?>"));
    ob_start(); eval('?>' . $prefix); $html = ob_get_clean();
    $head = strpos($html, '<head>'); $endHead = strpos($html, '</head>');
    $tableCss = strpos($html, $name === 'subscriptions' ? 'SUBSCRIPTIONS TABLE' : '/assets/css/admin/tables.css');
    $globalCss = strpos($html, '/assets/css/admin/bootstrap.css');
    if (strpos($html, '<!DOCTYPE html>') !== 0 || $head === false || $endHead === false || $tableCss === false || !($head < $tableCss && $tableCss < $globalCss && $globalCss < $endHead)) {
        throw new RuntimeException('Malformed or reordered document head for ' . $name);
    }
    if ($name === 'orders' && !(strpos($html, 'flatpickr.min.css') < $endHead)) throw new RuntimeException('Orders datepicker missing from head');
    if (strpos($html, 'Fixture &lt;/title&gt;&lt;script&gt;alert(1)&lt;/script&gt;') === false) throw new RuntimeException('Site name is not escaped in title');
    echo "PASS: $name emits its assets inside the document head\n";
}
