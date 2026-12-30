<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Inertia\Inertia;
use App\Models\Domain;
use App\Models\Dialplans;
use App\Models\RingGroups;
use App\Models\FusionCache;
use Illuminate\Support\Str;
use App\Models\BusinessHour;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use App\Services\CallRoutingOptionsService;
use App\Services\HolidayCalendar;
use App\Services\FreeswitchEslService;
use App\Http\Requests\BulkDeleteBusinessHoursRequest;
use App\Http\Requests\DuplicateBusinessHoursRequest;
use App\Http\Requests\BusinessHoursItemOptionsRequest;
use App\Http\Requests\StoreBusinessHoursRequest;
use App\Http\Requests\UpdateBusinessHoursRequest;


class BusinessHoursController extends Controller
{

    public $model;
    protected $viewName = 'BusinessHours';
    protected $searchable = ['name', 'extension', 'description'];
    protected $allowedSortFields = [
        'name',
        'extension',
        'description',
    ];

    public function __construct()
    {
        $this->model = new BusinessHour();
        $this->middleware(function ($request, $next) {
            abort_unless(Str::isUuid(session('domain_uuid')), 403);

            return $next($request);
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */

    public function index(Request $request)
    {
        // Check permissions
        if (!userCheckPermission("business_hours_list_view")) {
            return redirect('/');
        }

        return Inertia::render(
            $this->viewName,
            [
                'pagination' => [
                    'per_page' => fspbx_pagination_per_page($request),
                    'per_page_options' => fspbx_pagination_options(),
                ],
                'permissions' => [
                    'business_hours_create' => userCheckPermission('business_hours_create'),
                    'business_hours_update' => userCheckPermission('business_hours_update'),
                    'business_hours_destroy' => userCheckPermission('business_hours_delete'),
                ],
                'routes' => [
                    'data_route' => route('business-hours.data'),
                    'item_options' => route('business-hours.item.options'),
                    'bulk_delete' => route('business-hours.bulk.delete'),
                    'select_all' => route('business-hours.select.all'),
                    'duplicate_business_hours' => route('business-hours.duplicate'),

                ]
            ]
        );
    }

    /**
     *  Get data
     */
    public function getData(Request $request)
    {
        abort_unless(userCheckPermission('business_hours_list_view'), 403);

        return $this->builder(
            ['search' => $request->input('filter.search')],
            (string) $request->input('sort', 'extension')
        )->paginate(fspbx_pagination_per_page($request));
    }

    /**
     * @param  array  $filters
     * @return Builder
     */
    public function builder(array $filters = [], string $sort = 'extension')
    {
        $data =  $this->model::query();
        $domainUuid = session('domain_uuid');
        $data = $data->where($this->model->getTable() . '.domain_uuid', $domainUuid);
        // $data->with(['destinations' => function ($query) {
        //     $query->select('ring_group_destination_uuid', 'ring_group_uuid', 'destination_number');
        // }]);

        $data->select(
            'uuid',
            'name',
            'extension',
            'description',
        );


        if (is_array($filters)) {
            foreach ($filters as $field => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                if (method_exists($this, $method = "filter" . ucfirst($field))) {
                    $this->$method($data, $value);
                }
            }
        }

        // Apply sorting
        $sortField = ltrim($sort, '-');
        $sortOrder = str_starts_with($sort, '-') ? 'desc' : 'asc';
        if (! in_array($sortField, $this->allowedSortFields, true)) {
            $sortField = 'extension';
            $sortOrder = 'asc';
        }
        $data->orderBy($sortField, $sortOrder);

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

    public function getItemOptions(BusinessHoursItemOptionsRequest $request)
    {
        try {
            $item_uuid = $request->validated('item_uuid');
            $routingOptionsService = new CallRoutingOptionsService;

            // Check if item_uuid exists to find an existing model
            if ($item_uuid) {
                // Find existing item by item_uuid
                $item = BusinessHour::where('domain_uuid', session('domain_uuid'))
                    ->with(['periods' => function ($query) {
                        $query->select('business_hour_uuid', 'day_of_week', 'start_time', 'end_time', 'action', 'target_type', 'target_id');
                    }])
                    ->findOrFail($item_uuid);

                $item->after_hours_target = [
                    'value'     => $item->after_hours_target_id,
                ];

                $timeSlots = $item->periods
                    // group by start|end|action|target_type|target_id
                    ->groupBy(function ($p) {
                        return implode('|', [
                            $p->start_time,
                            $p->end_time,
                            $p->action,
                            $p->target_type,
                            $p->target_id,
                        ]);
                    })
                    ->map(function ($group) use ($routingOptionsService) {
                        /** @var \Illuminate\Support\Collection $group */
                        $first = $group->first();

                        // The form expects FreeSWITCH weekday numbers as strings (1=Sun … 7=Sat).
                        $weekdays = $group
                            ->pluck('day_of_week')
                            ->map(fn($dow) => (string) $dow)
                            ->sort()
                            ->values()
                            ->all();

                        // format back to “h:i a”
                        $timeFrom = Carbon::createFromFormat('H:i:s', $first->start_time)
                            ->format('h:i a');
                        $timeTo   = Carbon::createFromFormat('H:i:s', $first->end_time)
                            ->format('h:i a');

                        // rebuild the target object
                        $targetModel = $first->action && $first->target_id ? $routingOptionsService->findTarget($first->action, $first->target_id) : null;
                        $target = null;
                        if ($targetModel) {
                            $target = [
                                'value'     => $first->target_id,
                            ];
                        }

                        return [
                            'weekdays'  => $weekdays,
                            'time_from' => $timeFrom,
                            'time_to'   => $timeTo,
                            'action'    => $first->action,
                            'target'    => $target,
                        ];
                    })
                    ->values()
                    ->all();

                // logger($timeSlots);

                // Define the update route
                $updateRoute = route('business-hours.update', ['business_hour' => $item_uuid]);
            } else {
                // Create a new model if item_uuid is not provided
                $item = $this->model;
                $item->extension = $item->generateUniqueSequenceNumber();

                $storeRoute  = route('business-hours.store');
            }

            $permissions = $this->getUserPermissions();
            $routingTypes = $routingOptionsService->routingTypes;

            $routes = [
                'store_route' => $storeRoute ?? null,
                'update_route' => $updateRoute ?? null,
                'get_routing_options' => route('routing.options'),
                'holidays' => route('holiday-hours.index'),
                'holiday_item_options' => route('holiday-hours.item.options'),
                'holiday_bulk_delete' => route('holiday-hours.bulk.delete'),
            ];

            // Construct the itemOptions object
            $itemOptions = [
                'item' => $item,
                'custom_hours' => $item->periods->isNotEmpty(),
                'time_slots' => $timeSlots ?? [],
                'permissions' => $permissions,
                'routes' => $routes,
                'routing_types' => $routingTypes,
                'timezones' => getGroupedTimezones(),
                'timezone' => $item->timezone ?? get_local_time_zone(),
                // Define options for other fields as needed
            ];
            // logger($itemOptions);

            return $itemOptions;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            // Log the error message
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // report($e);

            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to fetch item details')]]
            ], 500);  // 500 Internal Server Error for any other errors
        }
    }

    public function getUserPermissions()
    {
        $permissions = [];
        $permissions['holidays_list_view'] = userCheckPermission('business_hours_holidays_list_view');
        $permissions['holidays_create'] = userCheckPermission('business_hours_holidays_create');
        $permissions['holidays_update'] = userCheckPermission('business_hours_holidays_update');
        $permissions['holidays_delete'] = userCheckPermission('business_hours_holidays_delete');
        $permissions['is_superadmin'] = isSuperAdmin();

        return $permissions;
    }


    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreBusinessHoursRequest  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreBusinessHoursRequest $request)
    {
        $validated = $request->validated();
        $domainUuid = session('domain_uuid');

        try {
            DB::beginTransaction();

            // 1) Create the BusinessHour record
            $businessHour = BusinessHour::create([
                'uuid'                    => Str::uuid(),
                'domain_uuid'             => $domainUuid,
                'context'                 => session('domain_name'),
                'name'                    => $validated['name'],
                'extension'               => $validated['extension'],
                'timezone'                => $validated['timezone'],
                'description'             => $validated['description'] ?? null,
                'enabled'                 => true,
                // after-hours defaults
                'after_hours_action'      => $validated['after_hours_action'] ?? null,
                'after_hours_target_type' => $validated['after_hours_action']
                    ? (new CallRoutingOptionsService)
                    ->mapActionToModel($validated['after_hours_action'])
                    : null,
                'after_hours_target_id'   => $validated['after_hours_target']['value'] ?? null,
            ]);

            // 2) Persist each period (time slot)
            $callRoutingService = new CallRoutingOptionsService;
            foreach ($validated['time_slots'] ?? [] as $slot) {
                $start = Carbon::createFromFormat('h:i a', $slot['time_from'])->format('H:i:s');
                $end   = Carbon::createFromFormat('h:i a', $slot['time_to'])->format('H:i:s');

                foreach ($slot['weekdays'] as $wd) {
                    $dow = intval($wd) === 0 ? 7 : intval($wd); // FreeSWITCH wday (1=Sun … 7=Sat)

                    $periodData = [
                        'day_of_week' => $dow,
                        'start_time'  => $start,
                        'end_time'    => $end,
                        'action'      => $slot['action'],
                    ];

                    // attach polymorphic target if applicable
                    if (
                        isset($slot['target']['value']) &&
                        $callRoutingService->mapActionToModel($slot['action'])
                    ) {
                        $periodData['target_type'] = $callRoutingService->mapActionToModel($slot['action']);
                        $periodData['target_id']   = $slot['target']['value'];
                    }

                    $businessHour->periods()->create($periodData);
                }
            }

            // 3) Generate and write the FreeSWITCH dialplan XML
            $xml = $this->generateDialPlanXML($businessHour);

            DB::commit();

            return response()->json([
                'messages' => ['success' => [__('Business hours created.')]],
                'business_hours_uuid' =>  $businessHour->uuid,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                throw $e;
            }
            logger(
                'BusinessHours store error: '
                    . $e->getMessage()
                    . ' at ' . $e->getFile() . ':' . $e->getLine()
            );

            return response()->json([
                'messages' => ['error' => [__('Something went wrong while saving business hours.')]],
            ], 500);
        }
    }


    /**
     * Generate (or update) the FreeSWITCH dialplan for a BusinessHour.
     */
    public function generateDialPlanXML(BusinessHour $businessHour): void
    {
        $context = DB::transaction(function () use ($businessHour) {
            $locked = $businessHour->exists
                ? BusinessHour::whereKey($businessHour->uuid)->lockForUpdate()->firstOrFail()
                : $businessHour;
            $context = $this->persistDialplan($locked, $this->domainName($locked), false);
            $businessHour->dialplan_uuid = $locked->dialplan_uuid;
            return $context;
        });

        DB::afterCommit(function () use ($context) {
            FusionCache::clear('dialplan:' . $context);
            app(FreeswitchEslService::class)->rawCommand('bgapi reloadxml');
        });
    }

    /** Destinations must stay in the schedule's own account. An API request may come with a session for another one. */
    private function domainName(BusinessHour $businessHour): string
    {
        if (session('domain_uuid') === $businessHour->domain_uuid && filled(session('domain_name'))) {
            return session('domain_name');
        }

        return Domain::whereKey($businessHour->domain_uuid)->value('domain_name') ?? $businessHour->context;
    }

    /** The caller locks the schedule before rendering. Return the changed dialplan context. */
    public function persistDialplan(BusinessHour $businessHour, string $domainName, bool $onlyChanged, ?HolidayCalendar $catalog = null): ?string
    {
        // Keep the existing UUID when recreating a missing dialplan.
        if (! $businessHour->dialplan_uuid) {
            $businessHour->dialplan_uuid = (string) Str::uuid();
            $businessHour->saveQuietly(); // avoid touching update_date again
        }

        // Data to pass to the Blade template
        $data = [
            'businessHour' => $businessHour,
            'domainName' => $domainName,
            'catalog' => $catalog,
        ];

        // Render the Blade template and get the XML content as a string
        try {
            $xml = view('layouts.xml.business-hours-dial-plan-template', $data)->render();
        } catch (\Illuminate\View\ViewException $e) {
            // Blade wraps validation errors; preserve them for the form response.
            for ($cause = $e; $cause; $cause = $cause->getPrevious()) {
                if ($cause instanceof \Illuminate\Validation\ValidationException) {
                    throw $cause;
                }
            }
            throw $e;
        }

        $dom = new \DOMDocument();
        $dom->preserveWhiteSpace = false;  // Removes extra spaces
        if (! $dom->loadXML($xml, LIBXML_NONET)) {
            throw new \RuntimeException('Invalid Business Hours dialplan XML.');
        }
        $dom->formatOutput = true;         // Formats XML properly
        $xml = $dom->saveXML($dom->documentElement);

        $dialPlan = Dialplans::find($businessHour->dialplan_uuid);
        if ($dialPlan && $dialPlan->domain_uuid !== $businessHour->domain_uuid) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'dialplan_uuid' => [__('The selected value is invalid.')],
            ]);
        }

