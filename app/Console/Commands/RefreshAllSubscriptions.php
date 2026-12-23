<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefreshAllSubscriptions extends Command
{
    private const COPY_TIMEOUT_SECONDS = 30;

    protected $signature = 'db:refresh-subscriptions
        {--connection= : DB connection name (defaults to database.default)}
        {--like= : Only refresh subscriptions whose names ILIKE this pattern (e.g. sub_%)} 
        {--except= : Comma-separated list of subscription names to skip}
        {--dry-run : Check replication and show what would run without executing}';

    protected $description = 'Check PostgreSQL logical replication and refresh all subscriptions on the given connection.';

    public function handle(): int
    {
        $connection = $this->option('connection') ?: config('database.default');
        $like       = $this->option('like');
        $exceptList = array_filter(array_map('trim', explode(',', (string)$this->option('except'))));
        $dryRun     = (bool) $this->option('dry-run');

        try {
            $this->info("Querying subscriptions on connection: {$connection}");

            // Discover subscriptions on this server
            $sql = 'SELECT subname FROM pg_subscription WHERE subdbid = (SELECT oid FROM pg_database WHERE datname = current_database())';
            $bindings = [];

            if ($like) {
                $sql .= ' AND subname ILIKE ?';
                $bindings[] = $like;
            }

            $db = DB::connection($connection);
            $rows = $db->select($sql, $bindings);
            $subs = collect($rows)->pluck('subname')->values();

            if ($subs->isEmpty()) {
                $this->warn('No subscriptions found.');
                return self::SUCCESS;
            }

            if (!empty($exceptList)) {
                $subs = $subs->reject(fn ($s) => in_array($s, $exceptList, true))->values();
            }

            if ($subs->isEmpty()) {
                $this->warn('No subscriptions left to refresh after filters.');
                return self::SUCCESS;
            }

            $this->line('Subscriptions to refresh:');
            foreach ($subs as $s) {
                $this->line("  - {$s}");
            }

            // Look for trouble first, so that it is not mistaken for a result of the refresh.
            $healthy = $this->checkReplication($db, $subs);

            if ($dryRun) {
                $this->comment('Dry run: no statements executed.');
                return $healthy ? self::SUCCESS : self::FAILURE;
            }

            // Refresh each subscription
            foreach ($subs as $sub) {
                $healthy = $this->refresh($db, $sub) && $healthy;
            }

            if (! $healthy) {
                $this->warn('Finished, but replication needs attention. See the warnings above.');
                return self::FAILURE;
            }

            $this->info('All done.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Error: {$e->getMessage()}");
            if ($e instanceof QueryException && $e->getCode() === '42P01') {
                $this->line('The other server has a table that this server does not. Run php artisan migrate on this server, then run this command again.');
            }
            return self::FAILURE;
        }
    }

    /**
     * Report replication that is stuck in either direction.
     *
     * PostgreSQL drops the connection on every failure and tries again a few seconds
     * later, so one look can miss the problem. Watch for longer than one retry.
     */
    private function checkReplication(Connection $db, Collection $subs): bool
    {
        $seconds = 2 + (int) ceil($db->scalar("SELECT setting::int FROM pg_settings WHERE name = 'wal_retrieve_retry_interval'") / 1000);
        $this->line("Checking replication. This takes about {$seconds} seconds.");

        $sent = $db->scalar('SELECT pg_current_wal_flush_lsn()');
        $slots = $this->slots($db, $sent);
        $first = $last = $this->subscriptions($db, $subs);
        $copying = $subs->mapWithKeys(fn ($name) => [$name => $this->unfinishedCopies($db, $name)]);
        $connected = [];
        for ($i = 0; $i < $seconds * 2; $i++) {
            usleep(500000);
            $last = $this->subscriptions($db, $subs);
            foreach ($last as $name => $sub) {
                $connected[$name] = ($connected[$name] ?? false) || $sub->connected;
            }
        }

        $problems = [];
        foreach ($last as $name => $sub) {
            if (! $sub->subenabled) {
                $problems[] = "{$name} is disabled, so this server is not receiving changes. Find the cause in the PostgreSQL log, then run this in psql: ALTER SUBSCRIPTION {$this->quoteIdent($name)} ENABLE;";
            } elseif ($sub->apply_error_count > $first[$name]->apply_error_count) {
                $problems[] = "{$name} keeps failing, so this server is not receiving changes. Run php artisan migrate on this server if migrations are pending. Otherwise look for the cause in the PostgreSQL log, usually in /var/log/postgresql.";
            } elseif (! $connected[$name]) {
                $problems[] = "{$name} cannot connect, so this server is not receiving changes. Check that the other server is running and reachable.";
            }

            if ($sub->suborigin !== 'none') {
                $problems[] = "{$name} does not use origin = none, which FS PBX needs when two servers replicate to each other. This server can record migrations that only ran on the other one.";
            }

            if ($unfinished = array_intersect($copying[$name], $this->unfinishedCopies($db, $name))) {
                $problems[] = $this->copyProblem($unfinished, $sub->sync_error_count > $first[$name]->sync_error_count);
            }
        }

        // A slot that is behind and did not move means nothing is receiving our changes.
        foreach ($this->slots($db, $sent) as $name => $slot) {
            if ($slot->behind && $slot->confirmed_flush_lsn === ($slots[$name]->confirmed_flush_lsn ?? null)) {
                $problems[] = "The other server is not receiving changes from this server (replication slot {$name}). Run this command there to see why.";
            }
        }

        if (! $problems) {
            $this->info('No replication problems found.');
            return true;
        }

        $this->warn('Replication already has problems:');
        foreach ($problems as $problem) {
            $this->warn("  - {$problem}");
        }

        return false;
    }

    private function refresh(Connection $db, string $sub): bool
    {
        $new = $this->tablesNotReceived($db, $sub);
        $used = array_filter($new, fn ($table) => $db->scalar("SELECT EXISTS (SELECT 1 FROM {$table})"));
        $before = $this->subscriptions($db, collect([$sub]))[$sub];

        // PostgreSQL copies all new tables or none. Copying into a table that already has the same
        // rows fails and blocks that table for good, so copy only when they are all empty here.
        $stmt = sprintf('ALTER SUBSCRIPTION %s REFRESH PUBLICATION WITH (copy_data = %s);', $this->quoteIdent($sub), $used ? 'false' : 'true');
        $this->line("Executing: {$stmt}");
        $db->statement($stmt);
        $this->info("Refreshed: {$sub}");

        $missing = $this->tablesNotReceived($db, $sub);
        $added = array_diff($new, $missing);
        $healthy = true;

        if ($used = array_intersect($used, $added)) {
            $this->warn('These new tables already had rows on this server: '.$this->names($used));
            $this->line('Rows created on the other server before this refresh were not copied to any new table: '.$this->names($added));
            $this->line('Everything from now on replicates. If an item is missing on one server, delete it and create it again on the server that has it.');
        }

        // The copy runs in the background. Wait for it so a failure is seen now.
        for ($i = 0; $i < self::COPY_TIMEOUT_SECONDS * 2; $i++) {
            if (! $copying = array_intersect($this->unfinishedCopies($db, $sub), $added)) {
                break;
            }
            usleep(500000);
        }
        if ($copying) {
            $after = $this->subscriptions($db, collect([$sub]))[$sub];
            $this->warn($this->copyProblem($copying, $after->sync_error_count > $before->sync_error_count));
            $healthy = false;
        }

        if ($missing) {
            $this->warn('The other server does not send these tables: '.$this->names($missing));
            $this->line('Run php artisan migrate on the other server, then run this command again on this server.');
            $healthy = false;
        }

        return $healthy;
    }

    /** @return array<string, object> */
    private function subscriptions(Connection $db, Collection $subs): array
    {
        $rows = $db->select("SELECT s.subname, s.subenabled, s.suborigin, e.apply_error_count, e.sync_error_count,
                coalesce(a.wait_event = 'LogicalApplyMain' OR w.last_msg_receipt_time IS NOT NULL, false) AS connected
            FROM pg_subscription s
            JOIN pg_stat_subscription_stats e ON e.subid = s.oid
            LEFT JOIN pg_stat_subscription w ON w.subid = s.oid AND w.relid IS NULL AND w.leader_pid IS NULL
            LEFT JOIN pg_stat_activity a ON a.pid = w.pid
            WHERE s.subdbid = (SELECT oid FROM pg_database WHERE datname = current_database())");

        return collect($rows)->whereIn('subname', $subs)->keyBy('subname')->all();
    }

    /** @return array<string, object> */
    private function slots(Connection $db, string $sent): array
    {
        // Leave out the short-lived slots that PostgreSQL makes for a first copy.
        return collect($db->select("SELECT slot_name, confirmed_flush_lsn, confirmed_flush_lsn < ?::pg_lsn AS behind
            FROM pg_replication_slots WHERE slot_type = 'logical' AND database = current_database()
            AND slot_name !~ '^pg_[0-9]+_sync_'", [$sent]))->keyBy('slot_name')->all();
    }

    /** @return string[] Tables on this server that the subscription does not know about yet. */
    private function tablesNotReceived(Connection $db, string $sub): array
    {
        // Built-in tables have IDs below 16384. Temporary and unlogged tables never replicate.
        return array_column($db->select("SELECT c.oid::regclass::text AS name FROM pg_class c
            WHERE c.relkind = 'r' AND c.relpersistence = 'p' AND NOT c.relispartition AND c.oid >= 16384
            AND NOT EXISTS (SELECT 1 FROM pg_subscription_rel r JOIN pg_subscription s ON s.oid = r.srsubid
                WHERE s.subname = ? AND s.subdbid = (SELECT oid FROM pg_database WHERE datname = current_database())
                AND r.srrelid = c.oid)
            ORDER BY 1", [$sub]), 'name');
    }

    /** @return string[] */
    private function unfinishedCopies(Connection $db, string $sub): array
    {
        return array_column($db->select("SELECT r.srrelid::regclass::text AS name FROM pg_subscription_rel r
            JOIN pg_subscription s ON s.oid = r.srsubid
            WHERE s.subname = ? AND s.subdbid = (SELECT oid FROM pg_database WHERE datname = current_database())
            AND r.srsubstate <> 'r' ORDER BY 1", [$sub]), 'name');
    }

    private function copyProblem(array $tables, bool $failing): string
    {
        return $failing
            ? 'The first copy of these tables keeps failing: '.$this->names($tables).'. Contact support before you change them. Emptying a table by hand also empties it on the other server.'
            : 'These tables are still being copied from the other server: '.$this->names($tables).'. Run this command again in a few minutes.';
    }

    private function names(array $tables): string
    {
        $more = count($tables) - 10;

        return implode(', ', array_slice($tables, 0, 10)).($more > 0 ? " and {$more} more" : '');
    }

    /**
     * Safely quote an identifier for PostgreSQL (simple local helper).
     * Doubles internal quotes and wraps with ".
     */
    private function quoteIdent(string $ident): string
    {
        return '"' . str_replace('"', '""', $ident) . '"';
    }
}
