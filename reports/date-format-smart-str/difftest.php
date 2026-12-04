<?php
// Prints the output of date_format() and date_interval_format() for many inputs, one line each, so two
// builds can be compared byte for byte (difftest.sh). Control bytes in an output are escaped.
// Covers: every format character on its own and in random formats with escapes, NUL bytes and UTF-8,
// on 14 time zones (identifiers, offsets with minutes and seconds, abbreviations) and 18 years from
// PHP_INT_MIN to 2^31-1; date() and gmdate() with four default zones; 4000 intervals with negative fields,
// invert, microseconds, and from diff() (with a day count).

mt_srand(20758);
$chars = str_split('dDjlSwNzWoFmMntLyYxXaABgGhHisuvIpPOTeZcrU');
$print = static function (string $what, string $result): void {
    echo $what, "\t", addcslashes($result, "\0..\37\\"), "\n";
};
$randomFormat = static function () use ($chars): string {
    $format = '';
    for ($j = mt_rand(0, 14); $j >= 0; $j--) {
        $format .= mt_rand(0, 5) ? $chars[mt_rand(0, count($chars) - 1)] : ['\\', "\0", ' ', '%', 'é', '-'][mt_rand(0, 5)];
    }
    return $format;
};

$zones = ['UTC', 'Europe/Madrid', 'Asia/Kolkata', 'America/New_York', 'America/St_Johns', '+00:00', '+05:30', '-11:45',
    '+12:34:56', 'EST', 'EDT', 'GMT', 'Z', 'Pacific/Apia'];
$years = [PHP_INT_MIN, -1000000, -10000, -9999, -999, -5, 0, 5, 99, 999, 1969, 1970, 2024, 2026, 9999, 10000, 123456,
    2147483647];
foreach ($zones as $zone) {
    $tz = new DateTimeZone($zone);
    foreach ($years as $year) {
        for ($k = 0; $k < 6; $k++) {
            $d = new DateTime('2000-01-01', $tz);
            try {
                $d->setDate($year, mt_rand(1, 12), mt_rand(1, 31));
                $d->setTime(mt_rand(0, 23), mt_rand(0, 59), mt_rand(0, 59), mt_rand(0, 999999));
            } catch (Throwable $e) {
                $print("$zone $year", $e::class);
                continue;
            }
            foreach ($chars as $c) {
                $print("$zone $year $c", $d->format($c));
            }
            for ($r = 0; $r < 8; $r++) {
                $format = $randomFormat();
                $print("$zone $year " . addcslashes($format, "\0..\37\\"), $d->format($format));
            }
        }
    }
}

foreach (['UTC', 'America/St_Johns', 'Europe/Madrid', 'Asia/Kolkata'] as $zone) {
    date_default_timezone_set($zone);
    foreach ([0, -1, 86399, 1795000000, 1700000000, -2000000000, PHP_INT_MAX, PHP_INT_MIN, -62135596800] as $ts) {
        foreach ($chars as $c) {
            $print("gmdate $ts $c", gmdate($c, $ts));
            $print("date $zone $ts $c", date($c, $ts));
        }
    }
}

$intervalChars = str_split('YyMmDdHhIiSsFfaRr%Zqx');
for ($k = 0; $k < 4000; $k++) {
    if ($k % 3 === 0) {
        $iv = (new DateTime('@' . mt_rand()))->diff(new DateTime('@' . mt_rand()));
    } else {
        $iv = new DateInterval('P1D');
        foreach (['y', 'm', 'd', 'h', 'i', 's'] as $p) {
            $iv->$p = mt_rand(0, 3) ? mt_rand(-200, 2000) : mt_rand(-5, 5);
        }
        $iv->f = mt_rand(-999999, 999999) / 1e6;
        $iv->invert = mt_rand(0, 1);
    }
    foreach ($intervalChars as $c) {
        $print("interval $k %$c", $iv->format("%$c"));
    }
    $print("interval $k %", $iv->format('%'));
    $format = '';
    for ($j = 0; $j < 8; $j++) {
        $format .= mt_rand(0, 2) ? '%' . $intervalChars[mt_rand(0, count($intervalChars) - 1)] : 'é-';
    }
    $print("interval $k $format", $iv->format($format));
}
