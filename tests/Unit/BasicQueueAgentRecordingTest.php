<?php

namespace Tests\Unit;

use App\Http\Requests\StoreBasicQueueAgentRequest;
use App\Http\Requests\UpdateBasicQueueAgentRequest;
use App\Models\CallCenterAgents;
use App\Services\BasicQueueService;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Tests\TestCase;

class BasicQueueAgentRecordingTest extends TestCase
{
    public function test_agent_recording_defaults_off_and_saved_edits_control_the_xml_hook(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        app(InstallSchema::class)->ensureBasicQueuesSchema();
        DB::statement('CREATE TABLE v_domains (domain_uuid TEXT PRIMARY KEY, domain_name TEXT)');
        DB::table('v_domains')->insert(['domain_uuid' => 'account-a', 'domain_name' => 'office.test']);
        session(['domain_uuid' => 'account-a']);

        $service = new BasicQueueService();
        $agentXml = new ReflectionMethod($service, 'agentXml');
        $destination = 'user/201@office.test';
        $customContact = '{call_timeout=35,sip_h_X-Label=A&B}' . $destination;
        $archive = '${recordings_dir}/office.test/archive/${strftime(%Y)}/${strftime(%b)}/${strftime(%d)}/${uuid}.${record_ext}';
        $hook = "fspbx_agent_record_file='{$archive}',execute_on_pre_bridge_fspbx_agent_recording='lua extension_recording.lua agent'";
        $agent = null;

        // Keep after-commit FreeSWITCH refreshes out of this database and XML test.
        DB::beginTransaction();
        try {
            foreach ([
                [null, $destination, 'false', '{call_timeout=20}' . $destination],
                ['true', $destination, 'true', '{call_timeout=20,' . $hook . '}' . $destination],
                [null, $customContact, 'true', '{' . $hook . '}' . $customContact],
                ['false', $customContact, 'false', $customContact],
            ] as [$submitted, $contact, $stored, $expectedContact]) {
                $request = $agent ? new UpdateBasicQueueAgentRequest() : new StoreBasicQueueAgentRequest();
                $request->merge(['agent_name' => '201', 'agent_contact' => $contact]);
                if ($submitted !== null) {
                    $request->merge(['agent_record' => $submitted]);
                }
                (new ReflectionMethod($request, 'prepareForValidation'))->invoke($request);
                $values = Validator::make($request->all(), $request->rules())->validate();
                $agent = CallCenterAgents::withoutEvents(fn () => $service->saveAgent($values, $agent))->refresh();
                $this->assertSame($stored, $agent->agent_record);
                $xml = simplexml_load_string($agentXml->invoke($service));
                $this->assertSame($expectedContact, (string) $xml['contact']);
            }
        } finally {
            DB::rollBack();
            DB::purge('sqlite');
        }
    }
}
