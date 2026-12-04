<?php
// date(), DateTimeInterface::format() and DateInterval::format() on 4096 different values per row,
// picked in turn by the loop counter, so the branch predictor can't learn one value.

const DFS_COUNT = 4096; // a power of two: the cases pick a value with `& 4095`

// date() uses the default zone; the other cases name their zone or don't use one.
date_default_timezone_set('Europe/Madrid');

$timestamps = static function (int $min, int $max): array {
    mt_srand(20758);
    $out = [];
    for ($i = 0; $i < DFS_COUNT; $i++) {
        $out[] = mt_rand($min, $max);
    }
    return $out;
};
$dates = static fn (string $zone, int $min = 0, int $max = 2147483647): Closure => static function () use ($timestamps, $zone, $min, $max): array {
    $tz = new DateTimeZone($zone);
    $out = [];
    foreach ($timestamps($min, $max) as $t) {
        $out[] = (new DateTimeImmutable('@' . $t))->setTimezone($tz)->modify('+' . ($t & 0xfffff) % 1000000 . ' usec');
    }
    return $out;
};
$intervals = static function (bool $negative): array {
    mt_srand(25738);
    $out = [];
    for ($i = 0; $i < DFS_COUNT; $i++) {
        if ($negative) {
            $iv = new DateInterval('P1D');
            foreach (['y', 'm', 'd', 'h', 'i', 's'] as $p) {
                $iv->$p = mt_rand(-60, 60);
            }
            $iv->invert = mt_rand(0, 1);
        } else {
            $iv = (new DateTimeImmutable('@' . mt_rand(0, 2000000000)))->diff(new DateTimeImmutable('@' . mt_rand(0, 2000000000)));
        }
        $out[] = $iv;
    }
    return $out;
};

$next = '$s[($__i ?? 0) & 4095]';
$format = static fn (string $f): string => "{$next}->format(" . var_export($f, true) . ')';

$cases = [];
foreach ([
    'Y', 'Y-m-d', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s.u', 'l, j F Y', 'l \t\h\e jS \o\f F Y, \a\t g:i a', 'U',
    'c', DATE_ATOM, 'Y-m-d\TH:i:sO', 'r', 'Y-m-d H:i:s T',
] as $f) {
    $cases["format('$f')"] = ['code' => $format($f), 'inputs' => ['UTC']];
}
foreach (['Y-m-d H:i:s', 'c', DATE_ATOM, 'r'] as $f) {
    $cases["format('$f')"]['inputs'][] = 'Europe/Madrid';
}
foreach (['Y-m-d H:i:s', 'c'] as $f) {
    $cases["format('$f')"]['inputs'][] = '+05:30';
}
$cases["format('Y-m-d H:i:s e T')"] = ['code' => $format('Y-m-d H:i:s e T'), 'inputs' => ['EST']];
$cases["format('U')"]['inputs'][] = 'UTC, before 1970';
foreach (['Y-m-d', 'c'] as $f) {
    $cases["format('$f')"] = ['code' => $format($f), 'inputs' => array_merge($cases["format('$f')"]['inputs'] ?? [], ['UTC, year about -560', 'UTC, year about 12350'])];
}
$cases["date('Y-m-d H:i:s')"] = ['code' => "date('Y-m-d H:i:s', $next)", 'inputs' => ['timestamps']];
$cases["gmdate('Y-m-d H:i:s')"] = ['code' => "gmdate('Y-m-d H:i:s', $next)", 'inputs' => ['timestamps']];
foreach (['%Y-%M-%D %H:%I:%S', '%a days'] as $f) {
    $cases["DateInterval::format('$f')"] = ['code' => $format($f), 'inputs' => ['intervals']];
}
$cases["DateInterval::format('%R%Y-%M-%D %H:%I:%S')"] = ['code' => $format('%R%Y-%M-%D %H:%I:%S'), 'inputs' => ['intervals, negative fields']];
foreach (['Y-m-d H:i:s', 'c'] as $f) {
    $cases["format('$f') one date"] = ['code' => '$s->format(' . var_export($f, true) . ')', 'inputs' => ['UTC, one date']];
}

return [
    'inputs' => [
        'UTC' => $dates('UTC'),
        'Europe/Madrid' => $dates('Europe/Madrid'),
        '+05:30' => $dates('+05:30'),
        'EST' => $dates('EST'),
        'UTC, before 1970' => $dates('UTC', -2000000000, -1),
        'UTC, year about -560' => $dates('UTC', -80000000000, -78000000000),
        'UTC, year about 12350' => $dates('UTC', 327400000000, 327500000000),
        'UTC, one date' => static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-18 14:05:09.012345', new DateTimeZone('UTC')),
        'timestamps' => static fn (): array => $timestamps(0, 2147483647),
        'intervals' => static fn (): array => $intervals(false),
        'intervals, negative fields' => static fn (): array => $intervals(true),
    ],
    'cases' => $cases,
];
