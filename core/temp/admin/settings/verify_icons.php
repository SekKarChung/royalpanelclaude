<?php
/**
 * Icon Verification Script for Integrations
 * Run this script to verify all integration icons exist
 */

require_once __DIR__ . '/../../../../int/int.php';

// Define expected icons based on integration IDs
$expectedIcons = [
    1 => ['name' => 'Beamer', 'file' => 'Beamer.svg'],
    2 => ['name' => 'Getsitecontrol', 'file' => 'Getsitecontrol.svg'],
    3 => ['name' => 'Google Analytics', 'file' => 'Google Analytics.svg'],
    4 => ['name' => 'Google Tag Manager', 'file' => 'Google Tag manager.svg'],
    5 => ['name' => 'JivoChat', 'file' => 'JivoChat.svg'],
    6 => ['name' => 'Onesignal', 'file' => 'Onesignal.svg'],
    7 => ['name' => 'Push Alert', 'file' => 'Push alert.svg'],
    8 => ['name' => 'Smartsupp', 'file' => 'Smartsupp.svg'],
    9 => ['name' => 'Tawk.to', 'file' => 'Tawk.to.svg'],
    10 => ['name' => 'Tidio', 'file' => 'Tidio.svg'],
    11 => ['name' => 'Zendesk', 'file' => 'Zendesk Chat.svg'],
    12 => ['name' => 'GetButton', 'file' => 'Getbutton.svg'],
    13 => ['name' => 'reCAPTCHA', 'file' => 'reCAPTCHA.svg'],
    14 => ['name' => 'SEO Settings', 'file' => 'Seo settings.png'],
    29 => ['name' => 'WhatsApp', 'file' => 'whatsapp.svg'],
    30 => ['name' => 'AnnounceKit', 'file' => 'announcekit.svg'],
    31 => ['name' => 'Crisp', 'file' => 'crisp.svg'],
    32 => ['name' => 'Facebook Chat', 'file' => 'facebook-chat.svg'],
    33 => ['name' => 'Telegram', 'file' => 'telegram.svg'],
];

$iconDir = __DIR__ . '/../../../../assets/images/integrations/';
$missingIcons = [];
$foundIcons = [];

foreach ($expectedIcons as $id => $info) {
    $path = $iconDir . $info['file'];
    if (file_exists($path)) {
        $foundIcons[] = "✓ ID {$id}: {$info['name']} ({$info['file']})";
    } else {
        $missingIcons[] = "✗ ID {$id}: {$info['name']} ({$info['file']}) - MISSING";
    }
}

// Get actual files in directory
$actualFiles = array_diff(scandir($iconDir), ['.', '..']);

// Report
header('Content-Type: text/plain');
echo "=== Integration Icon Verification ===\n\n";
echo "Found Icons (" . count($foundIcons) . "):\n";
foreach ($foundIcons as $icon) {
    echo "  {$icon}\n";
}
echo "\n";
echo "Missing Icons (" . count($missingIcons) . "):\n";
foreach ($missingIcons as $icon) {
    echo "  {$icon}\n";
}
echo "\n";
echo "Actual Files in {$iconDir}:\n";
foreach ($actualFiles as $file) {
    echo "  - {$file}\n";
}
