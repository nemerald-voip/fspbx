<?php

namespace Tests\Unit;

use App\Database\LocalMigrationRepository;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Replicated PostgreSQL behavior is covered by tests/Feature/run-replicated-migration-lab.sh. */
class LocalMigrationRepositoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.migration_history' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        config(['database.default' => 'migration_history']);
        app('migration.repository')->createRepository();
    }

    public function test_migrator_uses_the_local_history_and_other_databases_are_unaffected(): void
    {
        $history = app('migration.repository');
        $this->assertInstanceOf(LocalMigrationRepository::class, $history);
        $this->assertSame($history, app('migrator')->getRepository());
        $this->assertFalse($history->isLocal());

        $this->assertSame(1, $history->getNextBatchNumber());
        $history->log('one', 1);
        $history->log('two', 2);
        $this->assertSame(['one', 'two'], $history->getRan());
        $history->delete($history->getLast()[0]);
        $this->assertSame(['one'], $history->getRan());
    }

    public function test_delete_last_batch_removes_only_the_last_batch_after_confirmation(): void
    {
        DB::table('migrations')->insert([
            ['migration' => 'one', 'batch' => 1], ['migration' => 'two', 'batch' => 2], ['migration' => 'three', 'batch' => 2],
        ]);
        $question = 'Do you really wish to delete these migrations from database records?';

        $this->artisan('migrate:delete-last-batch')->expectsConfirmation($question, 'no')->assertSuccessful();
        $this->assertSame(3, DB::table('migrations')->count());
        $this->artisan('migrate:delete-last-batch')->expectsConfirmation($question, 'yes')->assertSuccessful();
        $this->assertSame(['one'], DB::table('migrations')->pluck('migration')->all());
    }
}
