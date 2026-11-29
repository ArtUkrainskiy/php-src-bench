#!/bin/bash
# build.sh <base|br|inline|helper-all|br-m1|br-m2|br-m3> <gcc15|clang21> [asan|zts]
# base = php-src master at BASE. br = BASE + branch.patch (raw data calls it "pr").
# inline, helper-all = BASE + data/<name>/string.c.diff, the two dropped variants.
# br-mN = br plus mutant N (see mutate.sh).
# Flags of the official Docker image plus --enable-werror, CLI only.
# asan: debug + ASan/UBSan. zts: --enable-zts + --enable-werror.
# gcc15 = gcc/g++ from PATH, clang21 = clang/clang++ from PATH; the script prints the compiler version.
# Result: $R/<name>-<cc>[-variant], R=./builds by default. An existing build is reused: delete it to rebuild.
# JOBS = make -j, all cores by default. Several builds can run in parallel.
set -eu
S=$(cd "$(dirname "$0")" && pwd)
BASE=6489f712165dafad9010530ffa0df65e88adbe6d
name=$1 cc=$2 var=${3:-}
case $cc in gcc15) CC=gcc CXX=g++ ;; clang21) CC=clang CXX=clang++ ;; *) echo "cc must be gcc15 or clang21" >&2; exit 1 ;; esac
R=${R:-$PWD/builds}; mkdir -p "$R"; dir=$R/$name-$cc${var:+-$var}
[ -e "$dir/sapi/cli/php" ] && { echo "$dir done"; exit 0; }
rm -rf "$dir"
exec 9> "$R/.src.lock"; flock 9
if [ ! -d "$R/src" ]; then
  git init -q "$R/src.tmp"; git -C "$R/src.tmp" fetch -q --depth 1 https://github.com/php/php-src.git "$BASE"
  git -C "$R/src.tmp" checkout -q FETCH_HEAD
  mv "$R/src.tmp" "$R/src"
fi
flock -u 9
cp -a "$R/src" "$dir"; cd "$dir"
case $name in
  base) ;;
  br|br-m*) git -c user.name=build -c user.email=build@example.invalid am -q "$S/branch.patch" ;;
  inline|helper-all) git apply "$S/data/$name/string.c.diff" ;;
  *) echo "unknown build $name" >&2; exit 1 ;;
esac
case $name in
  br-m1) sed -i 's/r \&\& count < match_max;/r \&\& count < match_max - 1;/' ext/standard/string.c ;;
  br-m2) sed -i 's/r = adjacent ? p : php_memnstr/r = (adjacent || 1) ? p : php_memnstr/' ext/standard/string.c ;;
  br-m3) sed -i 's/i < MIN(count, match_max);/i < count;/' ext/standard/string.c ;;
esac
case $name in br-m*) git diff --quiet && { echo "mutant $name did not apply" >&2; exit 1; } ;; esac
./buildconf --force > /dev/null 2>&1
FLAGS='-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64'
EXTRA=--enable-werror
[ "$var" = asan ] && EXTRA='--enable-debug --enable-address-sanitizer --enable-undefined-sanitizer'
[ "$var" = zts ] && EXTRA='--enable-werror --enable-zts'
CC=$CC CXX=$CXX CFLAGS="$FLAGS" CXXFLAGS="$FLAGS" LDFLAGS='-Wl,-O1 -pie' ./configure -q --disable-all \
  --disable-phpdbg --enable-cli --disable-cgi $EXTRA > "$dir.configure.log" 2>&1 \
  || { echo "configure failed, see $dir.configure.log" >&2; exit 1; }
$CC --version | head -1
make -j"${JOBS:-$(nproc)}" > "$dir.make.log" 2>&1 || { echo "make failed, see $dir.make.log" >&2; exit 1; }
echo "$dir: $(sapi/cli/php -n -v | head -1)"
