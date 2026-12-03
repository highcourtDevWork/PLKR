#!/usr/bin/env sh
# The Rust API on :8001 against learnos_rs_test (DATABASE_URL overrides backend-rs/.env).
set -eu
cd "$(dirname "$0")/../backend-rs"
cargo build --quiet
DATABASE_URL=mysql://root@127.0.0.1:3306/learnos_rs_test exec ./target/debug/backend-rs.exe
