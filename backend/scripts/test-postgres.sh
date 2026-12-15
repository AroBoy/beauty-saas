#!/usr/bin/env bash
# Run only against an ephemeral database, with no external network or host ports.
set -euo pipefail
cd "$(dirname "$0")/.."
docker image inspect sail-8.4/app postgres:18-alpine >/dev/null
db=$(docker run --rm -d --network none --tmpfs /var/lib/postgresql \
    -e POSTGRES_DB=testing -e POSTGRES_PASSWORD=temporary postgres:18-alpine)
cleanup() { docker rm -f "$db" >/dev/null 2>&1 || true; }
trap cleanup EXIT
for i in {1..45}; do
    if docker exec "$db" pg_isready -h 127.0.0.1 -U postgres -d testing >/dev/null 2>&1; then break; fi
    sleep 1
done
docker exec "$db" pg_isready -h 127.0.0.1 -U postgres -d testing
docker run --rm --network "container:$db" --entrypoint /bin/sh \
    --mount "type=bind,source=$PWD,target=/var/www/html,readonly" \
    --tmpfs /var/www/html/storage --tmpfs /var/www/html/bootstrap/cache \
    -w /var/www/html -e APP_ENV=testing -e DB_CONNECTION=pgsql \
    -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=testing -e DB_URL= \
    -e DB_USERNAME=postgres -e DB_PASSWORD=temporary -e SMS_DRIVER=fake \
    -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync \
    -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    sail-8.4/app -ec '
        mkdir -p storage/framework/views storage/framework/sessions storage/framework/cache/data storage/logs storage/app/public
        php artisan migrate --quiet
        php artisan migrate:rollback --step=2
        php artisan migrate
        php vendor/bin/phpunit --do-not-cache-result --order-by=random --random-order-seed=42
    '