        if ($onlyChanged && $dialPlan && $dialPlan->dialplan_xml === $xml) {
            return null;
        }

        if (!$dialPlan) {
            $dialPlan = new Dialplans();
            $dialPlan->dialplan_uuid = $businessHour->dialplan_uuid;
            $dialPlan->app_uuid = '4b821450-926b-175a-af93-a03c441818b2';
            $dialPlan->domain_uuid = $businessHour->domain_uuid;
            $dialPlan->dialplan_name = $businessHour->name;
            $dialPlan->dialplan_number = $businessHour->extension;
            if (isset($businessHour->context)) {
                $dialPlan->dialplan_context = $businessHour->context;
            }
            $dialPlan->dialplan_continue = 'false';
            $dialPlan->dialplan_destination = 'false';
            $dialPlan->dialplan_xml = $xml;
            $dialPlan->dialplan_order = 300;
            $dialPlan->dialplan_enabled = $businessHour->enabled;
            $dialPlan->dialplan_description = $businessHour->description;
            $dialPlan->insert_date = date('Y-m-d H:i:s');
            $dialPlan->insert_user = Session::get('user_uuid');
        } else {
            $dialPlan->dialplan_xml = $xml;
            $dialPlan->update_date = date('Y-m-d H:i:s');
            if (! $onlyChanged) {
                $dialPlan->dialplan_name = $businessHour->name;
                $dialPlan->dialplan_number = $businessHour->extension;
                $dialPlan->dialplan_description = $businessHour->description;
                $dialPlan->update_user = Session::get('user_uuid');
            }
        }

