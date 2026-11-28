# array_unique() with integer keys (php-src PR #25845)

Review material for [php/php-src#25845](https://github.com/php/php-src/pull/25845), "perf: ext/standard: Avoid int-to-string conversion in array_unique()". The PR diff ([`25845.diff`](25845.diff)) is applied without NEWS and UPGRADING to the master commit fixed in [`build.sh`](build.sh).

With the default `SORT_STRING`, `array_unique()` remembers every value it has seen in a hash table. On master each integer becomes a temporary string first. The PR stores integers as integer keys. Once the first integer shows up, it also adds an integer key for every numeric string already seen, so `1` and `"1"` still match.

## Summary

- **Integer keys share low bits, so some inputs get quadratic.** For an integer key the hash table picks the slot from the low bits of the value. Values like `$i * 4096` or `$i << 20` all land in a few slots. 10,000 distinct multiples of 4096 take 67–69× the cycles of master, and 10,000 values of `$i << 20` take 229–236×. Master hashed the string form and didn't have this problem.
- **Scrambling the key fixes it and keeps the win.** Multiplying the key by an odd constant and rotating it ([`mix.diff`](mix.diff), on top of the PR) is a one-to-one mapping, so equal values still match. With it the same inputs take 63–74% fewer cycles than master, and the other integer cases keep their gains.
- **Integer inputs from 1,000 values up take 41–80% fewer cycles** with the PR and the fix. That holds for dense, sparse, random and timestamp values, and for ints mixed with numeric strings. An 8-element int array is 5–8% slower with the PR alone.
- **Peak memory drops 19–35%** on 200,000 integers, because master keeps a temporary string per distinct integer.
- **Numeric strings followed by one integer are 34–70% slower.** When the first integer arrives, the PR adds a second key for each numeric string seen so far. With the fix it's +46–47% at 100,000 strings. A few ints followed by plain strings are 4–12% slower.
- **Arrays of 1,000 or more strings** stay within 4% of master. GCC 15 is 0–4% faster, Clang 21 is 1–3% slower, and both run 1–3.5% more instructions. Eight strings are 4% slower on Clang 21.
- **Correctness:** same output as master on 60,000 random arrays, also under ASan/UBSan. The test catches a mutated alias pass.

## Results

Change in CPU cycles per `array_unique()` call against master, negative = fewer cycles (faster). Median of 15 passes for the PR and 5 passes for the PR with [`mix.diff`](mix.diff), each series with its own master runs. Each input is one array built before the loop. Master against master in the same harness gives medians within ±2.6%, single passes up to ±6% ([`data/aa`](data/aa/summary.md)).

| call | master, cycles (GCC 15) | GCC 15 | Clang 21 | PR + mix, GCC 15 | PR + mix, Clang 21 |
|---|--:|--:|--:|--:|--:|
| 1,000 distinct ints, `$i * 4096`, shuffled | 114,831 | +2610% | +2444% | −63% | −63% |
| 10,000 distinct ints, `$i * 4096`, shuffled | 1,239,076 | +6820% | +6583% | −67% | −66% |
| 10,000 distinct ints, `$i << 20`, shuffled | 1,297,418 | +23541% | +22843% | −74% | −72% |
| 1,000 ints from 0–700 | 112,195 | −69% | −70% | −70% | −73% |
| 1,000 ints, 101 distinct multiples of 1,000,003 | 102,159 | −77% | −78% | −77% | −78% |
| 10,000 random ints | 1,648,717 | −75% | −75% | −74% | −74% |
| 100,000 ints from 0–70,000 | 27,816,250 | −48% | −48% | −41% | −41% |
| 10,000 hourly timestamps | 2,073,081 | −64% | −65% | −79% | −80% |
| 1,000 daily timestamps | 155,104 | −2.3% | −12% | −77% | −80% |
| 1,000 values, int and numeric string alternate | 76,144 | −44% | −44% | −44% | −48% |
| 999 numeric strings, then one int | 40,205 | +70% | +67% | +69% | +66% |
| 99,999 numeric strings, then one int | 17,172,668 | +34% | +37% | +47% | +46% |
| 9 ints, then 991 strings | 39,673 | +4.1% | +12% | +2.8% | +10% |
| 1,000 strings `key123` | 38,991 | −2.9% | +3.2% | −3.5% | +3.6% |
| 1,000 numeric strings | 40,011 | −3.6% | +1.3% | −4.1% | +2.3% |
| 100,000 strings `key123` | 16,618,431 | 0% | +2.3% | −0.7% | +3.8% |
| 100,000 numeric strings | 17,183,002 | +0.8% | +1.4% | −2.0% | +1.9% |
| 1,000 floats, multiples of 0.25 | 418,252 | −2.4% | −3.5% | −2.3% | −2.8% |
| 8 ints from 0–5 | 513 | +7.5% | +5.4% | −4.8% | +2.4% |
| 8 strings `k0`–`k5` | 529 | −3.3% | +4.2% | −6.7% | +7.9% |

Daily timestamps are multiples of 86400 = 2^7 · 675. They gain little with the PR because they share 7 low bits.

Full tables with the spread of the passes, instructions and the master / PR ratio: [`data/main/summary.md`](data/main/summary.md), [`data/mix/summary.md`](data/mix/summary.md), master against master: [`data/aa/summary.md`](data/aa/summary.md). Raw runs: `data/*/raw.txt`. Rows are labelled from [`labels.txt`](labels.txt).

## Memory

Peak memory of one `array_unique()` call, measured with `memory_get_peak_usage()` ([`mem.php`](mem.php), [`data/memory.txt`](data/memory.txt), GCC 15):

| input | master | PR | PR + mix |
|---|--:|--:|--:|
| 200,000 ints from 0–140,000 | 18.1 MB | 14.7 MB (−19%) | 14.7 MB |
| 200,000 ints from 2^40–2^41 | 22.7 MB | 14.7 MB (−35%) | 14.7 MB |
| 200,000 strings `key123` | 14.7 MB | 14.7 MB | 14.7 MB |

Master keeps a temporary string for every distinct integer until the call ends. I didn't measure memory for the numeric-strings-then-int case.

## Why multiples of 2^k are slow

`zend_hash` finds the slot of an integer key as `h | nTableMask`, which keeps the low bits of the value. A table for 10,000 values has 32,768 slots. Multiples of 4096 use only 8 of them, so each lookup walks a chain of about 1,250 entries. The string form on master goes through a string hash that spreads such values.

Normal arrays with such keys have the same property. `array_unique()` didn't, because it hashed the values as strings.

[`mix.diff`](mix.diff) scrambles the key before it goes into the private `seen` table: `h * 0x9E3779B97F4A7C15`, then a 32-bit rotation. Both steps are one-to-one on 64 bits, so two values get the same key only if they are equal. On 32-bit builds it uses `h * 0x9E3779B9` and a 16-bit rotation instead. I only built and tested the 64-bit branch. The scramble costs a little on dense ints: 100,000 ints from 0–70,000 go from −48% to −41%. I didn't look into why.

## The alias pass

When the first integer arrives after N strings, the PR walks the N keys and adds an integer key for every numeric string. After 99,999 numeric strings that's about 53,000 more entries.

I also tried treating numeric strings as integers from the first element, with no alias pass ([`mixsym.diff`](mixsym.diff), on top of [`mix.diff`](mix.diff)). That lowers the worst case to +23–43%, but makes arrays of numeric strings without any integer 23–41% slower ([`data/mixsym/summary.md`](data/mixsym/summary.md)). The alias pass looks like the better trade-off.

## Correctness

[`dt25845.php`](dt25845.php) calls `array_unique()` on random arrays and prints a hash of the result and the input for each case. Every third case uses one of six flag settings, the rest use the default. Values come from a pool: ints including `PHP_INT_MIN` and `PHP_INT_MAX`, canonical and non-canonical numeric strings (`"01"`, `"-0"`, `" 1"`, `"1e3"`), strings past the int range, floats including `-0.0`, `NAN`, `INF`, bools, null, `Stringable` objects, references. Keys are packed, with holes, strings or shuffled ints.

- Seeds 1–3, 20,000 cases each: master, the PR (GCC 15 and Clang 21) and the PR with [`mix.diff`](mix.diff) (GCC 15) print the same output.
- ASan/UBSan debug build, seed 1, 3,000 cases: same output as master, no reports.
- With the alias pass disabled (`if (0)`), seed 1 gives a different total. The test sees that kind of bug.

Not tested: 32-bit and ZTS builds, aarch64.

## Method

- AMD Ryzen 9 5950X, Ubuntu 26.04, GCC 15.2 and Clang 21.1, pinned to one core. Flags of the official Docker image: `-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, `-Wl,-O1 -pie`. CLI only, `-n` (no opcache).
- Cycles per call = (`perf stat` cycles of a run with n calls − a run with 0 calls) / n. The input is built the same way in both runs.
- Each pass runs master and the PR back to back, alternating the order. The change is the median over passes of PR / master of the same pass.
- The same array is passed on every call. Master's hash of each string is computed once and cached, for master and the PR alike. On 8-element arrays the branch predictor learns the whole input.
- Cycles include the closure call and the loop around `array_unique()`, and kernel time such as page faults on the 100,000-element cases.
- One machine, x86-64 only. I couldn't measure on Intel or on aarch64, where the author measured.

## Reproduce

```sh
export R=$PWD/builds
./build.sh base gcc15                    # master
./build.sh p25845 gcc15                  # + the PR
./build.sh p25845+mix gcc15              # + the PR + mix.diff
./build.sh p25845+mix+mixsym gcc15       # + numeric strings as ints from the start
# the same with clang21; add "asan" for the ASan/UBSan debug build
./ab.sh out 15 25845 $(awk '{print $1}' ncal.txt)
./ab.sh out-mix 5 25845+mix $(awk '{print $1}' ncal.txt)
./table.py out/raw.txt --full --times --labels labels.txt
builds/base-gcc15/sapi/cli/php -n dt25845.php 1 20000 | tail -2    # compare with the PR build
for b in base p25845 p25845+mix; do echo "$b $(builds/$b-gcc15/sapi/cli/php -n -d memory_limit=1G mem.php u_int_200k)"; done
```

`ncal.txt` lists the number of calls per case. `CPU=<n>` picks the core, 15 by default. `CCS="gcc15"` limits the compilers. `perf` must be allowed to read cycles for the user.
