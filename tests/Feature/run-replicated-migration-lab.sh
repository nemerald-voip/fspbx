#!/usr/bin/env bash
# Upgrade a replicated pair from the 1.9.6 migration history to 2.3.9 in
# disposable PostgreSQL clusters, using the real Artisan commands and importer.
# With no arguments, run every order at the same time: A first, B first, both at once.
set -euo pipefail
cd "$(dirname "$0")/../.."
export PATH="$(pg_config --bindir):$PATH"

if [[ $# == 0 ]]; then
    base=$(mktemp -d /tmp/fspbx-migration-lab.XXXXXXXX)
    trap 'rm -rf -- "$base"' EXIT
    chmod 755 "$base"
    root="$base/project"
    mkdir -p "$root"/{bootstrap/cache,database/migrations,resources,public}
    # No live .env, app caches, data or optional modules.
    cp -R app vendor config routes composer.json composer.lock artisan "$root/"
    cp bootstrap/app.php "$root/bootstrap/"
    cp -R resources/lang "$root/resources/"
    # Stop at 2.3.9. Later migrations may need tables this fixture does not have.
    for file in database/migrations/*.php; do
        if [[ ! $(basename "$file") > 2026_12_19_000001_add_cdr_diagnostics.php ]]; then cp "$file" "$root/database/migrations/"; fi
    done
    # Writes on the migration connection must keep replicating after history is logged.
    cat > "$root/database/migrations/2026_12_19_999999_lab_row.php" <<'PHP'
<?php
return new class extends Illuminate\Database\Migrations\Migration {
    public function up(): void
    {
        Illuminate\Support\Facades\DB::table('webhook_calls')->insert(['id' => (string) Illuminate\Support\Str::uuid(), 'url' => 'migration']);
    }
    public function down(): void
    {
        Illuminate\Support\Facades\DB::table('webhook_calls')->insert(['id' => (string) Illuminate\Support\Str::uuid(), 'url' => 'rolled back']);
    }
};
PHP
    # Reload quickly so the test does not wait a full minute.
    sed -i 's/RELOAD_SECONDS = 60/RELOAD_SECONDS = 1/' "$root/app/Console/Commands/ImportCdr.php"
    grep -q 'RELOAD_SECONDS = 1;' "$root/app/Console/Commands/ImportCdr.php"
    declare -A jobs
    port=18860
    for order in a b both; do
        bash "$0" "$order" "$root" "$port" >"$base/$order.log" 2>&1 & jobs[$order]=$!
        port=$((port + 10))
    done
    failed=0
    for order in a b both; do
        status=0
        wait "${jobs[$order]}" || status=$?
        echo "== $order"
        cat "$base/$order.log"
        if [[ $status != 0 ]]; then failed=1; fi
    done
    exit "$failed"
fi

order=$1 root=$2 port=$3
case "$order" in a | both) first=a second=b ;; b) first=b second=a ;; *) exit 2 ;; esac
lab=$(mktemp -d /tmp/fspbx-migration-lab.XXXXXXXX)
owner=()
if [[ $EUID == 0 ]]; then
    owner=(runuser -u postgres --)
    chown postgres:postgres "$lab"
fi
workers=()
writers=()
cleanup() {
    for pid in "${workers[@]}" "${writers[@]}"; do kill -TERM "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; done
    for n in a b; do
        if [[ -f "$lab/$n/postmaster.pid" ]]; then "${owner[@]}" pg_ctl -D "$lab/$n" -m fast -w stop >/dev/null; fi
    done
    rm -rf -- "$lab"
}
trap cleanup EXIT
cd "$root"

port_for() { if [[ $1 == a ]]; then echo "$port"; else echo $((port + 1)); fi; }
query() { env -i PATH="$PATH" psql -XqAt -U postgres -v ON_ERROR_STOP=1 -h "$lab" -p "$(port_for "$1")" -d postgres -c "$2"; }
artisan_on() {
    local n=$1
    shift
    env -i HOME="$lab" PATH="$PATH" LARAVEL_STORAGE_PATH="$lab/storage-$n" APP_ENV=testing \
        APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        APP_SERVICES_CACHE="$lab/services-$n.php" APP_PACKAGES_CACHE="$lab/packages-$n.php" \
        DB_CONNECTION=pgsql DB_HOST="$lab" DB_PORT="$(port_for "$n")" DB_DATABASE=postgres DB_USERNAME="${db_user:-postgres}" \
        CACHE_STORE=array CACHE_DRIVER=array SESSION_DRIVER=array QUEUE_CONNECTION=sync LOG_CHANNEL=stderr \
        php artisan "$@" --no-ansi
}
expect() {
    local got
    for _ in {1..120}; do
        got=$(query "$1" "$2")
        if [[ "$got" == "$3" ]]; then return 0; fi
        sleep .1
    done
    echo "FAIL expected $3, got $got on $1 for: $2"
    tail -n 5 "$lab/a.log" "$lab/b.log"
    return 1
}
# Run the refresh command and check its exit code and output: refresh <server> <exit code> <text> [options]
refresh() {
    local n=$1 want=$2 text=$3 status=0
    shift 3
    artisan_on "$n" db:refresh-subscriptions "$@" >"$lab/refresh-$n" 2>&1 || status=$?
    if [[ $status != "$want" ]] || ! grep -q -- "$text" "$lab/refresh-$n"; then
        echo "FAIL expected exit $want and '$text' on $n, got exit $status:"
        cat "$lab/refresh-$n"
        return 1
    fi
}
# Refresh both servers in the order being tested, finishing one before the other or not.
refresh_pair() {
    if [[ $order == both ]]; then
        refresh a 0 'No replication problems found' & local other=$!
        refresh b 0 'No replication problems found'
        wait "$other"
    else
        refresh "$first" 0 'No replication problems found'
        refresh "$second" 0 'No replication problems found'
    fi
}
# Write finished XML files the way FreeSWITCH does: spool <server> <first> <last>
spool() {
    local i uuid
    for i in $(seq "$2" "$3"); do
        uuid=$(printf 'eac79221-f53d-477e-94d1-%012d' "$i")
        printf '<cdr><variables><uuid>%s</uuid><domain_uuid>01234567-abcd-4123-8056-012345678901</domain_uuid><domain_name>fixture.test</domain_name><extension_uuid>11234567-abcd-4123-8056-012345678901</extension_uuid><sip_term_status>408</sip_term_status><hangup_cause>NORMAL_CLEARING</hangup_cause><start_epoch>1700000000</start_epoch><end_uepoch>1700000020000000</end_uepoch><billsec>20</billsec></variables><callflow><caller_profile><caller_id_number>12025550101</caller_id_number><destination_number>101</destination_number></caller_profile></callflow></cdr>' "$uuid" >"$lab/log-$1/$uuid.tmp"
        mv "$lab/log-$1/$uuid.tmp" "$lab/log-$1/xml_cdr/a_$uuid.cdr.xml"
    done
}

old=$(for file in database/migrations/*.php; do basename "$file" .php; done | awk '$0 < "2026_08_04"')
[[ $(wc -l <<<"$old") == 104 ]]
total=$(ls database/migrations/*.php | wc -l)
new=$((total - 104))
for n in a b; do
    "${owner[@]}" initdb -D "$lab/$n" -U postgres --no-locale -E UTF8 --no-sync --auth-local=trust --auth-host=reject >/dev/null
    "${owner[@]}" pg_ctl -D "$lab/$n" -l "$lab/$n.log" -o "-h '' -k $lab -p $(port_for "$n") -c wal_level=logical -c shared_buffers=32MB -c wal_retrieve_retry_interval=500ms" -w start >/dev/null
    mkdir -p "$lab/log-$n/xml_cdr" "$lab/storage-$n"/{app,logs,framework/{cache/data,sessions,views}}
    # Only the tables these migrations and the importer touch.
    query "$n" "CREATE EXTENSION \"uuid-ossp\";
        CREATE TABLE v_default_settings(id uuid PRIMARY KEY DEFAULT gen_random_uuid(), default_setting_category text, default_setting_subcategory text, default_setting_enabled boolean DEFAULT true, default_setting_value text, default_setting_order int);
        INSERT INTO v_default_settings(default_setting_category,default_setting_subcategory,default_setting_value) VALUES ('switch','log','$lab/log-$n'),('cdr','storage','db'),('cdr','format','json');
        CREATE TABLE messages(message_uuid uuid PRIMARY KEY, domain_uuid uuid, source text, destination text, direction text, created_at timestamp);
        CREATE TABLE v_users(user_uuid uuid PRIMARY KEY);
        CREATE TABLE v_extensions(extension_uuid uuid PRIMARY KEY, domain_uuid uuid);
        CREATE TABLE contacts(contact_uuid uuid PRIMARY KEY, domain_uuid uuid);
        CREATE TABLE v_sms_destinations(sms_destination_uuid uuid PRIMARY KEY, domain_uuid uuid);
        CREATE TABLE outbound_faxes(id uuid PRIMARY KEY);
        CREATE TABLE v_dialplans(dialplan_uuid uuid PRIMARY KEY);
        CREATE TABLE webhook_calls(id uuid PRIMARY KEY, url varchar(255));
        CREATE TABLE business_hour_holidays(id uuid PRIMARY KEY);
        CREATE TABLE mobile_app_users(id int PRIMARY KEY, domain_uuid uuid, extension_uuid uuid, conn_id text NOT NULL);
        CREATE TABLE mobile_app_password_reset_links(id int PRIMARY KEY);
        CREATE TABLE migrations(id uuid PRIMARY KEY DEFAULT uuid_generate_v4(), migration varchar(255), batch integer);
        CREATE TABLE markers(id int PRIMARY KEY);
        CREATE PUBLICATION pub FOR ALL TABLES;"
done
# The call table comes from the installer, minus the column added in 2.3.9.
cat >"$lab/schema.php" <<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
app(App\Services\Install\InstallSchema::class)->ensureCallDetailRecordsSchema();
PHP
for n in a b; do
    env -i HOME="$lab" PATH="$PATH" LARAVEL_STORAGE_PATH="$lab/storage-$n" APP_ENV=testing APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        APP_SERVICES_CACHE="$lab/services-$n.php" APP_PACKAGES_CACHE="$lab/packages-$n.php" DB_CONNECTION=pgsql DB_HOST="$lab" \
        DB_PORT="$(port_for "$n")" DB_DATABASE=postgres DB_USERNAME=postgres CACHE_STORE=array LOG_CHANNEL=stderr php "$lab/schema.php"
    query "$n" 'ALTER TABLE v_xml_cdr DROP COLUMN cdr_diagnostics'
    # Both servers start with the same replicated history, including row IDs.
    query "$n" "$(sed "s/.*/INSERT INTO migrations(id,migration,batch) VALUES (md5('&')::uuid,'&',16);/" <<<"$old")"
done

history="SELECT count(*) FROM migrations WHERE batch > 16"
if [[ $order == a ]]; then
    # Without two-way replication the old command still works.
    query a "INSERT INTO migrations(migration,batch) VALUES ('standalone',99)"
    printf 'yes\n' | artisan_on a migrate:delete-last-batch | grep -q 'Successfully deleted'
    expect a "$history" 0
    echo 'PASS delete-last-batch is unchanged on a server without two-way replication'
fi
query b "CREATE SUBSCRIPTION sub_a CONNECTION 'host=$lab port=$port dbname=postgres user=postgres' PUBLICATION pub WITH (origin = none, copy_data = false)" 2>/dev/null
query a "CREATE SUBSCRIPTION sub_b CONNECTION 'host=$lab port=$((port + 1)) dbname=postgres user=postgres' PUBLICATION pub WITH (origin = none, copy_data = false)" 2>/dev/null
for n in a b; do
    artisan_on "$n" cdr:import --sleep-us=20000 --stable-us=1000 >"$lab/worker-$n.log" 2>&1 &
    workers+=($!)
done
spool a 1 1
spool b 2 2
for n in a b; do expect "$n" 'SELECT count(*) FROM v_xml_cdr' 2; done

if [[ $order == a ]]; then
    query a "CREATE ROLE app LOGIN; GRANT ALL ON ALL TABLES IN SCHEMA public TO app; GRANT CREATE ON SCHEMA public TO app"
    if db_user=app artisan_on a migrate >"$lab/denied" 2>&1; then echo 'FAIL expected the role to be refused'; exit 1; fi
    grep -q 'No migrations were run' "$lab/denied"
    expect a "$history" 0
    expect a "SELECT to_regclass('bridge_headers') IS NULL" t
    echo 'PASS a database user that cannot mark rows is refused before any change'
fi
artisan_on "$first" migrate --pretend --path=database/migrations/2026_12_19_000001_add_cdr_diagnostics.php >/dev/null
expect "$first" "$history" 0
expect "$first" "SELECT count(*) FROM pg_replication_origin WHERE roname = 'fspbx_local_only'" 0
echo 'PASS a dry run changed nothing'

if [[ $order == both ]]; then
    (for i in $(seq 100 139); do spool a "$i" "$i"; sleep .03; done) & writer_a=$!
    (for i in $(seq 200 239); do spool b "$i" "$i"; sleep .03; done) & writer_b=$!
    artisan_on a migrate >"$lab/migrate-a" 2>&1 & migrate_a=$!
    artisan_on b migrate >"$lab/migrate-b" 2>&1 & migrate_b=$!
    wait "$migrate_a" || { tail -20 "$lab/migrate-a"; exit 1; }
    wait "$migrate_b" || { tail -20 "$lab/migrate-b"; exit 1; }
    wait "$writer_a" "$writer_b"
    cdrs=82
    for n in a b; do expect "$n" "$history" "$new"; expect "$n" 'SELECT count(*) FROM v_xml_cdr' "$cdrs"; done
    echo "PASS both servers migrated at the same time while importing"
else
    # Hold the first server between a schema change and its history row, the
    # window that used to strand the rest of the history, then write to it.
    query "$first" "CREATE SEQUENCE release_test;
        CREATE FUNCTION hold_log() RETURNS trigger LANGUAGE plpgsql AS \$\$
        BEGIN
            FOR i IN 1..600 LOOP
                EXIT WHEN (SELECT is_called FROM release_test);
                PERFORM pg_sleep(0.05);
            END LOOP;
            RETURN NEW;
        END; \$\$;
        CREATE TRIGGER hold_log BEFORE INSERT ON migrations FOR EACH ROW
            WHEN (NEW.migration = '2026_10_01_000001_create_shared_messaging_tables') EXECUTE FUNCTION hold_log()"
    artisan_on "$first" migrate >"$lab/first" 2>&1 & migrating=$!
    expect "$first" "SELECT count(*) FROM pg_stat_activity WHERE wait_event = 'PgSleep'" 1
    query "$first" "INSERT INTO messages(message_uuid,source) VALUES (gen_random_uuid(),'inbound')"
    spool "$first" 10 59
    expect "$first" 'SELECT count(*) FROM v_xml_cdr' 52
    query "$first" "SELECT nextval('release_test')" >/dev/null
    wait "$migrating" || { tail -20 "$lab/first"; exit 1; }
    expect "$first" "$history" "$new"
    for _ in {1..60}; do if grep -q 'missing replicated column' "$lab/$second.log"; then break; fi; sleep .1; done
    grep -q 'missing replicated column' "$lab/$second.log"
    expect "$second" "$history" 0
    [[ $(artisan_on "$second" migrate:status | grep -c Pending) == "$new" ]]
    echo "PASS first server recorded $new migrations. The second still lists them all as pending"

    # The table states look fine here, so the command has to notice the failing changes itself.
    for n in a b; do expect "$n" "SELECT count(*) FROM pg_subscription_rel WHERE srsubstate <> 'r'" 0; done
    refresh "$second" 1 'keeps failing, so this server is not receiving changes' --dry-run & checking=$!
    refresh "$first" 1 'The other server is not receiving changes from this server' --dry-run
    wait "$checking"
    refresh "$second" 1 'Run php artisan migrate on this server, then run this command again' & checking=$!
    refresh "$first" 1 'The other server does not send these tables: ai_agents, .* more'
    wait "$checking"
    echo 'PASS both servers report stuck replication and a refresh that came too early'

    # A call on the server that is not migrated yet reaches the migrated one.
    spool "$second" 60 60
    expect "$first" "SELECT count(*) FROM v_xml_cdr WHERE xml_cdr_uuid::text LIKE '%000060' AND cdr_diagnostics IS NULL" 1
    echo 'PASS a call on the second server replicated before it had the new columns'

    if artisan_on "$second" migrate:delete-last-batch --no-interaction >"$lab/delete"; then echo 'FAIL expected a refusal'; exit 1; fi
    grep -q 'no longer needed' "$lab/delete"
    expect "$second" 'SELECT count(*) FROM migrations' 104
    echo 'PASS delete-last-batch refused and kept the history'

    query "$second" "ALTER TABLE migrations ADD CONSTRAINT reject CHECK (migration NOT LIKE '2026_11_04%')"
    if artisan_on "$second" migrate >"$lab/failure" 2>&1; then echo 'FAIL expected a failure'; exit 1; fi
    grep -q 'reject' "$lab/failure"
    query "$second" 'ALTER TABLE migrations DROP CONSTRAINT reject'
    expect "$first" "$history" "$new"
    artisan_on "$second" migrate >"$lab/second" 2>&1 || { tail -20 "$lab/second"; exit 1; }
    cdrs=53
    for n in a b; do
        expect "$n" "$history" "$new"
        expect "$n" 'SELECT count(*) FROM v_xml_cdr' "$cdrs"
        expect "$n" 'SELECT count(*) FROM messages' 1
    done
    echo 'PASS second server failed part way, retried, and replication caught up by itself'
fi
# One row from each server's own migration run. Later writes were not marked.
for n in a b; do expect "$n" "SELECT count(*) FROM webhook_calls WHERE url = 'migration'" 2; done
echo 'PASS data written by migrations still replicates'

# Refresh after the upgrade, with a row in a new table on one server.
query "$first" 'INSERT INTO holiday_calendar_refreshes(id) VALUES (1)'
for n in a b; do artisan_on "$n" migrate | grep -q 'Nothing to migrate'; done
refresh_pair
for n in a b; do
    expect "$n" "SELECT count(*) FROM pg_subscription_rel WHERE srsubstate <> 'r'" 0
    expect "$n" 'SELECT count(*) FROM holiday_calendar_refreshes' 1
done
# Then with rows on neither, either or both servers, while both keep writing.
for n in a b; do
    (while :; do query "$n" "INSERT INTO webhook_calls VALUES (gen_random_uuid(), 'traffic')"; sleep .05; done) &
    writers+=($!)
done
for case in none a b both; do
    for n in a b; do query "$n" "CREATE TABLE new_$case(id int PRIMARY KEY)"; done
    if [[ $case == a || $case == both ]]; then query a "INSERT INTO new_$case VALUES (1)"; fi
    if [[ $case == b || $case == both ]]; then query b "INSERT INTO new_$case VALUES (2)"; fi
    if [[ $case == both ]]; then
        # The same row on both servers is what used to block the table.
        for n in a b; do query "$n" 'CREATE TABLE new_same(id int PRIMARY KEY); INSERT INTO new_same VALUES (1)'; done
    fi
    refresh_pair
    query a "INSERT INTO new_$case VALUES (10)"
    query b "INSERT INTO new_$case VALUES (20)"
    case "$case" in none) want=2 ;; *) want=3 ;; esac
    for n in a b; do
        expect "$n" "SELECT count(*) FROM new_$case" "$want"
        expect "$n" "SELECT count(*) FROM pg_subscription_rel WHERE srsubstate <> 'r'" 0
    done
