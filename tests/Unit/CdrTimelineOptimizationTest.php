<?php

namespace Tests\Unit;

use App\Http\Controllers\CdrsController;
use App\Models\CDR;
use App\Services\CdrDataService;
use App\Services\PhoneNumberService;
use Illuminate\Config\Repository;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\{DB, Facade, Schema};
use Illuminate\Translation\{ArrayLoader, Translator};
use PHPUnit\Framework\TestCase;

class CdrTimelineOptimizationTest extends TestCase
{
    private const DOMAIN = '11111111-1111-4111-8111-111111111111';
    private const OTHER_DOMAIN = '22222222-2222-4222-8222-222222222222';
    private const ATTEMPT = '33333333-3333-4333-8333-333333333333';
    private $previousResolver;

    protected function setUp(): void
    {
        $this->previousResolver = Model::getConnectionResolver();
        $app = new Application(dirname(__DIR__, 2));
        $app->instance('config', new Repository());
        $app->instance('translator', new Translator(new ArrayLoader(), 'en'));
        $app->instance(PhoneNumberService::class, new class extends PhoneNumberService {
            public function countryCodeForDomain(?string $domainUuid = null): string
            {
                return 'US';
            }
        });
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $db = new Manager($app);
        $db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $db->bootEloquent();
        $manager = $db->getDatabaseManager();
        $app->instance('db', $manager);
        $app->bind('db.schema', fn () => $manager->connection()->getSchemaBuilder());
        Schema::create('v_xml_cdr', function (Blueprint $table) {
            $table->string('xml_cdr_uuid')->primary();
            foreach (['domain_uuid', 'cc_callback_attempt_uuid', 'cc_callback_role', 'destination_number',
                'caller_destination', 'status', 'direction', 'sip_hangup_disposition', 'hangup_cause',
                'cc_member_session_uuid', 'originating_leg_uuid', 'call_center_queue_uuid', 'extension_uuid',
                'sip_call_id', 'record_path', 'record_name', 'caller_id_name', 'caller_id_number',
                'missed_call', 'voicemail_message', 'hangup_cause_q850', 'cc_cancel_reason', 'cc_cause', 'cc_side', 'cc_agent_bridged'] as $field) {
                $table->string($field)->nullable();
            }
            foreach (['start_epoch', 'answer_epoch', 'end_epoch', 'duration', 'billsec', 'waitsec'] as $field) {
                $table->integer($field)->nullable();
            }
            $table->text('call_flow')->nullable();
            $table->text('json')->nullable();
            $table->text('xml')->nullable();
            $table->dateTime('start_stamp')->nullable();
        });
        Schema::create('v_extensions', function (Blueprint $table) {
            $table->string('extension_uuid')->nullable();
            $table->string('description')->nullable();
            $table->string('domain_uuid');
            $table->string('extension');
            $table->string('effective_caller_id_name');
        });
        Schema::create('archive_recording', function (Blueprint $table) {
            $table->string('xml_cdr_uuid');
            $table->string('object_key');
        });
        $app->instance('session', new Store('testing', new ArraySessionHandler(120)));
        Schema::create('v_dialplans', function (Blueprint $table) {
            foreach (['dialplan_uuid', 'domain_uuid', 'dialplan_context', 'dialplan_number', 'dialplan_name',
                'dialplan_xml', 'dialplan_description', 'dialplan_enabled', 'dialplan_order', 'dialplan_destination', 'app_uuid'] as $key) {
                $table->string($key)->nullable();
            }
        });
        // Do not provide advanced settings: name lookup must not load them.
        foreach (['basic_dialer_campaign_attempts', 'outbound_faxes'] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->string('call_uuid'));
        }
        DB::table('v_extensions')->insert([
            ['domain_uuid' => self::DOMAIN, 'extension' => '100', 'effective_caller_id_name' => 'David Duck'],
            ['domain_uuid' => self::OTHER_DOMAIN, 'extension' => '100', 'effective_caller_id_name' => 'Other account'],
        ]);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        if ($this->previousResolver) {
            Model::setConnectionResolver($this->previousResolver);
        } else {
            Model::unsetConnectionResolver();
        }
        parent::tearDown();
    }

    public function test_name_lookup_query_count_is_constant_for_distinct_and_repeated_steps(): void
    {
        foreach ([1, 10, 50] as $count) {
            $profiles = [];
            for ($i = 0; $i < $count; $i++) {
                $profiles[] = $this->profile($i % 2 ? (string) (200 + $i) : '100', 1000 + $i, 1005 + $i);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr($profiles));
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertCount($count, $steps);
            $this->assertCount(3, $queries);
            $this->assertSame('David Duck', $steps[0]['dialplan_name']);
            $this->assertStringNotContainsString('select *', implode(' ', array_column($queries, 'query')));
        }
    }

    public function test_related_query_deduplicates_channels_and_preserves_transfers_and_account_time_bounds(): void
    {
        $root = $this->cdr([$this->profile('9400')], ['call_center_queue_uuid' => self::ATTEMPT]);
        $child = $this->cdr([$this->profile('100', 1005, 1010), $this->profile('101', 1010, 1015)], [
            'xml_cdr_uuid' => self::ATTEMPT, 'start_epoch' => 1005,
            'cc_member_session_uuid' => $root->getKey(), 'originating_leg_uuid' => $root->getKey(),
        ]);
        DB::table('v_xml_cdr')->insert($child->getAttributes());
        DB::table('v_xml_cdr')->insert(array_replace($child->getAttributes(), ['xml_cdr_uuid' => self::OTHER_DOMAIN, 'domain_uuid' => self::OTHER_DOMAIN]));
        DB::table('v_xml_cdr')->insert(array_replace($child->getAttributes(), ['xml_cdr_uuid' => self::DOMAIN, 'start_epoch' => 10000]));
        $timeline = (new CdrDataService())->buildCallTimeline($root);
        $this->assertSame([], $timeline['timing'], 'A related leg ending with the parent must not extend its duration.');
        $steps = $timeline['steps'];
        $this->assertSame(['9400', '100', '101'], $steps->pluck('destination_number')->all());
        $this->assertSame([10, 5, 5], $steps->pluck('duration_seconds')->all());
    }

    public function test_call_details_include_park_and_retrieval_after_the_original_leg_ends(): void
    {
        $extension = $this->profile('101', 1000, 1015);
        $extension['times']['bridged_time'] = 1003000000;
        $root = $this->cdr([$extension], [
            'direction' => 'local', 'answer_epoch' => 1003, 'end_epoch' => 1015,
            'duration' => 15, 'billsec' => 12, 'sip_hangup_disposition' => 'send_bye',
        ]);
        $related = $this->cdr([$extension, $this->profile('park+*5901', 1015, 1034), $this->profile('100', 1034, 1049)], [
            'xml_cdr_uuid' => self::ATTEMPT, 'originating_leg_uuid' => $root->getKey(), 'answer_epoch' => 1003,
            'end_epoch' => 1049, 'duration' => 49, 'billsec' => 46, 'sip_hangup_disposition' => 'recv_bye',
            'hangup_cause' => 'NORMAL_CLEARING', 'hangup_cause_q850' => '16',
        ]);
        DB::table('v_xml_cdr')->insert($root->getAttributes());
        DB::table('v_xml_cdr')->insert($related->getAttributes());

        session()->put('domain_uuid', self::DOMAIN);
        app()->instance('request', Request::create('/call-detail-records/item-options', 'POST', ['item_uuid' => $root->getKey()]));
        $item = (new CdrsController(new CdrDataService()))->getItemOptions()['item'];

        $this->assertSame(['00:00', '00:00', '00:15', '00:34'], $item->call_flow->pluck('time_line')->all());
        $this->assertSame(49, $item->duration);
        $this->assertSame(1049, $item->end_epoch);
        $this->assertSame(1003, $item->answer_epoch);
        $this->assertSame(46, $item->billsec);
        $this->assertSame('NORMAL_CLEARING', $item->hangup_cause);
        $this->assertNull($item->call_disposition);
        $this->assertSame(15, CDR::whereKey($root->getKey())->value('duration'));
    }

    public function test_external_outbound_identity_survives_missing_configuration_without_type_queries(): void
    {
        DB::enableQueryLog();
        $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('12125550100')], ['direction' => 'outbound']));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(3, $queries);
        $this->assertSame('outbound_call', $steps[0]['dialplan_app_type']);
        $this->assertSame('Outbound Call', $steps[0]['dialplan_app']);
    }

    public function test_unrecognized_dialplan_still_produces_a_visible_extension_step(): void
    {
        $this->dialplan('100', '<action application="bridge" data="user/100"/>');
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('100')]))->first();
        $this->assertSame('extension', $step['dialplan_app_type']);
        $this->assertSame('David Duck', $step['dialplan_name']);
    }

    public function test_only_identifiable_account_destinations_receive_the_custom_dialplan_label(): void
    {
        $marked = ['dialplan_destination' => 'true'];
        $this->dialplan('8899', '', self::DOMAIN, 'Custom_Dialplan_Test', $marked);
        $this->dialplan('8900', '', overrides: ['dialplan_destination' => 'false']);
        $this->dialplan('8901', '', self::OTHER_DOMAIN, overrides: $marked);
        $this->dialplan('8902', '', null, overrides: $marked);
        $this->dialplan('8903', '', overrides: $marked + ['dialplan_enabled' => 'false']);
        $this->dialplan('8904', '', overrides: $marked + ['dialplan_context' => 'public']);
        $this->dialplan('8905', '', overrides: $marked);
        $this->dialplan('8905', '');
        $this->dialplan('+12125550100', '', overrides: $marked);
        $this->dialplan('9150', 'ivr_menu_uuid='.self::ATTEMPT, overrides: $marked);

        $numbers = ['8899', '8900', '8901', '8902', '8903', '8904', '8905', '8906', '12125550100', '9150'];
        $profiles = array_map(fn ($index, $number) => $this->profile($number, 1000 + $index), array_keys($numbers), $numbers);
        $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr($profiles))->keyBy('destination_number');

        $this->assertSame('Custom Dialplan', $steps['8899']['dialplan_app']);
        $this->assertSame('Custom_Dialplan_Test', $steps['8899']['dialplan_name']);
        $this->assertSame('Auto Receptionist', $steps['9150']['dialplan_app']);
        foreach (['8900', '8901', '8902', '8903', '8904', '8905', '8906', '12125550100'] as $number) {
            $this->assertSame('Misc. Destination', $steps[$number]['dialplan_app'], $number);
        }
    }

    public function test_dialplan_and_extension_names_cannot_come_from_another_account(): void
    {
        $this->dialplan('100', 'call_center_queue_uuid='.self::ATTEMPT, self::OTHER_DOMAIN);
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('100')]))->first();
        $this->assertSame('extension', $step['dialplan_app_type']);
        $this->assertSame('David Duck', $step['dialplan_name']);
    }

    public function test_account_dialplan_takes_precedence_over_global_alias(): void
    {
        $this->dialplan('+12125550100', 'call_flow_uuid='.self::DOMAIN, null, 'Global');
        $this->dialplan('12125550100', 'call_flow_uuid='.self::ATTEMPT, self::DOMAIN, 'Account');
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('12125550100')]))->first();
        $this->assertSame('Account', $step['dialplan_name']);
        $this->assertSame('call_flow', $step['dialplan_app_type']);
    }

    public function test_saved_route_identity_survives_reconfigured_or_deleted_dialplan(): void
    {
        $this->dialplan('9400', 'ring_group_uuid='.self::OTHER_DOMAIN, self::DOMAIN, 'Replacement');
        $profile = $this->profile('9400');
        $profile['extension']['application'] = $this->application('call_center_queue_uuid='.self::ATTEMPT);
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$profile]))->first();
        $this->assertSame('contact_center_queue', $step['dialplan_app_type']);
        $this->assertSame('9400', $step['dialplan_name']);
        DB::table('v_dialplans')->delete();
        $this->assertSame($step, (new CdrDataService())->buildCallFlowSummary($this->cdr([$profile]))->first());
    }

    public function test_country_specific_national_number_resolves_an_international_dialplan(): void
    {
        app()->instance(PhoneNumberService::class, new class extends PhoneNumberService {
            public function countryCodeForDomain(?string $domainUuid = null): string
            {
                return 'GB';
            }
        });
        $this->dialplan('+442079460958', 'call_flow_uuid='.self::ATTEMPT, self::DOMAIN, 'London');
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('02079460958')]))->first();
        $this->assertSame('London', $step['dialplan_name']);
        $this->assertSame('call_flow', $step['dialplan_app_type']);
    }

    public function test_only_the_uniquely_identified_final_queue_gets_the_cdr_outcome(): void
    {
        $first = $this->profile('9400');
        $first['extension']['application'] = $this->application('call_center_queue_uuid='.self::OTHER_DOMAIN);
        $last = $this->profile('9401', 1010, 1020);
        $last['extension']['application'] = $this->application('call_center_queue_uuid='.self::ATTEMPT);
        $cdr = $this->cdr([$first, $last], ['call_center_queue_uuid' => self::ATTEMPT,
            'cc_side' => 'member', 'cc_cause' => 'answered', 'cc_agent_bridged' => 'true']);
        $service = new CdrDataService();
        $this->assertSame(['Unknown', 'Answered'], $service->buildCallFlowSummary($cdr)->pluck('queue_result')->all());
        $cdr->call_flow = json_encode([$last, $last]);
        $this->assertSame(['Unknown', 'Unknown'], $service->buildCallFlowSummary($cdr)->pluck('queue_result')->all());
    }

    public function test_ring_group_is_split_once_even_with_repeated_assignments(): void
    {
        $profile = $this->profile('9400', 1000, 1020);
        $profile['caller_profile']['callee_id_number'] = '100';
        $profile['times']['bridged_time'] = 1005000000;
        $application = $this->application('ring_group_uuid='.self::ATTEMPT);
        $profile['extension']['application'] = [$application, $application];
        $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr([$profile]));
        $this->assertSame(['ring_group', 'extension'], $steps->pluck('dialplan_app_type')->all());
        $this->assertSame(['9400', '100'], $steps->pluck('destination_number')->all());
        $this->assertSame([5, 15], $steps->pluck('duration_seconds')->all());
    }

    public function test_invalid_timestamps_and_malformed_profiles_do_not_invent_durations(): void
    {
        $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr([
            $this->profile('100', 1000, 0), $this->profile('100', 1005, 1001),
            ['caller_profile' => ['destination_number' => '101']], 'invalid',
        ]));
        $this->assertCount(3, $steps);
        $this->assertSame([null, null, null], $steps->pluck('duration_seconds')->all());
        $this->assertSame(['Unknown', 'Unknown', 'Unknown'], $steps->pluck('duration_formatted')->all());
        $this->assertSame('--:--', $steps[2]['time_line']);
    }

    public function test_lookup_maps_do_not_survive_into_another_timeline_request(): void
    {
        $service = new CdrDataService();
        $cdr = $this->cdr([$this->profile('100')]);
        $this->assertSame('David Duck', $service->buildCallFlowSummary($cdr)[0]['dialplan_name']);
        DB::table('v_extensions')->where('domain_uuid', self::DOMAIN)->update(['effective_caller_id_name' => 'New name']);
        $this->assertSame('New name', $service->buildCallFlowSummary($cdr)[0]['dialplan_name']);
    }

    public function test_callback_projection_omits_raw_profiles_but_ordinary_projection_keeps_them(): void
    {
        $cdr = $this->cdr([$this->profile('100')]);
        DB::table('v_xml_cdr')->insert($cdr->getAttributes());
        $service = new CdrDataService();
        $this->assertSame($cdr->call_flow, CDR::query()->select($service->timelineSelectColumns())->first()->call_flow);
        DB::table('v_xml_cdr')->update(['cc_callback_attempt_uuid' => self::ATTEMPT, 'cc_callback_role' => 'agent']);
        $this->assertNull(CDR::query()->select($service->timelineSelectColumns())->first()->call_flow);
        Schema::table('v_xml_cdr', fn (Blueprint $table) => $table->dropColumn(['cc_callback_attempt_uuid', 'cc_callback_role']));
        $this->assertSame($cdr->call_flow, CDR::query()->select($service->timelineSelectColumns())->first()->call_flow);
    }

    public function test_short_extensions_never_match_a_dialplan_with_a_prefixed_one(): void
    {
        $this->dialplan('1100', 'call_center_queue_uuid='.self::ATTEMPT);
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('100')]))->first();
        $this->assertSame('extension', $step['dialplan_app_type']);
        $this->assertSame('David Duck', $step['dialplan_name']);
    }

    public function test_park_voicemail_and_intercept_steps_keep_their_feature_identity(): void
    {
        $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr([
            $this->profile('park+*5901'), $this->profile('*99100'), $this->profile('*97101^100'),
        ]));
        $this->assertSame(['park', 'voicemail', 'call_intercept'], $steps->pluck('dialplan_app_type')->all());
        $this->assertSame(['5901', '100', 'David Duck (100)'], $steps->pluck('dialplan_name')->all());
    }

    public function test_empty_xml_elements_are_normalized_before_building_steps(): void
    {
        $profile = $this->profile('100');
        $profile['caller_profile']['callee_id_number'] = [];
        $profile['caller_profile']['source'] = [];
        $profile['caller_profile']['originator']['originator_caller_profile']['destination_number'] = [];
        $profile['extension']['application'] = ['@attributes' => ['app_name' => 'set', 'app_data' => []]];
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$profile]))->first();
        $this->assertSame('100', $step['destination_number']);
        $this->assertSame('extension', $step['dialplan_app_type']);
    }

    public function test_callback_request_status_and_queue_result_preserve_the_original_agent_outcome(): void
    {
        $profile = $this->profile('9400', 1000, 1038);
        $profile['extension']['application'] = $this->application('call_center_queue_uuid='.self::ATTEMPT);
        $cdr = $this->cdr([$profile], [
            'status' => 'callback_requested', 'missed_call' => true, 'voicemail_message' => false,
            'hangup_cause' => 'NORMAL_CLEARING', 'call_center_queue_uuid' => self::ATTEMPT,
            'cc_cause' => 'cancel', 'cc_cancel_reason' => 'EXIT_WITH_KEY',
            'cc_side' => 'member',
        ]);
        $agent = $this->cdr([$this->profile('100', 1005, 1007)], [
            'xml_cdr_uuid' => self::OTHER_DOMAIN, 'originating_leg_uuid' => $cdr->getKey(),
            'status' => 'cancelled', 'direction' => 'outbound', 'hangup_cause' => 'ORIGINATOR_CANCEL',
        ]);
        DB::table('v_xml_cdr')->insert($agent->getAttributes());
        $service = new CdrDataService();
        $steps = $service->buildCallFlowSummary($cdr);
        $this->assertSame('callback_requested', $cdr->status);
        $this->assertSame('Callback requested', $cdr->cc_result);
        $this->assertSame('Callback requested', $steps[0]['queue_result']);
        $this->assertSame('The call was canceled before it was answered.', $steps[1]['call_disposition']);
        $this->assertSame('Callback requested', $service->buildApiCallFlowData($cdr)[0]->queue_result);
        $cdr->status = 'missed';
        $this->assertSame('queue_exited', $cdr->status);
        $this->assertSame('Exited queue', $cdr->cc_result);
        $this->assertSame('The caller pressed the exit key', $cdr->cc_result_reason);
    }

    /** @dataProvider queueOutcomes */
    public function test_queue_step_uses_the_shared_outcome_and_preserves_its_reason(array $attributes, string $label, string $reason): void
    {
        $profile = $this->profile('9400', 1000, 1038);
        $profile['extension']['application'] = $this->application('call_center_queue_uuid='.self::ATTEMPT);
        $cdr = $this->cdr([$profile], $attributes + [
            'call_center_queue_uuid' => self::ATTEMPT, 'cc_side' => 'member',
            'cc_cause' => 'cancel', 'cc_agent_bridged' => 'false', 'status' => 'missed',
            'hangup_cause' => 'NORMAL_CLEARING', 'missed_call' => true, 'voicemail_message' => false,
        ]);
        $service = new CdrDataService();
        $step = $service->buildCallFlowSummary($cdr)->first();
        $this->assertSame($label, $step['queue_result']);
        $this->assertSame($reason, $step['queue_reason']);
        $api = $service->buildApiCallFlowData($cdr)[0];
        $this->assertSame($label, $api->queue_result);
        $this->assertSame($reason, $api->queue_reason);

        $cdr->call_flow = json_encode([$profile, $profile]);
        foreach ($service->buildCallFlowSummary($cdr) as $visit) {
            $this->assertSame('Unknown', $visit['queue_result']);
            $this->assertNull($visit['queue_reason'], 'Do not apply the final reason to multiple visits.');
        }
    }

    public static function queueOutcomes(): array
    {
        return [
            'exit' => [['cc_cancel_reason' => 'EXIT_WITH_KEY'], 'Exited queue', 'The caller pressed the exit key'],
            'no agents' => [['cc_cancel_reason' => 'NO_AGENT_TIMEOUT'], 'Timed out', 'No-agent timeout'],
            'maximum wait' => [['cc_cancel_reason' => 'TIMEOUT'], 'Timed out', 'Queue timeout reached'],
            'callback deadline' => [['cc_cause' => 'TIMEOUT', 'cc_cancel_reason' => 'EXIT_WITH_KEY'], 'Timed out', 'Queue timeout reached'],
            'caller disconnected' => [['cc_cancel_reason' => 'BREAK_OUT'], 'Abandoned', 'Caller disconnected while waiting'],
            'network disconnect' => [['cc_cancel_reason' => 'BREAK_OUT', 'hangup_cause' => 'NETWORK_OUT_OF_ORDER'], 'Other queue outcome', 'Missing or unclassified queue outcome'],
            'unverified answer' => [['cc_cause' => 'answered'], 'Other queue outcome', 'Unverified queue answer'],
        ];
    }

    public function test_unanswered_extension_and_voicemail_split_at_the_executed_handoff_for_new_and_historical_calls(): void
    {
        $profile = $this->profile('100', 1000, 1070);
        $profile['times']['profile_created_time'] += 400000;
        $profile['times']['answered_time'] = 1025023000;
        $profile['times']['profile_end_time'] += 780000;
        $details = $this->voicemailDetails();
        $details['callflow'] = $profile;
        $details['variables']['end_uepoch'] = $profile['times']['profile_end_time'];
        $cdr = $this->cdr([$profile], ['status' => 'voicemail', 'voicemail_message' => true,
            'answer_epoch' => 1025, 'end_epoch' => 1070, 'duration' => 70]);
        DB::table('v_xml_cdr')->insert($cdr->getAttributes() + ['json' => json_encode($details)]);
        $service = new CdrDataService();
        $steps = $service->buildCallFlowSummary($cdr);
        $this->assertSame(['extension', 'voicemail'], $steps->pluck('dialplan_app_type')->all());
        $this->assertSame(['00:00', '00:25'], $steps->pluck('time_line')->all());
        $this->assertSame([25, 45], $steps->pluck('duration_seconds')->all());
        $this->assertSame('No Answer', $steps[0]['call_disposition']);
        $this->assertSame(0, $steps[0]['answered_time']);
        $this->assertNotEmpty($steps[1]['answered_time']);
        $this->assertSame('100', $steps[1]['dialplan_name']);
        $this->assertTrue($steps[1]['voicemail_message']);
        $this->assertSame(32, $steps[1]['voicemail_message_seconds']);
        $this->assertSame(32, $service->buildApiCallFlowData($cdr)[1]->voicemail_message_seconds);

        // A new import keeps the handoff even if full CDR storage is disabled.
        $cdr->call_flow = json_encode(\App\Services\Cdr\CdrDocument::callFlow($details));
        DB::table('v_xml_cdr')->delete();
        $this->assertSame($steps->all(), $service->buildCallFlowSummary($cdr)->all());
    }

    public function test_a_transfer_to_an_explicit_mailbox_keeps_its_original_answer_and_one_mailbox_step(): void
    {
        $answered = $this->profile('100', 1000, 1020);
        $answered['times']['bridged_time'] = 1003000000;
        $direct = $this->profile('*99200', 1020, 1040);
        $direct['caller_profile']['callee_id_number'] = '200';
        $cdr = $this->cdr([$answered, $direct], ['status' => 'voicemail', 'voicemail_message' => false]);
        $xml = '<cdr><variables><voicemail_action>save</voicemail_action><voicemail_answer_stamp>set</voicemail_answer_stamp>'
            .'<voicemail_id>200</voicemail_id></variables><app_log><application app_name="lua" app_data="app.lua%20voicemail" '
            .'app_stamp="1020020000"/></app_log></cdr>';
        DB::table('v_xml_cdr')->insert($cdr->getAttributes() + ['xml' => $xml]);
        $steps = (new CdrDataService())->buildCallFlowSummary($cdr);
        $this->assertSame(['extension', 'voicemail'], $steps->pluck('dialplan_app_type')->all());
        $this->assertSame(['00:00', '00:20'], $steps->pluck('time_line')->all());
        $this->assertNotEmpty($steps[0]['bridged_time']);
        $this->assertSame('200', $steps[1]['dialplan_name']);
        $this->assertFalse($steps[1]['voicemail_message']);
        $this->assertArrayNotHasKey('voicemail_message_seconds', $steps[1]);
    }

    public function test_voicemail_requires_an_unambiguous_executed_deposit_in_its_own_profile(): void
    {
        $cdr = $this->cdr([$this->profile('100', 1000, 1070)], ['status' => 'voicemail', 'voicemail_message' => true]);
        DB::table('v_xml_cdr')->insert($cdr->getAttributes());
        $details = $this->voicemailDetails();
        $ambiguous = $details;
        $ambiguous['app_log']['application'][] = $details['app_log']['application'][1];
        $checkMessages = $details;
        $checkMessages['variables']['voicemail_action'] = 'check';
        $outsideProfile = $details;
        $outsideProfile['app_log']['application'][1]['@attributes']['app_stamp'] = '999000000';
        foreach ([[], $ambiguous, $checkMessages, $outsideProfile] as $raw) {
            DB::table('v_xml_cdr')->update(['json' => json_encode($raw)]);
            $steps = (new CdrDataService())->buildCallFlowSummary($cdr);
            $this->assertSame(['extension'], $steps->pluck('dialplan_app_type')->all());
        }
    }

    public function test_a_related_channel_handoff_preserves_the_parent_answer_and_uses_the_recorded_mailbox(): void
    {
        $answered = $this->profile('100', 1000, 1010);
        $answered['times']['bridged_time'] = 1001000000;
        $parent = $this->cdr([$answered]);
        $child = $this->cdr([$this->profile('200', 1010, 1070)], [
            'xml_cdr_uuid' => self::ATTEMPT, 'originating_leg_uuid' => $parent->getKey(),
            'start_epoch' => 1010, 'status' => 'voicemail', 'voicemail_message' => true,
        ]);
        $details = $this->voicemailDetails();
        $details['variables']['voicemail_id'] = '300';
        $details['app_log']['application'][0]['@attributes']['app_stamp'] = '1010100000';
        DB::table('v_xml_cdr')->insert($child->getAttributes() + ['json' => json_encode($details)]);

        $steps = (new CdrDataService())->buildCallFlowSummary($parent);
        $this->assertSame(['100', '200', '300'], $steps->pluck('destination_number')->all());
        $this->assertSame(['00:00', '00:10', '00:25'], $steps->pluck('time_line')->all());
        $this->assertNotEmpty($steps[0]['bridged_time']);
        $this->assertNull($steps[0]['call_disposition']);
        $this->assertSame('No Answer', $steps[1]['call_disposition']);
        $this->assertSame(32, $steps[2]['voicemail_message_seconds']);
    }

    private function voicemailDetails(): array
    {
        return ['variables' => ['voicemail_id' => '100', 'voicemail_action' => 'save', 'voicemail_answer_stamp' => 'set',
            'voicemail_message_seconds' => '32', 'last_bridge_hangup_cause' => 'NO_ANSWER'],
            'app_log' => ['application' => [
                ['@attributes' => ['app_name' => 'bridge', 'app_stamp' => '1000472000']],
                ['@attributes' => ['app_name' => 'lua', 'app_data' => 'app.lua voicemail', 'app_stamp' => '1025020000']],
            ]]];
    }

    public function test_voicemail_steps_use_their_own_channel_evidence_and_keep_unknowns(): void
    {
        $queue = $this->profile('9400', 1000, 1010);
        $queue['extension']['application'] = $this->application('call_center_queue_uuid='.self::ATTEMPT);
        $cdr = $this->cdr([$queue, $this->profile('*996000', 1010, 1038)], [
            'call_center_queue_uuid' => self::ATTEMPT, 'cc_side' => 'member', 'cc_cause' => 'cancel',
            'cc_cancel_reason' => 'EXIT_WITH_KEY', 'voicemail_message' => 'true',
        ]);
        $related = $this->cdr([$this->profile('*99100', 1010, 1030)], [
            'xml_cdr_uuid' => self::OTHER_DOMAIN, 'originating_leg_uuid' => $cdr->getKey(), 'voicemail_message' => 'false',
        ]);
        DB::table('v_xml_cdr')->insert($related->getAttributes());
        $service = new CdrDataService();
        $steps = $service->buildCallFlowSummary($cdr)->keyBy('destination_number');
        $this->assertSame('Exited queue', $steps['9400']['queue_result']);
        $this->assertTrue($steps['*996000']['voicemail_message']);
        $this->assertFalse($steps['*99100']['voicemail_message'], 'The parent flag must not leak to the other leg.');
        $api = collect($service->buildApiCallFlowData($cdr))->keyBy('destination_number');
        $this->assertTrue($api['*996000']->voicemail_message);
        $this->assertFalse($api['*99100']->voicemail_message);

        $cdr->voicemail_message = null;
        $this->assertNull($service->buildCallFlowSummary($cdr)->keyBy('destination_number')['*996000']['voicemail_message']);
        $cdr->voicemail_message = true;
        $cdr->call_flow = json_encode([$queue, $this->profile('*996000', 1010, 1020), $this->profile('*996001', 1020, 1038)]);
        $steps = $service->buildCallFlowSummary($cdr)->keyBy('destination_number');
        $this->assertNull($steps['*996000']['voicemail_message']);
        $this->assertNull($steps['*996001']['voicemail_message']);
        $this->assertFalse($steps['*99100']['voicemail_message']);
    }

    public function test_callback_filter_and_legacy_status_filters_agree_with_the_displayed_status(): void
    {
        $callback = $this->cdr([], ['status' => 'callback_requested', 'missed_call' => true,
            'voicemail_message' => false, 'hangup_cause' => 'NORMAL_CLEARING']);
        DB::table('v_xml_cdr')->insert($callback->getAttributes());
        DB::table('v_xml_cdr')->insert(array_replace($callback->getAttributes(), [
            'xml_cdr_uuid' => self::OTHER_DOMAIN, 'status' => 'missed',
        ]));
        $method = new \ReflectionMethod(CdrDataService::class, 'applyStatusFilter');
        foreach (['callback_requested' => [$callback->getKey()], 'missed call' => [self::OTHER_DOMAIN],
            'answered' => [], 'abandoned' => []] as $filter => $expected) {
            $query = CDR::query();
            $method->invoke(new CdrDataService(), $query, $filter);
            $this->assertSame($expected, $query->pluck('xml_cdr_uuid')->all());
        }
    }

    public function test_pickup_shows_ringing_then_picker_once_and_preserves_later_transfer(): void
    {
        DB::table('v_extensions')->insert([
            ['domain_uuid' => self::DOMAIN, 'extension' => '304', 'effective_caller_id_name' => 'David Duck'],
            ['domain_uuid' => self::OTHER_DOMAIN, 'extension' => '304', 'effective_caller_id_name' => 'Wrong account'],
        ]);
        foreach (['**302', '*97302', '*8'] as $code) {
            DB::table('v_xml_cdr')->delete();
            $ring = $this->profile('302', 1000, 1003);
            $ring['caller_profile']['callee_id_number'] = '3008'; // FreeSWITCH reverses this identity.
            $connected = $this->profile('302', 1003, 1010);
            $connected['caller_profile']['originator']['originator_caller_profile'] = [
                'uuid' => self::ATTEMPT, 'destination_number' => $code, 'caller_id_number' => '304',
            ];
            $event = ['domain_uuid' => self::DOMAIN, 'target_uuid' => $this->cdr([])->getKey(),
                'picker_uuid' => self::ATTEMPT, 'ringing_extension' => '302', 'pickup_extension' => '304',
                'code' => $code, 'at' => 1002900000, 'connected_at' => 1003000000, 'ringing_started' => 1000000000];
            $ring['pickup_events'] = [$event];
            $root = $this->cdr([$ring, $connected, $this->profile('305', 1010, 1015)]);
            $child = $this->cdr([$this->profile($code, 1002, 1010)], [
                'xml_cdr_uuid' => self::ATTEMPT, 'originating_leg_uuid' => self::OTHER_DOMAIN,
            ]); // Native parent must not stop discovery through the confirmed event.
            DB::table('v_xml_cdr')->insert($child->getAttributes());
            $steps = (new CdrDataService())->buildCallFlowSummary($root);
            $this->assertSame(['302', '304', '305'], $steps->pluck('destination_number')->all());
            $this->assertSame([3, 7, 5], $steps->pluck('duration_seconds')->all());
            $this->assertSame('Ringing', $steps[0]['dialplan_app']);
            $this->assertSame('Call Pickup', $steps[1]['dialplan_app']);
            $this->assertSame('David Duck (304)', $steps[1]['dialplan_name']);
            $this->assertSame('Picked up 302 by dialing '.$code, $steps[1]['dialplan_description']);
        }
    }

    public function test_bare_97_voicemail_and_unconfirmed_pickup_are_not_successful_pickups(): void
    {
        foreach (['*97', '**302'] as $number) {
            $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile($number)]));
            $this->assertNotSame('call_intercept', $steps[0]['dialplan_app_type']);
        }
        $step = (new CdrDataService())->buildCallFlowSummary($this->cdr([$this->profile('*99302')]))->first();
        $this->assertSame('voicemail', $step['dialplan_app_type']);
    }

    public function test_one_visible_call_keeps_both_recordings_in_the_archive_selection(): void
    {
        $root = $this->cdr([], ['record_path' => '/recordings/account/archive', 'record_name' => 'caller.wav',
            'hangup_cause' => 'NORMAL_CLEARING', 'start_stamp' => '2020-01-01 00:00:00']);
        $child = $this->cdr([], ['xml_cdr_uuid' => self::ATTEMPT, 'originating_leg_uuid' => $root->getKey(),
            'record_path' => '/recordings/account/archive', 'record_name' => 'pickup.wav',
            'hangup_cause' => 'NORMAL_CLEARING', 'start_stamp' => '2020-01-01 00:00:03']);
        DB::table('v_xml_cdr')->insert($root->getAttributes());
        DB::table('v_xml_cdr')->insert($child->getAttributes());
        $service = new class extends CdrDataService {
            public function visible() {
                return DB::table('v_xml_cdr')->where('domain_uuid', '11111111-1111-4111-8111-111111111111')
                    ->where(fn ($query) => $this->filterCallLegs($query))->pluck('xml_cdr_uuid')->all();
            }
        };
        $this->assertSame([$root->getKey()], $service->visible());
        $class = new \ReflectionClass(\App\Console\Commands\UploadCallRecordingsToS3Storage::class);
        $method = $class->getMethod('getCallRecordingIds');
        $method->setAccessible(true);
        $this->assertSame([$root->getKey(), self::ATTEMPT], $method->invoke($class->newInstanceWithoutConstructor(), 10));
    }

    public function test_successive_pickups_keep_both_events_and_bound_related_history(): void
    {
        $rootId = $this->cdr([])->getKey();
        $first = ['domain_uuid' => self::DOMAIN, 'target_uuid' => $rootId, 'picker_uuid' => self::ATTEMPT,
            'ringing_extension' => '302', 'pickup_extension' => '304', 'code' => '**302',
            'at' => 1002900000, 'connected_at' => 1003000000];
        $second = array_replace($first, ['picker_uuid' => self::OTHER_DOMAIN, 'pickup_extension' => '306',
            'code' => '*97302', 'at' => 1009900000, 'connected_at' => 1010000000]);
        $ring = $this->profile('302', 1000, 1003);
        $ring['pickup_events'] = [$first, $second];
        $profiles = [$ring];
        foreach ([[$first, 1003, 1010], [$second, 1010, 1015]] as [$event, $start, $end]) {
            $profile = $this->profile('302', $start, $end);
            $profile['caller_profile']['originator']['originator_caller_profile']['uuid'] = $event['picker_uuid'];
            $profiles[] = $profile;
        }
        // Even a saved event UUID must not fetch another account or old call.
        DB::table('v_xml_cdr')->insert($this->cdr([$this->profile('999')], [
            'xml_cdr_uuid' => self::ATTEMPT, 'domain_uuid' => self::OTHER_DOMAIN,
        ])->getAttributes());
        DB::table('v_xml_cdr')->insert($this->cdr([$this->profile('998')], [
            'xml_cdr_uuid' => self::OTHER_DOMAIN, 'start_epoch' => 10000,
        ])->getAttributes());
        $steps = (new CdrDataService())->buildCallFlowSummary($this->cdr($profiles));
        $this->assertSame(['302', '304', '306'], $steps->pluck('destination_number')->all());
        $this->assertSame(['Ringing', 'Call Pickup', 'Call Pickup'], $steps->pluck('dialplan_app')->all());
        $this->assertSame([3, 7, 5], $steps->pluck('duration_seconds')->all());
    }

    private function cdr(array $profiles, array $attributes = []): CDR
    {
        return (new CDR())->forceFill(array_replace([
            'xml_cdr_uuid' => '88888888-1111-4111-8111-111111111111', 'domain_uuid' => self::DOMAIN,
            'direction' => 'inbound', 'start_epoch' => 1000, 'end_epoch' => 1100,
            'call_flow' => json_encode($profiles),
        ], $attributes));
    }

    private function profile(string $number, int $start = 1000, int $end = 1010): array
    {
        return ['caller_profile' => ['destination_number' => $number, 'callee_id_number' => $number, 'context' => 'audit.example'],
            'times' => ['profile_created_time' => $start * 1000000, 'profile_end_time' => $end * 1000000]];
    }

    private function application(string $data): array
    {
        return ['@attributes' => ['app_name' => 'set', 'app_data' => $data]];
    }

    private function dialplan(string $number, string $xml, ?string $domain = self::DOMAIN, string $name = 'Test', array $overrides = []): void
    {
        DB::table('v_dialplans')->insert($overrides + [
            'dialplan_uuid' => \Illuminate\Support\Str::uuid()->toString(), 'domain_uuid' => $domain,
            'dialplan_context' => 'audit.example', 'dialplan_number' => $number, 'dialplan_name' => $name,
            'dialplan_enabled' => 'true', 'dialplan_order' => '100', 'dialplan_xml' => $xml,
        ]);
    }
}
