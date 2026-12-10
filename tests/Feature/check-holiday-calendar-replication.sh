#!/usr/bin/env bash
# Run from run-fresh-install-lab.sh against its disposable logical-replication cluster.
set -euo pipefail
lab=${1:?Pass the private PostgreSQL lab directory}
export PGHOST="$lab" PGPORT=15468 PGUSER=postgres
sql() { psql -XqAt -v ON_ERROR_STOP=1 -d "$1" -c "$2"; }
[[ "$(sql postgres 'SHOW data_directory')" == "$lab/data" ]]
export DB_CONNECTION=pgsql DB_HOST="$lab" DB_PORT=15468 DB_USERNAME=postgres DB_PASSWORD='' DATABASE_URL=''
export APP_ENV=testing CACHE_STORE=array APP_CONFIG_CACHE="$lab/config.php" APP_ROUTES_CACHE="$lab/routes.php"
on_node() {
    DB_DATABASE="$1" php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        Illuminate\Support\Facades\Bus::fake();
        if ($argv[1] === "migrate") {
            (require database_path("migrations/2026_12_09_220000_add_business_hour_calendars.php"))->up();
            Illuminate\Support\Facades\Bus::assertNothingDispatched();
        } else {
            echo (int) app(App\Services\HolidayCalendar::class)->storageReady();
        }
    ' -- "$2"
}
for node in hol_a hol_b; do
    createdb "$node"
    for table in v_dialplans business_hours business_hour_periods business_hour_holidays; do
        sql "$node" "CREATE TABLE $table (uuid uuid PRIMARY KEY)"
    done
    sql "$node" 'CREATE PUBLICATION hol_pub FOR ALL TABLES'
    sql "$node" "SELECT slot_name FROM pg_create_logical_replication_slot('send_$node', 'pgoutput')" >/dev/null
done
for node in hol_a hol_b; do
    peer=hol_a
    if [[ "$node" == hol_a ]]; then peer=hol_b; fi
    sql "$node" "CREATE SUBSCRIPTION hol_sub CONNECTION 'host=$lab port=15468 dbname=$peer user=postgres' PUBLICATION hol_pub WITH (origin=none, create_slot=false, slot_name='send_$peer', copy_data=false)"
done
on_node hol_a migrate
[[ "$(on_node hol_a ready)" == 0 ]]
on_node hol_b migrate
for node in hol_a hol_b; do
    [[ "$(on_node "$node" ready)" == 0 ]]
    [[ "$(sql "$node" 'SELECT count(*) FROM holiday_calendar_refreshes')" == 0 ]]
done
# Advance the first subscriber while the other one has yet to refresh.
sql hol_a 'ALTER SUBSCRIPTION hol_sub REFRESH PUBLICATION'
for attempt in {1..60}; do
    if [[ "$(on_node hol_a ready)" == 1 ]]; then break; fi
    sleep 0.1
done
[[ "$(on_node hol_a ready)" == 1 && "$(on_node hol_b ready)" == 0 ]]
sql hol_a "INSERT INTO holiday_calendar_refreshes(id, revision) VALUES (1, 'installed')"
sql hol_b 'ALTER SUBSCRIPTION hol_sub REFRESH PUBLICATION'
for attempt in {1..60}; do
    if [[ "$(on_node hol_b ready)" == 1 ]]; then break; fi
    sleep 0.1
done
[[ "$(on_node hol_b ready)" == 1 ]]
[[ "$(sql hol_b 'SELECT revision FROM holiday_calendar_refreshes WHERE id=1')" == installed ]]
for node in hol_a hol_b; do sql "$node" 'ALTER SUBSCRIPTION hol_sub DISABLE'; done
echo 'Verified schema-only migrations, staggered replication readiness and initial checkpoint copy.'
