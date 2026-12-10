#!/usr/bin/env php
<?php

// Supervisor configurations installed before the Artisan worker pass a query string.
parse_str($argv[1] ?? '', $legacy);
$arguments = [dirname(__DIR__, 3).'/artisan', 'cdr:import'];
foreach (['batch', 'sleep_us', 'stable_us', 'max_bytes'] as $key) {
    if (isset($legacy[$key]) && is_scalar($legacy[$key])) {
        $arguments[] = '--'.str_replace('_', '-', $key).'='.$legacy[$key];
    }
}

// Keep the same PID so Supervisor's stop signals reach the worker directly.
pcntl_exec(PHP_BINARY, $arguments);
fwrite(STDERR, "Unable to start the native CDR importer.\n");
exit(1);
