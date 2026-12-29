<?php

namespace Tests\Feature;

use App\Jobs\AutoTranscribeCdrJob;
use App\Models\CDR;
use App\Services\CallTranscription\CallTranscriptionService;
use App\Services\Cdr\CdrDiagnostics;
use App\Services\Install\InstallSchema;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class NativeCdrImportTest extends TestCase
{
    private string $spool;
    private string $domain;
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $lab = getenv('FSPBX_CDR_LAB');
        if (!$lab) {
            $this->markTestSkipped('Run bash tests/Feature/run-cdr-import-lab.sh.');
        }
        $this->assertSame($lab.'/data', DB::selectOne("select current_setting('data_directory') as dir")->dir);
        $this->spool = $lab.'/'.Str::uuid().'/xml_cdr';
        File::ensureDirectoryExists($this->spool);
        $this->log = dirname($this->spool).'/laravel.log';
        config(['logging.default' => 'cdr_test', 'logging.channels.cdr_test' => [
            'driver' => 'single', 'path' => $this->log,
        ]]);
        DB::beginTransaction();
        app(InstallSchema::class)->ensureCallDetailRecordsSchema();
        DB::statement('alter table v_xml_cdr add fixture_field text, add cc_callback_attempt_uuid uuid, add cc_callback_role text');
        DB::statement('create table v_default_settings (default_setting_category text, default_setting_subcategory text, default_setting_enabled boolean default true, default_setting_order int, default_setting_value text)');
        DB::statement('create table v_domains (domain_name text, domain_uuid uuid)');
        DB::statement('create table v_extensions (domain_uuid uuid, extension text, number_alias text, extension_uuid uuid)');
        DB::statement('create table v_call_center_queues (domain_uuid uuid, queue_extension text, call_center_queue_uuid uuid)');
        DB::statement('create table call_transcriptions (xml_cdr_uuid uuid, external_id text)');
        $this->domain = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_name' => 'fixture.test', 'domain_uuid' => $this->domain]);
        foreach ([['switch','log',dirname($this->spool)], ['cdr','format','json'], ['cdr','storage','db'], ['cdr','field','fixture_field']] as [$c,$s,$v]) {
            DB::table('v_default_settings')->insert(['default_setting_category' => $c, 'default_setting_subcategory' => $s, 'default_setting_value' => $v]);
        }
        Queue::fake();
    }

    protected function tearDown(): void
    {
        if (isset($this->spool)) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function xml(string $id, string $extra = ''): string
    {
        return "<cdr><variables><uuid>$id</uuid><domain_name>fixture.test</domain_name><start_epoch>1700000000</start_epoch>"
            .'<billsec>20</billsec><end_uepoch>1700000020000000</end_uepoch><fixture_field>One%20Two</fixture_field>'
            .$extra.'</variables><callflow><caller_profile><caller_id_number>+12025550101</caller_id_number>'
            .'<destination_number>101</destination_number></caller_profile></callflow></cdr>';
    }

    private function batch(array $options = [])
    {
        return $this->artisan('cdr:import', $options + ['--once' => true, '--stable-us' => 1]);
    }

    public function test_import_replay_tenant_scoping_and_failed_files(): void
    {
        $id = (string) Str::uuid();
        $ext = (string) Str::uuid();
        $queue = (string) Str::uuid();
        foreach ([(string) Str::uuid(), $this->domain] as $domain) {
            DB::table('v_extensions')->insert(['domain_uuid' => $domain, 'extension' => '101', 'extension_uuid' => $domain === $this->domain ? $ext : Str::uuid()]);
            DB::table('v_call_center_queues')->insert(['domain_uuid' => $domain, 'queue_extension' => '500', 'call_center_queue_uuid' => $domain === $this->domain ? $queue : Str::uuid()]);
        }
        $xml = $this->xml($id, '<dialed_user>101</dialed_user><cc_queue>500%40fixture.test</cc_queue>');
        $path = $this->spool.'/b_'.$id.'.cdr.xml';
        file_put_contents($path, rawurlencode($xml));
        $this->batch()->assertSuccessful();
        $this->assertFileDoesNotExist($path);
        $row = DB::table('v_xml_cdr')->sole();
        $this->assertSame([$id, $this->domain, $ext, $queue, 'b', '+12025550101', '101', 'answered', 'One Two'],
            [$row->xml_cdr_uuid,$row->domain_uuid,$row->extension_uuid,$row->call_center_queue_uuid,$row->leg,$row->caller_id_number,$row->destination_number,$row->status,$row->fixture_field]);
        $this->assertNull($row->json);
        $this->assertNull($row->xml);
        // Simulate replaying a CDR that an older importer saved with a full document.
        $historical = ['variables' => ['uuid' => $id, 'legacy' => 'retained']];
        DB::table('v_xml_cdr')->update(['caller_id_name' => 'Administrator edit', 'json' => json_encode($historical)]);
        file_put_contents($path, $xml);
        file_put_contents($this->spool.'/invalid.cdr.xml', '<cdr><variables/></cdr>');
        file_put_contents($this->spool.'/too-large.cdr.xml', str_repeat('x', 1500));
        $this->batch(['--max-bytes' => 1500])->assertSuccessful();
        $saved = DB::table('v_xml_cdr')->sole();
        $this->assertSame('Administrator edit', $saved->caller_id_name);
        $this->assertEquals($historical, json_decode($saved->json, true));
        $this->assertFileExists($this->spool.'/failed/xml/invalid.cdr.xml');
        $this->assertFileExists($this->spool.'/failed/size/too-large.cdr.xml');
        $log = file_get_contents($this->log);
        $this->assertStringContainsString('WARNING: CDR importer: Invalid CDR moved to failed/xml: invalid.cdr.xml', $log);
        $this->assertStringContainsString('WARNING: CDR importer: CDR outside the configured size limit: too-large.cdr.xml', $log);
        Queue::assertNothingPushed();
    }

    public function test_dialed_zero_is_preserved_separately_from_the_answering_extension(): void
    {
        foreach ([
            ['a', '<caller_destination>0</caller_destination>', '0'],
            ['a', '<caller_destination>0</caller_destination><dialed_user>7101</dialed_user>', '0'],
            ['b', '<sip_h_caller_destination>0</sip_h_caller_destination><caller_destination>7101</caller_destination>', '0'],
            ['b', '<sip_h_caller_destination/><caller_destination/><dialed_user>7101</dialed_user>', '7101'],
        ] as [$leg, $variables, $expected]) {
            $id = (string) Str::uuid();
            $xml = $this->xml($id, '<call_direction>local</call_direction>'
                .'<last_sent_callee_id_number>7101</last_sent_callee_id_number>'.$variables);
            file_put_contents($this->spool.'/'.$leg.'_'.$id.'.cdr.xml', $xml);
            $this->batch()->assertSuccessful();

            $row = DB::table('v_xml_cdr')->where('xml_cdr_uuid', $id)->sole();
            $this->assertSame($expected, $row->caller_destination, $variables);
            $this->assertSame('7101', $row->destination_number);
        }
    }

    public function test_invalid_optional_number_is_skipped_without_losing_the_leg_or_logging_contents(): void
    {
        DB::statement('alter table v_xml_cdr alter column fixture_field type integer using fixture_field::integer');
        $id = (string) Str::uuid();
        $name = 'a_'.$id.'.cdr.xml';
        file_put_contents($this->spool.'/'.$name, $this->xml($id));
        $this->batch()->assertSuccessful();

        $this->assertFileDoesNotExist($this->spool.'/failed/sql/'.$name);
        $this->assertFileDoesNotExist($this->spool.'/'.$name);
        $this->assertNull(DB::table('v_xml_cdr')->sole()->fixture_field);
        $log = file_get_contents($this->log);
        $this->assertStringContainsString('Skipped invalid optional CDR field fixture_field.', $log);
        $this->assertStringNotContainsString('One Two', $log);
        $this->assertStringNotContainsString('+12025550101', $log);
    }

    public function test_real_sql_data_failure_is_quarantined_and_reported_by_one_shot_import(): void
    {
        DB::statement('alter table v_xml_cdr alter column billsec type smallint using billsec::smallint');
        $id = (string) Str::uuid();
        $name = 'a_'.$id.'.cdr.xml';
        file_put_contents($this->spool.'/'.$name, str_replace('<billsec>20', '<billsec>70000', $this->xml($id)));
        DB::beginTransaction();
        $this->batch()->assertFailed();
        DB::rollBack();
        $this->assertFileExists($this->spool.'/failed/sql/'.$name);
        $log = file_get_contents($this->log);
        $this->assertStringContainsString('Invalid CDR field moved to failed/sql: '.$name.' (SQLSTATE 22003)', $log);
        $this->assertStringNotContainsString('+12025550101', $log);
    }

    public function test_diagnostics_preserve_both_legs_and_replay_is_immutable(): void
    {
        $this->mock(CallTranscriptionService::class)->shouldReceive('shouldAutoTranscribe')
            ->twice()->with($this->domain)->andReturn(false);
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $core = (string) Str::uuid();
        DB::statement('alter table v_xml_cdr add rtp_audio_in_packet_count bigint');
        foreach (['json', 'xml', 'cdr_diagnostics', 'rtp_audio_in_packet_count'] as $column) {
            DB::table('v_default_settings')->insert(['default_setting_category' => 'cdr',
                'default_setting_subcategory' => 'field', 'default_setting_value' => $column]);
        }
        file_put_contents($this->spool.'/a.wav', 'fixture');
        $source = $this->xml($a, '<bridge_uuid>'.$b.'</bridge_uuid><hangup_cause>NORMAL_CLEARING</hangup_cause>'
            .'<last_bridge_hangup_cause>RECOVERY_ON_TIMER_EXPIRE</last_bridge_hangup_cause>'
            .'<last_bridge_proto_specific_hangup_cause>sip%3A408</last_bridge_proto_specific_hangup_cause>'
            .'<record_path>'.$this->spool.'</record_path><record_name>a.wav</record_name>'
            .'<rtp_audio_in_packet_count>broken</rtp_audio_in_packet_count>'
            .'<json>private</json><xml>private</xml><cdr_diagnostics>private</cdr_diagnostics>');
        $source = str_replace(['<cdr>', '</cdr>'], [
            '<cdr switchname="dev-switch" core-uuid="'.$core.'">',
            '<call-stats><audio><inbound><packet_count>0</packet_count></inbound>'
                .'<outbound><packet_count>77</packet_count></outbound></audio></call-stats></cdr>',
        ], $source);
        $file = $this->spool.'/a_'.$a.'.cdr.xml';
        file_put_contents($file, $source);
        file_put_contents($this->spool.'/'.$b.'.cdr.xml', rawurlencode($this->xml($b, '<originating_leg_uuid>'.$a.'</originating_leg_uuid>'
            .'<sip_term_status>408</sip_term_status><rtp_audio_in_packet_count>0</rtp_audio_in_packet_count>')));
        $this->batch()->assertSuccessful();
        $fetch = fn ($id) => DB::table('v_xml_cdr')->where('xml_cdr_uuid', $id)->sole();
        $first = $fetch($a);
        $second = $fetch($b);
        $this->assertSame(['a', $b, 'NORMAL_CLEARING', 'answered', 'a.wav', 'One Two'],
            [$first->leg, $first->bridge_uuid, $first->hangup_cause, $first->status, $first->record_name, $first->fixture_field]);
        $this->assertSame(['b', $a, 0], [$second->leg, $second->originating_leg_uuid, $second->rtp_audio_in_packet_count]);
        $this->assertNull($first->rtp_audio_in_packet_count);
        $this->assertNull($first->xml);
        $this->assertNull($first->json);
        $this->assertStringNotContainsString('private', $first->cdr_diagnostics);
        $this->assertStringNotContainsString('broken', file_get_contents($this->log));
        $facts = CdrDiagnostics::expand($first->cdr_diagnostics);
        $this->assertSame('dev-switch', $facts['switchname']);
        $this->assertSame($core, $facts['core_uuid']);
        $this->assertSame('RECOVERY_ON_TIMER_EXPIRE', $facts['last_bridge_hangup_cause']);
        $this->assertSame('sip:408', $facts['last_bridge_proto_specific_hangup_cause']);
        $this->assertSame(0, $facts['rtp_audio_in_packet_count']);
        $this->assertSame(77, $facts['rtp_audio_out_packet_count']);
        $this->assertSame(408, CdrDiagnostics::expand($second->cdr_diagnostics)['sip_term_status']);
        $this->assertArrayNotHasKey('cdr_diagnostics', (new CDR())->setRawAttributes((array) $first)->setAppends([])->toArray());
        $this->artisan('cdr:diagnostics', ['domain_uuid' => $this->domain, 'xml_cdr_uuid' => $a])
            ->expectsOutputToContain('RECOVERY_ON_TIMER_EXPIRE')->assertSuccessful();
        $this->artisan('cdr:diagnostics', ['domain_uuid' => (string) Str::uuid(), 'xml_cdr_uuid' => $a])
            ->expectsOutputToContain('No retained diagnostics')->assertFailed();

        DB::table('v_default_settings')->where('default_setting_subcategory', 'format')->update(['default_setting_value' => 'xml']);
        file_put_contents($file, str_replace('sip%3A408', 'sip%3A503', $source));
        $this->batch()->assertSuccessful();
        $replay = $fetch($a);
        $this->assertDatabaseCount('v_xml_cdr', 2);
        $this->assertNull($replay->xml);
        $this->assertSame($first->cdr_diagnostics, $replay->cdr_diagnostics);
        $this->assertSame($first->call_flow, $replay->call_flow);
        $this->assertFileDoesNotExist($file);
    }

    public function test_diagnostics_upgrade_does_not_rewrite_history_or_enable_full_documents(): void
    {
        $migration = require database_path('migrations/2026_12_19_000001_add_cdr_diagnostics.php');
        $migration->down();
        $old = (string) Str::uuid();
        $file = $this->spool.'/a_'.$old.'.cdr.xml';
        file_put_contents($file, $this->xml($old));
        $this->batch()->assertSuccessful();
        $this->assertStringContainsString('Selected diagnostics are off', file_get_contents($this->log));
        DB::table('v_xml_cdr')->update(['json' => '{"legacy":true}']);
        $migration->up();
        $migration->up();
        file_put_contents($file, $this->xml($old));
        $new = (string) Str::uuid();
        file_put_contents($this->spool.'/a_'.$new.'.cdr.xml', $this->xml($new));
        $this->batch()->assertSuccessful();
        $rows = DB::table('v_xml_cdr')->get()->keyBy('xml_cdr_uuid');
        $this->assertNull($rows[$old]->cdr_diagnostics);
        $this->assertTrue(json_decode($rows[$old]->json)->legacy);
        $this->assertNotNull($rows[$new]->cdr_diagnostics);
        $this->assertNull($rows[$new]->json);
        $this->assertNull($rows[$new]->xml);
    }

    public function test_only_explicit_global_db_xml_retains_a_full_document_alongside_diagnostics(): void
    {
        DB::table('v_default_settings')->where('default_setting_subcategory', 'format')->update(['default_setting_value' => 'xml']);
        foreach ([true, false] as $enabled) {
            $id = (string) Str::uuid();
            DB::table('v_default_settings')->where('default_setting_subcategory', 'format')->update(['default_setting_enabled' => $enabled]);
            $source = $this->xml($id, '<sip_term_status>486</sip_term_status><sip_h_Identity>private</sip_h_Identity>');
            file_put_contents($this->spool.'/a_'.$id.'.cdr.xml', $source);
            $this->batch()->assertSuccessful();
            $row = DB::table('v_xml_cdr')->where('xml_cdr_uuid', $id)->sole();
            $this->assertSame($enabled ? $source : null, $row->xml);
            $this->assertNull($row->json);
            $this->assertSame(486, CdrDiagnostics::expand($row->cdr_diagnostics)['sip_term_status']);
            $this->assertStringNotContainsString('private', $row->cdr_diagnostics);
        }
    }

    public function test_database_failure_preserves_original_xml_for_retry(): void
    {
        DB::table('v_default_settings')->where('default_setting_subcategory', 'format')->update(['default_setting_value' => 'xml']);
        $id = (string) Str::uuid();
        $xml = $this->xml($id);
        $file = $this->spool.'/a_'.$id.'.cdr.xml';
        file_put_contents($file, $xml);
        DB::beginTransaction();
        DB::statement('alter table v_xml_cdr rename to offline_cdr');
        $this->batch()->assertFailed();
        $this->assertSame($xml, file_get_contents($file));
        $log = file_get_contents($this->log);
        $this->assertStringContainsString('ERROR: CDR importer: CDR database error, SQLSTATE 42P01', $log);
        $this->assertStringNotContainsString('+12025550101', $log);
        DB::rollBack();
        $this->batch()->assertSuccessful();
        $this->assertFileDoesNotExist($file);
        $this->assertSame($xml, DB::table('v_xml_cdr')->sole()->xml);
    }

    public function test_former_directory_storage_imports_the_call_without_archiving_the_document(): void
    {
        DB::table('v_default_settings')->where('default_setting_subcategory', 'storage')->update(['default_setting_value' => 'dir']);
        $id = (string) Str::uuid();
        file_put_contents($this->spool.'/a_'.$id.'.cdr.xml', $this->xml($id));
        $this->batch()->assertSuccessful();

        $row = DB::table('v_xml_cdr')->sole();
        $this->assertSame($id, $row->xml_cdr_uuid);
        $this->assertNotNull($row->call_flow);
        $this->assertNull($row->json);
        $this->assertNull($row->xml);
        $this->assertDirectoryDoesNotExist($this->spool.'/archive');
    }

    public function test_new_voicemail_cdr_keeps_the_handoff_without_raw_json_on_an_upgraded_install(): void
    {
        DB::table('v_default_settings')->insert(['default_setting_category' => 'cdr',
            'default_setting_subcategory' => 'field', 'default_setting_value' => 'json']);
        $id = (string) Str::uuid();
        $xml = $this->xml($id, '<json>{"legacy":true}</json><voicemail_id>101</voicemail_id><voicemail_action>save</voicemail_action>'
            .'<voicemail_answer_stamp>2023-11-14 22:13:30</voicemail_answer_stamp><voicemail_message_seconds>12</voicemail_message_seconds>');
        $xml = str_replace('</cdr>', '<app_log><application app_name="lua" app_data="app.lua voicemail" app_stamp="1700000010000000"/></app_log></cdr>', $xml);
        file_put_contents($this->spool.'/a_'.$id.'.cdr.xml', $xml);
        $this->batch()->assertSuccessful();

        $row = DB::table('v_xml_cdr')->sole();
        $this->assertNull($row->json);
        $handoff = json_decode($row->call_flow, true)[0]['voicemail_handoff'];
        $this->assertSame('101', $handoff['mailbox']);
        $this->assertSame(1700000010000000, $handoff['at']);
        $this->assertSame(12, $handoff['message_seconds']);
    }

    public function test_recording_handoff_retries_from_the_original_file_without_overwriting_the_call(): void
    {
        $service = $this->mock(CallTranscriptionService::class);
        $service->shouldReceive('shouldAutoTranscribe')->with($this->domain)->andReturn(true);
        $dispatcher = app(Dispatcher::class);
        $offline = $this->mock(Dispatcher::class);
        $offline->shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('queue offline'));

        file_put_contents($this->spool.'/test.wav', 'fixture');
        $id = (string) Str::uuid();
        $xml = $this->xml($id, '<record_path>'.$this->spool.'</record_path><record_name>test.wav</record_name>');
        $file = $this->spool.'/a_'.$id.'.cdr.xml';
        file_put_contents($file, $xml);
        $this->batch()->assertSuccessful();
        $this->assertSame($xml, file_get_contents($file));
        $this->assertFileDoesNotExist($file.'.notify');
        $this->assertStringContainsString('Transcription handoff deferred for '.$id, file_get_contents($this->log));
        $this->assertSame('test.wav', DB::table('v_xml_cdr')->sole()->record_name);
        Queue::assertNothingPushed();

        // Other files can pass the deferred recording during a queue outage.
        $other = (string) Str::uuid();
        file_put_contents($this->spool.'/b_'.$other.'.cdr.xml', $this->xml($other));
        $this->batch(['--batch' => 1])->assertSuccessful();
        $this->assertDatabaseCount('v_xml_cdr', 2);
        $this->assertFileExists($file);

        $this->instance(Dispatcher::class, $dispatcher);
        DB::table('v_xml_cdr')->where('xml_cdr_uuid', $id)->update(['caller_id_name' => 'Edited']);
        unlink($this->spool.'/test.wav');
        touch($file, time() - 1);
        $this->batch()->assertSuccessful();
        $this->assertFileDoesNotExist($file);
        Queue::assertPushed(AutoTranscribeCdrJob::class, fn ($job) => $job->xmlCdrUuid === $id && $job->domainUuid === $this->domain);
        $this->assertSame('Edited', DB::table('v_xml_cdr')->where('xml_cdr_uuid', $id)->value('caller_id_name'));

        DB::table('call_transcriptions')->insert(['xml_cdr_uuid' => $id, 'external_id' => 'submitted']);
        file_put_contents($file, $xml);
        $this->batch()->assertSuccessful();
        $this->assertFileDoesNotExist($file);
        Queue::assertPushed(AutoTranscribeCdrJob::class, 1);
    }

    public function test_disabled_recording_policy_and_replayed_provider_submission(): void
    {
        $service = $this->mock(CallTranscriptionService::class);
        $service->shouldReceive('shouldAutoTranscribe')->once()->with($this->domain)->andReturn(false);
        $id = (string) Str::uuid();
        file_put_contents($this->spool.'/manual.wav', 'fixture');
        $xml = $this->xml($id, '<record_path>'.$this->spool.'</record_path><record_name>manual.wav</record_name>');
        $file = $this->spool.'/a_'.$id.'.cdr.xml';
        file_put_contents($file, $xml);
        $this->batch()->assertSuccessful();
        $this->assertFileDoesNotExist($file.'.notify');
        $this->assertFileDoesNotExist($file);
        $this->assertSame('manual.wav', DB::table('v_xml_cdr')->sole()->record_name);
        Queue::assertNothingPushed();

        DB::table('call_transcriptions')->insert(['xml_cdr_uuid' => $id, 'external_id' => 'already-submitted']);
        $service->shouldNotReceive('transcribeCdr');
        (new AutoTranscribeCdrJob($id, $this->domain))->handle($service);
    }
}