done
for n in a b; do
    grep -q 'already had rows on this server: new_both, new_same' "$lab/refresh-$n"
    query "$n" "INSERT INTO new_same VALUES ($([[ $n == a ]] && echo 10 || echo 20))"
done
for n in a b; do expect "$n" 'SELECT count(*) FROM new_same' 3; done
# The way out for an item that was on both servers before the refresh.
expect b 'SELECT count(*) FROM new_both WHERE id = 1' 0
query a 'DELETE FROM new_both WHERE id = 1'
query a 'INSERT INTO new_both VALUES (1)'
expect b 'SELECT count(*) FROM new_both WHERE id = 1' 1
for pid in "${writers[@]}"; do kill "$pid"; wait "$pid" 2>/dev/null || true; done
writers=()
if grep -h 'duplicate key' "$lab/a.log" "$lab/b.log"; then exit 1; fi
echo "PASS subscriptions refreshed ($order) with rows on neither, either and both servers"

if [[ $order == b ]]; then
    # A copy that got stuck in an earlier upgrade, before the command avoided it.
    for n in a b; do query "$n" 'CREATE TABLE stuck(id int PRIMARY KEY)'; done
    query a 'INSERT INTO stuck VALUES (1)'
    query b 'ALTER SUBSCRIPTION sub_a REFRESH PUBLICATION' 2>/dev/null
    expect b 'SELECT count(*) FROM stuck' 1
    expect b "SELECT count(*) FROM pg_subscription_rel WHERE srsubstate <> 'r'" 0
    query a 'ALTER SUBSCRIPTION sub_b REFRESH PUBLICATION' 2>/dev/null
    refresh a 1 'The first copy of these tables keeps failing: stuck' --dry-run
    refresh a 1 'Finished, but replication needs attention'
    # What support does: empty it on this server only, and PostgreSQL copies it again.
    query a "SELECT pg_replication_origin_session_setup('fspbx_local_only'); DELETE FROM stuck" >/dev/null
    expect a "SELECT count(*) FROM pg_subscription_rel WHERE srsubstate <> 'r'" 0
    for n in a b; do expect "$n" 'SELECT count(*) FROM stuck' 1; done
    refresh a 0 'No replication problems found' --dry-run
    echo 'PASS a table stuck since an earlier upgrade is reported until it is repaired'
