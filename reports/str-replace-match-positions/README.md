# str_replace(): keep the first 16 match positions

A follow-up to [php/php-src#25851](https://github.com/php/php-src/pull/25851), which is merged. The patch is [`branch.patch`](branch.patch), on the master commit pinned in [`build.sh`](build.sh). That master already includes #25851, so every number below is against it.

When the search string is longer than one byte and the replacement has a different length, `str_replace()` makes two passes over the subject. The first pass counts the matches to size the result. The second pass searches for them again and copies. #25851 made the second pass skip the search for the first match, and for all of them when the matches are adjacent. Every other match is still searched for twice.

This patch stores the start positions of the first 16 matches during the first pass. The second pass copies them without searching, then continues as in #25851 after the 16th match.

## Summary

- **English text with 3 to 20 matches: 7–24% fewer cycles.** Japanese (11 matches) and Spanish (13) gain 30–45%. Russian, Chinese and emoji text have 32–61 matches and gain 8–21%.
- **No match and one match stay close to master.** No match is +2.4% / +0.6% with one instruction fewer per call. One match is −4.4% to +2.7% with 1–4% fewer instructions. Master against master gives medians within ±1.7%.
- **Thousands of matches: −3.1% to +2.2%.** The patch saves at most 15 searches per call. Instructions rise by 0.6–1.5% on GCC 15 and 1.7–3.4% on Clang 21. I haven't looked into why Clang 21 runs more instructions there.
- **Correctness:** same output and count as master on 300,000 random cases on four builds, and on 20,000 more under ASan/UBSan. The new test and the random test both catch three mutations of the new code.

## Results

Change in CPU cycles per call against master, negative = fewer cycles (faster). Median of 15 passes, master and the patch alternating.

| call | master, cycles (GCC 15) | GCC 15 | Clang 21 |
|---|--:|--:|--:|
| 68 B English, one `{{name}}` | 239 | −4.4% | +2.7% |
| 4 KB English, one `{{name}}` | 470 | +1.7% | 0% |
| 4 KB of `a`, one `{{name}}` in the middle (example from #25851) | 474 | +0.7% | −3.3% |
| 77 B English, two `{{name}}` | 317 | −2.9% | −11% |
| 1 KB English, 3 × `{{name}}` | 438 | −6.9% | −13% |
| 4 KB English, 10 × `{{name}}` | 1,150 | −20% | −24% |
| 4 KB English, 20 × `{{name}}` | 1,921 | −23% | −24% |
| 4 KB English, 32 × `{{name}}` | 2,877 | −15% | −17% |
| 4 KB English, no match | 215 | +2.4% | +0.6% |
| 66 KB English, `\r\n` → `\n`, 1,092 matches | 89,619 | +0.5% | −3.1% |
| 70 KB English, `--` → `&mdash;`, 1,638 matches | 125,918 | +1.0% | −1.5% |
| 64 KB, 6,553 adjacent `abcdefghij` → `x` (example from #25851) | 629,566 | +2.2% | +0.6% |
| 63 KB, `abcdefghij` → `x`, a gap after every 20 (example from #25851) | 1,026,960 | +1.3% | −1.0% |
| 4 KB Russian, `сервер` → `server`, 38 matches | 15,579 | −19% | −18% |
| 4 KB Chinese, `服务器` → `server`, 61 matches | 18,709 | −12% | −8.3% |
| 1 KB Japanese, `ユーザー` → `user`, 11 matches | 7,120 | −44% | −45% |
| 1 KB Spanish, `canción` → `cancion`, 13 matches | 1,458 | −30% | −36% |
| 1 KB text with emoji, `🚀` → `:rocket:`, 32 matches | 4,050 | −21% | −21% |
| 1 KB English, 3 searches in an array, 18 matches | 2,445 | −12% | −19% |
| 4 KB English, `{{name}}` → `[[NAME]]` (same length, code not changed) | 521 | −4.5% | +1.0% |

The last row doesn't reach the changed code, and its instructions are within 0.2% of master's. Its −4.5% on GCC 15 shows how far code placement alone moves a short call.

Full tables with the spread of the passes and the change in instructions: [`data/main/summary.md`](data/main/summary.md), master against master: [`data/aa/summary.md`](data/aa/summary.md). Raw runs: `data/*/raw.txt`. Rows are labelled from [`labels.txt`](labels.txt).

## Searches per call

For k matches, the first pass calls `php_memnstr()` k + 1 times, as before. The second pass:

| | calls to `php_memnstr()` in the second pass |
|---|---|
| master (with #25851) | k − 1, none if all matches are adjacent |
| this patch | none if k ≤ 16 or all matches are adjacent, k − 16 otherwise |

That's why 32 placeholders gain less than 20: the last 16 are still searched for twice. 16 is a guess. I didn't try 32 or 64.

## Why the array is in a separate function

With `-fstack-protector-strong`, which the official Docker image uses, a local array makes the compiler add a stack check to the whole function. It runs on every call, including calls with no match.

| variant | 4 KB, no match: cycles / instructions, GCC 15 | Clang 21 | 68 B, one match: instructions, GCC 15 | Clang 21 |
|---|--:|--:|--:|--:|
| array in `php_str_to_str_ex()` ([diff](data/inline/string.c.diff), [data](data/inline/summary.md)) | +4.7% / +0.6% | +4.5% / +0.7% | +1.0% | +2.0% |
| separate function for one or more matches ([diff](data/helper-all/string.c.diff), [data](data/helper-all/summary.md)) | +2.3% / −0.5% | +1.9% / −0.7% | +4.9% | +5.3% |
| this patch: separate function for two or more matches | +2.4% / −0.1% | +0.6% / −0.1% | −4.4% | −2.3% |

So `php_str_to_str_ex()` now finds the first two matches itself. No match and one match are handled there without the array. Two or more matches go to `php_str_to_str_matches()`, marked `zend_never_inline` so the check stays out of `php_str_to_str_ex()`. The cost is a second copy of the size and copy code for one match.

The first two rows come from separate series against master on 17 of the 20 calls.

## Correctness

[`difftest.php`](difftest.php) calls `str_replace()` with a random search string of 2–6 bytes and a replacement of a different length, then 12 fixed cases with search strings of 2–10 bytes. Subjects come from small alphabets, so matches and partial matches happen by chance. Matches are also planted at the start and the end, in adjacent runs, in runs with gaps, and as the whole subject. Overlapping patterns like `aa` in `aaaaa` are included. One case in five also uses the array forms. The script hashes each result with its count and prints one md5 line per 10,000 cases, one for the fixed cases, then a total.

- Seeds 1–3, 100,000 cases each: the same totals as master on GCC 15 and Clang 21, NTS and ZTS.
- ASan/UBSan debug build, seed 4, 20,000 cases: the same total as master and no reports.
- The patch adds `ext/standard/tests/strings/str_replace_many_matches.phpt`: 1, 2, 15, 16, 17 and 40 matches with gaps, 16, 17 and 40 adjacent, the two mixed, an overlapping pattern and an array search. Its expected output was generated on master.
- [`mutate.sh`](mutate.sh) builds three mutants: store 15 positions but copy 16, treat all matches as adjacent, copy without the bound of 16. The new test passes on master and the patch and fails on all three. `difftest.php` (seed 1, 20,000 cases) differs from master on all three.
- `run-tests.php ext/standard/tests/strings` passes with no failures on GCC 15 and Clang 21, NTS and ZTS, and in the ASan/UBSan debug build with `--asan`.

Not tested: Intel, aarch64, 32-bit, `str_ireplace()`, which has the same two passes and isn't changed.

## Method

- AMD Ryzen 9 5950X, Ubuntu 26.04, GCC 15.2 and Clang 21.1, pinned to one core. Flags of the official Docker image: `-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, `-Wl,-O1 -pie`. `--disable-all`, CLI only, `-n` (no opcache).
- The calls are in [`mb.php`](mb.php). [`ncal.txt`](ncal.txt) sets the number of calls per run. On master the n calls take 340–660 million cycles (median, after subtracting the run with 0 calls).
- Cycles per call = (`perf stat` cycles of a run with n calls − a run with 0 calls) / n. The subject is built the same way in both runs.
- Each pass runs master and the patch back to back, alternating the order. The change is the median over passes of patch / master of the same pass.
- The same subject is passed on every call, so the branch predictor learns the short ones.
- One machine, x86-64 only. Not measured on Intel or aarch64.

## Reproduce

```sh
./build.sh base gcc15; ./build.sh br gcc15
./build.sh base clang21; ./build.sh br clang21
./build.sh br gcc15 zts; ./build.sh br clang21 zts
./build.sh base gcc15 asan; ./build.sh br gcc15 asan
./checks.sh                      # difftest.php, ASan, run-tests.php
./mutate.sh                      # three mutants
./ab.sh out 15 br $(awk '{print $1}' ncal.txt)
./table.py out/raw.txt --full --labels labels.txt > out/summary.md      # = data/main
ln -s base-gcc15 builds/aa-gcc15; ln -s base-clang21 builds/aa-clang21   # master against master
./ab.sh out-aa 15 aa $(awk '{print $1}' ncal.txt)
./table.py out-aa/raw.txt --full --labels labels.txt > out-aa/summary.md  # = data/aa
# the dropped variants, 17 calls (without r_two_64, r_32_4k, r_dash_64k)
./build.sh inline gcc15; ./build.sh inline clang21; ./build.sh helper-all gcc15; ./build.sh helper-all clang21
C17=$(awk '$1 !~ /^(r_two_64|r_32_4k|r_dash_64k)$/ {print $1}' ncal.txt)
./ab.sh out-inline 15 inline $C17; ./ab.sh out-helper-all 15 helper-all $C17
```

`br` is master with `branch.patch`. Raw lines call it `pr`. Builds go to `./builds` unless `R` is set. `ncal.txt` lists the number of calls per case. `CPU=<n>` picks the core, 15 by default. `CCS="gcc15"` limits the compilers. `perf` must be allowed to read cycles for the user.
