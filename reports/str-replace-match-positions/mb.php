<?php
// mb.php <case> <n>: one str_replace() call, called n times on input built before the loop
// (same input for n = 0, so per call = (run(n) - run(0)) / n). Inputs come from mt_srand(42).
// All cases but r_eq_4k use a needle longer than one byte and a replacement of a different length,
// the two-pass path the PR changes. r_eq_4k (same length) is a control that doesn't reach it.
[, $case, $n] = $argv;
$n = (int) $n;
mt_srand(42);

function words(string $lang, int $bytes): string {
    static $w = [
        'en' => ['the', 'of', 'and', 'request', 'value', 'server', 'cache', 'string', 'is', 'to', 'in', 'user', 'response', 'error', 'time'],
        'es' => ['el', 'de', 'canción', 'número', 'año', 'niño', 'está', 'también', 'información', 'qué', 'más', 'según'],
        'ru' => ['это', 'для', 'запрос', 'значение', 'сервер', 'строка', 'пользователь', 'ошибка', 'время', 'и', 'в', 'не'],
        'zh' => ['服务器', '请求', '字符串', '用户', '错误', '时间', '的', '是', '缓存', '数据'],
        'ja' => ['サーバー', 'リクエスト', '文字列', 'ユーザー', 'エラー', '時間', 'の', 'は', 'キャッシュ'],
        'emoji' => ['ok', '👍', 'done', '🚀', 'fix', '✨', 'test', '🙂'],
    ];
    $s = '';
    while (strlen($s) < $bytes) {
        $s .= $w[$lang][mt_rand(0, count($w[$lang]) - 1)] . (mt_rand(0, 9) ? ' ' : '. ');
    }
    return $s;
}
// English text of about $bytes bytes with $k copies of $ph at random word boundaries
function template(int $bytes, int $k, string $ph = '{{name}}'): string {
    $parts = explode(' ', words('en', $bytes));
    for ($i = 0; $i < $k; $i++) { array_splice($parts, mt_rand(0, count($parts)), 0, [$ph]); }
    return implode(' ', $parts);
}

$search = '{{name}}'; $rep = 'Alice';
switch ($case) {
    case 'r_one_64':   $s = template(56, 1); break;
    case 'r_one_4k':   $s = template(4096, 1); break;
    case 'r_one_4k_a': $s = str_repeat('a', 2044) . '{{name}}' . str_repeat('a', 2044); break; // the PR's example
    case 'r_two_64':   $s = template(56, 2); break;
    case 'r_3_1k':     $s = template(1024, 3); break;
    case 'r_10_4k':    $s = template(4096, 10); break;
    case 'r_20_4k':    $s = template(4096, 20); break;
    case 'r_32_4k':    $s = template(4096, 32); break;
    case 'r_none_4k':  $s = words('en', 4096); break;
    case 'r_crlf_64k': $s = implode("\r\n", str_split(words('en', 65536), 60)); $search = "\r\n"; $rep = "\n"; break;
    case 'r_dash_64k': $s = implode(' -- ', str_split(words('en', 65536), 40)); $search = '--'; $rep = '&mdash;'; break;
    case 'r_adj':      $s = str_repeat('abcdefghij', 6553); $search = 'abcdefghij'; $rep = 'x'; break; // the PR's example
    case 'r_gaps20':   $s = str_repeat(str_repeat('abcdefghij', 20) . '|', 320); $search = 'abcdefghij'; $rep = 'x'; break;
    case 'r_ru_4k':    $s = words('ru', 4096); $search = 'сервер'; $rep = 'server'; break;
    case 'r_zh_4k':    $s = words('zh', 4096); $search = '服务器'; $rep = 'server'; break;
    case 'r_ja_1k':    $s = words('ja', 1024); $search = 'ユーザー'; $rep = 'user'; break;
    case 'r_es_1k':    $s = words('es', 1024); $search = 'canción'; $rep = 'cancion'; break;
    case 'r_emoji_1k': $s = words('emoji', 1024); $search = '🚀'; $rep = ':rocket:'; break;
    case 'r_arr3_1k':  $s = template(1024, 1, '{{a}}'); $s = str_replace('of', '{{b}} of', $s, $c1); $s .= ' {{c}}';
                       $search = ['{{a}}', '{{b}}', '{{c}}']; $rep = ['x', 'yy', 'zzz']; break;
    case 'r_eq_4k':    $s = template(4096, 3); $rep = '[[NAME]]'; break;                          // same length
    default: fwrite(STDERR, "unknown case $case\n"); exit(2);
}
$sink = 0;
for ($i = 0; $i < $n; $i++) {
    $sink += strlen(str_replace($search, $rep, $s, $cnt)) + $cnt;
}
echo "$case $n $sink\n";