fi
if [[ $order == both ]]; then
    query b 'ALTER SUBSCRIPTION sub_a DISABLE'
    query a 'ALTER SUBSCRIPTION sub_b SET (origin = any)'
    refresh b 1 'sub_a is disabled' --dry-run & checking=$!
    refresh a 1 'The other server is not receiving changes from this server (replication slot sub_a)' --dry-run
    wait "$checking"
    grep -q 'sub_b does not use origin = none' "$lab/refresh-a"
    query b 'ALTER SUBSCRIPTION sub_a ENABLE'
    query a 'ALTER SUBSCRIPTION sub_b SET (origin = none)'
    query a "ALTER SUBSCRIPTION sub_b CONNECTION 'host=$lab port=1 dbname=postgres user=postgres'"
    refresh a 1 'sub_b cannot connect' --dry-run
    query a "ALTER SUBSCRIPTION sub_b CONNECTION 'host=$lab port=$((port + 1)) dbname=postgres user=postgres'"
    sleep 1
    for n in a b; do refresh "$n" 0 'No replication problems found' --dry-run; done
    echo 'PASS disabled, disconnected and wrongly configured subscriptions are reported'
fi

spool a 900 904
spool b 905 909
digest="SELECT md5(string_agg(xml_cdr_uuid::text || coalesce(cdr_diagnostics::text, ''), ',' ORDER BY xml_cdr_uuid)) FROM v_xml_cdr"
for n in a b; do
    expect "$n" 'SELECT count(*) FROM v_xml_cdr' $((cdrs + 10))
    expect "$n" "SELECT count(cdr_diagnostics) FROM v_xml_cdr WHERE xml_cdr_uuid::text LIKE '%00090_'" 10
