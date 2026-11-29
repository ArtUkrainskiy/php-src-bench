| call | master, cycles (GCC 15) | GCC 15 | GCC 15 passes | GCC 15 instructions | GCC 15, master / PR | Clang 21 | Clang 21 passes | Clang 21 instructions | Clang 21, master / PR |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| `array_merge($a, $b)`, 4-element lists | 321 | 0% | −0.8% … +5.3% | 0% | 1.0× | 0% | −3.4% … +3.6% | 0% | 1.0× |
| `array_merge([], $a, $b)`, 4-element lists | 386 | −0.7% | −5.3% … 0% | 0% | 1.0× | 0% | −15% … 0% | 0% | 1.0× |
| `array_merge($a, $b)`, 1,000-element lists | 10,716 | 0% | 0% … +0.7% | 0% | 1.0× | 0% | 0% … 0% | 0% | 1.0× |
| `array_merge([], $a, $b)`, 1,000-element lists | 32,498 | 0% | −0.8% … 0% | 0% | 1.0× | 0% | −2.2% … +1.3% | 0% | 1.0× |
| `array_merge([], [], [])` | 238 | −0.7% | −3.3% … +3.3% | 0% | 1.0× | 0% | −5.9% … +4.2% | 0% | 1.0× |
| `array_merge(['k' => 1], $a, $b)`, 1,000-element lists | 32,485 | 0% | 0% … +0.6% | 0% | 1.0× | +0.8% | 0% … +1.2% | 0% | 1.0× |
| `array_merge($a, $b)`, 1,000 string keys each | 41,566 | 0% | 0% … +1.5% | 0% | 1.0× | +0.5% | −1.1% … +6.6% | 0% | 1.0× |
| `array_merge(...$l)`, 8 lists of 4 | 646 | 0% | −1.1% … +0.7% | 0% | 1.0× | 0% | −0.6% … +0.6% | 0% | 1.0× |
| `array_merge(...$l)`, 8 lists of 4, two empty | 779 | 0% | −0.7% … +1.0% | 0% | 1.0× | −0.5% | −0.6% … +8.5% | 0% | 1.0× |
| `array_merge_recursive([], $a, $b)`, small string-keyed | 470 | 0% | −9.2% … +1.2% | 0% | 1.0× | 0% | −1.3% … +0.6% | 0% | 1.0× |
| `$r = array_merge($r, [$i, $i])` 100 times | 78,154 | 0% | −1.3% … +2.0% | 0% | 1.0× | 0% | 0% … 0% | 0% | 1.0× |
