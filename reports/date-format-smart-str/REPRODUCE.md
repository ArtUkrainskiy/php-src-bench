# Reproduce the date formatting report

About 75 minutes on a 16-core machine. Run all steps in one shell. Needs:
- git, Python 3, `taskset`, GCC and clang;
- the build tools of php-src: on Debian or Ubuntu `sudo apt install build-essential autoconf bison re2c pkg-config clang linux-tools-$(uname -r)`, on Fedora `sudo dnf install gcc make autoconf bison re2c pkgconf clang perf`. The builds use `--disable-all`, so no library headers are needed;
- `perf` with access to hardware counters (`kernel.perf_event_paranoid` ≤ 2);
- about 15 GB free disk: `bench build` wants 10 GB free before each build.

`./bench doctor` lists what the machine has and lacks.

1. Sources (a few minutes). The report compares four trees: master, ndossche's proof of concept from php-src#20758 ported to the same master, php-src#25738 on its own, and the change, which is #25738 plus one commit. The patches are in this directory, so the trees don't depend on branches that may move:

   ```
   git clone https://github.com/ArtUkrainskiy/php-src-bench.git
   git clone --filter=blob:none https://github.com/php/php-src.git
   cd php-src
   M=5c230f1e03d496ab768c556467dda0aa7842c929
   R=$PWD/../php-src-bench/reports/date-format-smart-str
   git checkout -q -B dfs-lazy $M && git -c user.name=repro -c user.email=repro@example.invalid am -q $R/0001-ext-date-Look-up-the-time-zone-offset-in-date_format.patch
   git checkout -q -B dfs-chg dfs-lazy && git -c user.name=repro -c user.email=repro@example.invalid am -q $R/0002-ext-date-Format-dates-and-intervals-without-slprintf.patch
   git checkout -q -B dfs-poc $M && git apply $R/poc-20758-ported.diff && git -c user.name=repro -c user.email=repro@example.invalid commit -q -am "php-src#20758 ported to master"
   git checkout -q --detach $M
   git rev-parse dfs-lazy^{tree} dfs-chg^{tree} dfs-poc^{tree}
   cd ../php-src-bench
   ```

   The three tree hashes must be `17a1f670efe453cbda63c90239ad56334107ebc3`, `cbbcade7b25502bde6d00fd6e3dfe384f2cd8a1c` and `9475748a648433708356fa58c3c2cc50bbfbdfa1`. The measured change had the same code without the new test `date_format_padding.phpt`, which was added after the series; the test doesn't go into the binary.

2. Builds (about 30 minutes, `ok: …/sapi/cli/php` after each and `builds done` at the end). `bench build` takes the sources from `../php-src`. The default profile is `docker`: the flags of the official Docker image, with `--enable-werror`. Master and the change are full builds, since steps 4 and 6 run php-src tests in them; the proof of concept and #25738 are `--slim`. `bench build --cc` names a build after the compiler's major version, so `G` and `C` pick up yours.

   Start here on a rerun in a new shell. If your compiler stops on a warning outside this change, run `BENCH_BUILD_OPTS=--no-werror $R/build.sh …` and say so in your results.

   ```
   cd php-src-bench
   R=reports/date-format-smart-str
   P=${BENCH_BUILDS:-../php-builds}
   M=5c230f1e03d496ab768c556467dda0aa7842c929
   $R/build.sh $M dfs-poc dfs-lazy dfs-chg
   G=$(cd $P && ls -d dfs-base-gcc* | sed 's/dfs-base-//'); C=$(cd $P && ls -d dfs-base-clang* | sed 's/dfs-base-//'); echo $G $C
   $P/dfs-chg-zts/sapi/cli/php -v | head -1     # ends with "(ZTS ...)"
   ```

   With builds of two GCC or clang versions in `$P`, set `G` and `C` by hand. Your build names carry your compiler versions, so they differ from those in `data/`; hashes and counts must match.

