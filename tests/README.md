# Brownie tests

Integration tests that run against a real WordPress install (tested with WordPress 7.1.5 + the SQLite Database Integration drop-in, PHP 8.3).

- `plugins/test-companion` and `plugins/other-plugin` are companion plugins used by the extension tests. Copy them to `wp-content/plugins/` and activate them.
- Copy `brownie.php` to `wp-content/plugins/brownie/`.
- The scripts expect the site at `/home/claude/wptest/site` (see `lib.php`); change that path for your machine.
- Run: `bash run-all.sh` — prints PASS/FAIL per check.
