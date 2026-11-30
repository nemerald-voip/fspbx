<?php

namespace App\Http\Controllers;

use App\Models\CDR;
use App\Models\DefaultSettings;
use App\Services\FreeswitchEslService;
use App\Services\FreeswitchLogCallGraph;
use App\Services\OpenSearchFreeswitchLogService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FreeswitchLogController extends Controller
{
    private const DEFAULT_LOG_DIR = '/var/log/freeswitch';
    private const DEFAULT_SIZE_KB = 102400;
    private const MAX_SIZE_KB = 102400;
    private const DEFAULT_MAX_LINES = 3000;
    private const MAX_LINES = 5000;
    private const DEFAULT_CORRELATION_PADDING_MINUTES = 5;
    private const MAX_CORRELATION_PADDING_MINUTES = 60;
    private const MAX_SIP_TRACE_BLOCK_LINES = 180;
    private const TIMESTAMP_PATTERN = '/^(?:[0-9a-fA-F-]{36}\s+)?(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}(?:\.\d+)?)/';
    private const SIP_TRACE_PATTERN = '\\b(?:send|recv)\\s+\\d+\\s+bytes\\s+(?:to|from)\\s+';

    public function externalIndex(Request $request, OpenSearchFreeswitchLogService $openSearch): JsonResponse
    {
        if (! userCheckPermission('log_view')) {
            return response()->json([
                'messages' => ['error' => [__('Permission denied.')]],
            ], 403);
        }

        if (! $openSearch->configured()) {
            return response()->json([
                'messages' => ['error' => [__('OpenSearch external log search is not configured.')]],
            ], 503);
        }

        $request->merge([
            'whole_call' => filter_var(
                $request->input('whole_call', true),
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            ) ?? true,
        ]);

        $validated = $request->validate([
            'seed_uuid' => ['nullable', 'string', 'max:255'],
            'whole_call' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', 'string', 'in:all,debug,info,notice,warning,err,crit,alert'],
            'max_lines' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_LINES],
            'sort' => ['nullable', 'string', 'in:asc,desc'],
            'correlation_padding_minutes' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_CORRELATION_PADDING_MINUTES],
        ]);

        $seed = trim((string) ($validated['seed_uuid'] ?? ''));
        $wholeCall = (bool) ($validated['whole_call'] ?? true);
        $paddingMinutes = (int) ($validated['correlation_padding_minutes'] ?? self::DEFAULT_CORRELATION_PADDING_MINUTES);
        $correlation = $seed !== ''
            ? $this->correlateCall($seed, $wholeCall, $paddingMinutes)
            : $this->emptyCorrelation();
        $identifiers = collect($correlation['uuids'])
            ->merge($correlation['sip_call_ids'])
            ->filter()
            ->unique()
            ->values();
        $maxLines = (int) ($validated['max_lines'] ?? self::DEFAULT_MAX_LINES);
        $sort = $validated['sort'] ?? 'asc';

        try {
            $result = $openSearch->search(
                identifiers: $identifiers,
                textSearch: trim((string) ($validated['search'] ?? '')),
                level: $validated['level'] ?? 'all',
                timeWindow: $correlation['time_window'],
                maxLines: $maxLines,
                sort: $sort,
            );
        } catch (ConnectionException $e) {
            report($e);

            return response()->json([
                'messages' => ['error' => [__('External FreeSWITCH logs are temporarily unavailable.')]],
            ], 503);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'messages' => ['error' => [
                    $openSearch->configured()
                        ? __('External FreeSWITCH log search failed.')
                        : __('OpenSearch external log search is not configured.'),
                ]],
            ], $openSearch->configured() ? 502 : 503);
        }

        return response()->json([
            'lines' => $result['lines'],
            'correlation' => $correlation,
            'filters' => [
                'whole_call' => $wholeCall,
                'max_lines' => $maxLines,
                'sort' => $sort,
                'level' => $validated['level'] ?? 'all',
                'correlation_padding_minutes' => $paddingMinutes,
            ],
            'meta' => [
                'matched_lines' => $result['matched_lines'],
                'returned_lines' => $result['returned_lines'],
                'truncated_matches' => $result['matched_lines'] > $result['returned_lines'],
                'took_ms' => $result['took_ms'],
                'timed_out' => $result['timed_out'],
                'index' => config('services.opensearch_logs.index'),
                'errors' => [],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        if (! userCheckPermission('log_view')) {
            return response()->json([
                'messages' => ['error' => [__('Permission denied.')]],
            ], 403);
        }

        $request->merge([
            'whole_call' => filter_var(
                $request->input('whole_call', true),
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            ) ?? true,
        ]);

        $logDirectory = $this->logDirectory();
        $approvedFiles = $this->approvedLogFiles($logDirectory);

        if ($approvedFiles->isEmpty()) {
            return response()->json([
                'files' => [],
                'lines' => [],
                'correlation' => $this->emptyCorrelation(),
                'meta' => [
                    'errors' => [__('No FreeSWITCH log files were found.')],
                    'log_dir' => $this->visibleLogDirectory($logDirectory),
                ],
            ]);
        }

        $validated = $request->validate([
            'log_file' => ['nullable', 'string', 'max:255'],
            'seed_uuid' => ['nullable', 'string', 'max:255'],
            'whole_call' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', 'string', 'in:all,debug,info,notice,warning,err,crit,alert'],
            'size_kb' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_SIZE_KB],
            'max_lines' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_LINES],
            'sort' => ['nullable', 'string', 'in:asc,desc'],
            'correlation_padding_minutes' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_CORRELATION_PADDING_MINUTES],
        ]);

        $selectedFile = $validated['log_file'] ?? 'all';
        $filesToSearch = $this->selectedFiles($approvedFiles, $selectedFile);

        if ($filesToSearch->isEmpty()) {
            return response()->json([
                'files' => $this->fileOptions($approvedFiles),
                'lines' => [],
                'correlation' => $this->emptyCorrelation($validated['seed_uuid'] ?? null),
                'meta' => [
                    'errors' => [__('The selected log file is not available.')],
                    'log_dir' => $this->visibleLogDirectory($logDirectory),
                ],
            ], 422);
        }

        $seed = trim((string) ($validated['seed_uuid'] ?? ''));
        $wholeCall = (bool) ($validated['whole_call'] ?? true);
        $correlationPaddingMinutes = (int) ($validated['correlation_padding_minutes'] ?? self::DEFAULT_CORRELATION_PADDING_MINUTES);
        $correlation = $seed !== ''
            ? $this->correlateCall($seed, $wholeCall, $correlationPaddingMinutes)
            : $this->emptyCorrelation();

        $searchTerms = collect($correlation['uuids'])
            ->merge($correlation['sip_call_ids'])
            ->filter()
            ->unique()
            ->values();

        $result = $this->searchFiles(
            files: $filesToSearch,
            searchTerms: $searchTerms,
            textSearch: trim((string) ($validated['search'] ?? '')),
            level: $validated['level'] ?? 'all',
            sizeKb: (int) ($validated['size_kb'] ?? self::DEFAULT_SIZE_KB),
            maxLines: (int) ($validated['max_lines'] ?? self::DEFAULT_MAX_LINES),
            sort: $validated['sort'] ?? 'asc',
            discoverLegs: $wholeCall && $seed !== '',
        );

        $correlation['uuids'] = array_values(array_unique(array_merge($correlation['uuids'], $result['discovered']['uuids'])));
        $correlation['sip_call_ids'] = array_values(array_unique(array_merge($correlation['sip_call_ids'], $result['discovered']['sip_call_ids'])));

        return response()->json([
            'files' => $this->fileOptions($approvedFiles),
            'lines' => $result['lines'],
            'correlation' => $correlation,
            'filters' => [
                'log_file' => $selectedFile,
                'whole_call' => $wholeCall,
                'size_kb' => (int) ($validated['size_kb'] ?? self::DEFAULT_SIZE_KB),
                'max_lines' => (int) ($validated['max_lines'] ?? self::DEFAULT_MAX_LINES),
                'sort' => $validated['sort'] ?? 'asc',
                'level' => $validated['level'] ?? 'all',
                'correlation_padding_minutes' => $correlationPaddingMinutes,
            ],
            'meta' => [
                'bytes_read' => $result['bytes_read'],
                'files_searched' => $result['files_searched'] ?? $filesToSearch->pluck('basename')->values(),
                'recent_only' => $result['recent_only'] ?? false,
                'log_dir' => $this->visibleLogDirectory($logDirectory),
                'matched_lines' => $result['matched_lines'],
                'truncated_matches' => $result['truncated_matches'],
                'errors' => $result['errors'],
            ],
        ]);
    }

    public function sipTrace(Request $request, FreeswitchEslService $eslService): JsonResponse
    {
        if (! userCheckPermission('log_view')) {
            return response()->json([
                'messages' => ['error' => [__('Permission denied.')]],
            ], 403);
        }

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        if (! $eslService->isConnected()) {
            return response()->json([
                'messages' => ['error' => [__('FreeSWITCH event socket is unavailable.')]],
            ], 503);
        }

        $enabled = (bool) $validated['enabled'];
        $commands = $enabled
            ? ['sofia global siptrace on', 'sofia tracelevel info']
            : ['sofia global siptrace off'];
        $sipTraceApplied = false;

        try {
            foreach ($commands as $command) {
                $response = $eslService->executeCommand($command, false);

                if ($this->eslResponseFailed($response)) {
                    if ($enabled && $sipTraceApplied) {
                        $eslService->executeCommand('sofia global siptrace off', false);
                    }

                    return response()->json([
                        'messages' => [
                            'error' => [__('FreeSWITCH returned an error.')],
                            'error_1' => [$this->cleanEslError((string) $response)],
                        ],
                    ], 500);
                }

                if ($command === 'sofia global siptrace on') {
                    $sipTraceApplied = true;
                }
            }
        } finally {
            $eslService->disconnect();
        }

        return response()->json([
            'messages' => [
                'success' => [
                    $enabled
                        ? __('SIP packet logging enabled.')
                        : __('SIP packet logging disabled.'),
                ],
            ],
            'enabled' => $enabled,
        ]);
    }

    private function logDirectory(): string
    {
        $setting = DefaultSettings::query()
            ->where('default_setting_category', 'switch')
            ->where('default_setting_subcategory', 'log')
            ->where('default_setting_name', 'dir')
            ->where('default_setting_enabled', 'true')
            ->value('default_setting_value');

        $directory = trim((string) ($setting ?: self::DEFAULT_LOG_DIR));

        return rtrim($directory, '/') ?: self::DEFAULT_LOG_DIR;
    }

    private function visibleLogDirectory(string $logDirectory): ?string
    {
        return userCheckPermission('log_path_view') ? $logDirectory : null;
    }

    private function approvedLogFiles(string $logDirectory): Collection
    {
        $realDirectory = realpath($logDirectory);

        if (! $realDirectory || ! is_dir($realDirectory)) {
            return collect();
        }

        $files = glob($realDirectory . '/freeswitch.log*') ?: [];

        return collect($files)
            ->filter(fn ($path) => is_file($path) && str_starts_with(basename($path), 'freeswitch.log'))
            ->map(fn ($path) => [
                'path' => $path,
                'basename' => basename($path),
                'size' => filesize($path) ?: 0,
                'modified_at' => filemtime($path) ? Carbon::createFromTimestamp(filemtime($path))->toIso8601String() : null,
                'readable' => is_readable($path),
            ])
            ->sortBy(function ($file) {
                return $file['basename'] === 'freeswitch.log' ? '000000' : $file['basename'];
            })
            ->values();
    }

    private function fileOptions(Collection $files): array
    {
        return $files
            ->map(fn ($file) => [
                'value' => $file['basename'],
                'label' => $file['basename'],
                'size' => $file['size'],
                'modified_at' => $file['modified_at'],
                'readable' => $file['readable'],
            ])
            ->prepend([
                'value' => 'all',
                'label' => __('All local logs'),
                'size' => $files->sum('size'),
                'modified_at' => null,
                'readable' => $files->contains(fn ($file) => $file['readable']),
            ])
            ->values()
            ->all();
    }

    private function selectedFiles(Collection $files, string $selectedFile): Collection
    {
        if ($selectedFile === 'all') {
            return $files
                ->sortByDesc(fn ($file) => $this->rotationIndex($file['basename']))
                ->values();
        }

        return $files->where('basename', basename($selectedFile))->values();
    }

    private function rotationIndex(string $basename): int
    {
        if ($basename === 'freeswitch.log') {
            return 0;
        }

        if (preg_match('/^freeswitch\.log\.(\d+)$/', $basename, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function correlateCall(string $seed, bool $wholeCall, int $paddingMinutes): array
    {
        $seed = trim($seed);
        $paddingSeconds = min(max($paddingMinutes, 1), self::MAX_CORRELATION_PADDING_MINUTES) * 60;

        if (! $wholeCall) {
            return [
                'seed' => $seed,
                'whole_call' => false,
                'padding_minutes' => null,
                'uuids' => $this->looksLikeUuid($seed) ? [$seed] : [],
                'sip_call_ids' => $this->looksLikeUuid($seed) ? [] : [$seed],
                'cdrs' => [],
                'time_window' => null,
            ];
        }

        $seedRows = $this->seedCdrRows($seed);
        $correlationWindow = $this->timeWindow($seedRows, $paddingSeconds);
        $uuidTerms = collect($this->looksLikeUuid($seed) ? [$seed] : []);
        $sipCallIds = collect($this->looksLikeUuid($seed) ? [] : [$seed]);
        $seen = $seedRows;

        if ($seedRows->isEmpty()) {
            return [
                'seed' => $seed,
                'whole_call' => true,
                'padding_minutes' => (int) ($paddingSeconds / 60),
                'uuids' => $uuidTerms->values()->all(),
                'sip_call_ids' => $sipCallIds->values()->all(),
                'cdrs' => [],
                'time_window' => null,
            ];
        }

        for ($i = 0; $i < 8; $i++) {
            $before = $uuidTerms->count() + $sipCallIds->count();

            $rows = $this->relatedCdrRowsFromTerms($uuidTerms, $sipCallIds, $correlationWindow)
                ->unique('xml_cdr_uuid')
                ->values();

            $seen = $seen->merge($rows);

            $uuidTerms = $uuidTerms
                ->merge($rows->pluck('xml_cdr_uuid'))
                ->merge($rows->pluck('bridge_uuid'))
                ->merge($rows->pluck('originating_leg_uuid'))
                ->merge($rows->pluck('cc_member_session_uuid'))
                ->filter(fn ($value) => $this->looksLikeUuid((string) $value))
                ->unique()
                ->values();

            $sipCallIds = $sipCallIds
                ->merge($rows->pluck('sip_call_id'))
                ->filter()
                ->unique()
                ->values();

            if (($uuidTerms->count() + $sipCallIds->count()) === $before) {
                break;
            }
        }

        $seen = $seen->unique('xml_cdr_uuid')->values();

        return [
            'seed' => $seed,
            'whole_call' => true,
            'padding_minutes' => (int) ($paddingSeconds / 60),
            'uuids' => $uuidTerms->values()->all(),
            'sip_call_ids' => $sipCallIds->values()->all(),
            'cdrs' => $seen->map(fn ($cdr) => [
                'xml_cdr_uuid' => $cdr->xml_cdr_uuid,
                'bridge_uuid' => $cdr->bridge_uuid,
                'originating_leg_uuid' => $cdr->originating_leg_uuid,
                'cc_member_session_uuid' => $cdr->cc_member_session_uuid,
                'sip_call_id' => $cdr->sip_call_id,
                'direction' => $cdr->direction,
                'start_epoch' => $cdr->start_epoch,
                'end_epoch' => $cdr->end_epoch,
            ])->all(),
            'time_window' => $this->timeWindow($seen),
        ];
    }

    private function seedCdrRows(string $seed): Collection
    {
        $uuidSeed = $this->looksLikeUuid($seed);

        if ($uuidSeed) {
            $primary = CDR::query()
                ->select($this->correlationColumns())
                ->where('xml_cdr_uuid', $seed)
                ->limit(1)
                ->get();

            if ($primary->isNotEmpty()) {
                return $primary;
            }
        }

        return CDR::query()
            ->select($this->correlationColumns())
            ->where(function ($query) use ($seed, $uuidSeed) {
                if ($uuidSeed) {
                    $query->where('bridge_uuid', $seed)
                        ->orWhere('originating_leg_uuid', $seed)
                        ->orWhere('cc_member_session_uuid', $seed);
                }

                $query->orWhere('sip_call_id', $seed);
            })
            ->limit(250)
            ->get();
    }

    private function relatedCdrRowsFromTerms(Collection $uuids, Collection $sipCallIds, ?array $timeWindow): Collection
    {
        if ($uuids->isEmpty() && $sipCallIds->isEmpty()) {
            return collect();
        }

        $query = CDR::query()
            ->select($this->correlationColumns())
            ->where(function ($query) use ($uuids, $sipCallIds) {
                if ($uuids->isNotEmpty()) {
                    $query->whereIn('xml_cdr_uuid', $uuids)
                        ->orWhereIn('bridge_uuid', $uuids)
                        ->orWhereIn('originating_leg_uuid', $uuids)
                        ->orWhereIn('cc_member_session_uuid', $uuids);
                }

                if ($sipCallIds->isNotEmpty()) {
                    $query->orWhereIn('sip_call_id', $sipCallIds);
                }
            });

        if ($timeWindow) {
            $this->applyCdrTimeWindow($query, $timeWindow);
        }

        return $query
            ->limit(500)
            ->get();
    }

    private function correlationColumns(): array
    {
        return [
            'xml_cdr_uuid',
            'bridge_uuid',
            'originating_leg_uuid',
            'cc_member_session_uuid',
            'sip_call_id',
            'direction',
            'start_epoch',
            'end_epoch',
        ];
    }

    private function applyCdrTimeWindow($query, array $timeWindow): void
    {
        $start = (int) $timeWindow['start_epoch'];
        $end = (int) $timeWindow['end_epoch'];

        $query->where(function ($query) use ($start, $end) {
            $query->whereBetween('start_epoch', [$start, $end])
                ->orWhereBetween('end_epoch', [$start, $end])
                ->orWhere(function ($query) use ($start, $end) {
                    $query->where('start_epoch', '<=', $start)
                        ->where('end_epoch', '>=', $end);
                });
        });
    }

    private function timeWindow(Collection $cdrs, int $paddingSeconds = 60): ?array
    {
        $starts = $cdrs->pluck('start_epoch')->filter(fn ($value) => is_numeric($value));
        $ends = $cdrs->pluck('end_epoch')->filter(fn ($value) => is_numeric($value));

        if ($starts->isEmpty() && $ends->isEmpty()) {
            return null;
        }

        $start = (int) ($starts->min() ?: $ends->min());
        $end = (int) ($ends->max() ?: $starts->max());

        return [
            'start_epoch' => max($start - $paddingSeconds, 0),
            'end_epoch' => $end + $paddingSeconds,
            'start' => Carbon::createFromTimestamp(max($start - $paddingSeconds, 0), 'UTC')->toIso8601String(),
            'end' => Carbon::createFromTimestamp($end + $paddingSeconds, 'UTC')->toIso8601String(),
        ];
    }

    private function searchFiles(
        Collection $files,
        Collection $searchTerms,
        string $textSearch,
        string $level,
        int $sizeKb,
        int $maxLines,
        string $sort,
        bool $discoverLegs = false,
    ): array {
        $limitBytes = min(max($sizeKb, 1), self::MAX_SIZE_KB) * 1024;
        $maxLines = min(max($maxLines, 1), self::MAX_LINES);
        if ($searchTerms->isEmpty() && $textSearch === '' && $level === 'all') {
            return $this->recentLines($files, $limitBytes, $maxLines, $sort);
        }

        $lines = new \SplQueue();
        $errors = [];
        $bytesRead = 0;
        $matchedLines = 0;
        $discovered = ['uuids' => [], 'sip_call_ids' => []];

        if ($discoverLegs && $searchTerms->isNotEmpty()) {
            $graph = new FreeswitchLogCallGraph();
            $discoveryPattern = '~New Channel |Close Channel |Peer UUID:|Setting leg (?:progress )?timeout|(?:receiving|sending) invite |' . self::SIP_TRACE_PATTERN . '~i';
            // Discover before filtering, across rotations, so later links also
            // recover the first INVITE and all earlier messages for a leg.
            foreach ($files as $file) {
                $entries = $this->readLogEntries($file, $limitBytes, $discoveryPattern, true) ?? [];
                foreach ($this->logBlocks($entries) as $block) {
                    $packet = $this->isSipTraceStart($block[0]['message']);
                    $graph->addEntries($block, $packet
                        ? array_fill(0, count($block), ['start' => 0, 'end' => count($block) - 1])
                        : []);
                }
            }
            $discovered = $graph->discover($searchTerms);
            $searchTerms = $searchTerms->merge($discovered['uuids'])->merge($discovered['sip_call_ids'])->unique()->values();
            unset($entries, $block, $graph);
        }

        $filterPattern = $this->logFilterPattern($searchTerms, $textSearch, $level);
        foreach ($files as $file) {
            if (! $file['readable']) {
                $errors[] = __(':file is not readable by the web server.', ['file' => $file['basename']]);
                continue;
            }

            $entries = $this->readLogEntries($file, $limitBytes, $filterPattern);
            if ($entries === null) {
                $errors[] = __('Unable to open :file.', ['file' => $file['basename']]);
                continue;
            }

            $bytesRead += min($file['size'], $limitBytes);

            foreach ($this->logBlocks($entries) as $block) {
                $matches = false;
                foreach ($block as $entry) {
                    if ($this->matchesLine($entry['message'], $entry['level'], $searchTerms, $textSearch, $level)) {
                        $matches = true;
                        break;
                    }
                }

                if (! $matches) {
                    continue;
                }

                foreach ($block as $entry) {
                    $entry['matched_terms'] = $this->matchedTerms($entry['message'], $searchTerms);
                    $lines->enqueue($entry);
                    $matchedLines++;

                    if (count($lines) > $maxLines) {
                        $lines->dequeue();
                    }
                }
            }
        }

        $truncated = $matchedLines > $maxLines;
        $lines = iterator_to_array($lines, false);

        if ($sort === 'desc') {
            $lines = array_reverse($lines);
        }

        return [
            'lines' => $lines,
            'bytes_read' => $bytesRead,
            'matched_lines' => $matchedLines,
            'truncated_matches' => $truncated,
            'errors' => $errors,
            'discovered' => $discovered,
        ];
    }

    private function recentLines(Collection $files, int $limitBytes, int $maxLines, string $sort): array
    {
        $lines = [];
        $errors = [];
        $bytesRead = 0;
        $filesSearched = [];

        // Files arrive oldest first. Read backwards and stop after one extra row
        // establishes whether the requested display limit hides older entries.
        foreach ($files->reverse() as $file) {
            if (! $file['readable']) {
                $errors[] = __(':file is not readable by the web server.', ['file' => $file['basename']]);
                continue;
            }
            $handle = @fopen($file['path'], 'rb');
            if (! $handle) {
                $errors[] = __('Unable to open :file.', ['file' => $file['basename']]);
                continue;
            }
            $filesSearched[] = $file['basename'];
            $tailBytes = min($file['size'], $limitBytes);
            $minimum = $file['size'] - $tailBytes;
            $position = $file['size'];
            $needed = $maxLines + 1 - count($lines);
            $lineBreaks = 0;
            try {
                while ($position > $minimum) {
                    $length = min(65536, $position - $minimum);
                    $position -= $length;
                    fseek($handle, $position);
                    $chunk = fread($handle, $length);
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    $bytesRead += strlen($chunk);
                    $parts = explode("\n", $chunk);
                    $newlineOffset = $position + strlen($chunk) - strlen(end($parts)) - 1;
                    for ($index = count($parts) - 2; $index >= 0; $index--) {
                        if ($newlineOffset !== $file['size'] - 1 && ++$lineBreaks >= $needed) {
                            // Include the delimiter: readLogEntries discards the
                            // first partial line when starting inside a file.
                            $tailBytes = $file['size'] - $newlineOffset;
                            break 2;
                        }
                        $newlineOffset -= strlen($parts[$index]) + 1;
                    }
                }
            } finally {
                fclose($handle);
            }

            $entries = $this->readLogEntries($file, $tailBytes);
            if ($entries === null) {
                $errors[] = __('Unable to open :file.', ['file' => $file['basename']]);
                continue;
            }
            $bytesRead += $tailBytes;
            foreach (array_reverse(iterator_to_array($entries, false)) as $entry) {
                $lines[] = $entry;
                if (count($lines) > $maxLines) {
                    break;
                }
            }
            if (count($lines) > $maxLines) {
                break;
            }
        }

        $truncated = count($lines) > $maxLines;
        $lines = array_slice($lines, 0, $maxLines);

        return [
            'lines' => $sort === 'asc' ? array_reverse($lines) : $lines,
            'bytes_read' => $bytesRead,
            'files_searched' => $filesSearched,
            'matched_lines' => count($lines),
            'truncated_matches' => $truncated,
            'recent_only' => true,
            'errors' => $errors,
            'discovered' => ['uuids' => [], 'sip_call_ids' => []],
        ];
    }

    private function logFilterPattern(Collection $terms, string $textSearch, string $level): ?string
    {
        if ($terms->isNotEmpty()) {
            $pattern = $terms->map(fn ($term) => preg_quote((string) $term, '~'))->implode('|');
        } elseif ($textSearch !== '') {
            $pattern = preg_quote($textSearch, '~');
        } elseif ($level !== 'all') {
            $pattern = '\\[' . preg_quote($level, '~') . '\\]';
        } else {
            return null;
        }

        // Always keep SIP packets: their matching identifier may be in the body.
        return '~(?:' . $pattern . ')|' . self::SIP_TRACE_PATTERN . '~i';
    }

    private function readLogEntries(array $file, int $limitBytes, ?string $filterPattern = null, bool $timestampContext = false): ?\Generator
    {
        $handle = $file['readable'] ? @fopen($file['path'], 'rb') : false;
        if (! $handle) {
            return null;
        }

        return (function () use ($handle, $file, $limitBytes, $filterPattern, $timestampContext) {
            try {
                $offset = max($file['size'] - $limitBytes, 0);
                if ($offset > 0) {
                    fseek($handle, $offset);
                    fgets($handle);
                }

                $lineNumber = 0;
                $packetLines = 0;
                $boundaries = 0;
                $context = null;
                // Stop at the snapshotted size even if the live log keeps growing.
                while (ftell($handle) < $file['size']) {
                    $chunk = fread($handle, min(65536, $file['size'] - ftell($handle)));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    while (! str_ends_with($chunk, "\n") && ftell($handle) < $file['size']) {
                        $fragment = fgets($handle, min(65536, $file['size'] - ftell($handle) + 1));
                        if ($fragment === false || $fragment === '') {
                            break;
                        }
                        $chunk .= $fragment;
                    }

                    // Most chunks have nothing to do with the requested call. Skip
                    // them in one regex operation instead of parsing every log row.
                    if ($filterPattern !== null && $packetLines === 0 && ! preg_match($filterPattern, $chunk)) {
                        $lineNumber += substr_count($chunk, "\n") + (str_ends_with($chunk, "\n") ? 0 : 1);
                        if ($timestampContext) {
                            $contextLines = explode("\n", $chunk);
                            for ($index = count($contextLines) - 1; $index >= 0; $index--) {
                                if (preg_match(self::TIMESTAMP_PATTERN, $contextLines[$index], $timestamp)) {
                                    $context = [$timestamp[1], $lineNumber];
                                    break;
                                }
                            }
                        }
                        continue;
                    }

                    $chunkLines = explode("\n", $chunk);
                    if (str_ends_with($chunk, "\n")) {
                        array_pop($chunkLines);
                    }
                    foreach ($chunkLines as $line) {
                        $lineNumber++;
                        if ($filterPattern !== null && $packetLines === 0 && ! preg_match($filterPattern, $line)) {
                            if ($timestampContext && preg_match(self::TIMESTAMP_PATTERN, $line)) {
                                $context = [$line, $lineNumber];
                            }
                            continue;
                        }

                        if ($context !== null) {
                            $parsed = $this->parseLine($context[0]);
                            yield [
                                'file' => $file['basename'], 'line_number' => $context[1],
                                'timestamp' => $parsed['timestamp'], 'level' => $parsed['level'],
                                'message' => rtrim($context[0], "\r\n"), 'matched_terms' => [],
                            ];
                            $context = null;
                        }

                        $line = rtrim($line, "\r\n");
                        $parsed = $this->parseLine($line);
                        if ($filterPattern !== null) {
                            if ($this->isSipTraceStart($line)) {
                                $packetLines = 1;
                                $boundaries = 0;
                            } elseif ($packetLines > 0) {
                                // Emit the terminating line too so packet grouping sees its boundary.
                                if ($packetLines > 1 && $this->isTimestampedLogLine($line)) {
                                    $packetLines = 0;
                                } else {
                                    $packetLines++;
                                    $boundaries += $this->isSipTraceBoundary($line) ? 1 : 0;
                                    if ($boundaries >= 2 || $packetLines >= self::MAX_SIP_TRACE_BLOCK_LINES + 1) {
                                        $packetLines = 0;
                                    }
                                }
                            }
                        }
                        yield [
                            'file' => $file['basename'],
                            'line_number' => $lineNumber,
                            'timestamp' => $parsed['timestamp'],
                            'level' => $parsed['level'],
                            'message' => $line,
                            'matched_terms' => [],
                        ];
                    }
                }
                if ($context !== null) {
                    $parsed = $this->parseLine($context[0]);
                    yield [
                        'file' => $file['basename'], 'line_number' => $context[1],
                        'timestamp' => $parsed['timestamp'], 'level' => $parsed['level'],
                        'message' => rtrim($context[0], "\r\n"), 'matched_terms' => [],
                    ];
                }
            } finally {
                fclose($handle);
            }
        })();
    }

    private function logBlocks(iterable $entries): \Generator
    {
        $block = [];
        $boundaryCount = 0;

        // Keep only one bounded SIP packet in memory, never the entire file.
        foreach ($entries as $entry) {
            $packetStart = $this->isSipTraceStart($entry['message']);
            if ($block && ($packetStart || (count($block) > 1 && $this->isTimestampedLogLine($entry['message'])))) {
                yield $block;
                $block = [];
                $boundaryCount = 0;
            }

            if (! $block && ! $packetStart) {
                yield [$entry];
                continue;
            }

            $block[] = $entry;
            if (count($block) > 1 && $this->isSipTraceBoundary($entry['message'])) {
                $boundaryCount++;
            }
            if ($boundaryCount >= 2 || count($block) >= self::MAX_SIP_TRACE_BLOCK_LINES + 1) {
                yield $block;
                $block = [];
                $boundaryCount = 0;
            }
        }

        if ($block) {
            yield $block;
        }
    }

    private function isSipTraceStart(string $line): bool
    {
        return (bool) preg_match('~' . self::SIP_TRACE_PATTERN . '~i', $line);
    }

    private function isSipTraceBoundary(string $line): bool
    {
        return (bool) preg_match('/^-{20,}$/', trim($line));
    }

    private function isTimestampedLogLine(string $line): bool
    {
        return $this->parseLine($line)['timestamp'] !== null
            || (bool) preg_match('/^(?:[0-9a-fA-F-]{36}\s+)?(?:EXECUTE\b|Dialplan:)/', $line);
    }

    private function eslResponseFailed($response): bool
    {
        return $response === null || str_starts_with(ltrim((string) $response), '-ERR');
    }

    private function cleanEslError(string $message): string
    {
        return trim(preg_replace('/^-ERR\s*/', '', $message)) ?: __('FreeSWITCH returned no response.');
    }

    private function parseLine(string $line): array
    {
        preg_match(self::TIMESTAMP_PATTERN, $line, $timestampMatch);
        preg_match('/\[(DEBUG|INFO|NOTICE|WARNING|ERR|CRIT|ALERT)\]/i', $line, $levelMatch);

        return [
            'timestamp' => $timestampMatch[1] ?? null,
            'level' => isset($levelMatch[1]) ? strtolower($levelMatch[1]) : null,
        ];
    }

    private function matchesLine(string $line, ?string $lineLevel, Collection $terms, string $textSearch, string $level): bool
    {
        if ($level !== 'all' && $lineLevel !== $level) {
            return false;
        }

        if ($terms->isNotEmpty() && ! $this->containsAny($line, $terms)) {
            return false;
        }

        if ($textSearch !== '' && stripos($line, $textSearch) === false) {
            return false;
        }

        return true;
    }

    private function containsAny(string $haystack, Collection $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && stripos($haystack, (string) $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function matchedTerms(string $line, Collection $terms): array
    {
        return $terms
            ->filter(fn ($term) => $term !== '' && stripos($line, (string) $term) !== false)
            ->values()
            ->all();
    }

    private function emptyCorrelation(?string $seed = null): array
    {
        return [
            'seed' => $seed,
            'whole_call' => false,
            'padding_minutes' => null,
            'uuids' => [],
            'sip_call_ids' => [],
            'cdrs' => [],
            'time_window' => null,
        ];
    }

    private function looksLikeUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $value);
    }
}
