<?php

namespace Tests\Feature;

use App\Jobs\RemoveDeletedDomainQueues;
use App\Jobs\RemoveDeletedDomainHoldMusic;
use App\Models\Domain;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\FreeswitchEslService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainQueueDeletionTest extends TestCase
{
    private const FIRST = '10000000-0000-4000-8000-000000000001';
    private const SECOND = '10000000-0000-4000-8000-000000000002';
    private const UNASSIGNED = '10000000-0000-4000-8000-000000000003';
    private string $dir;
    private string $xml;
    private array $commands = [];
    private bool $failUnload = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'queue_deletion',
            'database.connections.queue_deletion' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync',
        ]);
        $this->dir = sys_get_temp_dir().'/domain-queue-test-'.Str::uuid();
        File::makeDirectory($this->dir.'/autoload_configs', 0755, true);
        $this->xml = $this->dir.'/autoload_configs/callcenter.conf.xml';
        DB::statement('CREATE TABLE v_domains (domain_uuid TEXT PRIMARY KEY, domain_name TEXT)');
        DB::statement('CREATE TABLE v_call_center_queues (call_center_queue_uuid TEXT PRIMARY KEY, domain_uuid TEXT, queue_extension TEXT, queue_name TEXT)');
        DB::statement('CREATE TABLE v_call_center_agents (call_center_agent_uuid TEXT PRIMARY KEY, domain_uuid TEXT, agent_name TEXT)');
        DB::statement('CREATE TABLE v_call_center_tiers (call_center_tier_uuid TEXT PRIMARY KEY, domain_uuid TEXT, call_center_queue_uuid TEXT, call_center_agent_uuid TEXT, queue_name TEXT, tier_level INTEGER, tier_position INTEGER)');
        DB::statement('CREATE TABLE v_default_settings (default_setting_category TEXT, default_setting_subcategory TEXT, default_setting_name TEXT, default_setting_value TEXT, default_setting_enabled BOOLEAN)');
        DB::table('v_default_settings')->insert(['default_setting_category' => 'switch', 'default_setting_subcategory' => 'conf',
            'default_setting_name' => 'dir', 'default_setting_value' => $this->dir]);

        $config = new \SimpleXMLElement('<configuration name="callcenter.conf"><settings><param name="odbc-dsn" value="custom"/></settings><queues/><agents/><tiers/></configuration>');
        foreach ([self::FIRST => 'first.invalid', self::SECOND => 'second.invalid'] as $id => $domain) {
            DB::table('v_domains')->insert(['domain_uuid' => $id, 'domain_name' => $domain]);
            DB::table('v_call_center_queues')->insert(['domain_uuid' => $id, 'call_center_queue_uuid' => $id, 'queue_extension' => '8200']);
            DB::table('v_call_center_agents')->insert(['domain_uuid' => $id, 'call_center_agent_uuid' => $id]);
            DB::table('v_call_center_tiers')->insert(['domain_uuid' => $id, 'call_center_tier_uuid' => $id, 'call_center_queue_uuid' => $id, 'call_center_agent_uuid' => $id]);
            $config->queues->addChild('queue')->addAttribute('name', '8200@'.$domain);
            $config->agents->addChild('agent')->addAttribute('name', $id);
            $tier = $config->tiers->addChild('tier');
            $tier->addAttribute('agent', $id);
            $tier->addAttribute('queue', '8200@'.$domain);
        }
        DB::table('v_call_center_agents')->insert(['domain_uuid' => self::FIRST, 'call_center_agent_uuid' => self::UNASSIGNED]);
        $config->agents->addChild('agent')->addAttribute('name', self::UNASSIGNED);
        $config->asXML($this->xml);

        $esl = $this->createStub(FreeswitchEslService::class);
        $esl->method('isConnected')->willReturn(true);
        $esl->method('executeCommand')->willReturnCallback(function ($command) {
            $this->commands[] = $command;
            $this->assertSame(0, DB::transactionLevel(), $command);
            if ($command === 'callcenter_config tier list') {
                return [
                    ['queue' => '8200@first.invalid', 'agent' => self::FIRST],
                    ['queue' => '8200@first.invalid', 'agent' => self::SECOND], // Runtime-only login.
                    ['queue' => '8200@second.invalid', 'agent' => self::SECOND],
                ];
            }
            if ($this->failUnload && str_contains($command, 'queue unload')) {
                return '-ERR switch unavailable';
            }
            return '+OK';
        });
        $this->app->instance(FreeswitchEslService::class, $esl);
        $this->withoutMiddleware();
        $this->actingAs((new User)->forceFill(['user_uuid' => (string) Str::uuid(), 'domain_uuid' => self::SECOND]));
        Log::spy();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public static function routes(): array
    {
        return [['api'], ['domains page']];
    }

    #[DataProvider('routes')]
    public function test_domain_deletion_cleans_only_its_configuration_and_runtime(string $route): void
    {
        if ($route === 'api') {
            $this->deleteJson('/api/v1/domains/'.self::FIRST)->assertOk();
        } else {
            $this->withSession(['permissions' => [(object) ['permission_name' => 'domain_delete']]]);
            $access = $this->createStub(PermissionService::class);
            $access->method('allowedDomainUuids')->willReturn(collect([self::FIRST]));
            $this->app->instance(PermissionService::class, $access);
            $this->postJson(route('domains.bulk.delete'), ['items' => [self::FIRST]])->assertOk();
        }
        foreach (['v_domains', 'v_call_center_tiers', 'v_call_center_queues', 'v_call_center_agents'] as $table) {
            $this->assertDatabaseMissing($table, ['domain_uuid' => self::FIRST]);
            $this->assertDatabaseHas($table, ['domain_uuid' => self::SECOND]);
        }
        $xml = simplexml_load_file($this->xml);
        $this->assertCount(1, $xml->queues->queue);
        $this->assertSame('8200@second.invalid', (string) $xml->queues->queue['name']);
        $this->assertCount(1, $xml->agents->agent);
        $this->assertSame(self::SECOND, (string) $xml->agents->agent['name']);
        $this->assertCount(1, $xml->tiers->tier);
        $this->assertSame('8200@second.invalid', (string) $xml->tiers->tier['queue']);
        $this->assertSame('custom', (string) $xml->settings->param['value']);
        $this->assertSame([
            'reloadxml', 'callcenter_config tier list',
            "callcenter_config tier del '8200@first.invalid' '".self::FIRST."'",
            "callcenter_config tier del '8200@first.invalid' '".self::SECOND."'",
            "callcenter_config queue unload '8200@first.invalid'",
            "callcenter_config agent del '".self::FIRST."'",
            "callcenter_config agent del '".self::UNASSIGNED."'",
        ], $this->commands);
    }

    public function test_rollback_preserves_runtime_and_xml(): void
    {
        $original = File::get($this->xml);
        DB::beginTransaction();
        Domain::findOrFail(self::FIRST)->delete();
        $this->assertDatabaseMissing('v_call_center_tiers', ['domain_uuid' => self::FIRST]);
        DB::rollBack();
        $this->assertDatabaseHas('v_call_center_tiers', ['domain_uuid' => self::FIRST]);
        $this->assertSame($original, File::get($this->xml));
        $this->assertSame([], $this->commands);
    }

    public function test_domain_deletion_removes_only_owned_hold_music_and_idle_callbacks_after_commit(): void
    {
        (require database_path('migrations/2026_09_09_000001_create_contact_center_ha_and_callbacks.php'))->up();
        app(\App\Services\Install\InstallSchema::class)->ensureMusicOnHoldSchema();
        config(['filesystems.disks.sounds.root' => $this->dir.'/sounds',
            'filesystems.disks.recordings.root' => $this->dir.'/recordings']);
        DB::table('v_default_settings')->insert(['default_setting_category' => 'switch', 'default_setting_subcategory' => 'recordings',
            'default_setting_name' => 'dir', 'default_setting_value' => $this->dir.'/recordings']);
        foreach ([self::FIRST => 'first.invalid', self::SECOND => 'second.invalid', 'global' => 'global'] as $id => $domain) {
            foreach ([8000, 16000] as $rate) {
                $path = '/music/'.$domain.'/fixture/'.$rate;
                File::makeDirectory($this->dir.'/sounds'.$path, 0755, true);
                File::put($this->dir.'/sounds'.$path.'/hold.wav', 'fixture');
                DB::table('v_music_on_hold')->insert(['music_on_hold_uuid' => (string) Str::uuid(),
                    'domain_uuid' => $id === 'global' ? null : $id, 'music_on_hold_name' => 'fixture',
                    'music_on_hold_rate' => $rate, 'music_on_hold_path' => '$${sounds_dir}'.$path]);
            }
        }
        // Legacy references and a symlink in the deleted account must not remove another account's files.
        symlink($this->dir.'/sounds/music/second.invalid/fixture', $this->dir.'/sounds/music/first.invalid/linked');
        foreach (['second.invalid/fixture', 'first.invalid/linked', 'global/fixture'] as $relative) {
            DB::table('v_music_on_hold')->insert(['music_on_hold_uuid' => (string) Str::uuid(), 'domain_uuid' => self::FIRST,
                'music_on_hold_name' => 'legacy', 'music_on_hold_path' => $this->dir.'/sounds/music/'.$relative.'/8000']);
        }
        $shared = $this->dir.'/sounds/music/first.invalid/shared/8000';
        File::makeDirectory($shared, 0755, true);
        File::put($shared.'/hold.wav', 'shared');
        foreach ([self::FIRST, self::SECOND] as $id) {
            DB::table('v_music_on_hold')->insert(['music_on_hold_uuid' => (string) Str::uuid(), 'domain_uuid' => $id,
                'music_on_hold_name' => 'shared', 'music_on_hold_path' => $shared]);
        }
        $idle = $this->callbackFixture(self::FIRST, 'old-first.invalid');
        $active = $this->callbackFixture(self::FIRST, 'first.invalid', true);
        $other = $this->callbackFixture(self::SECOND, 'second.invalid');

        DB::beginTransaction();
        Domain::findOrFail(self::FIRST)->delete();
        DB::rollBack();
        $this->assertSame([], $this->commands);
        $this->assertDatabaseHas('contact_center_callbacks', ['contact_center_callback_uuid' => $active, 'status' => 'active']);
        $this->assertDatabaseHas('contact_center_callback_attempts', ['callback_uuid' => $idle]);
        $this->assertFileExists($this->dir.'/sounds/music/first.invalid/fixture/8000/hold.wav');
        $this->assertFileExists($this->dir.'/recordings/old-first.invalid/contact-center-callbacks/'.$idle.'/caller-name.wav');

        $this->deleteJson('/api/v1/domains/'.self::FIRST)->assertOk();
        $this->assertDirectoryDoesNotExist($this->dir.'/sounds/music/first.invalid/fixture');
        $this->assertFalse(is_link($this->dir.'/sounds/music/first.invalid/linked'));
        $this->assertFileExists($shared.'/hold.wav');
        $this->assertFileExists($this->dir.'/sounds/music/second.invalid/fixture/16000/hold.wav');
        $this->assertFileExists($this->dir.'/sounds/music/global/fixture/8000/hold.wav');
        $this->assertDatabaseMissing('v_music_on_hold', ['domain_uuid' => self::FIRST]);
        $this->assertDatabaseHas('v_music_on_hold', ['domain_uuid' => self::SECOND]);
        $this->assertDatabaseHas('v_music_on_hold', ['domain_uuid' => null]);
        $this->assertSame(1, count(array_keys($this->commands, 'reload mod_local_stream', true)));
        $this->assertDatabaseMissing('contact_center_callbacks', ['contact_center_callback_uuid' => $idle]);
        $this->assertDatabaseMissing('contact_center_callback_attempts', ['callback_uuid' => $idle]);
        $this->assertFileDoesNotExist($this->dir.'/recordings/old-first.invalid/contact-center-callbacks/'.$idle.'/caller-name.wav');
        $this->assertDatabaseHas('contact_center_callbacks', ['contact_center_callback_uuid' => $active, 'status' => 'domain_deleted']);
        $this->assertDatabaseHas('contact_center_callback_attempts', ['callback_uuid' => $active]);
        $this->assertFileExists($this->dir.'/recordings/first.invalid/contact-center-callbacks/'.$active.'/caller-name.wav');
        $this->assertDatabaseHas('contact_center_callbacks', ['contact_center_callback_uuid' => $other, 'status' => 'waiting']);
        $this->assertDatabaseHas('contact_center_callback_attempts', ['callback_uuid' => $other]);
        $this->assertFileExists($this->dir.'/recordings/second.invalid/contact-center-callbacks/'.$other.'/caller-name.wav');
    }

    private function callbackFixture(string $domainId, string $recordingDomain, bool $active = false): string
    {
        $id = (string) Str::uuid();
        $attempt = (string) Str::uuid();
        $path = $recordingDomain.'/contact-center-callbacks/'.$id.'/caller-name.wav';
        File::makeDirectory(dirname($this->dir.'/recordings/'.$path), 0755, true);
        File::put($this->dir.'/recordings/'.$path, 'fixture');
        DB::table('contact_center_callbacks')->insert(['contact_center_callback_uuid' => $id, 'domain_uuid' => $domainId,
            'queue_uuid' => $domainId, 'original_call_uuid' => (string) Str::uuid(), 'source_node' => 'test',
            'number' => '1000', 'name_path' => $path, 'name_sha256' => str_repeat('a', 64), 'name_bytes' => 7,
            'joined_epoch' => time(), 'next_attempt_at' => now(), 'expires_at' => now()->addHour(),
            'status' => $active ? 'active' : 'waiting', 'current_attempt_uuid' => $active ? $attempt : null]);
        DB::table('contact_center_callback_attempts')->insert(['contact_center_callback_attempt_uuid' => $attempt,
            'callback_uuid' => $id, 'execution_uuid' => (string) Str::uuid(), 'node_id' => 'test', 'generation' => 1,
            'waiter_uuid' => (string) Str::uuid(), 'customer_uuid' => (string) Str::uuid(), 'token_hash' => str_repeat('a', 64),
            'core_uuid' => (string) Str::uuid(), 'finished_at' => $active ? null : now()]);
        return $id;
    }

    public function test_standby_domain_deletion_leaves_callback_channels_and_media_to_the_owner(): void
    {
        if (! $this->app->getProvider(\Modules\ContactCenter\Providers\ContactCenterServiceProvider::class)) {
            $this->markTestSkipped('Contact Center is optional.');
        }
        (require database_path('migrations/2026_09_09_000001_create_contact_center_ha_and_callbacks.php'))->up();
        DB::statement('CREATE TABLE scheduled_job_nodes (status TEXT)');
        DB::table('scheduled_job_nodes')->insert(['status' => 'approved']);
        DB::table('v_default_settings')->insert(['default_setting_category' => 'switch', 'default_setting_subcategory' => 'recordings',
            'default_setting_name' => 'dir', 'default_setting_value' => $this->dir.'/recordings']);
        $this->mock(\Modules\ContactCenter\Services\Ha\HaSettings::class)->shouldReceive('enabled')->andReturnFalse();
        $work = $this->mock(\Modules\ContactCenter\Services\Callbacks\CallbackWork::class);
        $work->shouldReceive('generation')->once()->andReturnNull();
        $work->shouldNotReceive('wake');
        $id = $this->callbackFixture(self::FIRST, 'first.invalid');
        $this->deleteJson('/api/v1/domains/'.self::FIRST)->assertOk();
        $this->assertDatabaseMissing('v_domains', ['domain_uuid' => self::FIRST]);
        $this->assertDatabaseHas('contact_center_callbacks', ['contact_center_callback_uuid' => $id]);
        $this->assertDatabaseHas('contact_center_changes', ['kind' => 'callback_domain_deleted', 'entity_uuid' => self::FIRST]);
        $this->assertDatabaseHas('contact_center_callback_attempts', ['callback_uuid' => $id]);
        $this->assertFileExists($this->dir.'/recordings/first.invalid/contact-center-callbacks/'.$id.'/caller-name.wav');
    }

    public function test_failed_hold_music_reload_is_retried_without_deleting_a_recreated_accounts_files(): void
    {
        config(['filesystems.disks.sounds.root' => $this->dir.'/sounds', 'queue.default' => 'redis']);
        Queue::fake();
        $directory = $this->dir.'/sounds/music/reused.invalid/sales';
        File::makeDirectory($directory, 0755, true);
        $music = $this->mock(\App\Services\MusicOnHoldService::class);
        $music->shouldReceive('streamPathIsInUse')->once()->with('reused.invalid', 'sales')->andReturnFalse();
        $music->shouldReceive('reloadLocalStream')->twice()->andReturn(
            ['success' => false, 'message' => 'unavailable'], ['success' => true, 'message' => '+OK']
        );
        (new RemoveDeletedDomainHoldMusic('reused.invalid', ['sales']))->runAfterCommit();
        Queue::assertPushed(RemoveDeletedDomainHoldMusic::class, 1);
        $this->assertDirectoryDoesNotExist($directory);
        DB::table('v_domains')->insert(['domain_uuid' => (string) Str::uuid(), 'domain_name' => 'reused.invalid']);
        File::makeDirectory($directory, 0755, true);
        File::put($directory.'/new.wav', 'new recording');
        Queue::pushed(RemoveDeletedDomainHoldMusic::class)->first()->handle($music);
        $this->assertFileExists($directory.'/new.wav');
    }

    public function test_an_orphan_tier_identifies_only_a_queue_in_the_deleted_domain(): void
    {
        DB::table('v_call_center_queues')->where('domain_uuid', self::FIRST)->delete();
        DB::table('v_call_center_agents')->where('domain_uuid', self::FIRST)->delete();
        DB::table('v_call_center_tiers')->where('domain_uuid', self::FIRST)->update(['queue_name' => '8200@first.invalid']);
        DB::table('v_call_center_tiers')->insert(['domain_uuid' => self::FIRST, 'call_center_tier_uuid' => 'stale',
            'call_center_queue_uuid' => 'missing', 'call_center_agent_uuid' => self::SECOND, 'queue_name' => '8200@second.invalid']);

        DB::transaction(fn () => Domain::findOrFail(self::FIRST)->delete());
        $this->assertContains("callcenter_config queue unload '8200@first.invalid'", $this->commands);
        $this->assertNotContains("callcenter_config queue unload '8200@second.invalid'", $this->commands);
        $this->assertNotContains("callcenter_config agent del '".self::SECOND."'", $this->commands);
    }

    public function test_failed_cleanup_retries_without_unloading_a_recreated_queue(): void
    {
        config(['queue.default' => 'redis']);
        Queue::fake();
        $this->failUnload = true;
        DB::transaction(fn () => Domain::findOrFail(self::FIRST)->delete());
        Queue::assertPushed(RemoveDeletedDomainQueues::class, 1);
        DB::table('v_domains')->insert(['domain_uuid' => 'replacement', 'domain_name' => 'first.invalid']);
        DB::table('v_call_center_queues')->insert(['domain_uuid' => 'replacement', 'call_center_queue_uuid' => 'new-queue', 'queue_extension' => '8200']);
        $this->failUnload = false;
        $this->commands = [];
        $job = Queue::pushed(RemoveDeletedDomainQueues::class)->first();
        $this->app->call([$job, 'handle']);
        $this->assertSame(['reloadxml', "callcenter_config agent del '".self::FIRST."'", "callcenter_config agent del '".self::UNASSIGNED."'"], $this->commands);
    }

    public function test_missing_xml_is_written_from_surviving_configuration(): void
    {
        File::delete($this->xml);
        DB::transaction(fn () => Domain::findOrFail(self::FIRST)->delete());
        $xml = simplexml_load_file($this->xml);
        $this->assertSame('8200@second.invalid', (string) $xml->queues->queue['name']);
        $this->assertSame(self::SECOND, (string) $xml->agents->agent['name']);
        $this->assertSame('8200@second.invalid', (string) $xml->tiers->tier['queue']);
    }

    public function test_contact_center_ha_journals_the_deleted_objects_and_updates_the_local_xml(): void
    {
        if (! $this->app->getProvider(\Modules\ContactCenter\Providers\ContactCenterServiceProvider::class)) {
            $this->markTestSkipped('Contact Center is optional.');
        }
        DB::statement('CREATE TABLE contact_center_changes (contact_center_change_uuid TEXT PRIMARY KEY, domain_uuid TEXT, entity_uuid TEXT, kind TEXT, previous TEXT, source_node TEXT, created_at TEXT)');
        $this->mock(\Modules\ContactCenter\Services\Ha\HaSettings::class)->shouldReceive('enabled')->andReturn(true);
        $this->mock(\Modules\ContactCenter\Services\Ha\NodeState::class)->shouldReceive('node')->andReturn('test-node');
        $this->mock(\Modules\ContactCenter\Services\Ha\PeerSync::class)->shouldReceive('notify')->times(4);
        Queue::fake();

        DB::transaction(fn () => Domain::findOrFail(self::FIRST)->delete());
        $changes = DB::table('contact_center_changes')->get();
        $this->assertEqualsCanonicalizing(['v_call_center_tiers', 'v_call_center_queues', 'v_call_center_agents', 'v_call_center_agents'], $changes->pluck('kind')->all());
        foreach ($changes as $change) {
            $this->assertSame(self::FIRST, $change->domain_uuid);
            $previous = json_decode($change->previous, true);
            $this->assertSame('DELETE', $previous['operation']);
            $this->assertSame('first.invalid', $previous['domain_name']);
        }
        Queue::assertPushed(\Modules\ContactCenter\Jobs\ReconcileHa::class, 4);
        $this->assertSame(['reloadxml'], $this->commands);
        $this->assertStringNotContainsString('first.invalid', File::get($this->xml));
    }
}
