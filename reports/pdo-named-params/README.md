# PDO: named parameters without a scan per name

A php-src patch against master: [`pdo-named-param-map.patch`](pdo-named-param-map.patch), branch [`pdo-named-param-map`](https://github.com/ArtUkrainskiy/php-src/commits/pdo-named-param-map), "ext/pdo: Look up named parameters in a table when rewriting to positional".

## Summary

- **PDO_MySQL with native prepares.** `execute()` with 32 named parameters takes 10% fewer cycles, with 100 parameters 47–51% fewer, with 1,000 parameters 92–93% fewer. Statements with fewer than 16 placeholders run the old code: instructions within 0.1% of master. PDO_ODBC takes the same path and was checked for output, not measured.
- **One prepare, one execute.** The table is built on the first lookup, so a statement executed once pays for it. The threshold is where that stops costing instructions. At 16 placeholders, `prepare()` + `execute()` costs between 0.5% fewer and 0.7% more instructions than master. With 100 parameters it saves 32–38%.
- **Output** matches master on MySQL, ODBC, SQLite and PostgreSQL, for 1 to 1,000 parameters and every binding style tried. The same holds under ASan/UBSan. The PDO tests fail on the same tests as master, NTS and ZTS.

## What changes

**Before.** PDO_MySQL with native prepares and PDO_ODBC accept only `?`. PDO's parser rewrites `:name` to `?` and keeps `bound_param_map`, a map from position to name. `rewrite_name_to_position()` walks that map for every parameter bound by name. That is about P²/2 string comparisons per `execute()` that passes an array. With 4,000 parameters on MySQL, `perf record` puts 95% of the time in that loop and `zend_string_equal_val()`.

**After.** A new field, `pdo_stmt_t.bound_param_names`, maps a name to its first position. It's built from `bound_param_map` on the first lookup by name, freed with the statement, and dropped if the parser fills the map again. A name that appears twice keeps its first position, as the loop did. Unknown names raise HY093 and the IM001 check runs as before. Below 16 placeholders the old loop runs unchanged. The branch to the table is `UNEXPECTED()`. Without it, Clang 21 rearranged the old loop: with 10 parameters, callgrind counted 22,283 instructions per `execute()` against master's 22,118, and 22,138 with `UNEXPECTED()`. The field is in an installed header, so the patch adds an UPGRADING.INTERNALS entry and is meant for master.

PostgreSQL is not affected: PDO maps each name to its `$N`, and the pgsql driver looks it up by hash. PDO_Firebird has its own name table. pdo_sqlite passes names to SQLite, which has its own scan.

## Results

Change in CPU cycles per call against master, negative = fewer cycles (faster). Median over 15 passes of the patch against master of the same pass, range over the passes in brackets. `instructions` is the change in instructions, over both compilers. SQLite rows run code the patch doesn't touch.

<!-- bench-table core-series.json --labels labels.txt --full -->
| call | master, CPU cycles per call (GCC 15.2) | GCC 15.2 | clang 21.1 | instructions |
|---|--:|--:|--:|--:|
| SQLite, `execute()`, 1 named parameter | 1,905 | 0% (−5 … +4) ~ | −2% (−6 … +4) | 0% |
| SQLite, `execute()`, 3 named parameters | 8,653 | −1% (−2 … +2) | 0% (−3 … +3) ~ | 0% |
| SQLite, `execute()`, 7 named parameters | 10,921 | +1% (−2 … +3) | 0% (−3 … +6) | 0% |
| SQLite, `execute()`, 8 named parameters | 11,537 | 0% (−2 … +3) ~ | 0% (−1 … +4) ~ | 0% |
| SQLite, `execute()`, 16 named parameters | 17,435 | +1% (−4 … +4) | 0% (−1 … +2) | 0% |
| SQLite, `execute()`, 24 named parameters | 24,777 | 0% (−5 … +2) | 0% (−6 … +2) ~ | 0% |
| SQLite, `execute()`, 32 named parameters | 33,399 | 0% (−1 … +1) ~ | 0% (−1 … +1) ~ | 0% |
| SQLite, `execute()`, 100 named parameters | 136,138 | 0% (−6 … +1) | 0% (−1 … +1) ~ | 0% |
| SQLite, `execute()`, 1,000 named parameters | 7,087,844 | 0% (−1 … +1) | 0% (0 … +1) | 0% |
| SQLite, `execute()`, 100 `?` | 63,072 | 0% (−1 … +2) ~ | +1% (−1 … +7) | 0% |
| MySQL, `execute()`, 1 named parameter | 12,080 | +10% (−15 … +20) | −3% (−12 … +5) | 0% |
| MySQL, `execute()`, 3 named parameters | 14,582 | +3% (−9 … +17) | −5% (−11 … +4) | 0% |
| MySQL, `execute()`, 7 named parameters | 16,046 | 0% (−8 … +12) ~ | −3% (−9 … +3) | 0% |
| MySQL, `execute()`, 8 named parameters | 16,290 | +1% (−8 … +48) | −5% (−10 … +3) | 0% |
| MySQL, `execute()`, 16 named parameters | 19,870 | 0% (−9 … +11) ~ | −2% (−9 … +2) | −8% … −6% |
| MySQL, `execute()`, 24 named parameters | 23,795 | −3% (−12 … +4) | −6% (−14 … 0) | −14% … −11% |
| MySQL, `execute()`, 32 named parameters | 28,286 | −10% (−16 … −2) | −10% (−16 … −5) | −21% … −17% |
| MySQL, `execute()`, 100 named parameters | 98,908 | −51% (−54 … −49) | −47% (−48 … −45) | −56% … −51% |
| MySQL, `execute()`, 1,000 named parameters | 5,576,255 | −93% (−93 … −93) | −92% (−92 … −91) | −93% … −92% |
| MySQL, `execute()`, 100 `?` | 36,879 | +2% (−3 … +7) | +2% (−6 … +6) | 0% |
| SQLite, `prepare()` + `execute()`, 8 named parameters | 23,614 | 0% (−2 … +3) ~ | −1% (−4 … +2) | 0% |
| SQLite, `prepare()` + `execute()`, 12 named parameters | 28,883 | 0% (−2 … +4) ~ | −1% (−3 … +4) | 0% |
| SQLite, `prepare()` + `execute()`, 16 named parameters | 35,264 | 0% (−3 … +2) ~ | −1% (−3 … +1) | 0% |
| SQLite, `prepare()` + `execute()`, 24 named parameters | 48,612 | +1% (−1 … +2) | −1% (−3 … +1) | 0% |
| SQLite, `prepare()` + `execute()`, 32 named parameters | 63,693 | 0% (−1 … +3) ~ | −1% (−2 … 0) ~ | 0% |
| SQLite, `prepare()` + `execute()`, 100 named parameters | 271,906 | 0% (−1 … +1) | 0% (−1 … +3) ~ | 0% |
| MySQL, `prepare()` + `execute()`, 8 named parameters | 37,729 | +1% (−7 … +9) | −3% (−11 … +9) | 0% |
| MySQL, `prepare()` + `execute()`, 12 named parameters | 40,382 | +2% (−13 … +10) | −2% (−9 … +7) | 0% |
| MySQL, `prepare()` + `execute()`, 16 named parameters | 43,247 | +3% (−6 … +9) | +1% (−5 … +6) | 0% … +1% |
| MySQL, `prepare()` + `execute()`, 24 named parameters | 50,447 | +1% (−8 … +6) ~ | −3% (−7 … +5) | −4% … −2% |
| MySQL, `prepare()` + `execute()`, 32 named parameters | 57,504 | −2% (−7 … +3) | −2% (−8 … +2) | −8% … −6% |
| MySQL, `prepare()` + `execute()`, 100 named parameters | 148,004 | −32% (−33 … −25) | −28% (−30 … −24) | −38% … −32% |

Control: master against itself.

| call | master, CPU cycles per call (GCC 15.2) | A/A start | A/A end |
|---|--:|--:|--:|
| SQLite, `execute()`, 1 named parameter | 1,910 | −1% (−5 … +3) | +1% (−5 … +4) |
| SQLite, `execute()`, 3 named parameters | 8,567 | 0% (−2 … +4) | 0% (−3 … +3) |
| SQLite, `execute()`, 7 named parameters | 10,900 | 0% (−3 … +3) | 0% (−3 … +1) |
| SQLite, `execute()`, 8 named parameters | 11,470 | 0% (−1 … +2) | 0% (−2 … +2) |
| SQLite, `execute()`, 16 named parameters | 17,353 | 0% (−3 … +1) | 0% (−2 … +2) |
| SQLite, `execute()`, 24 named parameters | 24,712 | 0% (−1 … +2) | 0% (−11 … +2) |
| SQLite, `execute()`, 32 named parameters | 33,433 | 0% (−2 … +1) | 0% (−4 … +1) |
| SQLite, `execute()`, 100 named parameters | 135,742 | 0% (−12 … +1) | 0% (−1 … +1) |
| SQLite, `execute()`, 1,000 named parameters | 7,076,858 | 0% (0 … 0) | 0% (0 … 0) |
| SQLite, `execute()`, 100 `?` | 63,058 | 0% (−1 … +3) | 0% (−2 … +2) |
| MySQL, `execute()`, 1 named parameter | 11,807 | +1% (−10 … +7) | −1% (−5 … +6) |
| MySQL, `execute()`, 3 named parameters | 14,217 | +1% (−4 … +2) | −1% (−3 … +5) |
| MySQL, `execute()`, 7 named parameters | 15,949 | −1% (−5 … +6) | −1% (−3 … +2) |
| MySQL, `execute()`, 8 named parameters | 16,438 | 0% (−3 … +4) | 0% (−4 … +6) |
| MySQL, `execute()`, 16 named parameters | 19,231 | −1% (−4 … +4) | −1% (−3 … +2) |
| MySQL, `execute()`, 24 named parameters | 23,344 | 0% (−2 … +4) | −1% (−20 … +3) |
| MySQL, `execute()`, 32 named parameters | 27,766 | −1% (−2 … +1) | 0% (−3 … +10) |
| MySQL, `execute()`, 100 named parameters | 113,801 | +1% (−5 … +21) | 0% (−1 … +1) |
| MySQL, `execute()`, 1,000 named parameters | 5,595,164 | 0% (0 … 0) | 0% (0 … 0) |
| MySQL, `execute()`, 100 `?` | 36,495 | 0% (−15 … +2) | 0% (−7 … +14) |
| SQLite, `prepare()` + `execute()`, 8 named parameters | 23,710 | 0% (−2 … +4) | 0% (−2 … +2) |
| SQLite, `prepare()` + `execute()`, 12 named parameters | 28,926 | 0% (−2 … +2) | 0% (−3 … +2) |
| SQLite, `prepare()` + `execute()`, 16 named parameters | 35,153 | 0% (−4 … +2) | 0% (−2 … +3) |
| SQLite, `prepare()` + `execute()`, 24 named parameters | 48,641 | 0% (−3 … +1) | 0% (−2 … +8) |
| SQLite, `prepare()` + `execute()`, 32 named parameters | 63,294 | 0% (−3 … +2) | −1% (−3 … +2) |
| SQLite, `prepare()` + `execute()`, 100 named parameters | 271,565 | 0% (−1 … +1) | 0% (−1 … +1) |
| MySQL, `prepare()` + `execute()`, 8 named parameters | 36,345 | 0% (−5 … +6) | 0% (−2 … +6) |
| MySQL, `prepare()` + `execute()`, 12 named parameters | 39,491 | 0% (−2 … +5) | 0% (−5 … +3) |
| MySQL, `prepare()` + `execute()`, 16 named parameters | 42,042 | 0% (−4 … +4) | 0% (−3 … +2) |
| MySQL, `prepare()` + `execute()`, 24 named parameters | 49,364 | 0% (−4 … +4) | +1% (−2 … +3) |
| MySQL, `prepare()` + `execute()`, 32 named parameters | 55,976 | 0% (−2 … +6) | +1% (−3 … +3) |
| MySQL, `prepare()` + `execute()`, 100 named parameters | 146,169 | 0% (−1 … +1) | 0% (−1 … +2) |

~: within noise, the change is no larger than the difference between master and master on the same row.
<!-- /bench-table -->

Instructions per call against master by compiler, from [`instructions.php`](instructions.php) (`aa`, `aa2`: master against master at the start and the end):

```
case                                                 aa    gcc15  clang21      aa2
execute() @ mysql named P=1                       +0.0%    +0.1%    -0.0%    -0.0%
execute() @ mysql named P=3                       -0.0%    +0.1%    +0.1%    +0.0%
execute() @ mysql named P=7                       +0.0%    +0.1%    +0.1%    +0.0%
execute() @ mysql named P=8                       -0.0%    +0.1%    +0.1%    +0.0%
execute() @ mysql named P=16                      -0.0%    -8.0%    -5.8%    +0.0%
execute() @ mysql named P=24                      -0.0%   -13.9%   -11.0%    +0.0%
execute() @ mysql named P=32                      +0.0%   -20.7%   -16.9%    +0.0%
execute() @ mysql named P=100                     -0.0%   -56.3%   -50.6%    +0.0%
execute() @ mysql named P=1000                    -0.0%   -93.3%   -91.8%    +0.0%
execute() @ mysql positional P=100                +0.0%    -0.0%    +0.0%    +0.0%
prepare() + execute() @ mysql named P=8           +0.0%    +0.1%    +0.0%    -0.0%
prepare() + execute() @ mysql named P=12          -0.0%    +0.1%    +0.1%    -0.0%
prepare() + execute() @ mysql named P=16          -0.0%    -0.5%    +0.7%    -0.0%
prepare() + execute() @ mysql named P=24          +0.0%    -3.9%    -2.1%    -0.0%
prepare() + execute() @ mysql named P=32          -0.0%    -8.1%    -5.7%    +0.0%
prepare() + execute() @ mysql named P=100         +0.0%   -37.7%   -32.4%    -0.0%
```

## Choosing the threshold

A statement that is prepared and executed once builds the table for one lookup per name. That doesn't pay off for few names. A separate series built the patch with thresholds of 8, 16 and 32 (GCC 15, 5 passes, no master-against-master control). Change in instructions against master for `prepare()` + `execute()`:

```
case                                                 m8      m16      m32
prepare() + execute() @ mysql named P=8           +1.1%    +0.1%    +0.1%
prepare() + execute() @ mysql named P=12          +0.3%    +0.1%    +0.1%
prepare() + execute() @ mysql named P=16          -0.5%    -0.5%    +0.0%
prepare() + execute() @ mysql named P=24          -3.8%    -3.9%    +0.1%
prepare() + execute() @ mysql named P=32          -8.1%    -8.1%    -8.1%
prepare() + execute() @ mysql named P=100        -37.7%   -37.7%   -37.7%
```

`m8`, `m16`, `m32` are the patch with that threshold. The table costs 1.1% at 8 placeholders and 0.3% at 12, and saves 0.5% at 16. So the threshold is 16. The cycles of this series and the SQLite rows, which the patch doesn't touch, are in [`threshold-series.json`](threshold-series.json): `./bench table threshold-series.json --full --labels labels-threshold.txt`.

## Correctness

[`difftest-named.php`](difftest-named.php) prints one line per case. It covers P = 1, 2, 3, 7, 8, 9, 15, 16, 17, 23, 24, 25, 40 and 1,000, with values bound in order, reversed and shuffled, with `bindValue()` twice and with `bindParam()`. It adds unknown and missing names, a name without the colon, repeated names (also bound by number), names that differ in case, a NUL byte inside the name, a name that is a prefix of another, `?` mixed with names, binding by number, then by name. For SQLite it adds `@name`, `$name`, `?NNN` and `:a` together with `?1`. Every case also runs with 6, 20 and 25 extra parameters, so each one lands on both sides of the threshold. Every statement runs in `ERRMODE_SILENT` and `ERRMODE_EXCEPTION`, against SQLite, MySQL 8.4 with native prepares, ODBC with the SQLite ODBC driver and PostgreSQL 17.

- The output of the patch is identical to master's with GCC 15.2, Clang 21.1, and a Clang 21.1 debug build with ASan and UBSan. The sanitizers report nothing.
- `run-tests.php` for `ext/pdo_sqlite`, `ext/pdo_mysql`, `ext/pdo_pgsql`, `ext/pdo_odbc` and the shared `ext/pdo` tests, on the ASan build and on a ZTS ASan build. The patch fails on the same tests as master: one in pdo_mysql, one in pdo_pgsql and nine in pdo_odbc. All of these depend on the environment: the server configuration and ODBC drivers other than SQLite's.
- The patch adds `pdo_mysql_prepare_native_many_named_placeholders.phpt`. It binds 20 parameters by name in reverse order, then by number, then an unknown name. It passes on master and fails on a mutant that counts positions from 1.

Not covered: Intel and aarch64, 32-bit builds, Windows, ODBC with drivers other than SQLite's. Memory used by the table was not measured.

## Method

- AMD Ryzen 9 5950X, Ubuntu 26.04, CPU 15 (its sibling idle), GCC 15.2 and Clang 21.1. The CPU governor was `powersave` with turbo on. Flags of the official Docker image: `-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64`, `-Wl,-O1 -pie`, plus `--enable-werror`.
- `./bench compare` with [`named-params.php`](named-params.php). A case calls `np_execute()` or `np_prepare_execute()` in a loop. The first call of a process prepares the statement. `execute()` rows reuse it and pass the values as an array, then `fetchAll()`. The query is `SELECT 1 WHERE 1 IN (:p0, :p1, …)`.
- Cycles per call = (`perf stat` user-space cycles of a process with n calls − a process with 0 calls) / n. A process runs about 50 ms. Master and the patch alternate. The change is the median over 15 passes of patch / master of the same pass. Master against master runs at the start and the end.
- MySQL 8.4 runs in Docker on other cores. Only the cycles of the PHP process count. The round trip to the server makes MySQL rows noisy: master against master gives medians within 1.5%, and single passes vary by up to 21%. Instructions are steady and back every MySQL row.

## Reproduce

From the root of this repository, with php-src next to it, Docker and `perf` access to the cycle counter:

```sh
git -C ../php-src fetch https://github.com/ArtUkrainskiy/php-src.git pdo-named-param-map:pdo-named-param-map
export BENCH_CONFIGURE_EXTRA="--enable-pdo --with-pdo-sqlite --with-pdo-mysql --with-pdo-pgsql --with-pdo-odbc=unixODBC,/usr --enable-mysqlnd"
BASE=$(git -C ../php-src rev-parse pdo-named-param-map~1)
for cc in gcc clang; do
  CC=$cc ./bench build np-master-$cc $BASE
  CC=$cc ./bench build np-core-$cc pdo-named-param-map
done

# mysqlnd without OpenSSL needs mysql_native_password; keep the server off the measured core
docker run -d --name np-mysql --cpuset-cpus 0-7 -e MYSQL_ROOT_PASSWORD=bench -e MYSQL_DATABASE=test -p 127.0.0.1:53307:3306 mysql:8.4 --mysql-native-password=ON
# once the server accepts connections:
docker exec np-mysql mysql -uroot -pbench -e "ALTER USER 'root'@'%' IDENTIFIED WITH mysql_native_password BY 'bench'"

D=reports/pdo-named-params
./bench compare $D/named-params.php gcc15=np-master-gcc:np-core-gcc clang21=np-master-clang:np-core-clang --passes 15 --out core.json
./bench table core.json --full --labels $D/labels.txt
$(./bench php) -n $D/instructions.php core.json
```

Another MySQL address goes into `NP_MYSQL_DSN`. The tables above come from [`core-series.json`](core-series.json): `./bench table $D/core-series.json --full --labels $D/labels.txt`.

The differential test needs the same MySQL, plus PostgreSQL and the SQLite ODBC driver (`libsqliteodbc` on Debian and Ubuntu):

```sh
docker run -d --name np-pg -e POSTGRES_PASSWORD=bench -p 127.0.0.1:55433:5432 postgres:17
export PDO_MYSQL_DSN='mysql:host=127.0.0.1;port=53307;dbname=test' PDO_MYSQL_USER=root PDO_MYSQL_PASS=bench
export PDO_PGSQL_DSN='pgsql:host=127.0.0.1;port=55433;dbname=postgres' PDO_PGSQL_USER=postgres PDO_PGSQL_PASS=bench
for b in np-master-gcc np-core-gcc; do
  for d in sqlite mysql odbc pgsql; do ../php-builds/$b/sapi/cli/php -n $D/difftest-named.php $d > dt-$b-$d.txt; done
done
for d in sqlite mysql odbc pgsql; do cmp dt-np-master-gcc-$d.txt dt-np-core-gcc-$d.txt; done
```
