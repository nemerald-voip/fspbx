<?php

namespace App\Console\Commands\Updates;

use App\Console\Commands\Updates\Concerns\UpgradesPhpPackages;
use App\Support\Localization\LocaleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class Update239
{
    use UpgradesPhpPackages;

    private const PROVISIONING_REWRITE = 'rewrite ^/(?:app/)?provision(?:/|$) /index.php last;';

    public function apply(): bool
    {
        try {
            $legacy = DB::table('v_domain_settings')
                ->where('domain_setting_category', 'app shell')
                ->where('domain_setting_subcategory', 'org_id');

            // Preserve the original row UUID, organization ID, enabled state and metadata.
            $renamed = (clone $legacy)->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('v_domain_settings as existing')
                    ->whereColumn('existing.domain_uuid', 'v_domain_settings.domain_uuid')
                    ->where('existing.domain_setting_category', 'app shell')
                    ->where('existing.domain_setting_subcategory', 'ringotel_org_id');
            })->update(['domain_setting_subcategory' => 'ringotel_org_id']);

            echo "Renamed {$renamed} Ringotel organization settings.\n";
            if ($remaining = $legacy->count()) {
                echo "Kept existing ringotel_org_id settings. Review {$remaining} unused org_id rows in Domain Settings.\n";
            }

            // Fonimo now has its own transport and proxy defaults. The shared names belonged to Ringotel.
            foreach (['mobile_app_conn_protocol' => 'ringotel_conn_protocol', 'mobile_app_proxy' => 'ringotel_proxy'] as $old => $new) {
                [$renamed, $remaining] = $this->renameMobileAppSetting($old, $new);
                echo "Renamed {$renamed} {$old} settings to {$new}.\n";
                if ($remaining) {
                    echo "Kept existing {$new} settings. Review {$remaining} unused {$old} rows in Default or Domain Settings.\n";
                }
            }

            $titles = DB::transaction(fn () => $this->renameMobileAppMenu());
            echo "Renamed {$titles} mobile app menu titles.\n";

            if (Schema::hasTable('v_xml_cdr') && ! Schema::hasColumn('v_xml_cdr', 'cdr_diagnostics')) {
                echo "CDR diagnostics start after you run php artisan migrate on this server.\n";
            }

            $this->upgradePhpPackages(onlyIfNeeded: true);

            return true;
        } catch (Throwable $exception) {
            echo 'Update 2.3.9 failed. '.$exception->getMessage()."\n";

            return false;
        }
    }

    // Older servers still launch a PHP wrapper. Install the fresh-install
    // definition and start the Artisan worker after the config cache rebuild.
    public function getSupervisorProgramsToInstall(): array
    {
        return ['fs-cdr-service'];
    }

    /** Renames rows in place, preserving UUIDs, values and enabled state. Existing new rows always win. */
    private function renameMobileAppSetting(string $old, string $new): array
    {
        $renamed = $remaining = 0;
        foreach (['v_default_settings' => 'default_setting', 'v_domain_settings' => 'domain_setting'] as $table => $prefix) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $legacy = DB::table($table)
                ->where("{$prefix}_category", 'mobile_apps')
                ->where("{$prefix}_subcategory", $old);
            $renamed += (clone $legacy)->whereNotExists(function ($query) use ($table, $prefix, $new) {
                $query->selectRaw('1')->from("{$table} as existing")
                    ->where('existing.'.$prefix.'_category', 'mobile_apps')
                    ->where('existing.'.$prefix.'_subcategory', $new);
                if ($table === 'v_domain_settings') {
                    $query->whereColumn('existing.domain_uuid', 'v_domain_settings.domain_uuid');
                }
            })->update(["{$prefix}_subcategory" => $new]);
            $remaining += $legacy->count();
        }

        return [$renamed, $remaining];
    }

    private function renameMobileAppMenu(): int
    {
        if (! Schema::hasTable('v_menu_items')) {
            return 0;
        }

        $items = DB::table('v_menu_items')->where('menu_item_link', '/apps');
        $languages = Schema::hasTable('v_menu_languages')
            ? DB::table('v_menu_languages')->whereIn('menu_item_uuid', (clone $items)->select('menu_item_uuid'))
            : null;

        // Menus created in the UI store translated titles. Only replace shipped labels.
        $locales = Schema::hasTable('v_menus') ? DB::table('v_menus')->distinct()->pluck('menu_language') : collect();
        if ($languages) {
            $locales = $locales->merge((clone $languages)->distinct()->pluck('menu_language'));
        }
        $registry = app(LocaleRegistry::class);
        $titles = ['Ringotel App Settings' => 'Mobile App Settings'];
        foreach ($locales->unique() as $language) {
            $locale = $registry->resolve($language);
            $titles[__('Ringotel App Settings', [], $locale)] ??= __('Mobile App Settings', [], $locale);
        }

        $renamed = 0;
        foreach ($titles as $old => $new) {
            $renamed += (clone $items)->where('menu_item_title', $old)->update(['menu_item_title' => $new]);
            if ($languages) {
                $renamed += (clone $languages)->where('menu_item_title', $old)->update(['menu_item_title' => $new]);
            }
        }

        return $renamed;
    }

    /** Switch the legacy phone URLs only after Laravel's routes are cached. */
    public function afterRouteCache(): bool
    {
        $written = [];
        $changes = [];
        $reloadAttempted = false;
        try {
            // Discover loaded includes instead of assuming a site filename or
            // identical HTTP/HTTPS blocks on every installation. Do not print
            // the dump: custom configuration can contain credentials.
            $dump = $this->runNginxCommand(['nginx', '-T']);
            preg_match_all('/^# configuration file (.+):\r?$/m', $dump, $matches);
            $paths = [];
            foreach ($matches[1] as $path) {
                $real = realpath($path);
                if ($real === false || ! is_file($real)) {
                    throw new RuntimeException('Cannot read loaded Nginx file '.$path.'.');
                }
                $paths[$real] = $real;
            }
            if ($paths === []) {
                throw new RuntimeException('Nginx did not report any loaded configuration files.');
            }

            $sites = 0;
            foreach ($paths as $path) {
                $original = file_get_contents($path);
                if ($original === false) {
                    throw new RuntimeException('Cannot read '.$path.'.');
                }
                [$updated, $count] = $this->patchNginxConfig($original);
                $sites += $count;
                if ($updated !== $original) {
                    $changes[$path] = compact('original', 'updated');
                }
            }
            if (! $sites) {
                throw new RuntimeException('No nginx site with the FS PBX public root and PHP front controller was detected.');
            }
            if (! $changes) {
                echo "Laravel provisioning routes already present in nginx.\n";

                return true;
            }

            // Keep backups out of sites-enabled/conf.d wildcard includes.
            $backup = $this->nginxBackupRoot().'/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
            if (! mkdir($backup, 0700, true) && ! is_dir($backup)) {
                throw new RuntimeException('Cannot create Nginx backup directory '.$backup.'.');
            }
            foreach ($changes as $path => $change) {
                $backupPath = $backup.'/'.hash('sha256', $path).'.conf';
                if (file_put_contents($backupPath, $change['original'], LOCK_EX) !== strlen($change['original']) || ! chmod($backupPath, 0600)) {
                    throw new RuntimeException('Cannot back up '.$path.'.');
                }
                echo "Nginx backup: {$path} -> {$backupPath}\n";
            }
            foreach ($changes as $path => $change) {
                if (file_get_contents($path) !== $change['original']) {
                    throw new RuntimeException('Nginx configuration changed during the update: '.$path.'.');
                }
                $this->writeNginxConfig($path, $change['updated']);
                $written[] = $path;
            }
            $this->runNginxCommand(['nginx', '-t']);
            $reloadAttempted = true;
            $this->runNginxCommand(['systemctl', 'reload', 'nginx']);
            echo "Validated nginx and requested reload for Laravel provisioning in ".count($changes)." configuration file(s).\n";

            return true;
        } catch (Throwable $error) {
            $restored = true;
            foreach (array_reverse($written) as $path) {
                try {
                    if (file_get_contents($path) !== $changes[$path]['updated']) {
                        throw new RuntimeException('The file changed after this update wrote it; preserving the newer contents');
                    }
                    $this->writeNginxConfig($path, $changes[$path]['original']);
                    echo "Restored Nginx configuration: {$path}\n";
                } catch (Throwable $restoreError) {
                    $restored = false;
                    echo "WARNING: Restore failed for {$path}: {$restoreError->getMessage()}. Use the backup listed above.\n";
                }
            }
            if ($reloadAttempted && $restored) {
                try {
                    $this->runNginxCommand(['nginx', '-t']);
                    $this->runNginxCommand(['systemctl', 'reload', 'nginx']);
                } catch (Throwable $reloadError) {
                    echo "WARNING: Could not reload the restored configuration: {$reloadError->getMessage()}. Check Nginx manually.\n";
                }
            }
            echo "WARNING: Could not complete nginx provisioning update: {$error->getMessage()}\n";
            return false;
        }
    }

    protected function nginxBackupRoot(): string
    {
        return '/var/backups/fspbx/provisioning-nginx';
    }

    protected function runNginxCommand(array $command): string
    {
        $result = Process::timeout(60)->run($command);
        if (! $result->successful()) {
            // nginx -T stdout contains the full configuration; never echo it.
            throw new RuntimeException(implode(' ', $command).' failed: '.trim($result->errorOutput()));
        }
        return $result->output();
    }

    private function writeNginxConfig(string $path, string $contents): void
    {
        $stat = stat($path);
        if ($stat === false) {
            throw new RuntimeException('Cannot read Nginx file metadata '.$path.'.');
        }
        $temporary = tempnam(dirname($path), '.fspbx-provisioning-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot prepare Nginx configuration '.$path.'.');
        }
        try {
            if (file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents)
                || ! chown($temporary, $stat['uid']) || ! chgrp($temporary, $stat['gid'])
                || ! chmod($temporary, $stat['mode'] & 07777) || ! rename($temporary, $path)) {
                throw new RuntimeException('Cannot replace Nginx configuration '.$path.'.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** Insert at server scope, ahead of any vendor rewrites, even when the old folder exists. */
    protected function patchNginxConfig(string $config): array
    {
        $tokens = $this->nginxTokens($config);
        $sites = 0;
        $edits = [];
        $start = $depth = 0;
        $server = null;
        foreach ($tokens as $index => $token) {
            if (! $token['symbol']) {
                continue;
            }
            $name = $tokens[$start]['value'] ?? '';
            if ($token['value'] === '{') {
                $depth++;
                if ($name === 'server') {
                    $server = ['depth' => $depth, 'offset' => $token['end']];
                }
            } elseif ($token['value'] === '}') {
                if ($server && $server['depth'] === $depth) {
                    if (isset($server['root'], $server['php'], $server['front'])) {
                        $sites++;
                        if (! isset($server['installed'])) {
                            $edits[] = $server['offset'];
                        }
                    }
                    $server = null;
                }
                $depth--;
            } elseif ($server) {
                $arg = $tokens[$start + 1]['value'] ?? '';
                if ($depth === $server['depth'] && $name === 'root'
                    && rtrim($arg, '/') === rtrim(public_path(), '/')) {
                    $server['root'] = true;
                }
                if ($name === 'fastcgi_pass') {
                    $server['php'] = true;
                }
                if ($name === 'try_files' && str_contains($tokens[$index - 1]['value'], '/index.php')) {
                    $server['front'] = true;
                }
                if ($depth === $server['depth'] && $name === 'rewrite'
                    && $arg === '^/(?:app/)?provision(?:/|$)' && $tokens[$start + 2]['value'] === '/index.php'
                    && $tokens[$start + 3]['value'] === 'last') {
                    $server['installed'] = true;
                }
            }
            $start = $index + 1;
        }

        if ($depth !== 0) {
            throw new RuntimeException('Unbalanced nginx configuration.');
        }
        foreach (array_reverse($edits) as $offset) {
            // Preserve the site's line endings and every existing directive.
            $newline = substr($config, $offset, 2) === "\r\n" ? "\r\n" : "\n";
            $insert = $newline.'    '.self::PROVISIONING_REWRITE;
            if (! in_array($config[$offset] ?? '', ["\r", "\n"], true)) {
                $insert .= $newline;
            }
            $config = substr_replace($config, $insert, $offset, 0);
        }

        return [$config, $sites];
    }

    /** Token offsets preserve unrelated text, comments, quotes and whitespace. */
    private function nginxTokens(string $config): array
    {
        $tokens = [];
        $length = strlen($config);
        for ($index = 0; $index < $length;) {
            $char = $config[$index];
            if (ctype_space($char)) {
                $index++;
                continue;
            }
            if ($char === '#') {
                $index = strpos($config, "\n", $index) ?: $length;
                continue;
            }
            if (str_contains('{};', $char)) {
                $tokens[] = ['value' => $char, 'end' => ++$index, 'symbol' => true];
                continue;
            }

            $value = '';
            $quote = null;
            for (; $index < $length; $index++) {
                $char = $config[$index];
                if ($char === '\\' && $index + 1 < $length) {
                    $value .= $char.$config[++$index];
                } elseif ($quote !== null) {
                    if ($char === $quote) {
                        $quote = null;
                    } else {
                        $value .= $char;
                    }
                } elseif ($char === '"' || $char === "'") {
                    $quote = $char;
                } elseif ($char === '$' && substr($config, $index, 2) === '${') {
                    $end = strpos($config, '}', $index + 2);
                    if ($end === false) {
                        throw new RuntimeException('Unclosed Nginx variable.');
                    }
                    $value .= substr($config, $index, $end - $index + 1);
                    $index = $end;
                } elseif (ctype_space($char) || str_contains('{};#', $char)) {
                    break;
                } else {
                    $value .= $char;
                }
            }
            if ($quote !== null) {
                throw new RuntimeException('Unclosed Nginx quoted string.');
            }
            $tokens[] = ['value' => $value, 'end' => $index, 'symbol' => false];
        }
        return $tokens;
    }
}
