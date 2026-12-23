<?php

namespace App\Console\Commands;

use App\Database\LocalMigrationRepository;
use Illuminate\Console\Command;

class MigrationDeleteLastBatch extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'migrate:delete-last-batch
        {--force : Delete the records even though this server keeps its own migration history}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete the last migration batch records from the migrations table without rolling back the migrations';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        /** @var LocalMigrationRepository $history */
        $history = app('migration.repository');

        if ($history->isLocal() && ! $this->option('force')) {
            $this->warn('This step is no longer needed. Each server now keeps its own migration history.');
            $this->line('Run php artisan migrate on this server instead. No records were deleted.');

            return self::FAILURE;
        }

        $migrations = $history->getLast();

        if (! $migrations) {
            $this->info('No migrations found for the last batch.');

            return self::SUCCESS;
        }

        $lastBatch = $migrations[0]->batch;
        $this->info("Last Migration Batch: $lastBatch");

        foreach (array_reverse($migrations) as $migration) {
            $this->info("Migration: {$migration->migration}, Batch: {$migration->batch}");
        }

        if ($this->confirm('Do you really wish to delete these migrations from database records?')) {
            foreach ($migrations as $migration) {
                $history->delete($migration);
            }

            $this->info("Successfully deleted the last migration batch: $lastBatch");
        } else {
            $this->info('Operation cancelled. No migrations were deleted.');
        }

        return self::SUCCESS;
    }
}
