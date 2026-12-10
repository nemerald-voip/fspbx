#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
lab=$(mktemp -d /tmp/fspbx-fresh-install.XXXXXXXX)
pgbin=$(pg_config --bindir)
as_owner=()
if [[ $(id -u) == 0 ]]; then
    chown postgres:postgres "$lab"
    as_owner=(runuser -u postgres --)
fi
cleanup() {
    if [[ -f "$lab/data/postmaster.pid" ]]; then
        "${as_owner[@]}" "$pgbin/pg_ctl" -D "$lab/data" -m fast -w stop > /dev/null
    fi
    rm -rf -- "$lab"
}
trap cleanup EXIT
"${as_owner[@]}" "$pgbin/initdb" -D "$lab/data" -U postgres --no-locale --encoding=UTF8 --auth=trust > /dev/null
"${as_owner[@]}" "$pgbin/pg_ctl" -D "$lab/data" -l "$lab/postgres.log" -o "-h '' -k $lab -p 15468 -c wal_level=logical" -w start > /dev/null
# Give the disposable dialplan and replication databases the extension installed by FS PBX.
psql -X -h "$lab" -p 15468 -U postgres -d template1 -v ON_ERROR_STOP=1 -c 'CREATE EXTENSION "uuid-ossp"' > /dev/null
createdb -h "$lab" -p 15468 -U postgres dialplan_test
FSPBX_INSTALL_LAB="$lab" APP_CONFIG_CACHE="$lab/config.php" APP_ROUTES_CACHE="$lab/routes.php" \
    DB_CONNECTION=pgsql DB_HOST="$lab" DB_PORT=15468 DB_DATABASE=postgres DB_USERNAME=postgres DB_PASSWORD='' \
    CACHE_STORE=array LOG_CHANNEL=stderr vendor/bin/phpunit --do-not-cache-result \
        tests/Feature/FreshInstallDatabaseTest.php tests/Feature/Listeners/UserLogEmailTest.php \
        tests/Feature/DialplanTemplatesTest.php
bash tests/Feature/check-holiday-calendar-replication.sh "$lab"
for mode in sequential concurrent; do
    bash tests/Feature/check-dialplan-replication.sh "$lab" "$mode"
done
