<?php
// Usage: php tools/fix_mojibake.php <file> [--write]
$file = $argv[1] ?? null;
$write = in_array('--write', $argv, true);
if (!$file || !is_file($file)) {
    fwrite(STDERR, "usage: php tools/fix_mojibake.php <file> [--write]\n");
    exit(2);
}
$src = file_get_contents($file);
$pattern = '/(?:[\x{00C2}-\x{00F4}][\x{0080}-\x{00BF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}-\x{203A}\x{20AC}\x{2122}]+)+/u';
$fixed = 0;
$skipped = 0;
$out = preg_replace_callback($pattern, function ($m) use (&$fixed, &$skipped) {
    $bytes = mb_convert_encoding($m[0], 'Windows-1252', 'UTF-8');
    if ($bytes !== false && $bytes !== '' && $bytes !== $m[0] && mb_check_encoding($bytes, 'UTF-8')) {
        $fixed++;
        return $bytes;
    }
    $skipped++;
    return $m[0];
}, $src);
echo basename($file) . ": fixed=$fixed skipped=$skipped\n";
if ($write && $fixed > 0) {
    file_put_contents($file, $out);
    echo "written\n";
}
