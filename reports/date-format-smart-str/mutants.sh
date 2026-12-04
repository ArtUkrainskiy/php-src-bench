#!/usr/bin/env bash
# mutants.sh <change build dir> <reference php> — do the checks catch a wrong change? Puts one mistake at a time
# into ext/date/php_date.c of a full build of the change, rebuilds it with make, and runs two checks:
# - difftest.sh against the reference php: "caught" when it exits non-zero, for example when the output, stderr included,
#   differs from the reference;
# - the php-src tests of ext/date: "fail" when run-tests reports a failed test.
# Restores the file and rebuilds at the end. Prints a Markdown table and exits 0 whatever it finds.
# Run it after the series: it rebuilds the binary the series measures, and restores the same code.
set -u
if (( $# != 2 )); then
	echo "usage: $0 <change build dir> <reference php>" >&2
	exit 2
fi
here=$(cd "$(dirname "$0")" && pwd)
build=$1
ref=$2
file=$build/ext/date/php_date.c
cp "$file" "$file.orig"
trap 'cp "$file.orig" "$file"; rm -f "$file.orig"; make -C "$build" -s -j"$(nproc)" > /dev/null 2>&1 || echo "restore rebuild failed: $build" >&2' EXIT

mutate() {
	local name=$1 from=$2 to=$3 diff tests
	cp "$file.orig" "$file"
	if ! FROM=$from TO=$to python3 -c '
import os, sys
path = sys.argv[1]
text = open(path).read()
if text.count(os.environ["FROM"]) != 1:
    sys.exit(1)
open(path, "w").write(text.replace(os.environ["FROM"], os.environ["TO"]))' "$file"; then
		echo "| $name | not applied: the code to change is not found exactly once | |"
		return
	fi
	if ! make -C "$build" -s -j"$(nproc)" > /dev/null 2>&1; then
		echo "| $name | does not build | |"
		return
	fi
	"$here/difftest.sh" "$ref" "$build/sapi/cli/php" > /dev/null 2>&1 && diff=missed || diff=caught
	if (cd "$build" && TEST_PHP_EXECUTABLE=sapi/cli/php sapi/cli/php -n run-tests.php -q -n --no-color -j"$(nproc)" \
		ext/date/tests 2>&1 | grep -qE '^Tests failed +: +0 '); then
		tests=pass
	else
		tests=fail
	fi
	echo "| $name | $diff | $tests |"
}

echo "| mutation | difftest.sh | ext/date tests |"
echo "|---|---|---|"
mutate "numbers are padded to one digit less" \
	'while (end - p < width) {' 'while (end - p < width - 1) {'
mutate "the sign of a negative number doesn't count towards the width" \
	'php_date_append_unsigned(dest, php_date_llabs(num), width - 1);' 'php_date_append_unsigned(dest, php_date_llabs(num), width);'
mutate "'x' prints '+' from year 10001, not 10000" \
	"t->y >= 10000 ? '+' : '\\0'" "t->y > 10000 ? '+' : '\\0'"
mutate "'P' prints no colon" \
	$'\tif (colon) {' $'\tif (!colon) {'
mutate "'e' drops the seconds of an offset" \
	'php_date_append_offset(&string, offset->offset, true, offset->offset % 60 != 0);' 'php_date_append_offset(&string, offset->offset, true, false);'
mutate "a negative offset prints '+'" \
	"smart_str_appendc(dest, offset < 0 ? '-' : '+');" "smart_str_appendc(dest, '+');"
mutate "'r' pads the year to two digits" \
	$'php_date_append_padded(&string, (zend_long) t->y, 4);\n\t\t\t\tsmart_str_appendc(&string, \' \');' $'php_date_append_padded(&string, (zend_long) t->y, 2);\n\t\t\t\tsmart_str_appendc(&string, \' \');'
mutate "'%r' of an interval prints nothing" \
	"case 'r': if (t->invert) smart_str_appendc(&string, '-'); break;" "case 'r': break;"
mutate "'u' pads to five digits" \
	"php_date_append_padded(&string, (int) floor(t->us), 6);" "php_date_append_padded(&string, (int) floor(t->us), 5);"
mutate "'W' isn't padded" \
	"php_date_append_padded(&string, (int) isoweek, 2);" "php_date_append_padded(&string, (int) isoweek, 1);"
exit 0
