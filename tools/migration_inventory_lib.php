<?php
/** Classify every migration-directory PHP/SQL file without executing it. */
function migrationInventoryProblems(string $directory, array $registry, array $inventory): array
{
    $problems = [];
    $classified = [];
    $superseded = $inventory['superseded'] ?? [];
    if (!is_array($superseded)) { $problems[] = 'Invalid inventory category: superseded'; $superseded = []; }
    foreach ($superseded as $legacy => $replacement) {
        if (!is_string($replacement) || !isset($registry[$replacement])) $problems[] = "Unregistered replacement for: {$legacy}";
    }
    foreach (['registered' => array_keys($registry), 'support' => $inventory['support'] ?? [], 'superseded' => array_keys($superseded), 'manual_review' => $inventory['manual_review'] ?? []] as $category => $files) {
        if (!is_array($files)) { $problems[] = "Invalid inventory category: $category"; continue; }
        foreach ($files as $file) {
            if (!is_string($file) || basename($file) !== $file || !preg_match('/\A[a-zA-Z0-9_-]+\.(php|sql)\z/', $file)) {
                $problems[] = "Invalid filename in $category";
                continue;
            }
            if (isset($classified[$file])) $problems[] = "Multiple classifications: $file";
            $classified[$file] = $category;
            if (!is_file($directory . DIRECTORY_SEPARATOR . $file)) $problems[] = "Missing classified file: $file";
        }
    }
    $entries = scandir($directory);
    if ($entries === false) return array_merge($problems, ['Cannot scan migration directory']);
    foreach ($entries as $file) {
        if (preg_match('/\.(php|sql)\z/i', $file) && is_file($directory . DIRECTORY_SEPARATOR . $file) && !isset($classified[$file])) {
            $problems[] = "Unclassified migration file: $file";
        }
    }
    return $problems;
}
