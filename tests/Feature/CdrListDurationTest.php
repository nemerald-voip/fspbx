<?php

namespace Tests\Feature;

use App\Services\CdrDataService;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CdrListDurationTest extends TestCase
{
    private string $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $lab = getenv('FSPBX_CDR_LAB');
        if (!$lab) {
            $this->markTestSkipped('Run bash tests/Feature/run-cdr-import-lab.sh.');
        }
        $this->assertSame($lab.'/data', DB::selectOne("SELECT current_setting('data_directory') AS dir")->dir);
        DB::beginTransaction();
        app(InstallSchema::class)->ensureCallDetailRecordsSchema();
        DB::statement('CREATE TABLE v_domains (domain_uuid uuid, domain_name text, domain_description text)');
        $this->domain = (string) Str::uuid();
    }

    protected function tearDown(): void
    {
        if (isset($this->domain)) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function insertCall(int $start, int $end, array $attributes = []): string
    {
        $id = (string) Str::uuid();
        DB::table('v_xml_cdr')->insert($attributes + [
            'xml_cdr_uuid' => $id, 'domain_uuid' => $this->domain, 'start_epoch' => $start,
            'end_epoch' => $end, 'duration' => $end - $start, 'hangup_cause' => 'NORMAL_CLEARING',
        ]);
        return $id;
    }

    private function page(string $sort, int $size, bool $wholeCall = true)
    {
        return (new CdrDataService())->getData([
            'domain_uuid' => $this->domain, 'paginate' => $size, 'sort' => $sort,
        ], wholeCallDuration: $wholeCall);
    }

    public function test_parked_call_displays_and_sorts_by_its_last_linked_end_before_pagination(): void
    {
        $parked = $this->insertCall(1000, 1015);
        $this->insertCall(1000, 1049, ['originating_leg_uuid' => $parked]);
        $this->insertCall(1002, 1015, ['originating_leg_uuid' => $parked]);
        $this->insertCall(6000, 7000, ['originating_leg_uuid' => $parked]);
        $this->insertCall(1000, 1099, ['originating_leg_uuid' => $parked, 'domain_uuid' => (string) Str::uuid()]);
        $other = $this->insertCall(1100, 1130);

        $top = $this->page('-duration', 1)->items()[0];
        $this->assertSame($parked, $top->getKey());
        $this->assertSame('00:00:49', $top->duration_formatted);
        $this->assertSame($other, $this->page('duration', 1)->items()[0]->getKey());
        $this->assertSame(15, (int) DB::table('v_xml_cdr')->where('xml_cdr_uuid', $parked)->value('duration'));

        DB::enableQueryLog();
        foreach ([1, 25] as $size) {
            DB::flushQueryLog();
            $this->page('-start_epoch', $size, false);
            $baseline = count(DB::getQueryLog());
            DB::flushQueryLog();
            $this->page('-start_epoch', $size);
            $this->assertCount($baseline, DB::getQueryLog());
        }
        DB::disableQueryLog();
    }

    public function test_extension_statistics_distinguish_talk_from_elapsed_time_through_park_and_pickup(): void
    {
        DB::statement('CREATE TABLE v_extensions (extension_uuid uuid, domain_uuid uuid, extension text, effective_caller_id_name text)');
        foreach (['100' => 'Caller', '101' => 'Recipient', '102' => 'Third phone'] as $number => $name) {
            DB::table('v_extensions')->insert(['domain_uuid' => $this->domain, 'extension_uuid' => (string) Str::uuid(),
                'extension' => $number, 'effective_caller_id_name' => $name]);
        }
        $profile = static fn (string $caller, string $callee, int $start, int $bridge, int $end) => [
            'caller_profile' => ['caller_id_number' => $caller, 'callee_id_number' => $callee],
            'times' => ['profile_created_time' => $start * 1000000, 'bridged_time' => $bridge * 1000000,
                'profile_end_time' => $end * 1000000],
        ];
        $first = $profile('100', '101', 1000, 1003, 1015);
        $parent = $this->insertCall(1000, 1015, ['direction' => 'local', 'caller_id_number' => '100',
            'destination_number' => '101', 'call_flow' => json_encode([$first])]);
        $related = $this->insertCall(1000, 1049, ['originating_leg_uuid' => $parent]);
        $service = new CdrDataService();
        $params = ['domain_uuid' => $this->domain, 'paginate' => false, 'filter' => ['startPeriod' => 1000, 'endPeriod' => 1000]];
        foreach (['100', '102'] as $retriever) {
            DB::table('v_xml_cdr')->where('xml_cdr_uuid', $related)->update(['call_flow' => json_encode([
                $first, $profile('101', 'park+*5901', 1015, 0, 1034), $profile('101', $retriever, 1034, 1034, 1049),
            ])]);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $stats = $service->getExtensionStatisticsCollection($params)->keyBy('extension');
            $this->assertCount(3, DB::getQueryLog(), 'Extensions, CDR column metadata, and one streaming CDR query');
            DB::disableQueryLog();
            $this->assertSame(1, $stats['100']['call_count']);
            $this->assertSame(1, $stats['101']['call_count']);
            $this->assertSame(0, $stats['100']['outbound']);
            $this->assertSame(0, $stats['101']['inbound']);
            $this->assertSame('00:00:49', $stats['100']['average_duration_formatted']);
            $this->assertSame('00:00:49', $stats['101']['average_duration_formatted']);
            $this->assertSame(27, $stats['101']['total_talk_time']);
            $this->assertSame($retriever === '100' ? 27 : 12, $stats['100']['total_talk_time']);
            $this->assertSame($retriever === '100' ? 0 : 15, $stats['102']['total_talk_time']);
        }

        $params['filter']['search'] = 'Third phone';
        $api = $service->getApiExtensionStatistics($params);
        $this->assertCount(1, $api['data']);
        $this->assertSame(15, $api['data'][0]['total_talk_time']);

        DB::statement('ALTER TABLE v_xml_cdr ADD cc_callback_attempt_uuid uuid, ADD cc_callback_role text');
        $this->insertCall(2000, 2015, ['caller_id_number' => '100', 'answer_epoch' => 2003, 'billsec' => 12]);
        $this->insertCall(2100, 2120, ['caller_id_number' => '100', 'status' => 'no_answer', 'billsec' => 0]);
        $this->insertCall(2200, 2230, ['destination_number' => '100', 'status' => 'voicemail', 'billsec' => 20,
            'call_flow' => json_encode([$profile('101', '100', 2200, 0, 2230)])]);
        $this->insertCall(2300, 2325, ['destination_number' => '100', 'status' => 'answered', 'billsec' => 18,
            'cc_callback_attempt_uuid' => (string) Str::uuid(), 'cc_callback_role' => 'agent',
            'call_flow' => json_encode([$profile('101', '100', 2300, 2300, 2340)])]);
        $stats = $service->getExtensionStatisticsCollection(['domain_uuid' => $this->domain, 'paginate' => false,
            'filter' => ['startPeriod' => 2000, 'endPeriod' => 2300]])->keyBy('extension');
        $this->assertSame(4, $stats['100']['call_count']);
        $this->assertSame(30, $stats['100']['total_talk_time']);
        $this->assertSame(0, $stats['101']['total_talk_time']);
    }

    public function test_queue_callback_and_forwarded_pickup_use_their_own_timing_rules(): void
    {
        DB::statement('ALTER TABLE v_xml_cdr ADD cc_callback_attempt_uuid uuid, ADD cc_callback_role text');
        $queue = $this->insertCall(2000, 2010, ['call_center_queue_uuid' => (string) Str::uuid()]);
        $this->insertCall(2002, 2040, ['cc_member_session_uuid' => $queue]);
        $callback = $this->insertCall(2000, 2015, [
            'cc_callback_attempt_uuid' => (string) Str::uuid(), 'cc_callback_role' => 'customer',
        ]);
        $this->insertCall(2000, 2090, ['originating_leg_uuid' => $callback]);
        $picker = $this->insertCall(2001, 2020, ['originating_leg_uuid' => (string) Str::uuid()]);
        $this->insertCall(2010, 2055, ['originating_leg_uuid' => $picker]);
        $target = $this->insertCall(2000, 2005);
        $event = ['domain_uuid' => $this->domain, 'target_uuid' => $target, 'picker_uuid' => $picker,
            'ringing_extension' => '101', 'pickup_extension' => '102', 'code' => '**101',
            'at' => 2001000000, 'connected_at' => 2002000000];
        DB::table('v_xml_cdr')->where('xml_cdr_uuid', $target)->update([
            'call_flow' => json_encode([['caller_profile' => [], 'pickup_events' => [$event]]]),
        ]);

        $durations = $this->page('-duration', 25)->getCollection()->pluck('duration', 'xml_cdr_uuid');
        $this->assertSame(40, (int) $durations[$queue]);
        $this->assertSame(15, (int) $durations[$callback]);
        $this->assertSame(55, (int) $durations[$target]);
    }
}
