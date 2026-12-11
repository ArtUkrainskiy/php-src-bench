| call | previous revision, CPU cycles per call (GCC 15.2 (lazy-gcc15)) | GCC 15.2 (lazy-gcc15) | clang 21.1 (lazy-clang21) | GCC 15.2 (chg-gcc15) | clang 21.1 (chg-clang21) | instructions |
|---|--:|--:|--:|--:|--:|--:|
| `format('Y-m-d')`, UTC | 513 | 0% (−1 … 0) | −2% (−3 … −2) | −1% (−2 … 0) | −12% (−13 … −12) layout? | 0% |
| `format('Y-m-d H:i:s')`, UTC | 920 | 0% (−2 … +7) ~ | −1% (−2 … 0) | 0% (−1 … +1) ~ | −9% (−10 … −8) layout? | 0% |
| `format('Y-m-d H:i:s')`, Europe/Madrid | 918 | 0% (0 … +2) ~ | −1% (−4 … −1) | −1% (−2 … +1) | −9% (−11 … −7) layout? | 0% |
| `format('l, j F Y')`, UTC | 672 | 0% (−1 … +2) | +2% (+1 … +3) | +3% (−5 … +3) | 0% (−1 … +3) | 0% |
| `format('U')`, UTC | 295 | −1% (−2 … −1) | +1% (+1 … +3) | +2% (−1 … +2) | +4% (+3 … +5) layout? | 0% |
| `format('c')`, UTC | 853 | −1% (−1 … −1) | −7% (−8 … −5) layout? | −3% (−3 … −2) | +1% (−1 … +3) | 0% |
| `format(DATE_ATOM)`, UTC | 1,215 | 0% (−1 … +1) ~ | −3% (−4 … −1) | 0% (−2 … +1) ~ | +3% (+2 … +4) | 0% |
| `format('r')`, Europe/Madrid | 1,260 | −1% (−2 … +1) ~ | −3% (−4 … −3) layout? | 0% (0 … +1) ~ | +1% (−1 … +1) ~ | 0% |
| `format('Y-m-d H:i:s e T')`, EST | 1,223 | 0% (−1 … 0) | −1% (−1 … 0) | 0% (−1 … +1) | 0% (0 … +3) | 0% |
| `date('Y-m-d H:i:s', $ts)`, default zone Europe/Madrid | 1,546 | 0% (−1 … +1) ~ | −3% (−4 … −2) | 0% (−1 … 0) ~ | +2% (0 … +2) | 0% |
| `gmdate('Y-m-d H:i:s', $ts)` | 920 | 0% (−1 … 0) ~ | −3% (−3 … −2) | 0% (−1 … +1) ~ | +3% (+2 … +3) | 0% |
| `format('U')`, UTC, before 1970 | 293 | −1% (−2 … 0) | +1% (+1 … +2) | −1% (−1 … +1) | +15% (+12 … +15) layout? | 0% |
| `format('c')`, UTC, year about −560 | 854 | −1% (−2 … 0) | −7% (−7 … −6) layout? | −2% (−3 … −2) | +3% (+2 … +11) layout? | 0% |
| `DateInterval::format('%Y-%M-%D %H:%I:%S')` | 834 | 0% (−3 … +2) ~ | 0% (0 … +1) ~ | 0% (0 … 0) ~ | −10% (−13 … −9) layout? | 0% |
| `DateInterval::format('%a days')` | 290 | −2% (−3 … −1) | +4% (+2 … +6) layout? | +1% (+1 … +2) | −3% (−4 … −3) layout? | 0% |
| `DateInterval::format('%R%Y-%M-%D %H:%I:%S')`, negative fields | 972 | 0% (−2 … +2) ~ | −1% (−1 … 0) ~ | 0% (0 … 0) ~ | −3% (−6 … +3) | 0% |

Control: previous revision against itself.

| call | previous revision, CPU cycles per call (GCC 15.2) | A/A start | A/A end |
|---|--:|--:|--:|
| `format('Y-m-d')`, UTC | 512 | 0% (0 … +1) | 0% (0 … +1) |
| `format('Y-m-d H:i:s')`, UTC | 914 | 0% (0 … +1) | 0% (0 … +3) |
| `format('Y-m-d H:i:s')`, Europe/Madrid | 916 | 0% (−1 … +1) | −1% (−4 … 0) |
| `format('l, j F Y')`, UTC | 669 | 0% (−3 … +2) | 0% (−3 … +4) |
| `format('U')`, UTC | 296 | 0% (−1 … +1) | 0% (−2 … +1) |
| `format('c')`, UTC | 853 | 0% (−5 … +5) | 0% (−3 … +1) |
| `format(DATE_ATOM)`, UTC | 1,214 | +1% (0 … +1) | 0% (0 … +1) |
| `format('r')`, Europe/Madrid | 1,243 | +1% (0 … +2) | 0% (−1 … +1) |
| `format('Y-m-d H:i:s e T')`, EST | 1,218 | 0% (0 … +1) | 0% (−1 … +1) |
| `date('Y-m-d H:i:s', $ts)`, default zone Europe/Madrid | 1,544 | 0% (−1 … 0) | 0% (−1 … +1) |
| `gmdate('Y-m-d H:i:s', $ts)` | 925 | 0% (−5 … +2) | 0% (−1 … +1) |
| `format('U')`, UTC, before 1970 | 295 | −1% (−1 … +6) | 0% (0 … +1) |
| `format('c')`, UTC, year about −560 | 848 | 0% (−3 … +1) | 0% (−3 … +1) |
| `DateInterval::format('%Y-%M-%D %H:%I:%S')` | 840 | −1% (−2 … 0) | 0% (0 … +1) |
| `DateInterval::format('%a days')` | 289 | 0% (−2 … +1) | 0% (−1 … +2) |
| `DateInterval::format('%R%Y-%M-%D %H:%I:%S')`, negative fields | 966 | −1% (−4 … +1) | +1% (−3 … +2) |

~: within noise, the change is no larger than the difference between master and master on the same row.

layout?: in every pass the cycles changed in the same direction, by 3% or more in the median, the instructions by less than 0.5%: the work is the same, so look for the cause (code placement, branch prediction) with `bench why` before reporting the row.
