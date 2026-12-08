# grapheme_strlen() and related functions check for ASCII 8 bytes at a time

The change is on branch [`grapheme-ascii-check-words`](https://github.com/ArtUkrainskiy/php-src/tree/grapheme-ascii-check-words) of ArtUkrainskiy/php-src, also as a patch: [`grapheme-ascii-check.patch`](grapheme-ascii-check.patch).

`grapheme_strlen()`, `grapheme_substr()`, `grapheme_strpos()` and six other functions of ext/intl count user-visible characters (grapheme clusters). When a string is ASCII without a CR LF pair, each byte is one grapheme, and these functions can work on bytes without ICU. To find out, they first call `grapheme_ascii_check()` on the string. On master it reads the string one byte at a time. The change reads 8 bytes at a time. Scripts need no change and no setting.

## Summary

- **ASCII strings of 9 bytes and more:** every measured call is faster or within 0.4% of master, and the gain grows with the length. `grapheme_strlen()` takes 12–13% fewer on 16 bytes, 56–57% on 64 bytes, 69–70% on 256 bytes, 71–74% on 1 KB and 73–76% on 4 KB, on GCC 15.2 and clang 21.1. Over all functions except `grapheme_extract()` it's 0–16% on 9 bytes, 1–13% on 16, 22–57% on 64, 55–70% on 256, 61–74% on 1 KB and 63–76% on 4 KB. `grapheme_extract($s, 8)` checks only 9 bytes and takes 5–10% fewer from 9 bytes to 4 KB ([Results](#results)).
- **ASCII strings of 1–8 bytes, the same string in every call:** 1–10% more cycles than master on GCC and −7% to +4% on clang, −4 to +7 cycles per call ([Trade-offs](#trade-offs)).
- **ASCII strings of mixed lengths, 1–24 bytes in a random order:** `grapheme_strlen()` takes 22–31% fewer cycles, `grapheme_substr()` 5%, `grapheme_strpos()` 9–15%.
- **Text with non-ASCII characters or CR LF:** these strings take the ICU path, as on master. For text in other scripts and with CR LF the change is within 5% of master from 16 bytes to 4 KB and doesn't grow with the length. Two cases gain: `grapheme_extract($s, 8)` checks only the first 9 bytes, so it takes 5–10% fewer cycles whenever they are ASCII. And `grapheme_substr($s, 0, 8)` gains when the first non-ASCII byte comes late: with one "é" at the end of ASCII it takes 0–2% fewer on 64 bytes and 15% fewer on 4 KB.
- **ASCII text with rare non-ASCII characters:** the check stops at the first non-ASCII byte, and ICU then takes the whole string. English text with a "’" every 170 bytes, from 256 bytes to 4 KB: `grapheme_strlen()` and `grapheme_strpos()` are within 3% of master, `grapheme_substr($s, 0, 8)` takes 0–5% fewer. 1 KB of ASCII with one "é" at a random position, a different string in each call: `grapheme_strlen()` takes 1–2% fewer, `grapheme_substr($s, 0, 8)` 6%, `grapheme_strpos()` 0–1%.
- **Correctness:** the same output as master on 26,470 strings in every function that calls the check (20,195 of them for `grapheme_extract()`), on GCC, clang, ZTS and ASan + UBSan. A new test catches all six bugs put into the code. On 2³¹ + 8 bytes of ASCII `grapheme_strlen()`, the four search functions, `grapheme_strstr()` and `grapheme_str_pad()` now return the right result instead of an error. On 2³² + 3 bytes they return the same as on master, except `grapheme_stripos()` with a negative offset, which crashes on master ([Correctness checks](#correctness-checks)).
- **Not checked:** Intel, Windows, big-endian, a full application ([Not tested](#not-tested)).

## What changes and why it is faster

Before: `grapheme_ascii_check()` in `ext/intl/grapheme/grapheme_util.cpp` walked the string one byte at a time. For each byte it checked for a value above 0x7f and for a CR LF pair. It also read one byte after the length: the NUL at the end of a string, or the next byte of the string for `grapheme_extract()`. It kept the length in an `int`.

The functions that call it are `grapheme_strlen()`, `grapheme_substr()`, `grapheme_strpos()`, `grapheme_stripos()`, `grapheme_strrpos()`, `grapheme_strripos()`, `grapheme_strstr()`, `grapheme_str_pad()` and `grapheme_extract()`. Most of them check the whole string, also for `grapheme_substr($s, 0, 8)`. `grapheme_extract()` checks only `size + 1` bytes.

After: while at least 9 bytes are left, it loads 8 bytes at `p` and 8 bytes at `p + 1` as two 64-bit words.
- A byte above 0x7f sets a bit of `0x8080808080808080` in the first word.
- Byte `i` of the first word is `p[i]`, byte `i` of the second is `p[i + 1]`. So `(first ^ 0x0d0d…) | (second ^ 0x0a0a…)` has a zero byte exactly where a CR is followed by an LF. The standard zero-byte test finds it. It doesn't depend on byte order.

The rest, 0–8 bytes, is checked one byte at a time, without reading the byte after the length. The function returns the length as `zend_long` without keeping it in an `int`. `grapheme_stripos()` computed the start of a negative offset as the length cast to `int32_t` plus the offset. It now computes it in `size_t`.

Why the result is the same: inside the checked bytes both versions return −1 when a byte is above 0x7f or a CR is followed by an LF, else the length. Master also returned −1 when the last checked byte was a CR and the byte after the length an LF. That never changed a result: the only caller that checks fewer bytes than its string is `grapheme_extract()`, and that CR is outside the `size` bytes it returns. The [correctness checks](#correctness-checks) compare every function with master, and a mutation that reads the byte after the length again gives the same output.

Strings over 2³¹ bytes are where the results differ. Master's `int` held a wrong length there. For 2–4 GiB it was negative. `grapheme_extract()` compares the result with −1, so it still took the ASCII path. The other functions took their non-ASCII path, which can't take strings that long, and returned an error. With the change they take the ASCII path and return the right result. From 4 GiB master's `int` can be small and positive, and master took the ASCII path, as the change does. There `grapheme_stripos()` with a negative offset started its search before the string and crashed. `grapheme_substr()` returns false on strings over `INT32_MAX` bytes, on master and with the change.

## Trade-offs

- **ASCII of 1–8 bytes, one string repeated:** the change adds 3 to 22 instructions per call. In cycles it's −4 to +7 per call, on calls of 42–161 cycles on master. On GCC every such call is 1–10% slower, most of all `grapheme_strlen()` on 3 bytes, +10%, and `grapheme_strpos($s, 'zz')` on 5 bytes, +8%. On clang it's −7% to +4%. `grapheme_strpos()` checks the needle too, because it isn't found in the ASCII haystack, and `grapheme_strstr()` always checks both strings. I didn't profile these rows further.
- **Code size:** `grapheme_ascii_check()` is 261 bytes on GCC instead of 60, and 223 on clang instead of 56. It saves 1 register on GCC and 3 on clang on entry, master's saves none ([`data/disassembly.txt`](data/disassembly.txt)).
- **Earlier versions:** they were measured on an older master, together with the final version ([Appendix](#appendix-earlier-versions)). The first one searched for CR with `memchr()`. In its series `grapheme_strlen()` and `grapheme_strpos()` of 5 bytes cost 21–31% more than master. The second one looked for a CR in each word and then checked that word byte by byte. On clang it cost 7–16% more on 5 bytes. On 2 KB of plain ASCII both were faster than the final version: `grapheme_strlen()` −87% to −91% and −83%. The final version took 78–80% fewer on 1 KB and 4 KB on that master. With a lone CR every 80 bytes their `grapheme_strlen()` took 75–81% and 76–79% fewer, the final version 78–81% on 1 KB.

## Results

Change in CPU cycles per call against master (negative = fewer cycles, faster). Each compiler is compared with master built by the same compiler. The strings: ASCII English text of 1 byte to 4 KB; 1024 ASCII strings of 1–24 bytes, one per call in a fixed random order; 1 KB of ASCII with a lone CR or CR LF every 80 bytes, or with one "é" at the start; ASCII of 16 bytes to 4 KB with one "é" at the end; Chinese of 16 bytes to 4 KB; 256 bytes of Spanish; English text of 256 bytes to 4 KB with a "’" every 170 bytes, the first at byte 121; 1024 strings of 1 KB ASCII with one "é" at a random position, one per call. The range over the passes, the change in instructions, all 174 calls (also 2, 4, 8 and 10 bytes, every length for every function, `grapheme_strstr()`, `grapheme_strrpos()`, Russian, Japanese, Korean, emoji) and the master-against-master control are in [`FULL-TABLES.md`](FULL-TABLES.md).

<!-- bench-table series.json --labels labels.txt --no-control -->
| call | master, CPU cycles per call (GCC 15.2 (gcc15)) | GCC 15.2 (gcc15) | clang 21.1 (clang21) | clang 21.1 (clang21-aa) |
|---|--:|--:|--:|--:|
| `grapheme_strlen()`, ASCII 1 B | 44 | +6% | +2% | 0% ~ |
| `grapheme_strlen()`, ASCII 3 B | 43 | +10% | +3% ~ | 0% ~ |
| `grapheme_strlen()`, ASCII 5 B | 45 | +6% ~ | +3% ~ | 0% ~ |
| `grapheme_strlen()`, ASCII 9 B | 53 | −8% | −16% | 0% ~ |
| `grapheme_strlen()`, ASCII 16 B | 64 | −13% | −12% | 0% ~ |
| `grapheme_strlen()`, ASCII 64 B | 158 | −56% | −57% | +1% ~ |
| `grapheme_strlen()`, ASCII 256 B | 454 | −69% | −70% | 0% ~ |
| `grapheme_strlen()`, ASCII 1 KB | 1,620 | −71% | −74% | 0% ~ |
| `grapheme_strlen()`, ASCII 4 KB | 6,325 | −73% | −76% | 0% ~ |
| `grapheme_strlen()`, ASCII 1 KB, a lone CR every 80 B | 1,626 | −71% | −77% | 0% ~ |
| `grapheme_strlen()`, ASCII 1 KB, CR LF every 80 B | 64,597 | −2% | 0% | 0% ~ |
| `grapheme_strlen()`, ASCII 1 KB, "é" at the start | 64,152 | −2% | 0% | 0% |
| `grapheme_strlen()`, ASCII 16 B, "é" at the end | 2,231 | −1% | +3% layout? | 0% ~ |
| `grapheme_strlen()`, ASCII 4 KB, "é" at the end | 259,198 | −3% | −2% | 0% |
| `grapheme_strlen()`, Chinese 16 B | 1,590 | −3% | +5% layout? | 0% ~ |
| `grapheme_strlen()`, Chinese 256 B | 7,461 | −1% | +1% | 0% |
| `grapheme_strlen()`, Chinese 4 KB | 101,647 | −2% | 0% | 0% ~ |
| `grapheme_strlen()`, Spanish 256 B | 16,310 | −1% | 0% | 0% |
| `grapheme_strlen()`, English 1 KB, a "’" every 170 B | 63,851 | −2% | 0% ~ | 0% ~ |
| `grapheme_strlen()`, ASCII 1 KB, "é" at a random position | 64,992 | −2% | −1% | 0% ~ |
| `grapheme_strlen()`, ASCII, mixed lengths 1–24 B | 104 | −22% | −31% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII, mixed lengths 1–24 B | 161 | −5% | −5% | 0% ~ |
| `grapheme_strpos($s, 'zz')`, ASCII, mixed lengths 1–24 B | 146 | −9% | −15% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII 5 B | 100 | +2% | +3% | 0% |
| `grapheme_substr($s, 0, 8)`, ASCII 64 B | 214 | −43% | −44% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII 4 KB | 6,310 | −73% | −75% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII 16 B, "é" at the end | 2,081 | −1% | +3% | −1% |
| `grapheme_substr($s, 0, 8)`, ASCII 64 B, "é" at the end | 2,376 | −2% | 0% | 0% |
| `grapheme_substr($s, 0, 8)`, ASCII 256 B, "é" at the end | 3,809 | −8% | −6% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII 1 KB, "é" at the end | 9,190 | −12% | −12% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII 4 KB, "é" at the end | 30,950 | −15% | −15% | 0% |
| `grapheme_substr($s, 0, 8)`, English 256 B, a "’" every 170 B | 3,600 | −5% | −3% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, English 1 KB, a "’" every 170 B | 7,891 | −2% | −1% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, English 4 KB, a "’" every 170 B | 25,245 | −1% | 0% | 0% ~ |
| `grapheme_substr($s, 0, 8)`, ASCII 1 KB, "é" at a random position | 8,497 | −6% | −6% | 0% |
| `grapheme_strpos($s, 'zz')`, ASCII 1 B | 67 | +6% | −7% | 0% |
| `grapheme_strpos($s, 'zz')`, ASCII 5 B | 82 | +8% | +1% | +3% |
| `grapheme_strpos($s, 'zz')`, ASCII 64 B | 211 | −42% | −48% | 0% ~ |
| `grapheme_strpos($s, 'zz')`, ASCII 4 KB | 7,447 | −63% | −66% | −1% ~ |
| `grapheme_strpos($s, 'x')`, ASCII 1 B | 77 | +6% | −6% | 0% ~ |
| `grapheme_strpos($s, 'x')`, ASCII 64 B | 181 | −50% | −54% | 0% ~ |
| `grapheme_stripos($s, 'Z')`, ASCII 5 B | 161 | +2% | +3% | 0% ~ |
| `grapheme_extract($s, 8)`, ASCII 5 B | 115 | +1% | +2% | +3% |
| `grapheme_extract($s, 8)`, ASCII 4 KB | 120 | −6% | −10% | 0% ~ |

~: within noise, the change is no larger than the difference between master and master on the same row.

layout?: in every pass the cycles changed in the same direction, by 3% or more in the median, the instructions by less than 0.5%: the work is the same, so look for the cause (code placement, branch prediction) with `bench why` before reporting the row.
<!-- /bench-table -->

Noise: the last column runs clang master against itself, as its own group after the clang group. Its medians are from −3% to +3%. The GCC control runs master against itself at the start and the end of the series: medians from −7% to +7% at the start and from −3% to +3% at the end, the largest on strings of 3–5 bytes. Chinese 16 B and 64 B are +4% to +5% on clang with the same instructions, so I read them as code placement. The `~` mark comes from the GCC control and is put on every column. [`labels.txt`](labels.txt) maps the case names of `series.json` to these labels.

`grapheme_extract($s, 8)` checks 9 bytes, so it gains the same 5–10% from 9 bytes to 4 KB. With CR LF every 80 bytes, `grapheme_strlen()`, `grapheme_substr()` and `grapheme_strpos()` take the ICU path, which costs 7,700–113,000 cycles here. The check is a small part of it.

The master of this series takes fewer cycles on long ASCII than the older master of the [earlier series](#appendix-earlier-versions): 6,325 instead of 8,262 on 4 KB on GCC, with the same instructions. Its check is the same code at another address ([`data/disassembly.txt`](data/disassembly.txt)). So the gains on long ASCII are smaller here than in that series: 73–76% instead of 80% on 4 KB.

## Correctness checks

- **Same output as master:** [`difftest.php`](difftest.php) calls the nine functions, and `grapheme_stristr()`, on 26,470 strings and prints one MD5 per function:
  - every string of up to 6 characters from `a`, CR, LF, "é" and the invalid byte `\xFF`;
  - ASCII of 0–40 bytes with CR, LF, CR LF, "é", `\x80`, `\x7F`, NUL or `\xFF` inserted at every position, so around every 8-byte boundary;
  - texts in six languages and with CR LF lines.

  `grapheme_stripos()` also runs with negative offsets. `grapheme_extract()` runs on 20,195 of these strings, with every size, the three extract types and up to 13 start offsets. [`difftest.sh`](difftest.sh) runs it on each build and compares the MD5 of stdout and stderr together. Master and the change print the same on GCC, clang, ZTS and ASan + UBSan, and ASan prints nothing ([`data/difftest.txt`](data/difftest.txt)). [`data/builds.txt`](data/builds.txt) lists the commit and the SHA-1 of each binary.
- **php-src tests** of `ext/intl`: 0 failed on GCC, clang and ZTS ([`tests.sh`](tests.sh), [`data/tests.txt`](data/tests.txt)). On ASan + UBSan eight tests fail on master and with the change alike, the seven `oom_*.phpt` and `grapheme_str_pad_oom.phpt`: they test the memory limit, and ASan runs with `USE_ZEND_ALLOC=0`. The new test `grapheme_ascii_check_positions.phpt` puts a non-ASCII character, CR, LF, CR LF or a lone CR before CR LF at every position of 17 ASCII bytes, and runs `grapheme_extract()` with CR LF right after the checked bytes. It passes on master too ([`data/new-tests.txt`](data/new-tests.txt)).
- **Do the checks catch bugs?** [`mutants.sh`](mutants.sh) puts seven mistakes into the change, one at a time ([`data/mutants.txt`](data/mutants.txt)). The differential test and the new test each catch all six real bugs: CR LF not checked in the words or in the tail, the second word read at `p`, a mask that misses one byte, a byte 0x80 taken as ASCII in the tail, the last byte not checked. Without the new test, the grapheme tests of php-src catch two of them, CR LF not checked in the tail and the unchecked last byte ([`data/mutants-without-new-test.txt`](data/mutants-without-new-test.txt)). The last mutation reads the byte after the length, as master did. Both checks miss it, as they should: it gives the same results.
- **Strings over 2 GiB:** [`large-string.sh`](large-string.sh) runs 12 calls of [`large-string.php`](large-string.php) on 2³¹ + 8 and 2³² + 3 bytes of ASCII, one process per call ([`data/large-string.txt`](data/large-string.txt)). On 2³¹ + 8 bytes master returns an error from every call except `grapheme_extract()`. With the change `grapheme_strlen()`, the four search functions, `grapheme_strstr()` and `grapheme_str_pad()` return the right result. `grapheme_substr()` returns false on both, with another error code. On 2³² + 3 bytes the change returns the same as master in 11 calls. In the twelfth, `grapheme_stripos($s, 'XYZ', -10)`, master crashes and the change returns the position.
- **The second new test** `grapheme_ascii_large_string.phpt` runs six of these calls on 2³² + 3 bytes when `RUN_RESOURCE_HEAVY_TESTS` is set. It crashes on master and passes with the change, also on ASan + UBSan ([`data/new-tests.txt`](data/new-tests.txt)).

## Not tested

- Intel CPUs and other compilers.
- Windows and big-endian CPUs: the zero-byte test doesn't depend on byte order, but I didn't run it there.
- Other ICU versions than 78.2.
- Strings outside the CPU cache: every string of the series is 4 KB or less, and the set with "é" at a random position is 1 MB in total.
- `grapheme_strripos()` and `grapheme_str_pad()` in the series. The check in `grapheme_strripos()` is the same as in `grapheme_strrpos()`.
- A full application.
- Opcache and JIT: the harness runs `php -n`.

## Machine and method

- AMD Ryzen 9 5950X, kernel 7.0.0-44, governor `powersave`, boost on. Measured on CPU 15, on the second CCD. For about 8 minutes of the series a single-threaded check ran on the first CCD.
- GCC 15.2 and clang 21.1, builds by `bench build --profile docker`: the flags of the official Docker image (`-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, link `-Wl,-O1 -pie`), `--enable-werror`, `--disable-all` with the CLI and `--enable-intl`, ICU 78.2. ext/intl is C++: the image passes the same flags in `CPPFLAGS`, and so do these builds, with `CXX` matching `CC`. Without that, master builds C++ without `-O2` ([GH-25688](https://github.com/php/php-src/issues/25688)).
- The number is user-space CPU cycles of the PHP process per call (`perf stat`, minus an empty loop), of the calls in [`grapheme.php`](grapheme.php).
- `bench compare`: 15 alternating passes per call and compiler. Each pass runs master and the change back to back. A cell is the median of those per-pass changes. A `~` marks a change no larger than the larger of the two GCC master-against-master medians of its row, at the start and the end of the series.
- The series names an earlier commit of the branch. The head changes only the test `grapheme_ascii_large_string.phpt` and the commit message. Its build has the same code of ext/intl and the same function addresses ([`data/builds.txt`](data/builds.txt)).

## Appendix: earlier versions

Two earlier versions, each measured in its own series on the same machine, on an older master. The final version was measured on that master too ([`earlier-final-series.json`](earlier-final-series.json)), and the comparisons with the earlier versions use that series. They ran an earlier, smaller suite, [`earlier-grapheme.php`](earlier-grapheme.php): 56 calls on ASCII of 5, 10, 80 bytes and 2 KB and the same texts with CR, CR LF, "é", five languages and emoji ([`FULL-TABLES.md`](FULL-TABLES.md#earlier-versions)). Only their speed was compared. The correctness checks ran on the final change only.
- [`earlier-memchr.diff`](earlier-memchr.diff), [`memchr-series.json`](memchr-series.json): the 8-byte loop for bytes above 0x7f, then `memchr()` for each CR.
- [`earlier-inword.diff`](earlier-inword.diff), [`inword-series.json`](inword-series.json): a word with a CR is checked byte by byte inside the loop.

## Reproduce

Steps, about 85 minutes on a 16-core machine: [`REPRODUCE.md`](REPRODUCE.md).
