<?php
declare(strict_types=1);
/**
 * Admin actions a child panel is never allowed to perform, whatever
 * permissions its administrators grant themselves.
 *
 * A child panel shares the main panel's code and files, so it must not edit
 * theme templates on disk, and it resells only the main panel's services, so
 * it must not add, repoint or delete providers or sell child panels itself.
 */

/** Returns a short reason when the admin request must be refused, otherwise null. */
function childPanelGuardDenial(array $route, string $method, array $post): ?string
{
    $r1 = strtolower((string) ($route[1] ?? ''));
    $r2 = strtolower((string) ($route[2] ?? ''));
    $r3 = strtolower((string) ($route[3] ?? ''));
    $r4 = strtolower((string) ($route[4] ?? ''));

    if (in_array($r1, ['child-panels', 'manager'], true)) {
        return 'This section is not available on a child panel.';
    }
    if ($r1 === 'settings' && $r2 === 'providers' && in_array($r3, ['new', 'edit', 'delete'], true)) {
        return 'A child panel uses only the main panel as its provider.';
    }
    if ($r1 === 'settings' && $r2 === 'modules' && $r3 === 'module_child') {
        return 'A child panel cannot sell child panels.';
    }
    if ($r1 === 'appearance' && $r2 === 'themes' && $r4 !== 'builder' && array_key_exists('code', $post)) {
        return 'Theme files are shared and cannot be edited from a child panel. Use the visual builder.';
    }
    if ($r1 === 'ajax_data') {
        $action = strtolower(trim((string) ($post['action'] ?? '')));
        if (in_array($action, ['new_provider', 'edit_provider', 'module_child'], true)) {
            return 'This action is not available on a child panel.';
        }
    }
    return null;
}