3. Output comparison (about a minute). Every line must say `reference` or `same`, and the last line `exit 0`. Expected: `3150dd963aab738d08574564ce9fcec6`, 169040 lines ([`data/difftest.txt`](data/difftest.txt)). The time zone database comes with php-src, so other machines should get the same hash.

   ```
   $R/difftest.sh $P/dfs-base-$G/sapi/cli/php $P/dfs-base-$C/sapi/cli/php $P/dfs-poc-$G/sapi/cli/php $P/dfs-lazy-$G/sapi/cli/php $P/dfs-chg-$G/sapi/cli/php $P/dfs-chg-$C/sapi/cli/php $P/dfs-chg-zts/sapi/cli/php
   USE_ZEND_ALLOC=0 $R/difftest.sh $P/dfs-base-$G/sapi/cli/php $P/dfs-base-asan/sapi/cli/php $P/dfs-chg-asan/sapi/cli/php
   ```

4. php-src tests of ext/date (about a minute per build, 5 with ASan):

   The new test of the change is only in the change's tree: copy it into the master builds to run it there too.

   ```
   for b in dfs-base-$G dfs-base-$C dfs-base-asan; do cp $P/dfs-chg-$G/ext/date/tests/date_format_padding.phpt $P/$b/ext/date/tests/; done
   $R/tests.sh $P/dfs-base-$G $P/dfs-base-$C $P/dfs-base-asan $P/dfs-chg-$G $P/dfs-chg-$C $P/dfs-chg-asan $P/dfs-chg-zts
   ```

   Expected ([`data/tests.txt`](data/tests.txt)): 0 failed, except `ExtendDateTime.phpt` on both ASan builds. 730 passed on the change, 729 on master: the change also has the new test of #25738. 19 skipped everywhere; ASan one less passed.

5. The series (about 10 minutes on a Ryzen 9 5950X). `bench compare` picks a P-core that isn't CPU 0 or its sibling; check it is idle with `./bench check`. The first `bench table` prints the table of the README, the second the tables of [`FULL-TABLES.md`](FULL-TABLES.md):

   ```
   O=$PWD/results/date-format-smart-str; mkdir -p $O     # results/ is not tracked by git
   ./bench compare $R/date.php $G=dfs-base-$G:dfs-chg-$G $C=dfs-base-$C:dfs-chg-$C $G-poc=dfs-base-$G:dfs-poc-$G $C-poc=dfs-base-$C:dfs-poc-$C $G-on25738=dfs-lazy-$G:dfs-chg-$G $C-on25738=dfs-lazy-$C:dfs-chg-$C --passes 15 --out $O/series.json
   ./bench table $O/series.json --labels $R/labels.txt --no-control
   ./bench table $O/series.json --full
   ```

   For a quick try add `--passes 1 --filter "UTC" --out $O/quick.json` instead of `--out $O/series.json`, and run `bench table` on it without `--labels`. One pass swings by up to 10% on this machine, so it shows the large rows only.

6. Do the checks catch mistakes (about 15 minutes)? `mutants.sh` edits `ext/date/php_date.c` inside the build of the change, rebuilds it and restores it at the end. Run it after the series, since it rebuilds the binary the series measures:

   ```
   $R/mutants.sh $P/dfs-chg-$G $P/dfs-base-$G/sapi/cli/php
   ```

   Expected: the table of [`data/mutants.txt`](data/mutants.txt). Without the new test, as in [`data/mutants-without-new-test.txt`](data/mutants-without-new-test.txt):

   ```
   mv $P/dfs-chg-$G/ext/date/tests/date_format_padding.phpt $O/
   $R/mutants.sh $P/dfs-chg-$G $P/dfs-base-$G/sapi/cli/php
   mv $O/date_format_padding.phpt $P/dfs-chg-$G/ext/date/tests/
   ```

7. Code size ([`data/sizes.txt`](data/sizes.txt)):

   ```
   for b in dfs-base-$G dfs-chg-$G dfs-base-$C dfs-chg-$C; do echo "== $b"; nm -S $P/$b/sapi/cli/php | grep -E ' (date_format|date_interval_format|php_date_append_[a-z_]+)$'; done
   ```

   `nm -S` prints sizes in hex.

8. Clean up:

   ```
   for b in dfs-base-$G dfs-base-$C dfs-poc-$G dfs-poc-$C dfs-lazy-$G dfs-lazy-$C dfs-chg-$G dfs-chg-$C dfs-base-asan dfs-chg-asan dfs-chg-zts; do ./bench rm $b || true; done
   rm -rf "$O"
   git -C ../php-src branch -D dfs-lazy dfs-chg dfs-poc
   ```
