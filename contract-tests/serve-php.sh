#!/usr/bin/env sh
# Second PHP server for the contract tests: :8002 against learnos_rs_test. Env vars override backend/.env
# (php artisan serve would drop them, so this runs PHP's built-in server directly from public/).
set -eu
cd "$(dirname "$0")/../backend/public"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=learnos_rs_test DB_USERNAME=root DB_PASSWORD=
export SESSION_DRIVER=file SESSION_DOMAIN=null CACHE_STORE=file QUEUE_CONNECTION=sync APP_URL=http://localhost:8002
export SANCTUM_STATEFUL_DOMAINS=localhost:5173
exec php -S 127.0.0.1:8002 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
