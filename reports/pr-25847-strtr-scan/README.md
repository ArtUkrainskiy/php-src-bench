# strtr() with an array: candidate scan (php-src PR #25847)

Review material for [php/php-src#25847](https://github.com/php/php-src/pull/25847), "perf: ext/standard: Optimize strtr() array mode bitset and prefix scan". The PR diff ([`25847.diff`](25847.diff)) is applied without NEWS and UPGRADING to the master commit fixed in [`build.sh`](build.sh). Measured on x86-64, where `XSSE2` is SSE2. The author's numbers are from aarch64.

`strtr($str, $array)` looks at every byte of the input and checks whether some key starts with it. The PR moves the bitsets to the stack and drops the per-call `ecalloc()` the size of the input. It finds candidates with `memchr()` when all keys share one first byte, with a 16-byte SIMD compare for 2–4 first bytes, and skips candidates whose next byte isn't the second byte of any key.

## Summary

- **Rare matches on long inputs get much faster.** On 1 MB of text with no match the PR takes 64× fewer cycles on GCC 15 and 50× fewer on Clang 21. On a 250 KB template with 3 placeholders it's 24× and 19× ([`data/long`](data/long/summary.md)). Chinese or Korean keys on text in the same language take 46–50% fewer cycles, and 4 HTML escapes on English text 38% fewer.
- **Long inputs with more than 4 distinct first bytes got slower,** up to +92% on Clang 21 on 1 MB with no match and +32% for a 5-key HTML table on 64 KB. Short inputs with 6 first bytes are 7–26% faster. In that mode every byte goes back through the mode dispatch at the top of the loop. That's about 4 taken branches per byte against about 1 on master, with the same number of mispredicts ([`data/branches.txt`](data/branches.txt)). A tight inner loop ([`tightloop.diff`](tightloop.diff), a 6-line change on top of the PR) turns these into −21% / −4% and −9% / +3%.
- **Dense candidates got 3–21% slower.** This covers transliteration of Russian text (`D0`/`D1`), kana tables on Japanese (`E3`, the `memchr()` path), accent tables on Spanish (`C3`), and text made mostly of the escaped characters. After a rejected candidate the PR reloads the 16-byte block from the next byte, or calls `memchr()` again. A mask iterator (`mask &= mask - 1`) would keep the block. I didn't try it. On some rows cycles grow while instructions drop, for example Japanese 1 KB on Clang 21: +21% cycles, −7.4% instructions. I didn't look into those.
- **Correctness:** same output as master on 60,000 random cases, also under ASan/UBSan. The test catches two mutations of the new code.

## Results

Change in CPU cycles per `strtr()` call against master, negative = fewer cycles (faster). Median of 15 passes for the PR and 5 passes for the PR with [`tightloop.diff`](tightloop.diff), each series with its own master runs. The first two rows come from a separate series with 28× more calls ([`data/long`](data/long/summary.md), [`ncal-long.txt`](ncal-long.txt)), because with the usual count the PR's cost per call was close to the noise of the method. Master against master in the same harness gives medians within ±3.7%, single passes up to ±10% ([`data/aa`](data/aa/summary.md)).

| call | master, cycles (GCC 15) | GCC 15 | Clang 21 | PR + tightloop, GCC 15 | PR + tightloop, Clang 21 |
|---|--:|--:|--:|--:|--:|
| 1 MB English text, `{{name}}` and `{{city}}`, no match | 2,759,838 | −98% | −98% | −98% | −98% |
| 250 KB English text, 3 placeholders, 3 matches | 690,944 | −96% | −95% | −96% | −95% |
| 10 KB English, a 300-byte key and `error` | 1,921,343 | −71% | −64% | −71% | −64% |
| 1 KB English, Cyrillic transliteration table | 3,082 | −76% | −74% | −74% | −73% |
| 1 KB Chinese, 2 Chinese words | 9,091 | −46% | −47% | −46% | −46% |
| 1 KB Korean, 2 Korean words | 10,788 | −50% | −47% | −49% | −47% |
| 1 KB English, `&<>"` → entities, 1 in 4 spaces replaced | 5,760 | −38% | −38% | −38% | −35% |
| 1 KB English, 3 words, 2 first bytes | 9,949 | −36% | −37% | −35% | −36% |
| 64 B English, 2 words | 870 | −28% | −27% | −23% | −25% |
| 1 KB English, 2 words, 1 first byte | 5,314 | −26% | −18% | −23% | −17% |
| 1 KB English, 6 words, 6 first bytes | 18,960 | −26% | −7.1% | −30% | −14% |
| 64 B English, 6 words | 1,646 | −21% | −11% | −20% | −11% |
| 1 KB text with emoji, 3 emoji keys | 8,218 | −13% | −11% | −13% | −8.9% |
| 19 B, `&<>"` → entities | 661 | −2.2% | −6.0% | +5.2% | +4.6% |
| 1 MB English, 6 keys with 6 first bytes, no match | 2,781,578 | +14% | +92% | −21% | −4.3% |
| 64 KB English, `&<>"'` → entities | 443,429 | +8.0% | +32% | −8.7% | +3.0% |
| 10 KB English, 20 words | 318,105 | +2.4% | +14% | 0% | +11% |
| 1 KB Spanish, 6 accented letters (all `C3`) | 9,958 | +2.6% | +6.2% | +4.3% | +8.5% |
| 1 KB Japanese, 2 katakana words (all `E3`) | 7,534 | +5.4% | +21% | +4.9% | +21% |
| 64 KB Japanese, 17 kana (all `E3`) | 1,254,029 | +7.6% | +12% | +7.1% | +10.0% |
| 64 B Russian, transliteration (`D0`/`D1`) | 2,279 | +12% | +6.6% | +13% | +8.1% |
| 1 KB Russian, transliteration | 30,431 | +15% | +13% | +10% | +22% |
| 64 KB Russian, transliteration | 2,234,978 | +13% | +13% | +9.2% | +14% |
| 1 KB of `<a>&"` repeated, `&<>"` → entities | 44,914 | +10% | +7.7% | +5.2% | +11% |

The Cyrillic table on English text is fast because no byte starts a key. On Russian text nearly every other byte does.

The 19-byte call gets 5% slower with the loop, against 2–6% faster with the PR alone.

The author's numbers are from aarch64 and other inputs. A 20-byte string with 4 escapes is unchanged there. My 19-byte one is −2% / −6% here. For 20 word replacements the author reports 1.25× faster. My 20-word table has 14 distinct first bytes, so it takes the slow path above, and it's +2.4% / +14% here.

Full tables with the spread of the passes, instructions and the master / PR ratio: [`data/main/summary.md`](data/main/summary.md), [`data/tightloop/summary.md`](data/tightloop/summary.md), [`data/long/summary.md`](data/long/summary.md), master against master: [`data/aa/summary.md`](data/aa/summary.md). Raw runs: `data/*/raw.txt`. Rows are labelled from [`labels.txt`](labels.txt).

## Why more than 4 first bytes got slower

With 5 or more first bytes the PR tests one byte, then `continue`s back to the top of the main loop. There it checks `first_byte_count == 1` and the SIMD case again before the next byte. Clang 21 compiles this into a jump back to the loop head, a jump to the scalar test, and a jump to the increment. On 1 MB with no match the PR retires 480 M taken branches against 141 M on master. Mispredicts are 0.50–0.51 M on both. In this single whole-process run instructions grow 6.5% and cycles 68% (`perf stat`, 108 calls).

[`tightloop.diff`](tightloop.diff) scans in a `while` loop inside that branch, the same way the PR already handles the tail after the SIMD blocks. Output is the same as master on the same 60,000 cases.

## Correctness

[`dt25847.php`](dt25847.php) calls `strtr()` with random tables and inputs, and prints a hash of each result. Tables have 1–6 distinct first bytes, which covers `memchr()`, SIMD and the bitset paths. Key bytes include `≥ 0x80` and `\0`. Keys are 1–4, 5–40 and 250–300 bytes long, some longer than the input, plus numeric keys and an empty key. Inputs are 0–3,000 bytes, sized around the 16-byte blocks, with keys planted at random places and at the very end.

- Seeds 1–3, 20,000 cases each: master, the PR (GCC 15 and Clang 21) and the PR with [`tightloop.diff`](tightloop.diff) (GCC 15) print the same output.
- ASan/UBSan debug build, seed 1, 3,000 cases: same output as master, no reports.
- Mutations are caught: using `first_bytes[1]` for the third SIMD vector, and testing `key[0]` instead of `key[1]` in the second-byte filter.

Not tested: aarch64 (NEON), 32-bit, ZTS, the out-of-memory path. `ZEND_HAS_OOM()` is now checked only before a replacement, not at every byte.

## Method

- AMD Ryzen 9 5950X, Ubuntu 26.04, GCC 15.2 and Clang 21.1, pinned to one core. Flags of the official Docker image: `-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, `-Wl,-O1 -pie`. CLI only, `-n` (no opcache).
- Cycles per call = (`perf stat` cycles of a run with n calls − a run with 0 calls) / n. Inputs are built before the loop from word lists in [`mb.php`](mb.php), with a fixed seed.
- Each pass runs master and the PR back to back, alternating the order. The change is the median over passes of PR / master of the same pass.
- The same input is passed on every call, so on 20- and 64-byte inputs the branch predictor learns it.
- One machine, x86-64 with SSE2 only. I couldn't measure on Intel, or on aarch64 where the author measured.

## Reproduce

```sh
export R=$PWD/builds
./build.sh base gcc15
./build.sh p25847 gcc15
./build.sh p25847+tightloop gcc15
# the same with clang21; add "asan" for the ASan/UBSan debug build
./ab.sh out 15 25847 $(awk '{print $1}' ncal.txt)
./ab.sh out-tl 5 25847+tightloop $(awk '{print $1}' ncal.txt)
NCAL=ncal-long.txt ./ab.sh out-long 5 25847 s_nomatch_1m s_tpl_3_250k
./table.py out/raw.txt --full --times --labels labels.txt
builds/p25847-gcc15/sapi/cli/php -n dt25847.php 1 20000 | tail -2   # compare with master
for b in base p25847 p25847+tightloop; do
  perf stat -e cycles,instructions,branches,branch-misses,ex_ret_brn_tkn taskset -c 15 \
    builds/$b-clang21/sapi/cli/php -n mb.php s_nomatch6_1m 108 > /dev/null
done   # ex_ret_brn_tkn = retired taken branches, an AMD Zen event
```

`CPU=<n>` picks the core, 15 by default. `CCS="gcc15"` limits the compilers.
