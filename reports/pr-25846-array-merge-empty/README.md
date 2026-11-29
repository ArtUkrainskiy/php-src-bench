# array_merge() with empty arguments (php-src PR #25846)

Review material for [php/php-src#25846](https://github.com/php/php-src/pull/25846), "perf: ext/standard: Skip empty inputs and optimize packed src in array_merge()". The PR diff ([`25846.diff`](25846.diff)) is applied without NEWS and UPGRADING to the master commit fixed in [`build.sh`](build.sh).

`[]` is not a packed array internally. On master a leading `[]` makes `array_merge()` build a hash, and every later list goes in one element at a time. The PR starts from the first non-empty argument, skips empty ones, and adds a loop for appending a list to a hash.

## Summary

- **A leading or middle empty array costs much less.** `array_merge([], $a, $b)` with two 1,000-element lists takes 67–70% fewer cycles. With 4-element lists it takes 18–27% fewer. All-empty calls take 27–28% fewer.
- **Calls without empty arguments stay within 6% of master.** The largest change is +5.9% on Clang 21 for eight small lists, with 1.4% more instructions. I didn't look into that one.
- **One narrow case changes the next key.** Master resets a stale next free index when it merges an emptied packed array. The PR skips empty arrays before that happens. Details are below. Open PR [#24404](https://github.com/php/php-src/pull/24404) fixes this whole class. With #24404 applied first, the PR matches a clean reference on 90,000 random calls.
- **The result uses 60% less memory** when it stays a list: 4.2 MB instead of 10.5 MB for two 100,000-element lists after `[]`.
- **The new list-into-hash loop** gives 6.4–6.6% fewer instructions for `array_merge(['k' => 1], $a, $b)`. Cycles are the same on GCC 15 and 5.5% fewer on Clang 21.

## Results

Change in CPU cycles per call against master, negative = fewer cycles (faster). Median of 15 passes. Arguments are variables built before the loop. Master against master in the same harness gives medians within ±1%, single passes up to ±15% on the shortest calls ([`data/aa`](data/aa/summary.md)).

| call | master, cycles (GCC 15) | GCC 15 | Clang 21 |
|---|--:|--:|--:|
| `array_merge([], $a, $b)`, 4-element lists | 389 | −18% | −27% |
| `array_merge([], $a, $b)`, 1,000-element lists | 32,645 | −67% | −70% |
| `array_merge([], [], [])` | 238 | −27% | −28% |
| `array_merge(...$l)`, 8 lists of 4, two empty | 778 | −26% | −31% |
| `array_merge(['k' => 1], $a, $b)`, 1,000-element lists | 32,536 | 0% | −5.5% |
| `array_merge_recursive([], $a, $b)`, small string-keyed | 472 | −3.8% | −5.3% |
| `array_merge($a, $b)`, 4-element lists | 321 | −3.5% | +3.8% |
| `array_merge($a, $b)`, 1,000-element lists | 10,723 | 0% | 0% |
| `array_merge($a, $b)`, 1,000 string keys each | 41,679 | +1.3% | +0.6% |
| `array_merge(...$l)`, 8 lists of 4 | 646 | −0.9% | +5.9% |
| `$r = array_merge($r, [$i, $i])` 100 times | 79,464 | +0.9% | +2.5% |

With two arguments and one of them empty, master already returns the other array without a copy. From reading the code, the PR gains with three or more arguments, or with an empty array before a list with holes. I measured only the first.

The result also gets smaller. `array_merge([], $a, $b)` with two 100,000-element lists returns a packed array of 4.2 MB on the PR. On master it's a hash of 10.5 MB, so the PR's result is 60% smaller ([`mem.php`](mem.php), [`data/memory.txt`](data/memory.txt), `memory_get_usage()`).

Full table with the spread of the passes and instructions: [`data/main/summary.md`](data/main/summary.md), master against master: [`data/aa/summary.md`](data/aa/summary.md). Raw runs: `data/*/raw.txt`. Rows are labelled from [`labels.txt`](labels.txt).

## The next key after an emptied array

A function can return a list whose last element was unset. Such a list remembers the old next index. When it's the first argument and a temporary, `array_merge()` reuses it in place and keeps that index. That's the bug #24404 fixes.

On master, merging another packed array that is empty resets the index as a side effect. The PR returns early for an empty source, so the reset doesn't happen ([`rep-merge3.php`](rep-merge3.php)):

```php
function holey() { $a = range(1, 4); unset($a[3]); return $a; }
$e = [1]; unset($e[0]); // empty, still packed
$r = array_merge(holey(), $e, $e);
$r[] = 'y';
echo json_encode($r);
// master: [1,2,3,"y"]
// PR:     {"0":1,"1":2,"2":3,"4":"y"}
```

It needs both a temporary first argument with an unset tail and an emptied packed argument. Merging #24404 first fixes it, because #24404 resets the index when it reuses the first argument.

## Correctness

- [`dt25846.php`](dt25846.php) compares the output with master on 20,000 random calls with 1–5 arguments. Arguments are empty arrays, emptied arrays, lists with and without holes, string keys, int keys, nested arrays and references. They're passed as variables, with a temporary first argument, or spread from an array of fresh arrays. After the call it appends `$r[] = 'X'` and checks that the arguments didn't change. Every difference from master involves an emptied array with a stale next index. In those cases master numbers the result from 2 and the PR from 0, and 0 is correct.
- [`dt25846o.php`](dt25846o.php) checks each call against the same call on clean copies of the arguments (`unserialize(serialize())`, passed as variables). The PR alone gives 1,689 and 1,667 mismatches on 30,000 calls (seeds 1 and 2). All of them come from a stale next index: either a temporary first argument with an unset tail, or the two-argument shortcut that #24404 changes. #24404 alone gives 0 mismatches on seeds 1–2. #24404 plus this PR gives 0 on seeds 1–3, and also under ASan/UBSan (seed 4, 5,000 calls).

Running these fuzzers on master also hits a separate heap-buffer-overflow in `array_merge()`, unrelated to this PR, when a reused temporary first argument has a hole. The three published commands (seed 1) stay clear of it, other seeds abort master with `zend_mm_heap corrupted`. [#24404](https://github.com/php/php-src/pull/24404) removes it too. Reported in [#25888](https://github.com/php/php-src/issues/25888).

Not tested: 32-bit and ZTS builds, aarch64.

## Method

- AMD Ryzen 9 5950X, Ubuntu 26.04, GCC 15.2 and Clang 21.1, pinned to one core. Flags of the official Docker image: `-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, `-Wl,-O1 -pie`. CLI only, `-n` (no opcache).
- Cycles per call = (`perf stat` cycles of a run with n calls − a run with 0 calls) / n.
- Each pass runs master and the PR back to back, alternating the order. The change is the median over passes of PR / master of the same pass.
- Cycles include the closure call and the loop around `array_merge()`. On calls of 240–650 cycles that's a noticeable share, so small changes there are within the noise.
- One machine, x86-64 only. I couldn't measure on Intel or on aarch64.

## Reproduce

```sh
export R=$PWD/builds
./build.sh base gcc15
./build.sh p25846 gcc15
./build.sh p24404+25846 gcc15     # #24404 first, then this PR
./ab.sh out 15 25846 $(awk '{print $1}' ncal.txt)
./table.py out/raw.txt --full --labels labels.txt
builds/p24404+25846-gcc15/sapi/cli/php -n dt25846o.php 1 30000 | tail -2
builds/base-gcc15/sapi/cli/php -n dt25846.php 1 20000 | tail -2   # compare with the PR build
for b in base p25846; do echo "$b $(builds/$b-gcc15/sapi/cli/php -n -d memory_limit=1G mem.php m_e_2x100k)"; done
```

`CPU=<n>` picks the core, 15 by default. `CCS="gcc15"` limits the compilers.
