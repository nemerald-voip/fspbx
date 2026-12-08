<?php

namespace Tests\Unit;

use App\Http\Resources\BusinessHourHolidayResource;
use App\Http\Controllers\Api\HolidayHoursController;
use App\Http\Requests\Api\V1\StorePhoneNumberRequest;
use App\Http\Requests\Api\V1\UpdatePhoneNumberRequest;
use App\Http\Requests\Api\V1\StoreRingGroupRequest;
use App\Http\Requests\Api\V1\UpdateRingGroupRequest;
use App\Http\Requests\StoreDynamicRouteRequest;
use App\Http\Requests\IndexHolidayHourRequest;
use App\Models\BusinessHour;
use App\Models\BusinessHourHoliday;
use App\Models\Destinations;
use App\Models\Voicemails;
use App\Services\CallRoutingOptionsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class CallRoutingOptionsServiceTest extends TestCase
{
    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePath = sys_get_temp_dir().'/fspbx-call-routing-'.bin2hex(random_bytes(8)).'.sqlite';
        touch($this->databasePath);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->databasePath,
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        if (isset($this->databasePath) && is_file($this->databasePath)) {
            unlink($this->databasePath);
        }

        parent::tearDown();
    }

    public function test_team_voicemail_label_is_preserved_when_reopening_a_ring_group(): void
    {
        $domainUuid = (string) Str::uuid();
        $voicemailUuid = $this->insertVoicemail($domainUuid, '9100', 'Sales');
        $service = new CallRoutingOptionsService($domainUuid);

        request()->merge(['category' => 'voicemails']);
        $options = $service->getOptions();
        $savedOption = $service->reverseEngineerRingGroupExitAction(
            'transfer *999100 XML account.example.test'
        );

        $this->assertSame('9100 - Team voicemail (Sales)', $options[0]['name']);
        $this->assertSame($options[0]['name'], $savedOption['name']);
        $this->assertSame($voicemailUuid, $savedOption['option']);
    }

    public function test_extension_voicemail_label_is_preserved_when_reopening_a_ring_group(): void
    {
        $domainUuid = (string) Str::uuid();
        $extensionUuid = (string) Str::uuid();

        DB::table('v_extensions')->insert([
            'extension_uuid' => $extensionUuid,
            'domain_uuid' => $domainUuid,
            'extension' => '100',
            'effective_caller_id_name' => 'David Duck',
        ]);

        $this->insertVoicemail($domainUuid, '100', 'David Duck');
        $service = new CallRoutingOptionsService($domainUuid);

        request()->merge(['category' => 'voicemails']);
        $options = $service->getOptions();
        $savedOption = $service->reverseEngineerRingGroupExitAction(
            'transfer *99100 XML account.example.test'
        );

        $this->assertSame('100 - David Duck', $options[0]['name']);
        $this->assertSame($options[0]['name'], $savedOption['name']);
    }

    /** @dataProvider holidayVoicemailNames */
    public function test_holidays_and_phone_numbers_share_tenant_scoped_voicemail_summaries(?string $localName, string $description, string $expectedName): void
    {
        $domainUuid = (string) Str::uuid();
        $foreignDomain = (string) Str::uuid();
        // Insert the colliding foreign extension first, reproducing the original label bug.
        DB::table('v_extensions')->insert([
            'extension_uuid' => (string) Str::uuid(), 'domain_uuid' => $foreignDomain,
            'extension' => '300', 'effective_caller_id_name' => 'Bar',
        ]);
        if ($localName !== null) {
            DB::table('v_extensions')->insert([
                'extension_uuid' => (string) Str::uuid(), 'domain_uuid' => $domainUuid,
                'extension' => '300', 'effective_caller_id_name' => $localName,
            ]);
        }
        $voicemailUuid = $this->insertVoicemail($domainUuid, '300', $description);
        $this->insertVoicemail($foreignDomain, '300', 'Foreign mailbox');
        // Record ownership, rather than the current session, determines the label.
        session(['domain_uuid' => $foreignDomain]);

        $holiday = new BusinessHourHoliday([
            'holiday_type' => 'recurring_pattern', 'description' => 'Thanksgiving',
            'action' => 'voicemails', 'target_type' => Voicemails::class, 'target_id' => $voicemailUuid,
        ]);
        $holiday->setRelation('businessHour', new BusinessHour(['domain_uuid' => $domainUuid]));
        $phoneNumber = new Destinations([
            'domain_uuid' => $domainUuid,
            'destination_actions' => json_encode([[
                'destination_app' => 'transfer', 'destination_data' => '*99300 XML account.example.test',
            ]]),
        ]);

        $expected = ['name' => $expectedName, 'type' => 'Voicemail', 'invalid' => false];
        $response = (new BusinessHourHolidayResource($holiday))->resolve();
        $this->assertSame($expected, $response['routing_summary']);
        $this->assertSame([$expected], $phoneNumber->routingSummary());
        // Do not serialize the broad voicemail-to-extension relation into the API response.
        $this->assertArrayNotHasKey('target', $response);

        request()->merge(['category' => 'voicemails']);
        $options = (new CallRoutingOptionsService($domainUuid))->getOptions();
        $this->assertCount(1, $options);
        $this->assertSame($voicemailUuid, $options[0]['value']);
        $this->assertSame($expectedName, $options[0]['name']);
    }

    public static function holidayVoicemailNames(): array
    {
        return [
            'extension mailbox' => ['Administration', '', '300 - Administration'],
            'unnamed extension' => ['', '', '300'],
            'team mailbox' => [null, 'Sales', '300 - Team voicemail (Sales)'],
            'unnamed team mailbox' => [null, '', '300 - Team voicemail'],
        ];
    }

    public function test_phone_number_routing_options_skip_entries_without_an_application(): void
    {
        $domainUuid = (string) Str::uuid();
        $voicemailUuid = $this->insertVoicemail($domainUuid, '300', 'Sales');
        $phoneNumber = new Destinations([
            'domain_uuid' => $domainUuid,
            'destination_actions' => json_encode([
                ['destination_app' => 'hangup'],
                [],
                ['destination_data' => 'unused'],
                ['destination_app' => 'transfer', 'destination_data' => '*99300 XML account.example.test'],
            ]),
        ]);

        $this->assertSame([
            ['type' => 'hangup'],
            ['type' => 'voicemails', 'extension' => '300', 'option' => $voicemailUuid, 'name' => '300 - Team voicemail (Sales)'],
        ], $phoneNumber->routing_options);
    }

    public function test_holiday_summary_rejects_missing_and_foreign_targets(): void
    {
        $domainUuid = (string) Str::uuid();
        $foreignVoicemail = $this->insertVoicemail((string) Str::uuid(), '300', 'Foreign mailbox');

        foreach ([$foreignVoicemail, (string) Str::uuid(), null] as $targetId) {
            $holiday = new BusinessHourHoliday(['action' => 'voicemails', 'target_id' => $targetId]);
            $holiday->setRelation('businessHour', new BusinessHour(['domain_uuid' => $domainUuid]));
            $this->assertSame(['name' => null, 'type' => null, 'invalid' => true], $holiday->routingSummary());
        }
    }

    public function test_target_free_holiday_summaries_use_shared_type_labels(): void
    {
        $service = new CallRoutingOptionsService((string) Str::uuid());
        foreach (['hangup' => 'Hang up', 'check_voicemail' => 'Check Voicemail', 'company_directory' => 'Company Directory'] as $action => $label) {
            $this->assertSame(['name' => null, 'type' => $label, 'invalid' => false], $service->summarizeTarget($action, null));
        }
        $this->assertSame(['name' => null, 'type' => null, 'invalid' => true], $service->summarizeTarget('unknown', null));
        $this->assertSame(
            $service->summarizeTarget('hangup', null),
            $service->summarizeAction(['destination_app' => 'hangup', 'destination_data' => ''])
        );
    }

    public function test_holiday_list_rejects_another_accounts_business_hours(): void
    {
        Schema::create('business_hours', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->uuid('domain_uuid');
        });
        $businessHourUuid = (string) Str::uuid();
        DB::table('business_hours')->insert([
            'uuid' => $businessHourUuid, 'domain_uuid' => (string) Str::uuid(),
        ]);
        session([
            'domain_uuid' => (string) Str::uuid(),
            'permissions' => [(object) ['permission_name' => 'business_hours_holidays_list_view']],
        ]);
        request()->merge(['uuid' => $businessHourUuid]);

        $this->expectException(ModelNotFoundException::class);
        (new HolidayHoursController)->index(app(IndexHolidayHourRequest::class));
    }

    public function test_exact_dialplan_number_is_preferred_over_one_prefixed_number(): void
    {
        $domainUuid = (string) Str::uuid();
        $laughlinQueueUuid = (string) Str::uuid();
        $lakeElsinoreQueueUuid = (string) Str::uuid();

        DB::table('v_dialplans')->insert([
            [
                'dialplan_uuid' => (string) Str::uuid(),
                'domain_uuid' => $domainUuid,
                'dialplan_name' => 'Lake Elsinore Clinic Queue',
                'dialplan_number' => '1600',
                'dialplan_xml' => '<action application="set" data="call_center_queue_uuid='.$lakeElsinoreQueueUuid.'"/>',
                'dialplan_order' => 230,
                'dialplan_enabled' => 'true',
            ],
            [
                'dialplan_uuid' => (string) Str::uuid(),
                'domain_uuid' => $domainUuid,
                'dialplan_name' => 'Laughlin Queue',
                'dialplan_number' => '600',
                'dialplan_xml' => '<action application="set" data="call_center_queue_uuid='.$laughlinQueueUuid.'"/>',
                'dialplan_order' => 230,
                'dialplan_enabled' => 'true',
            ],
        ]);

        $savedOption = (new CallRoutingOptionsService($domainUuid))
            ->reverseEngineerIVROption('transfer 600 XML account.example.test');

        $this->assertSame('contact_centers', $savedOption['type']);
        $this->assertSame($laughlinQueueUuid, $savedOption['option']);
        $this->assertSame('Laughlin Queue', $savedOption['name']);
    }

    public function test_ring_group_timeout_prefers_exact_dialplan_number(): void
    {
        $domainUuid = (string) Str::uuid();
        $laughlinQueueUuid = (string) Str::uuid();

        DB::table('v_dialplans')->insert([
            [
                'dialplan_uuid' => (string) Str::uuid(),
                'domain_uuid' => $domainUuid,
                'dialplan_name' => 'Lake Elsinore Clinic Queue',
                'dialplan_number' => '1600',
                'dialplan_xml' => '<action application="set" data="call_center_queue_uuid='.(string) Str::uuid().'"/>',
                'dialplan_order' => 230,
                'dialplan_enabled' => 'true',
            ],
            [
                'dialplan_uuid' => (string) Str::uuid(),
                'domain_uuid' => $domainUuid,
                'dialplan_name' => 'Laughlin Queue',
                'dialplan_number' => '600',
                'dialplan_xml' => '<action application="set" data="call_center_queue_uuid='.$laughlinQueueUuid.'"/>',
                'dialplan_order' => 230,
                'dialplan_enabled' => 'true',
            ],
        ]);

        $timeoutOption = (new CallRoutingOptionsService($domainUuid))
            ->reverseEngineerRingGroupExitAction('transfer 600 XML account.example.test');

        $this->assertSame('contact_centers', $timeoutOption['type']);
        $this->assertSame($laughlinQueueUuid, $timeoutOption['option']);
        $this->assertSame('Laughlin Queue', $timeoutOption['name']);
    }

    public function test_prefixed_dialplan_number_is_not_used_for_a_short_destination(): void
    {
        $domainUuid = (string) Str::uuid();

        DB::table('v_dialplans')->insert([
            'dialplan_uuid' => (string) Str::uuid(),
            'domain_uuid' => $domainUuid,
            'dialplan_name' => 'Lake Elsinore Clinic Queue',
            'dialplan_number' => '1600',
            'dialplan_xml' => '<action application="set" data="call_center_queue_uuid='.(string) Str::uuid().'"/>',
            'dialplan_order' => 230,
            'dialplan_enabled' => 'true',
        ]);

        $savedOption = (new CallRoutingOptionsService($domainUuid))
            ->reverseEngineerRingGroupExitAction('transfer 600 XML account.example.test');
        $forwardOption = (new CallRoutingOptionsService($domainUuid))
            ->reverseEngineerForwardAction('600');

        $this->assertNull($savedOption['type']);
        $this->assertNull($savedOption['option']);
        $this->assertNull($savedOption['name']);
        $this->assertSame('external', $forwardOption['type']);
        $this->assertSame('600', $forwardOption['extension']);
    }

    private function insertVoicemail(string $domainUuid, string $voicemailId, string $description): string
    {
        $uuid = (string) Str::uuid();

        DB::table('v_voicemails')->insert([
            'voicemail_uuid' => $uuid,
            'domain_uuid' => $domainUuid,
            'voicemail_id' => $voicemailId,
            'voicemail_description' => $description,
        ]);

        return $uuid;
    }

    public function test_ai_selector_still_requires_enabled_synced_agents_in_the_current_account(): void
    {
        Schema::create('ai_agents', function (Blueprint $table) {
            $table->uuid('ai_agent_uuid')->primary();
            $table->uuid('domain_uuid');
            $table->string('extension');
            $table->string('name');
            $table->boolean('enabled');
            $table->string('provisioning_status');
        });
        foreach ([
            ['domain' => RoutingDestinations::DOMAIN, 'enabled' => true, 'status' => 'synced'],
            ['domain' => RoutingDestinations::DOMAIN, 'enabled' => false, 'status' => 'synced'],
            ['domain' => RoutingDestinations::DOMAIN, 'enabled' => true, 'status' => 'pending'],
            ['domain' => RoutingDestinations::TARGET, 'enabled' => true, 'status' => 'synced'],
        ] as $index => $row) {
            DB::table('ai_agents')->insert([
                'ai_agent_uuid' => (string) Str::uuid(), 'domain_uuid' => $row['domain'],
                'extension' => '600'.$index, 'name' => 'Agent', 'enabled' => $row['enabled'], 'provisioning_status' => $row['status'],
            ]);
        }
        request()->merge(['category' => 'ai_agents']);
        $options = (new CallRoutingOptionsService(RoutingDestinations::DOMAIN))->getOptions();
        $this->assertCount(1, $options);
        $this->assertSame('6000', $options[0]['extension']);
        $this->assertSame('6000 - Agent', $options[0]['name']);
    }

    public function test_bridge_selector_preserves_uuid_values_labels_and_availability(): void
    {
        Schema::create('v_bridges', function (Blueprint $table) {
            $table->uuid('bridge_uuid')->primary();
            $table->uuid('domain_uuid');
            $table->string('bridge_name')->nullable();
            $table->string('bridge_destination')->nullable();
            $table->string('bridge_enabled');
        });
        foreach ([
            ['domain' => RoutingDestinations::DOMAIN, 'enabled' => 'true', 'destination' => 'sofia/gateway/test/100'],
            ['domain' => RoutingDestinations::DOMAIN, 'enabled' => 'false', 'destination' => 'disabled'],
            ['domain' => RoutingDestinations::DOMAIN, 'enabled' => 'true', 'destination' => ''],
            ['domain' => RoutingDestinations::TARGET, 'enabled' => 'true', 'destination' => 'foreign'],
        ] as $index => $row) {
            DB::table('v_bridges')->insert([
                'bridge_uuid' => $index === 0 ? RoutingDestinations::TARGET : (string) Str::uuid(),
                'domain_uuid' => $row['domain'], 'bridge_name' => null,
                'bridge_enabled' => $row['enabled'], 'bridge_destination' => $row['destination'],
            ]);
        }
        request()->merge(['category' => 'bridges']);
        $this->assertSame([[
            'value' => RoutingDestinations::TARGET, 'extension' => RoutingDestinations::TARGET,
            'name' => 'sofia/gateway/test/100', 'bridge_uuid' => RoutingDestinations::TARGET,
        ]], (new CallRoutingOptionsService(RoutingDestinations::DOMAIN))->getOptions());
    }

    public function test_custom_dialplan_eligibility_and_saved_transfers(): void
    {
        $service = new CallRoutingOptionsService(RoutingDestinations::DOMAIN);
        $number = '*9301#';
        $global = $this->insertDialplan($number, ['domain_uuid' => null, 'dialplan_order' => 1]);
        $custom = $this->insertDialplan($number, [
            'dialplan_context' => 'public', 'dialplan_xml' => '<condition hour="9-17"/>', 'dialplan_order' => 300,
        ]);
        $private = $this->insertDialplan('9302', ['dialplan_context' => 'custom-context', 'dialplan_xml' => '<action data="ring_group_uuid='.RoutingDestinations::TARGET.'"/>']);
        $schedule = $this->insertDialplan('9303', ['dialplan_destination' => 'false', 'dialplan_xml' => '<condition hour="9-17"/>']);
        $excluded = [
            $schedule,
            $global,
            $this->insertDialplan('9304', ['dialplan_enabled' => 'false']),
            $this->insertDialplan('9305', ['domain_uuid' => RoutingDestinations::TARGET]),
            $this->insertDialplan(''),
            $this->insertDialplan(null),
        ];

        request()->merge(['category' => 'custom_dialplans']);
        $options = $service->getOptions();
        $this->assertSame([$custom, $private], array_column($options, 'value'));
        foreach ($excluded as $uuid) {
            $this->assertNull($service->findTarget('custom_dialplans', $uuid));
        }
        $this->assertTrue($service->targetMatchesDestination('custom_dialplans', $custom, $number));
        $this->assertFalse($service->targetMatchesDestination('custom_dialplans', $private, $number));
        $target = $service->findTarget('custom_dialplans', $custom);
        $action = $service->actionForTarget('custom_dialplans', $target, 'example.test');
        $this->assertSame(['destination_app' => 'transfer', 'destination_data' => '*9301# XML example.test'], $action);
        $expected = ['type' => 'custom_dialplans', 'extension' => $number, 'option' => $custom, 'name' => $options[0]['name']];
        $this->assertSame($expected, $service->reverseEngineerDestinationActions(json_encode([$action]))[0]);
        $this->assertSame($expected, $service->reverseEngineerForwardAction($number));
        $this->assertSame($private, $service->reverseEngineerIVROption('transfer 9302 XML example.test')['option']);
        $this->assertSame('time_conditions', $service->reverseEngineerIVROption('transfer 9303 XML example.test')['type']);
        $this->insertDialplan('9306', ['app_uuid' => '4b821450-926b-175a-af93-a03c441818b1', 'dialplan_xml' => '<condition hour="9-17"/>']);
        $this->assertSame('time_conditions', $service->reverseEngineerIVROption('transfer 9306 XML example.test')['type']);

        $target->dialplan_destination = 'false';
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->actionForTarget('custom_dialplans', $target, 'example.test');
    }

    public function test_phone_number_api_validates_and_preserves_routing_targets_for_create_and_update(): void
    {
        $this->insertDialplan('*9301#');
        $this->insertDialplan('9401', ['dialplan_enabled' => 'false']);
        $this->insertDialplan('9402', ['dialplan_destination' => 'false']);
        $this->insertDialplan('9403', ['domain_uuid' => RoutingDestinations::TARGET]);
        $route = $this->apiDomainRoute();
        session(['domain_uuid' => RoutingDestinations::TARGET]);

        $options = [];
        foreach (RoutingDestinations::cases() as $type => [, , $value]) {
            $options[] = ['type' => $type, 'extension' => $value];
        }
        foreach ([StorePhoneNumberRequest::class, UpdatePhoneNumberRequest::class] as $class) {
            $request = new $class(['routing_options' => $options]);
            $request->setRouteResolver(fn () => $route);
            $request->prepareForValidation();
            $this->assertSame($options, $request->input('routing_options'));
            $rules = array_filter($request->rules(), fn ($key) => str_starts_with($key, 'routing_options'), ARRAY_FILTER_USE_KEY);
            $validator = Validator::make($request->all(), $rules);
            $this->assertTrue($validator->passes(), $validator->errors()->toJson());

            foreach (['9401', '9402', '9403', '9499', '', null, ['*9301#']] as $invalid) {
                $request->merge(['routing_options' => [['type' => 'custom_dialplans', 'extension' => $invalid]]]);
                $this->assertTrue(Validator::make($request->all(), $rules)->errors()->has('routing_options.0.extension'));
            }
            $request->merge(['routing_options' => [['type' => 'custom_dialplans']]]);
            $this->assertTrue(Validator::make($request->all(), $rules)->errors()->has('routing_options.0.extension'));
        }
    }

    public function test_ring_group_api_accepts_each_routing_type_and_checks_custom_dialplans_in_the_route_account(): void
    {
        $this->insertDialplan('*9301#');
        $this->insertDialplan('9403', ['domain_uuid' => RoutingDestinations::TARGET]);
        session(['domain_uuid' => RoutingDestinations::TARGET]);
        $route = $this->apiDomainRoute();
        foreach ([StoreRingGroupRequest::class, UpdateRingGroupRequest::class] as $class) {
            foreach (RoutingDestinations::cases() as $type => [, , $value]) {
                $request = new $class(['timeout_action' => $type, 'timeout_target' => $value]);
                $request->setRouteResolver(fn () => $route);
                $rules = array_intersect_key($request->rules(), array_flip(['timeout_action', 'timeout_target']));
                $validator = Validator::make($request->all(), $rules);
                $this->assertTrue($validator->passes(), $validator->errors()->toJson());
            }
            $request = new $class(['timeout_action' => 'custom_dialplans', 'timeout_target' => '9403',
                'ring_group_forward_enabled' => true, 'forward_action' => 'custom_dialplans', 'forward_target' => '9403']);
            $request->setRouteResolver(fn () => $route);
            $rules = array_intersect_key($request->rules(), array_flip(['timeout_target', 'forward_target']));
            $this->assertSame(['timeout_target', 'forward_target'], Validator::make($request->all(), $rules)->errors()->keys());
            $request->merge(['timeout_target' => '*9301#', 'forward_target' => '*9301#']);
            $this->assertTrue(Validator::make($request->all(), $rules)->passes());
        }
    }

    public function test_dynamic_routes_validate_custom_selections_before_saving(): void
    {
        session(['domain_uuid' => RoutingDestinations::DOMAIN]);
        $this->insertDialplan('9400');
        $this->insertDialplan('9500', ['dialplan_destination' => 'false']);
        $request = new StoreDynamicRouteRequest(['default_destination_type' => 'custom_dialplans',
            'default_destination_target' => ['extension' => '9500'],
            'rules' => [['destination_type' => 'custom_dialplans', 'destination_target' => '9500']]]);
        $validator = Validator::make([], []);
        $request->withValidator($validator);
        $this->assertSame(['default_destination_target', 'rules.0.destination_target'], $validator->errors()->keys());
        $request->merge(['default_destination_target' => ['extension' => '9400'],
            'rules' => [['destination_type' => 'custom_dialplans', 'destination_target' => '9400']]]);
        $validator = Validator::make([], []);
        $request->withValidator($validator);
        $this->assertTrue($validator->passes());
    }

    private function apiDomainRoute(): Route
    {
        $route = new Route('POST', 'domains/{domain_uuid}', fn () => null);
        return $route->bind(\Illuminate\Http\Request::create('domains/'.RoutingDestinations::DOMAIN, 'POST'));
    }

    private function insertDialplan(?string $number, array $attributes = []): string
    {
        $uuid = (string) Str::uuid();
        DB::table('v_dialplans')->insert($attributes + [
            'dialplan_uuid' => $uuid, 'domain_uuid' => RoutingDestinations::DOMAIN,
            'dialplan_name' => 'Test route', 'dialplan_number' => $number,
            'dialplan_context' => 'example.test', 'dialplan_enabled' => 'true', 'dialplan_destination' => 'true',
        ]);

        return $uuid;
    }

    public function test_dynamic_route_selector_excludes_disabled_and_foreign_routes(): void
    {
        Schema::create('dynamic_routes', function (Blueprint $table) {
            $table->uuid('dynamic_route_uuid')->primary();
            $table->uuid('domain_uuid');
            $table->string('extension');
            $table->string('name');
            $table->boolean('enabled');
        });
        foreach ([[RoutingDestinations::DOMAIN, true], [RoutingDestinations::DOMAIN, false], [RoutingDestinations::TARGET, true]] as $index => [$domain, $enabled]) {
            DB::table('dynamic_routes')->insert([
                'dynamic_route_uuid' => (string) Str::uuid(), 'domain_uuid' => $domain,
                'extension' => '950'.$index, 'name' => 'DID routing', 'enabled' => $enabled,
            ]);
        }
        request()->merge(['category' => 'dynamic_routes']);
        $options = (new CallRoutingOptionsService(RoutingDestinations::DOMAIN))->getOptions();
        $this->assertCount(1, $options);
        $this->assertSame('9500', $options[0]['extension']);
    }

    private function createSchema(): void
    {
        Schema::create('v_dialplans', function (Blueprint $table) {
            $table->string('dialplan_uuid')->primary();
            $table->string('domain_uuid')->nullable();
            $table->string('dialplan_name')->nullable();
            $table->string('dialplan_number')->nullable();
            $table->string('dialplan_context')->nullable();
            $table->text('dialplan_xml')->nullable();
            $table->integer('dialplan_order')->nullable();
            $table->string('dialplan_enabled')->nullable();
            $table->string('dialplan_destination')->nullable();
            $table->string('app_uuid')->nullable();
        });

        Schema::create('v_extensions', function (Blueprint $table) {
            $table->string('extension_uuid')->primary();
            $table->string('domain_uuid');
            $table->string('extension');
            $table->string('effective_caller_id_name')->nullable();
        });

        Schema::create('extension_advanced_settings', function (Blueprint $table) {
            $table->string('setting_uuid')->primary();
            $table->string('extension_uuid');
            $table->boolean('suspended')->default(false);
        });

        Schema::create('v_voicemails', function (Blueprint $table) {
            $table->string('voicemail_uuid')->primary();
            $table->string('domain_uuid');
            $table->string('voicemail_id');
            $table->string('voicemail_description')->nullable();
        });
    }
}
