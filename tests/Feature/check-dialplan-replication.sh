#!/usr/bin/env bash
# Called by run-fresh-install-lab.sh with its private PostgreSQL socket.
set -euo pipefail
lab=${1:?Run tests/Feature/run-fresh-install-lab.sh}
mode=${2:?Choose sequential or concurrent refreshes}
case "$mode" in sequential|concurrent) ;; *) exit 2 ;; esac
first="dp_${mode}_a"
second="dp_${mode}_b"
export PGHOST="$lab" PGPORT=15468 PGUSER=postgres
sql() { psql -XqAt -v ON_ERROR_STOP=1 -d "$1" -c "$2"; }
[[ "$(sql postgres 'SHOW data_directory')" == "$lab/data" ]]
export DB_CONNECTION=pgsql DB_HOST="$lab" DB_PORT=15468 DB_USERNAME=postgres DB_PASSWORD='' DATABASE_URL=''
export APP_ENV=testing CACHE_STORE=array LOG_CHANNEL=stderr APP_CONFIG_CACHE="$lab/config.php" APP_ROUTES_CACHE="$lab/routes.php"
on_node() {
    local node=$1
    shift
    DB_DATABASE="$node" LARAVEL_STORAGE_PATH="$lab/$node/storage" FSPBX_TEST_PUBLIC="$lab/$node/public" php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->usePublicPath(getenv("FSPBX_TEST_PUBLIC"));
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $kernel->bootstrap();
        if ($argv[1] === "migrate-catalog") {
            (require database_path("migrations/2026_12_08_000001_create_dialplan_templates.php"))->up();
            (require database_path("migrations/2026_12_10_000001_add_enabled_to_dialplan_templates.php"))->up();
            return;
        }
        if ($argv[1] === "open-page") {
            session()->put("user.groups", [(object) ["group_name" => "superadmin", "group_level" => 80]]);
            app(App\Http\Controllers\DialplanTemplateController::class)->index();
            return;
        }
        $input = new Symfony\Component\Console\Input\ArgvInput();
        $status = $kernel->handle($input, new Symfony\Component\Console\Output\ConsoleOutput());
        $kernel->terminate($input, $status);
        exit($status);
    ' -- "$@"
}
await_count() {
    local node=$1 expected=$2
    for attempt in {1..100}; do
        if [[ "$(sql "$node" 'SELECT count(*) FROM dialplan_templates')" == "$expected" ]]; then return; fi
        sleep 0.1
    done
    echo "Expected $expected templates on $node" >&2
    return 1
}

for node in "$first" "$second"; do
    createdb "$node"
    sql "$node" 'CREATE TABLE v_dialplans (dialplan_uuid uuid PRIMARY KEY, domain_uuid uuid, app_uuid uuid); CREATE PUBLICATION dp_pub FOR ALL TABLES'
    # When both databases are in the same cluster, create subscription slots separately.
    sql "$node" "SELECT slot_name FROM pg_create_logical_replication_slot('send_$node', 'pgoutput')" >/dev/null
done
for node in "$first" "$second"; do
    peer=$first
    if [[ "$node" == "$first" ]]; then peer=$second; fi
    sql "$node" "CREATE SUBSCRIPTION receive_$peer CONNECTION 'host=$lab port=15468 dbname=$peer user=postgres' PUBLICATION dp_pub WITH (origin=none, create_slot=false, slot_name='send_$peer', copy_data=false)"
done
for node in "$first" "$second"; do
    legacy="$lab/$node/public/app/dialplans/resources/switch/conf/dialplan"
    mkdir -p "$legacy" "$lab/$node/storage/app"
    printf '<extension name="%s"/>' "$node" > "$legacy/$node.xml"
    printf '<extension name="%s-shared-key"/>' "$node" > "$legacy/override.xml"
    if [[ "$mode" == sequential ]]; then
        printf '<extension name="removable"/>' > "$legacy/removable.xml"
    fi
    on_node "$node" migrate-catalog
    on_node "$node" dialplan:templates:seed
    on_node "$node" db:refresh-subscriptions --dry-run
    on_node "$node" db:refresh-subscriptions --like=unrelated_subscription
    await_count "$node" 0
done

if [[ "$mode" == sequential ]]; then
    on_node "$first" db:refresh-subscriptions
    on_node "$second" db:refresh-subscriptions
else
    on_node "$first" db:refresh-subscriptions &
    first_pid=$!
    on_node "$second" db:refresh-subscriptions &
    second_pid=$!
    wait "$first_pid"
    wait "$second_pid"
fi
for node in "$first" "$second"; do
    for attempt in {1..100}; do
        state=$(sql "$node" "SELECT srsubstate FROM pg_subscription_rel WHERE srrelid='dialplan_templates'::regclass")
        if [[ "$state" == r ]]; then break; fi
        sleep 0.1
    done
    [[ "$state" == r ]]
    await_count "$node" 0
done
if [[ "$mode" == sequential ]]; then
    on_node "$first" open-page
    await_count "$second" 35
    sql "$first" "DELETE FROM dialplan_templates WHERE name='removable'"
    await_count "$second" 34
    on_node "$second" dialplan:templates:seed
    on_node "$second" open-page
    [[ "$(sql "$second" "SELECT count(*) FROM dialplan_templates WHERE name IN ('$second','removable')")" == 0 ]]
    expected_count=34
    expected_override="<extension name=\"$first-shared-key\"/>"
else
    # Delay delivery so both updaters see an empty catalog when they take their local lock.
    sql "$first" "ALTER SUBSCRIPTION receive_$second DISABLE"
    sql "$second" "ALTER SUBSCRIPTION receive_$first DISABLE"
    on_node "$first" dialplan:templates:seed &
    first_pid=$!
    on_node "$second" dialplan:templates:seed &
    second_pid=$!
    wait "$first_pid"
    wait "$second_pid"
    for node in "$first" "$second"; do await_count "$node" 34; done
    sql "$first" "ALTER SUBSCRIPTION receive_$second ENABLE"
    sql "$second" "ALTER SUBSCRIPTION receive_$first ENABLE"
    for node in "$first" "$second"; do await_count "$node" 68; done
    expected_override=$(sql "$first" "SELECT content FROM dialplan_templates WHERE name IN ('$first-shared-key','$second-shared-key') ORDER BY created_at, template_uuid LIMIT 1")
    on_node "$first" dialplan:templates:seed
    expected_count=35
fi
for node in "$first" "$second"; do
    await_count "$node" "$expected_count"
    [[ "$(sql "$node" "SELECT content FROM dialplan_templates WHERE name IN ('$first-shared-key','$second-shared-key')")" == "$expected_override" ]]
    [[ "$(sql "$node" "SELECT count(*) FROM dialplan_templates WHERE type='default'")" == 32 ]]
done
ids='SELECT template_uuid FROM dialplan_templates ORDER BY template_uuid'
[[ "$(sql "$first" "$ids")" == "$(sql "$second" "$ids")" ]]
sql "$first" "DELETE FROM dialplan_templates WHERE name IN ('$first-shared-key','$second-shared-key')"
await_count "$second" "$((expected_count - 1))"
for node in "$first" "$second"; do
    on_node "$node" db:refresh-subscriptions
    await_count "$node" "$((expected_count - 1))"
done
# Release the disposable cluster's logical worker slots before the next scenario.
sql "$first" "ALTER SUBSCRIPTION receive_$second DISABLE"
sql "$second" "ALTER SUBSCRIPTION receive_$first DISABLE"
echo "Verified $mode initialization. Both nodes converged on $expected_count templates and preserved the subsequent deletion."
