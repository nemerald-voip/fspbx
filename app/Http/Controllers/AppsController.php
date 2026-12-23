<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use App\Support\Localization\ValidationMessages;
use App\Models\Domain;
use App\Models\Extensions;
use Illuminate\Http\Request;
use App\Models\DomainSettings;
use App\Models\MobileAppUsers;
use App\Models\DefaultSettings;
use App\Services\RingotelApiService;
use Illuminate\Support\Facades\Cache;
use App\Http\Requests\StoreRingotelConnectionRequest;
use App\Http\Requests\PairRingotelOrganizationRequest;
use App\Http\Requests\UpdateRingotelConnectionRequest;
use App\Http\Requests\StoreRingotelOrganizationRequest;
use App\Http\Requests\UpdateRingotelOrganizationRequest;
use App\Services\MobileApps\MobileAppAccounts;
use App\Services\MobileApps\MobileAppProviderRegistry;
use App\Services\MobileApps\MobileAppService;
use Illuminate\Validation\ValidationException;

class AppsController extends Controller
{
    protected $ringotelApiService;

    public $model;
    protected $viewName = 'MobileAppSettings';
    protected $searchable = ['domain_name', 'domain_description'];
    protected $allowedSortFields = [
        'domain_name',
        'domain_description',
    ];

    public function __construct()
    {
        $this->model = new Domain();

        $this->middleware(function ($request, $next) {
            $method = $request->route()->getActionMethod();
            if (in_array($method, ['getMobileAppOptions', 'userAction', 'bulkUserAction', 'setUserState', 'deleteDevice'], true)) {
                abort_unless(userCheckPermission('extension_mobile_app_settings') && userCheckPermission('extension_edit'), 403);
            } else {
                abort_unless(userCheckPermission('domain_setting_edit') || userCheckPermission('default_setting_edit')
                    || userCheckPermission('extension_mobile_app_settings'), 403);
                if (! in_array($method, ['index', 'getData', 'selectAll'], true)) {
                    abort_unless(userCheckPermission('domain_setting_edit') && userCheckPermission('domain_all'), 403);
                }
            }

            return $next($request);
        });
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        $providers = app(MobileAppProviderRegistry::class)->labels();

        return Inertia::render(
            $this->viewName,
            [
                'permissions' => [
                    'global' => userCheckPermission('default_setting_edit'),
                    'accounts' => userCheckPermission('domain_setting_edit') && userCheckPermission('domain_all'),
                ],
                'providers' => collect($providers)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
                'pagination' => [
                    'per_page' => fspbx_pagination_per_page(),
                    'per_page_options' => fspbx_pagination_options(),
                ],

                'routes' => [
                    'data_route' => route('apps.data'),
                    'select_all' => route('apps.select.all'),
                    'summary' => route('apps.summary'),
                    'settings' => collect(['shared', ...array_keys($providers)])
                        ->mapWithKeys(fn ($scope) => [$scope => route('apps.settings', $scope)]),
                    'default_provider' => route('apps.default-provider'),
                    'accounts_provider' => route('apps.accounts.provider'),
                    // The page replaces the placeholder with an account UUID.
                    'account' => str_replace('00000000-0000-0000-0000-000000000000', ':domain',
                        route('apps.accounts.show', '00000000-0000-0000-0000-000000000000')),
                    'customer_show' => route('apps.fonimo.customer.show'),
                    'customer' => route('apps.fonimo.customer'),
                    'create_organization' => route('apps.organization.create'),
                    'update_organization' => route('apps.organization.update'),
                    'destroy_organization' => route('apps.organization.destroy'),
                    'pair_organization' => route('apps.organization.pair'),
                    'get_all_orgs' => route('apps.organization.all'),
                    'item_options' => route('apps.item.options'),
                ]
            ]
        );
    }

    /**
     *  Get data
     */
    public function getData(Request $request)
    {
        $data = $this->builder(
            (array) $request->input('filter', []),
            (string) $request->input('sort', 'domain_name')
        )->paginate(fspbx_pagination_per_page($request));

        app(MobileAppAccounts::class)->decorate($data->getCollection());

        return $data;
    }

