<?php

namespace App\Services\Cdr;

use App\Jobs\AutoTranscribeCdrJob;
use App\Services\CallTranscription\CallTranscriptionService;
use FilesystemIterator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use JsonException;
use RuntimeException;
use UnexpectedValueException;

final class CdrSpool
{
    private string $directory;
    private array $settings = [];
    private array $extraFields = [];

    public function __construct(
        private readonly CdrRecord $records,
        private readonly CallTranscriptionService $transcriptions,
    ) {
        $rows = DB::table('v_default_settings')->where('default_setting_enabled', true)
            ->whereIn('default_setting_category', ['cdr', 'switch'])
            ->whereIn('default_setting_subcategory', ['log', 'recordings', 'format', 'storage', 'field'])
            ->orderBy('default_setting_order')
            ->get(['default_setting_category', 'default_setting_subcategory', 'default_setting_value']);
        foreach ($rows as $row) {
            $key = $row->default_setting_category.'.'.$row->default_setting_subcategory;
            if ($key === 'cdr.field') {
                $this->extraFields[] = $row->default_setting_value;
            } else {
                $this->settings[$key] = $row->default_setting_value;
            }
        }
        if ($this->extraFields) {
            $columns = Schema::getColumnListing('v_xml_cdr');
            $this->extraFields = array_filter($this->extraFields, static function ($path) use ($columns) {
                $parts = explode(',', $path);
                $column = trim(end($parts));
                return $column !== 'json' && in_array($column, $columns, true);
            });
        }
        $log = $this->settings['switch.log'] ?? '';
        if (! str_starts_with($log, '/')) {
            throw new RuntimeException('The switch.log directory setting is missing or invalid.');
        }
        $this->directory = rtrim($log, '/').'/xml_cdr';
    }

    public function batch(int $limit, int $stableMicros, int $maxBytes, callable $stopping, callable $warning): int
    {
        $files = $this->pendingFiles($limit, $stopping);
        if (! $files) {
            return 0;
        }
        // Give all writers the stability interval together, including under a burst.
        usleep($stableMicros);
        $processed = 0;
        foreach ($files as $path => $before) {
            if ($stopping()) {
                break;
            }
            if ($this->processFile($path, $before, $maxBytes, $warning)) {
                $processed++;
            }
        }
        return $processed;
    }

    private function pendingFiles(int $limit, callable $stopping): array
    {
        $files = [];
        $now = time();
        foreach (new FilesystemIterator($this->directory) as $entry) {
            if ($stopping() || count($files) >= $limit) {
                break;
            }
            $name = $entry->getFilename();
            if (! str_ends_with($name, '.cdr.xml') && ! str_ends_with($name, '.cdr.xml.notify')) {
                continue;
            }
            if ($entry->isLink() || ! $entry->isFile()) {
                continue;
            }
            $path = $entry->getPathname();
            clearstatcache(true, $path);
            $stat = @lstat($path);
            if ($stat && $stat['mtime'] <= $now) {
                $files[$path] = $stat;
            }
        }
        return $files;
    }

    private function processFile(string $path, array $before, int $maxBytes, callable $warning): bool
    {
        $name = basename($path);
        $stream = @fopen($path, 'rb');
        if (! $stream) {
            if (file_exists($path)) {
                throw new RuntimeException('Unable to open CDR spool file '.$name);
            }
            return false;
        }
        try {
            if (! flock($stream, LOCK_EX | LOCK_NB, $wouldBlock)) {
                if (! $wouldBlock) {
                    throw new RuntimeException('Unable to lock CDR spool file '.$name);
                }
                return false;
            }
            clearstatcache(true, $path);
            $current = @lstat($path);
            $open = fstat($stream);
            if (! $current || ! $open || $open['ino'] !== $current['ino'] || $open['dev'] !== $current['dev']
                || $before['dev'] !== $current['dev'] || $before['ino'] !== $current['ino']
                || $before['size'] !== $current['size'] || $before['mtime'] !== $current['mtime']) {
                return false;
            }
            if ($current['size'] === 0 || $current['size'] >= $maxBytes) {
                $this->quarantine($path, 'size');
                $warning('CDR outside the configured size limit: '.$name);
            } else {
                $contents = stream_get_contents($stream, $maxBytes);
                if ($contents === false) {
                    throw new RuntimeException('Unable to read CDR spool file '.$name);
                }
                if (strlen($contents) !== $current['size']) {
                    return false;
                }
                $this->import($path, $contents, $warning);
            }
        } catch (UnexpectedValueException|JsonException) {
            $this->quarantine($path, 'xml');
            $warning('Invalid CDR moved to failed/xml: '.$name);
        } catch (QueryException $e) {
            if (! str_starts_with((string) $e->getCode(), '22')) {
                throw $e;
            }
            $this->quarantine($path, 'sql');
            $warning('Invalid CDR field moved to failed/sql: '.$name.' (SQLSTATE '.$e->getCode().')');
        } finally {
            fclose($stream);
        }
        return true;
    }

    private function import(string $path, string $contents, callable $warning): void
    {
        $doc = new CdrDocument($contents);
        $leg = str_starts_with(basename($path), 'a_') ? 'a' : 'b';
        $row = $this->records->build($doc, $leg, $this->settings['switch.recordings'] ?? '', $this->extraFields);
        $row['insert_date'] = DB::raw('CURRENT_TIMESTAMP');

        if (($this->settings['cdr.storage'] ?? null) === 'db' && ($this->settings['cdr.format'] ?? null) === 'xml') {
            $row['xml'] = $doc->source;
        }

        $table = DB::table('v_xml_cdr');
        $inserted = $table->insertOrIgnore($row);
        if (! $inserted) {
            // A retry may find the call already saved, even if its recording has since moved.
            $saved = $table->where('xml_cdr_uuid', $doc->uuid)->first(['domain_uuid', 'record_name']);
            if (! $saved) {
                throw new RuntimeException('CDR insert conflicted with a different record.');
            }
            $row = (array) $saved;
        }

        if (! empty($row['record_name'])) {
            try {
                $domain = $row['domain_uuid'] ?? null;
                if ($this->transcriptions->shouldAutoTranscribe($domain)
                    && ($inserted || ! AutoTranscribeCdrJob::alreadySubmitted($doc->uuid))) {
                    AutoTranscribeCdrJob::dispatch($doc->uuid, $domain);
                }
            } catch (\Exception $e) {
                // Keep the original XML for retry while other calls continue importing.
                touch($path, time() + 30);
                $warning('Transcription handoff deferred for '.$doc->uuid.' ('.$e::class.')');
                return;
            }
        }

        if (! unlink($path)) {
            throw new RuntimeException('Unable to acknowledge CDR '.basename($path));
        }
    }

    private function quarantine(string $path, string $reason): void
    {
        $dir = $this->directory.'/failed/'.$reason;
        File::ensureDirectoryExists($dir, 0770);
        $target = $dir.'/'.basename($path);
        if (file_exists($target)) {
            $target .= '.'.bin2hex(random_bytes(6));
        }
        if (file_exists($target) || ! rename($path, $target)) {
            throw new RuntimeException('Unable to quarantine CDR spool file '.basename($path));
        }
    }
}