        $dialPlan->save();

        return $dialPlan->dialplan_context ?? $domainName;
    }


    /**
     * Update the specified resource in storage.
     *
     * @param  UpdateBusinessHoursRequest  $request
     * @param  RingGroups  $ringGroup
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|\Illuminate\Routing\Redirector
     */
    public function update(UpdateBusinessHoursRequest $request, BusinessHour $businessHour)
    {
        $validated = $request->validated();

        // logger($validated);

        try {

            DB::beginTransaction();

            $callRoutingService = new CallRoutingOptionsService;

            $action = $validated['after_hours_action'] ?? null;
            $targetId = $validated['after_hours_target']['value'] ?? null;

            $businessHour->update([
                'name'         => $validated['name'],
                'extension'    => $validated['extension'],
                'timezone'     => $validated['timezone'],
                'description'     => $validated['description'] ?? null,
                'after_hours_action'     => $validated['after_hours_action'] ?? null,
                'after_hours_target_type'   => $action ? $callRoutingService->mapActionToModel($action) : null,
                'after_hours_target_id'     => $targetId,
            ]);

            // 2) delete old periods
            $businessHour->periods()->delete();

            // 3) recreate periods with action + polymorphic target
            foreach ($validated['time_slots'] ?? [] as $slot) {
                // parse times into "H:i:s"
                $start = Carbon::createFromFormat('h:i a', $slot['time_from'])
                    ->format('H:i:s');
                $end = Carbon::createFromFormat('h:i a', $slot['time_to'])
                    ->format('H:i:s');

                foreach ($slot['weekdays'] as $wd) {
                    $dow = intval($wd) === 0 ? 7 : intval($wd); // FreeSWITCH wday (1=Sun … 7=Sat)

                    $periodData = [
                        'day_of_week' => $dow,
                        'start_time'  => $start,
                        'end_time'    => $end,
                        'action'      => $slot['action'],
                    ];

                    // if target.value is set and we have a mapping, store it
                    if (
                        isset($slot['target']['value']) &&
                        $callRoutingService->mapActionToModel($slot['action'])
                    ) {
                        $periodData['target_type'] = $callRoutingService->mapActionToModel($slot['action']);
                        $periodData['target_id']   = $slot['target']['value'];
                    }

                    $businessHour->periods()->create($periodData);
                }
            }

            $xml = $this->generateDialPlanXML($businessHour);

            DB::commit();

            //clear fusionpbx cache
            // FusionCache::clear("dialplan:" . $ringGroup->ring_group_context);

            return response()->json([
                'messages' => ['success' => [__('Business hours updated')]]
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                throw $e;
            }
            logger('Business Hours update error: ' . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());

            return response()->json([
                'messages' => ['error' => [__('Something went wrong while updating.')]]
            ], 500);
        }
    }


    /**
     * Bulk-delete selected business hours.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkDelete(BulkDeleteBusinessHoursRequest $request)
    {
        try {
            DB::beginTransaction();

            $domainUuid = session('domain_uuid');
            $uuids = $request->validated('items');

            // 2) Fetch the BusinessHour models
            $businessHours = BusinessHour::where('domain_uuid', $domainUuid)
                ->whereKey($uuids)->get();
            abort_unless($businessHours->count() === count($uuids), 404);

            foreach ($businessHours as $bh) {
                // 3) Delete related periods & holidays
                $bh->periods()->delete();
                $bh->holidays()->delete();

                // 4) Delete its dialplan record
                if ($bh->dialplan_uuid) {
                    Dialplans::where('domain_uuid', $domainUuid)->whereKey($bh->dialplan_uuid)->delete();
                }

                // 5) Delete the BusinessHour itself
                $bh->delete();

                // 6) Clear cached dialplan for this context
                FusionCache::clear('dialplan:' . $bh->context);
            }

            // 7) Tell FreeSWITCH to reload XML
            app(FreeswitchEslService::class)->rawCommand('bgapi reloadxml');

            DB::commit();

            return response()->json([
                'messages' => ['success' => [__('Selected business hour(s) deleted successfully.')]]
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }
            logger(
                'BusinessHours bulkDelete error: '
                    . $e->getMessage()
                    . ' at ' . $e->getFile() . ':' . $e->getLine()
            );

            return response()->json([
                'messages' => ['error' => [__('An error occurred while deleting business hours.')]]
            ], 500);
        }
    }



    /**
     * Helper function to build destination action based on exit action.
     */
    protected function buildExitDestinationAction($inputs)
    {
        $destination = buildDestinationAction([
            'type' => $inputs['failback_action'],
            'extension' => $inputs['failback_target'] ?? null,
        ]);

        return ['action' => $destination['destination_app'], 'data' => $destination['destination_data']];
    }

    public function selectAll(Request $request)
    {
        abort_unless(userCheckPermission('business_hours_list_view'), 403);

        try {
            $uuids = $this->builder(['search' => $request->input('filter.search')])->pluck('uuid');

            // Return a JSON response indicating success
            return response()->json([
                'messages' => ['success' => [__('All items selected')]],
                'items' => $uuids,
            ], 200);
        } catch (\Exception $e) {
            logger($e);
            // Handle any other exception that may occur
            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to select all items')]]
            ], 500); // 500 Internal Server Error for any other errors
        }
    }

    /**
     * Duplicate the specified Business Hour.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function duplicate(DuplicateBusinessHoursRequest $request)
    {
        $original = BusinessHour::where('domain_uuid', session('domain_uuid'))
            ->with(['periods', 'holidays'])->findOrFail($request->validated('uuid'));

        try {
            DB::beginTransaction();

            // 5. Replicate Parent
            $newBusinessHour = $original->replicate();
            $newBusinessHour->uuid = Str::uuid();
            $newBusinessHour->name = $original->name . ' (Copy)';

            // Generate unique extension
            $newBusinessHour->extension = $this->model->generateUniqueSequenceNumber();

            // Reset Dialplan UUID so generateDialPlanXML creates a new one
            $newBusinessHour->dialplan_uuid = null;

            $newBusinessHour->save();

            // 6. Replicate Periods (Time Slots)
            foreach ($original->periods as $period) {
                $newPeriod = $period->replicate();
                $newPeriod->uuid = Str::uuid();
                $newPeriod->business_hour_uuid = $newBusinessHour->uuid;
                $newPeriod->save();
            }

            // 7. Replicate Holidays (if any exist)
            foreach ($original->holidays as $holiday) {
                $newHoliday = $holiday->replicate();
                $newHoliday->uuid = Str::uuid();
                $newHoliday->business_hour_uuid = $newBusinessHour->uuid;
                $newHoliday->saveQuietly();
            }

            // 8. Generate Dialplan XML
            $this->generateDialPlanXML($newBusinessHour);

            DB::commit();

            return response()->json([
                'messages' => ['success' => [
                    __('Business Hours duplicated successfully'),
                    __('New Extension: :extension', ['extension' => $newBusinessHour->extension]),
                ]],
                'business_hour_uuid' => $newBusinessHour->uuid
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());

            return response()->json([
                'success' => false,
                'errors' => ['server' => [__('Failed to duplicate business hours.')]]
            ], 500);
        }
    }
}
