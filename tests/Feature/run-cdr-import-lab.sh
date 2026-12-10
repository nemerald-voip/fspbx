#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
lab=$(mktemp -d /tmp/fspbx-cdr-test.XXXXXXXX)
pgbin=$(pg_config --bindir)
as_owner=()
if [[ $EUID == 0 ]]; then
    chown postgres:postgres "$lab"
    as_owner=(runuser -u postgres --)
fi
cleanup() {
    if [[ -f "$lab/data/postmaster.pid" ]]; then
        "${as_owner[@]}" "$pgbin/pg_ctl" -D "$lab/data" -m fast -w stop >/dev/null
    fi
    rm -rf -- "$lab"
}
trap cleanup EXIT
"${as_owner[@]}" "$pgbin/initdb" -D "$lab/data" -U postgres --no-locale --encoding=UTF8 --auth=trust >/dev/null
"${as_owner[@]}" "$pgbin/pg_ctl" -D "$lab/data" -l "$lab/postgres.log" -o "-h '' -k $lab -p 15483" -w start >/dev/null
FSPBX_CDR_LAB="$lab" APP_CONFIG_CACHE="$lab/config.php" APP_ROUTES_CACHE="$lab/routes.php" \
    DB_CONNECTION=pgsql DB_HOST="$lab" DB_PORT=15483 DB_DATABASE=postgres DB_USERNAME=postgres DB_PASSWORD='' \
    CACHE_STORE=array LOG_CHANNEL=stderr vendor/bin/phpunit --do-not-cache-result \
    tests/Feature/NativeCdrImportTest.php tests/Feature/CdrListDurationTest.php
