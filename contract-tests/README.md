# Contract tests (PHP vs Rust)

Replays the same black-box scenarios (auth, `/me`, learning paths) against the PHP API and the Rust API and diffs the normalized JSON. Both servers use the `learnos_rs_test` database, never `learnos`. The fixtures (`fixtures.sql`) use fixed ids from 900000 and are reloaded on every run.

Run it from the repo root (Git Bash), with Node 22+ and XAMPP's MySQL running:

```sh
sh contract-tests/serve-php.sh &    # PHP on :8002 against learnos_rs_test
sh contract-tests/serve-rust.sh &   # Rust on :8001 against learnos_rs_test
node contract-tests/run.mjs         # add --verbose to print every body
```

`ONLY=php` or `ONLY=rust` runs against a single server without comparing. `PHP_URL`, `RS_URL`, `CONTRACT_DB` and `MYSQL_BIN` override the defaults. Stop the servers afterwards (`taskkill //F //IM backend-rs.exe`, and the `php.exe` listening on :8002).

What gets normalized: the server's origin in pagination URLs, debug-only error keys (`exception`, `file`, `line`, `trace`), and redirect bodies (only the status and `Location` are compared).