    /**
     * @param  array  $filters
     * @return Builder
     */
    public function builder(array $filters = [], string $sort = 'domain_name')
    {
        $accounts = app(MobileAppAccounts::class);
        $data = $accounts->query()->select('domain_uuid', 'domain_name', 'domain_description');

        if (filled($filters['search'] ?? null)) {
            $this->filterSearch($data, (string) $filters['search']);
        }
        $accounts->filter($data, $filters);

        $sortField = ltrim($sort, '-');
        $sortOrder = str_starts_with($sort, '-') ? 'desc' : 'asc';
        if (! in_array($sortField, $this->allowedSortFields, true)) {
            $sortField = 'domain_name';
            $sortOrder = 'asc';
        }
        $data->orderBy($sortField, $sortOrder)->orderBy('domain_uuid');

        return $data;
    }

    /**
     * @param $query
     * @param $value
     * @return void
     */
    protected function filterSearch($query, $value)
    {
        $searchable = $this->searchable;

        // Case-insensitive partial string search in the specified fields
        $query->where(function ($query) use ($value, $searchable) {
            foreach ($searchable as $field) {
                if (strpos($field, '.') !== false) {
                    // Nested field (e.g., 'extension.name_formatted')
                    [$relation, $nestedField] = explode('.', $field, 2);

                    $query->orWhereHas($relation, function ($query) use ($nestedField, $value) {
                        $query->where($nestedField, 'ilike', '%' . $value . '%');
                    });
                } else {
                    // Direct field
                    $query->orWhere($field, 'ilike', '%' . $value . '%');
                }
            }
        });
    }

    public function selectAll(Request $request)
    {
        return response()->json([
            'messages' => ['success' => [__('All items selected')]],
            'items' => $this->builder((array) $request->input('filter', []))->pluck('domain_uuid'),
        ]);
    }

