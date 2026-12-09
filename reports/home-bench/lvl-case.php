<?php
// htmlspecialchars() N times on one input; N from argv[1], input from argv[2]:
// en-1k (the suite's input) or en-64m (English corpus text, 64 MiB: larger than L3).
ini_set('memory_limit', '-1');
require __DIR__ . '/../../lib/Corpus.php';
$name = $argv[2] ?? 'en-1k';
$s = match ($name) {
    'en-1k' => Corpus::languages('1k', 1024)['en-1k'](),
    'en-64m' => Corpus::text('en', 64 << 20),
};
$n = (int) $argv[1];
$len = 0;
for ($i = 0; $i < $n; $i++) {
    $len += strlen(htmlspecialchars($s));
}
if ($n > 0 && $len === 0) {
    echo "unexpected\n";
}
