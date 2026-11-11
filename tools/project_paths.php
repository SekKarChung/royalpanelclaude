<?php
/** Resolve the application in the organized repository and in a deployed image. */
function royalpanelApplicationRoot(): string
{
    $root = dirname(__DIR__);
    $nested = $root . DIRECTORY_SEPARATOR . 'RoyalPanel_1462026';
    if (is_file($nested . '/core/lib/install.php')) return $nested;
    if (is_file($root . '/core/lib/install.php')) return $root;
    throw new RuntimeException('Cannot locate the RoyalPanel application directory.');
}
