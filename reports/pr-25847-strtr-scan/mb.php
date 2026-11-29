<?php
// mb.php <case> <n>: calls one function n times on an input built before the loop
// (same input for n = 0, so per call = (run(n) - run(0)) / n). Inputs come from mt_srand(42).
// Cases: u_* array_unique() (#25845), m_* array_merge() (#25846), s_* strtr() (#25847).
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
        'ko' => ['서버', '요청', '문자열', '사용자', '오류', '시간', '은', '는', '캐시'],
        'emoji' => ['ok', '👍', 'done', '🚀', 'fix', '✨', 'test', '🙂'],
    ];
    $s = '';
    while (strlen($s) < $bytes) {
        $s .= $w[$lang][mt_rand(0, count($w[$lang]) - 1)] . (mt_rand(0, 9) ? ' ' : ". ");
    }
    return substr($s, 0, $bytes);
}

function translit(): array {
    $t = ['а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh', 'з' => 'z',
        'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya'];
    return $t;
}

$f = null;
switch ($case) {
    // ---- array_unique(), default SORT_STRING
    case 'u_str_8':        $a = array_map(fn($i) => 'k' . mt_rand(0, 5), range(1, 8)); $f = fn() => array_unique($a); break;
    case 'u_int_8':        $a = array_map(fn($i) => mt_rand(0, 5), range(1, 8)); $f = fn() => array_unique($a); break;
    case 'u_str_1k':       $a = array_map(fn($i) => 'key' . mt_rand(0, 700), range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_numstr_1k':    $a = array_map(fn($i) => (string) mt_rand(0, 700), range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_int_dense_1k': $a = array_map(fn($i) => mt_rand(0, 700), range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_int_sparse_1k':$a = array_map(fn($i) => mt_rand(0, 100) * 1000003, range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_mix_1k':       $a = array_map(fn($i) => $i % 2 ? mt_rand(0, 700) : (string) mt_rand(0, 700), range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_str_int_last_1k': $a = array_map(fn($i) => (string) mt_rand(0, 700), range(1, 999)); $a[] = 5; $f = fn() => array_unique($a); break;
    case 'u_int_then_str_1k': $a = array_map(fn($i) => $i < 10 ? $i : 'key' . mt_rand(0, 700), range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_float_1k':     $a = array_map(fn($i) => mt_rand(0, 700) / 4, range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_str_100k':     $a = array_map(fn($i) => 'key' . mt_rand(0, 70000), range(1, 100000)); $f = fn() => array_unique($a); break;
    case 'u_int_100k':     $a = array_map(fn($i) => mt_rand(0, 70000), range(1, 100000)); $f = fn() => array_unique($a); break;
    case 'u_int_4096x_1k': $a = range(0, 999); shuffle($a); $a = array_map(fn($i) => $i * 4096, $a); $f = fn() => array_unique($a); break;
    case 'u_int_4096x_10k':$a = range(0, 9999); shuffle($a); $a = array_map(fn($i) => $i * 4096, $a); $f = fn() => array_unique($a); break;
    case 'u_int_shl20_10k':$a = range(0, 9999); shuffle($a); $a = array_map(fn($i) => $i << 20, $a); $f = fn() => array_unique($a); break;
    case 'u_ts_hour_10k':  $a = array_map(fn($i) => 1767225600 + 3600 * mt_rand(0, 9999), range(1, 10000)); $f = fn() => array_unique($a); break;
    case 'u_ts_day_1k':    $a = array_map(fn($i) => 1767225600 + 86400 * mt_rand(0, 999), range(1, 1000)); $f = fn() => array_unique($a); break;
    case 'u_int_rand_10k': $a = array_map(fn($i) => mt_rand(0, PHP_INT_MAX), range(1, 10000)); $f = fn() => array_unique($a); break;
    case 'u_numstr_int_last_100k': $a = array_map(fn($i) => (string) mt_rand(0, 70000), range(1, 99999)); $a[] = 5; $f = fn() => array_unique($a); break;
    case 'u_numstr_100k':  $a = array_map(fn($i) => (string) mt_rand(0, 70000), range(1, 100000)); $f = fn() => array_unique($a); break;
    // ---- array_merge()
    case 'm_2x4':          $a = [1, 2, 3, 4]; $b = [5, 6, 7, 8]; $f = fn() => array_merge($a, $b); break;
    case 'm_e_2x4':        $e = []; $a = [1, 2, 3, 4]; $b = [5, 6, 7, 8]; $f = fn() => array_merge($e, $a, $b); break;
    case 'm_2x1k':         $a = range(1, 1000); $b = range(1, 1000); $f = fn() => array_merge($a, $b); break;
    case 'm_e_2x1k':       $e = []; $a = range(1, 1000); $b = range(1, 1000); $f = fn() => array_merge($e, $a, $b); break;
    case 'm_3e':           $e = []; $f = fn() => array_merge($e, $e, $e); break;
    case 'm_k_2x1k':       $k = ['k' => 1]; $a = range(1, 1000); $b = range(1, 1000); $f = fn() => array_merge($k, $a, $b); break;
    case 'm_h_2x1k':       $a = []; $b = []; for ($i = 0; $i < 1000; $i++) { $a["a$i"] = $i; $b["b$i"] = $i; } $f = fn() => array_merge($a, $b); break;
    case 'm_spread_8x4':   $l = array_fill(0, 8, [1, 2, 3, 4]); $f = fn() => array_merge(...$l); break;
    case 'm_spread_e_8x4': $l = array_fill(0, 8, [1, 2, 3, 4]); $l[0] = []; $l[4] = []; $f = fn() => array_merge(...$l); break;
    case 'm_rec_e_2x8':    $e = []; $a = ['a' => [1], 'b' => 2]; $b = ['a' => [3], 'c' => 4]; $f = fn() => array_merge_recursive($e, $a, $b); break;
    case 'm_acc_100':      $f = function () { $r = []; for ($i = 0; $i < 100; $i++) { $r = array_merge($r, [$i, $i]); } return $r; }; break;
    // ---- strtr($s, array)
    case 's_nomatch_1m':   $s = words('en', 1 << 20); $p = ['{{name}}' => 'Alice', '{{city}}' => 'Paris']; $f = fn() => strtr($s, $p); break;
    case 's_tpl_3_250k':   $s = words('en', 250000); foreach ([1000, 120000, 240000] as $o) { $s = substr_replace($s, '{{name}}', $o, 0); } $p = ['{{name}}' => 'Alice', '{{city}}' => 'Paris', '{{date}}' => '2026']; $f = fn() => strtr($s, $p); break;
    case 's_words_20_en_10k': $s = words('en', 10000); $p = []; foreach (['the', 'of', 'and', 'request', 'value', 'server', 'cache', 'string', 'is', 'to', 'in', 'user', 'response', 'error', 'time', 'data', 'from', 'with', 'for', 'not'] as $w) { $p[$w] = strtoupper($w); } $f = fn() => strtr($s, $p); break;
    case 's_esc4_20':      $s = 'Tom & Jerry <b>"hi"'; $p = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']; $f = fn() => strtr($s, $p); break;
    case 's_esc4_en_1k':   $s = words('en', 1000); $s = preg_replace_callback('/ /', fn() => mt_rand(0, 3) ? ' ' : ['&', '<', '>', '"'][mt_rand(0, 3)], $s); $p = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']; $f = fn() => strtr($s, $p); break;
    case 's_esc4_dense_1k':$s = str_repeat('<a>&"', 200); $p = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']; $f = fn() => strtr($s, $p); break;
    case 's_2first_en_1k': $s = words('en', 1000); $p = ['error' => 'ERROR', 'time' => 'TIME', 'test' => 'TEST']; $f = fn() => strtr($s, $p); break;
    case 's_1first_en_1k': $s = words('en', 1000); $p = ['server' => 'SERVER', 'string' => 'STRING']; $f = fn() => strtr($s, $p); break;
    case 's_6first_en_1k': $s = words('en', 1000); $p = ['error' => 'E', 'time' => 'T', 'user' => 'U', 'cache' => 'C', 'value' => 'V', 'request' => 'R']; $f = fn() => strtr($s, $p); break;
    case 's_6first_en_64': $s = words('en', 64); $p = ['error' => 'E', 'time' => 'T', 'user' => 'U', 'cache' => 'C', 'value' => 'V', 'request' => 'R']; $f = fn() => strtr($s, $p); break;
    case 's_2first_en_64': $s = words('en', 64); $p = ['error' => 'ERROR', 'time' => 'TIME']; $f = fn() => strtr($s, $p); break;
    case 's_translit_ru_1k': $s = words('ru', 1000); $p = translit(); $f = fn() => strtr($s, $p); break;
    case 's_translit_en_1k': $s = words('en', 1000); $p = translit(); $f = fn() => strtr($s, $p); break;
    case 's_translit_ru_64': $s = words('ru', 64); $p = translit(); $f = fn() => strtr($s, $p); break;
    case 's_ascii2_es_1k': $s = words('es', 1000); $p = ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']; $f = fn() => strtr($s, $p); break;
    case 's_ascii2_zh_1k': $s = words('zh', 1000); $p = ['服务器' => 'server', '用户' => 'user']; $f = fn() => strtr($s, $p); break;
    case 's_ascii2_ja_1k': $s = words('ja', 1000); $p = ['サーバー' => 'server', 'ユーザー' => 'user']; $f = fn() => strtr($s, $p); break;
    case 's_ascii2_ko_1k': $s = words('ko', 1000); $p = ['서버' => 'server', '사용자' => 'user']; $f = fn() => strtr($s, $p); break;
    case 's_emoji_1k':     $s = words('emoji', 1000); $p = ['👍' => '+1', '🚀' => 'ship', '✨' => '*']; $f = fn() => strtr($s, $p); break;
    case 's_translit_ru_64k': $s = words('ru', 65536); $p = translit(); $f = fn() => strtr($s, $p); break;
    case 's_kana_ja_64k':  $s = words('ja', 65536); $p = ['サ' => 'sa', 'ー' => '-', 'バ' => 'ba', 'リ' => 'ri', 'ク' => 'ku', 'エ' => 'e', 'ス' => 'su', 'ト' => 'to', 'ユ' => 'yu', 'ザ' => 'za', 'ラ' => 'ra', 'キ' => 'ki', 'ッ' => 'tt', 'シ' => 'shi', 'ャ' => 'ya', 'の' => 'no', 'は' => 'ha']; $f = fn() => strtr($s, $p); break;
    case 's_html5_en_64k': $s = words('en', 65536); $s = preg_replace_callback('/ /', fn() => mt_rand(0, 3) ? ' ' : ['&', '<', '>', '"', "'"][mt_rand(0, 4)], $s); $p = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']; $f = fn() => strtr($s, $p); break;
    case 's_nomatch6_1m':  $s = words('en', 1 << 20); $p = ['{a}' => '1', '[b]' => '2', '<c>' => '3', '|d|' => '4', '#e#' => '5', '~f~' => '6']; $f = fn() => strtr($s, $p); break;
    case 's_longkey_10k':  $s = words('en', 10000); $p = [str_repeat('a', 300) => 'x', 'error' => 'E']; $f = fn() => strtr($s, $p); break;
    default: fwrite(STDERR, "unknown case $case\n"); exit(2);
}
$sink = 0;
for ($i = 0; $i < $n; $i++) {
    $r = $f();
    $sink += is_array($r) ? count($r) : strlen($r);
}
echo "$case $n $sink\n";
