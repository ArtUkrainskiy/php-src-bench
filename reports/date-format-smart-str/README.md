# date(), DateTimeInterface::format() and DateInterval::format() without slprintf()

The change is [php-src#26074](https://github.com/php/php-src/pull/26074), branch [`date-format-smart-str`](https://github.com/ArtUkrainskiy/php-src/tree/date-format-smart-str) of ArtUkrainskiy/php-src, also as two patches: [`0001-…`](0001-ext-date-Look-up-the-time-zone-offset-in-date_format.patch) is [php-src#25738](https://github.com/php/php-src/pull/25738), [`0002-…`](0002-ext-date-Format-dates-and-intervals-without-slprintf.patch) is the change of this report. It continues [php-src#20758](https://github.com/php/php-src/pull/20758), a proof of concept by Nora Dossche (ndossche), who handed it over.

`date()`, `DateTimeInterface::format()` and `DateInterval::format()` turn a date or an interval into a string by a format such as `'Y-m-d H:i:s'`. PHP master formats each part of the result, mostly with `slprintf()`, PHP's own printf, into a small buffer, and then copies the buffer into the result. The change writes the digits straight into the result. Scripts need no change and no setting.

## Summary

- **Every measured call is faster than master.** CPU cycles per call go down by 16–73% with GCC 15.2 and by 17–69% with clang 21.1, over the 31 measured calls, on an AMD Ryzen 9 5950X ([Results](#results)). `format('Y-m-d H:i:s')` takes 64% fewer cycles with GCC and 59% fewer with clang on UTC. `format('c')` and `format('r')`, which print the time zone offset, take 29–40% fewer on random dates. `DateInterval::format('%Y-%M-%D %H:%I:%S')` takes 55% and 48% fewer.
- **This change needs php-src#25738**: the patch applies on top of it. Against #25738 alone the change saves 16–62% with GCC and 21–59% with clang. #25738 looks up the time zone offset only for formats that print the offset, the abbreviation or the DST flag ([Results](#results)).
- **The earlier proof of concept in #20758**, not this change, appended to the result directly but kept printf for zero-padded numbers. Measured in the same series against master, it took up to 36% fewer cycles with GCC and 42% with clang, and up to 7% and 12% more on `c` and `r` in UTC. This change takes 38–40% fewer cycles than master on those rows.
- **Correctness:** the change prints the same as master on 169,040 formatted values, on GCC, clang, ZTS and ASan + UBSan. The ext/date tests pass, and both checks catch all ten bugs put into the change on purpose ([Correctness checks](#correctness-checks)).
- **Not checked:** Intel, 32-bit builds, Windows, a full application ([Not tested](#not-tested)).

## What changes and why it is faster

Before: `date_format()` in `ext/date/php_date.c` serves `date()`, `gmdate()`, `DateTimeInterface::format()` and the procedural `date_format()`, among others. For each format code it calls `slprintf()` into a 97-byte stack buffer, for example `"%02d"` for the day, and then appends the buffer to the result. `date_interval_format()` does the same for `DateInterval::format()`. Each `slprintf()` call parses its format string and goes through PHP's printf engine.

After: both functions append to the result, a `smart_str`, directly. Zero-padded numbers go through `php_date_append_int64()`, which writes the digits and pads them like `"%0*lld"`. Other numbers go through `smart_str_append_long()`. The time zone offset of `O`, `P`, `c` and `r` goes through `php_date_append_offset()`, and so does `p` unless it prints `Z` and `e` for a zone given as an offset; the year of `Y`, `x` and `X` through `php_date_append_year()`. Names such as `Monday` and `Jan` are appended as strings. Neither function calls `slprintf()` any more. For a zone given as an offset, such as `+05:30`, the abbreviation that `T` prints is still built by `snprintf()`, as on master.

The proof of concept of #20758 took the first step, appending to the result, and used `smart_str_append_printf()` for zero-padded numbers and for `c`, `r` and the year. This report's change adds the digit helpers.

Why the result is the same: each helper writes what the `slprintf()` format it replaces wrote, including the sign and the zero padding of negative numbers (`"%04d"` of −5 is `-005`). The [correctness checks](#correctness-checks) compare the output with master byte for byte, and the new test `date_format_padding.phpt` pins the cases of padding and sign.

## Trade-offs

- **Code size.** `date_format()` grows from 3,619 to 7,690 bytes with GCC and from 3,090 to 5,421 bytes with clang: the appends are inline code now. The four new helpers add 1,476 bytes with GCC and 2,000 with clang. The sizes are from `nm -S` of the measured builds ([`data/sizes.txt`](data/sizes.txt)). I didn't compare `date_interval_format()`, which master inlines into its caller.
- **Nothing measured got slower.** The smallest gains are `DateInterval::format('%a days')`, 16% with GCC and 17% with clang against master (16% and 23% on top of #25738), and `format('U')` on top of #25738, 18–24%.

## Results

Change in CPU cycles per call against master (negative = fewer cycles, faster). Each compiler is compared with master built by the same compiler. Each row formats 4096 different values in turn: dates at random times from 1970 to 2038 in the named zone, Unix timestamps, or random intervals. The rows with a year of about −560, before 1970 and with negative interval fields use values from that range instead.

The columns: `gcc15` and `clang21` are the change against master. `gcc15-poc` and `clang21-poc` are the proof of concept of #20758 against master. `gcc15-on25738` and `clang21-on25738` are the change against #25738, so their base is #25738, not the master cycles of the second column. All 31 calls, the range over the passes, the change in instructions and the master-against-master control are in [`FULL-TABLES.md`](FULL-TABLES.md).

<!-- bench-table data/series.json --labels labels.txt --no-control -->
| call | master, CPU cycles per call (GCC 15.2 (gcc15)) | GCC 15.2 (gcc15) | clang 21.1 (clang21) | GCC 15.2 (gcc15-poc) | clang 21.1 (clang21-poc) | GCC 15.2 (gcc15-on25738) | clang 21.1 (clang21-on25738) |
|---|--:|--:|--:|--:|--:|--:|--:|
| `format('Y-m-d')`, UTC | 675 | −60% | −51% | −9% | −7% | −49% | −42% |
| `format('Y-m-d H:i:s')`, UTC | 1,074 | −64% | −59% | −18% | −12% | −59% | −54% |
| `format('Y-m-d H:i:s')`, Europe/Madrid | 1,419 | −73% | −69% | −15% | −10% | −60% | −54% |
| `format('l, j F Y')`, UTC | 839 | −58% | −56% | −26% | −31% | −49% | −48% |
| `format('U')`, UTC | 467 | −49% | −42% | −15% | −3% | −20% | −21% |
| `format('c')`, UTC | 889 | −40% | −39% | +6% | +9% | −38% | −38% |
| `format(DATE_ATOM)`, UTC | 1,245 | −53% | −53% | −9% | −5% | −53% | −52% |
| `format('r')`, Europe/Madrid | 1,293 | −31% | −29% | +2% | +7% | −30% | −27% |
| `format('Y-m-d H:i:s e T')`, EST | 1,226 | −55% | −56% | −22% | −20% | −56% | −55% |
| `date('Y-m-d H:i:s', $ts)`, default zone Europe/Madrid | 1,884 | −50% | −51% | −12% | −7% | −40% | −40% |
| `gmdate('Y-m-d H:i:s', $ts)` | 939 | −58% | −60% | −21% | −15% | −58% | −59% |
| `format('U')`, UTC, before 1970 | 445 | −47% | −44% | −10% | −4% | −18% | −24% |
| `format('c')`, UTC, year about −560 | 888 | −40% | −37% | +6% | +8% | −38% | −36% |
| `DateInterval::format('%Y-%M-%D %H:%I:%S')` | 832 | −55% | −48% | −9% | +1% | −54% | −50% |
| `DateInterval::format('%a days')` | 288 | −16% | −17% | −19% | −18% | −16% | −23% |
| `DateInterval::format('%R%Y-%M-%D %H:%I:%S')`, negative fields | 962 | −54% | −47% | −14% | −7% | −55% | −49% |
<!-- /bench-table -->

Noise: master against master on GCC, run at the start and at the end of the series, has medians of 0% in every cell except two at −1%. Single passes range from −6% to +10% ([`FULL-TABLES.md`](FULL-TABLES.md#control)). [`labels.txt`](labels.txt) maps the case names of [`data/series.json`](data/series.json) to these labels.

Two rows of the full table format the same date in every call: `format('Y-m-d H:i:s')` there takes 68% fewer cycles with GCC and 63% fewer with clang, close to the 64% and 59% of the row with 4096 dates.

## Correctness checks

- **Same output as master:** [`difftest.php`](difftest.php) prints the result of every format character on its own and of random formats with escapes, NUL bytes and UTF-8. It does that on 14 time zones (identifiers, offsets in minutes and in seconds, abbreviations) and 18 years from `PHP_INT_MIN` to 2,147,483,647, plus `date()` and `gmdate()` with four default zones and 4000 intervals with negative fields, `invert`, microseconds and day counts. [`difftest.sh`](difftest.sh) runs it on each build and compares the MD5 of stdout and stderr together. Master and the change print the same 169,040 lines on GCC, clang, ZTS and ASan + UBSan, and so do the proof of concept and #25738 on GCC ([`data/difftest.txt`](data/difftest.txt)).
- **php-src tests** of ext/date: 0 failed on GCC, clang and ZTS ([`tests.sh`](tests.sh), [`data/tests.txt`](data/tests.txt)). On ASan + UBSan `ExtendDateTime.phpt` fails on master and with the change alike. The new test `date_format_padding.phpt` passes on master too.
- **Do the checks catch bugs?** [`mutants.sh`](mutants.sh) puts ten mistakes into the change, one at a time. `difftest.sh` and the ext/date tests catch all ten ([`data/mutants.txt`](data/mutants.txt)). Before I added the new test, the ext/date tests missed three of them: a negative number padded one digit too wide, `x` printing `+` from year 10001, and `r` padding the year to two digits ([`data/mutants-without-new-test.txt`](data/mutants-without-new-test.txt)). The new test covers these.

## Not tested

- Intel CPUs and other compilers.
- 32-bit builds and Windows. The number helpers take 64-bit integers, as master's format specifiers did, but I didn't build one.
- A full application.
- Opcache and JIT: the harness runs `php -n`.

## Machine and method

- AMD Ryzen 9 5950X, kernel 7.0.0-44, governor `powersave`, boost on. Measured on CPU 15, on the second CCD; its sibling CPU 31 wasn't reserved. The load average was 1.8 at the start of the series ([`data/series.json`](data/series.json), `env`).
- GCC 15.2 and clang 21.1, builds by `bench build` with the default `docker` profile: the flags of the official Docker image (`-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, link `-Wl,-O1 -pie`), `--enable-werror`, `--disable-all` with the CLI.
- The number is user-space CPU cycles of the PHP process per call (`perf stat`, minus an empty loop), of the calls in [`date.php`](date.php). Each call picks the next of 4096 values made before the loop, by the harness's loop counter `$__i`, so the branch predictor can't learn one value. The two `one date` rows use a single value. Before the loop the harness checks that both builds return the same, on the first value only.
- The series ran on the previous revision of the branch. After review the code reaches the time zone offset through `date_format_get_offset()`, which returns it, instead of `date_format_need_offset()`, which set it through a pointer. `php_date_append_int64()` was called `php_date_append_padded()`, also in [`data/sizes.txt`](data/sizes.txt), and `%r` of an interval got braces. A check of the previous revision against the current one runs the same number of instructions on every call of [`date.php`](date.php) on both compilers. Cycles moved by −3% to +3% on GCC and −12% to +15% on clang, all clang rows beyond ±3% marked `layout?`: columns `chg-…` of [`data/review-fix-table.md`](data/review-fix-table.md), 5 passes, load average 8.5 from builds that had just finished.
- `bench compare`: 15 alternating passes per call and group. Each pass runs the two builds of a group back to back. A cell is the median of those per-pass changes. The A/A control runs GCC master against itself at the start and at the end ([Results](#results), under the table).

## Reproduce

Steps, about 60 minutes on a 16-core machine: [`REPRODUCE.md`](REPRODUCE.md). The builds: [`build.sh`](build.sh). The proof of concept ported to the same master: [`poc-20758-ported.diff`](poc-20758-ported.diff).
