<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\EventGuardLogs;
use App\Services\SipFirewallRules;
use App\Services\SipInvite\Block;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Pagination\Paginator;
use Symfony\Component\Process\Process;
use App\Http\Requests\StoreIpBlockRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Illuminate\Support\Carbon;

class FirewallController extends Controller
{
    public $sortField;
    public $sortOrder;
    protected $viewName = 'Firewall';
    protected $sortable = ['hostname', 'ip', 'filter', 'profile', 'extension', 'user_agent', 'date', 'expires', 'status'];

    public function __construct()
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if (!userCheckPermission("firewall_list_view")) {
            return redirect('/');
        }

        return Inertia::render(
            $this->viewName,
            [
                'routes' => [
                    'current_page' => route('firewall.index'),
                    'data_route' => route('firewall.data'),
                    'unblock' => route('firewall.unblock'),
                    'block' => route('firewall.block'),
                    'select_all' => route('firewall.select.all'),
                ]
            ]
        );
    }

    /**
     * Get data.
     */
    public function getData(Request $request, $paginate = 50)
    {
        if (!userCheckPermission("firewall_list_view")) {
            return response()->json([
                'messages' => ['error' => [__('Access denied.')]],
            ], 403);
        }

        $sort = (string) $request->input('sort', $request->input('sortField', 'ip'));
        $this->sortOrder = str_starts_with($sort, '-') || $request->input('sortOrder') === 'desc' ? 'desc' : 'asc';
        $this->sortField = ltrim($sort, '-');

        if (!in_array($this->sortField, $this->sortable, true)) {
            $this->sortField = 'ip';
        }

        $data = $this->builder([
            'search' => $request->filled('filter.search') ? $request->input('filter.search') : $request->input('filterData.search'),
        ]);

        if ($paginate) {
            $data = $this->paginateCollection($data, $paginate);
        }

        return $data;
    }

    /**
     * Build firewall data collection.
     */
    public function builder(array $filters = [])
    {
        // Current blocked IPs from iptables
        $data = $this->getBlockedIps();

        // Only query Event Guard rows for IPs that are actually blocked right now
        $blockedIps = $data->where('filter', '!=', Block::CHAIN)->pluck('ip')->filter()->unique()->values()->all();

        // Get only the latest log row per blocked IP
        $eventGuardLogs = $this->getEventGuardLogs($blockedIps);

        // Merge db data into iptables data
        $data = $this->combineEventGuardLogs($data, $eventGuardLogs);

        $search = (string) ($filters['search'] ?? '');
        if ($search !== '') {
            $data = $data->filter(fn ($item) => array_any(
                ['hostname', 'ip', 'filter', 'profile', 'extension', 'user_agent'],
                fn ($field) => stripos((string) ($item[$field] ?? ''), $search) !== false
            ));
        }

        // Sort after merge/filter so UI sorts by final values
        if ($this->sortOrder === 'asc') {
            $data = $data->sortBy($this->sortField);
        } else {
            $data = $data->sortByDesc($this->sortField);
        }

        return $data->values();
    }

    /**
     * Parse iptables output and return blocked IP/subnet list.
     */
    public function getBlockedIps()
    {
        $result = $this->getIptablesRules();

        $blockedIps = [];
        $invites = [];
        $currentChain = '';
        $lines = explode("\n", $result);
        $hostname = gethostname();

        foreach ($lines as $line) {
            if (preg_match('/^Chain\s+(\S+)/', $line, $matches)) {
                $currentChain = $matches[1];
                continue;
            }

            if ($currentChain === Block::CHAIN) {
                $block = Block::parse($line);
                if ($block && $block->end > now()->timestamp) {
                    $invites[] = [
                        'uuid' => $block->id,
                        'target' => Block::CHAIN.':'.$block->id,
                        'hostname' => $hostname,
                        'ip' => $block->ip,
                        'extension' => null,
                        'user_agent' => null,
                        'date' => Carbon::createFromTimestampUTC($block->start),
                        'expires' => Carbon::createFromTimestampUTC($block->end),
                        'profile' => $block->profile,
                        'filter' => Block::CHAIN,
                        'status' => 'blocked',
                    ];
                }
                continue;
            }
            if (strpos($line, 'DROP') !== false || strpos($line, 'REJECT') !== false) {
                $parts = preg_split('/\s+/', trim($line));

                // With --line-numbers:
                // 0:num, 1:target, 2:prot, 3:opt, 4:source
                if (!isset($parts[4])) {
                    continue;
                }

                $source = $parts[4];

                // Ignore generic catch-all rules
                if ($source === '0.0.0.0/0') {
                    continue;
                }

                $isIp = filter_var($source, FILTER_VALIDATE_IP);
                $isCidr = false;

                if (!$isIp && strpos($source, '/') !== false) {
                    [$cidrIp] = explode('/', $source, 2);
                    if (filter_var($cidrIp, FILTER_VALIDATE_IP)) {
                        $isCidr = true;
                    }
                }

                if ($isIp || $isCidr) {
                    $blockedIps[] = [
                        'uuid' => (string) Str::uuid(),
                        'hostname' => $hostname,
                        'ip' => $source,
                        'target' => $source,
                        'profile' => null,
                        'expires' => null,
                        'extension' => null,
                        'user_agent' => null,
                        'date' => null,
                        'filter' => $currentChain,
                        'status' => 'blocked',
                    ];
                }
            }
        }

        return collect($blockedIps)->unique('ip')->concat($invites);
    }

    /**
     * Run iptables command.
     */
    public function getIptablesRules()
    {
        $process = new Process([
            'sudo',
            '-n',
            'iptables',
            '-L',
            '-n',
            '--line-numbers',
        ]);

        $process->setTimeout(10);

        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $process->getOutput();
    }

    /**
     * Get only the latest Event Guard log per IP for the given blocked IPs.
     *
     * PostgreSQL DISTINCT ON keeps the first row per ip_address based on ORDER BY.
     */
    public function getEventGuardLogs(array $ips = [])
    {
        if (empty($ips)) {
            return collect();
        }

        return EventGuardLogs::query()
            ->selectRaw("
                DISTINCT ON (ip_address)
                event_guard_log_uuid,
                hostname,
                log_date,
                filter,
                ip_address,
                extension,
                user_agent,
                log_status
            ")
            ->whereIn('ip_address', $ips)
            ->where(fn ($q) => $q->whereNull('filter')->orWhere('filter', '<>', Block::CHAIN))
            ->orderBy('ip_address')
            ->orderByDesc('log_date')
            ->get()
            ->keyBy('ip_address');
    }

    /**
     * Paginate a given collection.
     */
    public function paginateCollection($items, $perPage = 50, $page = null, $options = [])
    {
        $page = $page ?: (Paginator::resolveCurrentPage() ?: 1);
        $items = $items instanceof Collection ? $items : Collection::make($items);

        $pageItems = $items->forPage($page, $perPage)->values();

        $zone = get_local_time_zone();
        $format = local_datetime_format(null, false);
        $pageItems = $pageItems->map(function ($item) use ($zone, $format) {
            if ($item['expires']) {
                $item['expires'] = $item['expires']->timezone($zone)->format($format);
            }
            $item['date'] = $item['date']?->timezone($zone)->format($format);

            return $item;
        });

        $paginator = new LengthAwarePaginator(
            $pageItems,
            $items->count(),
            $perPage,
            $page,
            $options
        );

        $paginator->setPath(url()->current());

        return $paginator;
    }

    /**
     * Merge Event Guard data into blocked IP collection.
     */
    protected function combineEventGuardLogs($data, $eventGuardLogs)
    {
        return $data->map(function ($item) use ($eventGuardLogs) {
            $ip = $item['ip'];

            if ($item['filter'] !== Block::CHAIN && isset($eventGuardLogs[$ip])) {
                $log = $eventGuardLogs[$ip];

                $item['uuid'] = $log->event_guard_log_uuid;
                $item['hostname'] = $log->hostname ?: $item['hostname'];
                $item['extension'] = $log->extension;
                $item['user_agent'] = $log->user_agent;
                $item['date'] = $log->log_date ? Carbon::parse($log->log_date) : null;
                $item['filter'] = $log->filter ?: $item['filter'];
                $item['status'] = $log->log_status ?: $item['status'];
            }

            return $item;
        });
    }

    public function destroy(SipFirewallRules $firewall)
    {
        abort_unless(userCheckPermission('firewall_list_view'), 403);
        $validated = request()->validate(['items' => ['required', 'array'], 'items.*' => ['required', 'string']]);
        $ids = $ips = [];
        foreach (array_unique($validated['items']) as $target) {
            if (str_starts_with($target, Block::CHAIN.':') && Str::isUuid($id = Str::after($target, ':'))) {
                $ids[$id] = true;
                continue;
            }
            [$ip, $prefix] = array_pad(explode('/', $target, 2), 2, null);
            abort_unless(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                && ($prefix === null || (ctype_digit($prefix) && (int) $prefix <= 32)), 422);
            $ips[] = $target;
        }
        try {
            if ($ids) {
                foreach (array_intersect_key($firewall->inviteBlocks(), $ids) as $block) {
                    $firewall->removeInvite($block, 'unblocked');
                }
            }
            foreach ($ips as $ip) {
                $fail2banProcess = new Process(['sudo', '-n', 'fail2ban-client', 'unban', 'ip', $ip]);
                $fail2banProcess->setTimeout(10);
                $fail2banProcess->run();

                if (!$fail2banProcess->isSuccessful()) {
                    throw new ProcessFailedException($fail2banProcess);
                } else {
                    logger("IP $ip is succesfully unbanned in fail2ban");
                }
            }

            $result = $ips ? $this->getIptablesRules() : '';

            $lines = explode("\n", $result);
            $rulesToDelete = [];
            $currentChain = null;

            foreach ($lines as $line) {
                if (preg_match('/^Chain\s+(\S+)/', $line, $matches)) {
                    $currentChain = $matches[1];
                    continue;
                }

                if (!$currentChain || $currentChain === Block::CHAIN) {
                    continue;
                }
                $parts = preg_split('/\s+/', trim($line));
                if (isset($parts[4]) && ctype_digit($parts[0]) && in_array($parts[1], ['DROP', 'REJECT'], true)
                    && in_array($parts[4], $ips, true)) {
                    $rulesToDelete[] = ['chain' => $currentChain, 'line' => $parts[0], 'ip' => $parts[4]];
                }
            }

            // Delete from highest line number first per chain
            $rulesToDelete = collect($rulesToDelete)
                ->groupBy('chain')
                ->flatMap(function ($rules) {
                    return $rules->sortByDesc('line')->values();
                })
                ->values()
                ->all();

            foreach ($rulesToDelete as $rule) {
                $deleteProcess = new Process([
                    'sudo',
                    '-n',
                    'iptables',
                    '-D',
                    $rule['chain'],
                    $rule['line']
                ]);

                $deleteProcess->setTimeout(10);
                $deleteProcess->run();

                if (!$deleteProcess->isSuccessful()) {
                    throw new ProcessFailedException($deleteProcess);
                } else {
                    logger("IP {$rule['ip']} is succesfully unbanned in iptables");
                }
            }

            if ($ips) {
                EventGuardLogs::whereIn('ip_address', $ips)
                    ->where(fn ($q) => $q->whereNull('filter')->orWhere('filter', '<>', Block::CHAIN))
                    ->delete();
            }

            return response()->json([
                'messages' => ['success' => [__('Request to unblock IP addresses was successful')]]
            ], 200);
        } catch (\Exception $e) {
            logger($e->getMessage() . PHP_EOL);

            return response()->json([
                'success' => false,
                'errors' => ['server' => [$e->getMessage()]]
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreIpBlockRequest $request): JsonResponse
    {
        try {
            $inputs = $request->validated();
            $ipOrSubnet = $inputs['ip_address'];

            $this->ensureChainExists('fs_pbx_deny_access');

            $blockProcess = new Process([
                'sudo',
                '-n',
                'iptables',
                '-A',
                'fs_pbx_deny_access',
                '-s',
                $ipOrSubnet,
                '-j',
                'DROP'
            ]);

            $blockProcess->setTimeout(10);
            $blockProcess->run();

            if (!$blockProcess->isSuccessful()) {
                throw new ProcessFailedException($blockProcess);
            }

            $saveProcess = new Process(['sudo', '-n', 'iptables-save']);
            $saveProcess->setTimeout(10);
            $saveProcess->run();

            if (!$saveProcess->isSuccessful()) {
                throw new ProcessFailedException($saveProcess);
            }

            return response()->json([
                'messages' => ['success' => [__('New item created')]]
            ], 201);
        } catch (\Exception $e) {
            logger($e->getMessage());

            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to create new item')]]
            ], 500);
        }
    }

    /**
     * Ensure a chain exists.
     */
    protected function ensureChainExists($chain)
    {
        $checkChainProcess = new Process(['sudo', '-n', 'iptables', '-L', $chain]);
        $checkChainProcess->setTimeout(10);
        $checkChainProcess->run();

        if (!$checkChainProcess->isSuccessful()) {
            $createChainProcess = new Process(['sudo', '-n', 'iptables', '-N', $chain]);
            $createChainProcess->setTimeout(10);
            $createChainProcess->run();

            if (!$createChainProcess->isSuccessful()) {
                throw new ProcessFailedException($createChainProcess);
            }

            $insertChainProcess = new Process(['sudo', '-n', 'iptables', '-I', 'INPUT', '-j', $chain]);
            $insertChainProcess->setTimeout(10);
            $insertChainProcess->run();

            if (!$insertChainProcess->isSuccessful()) {
                throw new ProcessFailedException($insertChainProcess);
            }
        }
    }

    /**
     * Select all blocked IPs.
     */
    public function selectAll()
    {
        try {
            if (!userCheckPermission("firewall_list_view")) {
                return response()->json([
                    'messages' => ['error' => [__('Access denied.')]],
                ], 403);
            }

            $ips = $this->getData(request(), false)->pluck('target');

            return response()->json([
                'messages' => ['success' => [__('All items selected')]],
                'items' => $ips->values(),
            ], 200);
        } catch (\Exception $e) {
            logger($e->getMessage());

            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to select all items')]]
            ], 500);
        }
    }
}
