<?php
/**
 * Every INSERT INTO orders must set each NOT NULL column that has no default.
 * MySQL 8 runs in STRICT_TRANS_TABLES mode, where a missing column fails the
 * insert (error 1364) instead of getting an implicit '' or 0.
 * Run: php tests/backend/order_insert_columns_test.php
 */
$root = dirname(__DIR__, 2);
$failures = 0;

$schema = (string) file_get_contents($root . '/db/schema.sql');
if (!preg_match('/CREATE TABLE IF NOT EXISTS `orders` \((.*?)\n\) ENGINE/s', $schema, $table)) {
    fwrite(STDERR, "FAIL  orders table not found in db/schema.sql\n");
    exit(1);
}
$required = [];
foreach (explode("\n", $table[1]) as $line) {
    if (preg_match('/^\s*`(\w+)`\s/', $line, $m)
        && stripos($line, 'NOT NULL') !== false
        && stripos($line, 'DEFAULT') === false
        && stripos($line, 'AUTO_INCREMENT') === false
        && stripos($line, 'GENERATED') === false) {
        $required[] = $m[1];
    }
}
if (!in_array('order_detail', $required, true) || !in_array('order_profit', $required, true)) {
    fwrite(STDERR, "FAIL  could not read the required orders columns from db/schema.sql\n");
    exit(1);
}

/** The PHP string literal that contains $offset, or null. */
function enclosingLiteral(string $src, int $offset): ?string
{
    $start = null;
    for ($i = $offset - 1; $i >= 0; $i--) {
        $c = $src[$i];
        if ($c === '"' || $c === "'") { $start = $i; break; }
    }
    if ($start === null) return null;
    $quote = $src[$start];
    for ($j = $offset; $j < strlen($src); $j++) {
        if ($src[$j] === '\\') { $j++; continue; }
        if ($src[$j] === $quote) return substr($src, $start + 1, $j - $start - 1);
    }
    return null;
}

/** Column names an INSERT statement sets; empty when they are built at runtime. */
function insertColumns(string $sql): array
{
    $sql = preg_replace('/--[^\n]*/', '', $sql);
    if (preg_match('/INSERT\s+INTO\s+`?orders`?\s*\(([^)]*)\)\s*VALUES/is', $sql, $m)) {
        return array_map(static fn($c) => trim($c, " \t\r\n`"), explode(',', $m[1]));
    }
    preg_match_all('/(?:\bSET|,)\s*`?(\w+)`?\s*=/i', $sql, $m);
    return $m[1];
}

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/core', FilesystemIterator::SKIP_DOTS));
$sites = 0;
foreach ($iterator as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if (substr($path, -4) !== '.php' || preg_match('#/core/(lib/(composer|twig|phpmailer)|google)/#', $path)) continue;
    $src = (string) file_get_contents($path);
    if (!preg_match_all('/INSERT\s+INTO\s+`?orders`?(?=[\s(])/i', $src, $hits, PREG_OFFSET_CAPTURE)) continue;
    $rel = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
    foreach ($hits[0] as [$text, $offset]) {
        $line = substr_count($src, "\n", 0, $offset) + 1;
        $sql = enclosingLiteral($src, $offset);
        $columns = $sql === null ? [] : insertColumns($sql);
        if ($columns === []) {
            // Column list built at runtime from a "$values = [ 'col' => ... ]" array.
            $before = substr($src, max(0, $offset - 6000), 6000);
            $arrayStart = strrpos($before, '$values = [');
            if ($arrayStart !== false) {
                preg_match_all("/'(\\w+)'\\s*=>/", substr($before, $arrayStart), $m);
                $columns = $m[1];
            }
        }
        $sites++;
        $missing = array_values(array_diff($required, $columns));
        $ok = $columns !== [] && $missing === [];
        echo ($ok ? 'PASS' : 'FAIL') . "  {$rel}:{$line}"
            . ($ok ? '' : ($columns === [] ? ' (columns not found)' : ' missing ' . implode(', ', $missing))) . "\n";
        if (!$ok) $failures++;
    }
}

if ($sites < 10) {
    echo "FAIL  only {$sites} INSERT INTO orders sites found; the scanner is not finding them\n";
    $failures++;
}
echo "\n{$sites} insert sites, {$failures} failing\n";
exit($failures > 0 ? 1 : 0);
