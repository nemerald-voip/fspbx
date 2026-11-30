#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
lab=$(mktemp -d /tmp/fspbx-domain-deletion.XXXXXXXX)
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
"${as_owner[@]}" "$pgbin/pg_ctl" -D "$lab/data" -l "$lab/postgres.log" -o "-h '' -k $lab -p 15467" -w start > /dev/null
FSPBX_DOMAIN_DELETION_LAB="$lab" vendor/bin/phpunit --do-not-cache-result tests/Feature/DomainFeatureDataPostgresTest.php
