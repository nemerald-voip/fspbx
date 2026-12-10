<?php

namespace App\Console\Commands;

use App\Services\Cdr\CdrSpool;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportCdr extends Command
{
    protected $signature = 'cdr:import {--once : Process one batch and exit}
        {--batch= : Maximum files per batch} {--sleep-us= : Idle poll interval}
        {--stable-us= : File stability interval} {--max-bytes= : File size limit}';
    protected $description = 'Import local FreeSWITCH call detail records into PostgreSQL';

    public function handle(): int
    {
        $options = [];
        foreach (['batch' => 100, 'sleep-us' => 100000, 'stable-us' => 10000, 'max-bytes' => 3145728] as $key => $default) {
            $env = 'XML_CDR_'.strtoupper(str_replace('-', '_', $key));
            $value = filter_var($this->option($key) ?? env($env, $default), FILTER_VALIDATE_INT);
            if ($value === false || $value < 1) {
                $this->importError("Invalid --{$key} value.");
                return self::INVALID;
            }
            $options[$key] = $value;
        }
        $stopping = false;
        $this->trap([SIGTERM, SIGINT], function () use (&$stopping) {
            $stopping = true;
        });
        $shouldStop = function () use (&$stopping) {
            return $stopping;
        };
        $spool = null;
        do {
            try {
                $spool ??= app(CdrSpool::class);
                $count = $spool->batch($options['batch'], $options['stable-us'], $options['max-bytes'],
                    $shouldStop, $this->importWarning(...));
                if ($this->option('once')) {
                    return self::SUCCESS;
                }
                if (!$stopping && $count < $options['batch']) {
                    usleep($options['sleep-us']);
                }
            } catch (Throwable $e) {
                // QueryException messages include bindings, which can contain the entire call.
                $this->importError($e instanceof QueryException ? 'CDR database error, SQLSTATE '.$e->getCode() : $e->getMessage());
                if ($this->option('once')) {
                    return self::FAILURE;
                }
                $spool = null;
                if (!$stopping) {
                    sleep(5);
                }
            }
        } while (!$stopping);
        return self::SUCCESS;
    }

    private function importWarning(string $message): void
    {
        Log::warning('CDR importer: '.$message);
        $this->warn($message);
    }

    private function importError(string $message): void
    {
        Log::error('CDR importer: '.$message);
        $this->error($message);
    }
}
