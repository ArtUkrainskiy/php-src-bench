<?php
// large-string.php <length> <call> — runs one grapheme call on an ASCII string of <length> bytes that ends
// in "xyz", and prints the result and the intl error name. <call> is an index into $calls, or "count".
// One call per process, so a crash in one call doesn't hide the others. large-string.sh runs every call
// on 2^31 + 8 and 2^32 + 3 bytes. Needs up to about 13 GB of memory: run with -d memory_limit=-1.
[, $length, $call] = $argv + [null, '0', 'count'];
$calls = [
    'grapheme_strlen($s)' => fn($s) => grapheme_strlen($s),
    "grapheme_strpos(\$s, 'xyz', 1)" => fn($s) => grapheme_strpos($s, 'xyz', 1),
    "grapheme_stripos(\$s, 'XYZ', 1)" => fn($s) => grapheme_stripos($s, 'XYZ', 1),
    "grapheme_stripos(\$s, 'XYZ', -10)" => fn($s) => grapheme_stripos($s, 'XYZ', -10),
    "grapheme_strrpos(\$s, 'a', 1)" => fn($s) => grapheme_strrpos($s, 'a', 1),
    "grapheme_strrpos(\$s, 'a', -10)" => fn($s) => grapheme_strrpos($s, 'a', -10),
    "grapheme_strripos(\$s, 'A', -10)" => fn($s) => grapheme_strripos($s, 'A', -10),
    'grapheme_substr($s, 1, 3)' => fn($s) => grapheme_substr($s, 1, 3),
    "grapheme_strstr(\$s, 'xyz')" => fn($s) => grapheme_strstr($s, 'xyz'),
    "strlen(grapheme_strstr(\$s, 'x', true))" => fn($s) => strlen(grapheme_strstr($s, 'x', true)),
    'grapheme_extract($s, 3, GRAPHEME_EXTR_COUNT, 2 ** 31 - 5)' => fn($s) => grapheme_extract($s, 3, GRAPHEME_EXTR_COUNT, 2 ** 31 - 5),
    "strlen(grapheme_str_pad(\$s, strlen(\$s) + 2, '-'))" => fn($s) => strlen(grapheme_str_pad($s, strlen($s) + 2, '-')),
];
if ($call === 'count') {
    echo count($calls), "\n";
    exit;
}
$s = str_repeat('a', (int) $length - 3);
$s .= 'xyz';
$name = array_keys($calls)[(int) $call];
try {
    $result = var_export($calls[$name]($s), true);
} catch (Throwable $e) {
    $result = $e::class . ': ' . $e->getMessage();
}
echo $name, ' = ', $result, ' (', intl_error_name(intl_get_error_code()), ")\n";
