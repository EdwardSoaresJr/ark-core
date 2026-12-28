#!/usr/bin/env bash
# Run from an isolated dependency-installed Core or Stancl checkout on Linux/WSL.
# No TCP listener or use of an existing PostgreSQL data directory.
set -euo pipefail
umask 077
if [[ $EUID -eq 0 || ! -f artisan || ! -f vendor/autoload.php || -e .env || -e .env.testing || -e bootstrap/cache/config.php ]]; then
    echo 'Use a disposable checkout without environment files or cached configuration as a non-root user.' >&2
    exit 2
fi
for cmd in php initdb pg_ctl createdb psql; do
    command -v "$cmd" >/dev/null || { echo "Missing $cmd" >&2; exit 2; }
done
php -r 'exit(extension_loaded("pdo_pgsql") ? 0 : 2);'
work=$(mktemp -d /tmp/ark-pg.XXXXXXXX)
cleanup() {
    if [[ -e "$work/data/postmaster.pid" ]]; then
        pg_ctl -D "$work/data" -m fast -w stop || { echo "Inspect $work" >&2; return 1; }
    fi
    rm -rf -- "$work"
}
trap cleanup EXIT
initdb -D "$work/data" --no-locale --encoding=UTF8 --username=ark_fixture --auth-local=trust --auth-host=reject >/dev/null
pg_ctl -D "$work/data" -l "$work/server.log" -o "-c listen_addresses='' -k $work -p 5432" -w start
env -i PATH="$PATH" createdb -h "$work" -p 5432 -U ark_fixture ark_pg_fixture
run_php() {
    env -i PATH="$PATH" HOME="$work" APP_ENV=testing APP_KEY="$key" APP_URL=http://localhost \
        DB_CONNECTION=pgsql DB_HOST="$work" DB_PORT=5432 DB_DATABASE=ark_pg_fixture \
        DB_USERNAME=ark_fixture DB_PASSWORD='' TENANT_DATABASE_PREFIX=ark_pg_shop_ \
        CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array MAIL_MAILER=array \
        BROADCAST_CONNECTION=log FILESYSTEM_DISK=local LOG_CHANNEL=stderr php "$@"
}
key=$(php -r 'echo "base64:".base64_encode(random_bytes(32));')
run_php artisan migrate --no-interaction
run_php artisan migrate --no-interaction
if [[ -f config/tenancy.php ]]; then
    run_php scripts/check-postgresql-tenants.php
    required=tenants
else
    required=repair_orders
fi
actual=$(env -i PATH="$PATH" psql -X -h "$work" -p 5432 -U ark_fixture -d ark_pg_fixture -Atqc "SELECT to_regclass('public.$required') IS NOT NULL")
[[ $actual == t ]] || { echo "Expected $required in temporary PostgreSQL" >&2; exit 1; }
echo 'PostgreSQL migration smoke check passed'