done
[[ $(query a "$digest") == "$(query b "$digest")" ]]
for pid in "${workers[@]}"; do kill -0 "$pid"; done
[[ $(cat "$lab"/worker-?.log | grep -c 'diagnostics are off') -le 4 ]]
echo 'PASS identical calls on both servers. The running importers started saving diagnostics by themselves'

rolled_back="SELECT count(*) FROM webhook_calls WHERE url = 'rolled back'"
if [[ $order == a ]]; then
    if db_user=app artisan_on a migrate:rollback --step=1 >"$lab/denied" 2>&1; then echo 'FAIL expected the role to be refused'; exit 1; fi
    grep -q 'No migrations were run or rolled back' "$lab/denied"
    expect a "$rolled_back" 0
    expect a "$history" "$new"
    echo 'PASS a rollback that could not update the history is refused before any change'
fi
artisan_on "$first" migrate:rollback --step=1 >/dev/null
for n in a b; do expect "$n" "$rolled_back" 1; done
query "$first" 'INSERT INTO markers VALUES (1)'
expect "$second" 'SELECT count(*) FROM markers' 1
expect "$first" "$history" $((new - 1))
expect "$second" "$history" "$new"
# The retry after a partial failure is its own batch, so earlier rows remain.
kept=$(query "$second" 'SELECT count(*) FROM migrations WHERE batch > 16 AND batch < (SELECT max(batch) FROM migrations)')
printf 'yes\n' | artisan_on "$second" migrate:delete-last-batch --force >/dev/null
query "$second" 'INSERT INTO markers VALUES (2)'
expect "$first" 'SELECT count(*) FROM markers' 2
expect "$second" "$history" "$kept"
expect "$first" "$history" $((new - 1))
echo 'PASS rollback and forced deletion stay on their own server'
echo "DONE $order"