    public function getItemOptions(RingotelApiService $ringotelApiService)
    {
        $this->ringotelApiService = $ringotelApiService;

        try {
            $item_uuid = request('item_uuid'); // Retrieve item_uuid from the request

            $conn_navigation = [
                [
                    'name' => __('Settings'),
                    'icon' => 'Cog6ToothIcon',
                    'slug' => 'settings',
                ],
                [
                    'name' => __('Features'),
                    'icon' => 'AdjustmentsHorizontalIcon',
                    'slug' => 'features',
                ],
                [
                    'name' => __('PBX Features'),
                    'icon' => 'SettingsApplications',
                    'slug' => 'pbx_features',
                ],
                [
                    'name' => __('SMS Settings'),
                    'icon' => 'ChatBubbleLeftRightIcon',
                    'slug' => 'sms_settings',
                ],
                [
                    'name' => __('Visual Call Park'),
                    'icon' => 'Squares2X2Icon',
                    'slug' => 'visual_call_park',
                ],
                [
                    'name' => __('Speed Dial Numbers'),
                    'icon' => 'HashtagIcon',
                    'slug' => 'speed_dial',
                ],
                [
                    'name' => __('BLF Indicators'),
                    'icon' => 'EyeIcon',
                    'slug' => 'blf_indicators',
                ],
                [
                    'name' => __('Custom Web Pages'),
                    'icon' => 'GlobeAltIcon',
                    'slug' => 'custom_web_pages',
                ],
                [
                    'name' => __('Miscellaneous'),
                    'icon' => 'WrenchScrewdriverIcon',
                    'slug' => 'miscellaneous',
                ],
                [
                    'name' => __('App Updates'),
                    'icon' => 'ArrowPathIcon',
                    'slug' => 'app_updates',
                ],
                // [
                //     'name' => 'Screen Pop-ups',
                //     'icon' => 'AdjustmentsHorizontalIcon',
                //     'slug' => 'screen_popups',
                // ],
                // [
                //     'name' => 'Web Pages',
                //     'icon' => 'AdjustmentsHorizontalIcon',
                //     'slug' => 'web_pages',
                // ],
            ];


            $routes = [
                'create_connection' => route('apps.connection.create'),
                'update_connection' => route('apps.connection.update'),
                'delete_connection' => route('apps.connection.destroy'),
                'sync_users' => route('apps.users.sync'),
            ];

            $regions = $this->getRegions();

            $packages = [
                ['value' => '1', 'name' => __('Essentials Package')],
                ['value' => '2', 'name' => __('Pro Package')],
            ];

            $protocols = [
                ['value' => 'sip', 'name' => 'UDP'],
                ['value' => 'sip-tcp', 'name' => 'TCP'],
                ['value' => 'sips', 'name' => 'TLS'],
                ['value' => 'DNS-NAPTR', 'name' => 'DNS-NAPTR'],
            ];

            // Check if item_uuid exists to find an existing model
            if ($item_uuid) {
                // Find existing model by item_uuid
                $model = $this->model
                    ->select(
                        'domain_uuid',
                        'domain_name',
                        'domain_description',
                    )
                    ->whereKey($item_uuid)->first();

                // If model doesn't exist throw an error
                if (!$model) {
                    throw new \Exception(__("Failed to fetch item details. Item not found"));
                }

                $model->org_id = $ringotelApiService->getOrgIdByDomainUuid($model->domain_uuid);

                $routes = array_merge($routes, []);
            }

            $permissions = $this->getUserPermissions();

            // Get all app settings from Default Settings and overrride with settings saved in Domain Settings
            $appSettings = $this->getAppSettings($model->domain_uuid ?? null);
            $appSettings['suggested_ringotel_domain'] = strtolower(str_replace(' ', '', $model->domain_description ?? ''));
            $appSettings['suggested_connection_name'] = 'Primary SIP Profile';

            // Check if `connection_port` is empty and fall back to `line_sip_port`
            if (empty($appSettings['connection_port'])) {
                $appSettings['connection_port'] = get_domain_setting('line_sip_port', $model->domain_uuid ?? null)  ?? null;
            }

            if (!$model->org_id) {
                $connections = [];
            } else {
                $organization = $this->ringotelApiService->getOrganization($model->org_id);
                if ($organization === null) {
                    return response()->json([
                        'errors' => ['organization' => [
                            __('Ringotel did not return organization :id. Check that this ID still exists and the Ringotel API token has access to it.', [
                                'id' => $model->org_id,
                            ]),
                        ]],
                    ], 422);
                }
                $connections = $this->ringotelApiService->getConnections($model->org_id);
            }

            // Construct the itemOptions object
            $itemOptions = [
                'conn_navigation' => $conn_navigation,
                'model' => $model ?? null,
                'organization' => $organization ?? null,
                'orgId' => $organization->id ?? null,
                'regions' => $regions,
                'packages' => $packages,
                'protocols' => $protocols,
                'permissions' => $permissions,
                'routes' => $routes,
                'settings' => $appSettings,
                'connections' => $connections,

                // Define options for other fields as needed
            ];

            return $itemOptions;
        } catch (\Exception $e) {
            // Log the error message
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // report($e);

            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to fetch item details')], 'server2' => [$e->getMessage()]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }

    function getAppSettings($domain_uuid)
    {
        // Fetch all domain settings for the given domain_uuid
        $domainSettings = DomainSettings::where('domain_uuid', $domain_uuid)
            ->where('domain_setting_category', 'mobile_apps')
            ->where('domain_setting_enabled', true)
            ->pluck('domain_setting_value', 'domain_setting_subcategory');


        // Fetch all default settings
        $defaultSettings = DefaultSettings::where('default_setting_enabled', true)
            ->where('default_setting_category', 'mobile_apps')
            ->pluck('default_setting_value', 'default_setting_subcategory');

        // Merge settings, prioritizing domain-level settings
        $allSettings = $defaultSettings->merge($domainSettings);

        return $allSettings->except(['ringotel_api_token']);
    }


    public function getUserPermissions()
    {
        $permissions = [];
        return $permissions;
    }

    private function saveRingotelOrgId(string $domain, string $orgId): void
    {
        DomainSettings::updateOrCreate([
            'domain_uuid' => $domain,
            'domain_setting_category' => 'app shell',
            'domain_setting_subcategory' => RingotelApiService::ORG_ID_SETTING,
        ], [
            'domain_setting_name' => 'text',
            'domain_setting_value' => $orgId,
            'domain_setting_enabled' => true,
        ]);
    }

    /**
     * Submit API request to Ringotel to create a new organization
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function createOrganization(StoreRingotelOrganizationRequest $request, RingotelApiService $ringotelApiService)
    {
        $this->ringotelApiService = $ringotelApiService;

        $inputs = $request->validated();

        try {
            // Send API request to create organization
            $organization = $this->ringotelApiService->createOrganization($inputs);
            $this->saveRingotelOrgId($inputs['domain_uuid'], $organization['id']);

            // Check for existing records
            $existingSetting = DomainSettings::where('domain_uuid', $inputs['domain_uuid'])
                ->where('domain_setting_category', 'mobile_apps')
                ->where('domain_setting_subcategory', 'dont_send_user_credentials')
                ->first();

            if ($existingSetting) {
                $existingSetting->delete();
            }

            $domainSetting = DomainSettings::create([
                'domain_uuid' => $inputs['domain_uuid'],
                'domain_setting_category' => 'mobile_apps',
                'domain_setting_subcategory' => 'dont_send_user_credentials',
                'domain_setting_name' => 'boolean',
                'domain_setting_value' => $inputs['dont_send_user_credentials'],
                'domain_setting_enabled' => true,
                'domain_setting_description' => "Don't include user credentials in the welcome email"
            ]);

            // Return a JSON response indicating success
            return response()->json([
                'org_id' => $organization['id'],
                'messages' => ['success' => [__('Organization successfully activated')]]
            ], 201);
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Unable to activate organization. Check logs for more details')], 'server2' => [$e->getMessage()]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }

    /**
     * Submit API request to Ringotel to create a new organization
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function UpdateOrganization(UpdateRingotelOrganizationRequest $request, RingotelApiService $ringotelApiService)
    {
        $this->ringotelApiService = $ringotelApiService;

        $inputs = $request->validated();

        try {
            // Send API request to update organization
            $organization = $this->ringotelApiService->updateOrganization($inputs);

            DomainSettings::updateOrCreate(
            [
                'domain_uuid' => $inputs['domain_uuid'],
                'domain_setting_category' => 'mobile_apps',
                'domain_setting_subcategory' => 'dont_send_user_credentials',
            ],
            [
                'domain_setting_name' => 'boolean',
                'domain_setting_value' => $inputs['dont_send_user_credentials'],
                'domain_setting_enabled' => true,
                'domain_setting_description' => "Don't include user credentials in the welcome email",
            ]
        );

            // Return a JSON response indicating success
            return response()->json([
                'messages' => ['success' => [__('Organization successfully updated')]]
            ], 201);
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Unable to update organization. Check logs for more details')]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }

    /**
     * Submit request to destroy organization to Ringotel
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroyOrganization(RingotelApiService $ringotelApiService)
    {
        $this->ringotelApiService = $ringotelApiService;

        try {
            // Get Org ID from database
            $domain_uuid = request('domain_uuid');
            $org_id = $this->ringotelApiService->getOrgIdByDomainUuid($domain_uuid);

            if (!$org_id) {
                return response()->json([
                    'success' => false,
                    'errors' => ['server' => [__('Organization ID not found for the given domain.')]]
                ], 404); // 404 Not Found
            }

            // Retrieve all connections for the organization
            $connections = $this->ringotelApiService->getConnections($org_id);

            // Delete each connection
            foreach ($connections as $connection) {
                $this->ringotelApiService->deleteConnection([
                    'conn_id' => $connection->id,
                    'org_id' => $org_id,
                ]);
            }

            // Delete the organization
            $deleteResponse = $this->ringotelApiService->deleteOrganization($org_id);

            if ($deleteResponse) {
                DomainSettings::where('domain_uuid', $domain_uuid)
                    ->where('domain_setting_category', 'app shell')
                    ->where('domain_setting_subcategory', RingotelApiService::ORG_ID_SETTING)
                    ->where('domain_setting_value', $org_id)->delete();
                MobileAppUsers::ringotel()->where('domain_uuid', $domain_uuid)
                    ->where('org_id', $org_id)
                    ->delete();

                return response()->json([
                    'messages' => ['success' => [__('Organization and its connections were successfully deleted.')]]
                ], 200); // 200 OK
            }

            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to delete the organization.')]]
            ], 500); // 500 Internal Server Error

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'errors' => ['server' => [$e->getMessage()]]
            ], 500); // 500 Internal Server Error
        }
    }


    /**
     * Submit API request to Ringotel to create a new connection
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function createConnection(StoreRingotelConnectionRequest $request, RingotelApiService $ringotelApiService)
    {

        $this->ringotelApiService = $ringotelApiService;

        $inputs = $request->validated();

        try {
            // Send API request to create connection
            $connection = $this->ringotelApiService->createConnection($inputs);

            // Return a JSON response indicating success
            return response()->json([
                'org_id' => $inputs['org_id'],
                'conn_id' => $connection['id'],
                'connection_name' => $inputs['connection_name'],
                'domain' => $inputs['domain'] . ":" . $inputs['port'],
                'messages' => ['success' => [__('Connection created successfully')]]
            ], 201);
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Unable to add connection. Check logs for more details')]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }


    /**
     * Submit API request to Ringotel to delete specified connection
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroyConnection(RingotelApiService $ringotelApiService)
    {

        $this->ringotelApiService = $ringotelApiService;

        try {
            // Send API request to delete connection
            $connection = $this->ringotelApiService->deleteConnection(request()->all());

            // Return a JSON response indicating success
            return response()->json([
                'messages' => ['success' => [__('Connection deleted successfully')]]
            ], 201);
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Unable to delete connection. Check logs for more details')]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }

    /**
     * Submit API request to update connection
     *
     * @return \Illuminate\Http\Response
     */
    public function updateConnection(UpdateRingotelConnectionRequest $request, RingotelApiService $ringotelApiService)
    {
        $this->ringotelApiService = $ringotelApiService;

        $inputs = $request->validated();

        try {
            // Send API request to create connection
            $connection = $this->ringotelApiService->updateConnection($inputs);

            // Return a JSON response indicating success
            return response()->json([
                'messages' => ['success' => [__('Connection updated successfully')]]
            ], 201);
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Unable to update connection. Check logs for more details')]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }

    /**
     * Submit getOrganizations request to Ringotel API
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getOrganizations(RingotelApiService $ringotelApiService)
    {
        $this->ringotelApiService = $ringotelApiService;

        try {
            $organizations = $this->ringotelApiService->getOrganizations();
            $formattedOrganizations = collect($organizations)->map(function ($org) {
                return [
                    'name' => "{$org->name} (id: {$org->id})",
                    'value' => $org->id,
                ];
            });
            return $formattedOrganizations;
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            return response()->json([
                'error' => [
                    'message' => $e->getMessage(),
                ],
            ], 404);
        }
    }


    /**
     * Submit getUsers request to Ringotel API
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUsersByOrgId(RingotelApiService $ringotelApiService, $orgId)
    {

        $this->ringotelApiService = $ringotelApiService;
        try {
            $users = $this->ringotelApiService->getUsersByOrgId($orgId);
        } catch (\Exception $e) {
            logger($e->getMessage());
            return response()->json([
                'error' => [
                    'message' => $e->getMessage(),
                ],
            ], 400);
        }

        return response()->json([
            'users' => $users,
            'status' => 200,
            'success' => [
                'message' => __('The request processed successfully')
            ]
        ]);
    }


    /**
     * Connect existing Ringotel organization to selected domain
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function pairOrganization(PairRingotelOrganizationRequest $request)
    {
        // Extract data from the request
        $orgId = $request->input('org_id');
        $domainUuid = $request->input('domain_uuid');

        try {
            $this->saveRingotelOrgId($domainUuid, $orgId);

            return response()->json([
                'messages' => ['success' => [__('Connection updated successfully')]]
            ], 200);
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            return response()->json([
                'status' => 500,
                'error' => [
                    'message' => __('An unexpected error occurred. Please try again later.'),
                ],
            ]);
        }
    }


    /**
     * Sync Ringotel app users from the cloud
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function syncUsers(Request $request, RingotelApiService $api)
    {
        $domain = $request->validate(['domain_uuid' => ['required', 'uuid']])['domain_uuid'];
        $org = $api->getOrgIdByDomainUuid($domain);
        abort_unless($org && (string) $org === (string) $request->input('org_id'), 422);

        return Cache::lock("mobile-app:domain:$domain", 120)->block(5, function () use ($domain, $org, $api) {
            $extensions = Extensions::where('domain_uuid', $domain)->pluck('extension_uuid', 'extension');
            $assigned = MobileAppUsers::where('domain_uuid', $domain)->pluck('extension_uuid')->flip();
            $added = $skipped = 0;
            foreach ($api->getConnections($org) as $connection) {
                foreach ($api->getUsers($org, $connection->id) as $remote) {
                    $id = $extensions->get($remote->extension);
                    if (! $id || $assigned->has($id)) {
                        $skipped++;
                        continue;
                    }
                    $row = new MobileAppUsers();
                    $row->forceFill([
                        'domain_uuid' => $domain, 'extension_uuid' => $id, 'provider' => 'ringotel',
                        'org_id' => $org, 'conn_id' => $connection->id,
                        'user_id' => $remote->id, 'status' => $remote->status,
                    ])->save();
                    $assigned->put($id, true);
                    $added++;
                }
            }

            return response()->json(['messages' => ['success' => [
                __('Imported :added users. Skipped :skipped.', compact('added', 'skipped')),
            ]]]);
        });
    }

    public function getMobileAppOptions(Request $request, MobileAppService $apps)
    {
        $id = $request->validate(['extension_uuid' => ['required', 'uuid']])['extension_uuid'];
        $domain = session('domain_uuid');
        Extensions::where('domain_uuid', $domain)->whereKey($id)->firstOrFail();
        $user = $apps->assignment($domain, $id);
        $options = $apps->options($domain, $user);
        $presence = null;
        if ($user?->isRingotel() && (int) $user->status === 1) {
            try {
                $presence = $this->getMobileAppRingotelUser(app(RingotelApiService::class), $user);
            } catch (\Throwable $e) {
                logger()->warning('Ringotel presence unavailable.', ['extension_uuid' => $id]);
            }
        }

        return response()->json($options + [
            'mobile_app' => $user?->only(['mobile_app_user_uuid', 'extension_uuid', 'provider', 'status', 'org_id', 'conn_id', 'user_id']),
            'ringotel_user' => $presence,
            'routes' => [
                'set_user_state' => route('apps.user.state'),
                'delete_device' => route('apps.user.device.delete'),
            ],
        ]);
    }

    public function userAction(Request $request, MobileAppService $apps)
    {
        $domain = session('domain_uuid');
        $action = match ($request->route()->getName()) {
            'apps.user.create' => $request->integer('status') === -1 ? 'add_contact' : 'create',
            'apps.user.delete' => 'remove',
            'apps.user.activate' => 'activate',
            'apps.user.deactivate' => 'deactivate',
            'apps.user.reset' => 'reset_credentials',
        };
        $creating = in_array($action, ['create', 'add_contact'], true);
        $request->validate([
            'extension_uuid' => [$creating ? 'required' : 'nullable', 'uuid'],
            'mobile_app_user_uuid' => [$creating ? 'nullable' : 'required', 'uuid'],
            'connection' => ['nullable', 'string'],
            'provider' => ['nullable', 'string'],
            'status' => [$creating ? 'required' : 'nullable', 'in:1,-1'],
        ]);
        $id = $creating ? $request->extension_uuid : MobileAppUsers::where('domain_uuid', $domain)
            ->whereKey($request->mobile_app_user_uuid)->firstOrFail()->extension_uuid;
        $result = $apps->perform($domain, $id, $action, $request->connection, $request->mobile_app_user_uuid, $request->provider);
        if ($result === null) {
            throw ValidationException::withMessages(['mobile_app' => __('This action is unavailable. Refresh the mobile app settings.')]);
        }

        return response()->json($result + ['messages' => ['success' => [match ($action) {
            'remove' => __('Mobile app removed.'),
            'deactivate' => __('Mobile app deactivated.'),
            'add_contact' => __('Contact added.'),
            'reset_credentials' => __('Mobile app credentials reset.'),
            default => __('Mobile app enabled.'),
        }]]])->header('Cache-Control', 'no-store, private');
    }

    public function bulkUserAction(Request $request, MobileAppService $apps)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['uuid'],
            'action' => ['required', 'in:enable,add_contact,deactivate,remove,reset_credentials'],
            'connection' => ['nullable', 'string'],
            'provider' => ['nullable', 'string'],
        ], ValidationMessages::common());

        $processed = $skipped = $failed = 0;
        $errors = [];
        $notifications = [];
        foreach (array_unique($data['items']) as $id) {
            try {
                $result = $apps->perform(session('domain_uuid'), $id, $data['action'], $data['connection'] ?? null,
                    expectedProvider: $data['provider'] ?? null);
                if ($result === null) {
                    $skipped++;
                } else {
                    $processed++;
                }
            } catch (\Throwable $e) {
                $failed++;
                $messages = $e instanceof ValidationException ? collect($e->errors())->flatten()->all() : [__('Mobile app action failed.')];
                $errors[$id] = implode(' ', $messages);
                foreach ($messages as $message) {
                    $notifications[$message] = true;
                }
            }
        }

        $summary = __('Processed :processed, skipped :skipped, failed :failed.', compact('processed', 'skipped', 'failed'));
        $messages = $errors ? ['summary' => [$summary]] : ['success' => [$summary]];
        foreach (array_keys($notifications) as $index => $message) {
            $messages[$index ? 'error_'.$index : 'error'] = [$message];
        }

        return response()->json([
            'messages' => $messages,
            'failures' => $errors,
        ]);
    }


    public function setUserState(Request $request, RingotelApiService $ringotelApiService)
    {
        $request->validate([
            'mobile_app_user_uuid' => ['required', 'uuid'],
            'dnd' => ['required', 'boolean'],
        ], ValidationMessages::common(), [
            'mobile_app_user_uuid' => __('Mobile App'),
            'dnd' => __('Do Not Disturb'),
        ]);

        try {
            $mobileApp = MobileAppUsers::ringotel()
                ->whereKey($request->input('mobile_app_user_uuid'))
                ->where('domain_uuid', session('domain_uuid'))
                ->where('status', 1)
                ->firstOrFail();

            $ringotelApiService->setUserState($mobileApp->org_id, $mobileApp->user_id, $request->boolean('dnd'));
            $this->clearRingotelExtensionStatusCache($mobileApp->org_id);
            $ringotelUser = $this->getMobileAppRingotelUser($ringotelApiService, $mobileApp);

            return response()->json([
                'ringotel_user' => $ringotelUser,
                'messages' => [
                    'success' => [$request->boolean('dnd') ? __('Mobile App DND has been enabled.') : __('Mobile App status changed to Available.')],
                ],
            ], 200);
        } catch (\Throwable $e) {
            logger('AppsController@setUserState error: ' . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());

            return response()->json([
                'errors' => [
                    'error' => [__('Unable to update Mobile App state.')],
                ],
            ], 500);
        }
    }

    public function deleteDevice(Request $request, RingotelApiService $ringotelApiService)
    {
        $request->validate([
            'mobile_app_user_uuid' => ['required', 'uuid'],
            'termid' => ['required', 'string'],
        ], ValidationMessages::common(), [
            'mobile_app_user_uuid' => __('Mobile App'),
            'termid' => __('Device'),
        ]);

        try {
            $mobileApp = MobileAppUsers::ringotel()
                ->whereKey($request->input('mobile_app_user_uuid'))
                ->where('domain_uuid', session('domain_uuid'))
                ->where('status', 1)
                ->firstOrFail();

            $ringotelApiService->deleteDevice($mobileApp->org_id, $mobileApp->user_id, $request->input('termid'));
            $this->clearRingotelExtensionStatusCache($mobileApp->org_id);
            usleep(500000);

            $ringotelUser = $this->getMobileAppRingotelUser($ringotelApiService, $mobileApp, null, null, false);

            return response()->json([
                'ringotel_user' => $ringotelUser,
                'messages' => [
                    'success' => [__('Mobile App device has been removed.')],
                ],
            ], 200);
        } catch (\Throwable $e) {
            logger('AppsController@deleteDevice error: ' . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());

            return response()->json([
                'errors' => [
                    'error' => [__('Unable to remove Mobile App device.')],
                ],
            ], 500);
        }
    }

    private function clearRingotelExtensionStatusCache(?string $orgId): void
    {
        if (empty($orgId)) {
            return;
        }

        Cache::forget('ringotel:extension-status:' . session('domain_uuid') . ':' . $orgId);
    }

    private function getMobileAppRingotelUser(
        RingotelApiService $ringotelApiService,
        MobileAppUsers $mobileApp,
        ?string $fallbackOrgId = null,
        ?string $extensionUuid = null,
        bool $includeHistoryFallback = true
    ): array {
        $ringotelOrgId = $mobileApp->org_id ?: $fallbackOrgId;

        if (empty($ringotelOrgId) || empty($mobileApp->user_id)) {
            return [];
        }

        $extensionUuid = $extensionUuid ?: $mobileApp->extension_uuid;
        $extension = $extensionUuid
            ? Extensions::query()
                ->whereKey($extensionUuid)
                ->where('domain_uuid', session('domain_uuid'))
                ->first(['extension_uuid', 'extension'])
            : null;

        $user = $ringotelApiService->getUser($ringotelOrgId, $mobileApp->user_id);

        if (empty($user->devices) && $extension) {
            $users = $ringotelApiService->getUsersByOrgId($ringotelOrgId);
            $matchedUser = $users->first(function ($item) use ($mobileApp, $extension) {
                $authNames = is_array($item->authName) ? $item->authName : [$item->authName];

                return (string) $item->id === (string) $mobileApp->user_id
                    || (string) $item->extension === (string) $extension->extension
                    || (string) $item->username === (string) $extension->extension
                    || in_array((string) $extension->extension, array_map('strval', $authNames), true);
            });

            if ($matchedUser) {
                $user = $matchedUser;
            }
        }

        $ringotelUser = $ringotelApiService->normalizeUserPresence($user);

        if ($includeHistoryFallback && empty($ringotelUser['devices'])) {
            $history = $ringotelApiService->getUserRegistrationsHistory(
                $ringotelOrgId,
                $user->id,
                now()->subDays(30)->timestamp * 1000,
                now()->timestamp * 1000
            );

            $ringotelUser['devices'] = $ringotelApiService->normalizeRegistrationHistoryDevices($history);
            $historyLastSeen = collect($ringotelUser['devices'])->pluck('last_login_ts')->filter()->max();

            if ($historyLastSeen && empty($ringotelUser['last_login_ts'])) {
                $ringotelUser['last_login_ts'] = $historyLastSeen;
            }
        }

        return $ringotelUser;
    }


    public function getRegions()
    {
        $cacheKey = 'ringotel_regions';
        $cacheDuration = now()->addDay(); // Cache for 1 day

        $regions = Cache::remember($cacheKey, $cacheDuration, function () {
            $regions = $this->ringotelApiService->getRegions();

            return $regions->map(function ($region) {
                return [
                    'value' => $region->id,
                    'name' => $region->name,
                ];
            })
                ->sortBy('value') // Sort the collection by the 'value' field
                ->values() // Reset the keys after sorting
                ->toArray();
        });

        return $regions;
    }


}
