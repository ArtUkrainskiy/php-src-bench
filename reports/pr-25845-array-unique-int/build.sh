#!/bin/bash
# build.sh <name> <gcc15|clang21> [asan]: php-src master at the commit in BASE, plus the diffs named in <name>.
# <name>: "base" (master only) or "p" + diff names joined by "+", applied in order from this directory,
# e.g. p25845, p25845+mix, p24404+25846 (<diff>.diff, code and tests, NEWS/UPGRADING skipped).
# gcc15 = gcc/g++ from PATH, clang21 = clang/clang++ from PATH; the compiler version is printed below.
# Flags of the official Docker image plus --enable-werror, CLI only, opcache built in.
# ASan: debug + ASan/UBSan. Result: $R/<name>-<cc>[-asan]
set -eu
S=$(cd "$(dirname "$0")" && pwd)
BASE=43a7692443aae0fc962ee32788c8a2580390eedf
name=$1 cc=$2 asan=${3:-}
case $cc in gcc15) CC=gcc CXX=g++ ;; clang21) CC=clang CXX=clang++ ;; *) exit 1 ;; esac
R=${R:-$PWD/builds}; dir=$R/$name-$cc${asan:+-asan}
[ -e "$dir/sapi/cli/php" ] && { echo "$dir done"; exit 0; }
rm -rf "$dir"
if [ ! -d "$R/src" ]; then
  git init -q "$R/src"; git -C "$R/src" fetch -q --depth 1 https://github.com/php/php-src.git "$BASE"
  git -C "$R/src" checkout -q FETCH_HEAD
fi
cp -a "$R/src" "$dir"; cd "$dir"
if [ "$name" != base ]; then
  git update-index -q --refresh || true
  for d in $(echo "${name#p}" | tr "+" " "); do git apply --3way --exclude=NEWS --exclude=UPGRADING "$S/$d.diff"; git add -A; done
  if grep -n '^<<<<<<<' ext/standard/*.c; then echo "conflict while applying $name" >&2; exit 1; fi
  git diff --cached --stat | tail -1
fi
./buildconf --force > /dev/null 2>&1
FLAGS='-fstack-protector-strong -fpic -fpie -O2 -g -D_LARGEFILE_SOURCE -D_FILE_OFFSET_BITS=64'
EXTRA=--enable-werror
[ -n "$asan" ] && EXTRA='--enable-debug --enable-address-sanitizer --enable-undefined-sanitizer'
CC=$CC CXX=$CXX CFLAGS="$FLAGS" CXXFLAGS="$FLAGS" LDFLAGS='-Wl,-O1 -pie' ./configure -q --disable-all \
  --disable-phpdbg --enable-cli --disable-cgi $EXTRA > "$dir.configure.log" 2>&1
$CC --version | head -1
make -j"$(nproc)" > "$dir.make.log" 2>&1
echo "$dir: $(sapi/cli/php -n -v | head -1)"
