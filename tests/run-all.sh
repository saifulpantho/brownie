#!/bin/bash
# Re-runnable Brownie test suite. Run from anywhere.
cd /home/claude/wptest
: > site/wp-content/debug.log
php 00-activate.php >/dev/null 2>&1
for f in A B 01-enable-all C DEF G H I I2 J K L M N O P R; do echo "== $f"; php $f.php 2>&1 | grep -E "^(PASS|FAIL)|PHP |PHPWARN|Fatal"; done
echo "== debug.log (excluding expected _doing_it_wrong from test-companion/other-plugin)"
grep -v "register_extension was called" site/wp-content/debug.log | cut -c1-400
