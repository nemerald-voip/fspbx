<?php

namespace App\Http\Controllers;

use App\Models\BusinessHour;
use Linfo\Linfo;
use App\Models\User;
use Inertia\Inertia;
use App\Models\Faxes;
use App\Models\Devices;
use App\Models\IvrMenus;
use App\Models\Messages;
use App\Models\CallFlows;
use App\Models\Dialplans;
use App\Models\Extensions;
use App\Models\RingGroups;
use App\Models\Voicemails;
use App\Models\Destinations;
use App\Models\DynamicRoute;
use Illuminate\Support\Carbon;
use App\Models\CallCenterQueues;
use App\Models\CallCenterAgents;
use App\Models\WakeupCall;
use App\Models\WhitelistedNumbers;
use App\Services\CdrDataService;
use Nwidart\Modules\Facades\Module;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use App\Services\FreeswitchEslService;
use App\Services\SipRegistrationSummaryService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Throwable;

class DashboardController extends Controller
{

    protected $viewName = 'Dashboard';

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        date_default_timezone_set('America/Los_Angeles');

        return Inertia::render(
            $this->viewName,
            [
                'company_data' => $this->getCompanyData(),
                'cards' => $this->getApps(),
                'my_extension_status' => null,
                'data' => [],
                'counts' => [],
                'permissions' => $this->getUserPermissions(),
                'routes' => [
                    'account_settings_page' => route('account-settings.index'),
                    'data_route' => route('dashboard.data'),
                    'counts_route' => route('dashboard.counts'),
                    'my_extension_status_route' => route('dashboard.my-extension-status'),
                    'call_stats_route' => route('dashboard.call-stats'),
                    'cdrs_page' => route('cdrs.index'),
                    'customer_notes_route' => route('dashboard.customer-notes'),
                    'extension_item_options' => route('extensions.item.options'),
                    'agent_status_update' => $this->agentStatusUpdateRoute(),
                ]
            ]
        );
    }

    private function getUserPermissions()
    {
        $permissions = [];
        $permissions['extension_view'] = userCheckPermission('extension_view');
        $permissions['account_settings_index'] = userCheckPermission('account_settings_list_view');
        $permissions['cdr_view'] = userCheckPermission('xml_cdr_view');

        return array_merge($permissions, CustomerNotesController::permissionFlags());
    }

    public function getCounts(SipRegistrationSummaryService $registrationSummaryService)
    {
        $domain_uuid = session('domain_uuid');

        $counts = [];
        if (userCheckPermission("extension_view")) {
            //Extension count
            $counts['extensions'] = Extensions::where('domain_uuid', $domain_uuid)
                ->where('enabled', 'true')
                ->count();
        }

        if (userCheckPermission("user_view")) {
            //User count
            $counts['users'] = User::where('domain_uuid', $domain_uuid)
                ->count();
        }

        //Phone Number count
        $counts['phone_numbers'] = Destinations::where('domain_uuid', $domain_uuid)
            ->where('destination_enabled', 'true')
            ->count();

        // Faxes count
        $counts['faxes'] = Faxes::where('domain_uuid', $domain_uuid)
            ->count();

        //CDR Count
        // $counts['cdrs'] = CDR::where('domain_uuid', $domain_uuid)
        //     ->whereRaw("start_stamp >= '" . date('Y-m-d') . " 00:00:00.00 " . get_domain_setting('time_zone') . "'")
        //     ->count();

        $cdrDataService = new CdrDataService();
        $timezone = get_local_time_zone($domain_uuid);
        $startPeriod = Carbon::now($timezone)->startOfDay()->setTimeZone('UTC')->getTimestamp();
        $endPeriod = Carbon::now($timezone)->endOfDay()->setTimeZone('UTC')->getTimestamp();
        $params['paginate'] = false;
        $params['domain_uuid'] = $domain_uuid;
        $params['filter']['startPeriod'] = $startPeriod;
        $params['filter']['endPeriod'] = $endPeriod;
        // Check if user is allowed to see all CDRs for tenant
        if (userCheckPermission("xml_cdr_view") && userCheckPermission("xml_cdr_view_self_records") && !userCheckPermission("xml_cdr_view_all_records")) {
            $user = auth()->user();
            $params['filter']['entity']['value'] = $user->extension_uuid;
            $params['filter']['entity']['type'] = 'extension';
        }
        $cdrs = $cdrDataService->getData($params);

        $counts['cdrs'] = $cdrs->count();

        if (userCheckPermission("ring_group_view")) {
            //Ring group count
            $counts['ring_groups'] = RingGroups::where('domain_uuid', $domain_uuid)
                ->where('ring_group_enabled', 'true')
                ->count();;
        }

        if (userCheckPermission("ivr_menu_view")) {
            //IVR Count
            $counts['ivrs'] = IvrMenus::where('domain_uuid', $domain_uuid)
                ->where('ivr_menu_enabled', 'true')
                ->count();
        }

        if (userCheckPermission("time_condition_view")) {
            //Time Condition Count
            $counts['schedules'] = Dialplans::where('domain_uuid', $domain_uuid)
                ->where('app_uuid', Dialplans::TIME_CONDITION_APP_UUID)
                ->count();
        }

        if (userCheckPermission("device_view")) {
            //Devices Count
            $counts['devices'] = Devices::where('domain_uuid', $domain_uuid)
                ->where('device_enabled', 'true')
                ->count();;
        }

        if (userCheckPermission("voicemail_view")) {
            //Voicemail Count
            $counts['voicemails'] = Voicemails::where('domain_uuid', $domain_uuid)
                ->where('voicemail_enabled', 'true')
                ->count();
        }

        $user = Auth::user();
        $extension = $user->extension;

        if (!userCheckPermission("voicemail_view") && $extension) {
            // My VM count
            $user = Auth::user();
            $extension = $user->extension;

            if ($extension) {
                $voicemail = Voicemails::where('domain_uuid', $extension->domain_uuid)
                    ->where('voicemail_id', $extension->extension)
                    ->withCount('messages')
                    ->first();
                $counts['my_voicemails'] = $voicemail?->messages_count ?? 0;

            }
        }

        if (!userCheckPermission("extension_view") && $extension) {
            $counts['my_extension'] = 1;
        }

        if (userCheckPermission("call_flow_view")) {
            //Call Flow Count
            $counts['call_flows'] = CallFlows::where('domain_uuid', $domain_uuid)
                ->where('call_flow_enabled', 'true')
                ->count();
        }

        if (userCheckPermission('dynamic_route_view')) {
            $counts['dynamic_routes'] = DynamicRoute::where('domain_uuid', $domain_uuid)
                ->where('enabled', true)
                ->count();
        }

        if (userCheckPermission("business_hours_list_view")) {
            //Business Hours Count
            $counts['business_hours'] = BusinessHour::where('domain_uuid', $domain_uuid)
                ->where('enabled', 'true')
                ->count();
        }

        //Messages Count
        if (userCheckPermission("messages_view")) {
            $counts['messages'] = Messages::where('domain_uuid', $domain_uuid)
                ->whereRaw("created_at >= '" . date('Y-m-d') . " 00:00:00.00 " . get_domain_setting('time_zone') . "'")
                ->count();
        }

        //Whitelisted Numbers Count
        if (userCheckPermission("whitelisted_numbers_list_view")) {
            $counts['whitelisted_numbers'] = WhitelistedNumbers::where('domain_uuid', $domain_uuid)
                ->count();
        }

        //Wakeup Calls Count
        if (userCheckPermission("wakeup_calls_list_view") && (userCheckPermission('wakeup_calls_view_all_records') || userCheckPermission('wakeup_calls_all') || userCheckPermission('wakeup_calls_view_self_records'))) {
            $counts['wakeup_calls'] = WakeupCall::where('domain_uuid', $domain_uuid)
                ->when(!userCheckPermission('wakeup_calls_view_all_records') && !userCheckPermission('wakeup_calls_all'), function ($query) {
                    $query->where('extension_uuid', optional(auth()->user())->extension_uuid);
                })
                ->count();
        }

        if (Module::find('ContactCenter')?->isEnabled() && (userCheckPermission("contact_center_settings_edit") || userCheckPermission("contact_center_dashboard_view"))) {
            $counts['queues'] = CallCenterQueues::where('domain_uuid', $domain_uuid)->count();
        }

        $onlineCounts = $registrationSummaryService->onlineExtensionCountsByRealm();
        $currentRealm = strtolower(trim((string) session('domain_name')));

        $counts['global_reg_count'] = array_sum($onlineCounts);
        $counts['local_reg_count'] = (int) ($onlineCounts[$currentRealm] ?? 0);


        return $counts;
    }

    /**
     * Today's inbound, outbound, and local calls by hour for the dashboard Calls card,
     * counted like the Call History tile and bucketed in the account time zone.
     */
    public function getCallStats(CdrDataService $cdrDataService)
    {
        if (!userCheckPermission('xml_cdr_view')) {
            abort(403);
        }

        $domainUuid = session('domain_uuid');
        $timezone = get_local_time_zone($domainUuid);
        $startOfDay = Carbon::now($timezone)->startOfDay();

        $cdrs = $cdrDataService->getData([
            'paginate' => false,
            'domain_uuid' => $domainUuid,
            'filter' => [
                'startPeriod' => $startOfDay->copy()->utc()->getTimestamp(),
                'endPeriod' => $startOfDay->copy()->endOfDay()->utc()->getTimestamp(),
            ],
        ]);

        $hours = array_fill(0, 24, ['inbound' => 0, 'outbound' => 0, 'local' => 0]);
        foreach ($cdrs as $cdr) {
            if (in_array($cdr->direction, ['inbound', 'outbound', 'local'], true)) {
                $hour = (int) Carbon::createFromTimestamp($cdr->start_epoch, $timezone)->format('G');
                $hours[$hour][$cdr->direction]++;
            }
        }

        return response()->json([
            'inbound' => array_sum(array_column($hours, 'inbound')),
            'outbound' => array_sum(array_column($hours, 'outbound')),
            'local' => array_sum(array_column($hours, 'local')),
            'hours' => collect($hours)->map(fn (array $counts, int $hour) => [
                'hour' => $hour,
                'label' => Carbon::createFromTime($hour)->format(local_hour_format($domainUuid)),
                'inbound' => $counts['inbound'],
                'outbound' => $counts['outbound'],
                'local' => $counts['local'],
            ])->values(),
        ]);
    }

    public function getData()
    {

        $data = [];

        //Check if user is superadmin
        $data['superadmin'] = isSuperAdmin();

        // Get the current status of Horizon.
        if (!$masters = app(MasterSupervisorRepository::class)->all()) {
            $data['horizonStatus'] = 'inactive';
        }

        if (!isset($data['horizonStatus'])) {
            $data['horizonStatus'] =  collect($masters)->every(function ($master) {
                return $master->status === 'paused';
            }) ? 'paused' : 'running';
        }

        // Server-wide details for the superadmin Global Info panel
        if (isSuperAdmin()) {
            $parser = (new Linfo)->getParser();

            $diskTotal = (float) (@disk_total_space('/') ?: 0);
            $data['disk'] = $this->usage($diskTotal - (float) (@disk_free_space('/') ?: 0), $diskTotal);

            $ram = $parser->getRam();
            $data['memory'] = $this->usage(($ram['total'] ?? 0) - ($ram['free'] ?? 0), $ram['total'] ?? 0);
            $data['swap'] = $this->usage(($ram['swapTotal'] ?? 0) - ($ram['swapFree'] ?? 0), $ram['swapTotal'] ?? 0);

            $cpuInfo = (string) @file_get_contents('/proc/cpuinfo');
            $data['core_count'] = preg_match_all('/^processor\s*:/m', $cpuInfo) ?: null;
            $load = $parser->getLoad();
            $data['load'] = isset($load['now']) ? (float) $load['now'] : null;

            $uptime = $parser->getUpTime();
            $data['uptime'] = isset($uptime['bootedTimestamp'])
                ? $this->formatUptime(Carbon::now()->diff(Carbon::createFromTimestamp($uptime['bootedTimestamp'])))
                : null;

            $data['domain_count'] = Session::get("domains")->count();
            $data['extension_count'] = Extensions::count();

            $data['hostname'] = gethostname();
            $data['os'] = $this->osName();
            $data['version'] = config('app.version');
            $data['php_version'] = PHP_VERSION;
            $data['database_version'] = $this->databaseVersion();
            $data['freeswitch'] = $this->freeswitchInfo();
            $data['system_page'] = userCheckPermission('system_view_info') ? route('system.index') : null;
        }
        return $data;
    }

    /** Used/total in GB plus a whole percentage, or null when the total is unknown. */
    private function usage(float|int $used, float|int $total): ?array
    {
        if ($total <= 0) {
            return null;
        }

        return [
            'used' => round($used / 1073741824, 1),
            'total' => round($total / 1073741824, 1),
            'percent' => (int) round(max($used, 0) / $total * 100),
        ];
    }

    private function formatUptime(\DateInterval $interval): string
    {
        return sprintf('%dd %dh %dm', $interval->days, $interval->h, $interval->i);
    }

    private function osName(): ?string
    {
        $release = (string) @file_get_contents('/etc/os-release');

        return preg_match('/^PRETTY_NAME=["\']?(.+?)["\']?$/m', $release, $matches) ? $matches[1] : null;
    }

    /** PostgreSQL server version without the distribution build suffix, e.g. "17.7". */
    private function databaseVersion(): ?string
    {
        try {
            $version = (string) DB::selectOne('SHOW server_version')?->server_version;
        } catch (Throwable) {
            return null;
        }

        return $version !== '' ? strtok($version, ' ') : null;
    }

    /**
     * FreeSWITCH version, uptime, and active calls across all domains, or null
     * when the event socket cannot be reached.
     */
    private function freeswitchInfo(): ?array
    {
        $esl = new FreeswitchEslService();
        if (!$esl->isConnected()) {
            return null;
        }

        try {
            $version = (string) $esl->rawCommand('api version');
            $status = (string) $esl->rawCommand('api status');
            $calls = (string) $esl->rawCommand('api show calls count');
        } catch (Throwable $e) {
            logger('Dashboard FreeSWITCH info failed: ' . $e->getMessage());
            return null;
        } finally {
            $esl->disconnect();
        }

        // "UP 0 years, 1 day, 8 hours, 9 minutes, 44 seconds, ..."
        $uptime = null;
        if (preg_match('/^UP\s+(\d+)\s+years?,\s+(\d+)\s+days?,\s+(\d+)\s+hours?,\s+(\d+)\s+minutes?/m', $status, $m)) {
            $uptime = sprintf('%dd %dh %dm', $m[1] * 365 + $m[2], $m[3], $m[4]);
        }

        return [
            'version' => preg_match('/Version\s+(\d+(?:\.\d+)+)/', $version, $m) ? $m[1] : null,
            'build' => preg_match('/\(git\s+([0-9a-f]{7,})/i', $version, $m) ? $m[1] : null,
            'version_full' => trim($version) ?: null,
            'uptime' => $uptime,
            'active_calls' => preg_match('/(\d+)\s+total/', $calls, $m) ? (int) $m[1] : null,
        ];
    }

    public function getCompanyData()
    {
        $data = [];
        if (Session::get('domain_description') != '' && Session::get('domain_description') != null) {
            $data['company_name'] = Session::get('domain_description');
        } else {
            $data['company_name'] = Session::get('domain_name');
        }

        $data['time_zone'] = get_domain_setting('time_zone');
        $data['billing_suspension'] = filter_var(get_domain_setting('billing_suspension'), FILTER_VALIDATE_BOOLEAN);
        // Suspended accounts with a billing page get a "Pay now" link in the banner.
        $data['billing'] = $this->billingAccountSummary();
        $data['billing_pay_url'] = $data['billing_suspension']
            && $this->billingAccountService()?->customerForDomain(session('domain_uuid'))
            ? '/billing/account'
            : null;

        return $data;
    }

    public function getMyExtensionStatus(): ?array
    {
        $extensionUuid = Auth::user()?->extension_uuid;

        if (!$extensionUuid) {
            return null;
        }

        $extension = Extensions::whereKey($extensionUuid)
            ->where('domain_uuid', session('domain_uuid'))
            ->select([
                'extension_uuid',
                'domain_uuid',
                'extension',
                'effective_caller_id_name',
                'do_not_disturb',
                'forward_all_destination',
                'forward_all_enabled',
                'forward_busy_destination',
                'forward_busy_enabled',
                'forward_no_answer_destination',
                'forward_no_answer_enabled',
                'forward_user_not_registered_destination',
                'forward_user_not_registered_enabled',
                'follow_me_enabled',
            ])
            ->first();

        if (!$extension) {
            return null;
        }

        return [
            'extension_uuid' => $extension->extension_uuid,
            'extension' => $extension->extension,
            'name' => $extension->name_formatted,
            'do_not_disturb' => $extension->do_not_disturb === 'true',
            'call_sequence_enabled' => $extension->follow_me_enabled === 'true',
            'agent' => $this->getMyAgentStatus($extension),
            'forwarding' => [
                $this->formatForwardingStatus($extension, 'forward_all', __('All Calls')),
                $this->formatForwardingStatus($extension, 'forward_busy', __('Busy')),
                $this->formatForwardingStatus($extension, 'forward_no_answer', __('No Answer')),
                $this->formatForwardingStatus($extension, 'forward_user_not_registered', __('Offline')),
            ],
        ];
    }

    private function getMyAgentStatus(Extensions $extension): ?array
    {
        if (!$this->agentStatusUpdateRoute()) {
            return null;
        }

        $agent = CallCenterAgents::query()
            ->where('domain_uuid', $extension->domain_uuid)
            ->where('agent_id', $extension->extension)
            ->first([
                'call_center_agent_uuid',
                'agent_status',
            ]);

        if (!$agent) {
            return null;
        }

        $status = $agent->agent_status ?: 'Logged Out';
        $runtimeStatus = (new FreeswitchEslService())->executeCommand(
            'callcenter_config agent get status ' . $agent->call_center_agent_uuid
        );

        if (
            is_string($runtimeStatus)
            && $runtimeStatus !== ''
            && !str_starts_with($runtimeStatus, '-ERR')
        ) {
            $status = $runtimeStatus;
        }

        return [
            'call_center_agent_uuid' => $agent->call_center_agent_uuid,
            'status' => $status,
        ];
    }

    private function agentStatusUpdateRoute(): ?string
    {
        if (
            !Module::find('ContactCenter')?->isEnabled()
            || !Route::has('agent.status.update')
        ) {
            return null;
        }

        return route('agent.status.update');
    }

    private function formatForwardingStatus(Extensions $extension, string $prefix, string $label): array
    {
        $enabledField = "{$prefix}_enabled";
        $actionDisplay = "{$prefix}_action_display";
        $targetName = "{$prefix}_target_name";
        $targetExtension = "{$prefix}_target_extension";

        $target = $extension->{$targetName} ?: $extension->{$targetExtension};
        $targetLabel = $target && $extension->{$actionDisplay}
            ? $extension->{$actionDisplay} . ': ' . $target
            : $target;

        return [
            'key' => $prefix,
            'label' => $label,
            'enabled' => $extension->{$enabledField} === 'true',
            'target' => $targetLabel,
        ];
    }

    public function getApps()
    {
        $apps = [];
        $user = Auth::user();
        $extension = $user->extension ?? null;

        $voicemail = null;
        
        if ($extension) {
            $voicemail = Voicemails::where('domain_uuid',$extension->domain_uuid)->where('voicemail_id',$extension->extension)->first();
        }

        if (userCheckPermission("extension_view")) {
            $apps[] = ['name' => __('Extensions'), 'href' => route('extensions.index'), 'icon' => 'ContactPhoneIcon', 'slug' => 'extensions'];
        }
        if (!userCheckPermission("extension_view") && $extension) {
            $apps[] = [
                'name' => __('My Extension'),
                'href' => '#',
                'icon' => 'ContactPhoneIcon',
                'slug' => 'my_extension',
                'action' => 'open_extension_modal',
                'extension_uuid' => $extension->extension_uuid,
                'count_label' => __('Ext :number', ['number' => $extension->extension]),
            ];
        }
        if (userCheckPermission("voicemail_view")) {
            $apps[] = ['name' => __('Voicemails'), 'href' => route('voicemails.index'), 'icon' => 'VoicemailIcon', 'slug' => 'voicemails'];
        }

        if (!userCheckPermission("voicemail_view") && $voicemail) {
            $apps[] = ['name' => __('My VMs'), 'href' => $voicemail->messages_route, 'icon' => 'VoicemailIcon', 'slug' => 'my_voicemails'];
        }
        if (userCheckPermission("device_view")) {
            $apps[] = ['name' => __('Devices'), 'href' => route('devices.index'), 'icon' => 'DevicesIcon', 'slug' => 'devices'];
        }
        if (userCheckPermission("user_view")) {
            $apps[] = ['name' => __('Users'), 'href' => route('users.index'), 'icon' => 'UsersIcon', 'slug' => 'users'];
        }
        if (userCheckPermission("ring_group_view")) {
            $apps[] = ['name' => __('Ring Groups'), 'href' => route('ring-groups.index'), 'icon' => 'UserGroupIcon', 'slug' => 'ring_groups'];
        }
        if (userCheckPermission("destination_view")) {
            $apps[] = ['name' => __('Phone Numbers'), 'href' => route('phone-numbers.index'), 'icon' => 'DialpadIcon', 'slug' => 'phone_numbers'];
        }
        if (userCheckPermission("ivr_menu_view")) {
            $apps[] = ['name' => __('Virtual Receptionists (IVRs)'), 'href' => route('virtual-receptionists.index'), 'icon' => 'IvrIcon', 'slug' => 'ivrs'];
        }
        if (userCheckPermission("business_hours_list_view")) {
            $apps[] = ['name' => __('Business Hours'), 'href' => '/business-hours', 'icon' => 'CalendarDaysIcon', 'slug' => 'business_hours'];
        }
        if (userCheckPermission("time_condition_view")) {
            $apps[] = ['name' => __('Schedules'), 'href' => '/app/time_conditions/time_conditions.php', 'icon' => 'CalendarDaysIcon', 'slug' => 'schedules'];
        }
        if (userCheckPermission("xml_cdr_view")) {
            $apps[] = ['name' => __('Call History (CDRs)'), 'href' => route('cdrs.index'), 'icon' => 'CallHistoryIcon', 'slug' => 'cdrs'];
        }
        if (userCheckPermission("call_flow_view")) {
            $apps[] = ['name' => __('Call Flows'), 'href' => route('call-flows.index'), 'icon' => 'AlternativeRouteIcon', 'slug' => 'call_flows'];
        }
        if (userCheckPermission('dynamic_route_view')) {
            $apps[] = ['name' => __('Dynamic Routes'), 'href' => route('dynamic-routes.index'), 'icon' => 'AlternativeRouteIcon', 'slug' => 'dynamic_routes'];
        }
        if (userCheckPermission("fax_view")) {
            $apps[] = ['name' => __('Faxes'), 'href' => '/faxes', 'icon' => 'FaxIcon', 'slug' => 'faxes'];
        }
        if (userCheckPermission("messages_view")) {
            $apps[] = ['name' => __('Messages'), 'href' => '/messages', 'icon' => 'UsersIcon', 'slug' => 'messages'];
        }
        if (userCheckPermission("whitelisted_numbers_list_view")) {
            $apps[] = ['name' => __('Whitelisted Numbers'), 'href' => route('whitelisted-numbers.index'), 'icon' => 'HeartIcon', 'slug' => 'whitelisted_numbers'];
        }
        if (userCheckPermission("wakeup_calls_list_view") && (userCheckPermission('wakeup_calls_view_all_records') || userCheckPermission('wakeup_calls_all') || userCheckPermission('wakeup_calls_view_self_records'))) {
            $apps[] = ['name' => __('Wakeup Calls'), 'href' => route('wakeup-calls.index'), 'icon' => 'ClockIcon', 'slug' => 'wakeup_calls'];
        }

        if (Module::find('ContactCenter')?->isEnabled() && (userCheckPermission("contact_center_settings_edit") || userCheckPermission("contact_center_dashboard_view"))) {

            $queue_count = CallCenterQueues::where('domain_uuid', Session::get('domain_uuid'))->count();

            $contact_center_app = ['name' => __('Contact Center'), 'icon' => 'SupportAgent', 'slug' => 'queues'];

            if ($queue_count > 0) {
                if (userCheckPermission("contact_center_dashboard_view")) {
                    $contact_center_app['href'] = '/contact-center';
                }
            }

            if (userCheckPermission("contact_center_settings_edit")) {
                $contact_center_app['alt_href'] = '/contact-center/settings';
                $contact_center_app['alt_link_label'] = __('Settings');
            }

            $apps[] = $contact_center_app;
        }

        return $apps;
    }

    /**
     * The open account's billing for the Account widget (Billing module), or
     * null when the account isn't billed to a customer. Staff see any billed
     * account and link to its customer view; tenant admins see their own.
     */
    private function billingAccountSummary(): ?array
    {
        $staff = userCheckPermission('billing_customers_view');
        $billing = $this->billingAccountService($staff ? 'billing_customers_view' : 'billing_portal_view');
        $customer = $billing?->customerForDomain(session('domain_uuid'));

        return $customer ? $billing->accountSummary($customer, $staff) : null;
    }

    /**
     * The Billing module's BillingAccountService, or null when the module is
     * unavailable or the user lacks $permission.
     */
    private function billingAccountService(string $permission = 'billing_portal_view'): ?object
    {
        if (
            !Module::find('Billing')?->isEnabled()
            || !userCheckPermission($permission)
            || !class_exists(\Modules\Billing\Services\BillingAccountService::class)
        ) {
            return null;
        }

        return app(\Modules\Billing\Services\BillingAccountService::class);
    }
}
