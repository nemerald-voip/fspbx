<?php

namespace App\Database;

use Closure;
use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * Keeps each server's migration history to itself.
 *
 * Logical replication copies rows but not schema changes, so replicated history
 * would claim that migrations ran on a server where they did not. PostgreSQL
 * marks every change it receives from the other server with an origin, and
 * subscriptions with origin = none skip marked changes to prevent loops.
 * Marking our own history rows makes the other server skip them as well.
 */
final class LocalMigrationRepository extends DatabaseMigrationRepository
{
    private const ORIGIN = 'fspbx_local_only';

    /** Whether this server replicates in both directions and skips marked rows. */
    public function isLocal(): bool
    {
        $db = $this->getConnection();

        // The origin option was added in PostgreSQL 16.
        return $db->getDriverName() === 'pgsql'
            && (int) $db->scalar("SELECT current_setting('server_version_num')") >= 160000
            && (bool) $db->scalar("SELECT EXISTS (SELECT 1 FROM pg_subscription WHERE suborigin = 'none'
                AND subdbid = (SELECT oid FROM pg_database WHERE datname = current_database()))");
    }

    /** Runs before the first migration or rollback, while stopping is still safe. */
    public function ensureWritable(): void
    {
        try {
            $this->withoutReplicating(static fn () => null);
        } catch (QueryException $e) {
            throw new RuntimeException('No migrations were run or rolled back. FS PBX could not keep the migration history '
                .'on this server only. The database user may need PostgreSQL superuser rights. '.$e->getMessage(), 0, $e);
        }
    }

    public function log($file, $batch)
    {
        $this->withoutReplicating(fn () => parent::log($file, $batch));
    }

    public function delete($migration)
    {
        $this->withoutReplicating(fn () => parent::delete($migration));
    }

    private function withoutReplicating(Closure $write): void
    {
        if (! $this->isLocal()) {
            $write();

            return;
        }

        $db = $this->getConnection();
        $db->statement('SELECT pg_replication_origin_create(?)
            WHERE NOT EXISTS (SELECT 1 FROM pg_replication_origin WHERE roname = ?)', [self::ORIGIN, self::ORIGIN]);
        $db->statement('SELECT pg_replication_origin_session_setup(?)', [self::ORIGIN]);
        try {
            $write();
        } finally {
            // Everything else on this connection must keep replicating.
            $db->statement('SELECT pg_replication_origin_session_reset()');
        }
    }
}
